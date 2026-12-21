<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Dinero que se agrega o se retira de un apartado de banco. */
class MovimientoApartado extends Model
{
    protected $table = 'movimientos_apartado';

    protected $fillable = ['apartado_banco_id', 'tipo', 'monto', 'saldo', 'nota', 'usuario_id'];

    protected function casts(): array
    {
        return ['monto' => 'decimal:2', 'saldo' => 'decimal:2'];
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
