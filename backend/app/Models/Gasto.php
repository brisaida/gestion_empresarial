<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\TieneAnulacion;
use Illuminate\Database\Eloquent\Model;

class Gasto extends Model
{
    use Auditable;
    use TieneAnulacion;
    protected $table = 'gastos';

    protected $fillable = [
        'empresa_id', 'usuario_id', 'numero', 'fecha', 'categoria_gasto_id', 'proveedor_id', 'beneficiario',
        'descripcion', 'tipo_documento', 'numero_documento', 'cai', 'rtn', 'subtotal', 'isv', 'total',
        'metodo_pago', 'sesion_caja_id', 'cuenta_bancaria_id', 'tarjeta_credito_id', 'referencia', 'adjunto',
        'observaciones', 'anulado', 'anulado_por', 'anulado_at', 'motivo_anulacion', 'gasto_fijo_id', 'periodo',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date', 'subtotal' => 'decimal:2', 'isv' => 'decimal:2', 'total' => 'decimal:2',
            'anulado' => 'boolean', 'anulado_at' => 'datetime',
        ];
    }

    /** A quién se le pagó: el proveedor del catálogo o el nombre libre. */
    public function pagadoA(): ?string
    {
        return $this->proveedor?->nombre ?? $this->beneficiario;
    }

    public function categoria()
    {
        return $this->belongsTo(CategoriaGasto::class, 'categoria_gasto_id');
    }

    public function proveedor()
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function anuladoPor()
    {
        return $this->belongsTo(User::class, 'anulado_por');
    }

    public function cuentaBancaria()
    {
        return $this->belongsTo(CuentaBancaria::class);
    }

    public function tarjeta()
    {
        return $this->belongsTo(TarjetaCredito::class, 'tarjeta_credito_id');
    }

    public function gastoFijo()
    {
        return $this->belongsTo(GastoFijo::class);
    }

    public function sesionCaja()
    {
        return $this->belongsTo(SesionCaja::class);
    }
}
