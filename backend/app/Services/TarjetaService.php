<?php

namespace App\Services;

use App\Models\AplicacionPagoTarjeta;
use App\Models\CargoTarjeta;
use App\Models\Compra;
use App\Models\DevolucionCompra;
use App\Models\Gasto;
use App\Models\PagoCompra;
use App\Models\PagoTarjeta;
use App\Models\Requisicion;
use App\Models\TarjetaCredito;
use DomainException;

/**
 * Libro de las tarjetas de crédito de la empresa.
 *
 * Los cargos se generan solos desde requisiciones, compras y pagos a proveedores pagados
 * con tarjeta (metodo_pago = 'tarjeta'). Una compra que viene de una requisición ya cargada
 * a la tarjeta no genera un segundo cargo: se enlaza al de la requisición.
 * Llamar dentro de DB::transaction().
 */
class TarjetaService
{
    public const METODO = 'tarjeta';

    /** @throws DomainException si la tarjeta no es de la empresa o está inactiva */
    public function validar(int $empresaId, ?int $tarjetaId, bool $requerida = true): ?TarjetaCredito
    {
        if (! $tarjetaId) {
            if ($requerida) throw new DomainException('Selecciona con qué tarjeta de crédito se pagó.');
            return null;
        }
        $t = TarjetaCredito::where('empresa_id', $empresaId)->find($tarjetaId);
        if (! $t) throw new DomainException('La tarjeta no pertenece a esta empresa.');
        if (! $t->activo) throw new DomainException("La tarjeta {$t->etiqueta()} está desactivada.");
        return $t;
    }

    /* ── Requisiciones ────────────────────────────────────────────── */
    public function sincronizarRequisicion(Requisicion $r, int $usuarioId): void
    {
        $cargo = CargoTarjeta::where('origen', 'requisicion')->where('requisicion_id', $r->id)->where('anulado', false)->first();

        $aplica = $r->condicion !== 'credito' && $r->metodo_pago === self::METODO
            && $r->tarjeta_credito_id && $r->estado !== 'cancelada' && (float) $r->total > 0;

        if (! $aplica) {
            $cargo?->update(['anulado' => true]);
            return;
        }

        $r->loadMissing('proveedor');
        $datos = [
            'tarjeta_credito_id' => $r->tarjeta_credito_id,
            'fecha'              => $r->fecha_requisicion->toDateString(),
            'monto'              => round((float) $r->total, 2),
            'descripcion'        => "Requisición {$r->numero_requisicion}" . ($r->proveedor ? " · {$r->proveedor->nombre}" : ''),
        ];

        $cargo
            ? $cargo->update($datos)
            : CargoTarjeta::create($datos + [
                'empresa_id' => $r->empresa_id, 'usuario_id' => $usuarioId, 'origen' => 'requisicion', 'requisicion_id' => $r->id,
            ]);
    }

    /** Requisiciones de un proveedor cargadas a tarjeta que aún no tienen compra enlazada. */
    public function requisicionesSinCompra(int $empresaId, ?int $proveedorId)
    {
        return Requisicion::where('empresa_id', $empresaId)
            ->when($proveedorId, fn($q) => $q->where('proveedor_id', $proveedorId))
            ->where('metodo_pago', self::METODO)
            ->where('estado', '!=', 'cancelada')
            ->whereHas('cargosTarjeta', fn($q) => $q->where('anulado', false)->whereNull('compra_id'))
            ->with(['tarjeta', 'proveedor:id,nombre'])
            ->orderByDesc('fecha_requisicion')
            ->get();
    }

    /* ── Compras ──────────────────────────────────────────────────── */
    public function sincronizarCompra(Compra $c, int $usuarioId): void
    {
        $propio = CargoTarjeta::where('origen', 'compra')->where('compra_id', $c->id)->where('anulado', false)->first();
        $deReq  = $c->requisicion_id
            ? CargoTarjeta::where('origen', 'requisicion')->where('requisicion_id', $c->requisicion_id)->where('anulado', false)->first()
            : null;

        $aplica = $c->condicion !== 'credito' && $c->metodo_pago === self::METODO
            && $c->tarjeta_credito_id && $c->estado !== 'cancelada';

        // Liberar enlaces previos con otras requisiciones
        CargoTarjeta::where('origen', 'requisicion')->where('compra_id', $c->id)
            ->when($deReq, fn($q) => $q->where('id', '!=', $deReq->id))
            ->update(['compra_id' => null]);

        if (! $aplica) {
            $propio?->update(['anulado' => true]);
            $deReq?->update(['compra_id' => null]);
            return;
        }

        // Ya se cargó en la requisición: no se vuelve a cargar
        if ($deReq) {
            $deReq->update(['compra_id' => $c->id]);
            $propio?->update(['anulado' => true]);
            return;
        }

        $c->loadMissing('proveedor');
        $datos = [
            'tarjeta_credito_id' => $c->tarjeta_credito_id,
            'fecha'              => $c->fecha_compra->toDateString(),
            'monto'              => round((float) $c->total, 2),
            'descripcion'        => 'Compra ' . ($c->numero_factura ?: "#{$c->id}") . ($c->proveedor ? " · {$c->proveedor->nombre}" : ''),
        ];

        $propio
            ? $propio->update($datos)
            : CargoTarjeta::create($datos + [
                'empresa_id' => $c->empresa_id, 'usuario_id' => $usuarioId, 'origen' => 'compra', 'compra_id' => $c->id,
            ]);
    }

    /** Tarjeta con la que se pagó una compra (la suya o la de su requisición). */
    public function tarjetaDeCompra(Compra $c): ?int
    {
        if ($c->tarjeta_credito_id) return $c->tarjeta_credito_id;
        return CargoTarjeta::where('compra_id', $c->id)->where('anulado', false)->value('tarjeta_credito_id');
    }

    /* ── Pagos a proveedores con tarjeta ──────────────────────────── */
    public function cargarPagoProveedor(PagoCompra $p, int $usuarioId): void
    {
        if ($p->metodo_pago !== self::METODO || ! $p->tarjeta_credito_id) return;
        $p->loadMissing('compra', 'proveedor');
        CargoTarjeta::create([
            'empresa_id'         => $p->empresa_id,
            'tarjeta_credito_id' => $p->tarjeta_credito_id,
            'usuario_id'         => $usuarioId,
            'fecha'              => $p->fecha->toDateString(),
            'monto'              => round((float) $p->monto, 2),
            'descripcion'        => 'Pago a proveedor' . ($p->proveedor ? " {$p->proveedor->nombre}" : '') . ' · factura ' . ($p->compra?->numero_factura ?? "#{$p->compra_id}"),
            'origen'             => 'pago_proveedor',
            'compra_id'          => $p->compra_id,
            'pago_compra_id'     => $p->id,
        ]);
    }

    public function anularPorPagoProveedor(PagoCompra $p): void
    {
        CargoTarjeta::where('pago_compra_id', $p->id)->update(['anulado' => true]);
    }

    /* ── Devoluciones a proveedor reembolsadas a la tarjeta ───────── */
    public function acreditarDevolucion(DevolucionCompra $d, Compra $c, int $usuarioId): void
    {
        $tarjetaId = $this->tarjetaDeCompra($c);
        if (! $tarjetaId) {
            throw new DomainException('Esta compra no se pagó con tarjeta de crédito; elige otra forma de reembolso.');
        }
        CargoTarjeta::create([
            'empresa_id'           => $d->empresa_id,
            'tarjeta_credito_id'   => $tarjetaId,
            'usuario_id'           => $usuarioId,
            'fecha'                => $d->fecha->toDateString(),
            'monto'                => -round((float) $d->reembolsado, 2),
            'descripcion'          => "Devolución {$d->numero} · compra " . ($c->numero_factura ?? "#{$c->id}"),
            'origen'               => 'devolucion',
            'compra_id'            => $c->id,
            'devolucion_compra_id' => $d->id,
        ]);
    }

    /* ── Gastos pagados con tarjeta ───────────────────────────────── */
    public function cargarGasto(Gasto $g, int $usuarioId): void
    {
        if ($g->metodo_pago !== self::METODO || ! $g->tarjeta_credito_id) return;
        $g->loadMissing('categoria', 'proveedor');
        CargoTarjeta::create([
            'empresa_id'         => $g->empresa_id,
            'tarjeta_credito_id' => $g->tarjeta_credito_id,
            'usuario_id'         => $usuarioId,
            'fecha'              => $g->fecha->toDateString(),
            'monto'              => round((float) $g->total, 2),
            'descripcion'        => mb_substr("Gasto {$g->numero} · " . ($g->categoria?->nombre ?? 'Gasto') . ($g->pagadoA() ? " · {$g->pagadoA()}" : ''), 0, 255),
            'origen'             => 'gasto',
            'gasto_id'           => $g->id,
        ]);
    }

    public function anularPorGasto(Gasto $g): void
    {
        CargoTarjeta::where('gasto_id', $g->id)->where('anulado', false)->update(['anulado' => true]);
    }

    /* ── Qué cargos están pagados ──────────────────────────────────── */
    /**
     * Cuánto se ha pagado y cuánto falta de cada cargo de la tarjeta (sin anulados, monto > 0).
     * Primero cuentan los pagos aplicados a un cargo concreto; lo que sobra de los pagos y los
     * créditos (cargos negativos) cubren los cargos más antiguos primero.
     *
     * @return array<int, array{aplicado: float, pendiente: float}>  por id de cargo
     */
    public function estadoCargos(TarjetaCredito $t): array
    {
        $cargos = CargoTarjeta::where('tarjeta_credito_id', $t->id)->where('anulado', false)
            ->orderBy('fecha')->orderBy('id')->get(['id', 'monto']);
        $positivos = $cargos->filter(fn($c) => (float) $c->monto > 0);
        $creditos  = -(float) $cargos->filter(fn($c) => (float) $c->monto < 0)->sum('monto');
        $pagado    = (float) PagoTarjeta::where('tarjeta_credito_id', $t->id)->where('anulado', false)->sum('monto');

        $aplicadoPorCargo = AplicacionPagoTarjeta::whereIn('cargo_tarjeta_id', $positivos->pluck('id'))
            ->whereHas('pago', fn($q) => $q->where('anulado', false))
            ->groupBy('cargo_tarjeta_id')->selectRaw('cargo_tarjeta_id, sum(monto) as total')
            ->pluck('total', 'cargo_tarjeta_id');

        $estado = [];
        $usado  = 0.0;
        foreach ($positivos as $c) {
            $aplicado = min((float) $c->monto, (float) ($aplicadoPorCargo[$c->id] ?? 0));
            $usado += $aplicado;
            $estado[$c->id] = ['aplicado' => $aplicado, 'monto' => (float) $c->monto];
        }

        // Lo que queda libre de los pagos, más los créditos, cubre lo más antiguo primero
        $libre = round(max(0, $pagado - $usado) + $creditos, 2);
        foreach ($estado as $id => $e) {
            $falta = round($e['monto'] - $e['aplicado'], 2);
            $cubre = min($falta, $libre);
            $libre = round($libre - $cubre, 2);
            $aplicado = round($e['aplicado'] + $cubre, 2);
            $estado[$id] = ['aplicado' => $aplicado, 'pendiente' => round($e['monto'] - $aplicado, 2)];
        }

        return $estado;
    }

    /* ── Pagos al banco y cargos manuales ─────────────────────────── */
    /**
     * $datos['aplicaciones'] (opcional): [['cargo_tarjeta_id' => id, 'monto' => x], …]
     * para aplicar el pago a cargos concretos. Lo que no se aplique cubre lo más antiguo.
     *
     * @throws DomainException si un cargo no es de la tarjeta o se aplica más de lo que falta
     */
    public function registrarPago(TarjetaCredito $t, array $datos, int $usuarioId): PagoTarjeta
    {
        $metodo = $datos['metodo_pago'] ?? 'transferencia';
        $monto  = round((float) $datos['monto'], 2);
        $aplicaciones = collect($datos['aplicaciones'] ?? [])
            ->map(fn($a) => ['cargo_tarjeta_id' => (int) $a['cargo_tarjeta_id'], 'monto' => round((float) $a['monto'], 2)])
            ->filter(fn($a) => $a['monto'] > 0)
            ->groupBy('cargo_tarjeta_id')->map(fn($g, $id) => ['cargo_tarjeta_id' => (int) $id, 'monto' => round($g->sum('monto'), 2)])
            ->values();

        if ($aplicaciones->isNotEmpty()) {
            if (round($aplicaciones->sum('monto'), 2) > $monto) {
                throw new DomainException('Lo aplicado a los cargos (L ' . number_format($aplicaciones->sum('monto'), 2) . ') es más que el monto del pago.');
            }
            $estado = $this->estadoCargos($t);
            $cargos = CargoTarjeta::whereIn('id', $aplicaciones->pluck('cargo_tarjeta_id'))->get()->keyBy('id');
            foreach ($aplicaciones as $a) {
                $c = $cargos[$a['cargo_tarjeta_id']] ?? null;
                if (! $c || (int) $c->tarjeta_credito_id !== $t->id || $c->anulado || (float) $c->monto <= 0) {
                    throw new DomainException('Uno de los cargos elegidos no es de esta tarjeta o está anulado.');
                }
                $falta = $estado[$c->id]['pendiente'] ?? 0;
                if ($a['monto'] > $falta + 0.001) {
                    throw new DomainException("Al cargo \"{$c->descripcion}\" solo le falta L " . number_format($falta, 2) . '.');
                }
            }
        }

        $pago = PagoTarjeta::create([
            'empresa_id'         => $t->empresa_id,
            'tarjeta_credito_id' => $t->id,
            'usuario_id'         => $usuarioId,
            'fecha'              => $datos['fecha'] ?? today()->toDateString(),
            'monto'              => $monto,
            'metodo_pago'        => $metodo,
            'desde_caja'         => $metodo === 'efectivo' && (bool) ($datos['desde_caja'] ?? false),
            'referencia'         => $datos['referencia'] ?? null,
            'observaciones'      => $datos['observaciones'] ?? null,
        ]);
        foreach ($aplicaciones as $a) {
            $pago->aplicaciones()->create($a);
        }
        app(BancoService::class)->registrarPagoTarjeta($pago, $datos['cuenta_bancaria_id'] ?? null, $usuarioId);
        return $pago;
    }

    public function validarAnularPago(PagoTarjeta $p): void
    {
        if ($p->anulado) throw new DomainException('El pago ya está anulado.');
    }

    public function anularPago(PagoTarjeta $p, int $usuarioId): void
    {
        $this->validarAnularPago($p);
        $p->update(['anulado' => true, 'anulado_por' => $usuarioId, 'anulado_at' => now()]);
        app(BancoService::class)->anularPor('pago_tarjeta_id', $p->id);
    }

    public function cargoManual(TarjetaCredito $t, array $datos, int $usuarioId): CargoTarjeta
    {
        return CargoTarjeta::create([
            'empresa_id'         => $t->empresa_id,
            'tarjeta_credito_id' => $t->id,
            'usuario_id'         => $usuarioId,
            'fecha'              => $datos['fecha'] ?? today()->toDateString(),
            'monto'              => round((float) $datos['monto'], 2),
            'descripcion'        => $datos['descripcion'],
            'origen'             => 'manual',
        ]);
    }

    public function validarAnularCargo(CargoTarjeta $c): void
    {
        if ($c->anulado) throw new DomainException('El cargo ya está anulado.');
        if ($c->origen !== 'manual') {
            throw new DomainException('Este cargo viene de una requisición, compra, pago o gasto; corrígelo desde ese documento.');
        }
    }

    public function anularCargo(CargoTarjeta $c): void
    {
        $this->validarAnularCargo($c);
        $c->update(['anulado' => true]);
    }
}
