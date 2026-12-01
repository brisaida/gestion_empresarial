<?php

namespace Tests\Feature;

use App\Models\Existencia;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Reportes → Exportar Excel → Inventario (fallaba: buscaba productos.categoria_id, que ya no existe). */
class ReporteInventarioTest extends TestCase
{
    use RefreshDatabase;

    public function test_inventario_con_stock_valor_y_varias_categorias(): void
    {
        $e = DB::table('empresas')->insertGetId(['nombre' => 'Tienda', 'nombre_legal' => 'T']);
        $b1 = DB::table('bodegas')->insertGetId(['empresa_id' => $e, 'nombre' => 'Tienda']);
        $b2 = DB::table('bodegas')->insertGetId(['empresa_id' => $e, 'nombre' => 'Bodega']);
        $sa = User::create(['nombre' => 'SA', 'correo' => 'sa@x.com', 'password' => 'x']);
        $sa->forceFill(['es_super_admin' => true])->save();
        $this->actingAs($sa);

        $panel = Producto::create(['empresa_id' => $e, 'codigo' => 'P1', 'nombre' => 'Panel', 'costo' => 60, 'precio_venta' => 100, 'activo' => true]);
        $sinStock = Producto::create(['empresa_id' => $e, 'nombre' => 'Agotado', 'costo' => 5, 'precio_venta' => 9, 'activo' => true]);
        $cat1 = DB::table('categorias')->insertGetId(['empresa_id' => $e, 'nombre' => 'Solar', 'activo' => true]);
        $cat2 = DB::table('categorias')->insertGetId(['empresa_id' => $e, 'nombre' => 'Exterior', 'activo' => true]);
        DB::table('producto_categorias')->insert([['producto_id' => $panel->id, 'categoria_id' => $cat1], ['producto_id' => $panel->id, 'categoria_id' => $cat2]]);
        foreach ([[$b1, 3], [$b2, 2]] as [$b, $c]) {
            Existencia::create(['empresa_id' => $e, 'bodega_id' => $b, 'producto_id' => $panel->id, 'cantidad' => $c, 'cantidad_reservada' => 0]);
        }
        Existencia::create(['empresa_id' => $e, 'bodega_id' => $b1, 'producto_id' => $sinStock->id, 'cantidad' => 0, 'cantidad_reservada' => 0]);

        $datos = $this->getJson("/api/reportes/inventario?empresa_id={$e}")->assertOk()->json('data');
        $this->assertCount(1, $datos);                                   // sin los que no tienen stock
        $this->assertEquals('Exterior, Solar', $datos[0]['categoria']);
        $this->assertEquals(5, $datos[0]['stock_total']);
        $this->assertEquals(300, $datos[0]['valor_total']);
    }
}
