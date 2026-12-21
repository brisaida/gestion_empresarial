<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Parte de un pago de tarjeta aplicada a un cargo concreto. */
class AplicacionPagoTarjeta extends Model
{
    protected $table = 'aplicaciones_pago_tarjeta';

    protected $fillable = ['pago_tarjeta_id', 'cargo_tarjeta_id', 'monto'];

    protected function casts(): array
    {
        return ['monto' => 'decimal:2'];
    }

    public function pago()
    {
        return $this->belongsTo(PagoTarjeta::class, 'pago_tarjeta_id');
    }

    public function cargo()
    {
        return $this->belongsTo(CargoTarjeta::class, 'cargo_tarjeta_id');
    }
}
