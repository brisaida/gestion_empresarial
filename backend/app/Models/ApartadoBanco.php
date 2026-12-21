<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/** Monto que la empresa separa del saldo de una cuenta (reserva, aguinaldo…). */
class ApartadoBanco extends Model
{
    use Auditable;
    protected $table = 'apartados_banco';

    protected $fillable = ['empresa_id', 'cuenta_bancaria_id', 'nombre', 'monto', 'nota'];

    protected function casts(): array
    {
        return ['monto' => 'decimal:2'];
    }

    public function bitacoraDescripcion(): string
    {
        $c = CuentaBancaria::find($this->cuenta_bancaria_id);
        $moneda = $c?->moneda === 'USD' ? '$' : 'L';
        return "Apartado {$this->nombre} · {$moneda} " . number_format((float) $this->monto, 2) . ($c ? ' · ' . $c->etiqueta() : '');
    }

    public function movimientos()
    {
        return $this->hasMany(MovimientoApartado::class, 'apartado_banco_id')->latest('id');
    }

    public function cuenta()
    {
        return $this->belongsTo(CuentaBancaria::class, 'cuenta_bancaria_id');
    }
}
