<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MovimientosCajaTest extends TestCase
{
    use RefreshDatabase;

    private int $empresaId;
    private User $cajero;
    private Rol $rol;

    protected function setUp(): void
    {
        parent::setUp();
        $this->empresaId = DB::table('empresas')->insertGetId(['nombre' => 'Prueba', 'nombre_legal' => 'Prueba SA']);
        $this->rol    = Rol::create(['nombre' => 'Cajero', 'modulos' => ['ventas']]);
        $this->cajero = User::create(['nombre' => 'Cajero', 'correo' => 'c@c.com', 'password' => 'x']);
        DB::table('usuarios_empresas')->insert(['usuario_id' => $this->cajero->id, 'empresa_id' => $this->empresaId, 'rol_id' => $this->rol->id, 'activo' => true]);
        $this->actingAs($this->cajero);
    }

    private function abrir(float $fondo = 2000): int
    {
        return $this->postJson('/api/caja', ['empresa_id' => $this->empresaId, 'monto_inicial' => $fondo])->assertCreated()->json('data.id');
    }

    private function actual(): array
    {
        return $this->getJson("/api/caja/actual?empresa_id={$this->empresaId}")->assertOk()->json('data');
    }

    private function categoria(): int
    {
        return collect($this->getJson("/api/opciones/categorias-gasto?empresa_id={$this->empresaId}")->assertOk()->json('data'))
            ->firstWhere('nombre', 'Fletes y transporte')['id'];
    }

    public function test_cajero_registra_gasto_retiro_y_entrada_y_el_cierre_cuadra(): void
    {
        $s = $this->abrir();

        $g = $this->postJson("/api/caja/{$s}/gastos", ['categoria_gasto_id' => $this->categoria(), 'descripcion' => 'Flete', 'total' => 150, 'beneficiario' => 'Don Juan'])
            ->assertCreated()->json('data');
        $this->assertSame('efectivo', $g['metodo_pago']);
        $this->assertTrue($g['desde_caja']);

        $this->postJson("/api/caja/{$s}/movimientos", ['concepto' => 'retiro', 'monto' => 1000, 'descripcion' => 'Resguardo en la caja fuerte'])->assertCreated();
        $this->postJson("/api/caja/{$s}/movimientos", ['concepto' => 'fondo', 'monto' => 300, 'descripcion' => 'Monedas para cambio'])->assertCreated();
        $this->postJson("/api/caja/{$s}/movimientos", ['concepto' => 'otro', 'monto' => 50, 'descripcion' => 'Sin tipo'])->assertStatus(422);
        $this->postJson("/api/caja/{$s}/movimientos", ['concepto' => 'otro', 'tipo' => 'salida', 'monto' => 50, 'descripcion' => 'Préstamo a empleado'])->assertCreated();

        $a = $this->actual();
        $this->assertEquals(150, $a['resumen']['gastos']);
        $this->assertEquals(1050, $a['resumen']['retiros']);
        $this->assertEquals(300, $a['resumen']['entradas']);
        $this->assertEquals(2000 - 150 - 1050 + 300, $a['resumen']['efectivo_esperado']);
        $this->assertCount(4, $a['movimientos']);
        $this->assertSame('Flete · Don Juan', collect($a['movimientos'])->firstWhere('clase', 'gasto')['descripcion']);

        $this->postJson("/api/caja/{$s}/cerrar", ['monto_cierre' => 1100])->assertOk()
            ->assertJsonPath('data.diferencia', 0)
            ->assertJsonPath('data.total_gastos', 150)
            ->assertJsonPath('data.total_retiros', 1050)
            ->assertJsonPath('data.total_entradas', 300);

        // Con la caja cerrada ya no se registra ni se anula desde Caja
        $this->postJson("/api/caja/{$s}/movimientos", ['concepto' => 'retiro', 'monto' => 10, 'descripcion' => 'Tarde'])->assertStatus(422);
        $this->postJson("/api/caja/gastos/{$g['id']}/anular", ['motivo' => 'Tarde'])->assertStatus(422);
        $this->assertCount(4, $this->getJson("/api/caja/{$s}")->assertOk()->json('data.movimientos'));
    }

    public function test_anular_desde_caja_mientras_esta_abierta(): void
    {
        $s = $this->abrir(1000);
        $g = $this->postJson("/api/caja/{$s}/gastos", ['categoria_gasto_id' => $this->categoria(), 'descripcion' => 'Flete', 'total' => 200])->json('data');
        $m = $this->postJson("/api/caja/{$s}/movimientos", ['concepto' => 'retiro', 'monto' => 500, 'descripcion' => 'Resguardo'])->json('data');
        $this->assertEquals(300, $this->actual()['resumen']['efectivo_esperado']);

        $this->postJson("/api/caja/gastos/{$g['id']}/anular")->assertStatus(422);              // pide motivo
        $this->postJson("/api/caja/gastos/{$g['id']}/anular", ['motivo' => 'Me equivoqué'])->assertOk();
        $this->postJson("/api/movimientos-caja/{$m['id']}/anular", ['motivo' => 'Me equivoqué'])->assertOk();
        $this->postJson("/api/movimientos-caja/{$m['id']}/anular", ['motivo' => 'Otra vez'])->assertStatus(422);
        $this->assertEquals(1000, $this->actual()['resumen']['efectivo_esperado']);

        // Un gasto que no salió de caja no se anula desde Caja
        $admin = User::create(['nombre' => 'Admin', 'correo' => 'a@a.com', 'password' => 'x']);
        $admin->forceFill(['es_super_admin' => true])->save();
        $otro = $this->actingAs($admin)->postJson('/api/gastos', [
            'empresa_id' => $this->empresaId, 'categoria_gasto_id' => $this->categoria(), 'descripcion' => 'Luz',
            'tipo_documento' => 'sin_documento', 'total' => 100, 'metodo_pago' => 'efectivo',
        ])->json('data');
        $this->actingAs($this->cajero)->postJson("/api/caja/gastos/{$otro['id']}/anular", ['motivo' => 'No'])->assertStatus(422);

        $this->assertSame(2, DB::table('bitacora')->where('entidad_tipo', 'MovimientoCaja')->count()); // crear + anular
    }

    public function test_otra_empresa_y_sin_permiso(): void
    {
        $s = $this->abrir();
        $m = $this->postJson("/api/caja/{$s}/movimientos", ['concepto' => 'retiro', 'monto' => 5, 'descripcion' => 'x12'])->json('data');

        $intruso = User::create(['nombre' => 'Otro', 'correo' => 'o@o.com', 'password' => 'x']);
        $otra = DB::table('empresas')->insertGetId(['nombre' => 'Otra', 'nombre_legal' => 'Otra SA']);
        DB::table('usuarios_empresas')->insert(['usuario_id' => $intruso->id, 'empresa_id' => $otra, 'rol_id' => $this->rol->id, 'activo' => true]);

        $this->actingAs($intruso);
        $this->postJson("/api/caja/{$s}/movimientos", ['concepto' => 'retiro', 'monto' => 5, 'descripcion' => 'robo'])->assertNotFound();
        $this->postJson("/api/movimientos-caja/{$m['id']}/anular", ['motivo' => 'xxx'])->assertNotFound();
        $this->getJson("/api/caja/{$s}")->assertNotFound();
        $this->postJson("/api/caja/{$s}/cerrar", ['monto_cierre' => 0])->assertNotFound();

        // Un rol sin ventas ni finanzas no ve las categorías
        $this->actingAs($this->cajero);
        $this->rol->update(['modulos' => ['inventario']]);
        $this->getJson("/api/opciones/categorias-gasto?empresa_id={$this->empresaId}")->assertForbidden();
    }
}
