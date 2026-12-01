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

    public function test_variacion_de_ventas_contra_los_mismos_dias_del_mes_anterior(): void
    {
        \Illuminate\Support\Carbon::setTestNow('2026-12-05 10:00:00');
        $e = DB::table('empresas')->insertGetId(['nombre' => 'Tienda', 'nombre_legal' => 'T']);
        $b = DB::table('bodegas')->insertGetId(['empresa_id' => $e, 'nombre' => 'Tienda']);
        $sa = User::create(['nombre' => 'SA', 'correo' => 'sa@x.com', 'password' => 'x']);
        $sa->forceFill(['es_super_admin' => true])->save();
        $this->actingAs($sa);
        $venta = fn(string $fecha, float $total) => DB::table('ventas')->insert([
            'empresa_id' => $e, 'bodega_id' => $b, 'usuario_id' => $sa->id, 'fecha_venta' => $fecha, 'subtotal' => $total,
            'impuesto' => 0, 'descuento' => 0, 'total' => $total, 'estado' => 'completada',
        ]);
        $venta('2026-11-03', 1000);   // mismos días del mes anterior (1 al 5 de noviembre)
        $venta('2026-11-20', 9000);   // resto de noviembre: no entra en la comparación
        $venta('2026-12-02', 1500);

        $r = $this->getJson("/api/dashboard?empresa_id={$e}")->assertOk()->json('data.resumen');
        $this->assertEquals(10000, $r['ventas_mes_anterior']);
        $this->assertEquals(1000, $r['ventas_mes_anterior_al_dia']);
        $this->assertEquals(50, $r['variacion_ventas_pct']);          // +50%, no −85%
        \Illuminate\Support\Carbon::setTestNow();
    }
}
