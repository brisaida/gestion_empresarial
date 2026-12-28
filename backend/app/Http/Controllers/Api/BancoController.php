<?php

namespace App\Http\Controllers\Api;

use App\Models\ApartadoBanco;
use App\Models\CategoriaBanco;
use App\Models\CuentaBancaria;
use App\Models\Empresa;
use App\Models\MovimientoApartado;
use App\Models\MovimientoBanco;
use App\Models\TarjetaCredito;
use App\Services\AnulacionService;
use App\Services\BancoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BancoController extends ApiController
{
    use Concerns\AnulaConAprobacion;

    public function __construct(
        private readonly BancoService $bancos,
        private readonly AnulacionService $anulaciones,
    ) {}

    /* ── Cuentas ─────────────────────────────────────────────────── */
    public function index(Request $request): JsonResponse
    {
        $cuentas = CuentaBancaria::where('empresa_id', $request->integer('empresa_id'))->with('apartados.movimientos.usuario')
            ->when(! $request->boolean('todas'), fn($q) => $q->where('activo', true))
            ->orderBy('moneda')->orderBy('banco')->orderBy('nombre')
            ->get()->map(fn($c) => $this->cuenta($c));

        return $this->success([
            'cuentas' => $cuentas->values(),
            'totales' => $cuentas->where('activo', true)->groupBy('moneda')->map(fn($g) => round($g->sum('saldo'), 2)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $empresaId = $request->validate(['empresa_id' => ['required', 'integer', 'exists:empresas,id']])['empresa_id'];
        $c = CuentaBancaria::create($this->validarCuenta($request) + ['empresa_id' => $empresaId]);
        return $this->created($this->cuenta($c), 'Cuenta agregada.');
    }

    public function update(Request $request, CuentaBancaria $cuenta): JsonResponse
    {
        $this->verificar($request, $cuenta->empresa_id);
        $datos = $this->validarCuenta($request);
        if ($datos['moneda'] !== $cuenta->moneda && $cuenta->movimientos()->exists()) {
            return $this->error('La cuenta ya tiene movimientos; no se puede cambiar la moneda.', 422);
        }
        $cuenta->update($datos);
        return $this->success($this->cuenta($cuenta), 'Cuenta actualizada.');
    }

    /** Libro de la cuenta con saldo corrido. */
    public function movimientos(Request $request, CuentaBancaria $cuenta): JsonResponse
    {
        $this->verificar($request, $cuenta->empresa_id);
        $desde = $request->input('fecha_desde');
        $hasta = $request->input('fecha_hasta');
        $signo = "CASE WHEN tipo = 'entrada' THEN monto ELSE -monto END";

        $saldoInicial = (float) $cuenta->saldo_inicial;
        if ($desde) {
            $saldoInicial += (float) $cuenta->movimientos()->where('anulado', false)->whereDate('fecha', '<', $desde)
                ->selectRaw("COALESCE(SUM({$signo}), 0) as s")->value('s');
        }

        $movs = $cuenta->movimientos()->with(['usuario:id,nombre', 'categoria:id,nombre', 'abonoVenta:id,venta_id', 'pagoCompra:id,compra_id',
                'pagoTarjeta:id,tarjeta_credito_id', 'devolucionVenta:id,venta_id', 'devolucionCompra:id,compra_id'])
            ->when($desde, fn($q) => $q->whereDate('fecha', '>=', $desde))
            ->when($hasta, fn($q) => $q->whereDate('fecha', '<=', $hasta))
            ->when($request->filled('conciliado'), fn($q) => $q->where('conciliado', $request->boolean('conciliado')))
            ->orderBy('fecha')->orderBy('id')->get();

        // Una transferencia tiene una sola solicitud para sus dos movimientos
        $grupos = MovimientoBanco::whereIn('grupo', $movs->pluck('grupo')->filter())->get(['id', 'grupo'])->groupBy('grupo');
        $anulaciones = $this->anulaciones->ultimas('movimiento_banco', $movs->pluck('id')->concat($grupos->flatten()->pluck('id'))->unique());

        $saldo = $saldoInicial;
        $lista = $movs->map(function ($m) use (&$saldo, $grupos, $anulaciones) {
            $ids = $m->grupo ? $grupos[$m->grupo]->pluck('id') : collect([$m->id]);
            if (! $m->anulado) $saldo += $m->tipo === 'entrada' ? (float) $m->monto : -(float) $m->monto;
            return [
                'id' => $m->id, 'fecha' => $m->fecha->toDateString(), 'tipo' => $m->tipo, 'monto' => (float) $m->monto,
                'descripcion' => $m->descripcion, 'origen' => $m->origen, 'referencia' => $m->referencia,
                'categoria' => $m->categoria?->nombre, 'conciliado' => (bool) $m->conciliado, 'anulado' => (bool) $m->anulado,
                'usuario' => $m->usuario?->nombre, 'saldo' => round($saldo, 2),
                'anulacion' => $ids->map(fn($id) => $anulaciones[$id] ?? null)->filter()
                    ->sortByDesc(fn($a) => $a['estado'] !== 'rechazada')->first(),
                'documento' => self::documento([
                    'venta'   => $m->venta_id ?? $m->abonoVenta?->venta_id ?? $m->devolucionVenta?->venta_id,
                    'compra'  => $m->compra_id ?? $m->pagoCompra?->compra_id ?? $m->devolucionCompra?->compra_id,
                    'tarjeta' => $m->pagoTarjeta?->tarjeta_credito_id,
                    'gasto'   => $m->gasto_id,
                ]),
            ];
        })->reverse()->values();

        $pendientes = $cuenta->movimientos()->where('anulado', false)->where('conciliado', false)
            ->selectRaw("COALESCE(SUM({$signo}), 0) as s, COUNT(*) as n")->first();

        return $this->success([
            'cuenta'        => $this->cuenta($cuenta),
            'saldo_inicial' => round($saldoInicial, 2),
            'movimientos'   => $lista,
            'sin_conciliar' => ['cantidad' => (int) $pendientes->n, 'neto' => round((float) $pendientes->s, 2)],
        ]);
    }

    public function movimiento(Request $request, CuentaBancaria $cuenta): JsonResponse
    {
        $this->verificar($request, $cuenta->empresa_id);
        $datos = $request->validate([
            'tipo'               => ['required', 'in:entrada,salida'],
            'monto'              => ['required', 'numeric', 'min:0.01'],
            'fecha'              => ['nullable', 'date', 'before_or_equal:today'],
            'descripcion'        => ['required', 'string', 'min:3', 'max:255'],
            'categoria_banco_id' => ['nullable', 'integer'],
            'referencia'         => ['nullable', 'string', 'max:100'],
        ]);
        return $this->ejecutar(fn() => $this->bancos->manual($cuenta, $datos, $request->user()->id), 'Movimiento registrado.');
    }

    public function depositoCaja(Request $request, CuentaBancaria $cuenta): JsonResponse
    {
        $this->verificar($request, $cuenta->empresa_id);
        $datos = $request->validate([
            'monto'      => ['required', 'numeric', 'min:0.01'],
            'fecha'      => ['nullable', 'date', 'before_or_equal:today'],
            'referencia' => ['nullable', 'string', 'max:100'],
        ]);
        return $this->ejecutar(fn() => $this->bancos->depositoCaja($cuenta, $datos, $request->user()->id), 'Depósito registrado.');
    }

    public function transferencia(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'cuenta_origen_id'  => ['required', 'integer'],
            'cuenta_destino_id' => ['required', 'integer'],
            'monto'             => ['required', 'numeric', 'min:0.01'],
            'monto_destino'     => ['nullable', 'numeric', 'min:0.01'],
            'fecha'             => ['nullable', 'date', 'before_or_equal:today'],
            'referencia'        => ['nullable', 'string', 'max:100'],
        ]);
        $origen  = CuentaBancaria::findOrFail($datos['cuenta_origen_id']);
        $destino = CuentaBancaria::findOrFail($datos['cuenta_destino_id']);
        $this->verificar($request, $origen->empresa_id);
        $this->verificar($request, $destino->empresa_id);

        return $this->ejecutar(fn() => $this->bancos->transferir($origen, $destino, $datos, $request->user()->id), 'Transferencia registrada.');
    }

    public function anular(Request $request, MovimientoBanco $movimiento): JsonResponse
    {
        $this->verificar($request, $movimiento->empresa_id);
        return $this->anularCon($request, $this->anulaciones, 'movimiento_banco', $movimiento, 'Movimiento anulado.');
    }

    public function conciliar(Request $request, MovimientoBanco $movimiento): JsonResponse
    {
        $this->verificar($request, $movimiento->empresa_id);
        $ok = $request->validate(['conciliado' => ['required', 'boolean']])['conciliado'];
        $movimiento->update(['conciliado' => $ok, 'conciliado_at' => $ok ? now() : null]);
        return $this->success(null);
    }

    /* ── Apartados: montos separados del saldo (reserva, aguinaldo…) ── */
    public function crearApartado(Request $request, CuentaBancaria $cuenta): JsonResponse
    {
        $this->verificar($request, $cuenta->empresa_id);
        $a = DB::transaction(function () use ($request, $cuenta) {
            $a = ApartadoBanco::create($this->validarApartado($request) + ['empresa_id' => $cuenta->empresa_id, 'cuenta_bancaria_id' => $cuenta->id]);
            if ((float) $a->monto > 0) {
                $this->registrarMovimientoApartado($request, $a, 'agregar', (float) $a->monto, 'Monto inicial');
            }
            return $a;
        });
        return $this->created($this->apartado($a), 'Apartado agregado.');
    }

    public function actualizarApartado(Request $request, ApartadoBanco $apartado): JsonResponse
    {
        $this->verificar($request, $apartado->empresa_id);
        $d = $this->validarApartado($request);
        DB::transaction(function () use ($request, $apartado, $d) {
            $diferencia = round((float) $d['monto'] - (float) $apartado->monto, 2);
            $apartado->update($d);
            if ($diferencia != 0) {
                $this->registrarMovimientoApartado($request, $apartado, $diferencia > 0 ? 'agregar' : 'retirar', abs($diferencia), 'Ajuste del monto');
            }
        });
        return $this->success($this->apartado($apartado->fresh()), 'Apartado actualizado.');
    }

    /** Agrega dinero a un apartado o lo retira (lo retirado vuelve al disponible de la cuenta). */
    public function moverApartado(Request $request, ApartadoBanco $apartado): JsonResponse
    {
        $this->verificar($request, $apartado->empresa_id);
        $d = $request->validate([
            'tipo'  => ['required', 'in:agregar,retirar'],
            'monto' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'nota'  => ['nullable', 'string', 'max:255'],
        ], ['monto.gt' => 'Escribe un monto mayor que cero.']);

        $actual = (float) $apartado->monto;
        $monto  = round((float) $d['monto'], 2);
        if ($d['tipo'] === 'retirar' && $monto > $actual + 0.001) {
            return $this->error('No puedes retirar más de lo que tiene el apartado (' . number_format($actual, 2) . ').', 422);
        }

        DB::transaction(function () use ($request, $apartado, $d, $actual, $monto) {
            $apartado->update(['monto' => round($d['tipo'] === 'agregar' ? $actual + $monto : $actual - $monto, 2)]);
            $this->registrarMovimientoApartado($request, $apartado, $d['tipo'], $monto, $d['nota'] ?? null);
        });

        return $this->success($this->apartado($apartado->fresh()), $d['tipo'] === 'agregar' ? 'Monto agregado al apartado.' : 'Monto retirado del apartado.');
    }

    private function registrarMovimientoApartado(Request $request, ApartadoBanco $a, string $tipo, float $monto, ?string $nota): void
    {
        MovimientoApartado::create([
            'apartado_banco_id' => $a->id, 'tipo' => $tipo, 'monto' => $monto, 'saldo' => $a->monto,
            'nota' => $nota, 'usuario_id' => $request->user()?->id,
        ]);
    }

    public function eliminarApartado(Request $request, ApartadoBanco $apartado): JsonResponse
    {
        $this->verificar($request, $apartado->empresa_id);
        $apartado->delete();
        return $this->noContent();
    }

    /**
     * Reporte de bancos de un período (formato de la hoja de bancos): por cada cuenta activa,
     * el remanente al inicio, los movimientos con saldo corrido, el saldo final, sus apartados
     * (montos actuales) y el disponible; al final, totales por moneda.
     */
    public function reporte(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'empresa_id' => ['required', 'integer'],
            'desde'      => ['nullable', 'date'],
            'hasta'      => ['nullable', 'date', 'after_or_equal:desde'],
        ]);
        $hasta = \Carbon\Carbon::parse($datos['hasta'] ?? today());
        $desde = \Carbon\Carbon::parse($datos['desde'] ?? $hasta->copy()->startOfMonth());
        $antes = $desde->copy()->subDay()->toDateString();

        $cuentas = CuentaBancaria::where('empresa_id', $datos['empresa_id'])->where('activo', true)->with('apartados')
            ->orderBy('moneda')->orderBy('banco')->orderBy('nombre')->get()
            ->map(function ($c) use ($desde, $hasta, $antes) {
                $remanente = $c->saldo($antes);
                $saldo = $remanente;
                $movs = $c->movimientos()->with('categoria:id,nombre')->where('anulado', false)
                    ->whereDate('fecha', '>=', $desde->toDateString())->whereDate('fecha', '<=', $hasta->toDateString())
                    ->orderBy('fecha')->orderBy('id')->get()
                    ->map(function ($m) use (&$saldo) {
                        $entrada = $m->tipo === 'entrada';
                        $saldo += $entrada ? (float) $m->monto : -(float) $m->monto;
                        return [
                            'id' => $m->id, 'fecha' => $m->fecha->toDateString(), 'descripcion' => $m->descripcion,
                            'origen' => $m->origen, 'categoria' => $m->categoria?->nombre, 'referencia' => $m->referencia,
                            'ingreso' => $entrada ? (float) $m->monto : 0.0, 'egreso' => $entrada ? 0.0 : (float) $m->monto,
                            'saldo' => round($saldo, 2),
                        ];
                    });
                $apartados = $c->apartados->map(fn($a) => $this->apartado($a))->values();
                $apartado  = round($apartados->sum('monto'), 2);
                $saldo     = round($saldo, 2);

                return [
                    'id' => $c->id, 'banco' => $c->banco, 'nombre' => $c->nombre, 'ultimos4' => $c->ultimos4, 'numero' => $c->numero,
                    'moneda' => $c->moneda, 'etiqueta' => $c->etiqueta(),
                    'remanente' => $remanente, 'movimientos' => $movs->values(),
                    'ingresos' => round($movs->sum('ingreso'), 2), 'egresos' => round($movs->sum('egreso'), 2),
                    'saldo' => $saldo, 'apartados' => $apartados, 'total_apartado' => $apartado,
                    'disponible' => round($saldo - $apartado, 2),
                ];
            });

        $totales = $cuentas->groupBy('moneda')->map(fn($g) => [
            'saldo'      => round($g->sum('saldo'), 2),
            'apartado'   => round($g->sum('total_apartado'), 2),
            'disponible' => round($g->sum('disponible'), 2),
        ]);

        return $this->success([
            'desde' => $desde->toDateString(), 'hasta' => $hasta->toDateString(),
            'cuentas' => $cuentas->values(), 'totales' => $totales,
        ]);
    }

    /* ── Configuración: cuentas por defecto y categorías ──────────── */
    public function configuracion(Request $request): JsonResponse
    {
        $empresaId = $request->integer('empresa_id');
        $this->bancos->categoriasIniciales($empresaId);

        return $this->success([
            'defectos'   => Empresa::find($empresaId)?->config_bancos ?? (object) [],
            'categorias' => CategoriaBanco::where('empresa_id', $empresaId)->orderBy('nombre')->get(['id', 'nombre', 'tipo', 'activo']),
        ]);
    }

    public function guardarConfiguracion(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'empresa_id'              => ['required', 'integer', 'exists:empresas,id'],
            'cuenta_tarjeta_id'       => ['nullable', 'integer'],
            'cuenta_transferencia_id' => ['nullable', 'integer'],
            'cuenta_pagos_id'         => ['nullable', 'integer'],
        ]);
        $empresaId = $datos['empresa_id'];
        unset($datos['empresa_id']);

        try {
            foreach ($datos as $id) $this->bancos->validar($empresaId, $id);
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }

        Empresa::findOrFail($empresaId)->update(['config_bancos' => array_filter($datos)]);
        return $this->success(array_filter($datos), 'Cuentas por defecto guardadas.');
    }

    public function guardarCategoria(Request $request, ?CategoriaBanco $categoria = null): JsonResponse
    {
        $datos = $request->validate([
            'empresa_id' => ['required', 'integer', 'exists:empresas,id'],
            'nombre'     => ['required', 'string', 'max:100'],
            'tipo'       => ['required', 'in:entrada,salida,ambos'],
            'activo'     => ['boolean'],
        ]);
        if ($categoria?->exists) {
            $this->verificar($request, $categoria->empresa_id);
            $categoria->update($datos);
        } else {
            $categoria = CategoriaBanco::create($datos);
        }
        return $this->success($categoria->only(['id', 'nombre', 'tipo', 'activo']));
    }

    /* ── Opciones para selectores (sin saldos) ───────────────────── */
    public function opcionesCuentas(Request $request): JsonResponse
    {
        $empresaId = $request->integer('empresa_id');
        $cuentas = CuentaBancaria::where('empresa_id', $empresaId)->where('activo', true)
            ->when(! $request->boolean('todas_monedas'), fn($q) => $q->where('moneda', 'HNL'))
            ->orderBy('banco')->get();

        return $this->success([
            'cuentas'  => $cuentas->map(fn($c) => ['id' => $c->id, 'etiqueta' => $c->etiqueta(), 'moneda' => $c->moneda])->values(),
            'defectos' => Empresa::find($empresaId)?->config_bancos ?? (object) [],
        ]);
    }

    public function opcionesTarjetas(Request $request): JsonResponse
    {
        return $this->success(TarjetaCredito::where('empresa_id', $request->integer('empresa_id'))->where('activo', true)
            ->orderBy('banco')->get()
            ->map(fn($t) => \App\Http\Resources\TarjetaCreditoResource::resumen($t))->values());
    }

    /* ── Helpers ─────────────────────────────────────────────────── */
    private function ejecutar(callable $fn, string $mensaje): JsonResponse
    {
        try {
            DB::transaction($fn);
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }
        return $this->success(null, $mensaje);
    }

    private function verificar(Request $request, int $empresaId): void
    {
        abort_unless($request->user()->tienePermiso($empresaId, 'finanzas'), 404);
    }

    private function validarCuenta(Request $request): array
    {
        $d = $request->validate([
            'banco'               => ['required', 'string', 'max:100'],
            'nombre'              => ['required', 'string', 'max:100'],
            'tipo'                => ['required', 'in:corriente,ahorro'],
            'ultimos4'            => ['required', 'digits:4'],
            'numero'              => ['nullable', 'string', 'max:40'],
            'moneda'              => ['required', 'in:' . implode(',', BancoService::MONEDAS)],
            'saldo_inicial'       => ['nullable', 'numeric'],
            'fecha_saldo_inicial' => ['nullable', 'date'],
            'comision_pos_pct'    => ['nullable', 'numeric', 'min:0', 'max:20'],
            'activo'              => ['boolean'],
        ], ['ultimos4.digits' => 'Escribe los últimos 4 dígitos de la cuenta.']);
        $d['saldo_inicial'] = $d['saldo_inicial'] ?? 0;
        return $d;
    }

    private function validarApartado(Request $request): array
    {
        return $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'monto'  => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'nota'   => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function apartado(ApartadoBanco $a): array
    {
        return [
            'id' => $a->id, 'nombre' => $a->nombre, 'monto' => (float) $a->monto, 'nota' => $a->nota,
            'movimientos' => $a->relationLoaded('movimientos')
                ? $a->movimientos->take(30)->map(fn($m) => [
                    'id' => $m->id, 'tipo' => $m->tipo, 'monto' => (float) $m->monto, 'saldo' => (float) $m->saldo,
                    'nota' => $m->nota, 'usuario' => $m->usuario?->nombre, 'fecha' => $m->created_at?->toIso8601String(),
                ])->values()
                : [],
        ];
    }

    private function cuenta(CuentaBancaria $c): array
    {
        $saldo    = $c->saldo();
        $apartado = round((float) $c->apartados->sum('monto'), 2);
        return [
            'id' => $c->id, 'banco' => $c->banco, 'nombre' => $c->nombre, 'tipo' => $c->tipo, 'ultimos4' => $c->ultimos4, 'numero' => $c->numero,
            'moneda' => $c->moneda, 'etiqueta' => $c->etiqueta(), 'saldo_inicial' => (float) $c->saldo_inicial,
            'fecha_saldo_inicial' => $c->fecha_saldo_inicial?->toDateString(),
            'comision_pos_pct' => $c->comision_pos_pct !== null ? (float) $c->comision_pos_pct : null,
            'activo' => (bool) $c->activo, 'saldo' => $saldo,
            'apartados' => $c->apartados->map(fn($a) => $this->apartado($a))->values(),
            'total_apartado' => $apartado, 'disponible' => round($saldo - $apartado, 2),
        ];
    }
}
