<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class MovimientoCaja extends Model
{
    use Auditable;
    protected $table = 'movimientos_caja';

    protected $fillable = [
        'empresa_id', 'sesion_caja_id', 'usuario_id', 'tipo', 'concepto', 'monto', 'descripcion',
        'anulado', 'anulado_por', 'anulado_at', 'motivo_anulacion',
    ];

    protected function casts(): array
    {
        return ['monto' => 'decimal:2', 'anulado' => 'boolean', 'anulado_at' => 'datetime'];
    }

    public function sesion()
    {
        return $this->belongsTo(SesionCaja::class, 'sesion_caja_id');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
