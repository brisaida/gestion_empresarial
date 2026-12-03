<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GastosTest extends TestCase
{
    use RefreshDatabase;

    private int $empresaId;
    private int $proveedorId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->empresaId   = DB::table('empresas')->insertGetId(['nombre' => 'Prueba', 'nombre_legal' => 'Prueba SA']);
        $this->proveedorId = DB::table('proveedores')->insertGetId(['empresa_id' => $this->empresaId, 'nombre' => 'ENEE', 'rtn' => '08019999123456', 'activo' => true]);
        $admin = User::create(['nombre' => 'Admin', 'correo' => 'a@a.com', 'password' => 'x']);
        $admin->forceFill(['es_super_admin' => true])->save();
        $this->actingAs($admin);
    }

    private function categoria(string $nombre = 'Energía eléctrica'): int
    {
        $cats = $this->getJson("/api/categorias-gasto?empresa_id={$this->empresaId}")->assertOk()->json('data');
        return collect($cats)->firstWhere('nombre', $nombre)['id'];
    }

    private function gasto(array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/gastos', $extra + [
            'empresa_id' => $this->empresaId, 'categoria_gasto_id' => $this->categoria(),
            'descripcion' => 'Luz de noviembre', 'tipo_documento' => 'sin_documento',
            'total' => 1150, 'metodo_pago' => 'efectivo',
        ]);
    }

    private function cuenta(): int
    {
        return $this->postJson('/api/cuentas-bancarias', [
            'empresa_id' => $this->empresaId, 'banco' => 'BAC', 'nombre' => 'Operativa', 'tipo' => 'corriente',
            'ultimos4' => '1234', 'moneda' => 'HNL', 'saldo_inicial' => 10000, 'activo' => true,
        ])->assertCreated()->json('data.id');
    }

    private function saldoCuenta(int $id): float
    {
        return collect($this->getJson("/api/cuentas-bancarias?empresa_id={$this->empresaId}")->json('data.cuentas'))->firstWhere('id', $id)['saldo'];
    }

    private function saldoTarjeta(int $id): float
    {
        return collect($this->getJson("/api/tarjetas-credito?empresa_id={$this->empresaId}")->json('data'))->firstWhere('id', $id)['saldo'];
    }

    private function esperado(): float
    {
        return $this->getJson("/api/caja/actual?empresa_id={$this->empresaId}")->json('data.resumen.efectivo_esperado');
    }

    public function test_categorias_iniciales_correlativo_y_datos_de_factura(): void
    {
        $this->assertCount(14, $this->getJson("/api/categorias-gasto?empresa_id={$this->empresaId}")->json('data'));
        $this->assertCount(14, $this->getJson("/api/categorias-gasto?empresa_id={$this->empresaId}")->json('data')); // no se duplican

        $g1 = $this->gasto(['tipo_documento' => 'factura', 'numero_documento' => '000-001-01-00012345', 'cai' => 'ABC-123',
            'proveedor_id' => $this->proveedorId, 'beneficiario' => 'ignorado', 'isv' => 150])
            ->assertCreated()->json('data');
        $this->assertSame('GAS-000001', $g1['numero']);
        $this->assertSame('08019999123456', $g1['rtn']);           // se copia del proveedor
        $this->assertEquals(1000, $g1['subtotal']);
        $this->assertSame('ENEE', $g1['pagado_a']);
        $this->assertNull($g1['beneficiario']);

        $g2 = $this->gasto(['beneficiario' => 'Taxi', 'cai' => 'NO-VA', 'tipo_documento' => 'recibo', 'numero_documento' => 'R-1'])
            ->assertCreated()->json('data');
        $this->assertSame('GAS-000002', $g2['numero']);
        $this->assertNull($g2['cai']);                              // solo la factura lleva CAI
        $this->assertSame('Taxi', $g2['pagado_a']);
    }

    public function test_validaciones(): void
    {
        $this->gasto(['total' => 0])->assertStatus(422);
        $this->gasto(['isv' => 1150])->assertStatus(422);                                  // ISV igual al total
        $this->gasto(['fecha' => today()->addDay()->toDateString()])->assertStatus(422);
        $this->gasto(['metodo_pago' => 'tarjeta'])->assertStatus(422);                     // falta la tarjeta
        $this->gasto(['desde_caja' => true])->assertStatus(422)->assertJsonPath('message', fn($m) => str_contains($m, 'caja abierta'));

        $otra = DB::table('empresas')->insertGetId(['nombre' => 'Otra', 'nombre_legal' => 'Otra SA']);
        $catOtra = DB::table('categorias_gasto')->insertGetId(['empresa_id' => $otra, 'nombre' => 'X', 'activo' => true]);
        $this->gasto(['categoria_gasto_id' => $catOtra])->assertStatus(422);

        $this->assertSame(0, DB::table('gastos')->count());
    }

    public function test_gasto_en_efectivo_de_caja_resta_del_esperado_y_se_congela_al_cerrar(): void
    {
        $this->postJson('/api/caja', ['empresa_id' => $this->empresaId, 'monto_inicial' => 2000])->assertCreated();
        $g = $this->gasto(['total' => 300, 'desde_caja' => true])->assertCreated()->json('data');
        $this->assertTrue($g['desde_caja']);
        $this->gasto(['total' => 500])->assertCreated();                                    // efectivo que no salió de caja
        $this->assertEquals(1700, $this->esperado());

        $this->postJson("/api/gastos/{$g['id']}/anular", [])->assertStatus(422);            // pide motivo
        $this->postJson("/api/gastos/{$g['id']}/anular", ['motivo' => 'Duplicado'])->assertOk();
        $this->assertEquals(2000, $this->esperado());
        $this->postJson("/api/gastos/{$g['id']}/anular", ['motivo' => 'Otra vez'])->assertStatus(422);

        $this->gasto(['total' => 250, 'desde_caja' => true])->assertCreated();
        $sesion = $this->getJson("/api/caja/actual?empresa_id={$this->empresaId}")->json('data.id');
        $this->postJson("/api/caja/{$sesion}/cerrar", ['monto_cierre' => 1750])->assertOk()
            ->assertJsonPath('data.total_gastos', 250)->assertJsonPath('data.diferencia', 0);
    }

    public function test_gasto_por_banco_y_con_tarjeta_y_al_anular_se_revierte(): void
    {
        $c = $this->cuenta();
        $g = $this->gasto(['metodo_pago' => 'transferencia', 'cuenta_bancaria_id' => $c, 'referencia' => 'TR-9'])->assertCreated()->json('data');
        $this->assertEquals(8850, $this->saldoCuenta($c));
        $mov = DB::table('movimientos_banco')->where('gasto_id', $g['id'])->first();
        $this->assertSame('gasto', $mov->origen);
        $this->assertStringContainsString('GAS-000001', $mov->descripcion);

        // El movimiento del gasto no se anula desde bancos
        $this->postJson("/api/movimientos-banco/{$mov->id}/anular")->assertStatus(422);
        $this->postJson("/api/gastos/{$g['id']}/anular", ['motivo' => 'Error'])->assertOk();
        $this->assertEquals(10000, $this->saldoCuenta($c));

        // Sin cuenta elegida usa la de pagos por defecto
        $this->putJson('/api/bancos/configuracion', ['empresa_id' => $this->empresaId, 'cuenta_pagos_id' => $c])->assertOk();
        $this->gasto(['metodo_pago' => 'cheque'])->assertCreated();
        $this->assertEquals(8850, $this->saldoCuenta($c));

        $t = $this->postJson('/api/tarjetas-credito', [
            'empresa_id' => $this->empresaId, 'nombre' => 'Visa', 'banco' => 'BAC', 'ultimos4' => '4521', 'activo' => true,
        ])->assertCreated()->json('data.id');
        $gt = $this->gasto(['metodo_pago' => 'tarjeta', 'tarjeta_credito_id' => $t, 'total' => 400])->assertCreated()->json('data');
        $this->assertEquals(400, $this->saldoTarjeta($t));
        $this->assertEquals(8850, $this->saldoCuenta($c));                                   // la tarjeta no toca el banco
        $cargo = DB::table('cargos_tarjeta')->where('gasto_id', $gt['id'])->value('id');
        $this->postJson("/api/cargos-tarjeta/{$cargo}/anular")->assertStatus(422);
        $this->postJson("/api/gastos/{$gt['id']}/anular", ['motivo' => 'Error'])->assertOk();
        $this->assertEquals(0, $this->saldoTarjeta($t));
    }

    public function test_editar_solo_datos_sin_dinero_lista_filtros_y_resumen(): void
    {
        $g = $this->gasto()->json('data');
        $this->putJson("/api/gastos/{$g['id']}", ['descripcion' => 'Luz de octubre', 'total' => 1, 'tipo_documento' => 'factura', 'cai' => 'CAI-1'])
            ->assertOk()->assertJsonPath('data.descripcion', 'Luz de octubre')
            ->assertJsonPath('data.total', 1150)->assertJsonPath('data.cai', 'CAI-1');

        $this->gasto(['categoria_gasto_id' => $this->categoria('Alquiler'), 'descripcion' => 'Local', 'total' => 15000, 'isv' => 0]);
        $anulado = $this->gasto(['total' => 99])->json('data');
        $this->postJson("/api/gastos/{$anulado['id']}/anular", ['motivo' => 'x123']);

        $base = "/api/gastos?empresa_id={$this->empresaId}";
        $this->assertCount(2, $this->getJson($base)->json('data'));
        $this->assertCount(3, $this->getJson("{$base}&incluir_anulados=1")->json('data'));
        $this->assertCount(1, $this->getJson("{$base}&search=LOCAL")->json('data'));
        $this->assertCount(1, $this->getJson("{$base}&categoria_gasto_id={$this->categoria('Alquiler')}")->json('data'));

        $r = $this->getJson("/api/gastos/resumen?empresa_id={$this->empresaId}")->assertOk()->json('data');
        $this->assertEquals(16150, $r['total']);
        $this->assertSame('Alquiler', $r['por_categoria'][0]['nombre']);
        $this->assertEquals(16150, $r['por_metodo']['efectivo']);
    }

    public function test_adjunto_categorias_y_bitacora(): void
    {
        Storage::fake('public');
        $g = $this->gasto()->json('data');
        $url = $this->postJson("/api/gastos/{$g['id']}/adjunto", ['archivo' => UploadedFile::fake()->create('factura.pdf', 100, 'application/pdf')])
            ->assertOk()->json('data.adjunto_url');
        $this->assertNotNull($url);

        $this->postJson('/api/categorias-gasto', ['empresa_id' => $this->empresaId, 'nombre' => 'alquiler'])->assertStatus(422); // repetida
        $id = $this->postJson('/api/categorias-gasto', ['empresa_id' => $this->empresaId, 'nombre' => 'Seguridad'])->assertCreated()->json('data.id');
        $this->putJson("/api/categorias-gasto/{$id}", ['empresa_id' => $this->empresaId, 'nombre' => 'Vigilancia', 'activo' => false])->assertOk();
        $this->gasto(['categoria_gasto_id' => $id])->assertStatus(422);                     // categoría desactivada

        $this->postJson("/api/gastos/{$g['id']}/anular", ['motivo' => 'Prueba']);
        $this->assertGreaterThanOrEqual(2, DB::table('bitacora')->where('entidad_tipo', 'Gasto')->count());
    }

    public function test_permiso_finanzas(): void
    {
        $g = $this->gasto()->json('data');
        $rol = Rol::create(['nombre' => 'Cajero', 'modulos' => ['ventas']]);
        $cajero = User::create(['nombre' => 'Cajero', 'correo' => 'c@c.com', 'password' => 'x']);
        DB::table('usuarios_empresas')->insert(['usuario_id' => $cajero->id, 'empresa_id' => $this->empresaId, 'rol_id' => $rol->id, 'activo' => true]);

        $this->actingAs($cajero);
        $this->getJson("/api/gastos?empresa_id={$this->empresaId}")->assertForbidden();
        $this->getJson("/api/gastos/{$g['id']}")->assertNotFound();
        $this->postJson("/api/gastos/{$g['id']}/anular", ['motivo' => 'No debería'])->assertNotFound();

        $rol->update(['modulos' => ['finanzas']]);
        $this->getJson("/api/gastos?empresa_id={$this->empresaId}")->assertOk();
    }
}
