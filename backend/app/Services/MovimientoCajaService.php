<?php

namespace App\Services;

use App\Models\Gasto;
use App\Models\MovimientoCaja;
use App\Models\SesionCaja;
use DomainException;

/**
 * Efectivo que sale o entra de la caja abierta: retiros, fondo y gastos pagados desde caja.
 * Desde la caja solo se anula mientras la sesión sigue abierta; después, el cierre ya quedó
 * congelado (un gasto de caja cerrada se anula desde Finanzas → Gastos).
 * Llamar dentro de DB::transaction().
 */
class MovimientoCajaService
{
    public const CONCEPTOS = ['retiro' => 'salida', 'fondo' => 'entrada', 'otro' => null];

    public function __construct(private readonly GastoService $gastos) {}

    /** @param array $d tipo (entrada|salida), concepto, monto, descripcion */
    public function registrar(SesionCaja $sesion, array $d, int $usuarioId): MovimientoCaja
    {
        $this->exigirAbierta($sesion);

        $tipo = self::CONCEPTOS[$d['concepto']] ?? $d['tipo'] ?? null;
        if (! in_array($tipo, ['entrada', 'salida'], true)) throw new DomainException('Indica si el efectivo entra o sale de la caja.');

        return MovimientoCaja::create([
            'empresa_id'     => $sesion->empresa_id,
            'sesion_caja_id' => $sesion->id,
            'usuario_id'     => $usuarioId,
            'tipo'           => $tipo,
            'concepto'       => $d['concepto'],
            'monto'          => round((float) $d['monto'], 2),
            'descripcion'    => $d['descripcion'],
        ]);
    }

    /** Gasto pagado con efectivo de esta caja. */
    public function registrarGasto(SesionCaja $sesion, array $d, int $usuarioId): Gasto
    {
        $this->exigirAbierta($sesion);
        return $this->gastos->registrar([
            'empresa_id'  => $sesion->empresa_id,
            'metodo_pago' => 'efectivo',
            'desde_caja'  => true,
        ] + $d, $usuarioId);
    }

    public function anular(MovimientoCaja $m, string $motivo, int $usuarioId): void
    {
        if ($m->anulado) throw new DomainException('El movimiento ya está anulado.');
        $this->exigirAbierta($m->sesion);
        $m->update(['anulado' => true, 'anulado_por' => $usuarioId, 'anulado_at' => now(), 'motivo_anulacion' => $motivo]);
    }

    /** Desde la caja solo se anulan sus gastos y con la sesión abierta (la anulación va por AnulacionService). */
    public function validarAnularGasto(Gasto $g): void
    {
        if (! $g->sesion_caja_id) throw new DomainException('Este gasto no salió de la caja; anúlalo desde Finanzas → Gastos.');
        $this->exigirAbierta($g->sesionCaja);
    }

    private function exigirAbierta(SesionCaja $sesion): void
    {
        if ($sesion->estado !== 'abierta') {
            throw new DomainException('La sesión de caja ya está cerrada; su cierre no se puede cambiar.');
        }
    }
}
