<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SolicitudAnulacionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'tipo'           => $this->tipo,
            'descripcion'    => $this->descripcion,
            'monto'          => (float) $this->monto,
            'moneda'         => $this->moneda,
            'fecha_registro' => $this->fecha_registro->toDateString(),
            'motivo'         => $this->motivo,
            'estado'         => $this->estado,
            'solicitante'    => $this->solicitante?->nombre,
            'solicitado_at'  => $this->created_at?->toDateTimeString(),
            'aprobador'      => $this->aprobador?->nombre,
            'resuelto_at'    => $this->resuelto_at?->toDateTimeString(),
            'nota'           => $this->nota_resolucion,
        ];
    }
}
