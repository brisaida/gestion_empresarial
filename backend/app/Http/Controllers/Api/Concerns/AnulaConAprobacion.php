<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Services\AnulacionService;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

trait AnulaConAprobacion
{
    /** Anula, o deja la solicitud pendiente si la empresa pide aprobación. */
    private function anularCon(Request $request, AnulacionService $servicio, string $tipo, Model $registro, string $mensaje, bool $pideMotivo = false): JsonResponse
    {
        $d = $request->validate([
            'motivo' => [$pideMotivo ? 'required' : 'nullable', 'string', 'min:3', 'max:255'],
            'pin'    => ['nullable', 'string', 'max:10'],
        ], ['motivo.required' => 'Escribe el motivo.']);
        try {
            $resultado = $servicio->anular($tipo, $registro, $request->user(), $d['motivo'] ?? null, $d['pin'] ?? null);
        } catch (DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }
        return $this->success(
            ['resultado' => $resultado],
            $resultado === 'pendiente' ? 'Solicitud enviada. Se anulará cuando la aprueben.' : $mensaje,
        );
    }

    /** Documento de origen de un movimiento: el primero que tenga id. */
    private static function documento(array $ids): ?array
    {
        foreach ($ids as $tipo => $id) {
            if ($id) return ['tipo' => $tipo, 'id' => (int) $id];
        }
        return null;
    }
}
