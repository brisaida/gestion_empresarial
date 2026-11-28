<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SeguridadTest extends TestCase
{
    use RefreshDatabase;

    private int $empresaId;
    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        $rol = Rol::create(['nombre' => 'Administrador', 'modulos' => null]);
        $this->empresaId = DB::table('empresas')->insertGetId(['nombre' => 'Tienda', 'nombre_legal' => 'T', 'activo' => true]);
        $this->usuario = User::create(['nombre' => 'Ana', 'correo' => 'ana@x.com', 'password' => Hash::make('clave-vieja')]);
        DB::table('usuarios_empresas')->insert(['usuario_id' => $this->usuario->id, 'empresa_id' => $this->empresaId, 'rol_id' => $rol->id, 'activo' => true]);
    }

    private function login(string $password = 'clave-vieja')
    {
        $this->app['auth']->shouldUse('web');
        return $this->postJson('/api/auth/login', ['correo' => 'ana@x.com', 'password' => $password]);
    }

    public function test_empresa_desactivada_bloquea_el_acceso_y_el_login(): void
    {
        $this->actingAs($this->usuario);
        $this->getJson("/api/productos?empresa_id={$this->empresaId}")->assertOk();

        DB::table('empresas')->where('id', $this->empresaId)->update(['activo' => false]);
        $this->getJson("/api/productos?empresa_id={$this->empresaId}")
            ->assertForbidden()->assertJsonPath('message', 'Esta empresa está desactivada. Contacta al administrador del sistema.');
        $this->assertFalse($this->usuario->fresh()->tienePermiso($this->empresaId, 'ventas'));

        $this->login()->assertForbidden();                                     // sin ninguna empresa activa no entra
    }

    public function test_cambiar_su_contrasena_cierra_las_otras_sesiones(): void
    {
        $otro   = $this->login()->assertOk()->json('data.token');          // sesión en otro equipo
        $actual = $this->login()->assertOk()->json('data.token');
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->withToken($actual)->postJson('/api/auth/password', [
            'password_actual' => 'mala', 'password' => 'clave-nueva-1', 'password_confirmation' => 'clave-nueva-1',
        ])->assertStatus(422);

        $this->withToken($actual)->postJson('/api/auth/password', [
            'password_actual' => 'clave-vieja', 'password' => 'clave-nueva-1', 'password_confirmation' => 'clave-nueva-1',
        ])->assertOk()->assertJsonPath('data.otras_sesiones_cerradas', 1);

        $this->assertDatabaseCount('personal_access_tokens', 1);              // solo queda la sesión actual
        $this->assertNotEquals($otro, $actual);
        $this->login('clave-vieja')->assertStatus(401);
        $this->login('clave-nueva-1')->assertOk();
    }

    public function test_desactivar_usuario_cierra_sus_sesiones(): void
    {
        $this->login()->assertOk();
        $sa = User::create(['nombre' => 'SA', 'correo' => 'sa@x.com', 'password' => 'x']);
        $sa->forceFill(['es_super_admin' => true])->save();
        $this->actingAs($sa);

        $this->patchJson("/api/sa/usuarios/{$this->usuario->id}/toggle")->assertOk();
        $this->assertEquals(0, $this->usuario->tokens()->count());
    }
}
