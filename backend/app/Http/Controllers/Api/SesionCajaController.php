<?php

namespace App\Http\Controllers\Api;

use App\Models\AbonoVenta;
use App\Models\DevolucionCompra;
use App\Models\DevolucionVenta;
use App\Models\Gasto;
use App\Models\PagoCompra;
use App\Models\PagoTarjeta;
use App\Models\MovimientoBanco;
use App\Models\MovimientoCaja;
use App\Models\SesionCaja;
use App\Models\Venta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SesionCajaController extends ApiController
{
    /* ── Sesión activa + resumen en vivo ── */
    public function actual(Request $request): JsonResponse
    {
        $empresaId = $request->integer('empresa_id');

        $sesion = SesionCaja::with('usuario')
            ->where('empresa_id', $empresaId)
            ->where('estado', 'abierta')
            ->latest('fecha_apertura')
            ->first();

        if (! $sesion) {
            return response()->json(['success' => true, 'data' => null]);
        }

        return response()->json([
            'success' => true,
            'data'    => array_merge($this->formatSesion($sesion), [
                'resumen'     => $this->calcularResumen($sesion),
                'movimientos' => $this->movimientosEfectivo($sesion),
            ]),
        ]);
    }

    /* ── Abrir sesión ── */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'empresa_id'    => ['required', 'integer', 'exists:empresas,id'],
            'monto_inicial' => ['required', 'numeric', 'min:0'],
        ]);

        $abierta = SesionCaja::where('empresa_id', $validated['empresa_id'])
            ->where('estado', 'abierta')->exists();

        if ($abierta) {
            return $this->error('Ya hay una sesión de caja abierta.', 422);
        }

        $sesion = SesionCaja::create([
            'empresa_id'     => $validated['empresa_id'],
            'usuario_id'     => $request->user()->id,
            'monto_inicial'  => $validated['monto_inicial'],
            'estado'         => 'abierta',
            'fecha_apertura' => now(),
        ]);

        $sesion->load('usuario');

        return $this->created(array_merge($this->formatSesion($sesion), [
            'resumen' => $this->calcularResumen($sesion),
        ]));
    }

    /* ── Cerrar sesión ── */
    public function cerrar(Request $request, SesionCaja $sesion): JsonResponse
    {
        abort_unless($request->user()->tienePermiso($sesion->empresa_id, 'ventas'), 404);
        if ($sesion->estado !== 'abierta') {
            return $this->error('Esta sesión ya está cerrada.', 422);
        }

        $validated = $request->validate([
            'monto_cierre'  => ['required', 'numeric', 'min:0'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
        ]);

        $resumen      = $this->calcularResumen($sesion);
        $efectivoEsperado = $resumen['efectivo_esperado'];
        $diferencia   = $validated['monto_cierre'] - $efectivoEsperado;

        $sesion->update([
            'monto_cierre'       => $validated['monto_cierre'],
            'diferencia'         => $diferencia,
            'total_ventas'       => $resumen['total_ventas'],
            'total_efectivo'     => $resumen['por_metodo']['efectivo'],
            'total_tarjeta'      => $resumen['por_metodo']['tarjeta'],
            'total_transferencia' => $resumen['por_metodo']['transferencia'],
            'total_mixto'        => $resumen['por_metodo']['mixto'],
            'cantidad_ventas'    => $resumen['cantidad_ventas'],
            'total_credito'      => $resumen['credito']['total'],
            'total_abonos'       => $resumen['abonos']['total'],
            'total_abonos_efectivo' => $resumen['abonos']['por_metodo']['efectivo'],
            'total_pagos_proveedores' => $resumen['pagos_proveedores']['total'],
            'total_reembolsos_clientes'    => $resumen['reembolsos']['clientes'],
            'total_reembolsos_proveedores' => $resumen['reembolsos']['proveedores'],
            'total_pagos_tarjetas'         => $resumen['pagos_tarjetas'],
            'total_depositos_banco'        => $resumen['depositos_banco'],
            'total_gastos'                 => $resumen['gastos'],
            'total_retiros'                => $resumen['retiros'],
            'total_entradas'               => $resumen['entradas'],
            'estado'             => 'cerrada',
            'fecha_cierre'       => now(),
            'observaciones'      => $validated['observaciones'] ?? null,
        ]);

        $sesion->load('usuario');

        return response()->json([
            'success' => true,
            'message' => 'Sesión cerrada correctamente.',
            'data'    => $this->formatSesion($sesion),
        ]);
    }

    /* ── Historial ── */
    public function index(Request $request): JsonResponse
    {
        $data = SesionCaja::with('usuario')
            ->where('empresa_id', $request->integer('empresa_id'))
            ->orderByDesc('fecha_apertura')
            ->paginate($request->integer('per_page', 15));

        return response()->json([
            'success' => true,
            'data'    => $data->map(fn($s) => $this->formatSesion($s)),
            'meta'    => ['total' => $data->total(), 'last_page' => $data->lastPage(), 'current_page' => $data->currentPage()],
        ]);
    }

    /* ── Detalle de sesión cerrada ── */
    public function show(SesionCaja $sesion): JsonResponse
    {
        abort_unless(request()->user()->tienePermiso($sesion->empresa_id, 'ventas|finanzas'), 404);
        $sesion->load('usuario');
        $data = $this->formatSesion($sesion);
        if ($sesion->estado === 'abierta') {
            $data['resumen'] = $this->calcularResumen($sesion);
        }
        $data['movimientos'] = $this->movimientosEfectivo($sesion);
        return response()->json(['success' => true, 'data' => $data]);
    }

    /* ── Helpers ── */

    /** Gastos de caja, retiros y entradas de la sesión, del más reciente al más antiguo. */
    public static function movimientosEfectivo(SesionCaja $sesion): array
    {
        $gastos = Gasto::with(['ultimaAnulacion', 'categoria:id,nombre', 'usuario:id,nombre', 'proveedor:id,nombre'])
            ->where('sesion_caja_id', $sesion->id)->get()
            ->map(fn($g) => [
                'clase' => 'gasto', 'id' => $g->id, 'tipo' => 'salida', 'concepto' => 'gasto',
                'monto' => (float) $g->total, 'numero' => $g->numero, 'categoria' => $g->categoria?->nombre,
                'descripcion' => $g->descripcion . ($g->pagadoA() ? " · {$g->pagadoA()}" : ''),
                'anulado' => (bool) $g->anulado, 'motivo_anulacion' => $g->motivo_anulacion,
                'anulacion' => $g->ultimaAnulacion?->resumen(),
                'usuario' => $g->usuario?->nombre, 'creado' => $g->created_at?->toDateTimeString(),
            ]);
        $movs = MovimientoCaja::with('usuario:id,nombre')->where('sesion_caja_id', $sesion->id)->get()
            ->map(fn($m) => [
                'clase' => 'movimiento', 'id' => $m->id, 'tipo' => $m->tipo, 'concepto' => $m->concepto,
                'monto' => (float) $m->monto, 'numero' => null, 'categoria' => null, 'descripcion' => $m->descripcion,
                'anulado' => (bool) $m->anulado, 'motivo_anulacion' => $m->motivo_anulacion,
                'usuario' => $m->usuario?->nombre, 'creado' => $m->created_at?->toDateTimeString(),
            ]);
        return $gastos->concat($movs)->sortByDesc('creado')->values()->all();
    }

    private function calcularResumen(SesionCaja $sesion): array
    {
        $enSesion = fn($q) => $q->where('created_at', '>=', $sesion->fecha_apertura)
            ->when($sesion->fecha_cierre, fn($q) => $q->where('created_at', '<=', $sesion->fecha_cierre));

        // Solo las ventas de contado entran a caja; las de crédito se cobran con abonos
        $ventas = Venta::where('empresa_id', $sesion->empresa_id)
            ->where('estado', 'completada')
            ->where('condicion', '!=', 'credito')
            ->tap($enSesion)
            ->selectRaw('metodo_pago, SUM(total) as total, COUNT(*) as cantidad')
            ->groupBy('metodo_pago')
            ->get()
            ->keyBy('metodo_pago');

        $credito = Venta::where('empresa_id', $sesion->empresa_id)
            ->where('estado', 'completada')
            ->where('condicion', 'credito')
            ->tap($enSesion)
            ->selectRaw('COALESCE(SUM(total), 0) as total, COUNT(*) as cantidad')
            ->first();

        $abonos = AbonoVenta::where('empresa_id', $sesion->empresa_id)
            ->where('anulado', false)
            ->tap($enSesion)
            ->selectRaw('metodo_pago, SUM(monto) as total, COUNT(*) as cantidad')
            ->groupBy('metodo_pago')
            ->get()
            ->keyBy('metodo_pago');

        // Pagos a proveedores hechos con efectivo de la caja
        $pagosProv = PagoCompra::where('empresa_id', $sesion->empresa_id)
            ->where('anulado', false)
            ->where('desde_caja', true)
            ->tap($enSesion)
            ->selectRaw('COALESCE(SUM(monto), 0) as total, COUNT(*) as cantidad')
            ->first();
        $pagosProvTotal = (float) ($pagosProv->total ?? 0);

        // Pagos de tarjetas de crédito al banco hechos con efectivo de la caja
        $pagosTarjetas = (float) PagoTarjeta::where('empresa_id', $sesion->empresa_id)
            ->where('anulado', false)->where('desde_caja', true)->tap($enSesion)->sum('monto');

        // Efectivo de la caja depositado al banco
        $depositos = (float) MovimientoBanco::where('empresa_id', $sesion->empresa_id)
            ->where('anulado', false)->where('desde_caja', true)->tap($enSesion)->sum('monto');

        // Reembolsos en efectivo por devoluciones: a clientes sale de caja, de proveedores entra
        $reembClientes = (float) DevolucionVenta::where('empresa_id', $sesion->empresa_id)
            ->where('desde_caja', true)->tap($enSesion)->sum('reembolsado');
        $reembProveedores = (float) DevolucionCompra::where('empresa_id', $sesion->empresa_id)
            ->where('desde_caja', true)->tap($enSesion)->sum('reembolsado');

        // Gastos pagados con efectivo de esta caja
        $gastos = (float) Gasto::where('sesion_caja_id', $sesion->id)->where('anulado', false)->sum('total');

        // Retiros y entradas de efectivo que no son gasto
        $movCaja  = MovimientoCaja::where('sesion_caja_id', $sesion->id)->where('anulado', false)
            ->selectRaw('tipo, SUM(monto) as total')->groupBy('tipo')->pluck('total', 'tipo');
        $retiros  = (float) ($movCaja['salida'] ?? 0);
        $entradas = (float) ($movCaja['entrada'] ?? 0);

        $por_metodo = [
            'efectivo'      => (float) ($ventas['efectivo']->total      ?? 0),
            'tarjeta'       => (float) ($ventas['tarjeta']->total       ?? 0),
            'transferencia' => (float) ($ventas['transferencia']->total  ?? 0),
            'mixto'         => (float) ($ventas['mixto']->total         ?? 0),
        ];

        $abonosPorMetodo = [
            'efectivo'      => (float) ($abonos['efectivo']->total      ?? 0),
            'tarjeta'       => (float) ($abonos['tarjeta']->total       ?? 0),
            'transferencia' => (float) ($abonos['transferencia']->total ?? 0),
            'cheque'        => (float) ($abonos['cheque']->total        ?? 0),
        ];

        $totalVentas   = array_sum($por_metodo);
        $cantidadTotal = $ventas->sum('cantidad');

        return [
            'total_ventas'      => $totalVentas,
            'cantidad_ventas'   => (int) $cantidadTotal,
            'por_metodo'        => $por_metodo,
            'credito'           => ['total' => (float) ($credito->total ?? 0), 'cantidad' => (int) ($credito->cantidad ?? 0)],
            'abonos'            => [
                'total'      => array_sum($abonosPorMetodo),
                'cantidad'   => (int) $abonos->sum('cantidad'),
                'por_metodo' => $abonosPorMetodo,
            ],
            'pagos_proveedores' => ['total' => $pagosProvTotal, 'cantidad' => (int) ($pagosProv->cantidad ?? 0)],
            'reembolsos'        => ['clientes' => round($reembClientes, 2), 'proveedores' => round($reembProveedores, 2)],
            'pagos_tarjetas'    => round($pagosTarjetas, 2),
            'depositos_banco'   => round($depositos, 2),
            'gastos'            => round($gastos, 2),
            'retiros'           => round($retiros, 2),
            'entradas'          => round($entradas, 2),
            'efectivo_esperado' => (float) $sesion->monto_inicial + $por_metodo['efectivo'] + $abonosPorMetodo['efectivo']
                - $pagosProvTotal - $reembClientes + $reembProveedores - $pagosTarjetas - $depositos - $gastos - $retiros + $entradas,
        ];
    }

    private function formatSesion(SesionCaja $s): array
    {
        return [
            'id'                  => $s->id,
            'empresa_id'          => $s->empresa_id,
            'usuario'             => $s->usuario ? ['id' => $s->usuario->id, 'nombre' => $s->usuario->nombre] : null,
            'monto_inicial'       => (float) $s->monto_inicial,
            'monto_cierre'        => $s->monto_cierre !== null ? (float) $s->monto_cierre : null,
            'diferencia'          => $s->diferencia !== null ? (float) $s->diferencia : null,
            'total_ventas'        => $s->total_ventas !== null ? (float) $s->total_ventas : null,
            'total_efectivo'      => $s->total_efectivo !== null ? (float) $s->total_efectivo : null,
            'total_tarjeta'       => $s->total_tarjeta !== null ? (float) $s->total_tarjeta : null,
            'total_transferencia' => $s->total_transferencia !== null ? (float) $s->total_transferencia : null,
            'total_mixto'         => $s->total_mixto !== null ? (float) $s->total_mixto : null,
            'cantidad_ventas'     => $s->cantidad_ventas,
            'total_credito'       => $s->total_credito !== null ? (float) $s->total_credito : null,
            'total_abonos'        => $s->total_abonos !== null ? (float) $s->total_abonos : null,
            'total_abonos_efectivo' => $s->total_abonos_efectivo !== null ? (float) $s->total_abonos_efectivo : null,
            'total_pagos_proveedores' => $s->total_pagos_proveedores !== null ? (float) $s->total_pagos_proveedores : null,
            'total_reembolsos_clientes'    => $s->total_reembolsos_clientes !== null ? (float) $s->total_reembolsos_clientes : null,
            'total_reembolsos_proveedores' => $s->total_reembolsos_proveedores !== null ? (float) $s->total_reembolsos_proveedores : null,
            'total_pagos_tarjetas'         => $s->total_pagos_tarjetas !== null ? (float) $s->total_pagos_tarjetas : null,
            'total_depositos_banco'        => $s->total_depositos_banco !== null ? (float) $s->total_depositos_banco : null,
            'total_gastos'                 => $s->total_gastos !== null ? (float) $s->total_gastos : null,
            'total_retiros'                => $s->total_retiros !== null ? (float) $s->total_retiros : null,
            'total_entradas'               => $s->total_entradas !== null ? (float) $s->total_entradas : null,
            'estado'              => $s->estado,
            'fecha_apertura'      => $s->fecha_apertura?->toDateTimeString(),
            'fecha_cierre'        => $s->fecha_cierre?->toDateTimeString(),
            'observaciones'       => $s->observaciones,
        ];
    }
}
