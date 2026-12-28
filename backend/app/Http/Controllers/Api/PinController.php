<?php

namespace App\Http\Controllers\Api;

use App\Models\Empresa;
use App\Models\User;
use App\Services\AutorizacionService;
use App\Services\BitacoraService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/** PIN de autorización de los usuarios de la empresa: solo los administra quien tiene acceso total. */
class PinController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $empresaId = $this->empresa($request);

        $usuarios = Empresa::findOrFail($empresaId)->usuarios()
            ->wherePivot('activo', true)->where('usuarios.activo', true)->orderBy('nombre')->get()
            // El administrador del sistema no pertenece a la empresa, pero también autoriza con su PIN
            ->when($request->user()->es_super_admin, fn($c) => $c->push($request->user())->unique('id'))
            ->filter(fn(User $u) => $u->tienePermiso($empresaId, AutorizacionService::PERMISOS_PIN))
            ->map(fn(User $u) => [
                'id'           => $u->id,
                'nombre'       => $u->nombre,
                'correo'       => $u->correo,
                'acceso_total' => $u->accesoTotal($empresaId),
                'tiene_pin'    => (bool) $u->pin_firma,
                'editable'     => $this->puedeCambiar($request->user(), $u),
            ]);

        return $this->success($usuarios->values());
    }

    public function update(Request $request, User $usuario): JsonResponse
    {
        $empresaId = $this->empresa($request);
        $datos = $request->validate([
            'password' => ['required', 'string'],
            'pin'      => ['required', 'string', 'regex:/^\d{4,6}$/', 'confirmed'],
        ], ['pin.regex' => 'El PIN debe tener de 4 a 6 dígitos.', 'pin.confirmed' => 'Los PIN no coinciden.']);

        $enEmpresa = $usuario->activo && $usuario->empresas()->where('empresa_id', $empresaId)->where('usuarios_empresas.activo', true)->exists();
        $esPropioSuperAdmin = $usuario->es_super_admin && $request->user()->is($usuario);
        abort_unless($enEmpresa || $esPropioSuperAdmin, 404);

        if (! $usuario->tienePermiso($empresaId, AutorizacionService::PERMISOS_PIN)) {
            return $this->error('El rol de este usuario no autoriza documentos ni aprueba anulaciones.', 422);
        }
        if (! $this->puedeCambiar($request->user(), $usuario)) {
            return $this->error('Este usuario también trabaja en otra empresa donde no tienes acceso total. Pide el cambio al administrador del sistema.', 422);
        }
        if (! Hash::check($datos['password'], $request->user()->password)) {
            return $this->error('Tu contraseña no es correcta.', 422);
        }

        // Se registra a mano para que quede en la bitácora de esta empresa (los usuarios son globales)
        BitacoraService::pausar(fn() => $usuario->forceFill(['pin_firma' => Hash::make($datos['pin'])])->save());
        app(AutorizacionService::class)->olvidarIntentos($usuario);
        app(BitacoraService::class)->registrar($empresaId, 'usuarios', 'editar', "PIN de autorización de {$usuario->nombre}", entidad: $usuario);

        return $this->success(null, 'PIN guardado.');
    }

    /** El PIN es uno por usuario y vale en todas sus empresas: hay que tener acceso total en todas ellas. */
    private function puedeCambiar(User $actor, User $usuario): bool
    {
        if ($actor->es_super_admin) return true;
        if ($usuario->es_super_admin) return $actor->is($usuario);
        return $usuario->empresas()->where('usuarios_empresas.activo', true)->where('empresas.activo', true)->pluck('empresas.id')
            ->every(fn($id) => $actor->accesoTotal((int) $id));
    }

    private function empresa(Request $request): int
    {
        $id = (int) $request->validate(['empresa_id' => ['required', 'integer']])['empresa_id'];
        abort_unless($request->user()->accesoTotal($id), 403, 'Solo los usuarios con acceso total administran los PIN.');
        return $id;
    }
}
