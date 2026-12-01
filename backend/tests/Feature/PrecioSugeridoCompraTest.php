<?php

namespace Tests\Feature;

use App\Models\Bitacora;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PrecioSugeridoCompraTest extends TestCase
{
    use RefreshDatabase;

    private int $empresaId;
    private int $bodegaId;
    private int $proveedorId;
    private Producto $producto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->empresaId   = DB::table('empresas')->insertGetId(['nombre' => 'Tienda', 'nombre_legal' => 'T', 'redondeo_precio' => 5]);
        $this->bodegaId    = DB::table('bodegas')->insertGetId(['empresa_id' => $this->empresaId, 'nombre' => 'Tienda']);
        $this->proveedorId = DB::table('proveedores')->insertGetId(['empresa_id' => $this->empresaId, 'nombre' => 'LED STORE', 'activo' => true]);
        $this->producto = Producto::create(['empresa_id' => $this->empresaId, 'nombre' => 'Panel', 'costo' => 1000, 'precio_venta' => 1495, 'precio_incluye_isv' => true, 'activo' => true]);
    }

    private function comprar(array $linea): array
    {
        return $this->postJson('/api/compras', [
            'empresa_id' => $this->empresaId, 'proveedor_id' => $this->proveedorId, 'bodega_id' => $this->bodegaId,
            'fecha_compra' => today()->toDateString(), 'metodo_pago' => 'efectivo',
            'detalles' => [['producto_id' => $this->producto->id, 'cantidad' => 2, 'costo_unitario' => 1100] + $linea],
        ])->assertCreated()->json('data');
    }

    public function test_el_precio_elegido_se_aplica_al_recibir_la_compra(): void
    {
        $this->actingAs($this->admin());
        $compra = $this->comprar(['precio_venta_nuevo' => 1645]);

        $this->assertEquals(1495, $this->producto->fresh()->precio_venta);          // pendiente: aún no cambia
        $this->assertEquals(1645, $compra['detalles'][0]['precio_venta_nuevo']);

        $this->postJson("/api/compras/{$compra['id']}/recibir")->assertOk()
            ->assertJsonPath('message', 'Compra recibida y stock actualizado. Se actualizó el precio de venta de 1 producto(s).');
        $this->assertEquals(1645, $this->producto->fresh()->precio_venta);
        $this->assertTrue(Bitacora::where('entidad_tipo', 'Producto')->where('accion', 'editar')->where('descripcion', 'like', '%precio de venta%')->exists());

        $this->assertEquals(5, $this->getJson("/api/empresa?empresa_id={$this->empresaId}")->json('data.redondeo_precio'));
        $this->assertTrue($this->getJson("/api/empresa?empresa_id={$this->empresaId}")->json('data.decoracion_temporada'));   // encendida por defecto
    }

    public function test_sin_precio_elegido_o_compra_cancelada_no_cambia_el_precio(): void
    {
        $this->actingAs($this->admin());
        $c = $this->comprar([]);
        $this->postJson("/api/compras/{$c['id']}/recibir")->assertOk()->assertJsonPath('message', 'Compra recibida y stock actualizado.');

        $c2 = $this->comprar(['precio_venta_nuevo' => 1700]);
        $this->postJson("/api/compras/{$c2['id']}/cancelar", ['motivo' => 'Proveedor no tenía'])->assertOk();
        $this->assertEquals(1495, $this->producto->fresh()->precio_venta);
    }

    public function test_sin_permiso_de_catalogos_no_puede_cambiar_precios(): void
    {
        $rol = Rol::create(['nombre' => 'Compras', 'modulos' => ['compras']]);
        $u = User::create(['nombre' => 'Comprador', 'correo' => 'c@x.com', 'password' => 'x']);
        DB::table('usuarios_empresas')->insert(['usuario_id' => $u->id, 'empresa_id' => $this->empresaId, 'rol_id' => $rol->id, 'activo' => true]);
        $this->actingAs($u);

        $c = $this->comprar(['precio_venta_nuevo' => 1645]);
        $this->assertNull($c['detalles'][0]['precio_venta_nuevo']);
        $this->postJson("/api/compras/{$c['id']}/recibir")->assertOk();
        $this->assertEquals(1495, $this->producto->fresh()->precio_venta);
    }

    private function admin(): User
    {
        $sa = User::create(['nombre' => 'Admin', 'correo' => 'a@x.com', 'password' => 'x']);
        $sa->forceFill(['es_super_admin' => true])->save();
        return $sa;
    }
}
