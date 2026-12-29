<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GastoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                 => $this->id,
            'numero'             => $this->numero,
            'fecha'              => $this->fecha?->toDateString(),
            'categoria_gasto_id' => $this->categoria_gasto_id,
            'categoria'          => $this->whenLoaded('categoria', fn() => $this->categoria?->nombre),
            'proveedor_id'       => $this->proveedor_id,
            'proveedor'          => $this->whenLoaded('proveedor', fn() => $this->proveedor?->nombre),
            'beneficiario'       => $this->beneficiario,
            'pagado_a'           => $this->pagadoA(),
            'descripcion'        => $this->descripcion,
            'tipo_documento'     => $this->tipo_documento,
            'numero_documento'   => $this->numero_documento,
            'cai'                => $this->cai,
            'rtn'                => $this->rtn,
            'subtotal'           => (float) $this->subtotal,
            'isv'                => (float) $this->isv,
            'total'              => (float) $this->total,
            'metodo_pago'        => $this->metodo_pago,
            'desde_caja'         => $this->sesion_caja_id !== null,
            'sesion_caja_id'     => $this->sesion_caja_id,
            'cuenta_bancaria_id' => $this->cuenta_bancaria_id,
            'cuenta_bancaria'    => $this->whenLoaded('cuentaBancaria', fn() => $this->cuentaBancaria?->etiqueta()),
            'tarjeta_credito_id' => $this->tarjeta_credito_id,
            'tarjeta'            => $this->whenLoaded('tarjeta', fn() => $this->tarjeta?->etiqueta()),
            'referencia'         => $this->referencia,
            'adjunto_url'        => $this->adjunto ? '/storage/' . $this->adjunto : null,
            'observaciones'      => $this->observaciones,
            'anulado'            => (bool) $this->anulado,
            'anulado_at'         => $this->anulado_at?->toDateTimeString(),
            'anulado_por'        => $this->whenLoaded('anuladoPor', fn() => $this->anuladoPor?->nombre),
            'motivo_anulacion'   => $this->motivo_anulacion,
            'gasto_fijo_id'      => $this->gasto_fijo_id,
            'periodo'            => $this->periodo,
            'usuario'            => $this->whenLoaded('usuario', fn() => $this->usuario?->nombre),
            'anulacion' => $this->whenLoaded('ultimaAnulacion', fn() => $this->ultimaAnulacion?->resumen()),
            'created_at'         => $this->created_at?->toDateTimeString(),
        ];
    }
}
