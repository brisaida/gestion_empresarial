<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Autorización de documentos (requisiciones, cotizaciones) con firma y sello
 * de la empresa. Requiere el permiso "firmar" y el PIN personal del usuario.
 */
class AutorizacionService
{
    /** Permisos que usan PIN. */
    public const PERMISOS_PIN = 'firmar|aprobar_anulaciones';

    public function autorizar(Model $documento, User $usuario, string $pin): void
    {
        if (! $usuario->tienePermiso($documento->empresa_id, 'firmar')) {
            throw new DomainException('No tienes permiso para autorizar documentos.');
        }
        if ($documento->autorizado_at) {
            throw new DomainException('Este documento ya fue autorizado.');
        }
        $this->verificarPin($usuario, $pin);

        $empresa = Empresa::findOrFail($documento->empresa_id);
        if (! $empresa->firma_imagen && ! $empresa->sello_imagen) {
            throw new DomainException('La empresa no tiene firma ni sello cargados. Súbelos en Configuración.');
        }

        $documento->update([
            'autorizado_por' => $usuario->id,
            'autorizado_at'  => now(),
        ]);
    }

    /** PIN personal del usuario; tras 5 intentos fallidos hay que esperar un minuto. */
    public function verificarPin(User $usuario, string $pin): void
    {
        if (! $usuario->pin_firma) {
            throw new DomainException('Aún no tienes PIN de autorización. Lo asigna un usuario con acceso total en Configuración → PIN de autorización.');
        }
        $clave = $this->claveIntentos($usuario);
        if (RateLimiter::tooManyAttempts($clave, 5)) {
            throw new DomainException('Demasiados intentos con el PIN. Espera un minuto y vuelve a intentar.');
        }
        if (! Hash::check($pin, $usuario->pin_firma)) {
            RateLimiter::hit($clave, 60);
            throw new DomainException('PIN incorrecto.');
        }
        RateLimiter::clear($clave);
    }

    /** Al cambiar el PIN se puede volver a intentar de inmediato. */
    public function olvidarIntentos(User $usuario): void
    {
        RateLimiter::clear($this->claveIntentos($usuario));
    }

    private function claveIntentos(User $usuario): string
    {
        return "pin-autorizacion:{$usuario->id}";
    }

    /** Firma, sello y datos de quien autorizó; null si el documento no está autorizado. */
    public function datosFirma(Model $documento): ?array
    {
        if (! $documento->autorizado_at) return null;

        $empresa = Empresa::findOrFail($documento->empresa_id);

        return [
            'firma'          => $empresa->firma_imagen,
            'sello'          => $empresa->sello_imagen,
            'autorizado_por' => $documento->autorizador?->nombre,
            'autorizado_at'  => $documento->autorizado_at->format('d/m/Y H:i'),
        ];
    }
}
