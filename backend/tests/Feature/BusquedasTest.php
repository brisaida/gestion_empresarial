<?php

namespace Tests\Feature;

use App\Models\Producto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Las búsquedas usan whereLike: sin distinguir mayúsculas y en cualquier base de datos (Postgres en producción, SQLite en tests). */
class BusquedasTest extends TestCase
{
    use RefreshDatabase;

    public function test_busquedas_sin_distinguir_mayusculas(): void
    {
        $e = DB::table('empresas')->insertGetId(['nombre' => 'Tienda', 'nombre_legal' => 'T']);
        $sa = User::create(['nombre' => 'SA', 'correo' => 'sa@x.com', 'password' => 'x']);
        $sa->forceFill(['es_super_admin' => true])->save();
        $this->actingAs($sa);

        Producto::create(['empresa_id' => $e, 'codigo' => 'HD-01', 'nombre' => 'Cable HDMI', 'costo' => 1, 'precio_venta' => 2, 'activo' => true]);
        Producto::create(['empresa_id' => $e, 'codigo' => 'LP-02', 'nombre' => 'Lámpara solar', 'costo' => 1, 'precio_venta' => 2, 'activo' => true]);
        DB::table('clientes')->insert(['empresa_id' => $e, 'nombre' => 'José Martínez', 'rtn' => '0801199912345', 'activo' => true]);
        DB::table('proveedores')->insert(['empresa_id' => $e, 'nombre' => 'LED Store', 'activo' => true]);

        $this->assertEquals(['Cable HDMI'], array_column($this->getJson("/api/productos?empresa_id={$e}&search=hdmi")->json('data'), 'nombre'));
        $this->assertEquals(['Lámpara solar'], array_column($this->getJson("/api/productos?empresa_id={$e}&search=lp-0")->json('data'), 'nombre'));
        $this->assertCount(1, $this->getJson("/api/clientes?empresa_id={$e}&search=0801")->json('data'));
        $this->assertCount(1, $this->getJson("/api/proveedores?empresa_id={$e}&search=led sto")->json('data'));
        $this->assertCount(1, $this->getJson('/api/sa/empresas?search=TIENDA')->json('data'));
    }
}
