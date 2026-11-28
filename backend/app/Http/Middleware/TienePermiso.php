<?php

namespace App\Http\Middleware;

use App\Models\Rol;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TienePermiso
{
    public function handle(Request $request, Closure $next, string $modulo): Response
    {
        $user = $request->user();

        // Super admins bypasan todo
        if ($user->es_super_admin) {
            return $next($request);
        }

        // Sin empresa en el request (sub-acciones sobre recursos específicos):
        // el controller ya valida la propiedad del recurso, dejamos pasar
        $empresaId = $request->integer('empresa_id');
        if ($empresaId === 0) {
            return $next($request);
        }

        $empresa = $user->empresas()
            ->where('empresa_id', $empresaId)
            ->where('usuarios_empresas.activo', true)
            ->first();
        $pivot = $empresa?->pivot;

        if ($empresa && ! $empresa->activo) {
            return response()->json([
                'success' => false,
                'message' => 'Esta empresa está desactivada. Contacta al administrador del sistema.',
            ], 403);
        }

        if (! $pivot?->rol_id) {
            return response()->json([
                'success' => false,
                'message' => 'Sin acceso a esta empresa.',
            ], 403);
        }

        $rol = Rol::find($pivot->rol_id);

        // modulos null = acceso total (rol de administrador sin restricciones)
        if (! $rol || $rol->modulos === null) {
            return $next($request);
        }

        // "ventas|finanzas" = basta con tener uno de los módulos
        if (! array_intersect(explode('|', $modulo), $rol->modulos)) {
            return response()->json([
                'success' => false,
                'message' => "Sin permiso para acceder al módulo '" . str_replace('|', "' o '", $modulo) . "'.",
            ], 403);
        }

        return $next($request);
    }
}
