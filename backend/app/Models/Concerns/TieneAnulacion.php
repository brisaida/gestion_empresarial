<?php

namespace App\Models\Concerns;

use App\Models\SolicitudAnulacion;
use App\Services\AnulacionService;

/** Documentos que se anulan con aprobación: última solicitud, para mostrar su estado en las listas. */
trait TieneAnulacion
{
    public function ultimaAnulacion()
    {
        $tipo = array_search(static::class, AnulacionService::MODELOS, true);

        return $this->hasOne(SolicitudAnulacion::class, 'registro_id')
            ->ofMany(['id' => 'max'], fn($q) => $q->where('tipo', $tipo))
            ->with(['solicitante:id,nombre', 'aprobador:id,nombre']);
    }
}
