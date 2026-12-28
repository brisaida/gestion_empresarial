<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class MovimientoBanco extends Model
{
    use Auditable;

    /** Bitácora: solo los movimientos hechos a mano (los demás vienen de ventas, compras o pagos) */
    public function bitacoraDebeRegistrar(string $evento): bool
    {
        return in_array($this->origen, ['manual', 'deposito_caja', 'transferencia'], true);
    }

    protected $table = 'movimientos_banco';

    protected $fillable = [
        'empresa_id', 'cuenta_bancaria_id', 'usuario_id', 'fecha', 'tipo', 'monto', 'descripcion', 'origen',
        'referencia', 'categoria_banco_id', 'venta_id', 'abono_venta_id', 'compra_id', 'pago_compra_id',
        'pago_tarjeta_id', 'devolucion_venta_id', 'devolucion_compra_id', 'grupo', 'desde_caja',
        'conciliado', 'conciliado_at', 'anulado', 'gasto_id',
    ];

    protected function casts(): array
    {
        return [
            'fecha'         => 'date',
            'monto'         => 'decimal:2',
            'desde_caja'    => 'boolean',
            'conciliado'    => 'boolean',
            'conciliado_at' => 'datetime',
            'anulado'       => 'boolean',
        ];
    }

    public function cuenta()
    {
        return $this->belongsTo(CuentaBancaria::class, 'cuenta_bancaria_id');
    }

    public function abonoVenta()
    {
        return $this->belongsTo(AbonoVenta::class);
    }

    public function pagoCompra()
    {
        return $this->belongsTo(PagoCompra::class);
    }

    public function pagoTarjeta()
    {
        return $this->belongsTo(PagoTarjeta::class);
    }

    public function devolucionVenta()
    {
        return $this->belongsTo(DevolucionVenta::class);
    }

    public function devolucionCompra()
    {
        return $this->belongsTo(DevolucionCompra::class);
    }

    public function categoria()
    {
        return $this->belongsTo(CategoriaBanco::class, 'categoria_banco_id');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
