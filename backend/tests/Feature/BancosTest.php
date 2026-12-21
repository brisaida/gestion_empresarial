<?php

namespace Tests\Feature;

use App\Models\Existencia;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BancosTest extends TestCase
{
    use RefreshDatabase;

    private int $empresaId;
    private int $bodegaId;
    private int $proveedorId;
    private Producto $producto;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->empresaId   = DB::table('empresas')->insertGetId(['nombre' => 'Prueba', 'nombre_legal' => 'Prueba SA']);
        $this->bodegaId    = DB::table('bodegas')->insertGetId(['empresa_id' => $this->empresaId, 'nombre' => 'Tienda']);
        $this->proveedorId = DB::table('proveedores')->insertGetId(['empresa_id' => $this->empresaId, 'nombre' => 'LED STORE', 'activo' => true]);
        $this->admin = User::create(['nombre' => 'Admin', 'correo' => 'a@a.com', 'password' => 'x']);
        $this->admin->forceFill(['es_super_admin' => true])->save();
        $this->actingAs($this->admin);
        $this->producto = Producto::create(['empresa_id' => $this->empresaId, 'nombre' => 'Panel', 'costo' => 50, 'precio_venta' => 100, 'activo' => true]);
        Existencia::create(['empresa_id' => $this->empresaId, 'bodega_id' => $this->bodegaId, 'producto_id' => $this->producto->id, 'cantidad' => 100, 'cantidad_reservada' => 0]);
    }

    private function cuenta(array $extra = []): int
    {
        return $this->postJson('/api/cuentas-bancarias', $extra + [
            'empresa_id' => $this->empresaId, 'banco' => 'BAC', 'nombre' => 'Operativa', 'tipo' => 'corriente',
            'ultimos4' => '1234', 'moneda' => 'HNL', 'saldo_inicial' => 1000, 'activo' => true,
        ])->assertCreated()->json('data.id');
    }

    private function saldo(int $id): float
    {
        return collect($this->getJson("/api/cuentas-bancarias?empresa_id={$this->empresaId}")->json('data.cuentas'))->firstWhere('id', $id)['saldo'];
    }

    private function vender(array $extra): array
    {
        return $this->postJson('/api/ventas', $extra + [
            'empresa_id' => $this->empresaId, 'bodega_id' => $this->bodegaId, 'fecha_venta' => today()->toDateString(),
            'detalles' => [['producto_id' => $this->producto->id, 'cantidad' => 10, 'precio_unitario' => 100]],
        ])->assertCreated()->json('data');
    }

    public function test_ventas_por_banco_usan_la_cuenta_por_defecto_y_cobran_comision_pos(): void
    {
        $c = $this->cuenta(['comision_pos_pct' => 3]);
        $this->vender(['metodo_pago' => 'tarjeta']);                                   // sin cuenta por defecto: no pasa nada
        $this->assertEquals(1000, $this->saldo($c));

        $this->putJson('/api/bancos/configuracion', ['empresa_id' => $this->empresaId, 'cuenta_tarjeta_id' => $c, 'cuenta_transferencia_id' => $c])->assertOk();
        $v = $this->vender(['metodo_pago' => 'tarjeta']);                              // +1000 −30 comisión
        $this->assertEquals(1970, $this->saldo($c));
        $this->vender(['metodo_pago' => 'efectivo']);                                  // el efectivo no va al banco
        $this->assertEquals(1970, $this->saldo($c));

        $this->postJson("/api/ventas/{$v['id']}/cancelar", ['motivo' => 'Error'])->assertOk();
        $this->assertEquals(1000, $this->saldo($c));                                     // anula venta y comisión
    }

    public function test_cambiar_forma_de_pago_de_una_venta_rehace_el_banco_y_queda_en_bitacora(): void
    {
        $c = $this->cuenta(['comision_pos_pct' => 3]);
        $v = $this->vender(['metodo_pago' => 'efectivo']);
        $this->assertEquals(1000, $this->saldo($c));

        // El motivo es obligatorio
        $this->patchJson("/api/ventas/{$v['id']}/metodo-pago", ['metodo_pago' => 'transferencia', 'cuenta_bancaria_id' => $c])->assertStatus(422);

        // Efectivo → transferencia: entra al banco
        $this->patchJson("/api/ventas/{$v['id']}/metodo-pago", ['metodo_pago' => 'transferencia', 'cuenta_bancaria_id' => $c, 'motivo' => 'Pagó por transferencia'])
            ->assertOk()->assertJsonPath('data.metodo_pago', 'transferencia');
        $this->assertEquals(2000, $this->saldo($c));

        // Transferencia → tarjeta: se anula el movimiento anterior y se cobra la comisión POS
        $this->patchJson("/api/ventas/{$v['id']}/metodo-pago", ['metodo_pago' => 'tarjeta', 'cuenta_bancaria_id' => $c, 'motivo' => 'Era tarjeta'])->assertOk();
        $this->assertEquals(1970, $this->saldo($c));

        // De vuelta a efectivo: sale del banco
        $this->patchJson("/api/ventas/{$v['id']}/metodo-pago", ['metodo_pago' => 'efectivo', 'motivo' => 'Corrección'])->assertOk();
        $this->assertEquals(1000, $this->saldo($c));
        $this->patchJson("/api/ventas/{$v['id']}/metodo-pago", ['metodo_pago' => 'efectivo', 'motivo' => 'Igual'])->assertStatus(422);

        // Cada cambio deja una fila con el motivo y los valores anteriores/nuevos
        $filas = DB::table('bitacora')->where('entidad_tipo', 'Venta')->where('entidad_id', $v['id'])->where('accion', 'editar')->orderBy('id')->get();
        $this->assertCount(3, $filas);
        $this->assertStringContainsString('Efectivo → Transferencia. Motivo: Pagó por transferencia', $filas[0]->descripcion);
        $this->assertEquals('Efectivo', json_decode($filas[0]->valores_anteriores, true)['metodo_pago']);

        // Ventas al crédito no se cambian
        $cli = DB::table('clientes')->insertGetId(['empresa_id' => $this->empresaId, 'nombre' => 'Cliente', 'activo' => true]);
        $cr = $this->vender(['condicion' => 'credito', 'cliente_id' => $cli, 'dias_credito' => 30]);
        $this->patchJson("/api/ventas/{$cr['id']}/metodo-pago", ['metodo_pago' => 'transferencia', 'motivo' => 'x x x'])->assertStatus(422);
    }

    public function test_compras_pagos_y_pago_de_tarjeta_salen_del_banco(): void
    {
        $c = $this->cuenta();
        $compra = $this->postJson('/api/compras', [
            'empresa_id' => $this->empresaId, 'proveedor_id' => $this->proveedorId, 'bodega_id' => $this->bodegaId,
            'numero_factura' => 'F1', 'fecha_compra' => today()->toDateString(), 'metodo_pago' => 'transferencia', 'cuenta_bancaria_id' => $c,
            'detalles' => [['producto_id' => $this->producto->id, 'cantidad' => 2, 'costo_unitario' => 100]],
        ])->assertCreated()->json('data');
        $this->assertEquals(800, $this->saldo($c));

        // Cambiar a efectivo devuelve el dinero a la cuenta
        $this->patchJson("/api/compras/{$compra['id']}/condicion", ['condicion' => 'contado', 'metodo_pago' => 'efectivo'])->assertOk();
        $this->assertEquals(1000, $this->saldo($c));

        $t = $this->postJson('/api/tarjetas-credito', ['empresa_id' => $this->empresaId, 'nombre' => 'Visa', 'banco' => 'BAC', 'ultimos4' => '9999', 'activo' => true])->json('data.id');
        $this->postJson("/api/tarjetas-credito/{$t}/pagos", ['monto' => 300, 'metodo_pago' => 'transferencia', 'cuenta_bancaria_id' => $c])->assertCreated();
        $this->assertEquals(700, $this->saldo($c));
    }

    public function test_deposito_de_caja_transferencia_en_dolares_manual_y_conciliacion(): void
    {
        $hnl = $this->cuenta();
        $usd = $this->cuenta(['nombre' => 'Dólares', 'ultimos4' => '5555', 'moneda' => 'USD', 'saldo_inicial' => 0]);

        // Una cuenta en dólares no se puede usar en documentos (son en lempiras)
        $this->postJson('/api/ventas', [
            'empresa_id' => $this->empresaId, 'bodega_id' => $this->bodegaId, 'fecha_venta' => today()->toDateString(),
            'metodo_pago' => 'transferencia', 'cuenta_bancaria_id' => $usd,
            'detalles' => [['producto_id' => $this->producto->id, 'cantidad' => 1, 'precio_unitario' => 100]],
        ])->assertStatus(422);

        // Depósito de caja: suma al banco y resta del efectivo esperado
        $this->postJson('/api/caja', ['empresa_id' => $this->empresaId, 'monto_inicial' => 2000])->assertCreated();
        $this->postJson("/api/cuentas-bancarias/{$hnl}/deposito-caja", ['monto' => 500])->assertOk();
        $this->assertEquals(1500, $this->saldo($hnl));
        $this->assertEquals(1500, $this->getJson("/api/caja/actual?empresa_id={$this->empresaId}")->json('data.resumen.efectivo_esperado'));
        $this->postJson("/api/cuentas-bancarias/{$usd}/deposito-caja", ['monto' => 10])->assertStatus(422);

        // Transferencia HNL → USD: hay que decir cuánto llegó
        $this->postJson('/api/bancos/transferencias', ['cuenta_origen_id' => $hnl, 'cuenta_destino_id' => $usd, 'monto' => 1000])->assertStatus(422);
        $this->postJson('/api/bancos/transferencias', ['cuenta_origen_id' => $hnl, 'cuenta_destino_id' => $usd, 'monto' => 1000, 'monto_destino' => 40])->assertOk();
        $this->assertEquals(500, $this->saldo($hnl));
        $this->assertEquals(40, $this->saldo($usd));

        // Movimiento manual con categoría
        $cat = collect($this->getJson("/api/bancos/configuracion?empresa_id={$this->empresaId}")->json('data.categorias'))->firstWhere('nombre', 'Planilla')['id'];
        $this->postJson("/api/cuentas-bancarias/{$hnl}/movimientos", ['tipo' => 'salida', 'monto' => 200, 'descripcion' => 'Planilla quincena', 'categoria_banco_id' => $cat])->assertOk();
        $this->assertEquals(300, $this->saldo($hnl));

        // Conciliación y anulación (la transferencia se anula en las dos cuentas)
        $movs = $this->getJson("/api/cuentas-bancarias/{$hnl}/movimientos")->json('data');
        $this->assertEquals(3, $movs['sin_conciliar']['cantidad']);
        $planilla = collect($movs['movimientos'])->firstWhere('origen', 'manual')['id'];
        $this->postJson("/api/movimientos-banco/{$planilla}/conciliar", ['conciliado' => true])->assertOk();
        $this->assertEquals(2, $this->getJson("/api/cuentas-bancarias/{$hnl}/movimientos")->json('data.sin_conciliar.cantidad'));

        $transf = collect($movs['movimientos'])->firstWhere('origen', 'transferencia')['id'];
        $this->postJson("/api/movimientos-banco/{$transf}/anular")->assertOk();
        $this->assertEquals(1300, $this->saldo($hnl));
        $this->assertEquals(0, $this->saldo($usd));
    }

    public function test_permiso_finanzas(): void
    {
        $rol = Rol::create(['nombre' => 'Cajero', 'modulos' => ['ventas']]);
        $cajero = User::create(['nombre' => 'Cajero', 'correo' => 'c@c.com', 'password' => 'x']);
        DB::table('usuarios_empresas')->insert(['usuario_id' => $cajero->id, 'empresa_id' => $this->empresaId, 'rol_id' => $rol->id, 'activo' => true]);
        $v = $this->vender(['condicion' => 'credito', 'cliente_id' => DB::table('clientes')->insertGetId(['empresa_id' => $this->empresaId, 'nombre' => 'X', 'activo' => true])]);

        $this->actingAs($cajero);
        $this->getJson("/api/cuentas-por-cobrar?empresa_id={$this->empresaId}")->assertForbidden();
        $this->getJson("/api/cuentas-bancarias?empresa_id={$this->empresaId}")->assertForbidden();
        $this->getJson("/api/opciones/cuentas-bancarias?empresa_id={$this->empresaId}")->assertOk();      // selector sí
        $this->postJson("/api/ventas/{$v['id']}/abonos", ['monto' => 100, 'metodo_pago' => 'efectivo'])->assertCreated(); // cobrar sí

        $rol->update(['modulos' => ['ventas', 'finanzas']]);
        $this->getJson("/api/cuentas-por-cobrar?empresa_id={$this->empresaId}")->assertOk();
    }

    public function test_finanzas_puede_ver_la_factura_pero_no_la_de_otra_empresa(): void
    {
        $v = $this->vender(['condicion' => 'credito', 'cliente_id' => DB::table('clientes')->insertGetId(['empresa_id' => $this->empresaId, 'nombre' => 'X', 'activo' => true])]);

        $rol = Rol::create(['nombre' => 'Contador', 'modulos' => ['finanzas']]);
        $contador = User::create(['nombre' => 'Contador', 'correo' => 'f@f.com', 'password' => 'x']);
        DB::table('usuarios_empresas')->insert(['usuario_id' => $contador->id, 'empresa_id' => $this->empresaId, 'rol_id' => $rol->id, 'activo' => true]);
        $this->actingAs($contador);
        $this->getJson("/api/ventas/{$v['id']}?empresa_id={$this->empresaId}")->assertOk()->assertJsonPath('data.id', $v['id'])->assertJsonCount(1, 'data.detalles');

        // Usuario de otra empresa: no la ve aunque tenga finanzas
        $otra = DB::table('empresas')->insertGetId(['nombre' => 'Otra', 'nombre_legal' => 'Otra SA']);
        $ajeno = User::create(['nombre' => 'Ajeno', 'correo' => 'z@z.com', 'password' => 'x']);
        DB::table('usuarios_empresas')->insert(['usuario_id' => $ajeno->id, 'empresa_id' => $otra, 'rol_id' => $rol->id, 'activo' => true]);
        $this->actingAs($ajeno);
        $this->getJson("/api/ventas/{$v['id']}?empresa_id={$otra}")->assertNotFound();
        $this->getJson("/api/ventas/{$v['id']}")->assertNotFound();
    }

    public function test_apartados_restan_del_disponible_sin_tocar_el_saldo_y_quedan_en_bitacora(): void
    {
        $c = $this->cuenta(['saldo_inicial' => 65175.10]);
        $a = $this->postJson("/api/cuentas-bancarias/{$c}/apartados", ['nombre' => 'Reserva', 'monto' => 15000])->assertCreated()->json('data.id');
        $this->postJson("/api/cuentas-bancarias/{$c}/apartados", ['nombre' => 'Reserva aguinaldo', 'monto' => 7000])->assertCreated();
        $this->postJson("/api/cuentas-bancarias/{$c}/apartados", ['nombre' => '', 'monto' => -1])->assertStatus(422);

        $cuenta = collect($this->getJson("/api/cuentas-bancarias?empresa_id={$this->empresaId}")->json('data.cuentas'))->firstWhere('id', $c);
        $this->assertEquals(65175.10, $cuenta['saldo']);
        $this->assertEquals(22000, $cuenta['total_apartado']);
        $this->assertEquals(43175.10, $cuenta['disponible']);
        $this->assertCount(2, $cuenta['apartados']);

        $this->putJson("/api/apartados-banco/{$a}", ['nombre' => 'Reserva', 'monto' => 20000])->assertOk();
        $this->deleteJson("/api/apartados-banco/{$a}")->assertOk();
        $this->assertEquals(58175.10, collect($this->getJson("/api/cuentas-bancarias?empresa_id={$this->empresaId}")->json('data.cuentas'))->firstWhere('id', $c)['disponible']);

        $this->assertEquals(4, DB::table('bitacora')->where('entidad_tipo', 'ApartadoBanco')->count());
    }

    public function test_se_puede_agregar_y_retirar_dinero_de_un_apartado_con_historial(): void
    {
        $c = $this->cuenta(['saldo_inicial' => 50000]);
        $a = $this->postJson("/api/cuentas-bancarias/{$c}/apartados", ['nombre' => 'Reserva', 'monto' => 10000])->assertCreated()->json('data.id');

        $this->postJson("/api/apartados-banco/{$a}/movimiento", ['tipo' => 'agregar', 'monto' => 2500, 'nota' => 'Ventas de la semana'])
            ->assertOk()->assertJsonPath('data.monto', 12500);
        $this->postJson("/api/apartados-banco/{$a}/movimiento", ['tipo' => 'retirar', 'monto' => 4000])
            ->assertOk()->assertJsonPath('data.monto', 8500);
        $this->postJson("/api/apartados-banco/{$a}/movimiento", ['tipo' => 'retirar', 'monto' => 9000])->assertStatus(422); // más de lo que hay
        $this->postJson("/api/apartados-banco/{$a}/movimiento", ['tipo' => 'retirar', 'monto' => 0])->assertStatus(422);

        $cuenta = collect($this->getJson("/api/cuentas-bancarias?empresa_id={$this->empresaId}")->json('data.cuentas'))->firstWhere('id', $c);
        $this->assertEquals(50000, $cuenta['saldo']);           // el saldo del banco no cambia
        $this->assertEquals(41500, $cuenta['disponible']);      // lo retirado vuelve al disponible
        $movs = $cuenta['apartados'][0]['movimientos'];
        $this->assertEquals(['retirar', 'agregar', 'agregar'], array_column($movs, 'tipo'));
        $this->assertEquals([8500, 12500, 10000], array_column($movs, 'saldo'));
    }

    public function test_reporte_de_bancos_del_periodo_con_remanente_apartados_y_totales(): void
    {
        $bac = $this->cuenta(['saldo_inicial' => 81280.97, 'numero' => '730123459088']);
        $occ = $this->cuenta(['banco' => 'Occidente', 'ultimos4' => '8908', 'saldo_inicial' => 31522]);
        $this->cuenta(['banco' => 'BAC', 'nombre' => 'Dólares', 'ultimos4' => '5555', 'moneda' => 'USD', 'saldo_inicial' => 100]);
        $this->postJson("/api/cuentas-bancarias/{$occ}/apartados", ['nombre' => 'Reserva Occidente', 'monto' => 20000])->assertCreated();
        $mov = fn($tipo, $monto, $fecha, $desc) => $this->postJson("/api/cuentas-bancarias/{$bac}/movimientos",
            ['tipo' => $tipo, 'monto' => $monto, 'fecha' => $fecha, 'descripcion' => $desc, 'referencia' => '746059751'])->assertOk();
        $mov('entrada', 1000, '2026-11-20', 'Venta de noviembre');                 // antes del período: va al remanente
        $mov('entrada', 3600, '2026-12-01', 'Venta de spots 3083');
        $mov('salida', 19695.17, '2026-12-02', 'Cuota local #12');

        $r = $this->getJson("/api/bancos/reporte?empresa_id={$this->empresaId}&desde=2026-12-01&hasta=2026-12-02")->assertOk()->json('data');
        $c = collect($r['cuentas'])->firstWhere('id', $bac);
        $this->assertEquals('730123459088', $c['numero']);
        $this->assertEquals(82280.97, $c['remanente']);
        $this->assertCount(2, $c['movimientos']);
        $this->assertEquals('746059751', $c['movimientos'][0]['referencia']);
        $this->assertEquals(85880.97, $c['movimientos'][0]['saldo']);
        $this->assertEquals([3600, 19695.17, 66185.8], [$c['ingresos'], $c['egresos'], $c['saldo']]);
        $this->assertEquals(11522, collect($r['cuentas'])->firstWhere('id', $occ)['disponible']);
        $this->assertEquals(['saldo' => 97707.8, 'apartado' => 20000, 'disponible' => 77707.8], $r['totales']['HNL']);
        $this->assertEquals(100, $r['totales']['USD']['saldo']);

        $sinFechas = $this->getJson("/api/bancos/reporte?empresa_id={$this->empresaId}")->assertOk()->json('data');
        $this->assertEquals(today()->startOfMonth()->toDateString(), $sinFechas['desde']);
    }

    public function test_venta_desde_cotizacion_cae_en_la_cuenta_elegida(): void
    {
        $c = $this->cuenta(['comision_pos_pct' => 3]);
        $cotizar = function () {
            $cot = \App\Models\Cotizacion::create([
                'empresa_id' => $this->empresaId, 'usuario_id' => $this->admin->id, 'numero_cotizacion' => 'COT-' . uniqid(),
                'fecha_cotizacion' => today(), 'subtotal' => 1000, 'descuento' => 0, 'impuesto' => 0, 'total' => 1000, 'estado' => 'aprobada',
            ]);
            \App\Models\DetalleCotizacion::create(['cotizacion_id' => $cot->id, 'producto_id' => $this->producto->id, 'descripcion' => 'Panel', 'cantidad' => 10, 'precio_unitario' => 100, 'subtotal' => 1000]);
            return $cot->id;
        };

        // Sin cuenta elegida ni cuenta por defecto: no pasa por bancos
        $this->postJson('/api/cotizaciones/' . $cotizar() . '/convertir', ['bodega_id' => $this->bodegaId, 'metodo_pago' => 'tarjeta'])->assertSuccessful();
        $this->assertEquals(1000, $this->saldo($c));

        // Con la cuenta elegida: entra el total y se cobra la comisión POS
        $this->postJson('/api/cotizaciones/' . $cotizar() . '/convertir', ['bodega_id' => $this->bodegaId, 'metodo_pago' => 'tarjeta', 'cuenta_bancaria_id' => $c])->assertSuccessful();
        $this->assertEquals(1970, $this->saldo($c));
    }
}
