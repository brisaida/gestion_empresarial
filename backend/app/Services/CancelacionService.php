<?php

namespace App\Services;

use App\Models\Compra;
use App\Models\Venta;
use DomainException;

/** Cancelación de ventas y compras completas. Llamar dentro de DB::transaction(). */
class CancelacionService
{
    public function __construct(
        private readonly CreditoService $credito,
        private readonly InventarioService $inventario,
        private readonly BancoService $bancos,
        private readonly TarjetaService $tarjetas,
    ) {}

    public function validarVenta(Venta $v): void
    {
        if ($v->estado === 'cancelada') throw new DomainException('La venta ya está cancelada.');
        $this->credito->validarCancelarVenta($v);
    }

    public function cancelarVenta(Venta $v, string $motivo, int $usuarioId): void
    {
        $this->validarVenta($v);
        $this->credito->alCancelarVenta($v);
        $v->estado             = 'cancelada';
        $v->cancelada_por      = $usuarioId;
        $v->cancelada_at       = now();
        $v->motivo_cancelacion = $motivo;
        $v->save();

        // Lo vendido vuelve a la bodega de donde salió
        $this->inventario->revertirVenta($v, $usuarioId);
        $this->bancos->anularPor('venta_id', $v->id);
    }

    public function validarCompra(Compra $c): void
    {
        if ($c->estado !== 'pendiente') throw new DomainException('Solo se pueden cancelar compras pendientes.');
        if ($c->pagos()->where('anulado', false)->exists()) {
            throw new DomainException('La compra tiene pagos registrados. Anúlalos antes de cancelarla.');
        }
    }

    public function cancelarCompra(Compra $c, string $motivo, int $usuarioId): void
    {
        $this->validarCompra($c);
        $c->update([
            'estado' => 'cancelada', 'saldo_pendiente' => 0,
            'cancelada_por' => $usuarioId, 'cancelada_at' => now(), 'motivo_cancelacion' => $motivo,
        ]);
        $this->tarjetas->sincronizarCompra($c, $usuarioId);
        $this->bancos->sincronizarCompra($c, null, $usuarioId);
    }
}
