<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class GastoFijo extends Model
{
    use Auditable;
    protected $table = 'gastos_fijos';

    protected $fillable = [
        'empresa_id', 'nombre', 'categoria_gasto_id', 'proveedor_id', 'beneficiario', 'monto', 'monto_variable',
        'dia_mes', 'metodo_pago', 'cuenta_bancaria_id', 'tarjeta_credito_id', 'tipo_documento', 'activo',
    ];

    protected function casts(): array
    {
        return ['monto' => 'decimal:2', 'monto_variable' => 'boolean', 'activo' => 'boolean', 'dia_mes' => 'integer'];
    }

    public function categoria()
    {
        return $this->belongsTo(CategoriaGasto::class, 'categoria_gasto_id');
    }

    public function proveedor()
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function cuentaBancaria()
    {
        return $this->belongsTo(CuentaBancaria::class);
    }

    public function tarjeta()
    {
        return $this->belongsTo(TarjetaCredito::class, 'tarjeta_credito_id');
    }

    public function gastos()
    {
        return $this->hasMany(Gasto::class);
    }
}
