<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/** Solicitud para anular un pago o cargo de tarjeta, o un movimiento de banco. */
class SolicitudAnulacion extends Model
{
    use Auditable;

    protected $table = 'solicitudes_anulacion';

    protected $fillable = [
        'empresa_id', 'tipo', 'registro_id', 'descripcion', 'monto', 'moneda', 'fecha_registro', 'motivo',
        'estado', 'solicitado_por', 'resuelto_por', 'resuelto_at', 'nota_resolucion',
    ];

    protected function casts(): array
    {
        return ['monto' => 'decimal:2', 'fecha_registro' => 'date', 'resuelto_at' => 'datetime'];
    }

    public function bitacoraDescripcion(): string
    {
        return "Anulación de {$this->descripcion}";
    }

    /** Lo que muestran las listas de documentos y movimientos. */
    public function resumen(): array
    {
        return [
            'estado' => $this->estado, 'motivo' => $this->motivo, 'solicitante' => $this->solicitante?->nombre,
            'aprobador' => $this->aprobador?->nombre, 'nota' => $this->nota_resolucion,
        ];
    }

    public function solicitante()
    {
        return $this->belongsTo(User::class, 'solicitado_por');
    }

    public function aprobador()
    {
        return $this->belongsTo(User::class, 'resuelto_por');
    }
}
