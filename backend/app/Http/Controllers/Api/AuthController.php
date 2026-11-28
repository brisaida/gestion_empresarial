<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UsuarioResource;
use App\Models\Rol;
use App\Models\User;
use App\Services\BitacoraService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthController extends ApiController
{
    public function __construct(private readonly BitacoraService $bitacora) {}

    public function login(LoginRequest $request): JsonResponse
    {
        if (!Auth::attempt(['correo' => $request->correo, 'password' => $request->password])) {
            $this->bitacora->registrar(null, 'sesion', 'login_fallido', "Intento fallido con el correo {$request->correo}",
                usuarioId: User::where('correo', $request->correo)->value('id'));
            return $this->error('Credenciales incorrectas.', 401);
        }

        $user = Auth::user();

        if (!$user->activo) {
            Auth::logout();
            return $this->error('Tu cuenta está desactivada. Contacta al administrador.', 403);
        }

        $empresas = $this->empresasDe($user);
        if (! $user->es_super_admin && empty($empresas)) {
            Auth::logout();
            return $this->error('No tienes acceso a ninguna empresa activa. Contacta al administrador.', 403);
        }

        $token = $user->createToken('api-token')->plainTextToken;
        $this->bitacora->registrar(null, 'sesion', 'login', "{$user->nombre} inició sesión", usuarioId: $user->id);

        return response()->json([
            'success' => true,
            'message' => 'Sesión iniciada correctamente.',
            'data'    => [
                'token'    => $token,
                'usuario'  => new UsuarioResource($user),
                'empresas' => $empresas,
            ],
        ]);
    }

    /** Empresas del usuario con su rol y permisos actuales (para el selector y para refrescar permisos). */
    public function empresas(Request $request): JsonResponse
    {
        return $this->success($this->empresasDe($request->user()));
    }

    private function empresasDe(User $user): array
    {
        $empresas = $user->empresas()
            ->where('usuarios_empresas.activo', true)
            ->where('empresas.activo', true)
            ->orderBy('empresas.nombre')
            ->get();

        $roles = Rol::whereIn('id', $empresas->pluck('pivot.rol_id')->filter()->unique())->get()->keyBy('id');

        return $empresas->map(fn($e) => [
            'id'       => $e->id,
            'nombre'   => $e->nombre,
            'rol'      => $e->pivot->rol_id,
            'rol_nombre' => $roles->get($e->pivot->rol_id)?->nombre,
            'logo_url' => $e->logo ? '/' . ltrim($e->logo, '/') : null,
            'modulos'  => $roles->get($e->pivot->rol_id)?->modulos ?? null,
            'rubro'    => $e->rubro,
        ])->values()->all();
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load([]);
        return response()->json([
            'success' => true,
            'data'    => new UsuarioResource($user),
        ]);
    }

    /* ── PIN personal para autorizar documentos ───────────────────── */
    public function guardarPin(Request $request): JsonResponse
    {
        $request->validate([
            'password' => ['required', 'string'],
            'pin'      => ['required', 'string', 'regex:/^\d{4,6}$/', 'confirmed'],
        ], [
            'pin.regex' => 'El PIN debe tener de 4 a 6 dígitos.',
        ]);

        $user = $request->user();
        if (! Hash::check($request->password, $user->password)) {
            return response()->json(['success' => false, 'message' => 'La contraseña no es correcta.'], 422);
        }

        $user->forceFill(['pin_firma' => Hash::make($request->pin)])->save();

        return response()->json(['success' => true, 'message' => 'PIN guardado.', 'data' => new UsuarioResource($user)]);
    }

    /** El usuario cambia su propia contraseña. Cierra las demás sesiones abiertas (otros equipos). */
    public function cambiarPassword(Request $request): JsonResponse
    {
        $request->validate([
            'password_actual' => ['required', 'string'],
            'password'        => ['required', 'string', 'min:8', 'confirmed', 'different:password_actual'],
        ], [
            'password.min'       => 'La nueva contraseña debe tener al menos 8 caracteres.',
            'password.confirmed' => 'La confirmación no coincide con la nueva contraseña.',
            'password.different' => 'La nueva contraseña debe ser distinta de la actual.',
        ]);

        $user = $request->user();
        if (! Hash::check($request->password_actual, $user->password)) {
            return $this->error('La contraseña actual no es correcta.', 422);
        }

        $user->update(['password' => Hash::make($request->password)]);
        // Se conserva solo la sesión actual (si la petición no vino con token, se cierran todas)
        $actual = $user->currentAccessToken();
        $cerradas = $user->tokens()
            ->when($actual instanceof \Laravel\Sanctum\PersonalAccessToken, fn($q) => $q->where('id', '!=', $actual->id))
            ->delete();

        return $this->success(['otras_sesiones_cerradas' => $cerradas],
            'Contraseña actualizada.' . ($cerradas ? " Se cerró la sesión en {$cerradas} equipo(s) más." : ''));
    }

    public function logout(Request $request): JsonResponse
    {
        $this->bitacora->registrar(null, 'sesion', 'logout', "{$request->user()->nombre} cerró sesión");
        $request->user()->currentAccessToken()->delete();
        return $this->noContent('Sesión cerrada correctamente.');
    }
}
