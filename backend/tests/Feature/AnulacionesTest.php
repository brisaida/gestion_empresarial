<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AnulacionesTest extends TestCase
{
    use RefreshDatabase;

    private int $empresaId;
    private User $contador;
    private User $jefe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->empresaId = DB::table('empresas')->insertGetId(['nombre' => 'Prueba', 'nombre_legal' => 'Prueba SA']);
        $this->contador  = $this->usuario('Contador', ['finanzas']);
        $this->jefe      = $this->usuario('Cualquier nombre', ['aprobar_anulaciones']);   // aprueba sin tener finanzas
        $this->jefe->forceFill(['pin_firma' => Hash::make('1234')])->save();
        $this->actingAs($this->contador);
    }

    private function usuario(string $rol, ?array $modulos, ?int $empresaId = null): User
    {
        $r = Rol::create(['nombre' => $rol, 'modulos' => $modulos]);
        $u = User::create(['nombre' => $rol, 'correo' => "{$r->id}@a.com", 'password' => 'x']);
        DB::table('usuarios_empresas')->insert(['usuario_id' => $u->id, 'empresa_id' => $empresaId ?? $this->empresaId, 'rol_id' => $r->id, 'activo' => true]);
        return $u;
    }

    private function activar(): void
    {
        $this->actingAs($this->jefe)->putJson('/api/anulaciones/configuracion', ['empresa_id' => $this->empresaId, 'activo' => true])->assertOk();
        $this->actingAs($this->contador);
    }

    private function cuenta(string $nombre = 'Operativa'): int
    {
        return $this->postJson('/api/cuentas-bancarias', [
            'empresa_id' => $this->empresaId, 'banco' => 'BAC', 'nombre' => $nombre, 'tipo' => 'corriente',
            'ultimos4' => '1234', 'moneda' => 'HNL', 'saldo_inicial' => 1000, 'activo' => true,
        ])->assertCreated()->json('data.id');
    }

    private function saldo(int $cuenta): float
    {
        return (float) $this->getJson("/api/cuentas-bancarias/{$cuenta}/movimientos")->json('data.cuenta.saldo');
    }

    private function manual(int $cuenta): int
    {
        $this->postJson("/api/cuentas-bancarias/{$cuenta}/movimientos", ['tipo' => 'salida', 'monto' => 200, 'descripcion' => 'Papelería'])->assertOk();
        return (int) DB::table('movimientos_banco')->max('id');
    }

    private function solicitudId(): int
    {
        return (int) DB::table('solicitudes_anulacion')->max('id');
    }

    public function test_sin_la_opcion_se_anula_directo(): void
    {
        $c = $this->cuenta();
        $m = $this->manual($c);
        $this->postJson("/api/movimientos-banco/{$m}/anular")->assertOk()->assertJsonPath('data.resultado', 'anulado');
        $this->assertEquals(1000, $this->saldo($c));
        $this->assertDatabaseCount('solicitudes_anulacion', 0);
    }

    public function test_solicitar_no_mueve_saldos_y_aprobar_con_pin_anula(): void
    {
        $this->activar();
        $c = $this->cuenta();
        $m = $this->manual($c);

        $this->postJson("/api/movimientos-banco/{$m}/anular")->assertStatus(422);                        // pide motivo
        $this->postJson("/api/movimientos-banco/{$m}/anular", ['motivo' => 'Duplicado'])->assertOk()->assertJsonPath('data.resultado', 'pendiente');
        $this->assertEquals(800, $this->saldo($c));
        $this->postJson("/api/movimientos-banco/{$m}/anular", ['motivo' => 'Otra vez'])->assertStatus(422); // ya hay una pendiente
        $this->getJson("/api/cuentas-bancarias/{$c}/movimientos")->assertJsonPath('data.movimientos.0.anulacion.estado', 'pendiente');

        $s = $this->solicitudId();
        $this->postJson("/api/anulaciones/{$s}/aprobar", ['pin' => '1234'])->assertStatus(422);           // el contador no aprueba
        $this->assertEquals(800, $this->saldo($c));

        $this->actingAs($this->jefe);
        $this->getJson("/api/anulaciones/resumen?empresa_id={$this->empresaId}")->assertJsonPath('data.pendientes', 1);
        $this->getJson("/api/anulaciones?empresa_id={$this->empresaId}&estado=pendiente")->assertJsonPath('data.solicitudes.0.motivo', 'Duplicado');
        $this->postJson("/api/anulaciones/{$s}/aprobar", ['pin' => '9999'])->assertStatus(422);
        $this->postJson("/api/anulaciones/{$s}/aprobar", ['pin' => '1234'])->assertOk();
        $this->postJson("/api/anulaciones/{$s}/aprobar", ['pin' => '1234'])->assertStatus(422);           // ya resuelta

        $this->actingAs($this->contador);
        $this->assertEquals(1000, $this->saldo($c));
        $this->assertDatabaseHas('solicitudes_anulacion', ['id' => $s, 'estado' => 'aprobada', 'solicitado_por' => $this->contador->id, 'resuelto_por' => $this->jefe->id]);
    }

    public function test_rechazar_pide_nota_no_cambia_nada_y_permite_volver_a_pedir(): void
    {
        $this->activar();
        $c = $this->cuenta();
        $m = $this->manual($c);
        $this->postJson("/api/movimientos-banco/{$m}/anular", ['motivo' => 'Error'])->assertOk();
        $s = $this->solicitudId();

        $this->postJson("/api/anulaciones/{$s}/rechazar", ['nota' => 'No'])->assertStatus(422);
        $this->actingAs($this->jefe)->postJson("/api/anulaciones/{$s}/rechazar", [])->assertStatus(422);
        $this->postJson("/api/anulaciones/{$s}/rechazar", ['nota' => 'Está correcto'])->assertOk();

        $this->actingAs($this->contador);
        $this->assertEquals(800, $this->saldo($c));
        $this->postJson("/api/movimientos-banco/{$m}/anular", ['motivo' => 'Sí es error'])->assertOk()->assertJsonPath('data.resultado', 'pendiente');
    }

    public function test_quien_aprueba_anula_en_el_momento_con_su_pin(): void
    {
        $this->activar();
        $c = $this->cuenta();
        $m = $this->manual($c);
        $gerente = $this->usuario('Gerente', null);     // acceso total: también aprueba
        $this->actingAs($gerente);
        $this->postJson("/api/movimientos-banco/{$m}/anular", ['motivo' => 'Error', 'pin' => '4321'])->assertStatus(422); // sin PIN creado
        $gerente->forceFill(['pin_firma' => Hash::make('4321')])->save();
        $this->postJson("/api/movimientos-banco/{$m}/anular", ['motivo' => 'Error'])->assertStatus(422);
        $this->postJson("/api/movimientos-banco/{$m}/anular", ['motivo' => 'Error', 'pin' => '4321'])->assertOk()->assertJsonPath('data.resultado', 'anulado');
        $this->assertEquals(1000, $this->saldo($c));
        $this->assertDatabaseHas('solicitudes_anulacion', ['estado' => 'aprobada', 'motivo' => 'Error', 'resuelto_por' => $gerente->id]);
    }

    public function test_pago_y_cargo_de_tarjeta(): void
    {
        $this->activar();
        $c = $this->cuenta();
        $t = $this->postJson('/api/tarjetas-credito', ['empresa_id' => $this->empresaId, 'nombre' => 'Visa', 'banco' => 'BAC', 'ultimos4' => '4521', 'activo' => true])->json('data.id');
        $this->postJson("/api/tarjetas-credito/{$t}/cargos", ['monto' => 500, 'descripcion' => 'Gasolina'])->assertCreated();
        $this->postJson("/api/tarjetas-credito/{$t}/pagos", ['monto' => 300, 'metodo_pago' => 'transferencia', 'cuenta_bancaria_id' => $c])->assertCreated();
        $saldo = fn() => $this->getJson("/api/tarjetas-credito/{$t}/movimientos")->json('data.tarjeta.saldo');
        $this->assertEquals(200, $saldo());
        $this->getJson("/api/cuentas-bancarias/{$c}/movimientos")->assertJsonPath('data.movimientos.0.documento', ['tipo' => 'tarjeta', 'id' => $t]);

        $this->postJson('/api/pagos-tarjeta/' . DB::table('pagos_tarjeta')->max('id') . '/anular', ['motivo' => 'Monto malo'])->assertJsonPath('data.resultado', 'pendiente');
        $pago = $this->solicitudId();
        $this->postJson('/api/cargos-tarjeta/' . DB::table('cargos_tarjeta')->max('id') . '/anular', ['motivo' => 'No era'])->assertJsonPath('data.resultado', 'pendiente');
        $cargo = $this->solicitudId();
        $this->assertEquals(200, $saldo());

        $this->actingAs($this->jefe)->postJson("/api/anulaciones/{$pago}/aprobar", ['pin' => '1234'])->assertOk();
        $this->actingAs($this->contador);
        $this->assertEquals(500, $saldo());
        $this->assertEquals(1000, $this->saldo($c));                                                    // el dinero vuelve al banco
        $this->actingAs($this->jefe)->postJson("/api/anulaciones/{$cargo}/aprobar", ['pin' => '1234'])->assertOk();
        $this->actingAs($this->contador);
        $this->assertEquals(0, $saldo());
    }

    public function test_transferencia_tiene_una_sola_solicitud_para_las_dos_cuentas(): void
    {
        $this->activar();
        $a = $this->cuenta('A');
        $b = $this->cuenta('B');
        $this->postJson('/api/bancos/transferencias', ['cuenta_origen_id' => $a, 'cuenta_destino_id' => $b, 'monto' => 100])->assertOk();
        [$sale, $entra] = DB::table('movimientos_banco')->orderBy('id')->pluck('id')->all();

        $this->postJson("/api/movimientos-banco/{$entra}/anular", ['motivo' => 'Error'])->assertOk();
        $this->postJson("/api/movimientos-banco/{$sale}/anular", ['motivo' => 'Error'])->assertStatus(422);
        $this->getJson("/api/cuentas-bancarias/{$a}/movimientos")->assertJsonPath('data.movimientos.0.anulacion.estado', 'pendiente');

        $this->actingAs($this->jefe)->postJson('/api/anulaciones/' . $this->solicitudId() . '/aprobar', ['pin' => '1234'])->assertOk();
        $this->actingAs($this->contador);
        $this->assertEquals(1000, $this->saldo($a));
        $this->assertEquals(1000, $this->saldo($b));
    }

    public function test_configuracion_solo_la_cambia_quien_aprueba_y_no_se_cruzan_empresas(): void
    {
        $this->putJson('/api/anulaciones/configuracion', ['empresa_id' => $this->empresaId, 'activo' => true])->assertForbidden();
        $this->activar();
        $this->putJson('/api/anulaciones/configuracion', ['empresa_id' => $this->empresaId, 'activo' => false])->assertForbidden();

        $m = $this->manual($this->cuenta());
        $this->postJson("/api/movimientos-banco/{$m}/anular", ['motivo' => 'Error'])->assertOk();

        $otra  = DB::table('empresas')->insertGetId(['nombre' => 'Otra', 'nombre_legal' => 'Otra SA']);
        $ajeno = $this->usuario('Ajeno', null, $otra);
        $ajeno->forceFill(['pin_firma' => Hash::make('1234')])->save();
        $this->actingAs($ajeno)->postJson('/api/anulaciones/' . $this->solicitudId() . '/aprobar', ['pin' => '1234'])->assertNotFound();
        $this->getJson("/api/anulaciones?empresa_id={$this->empresaId}")->assertForbidden();
    }

    public function test_el_pin_se_bloquea_tras_cinco_intentos(): void
    {
        $this->activar();
        $m = $this->manual($this->cuenta());
        $this->postJson("/api/movimientos-banco/{$m}/anular", ['motivo' => 'Error'])->assertOk();
        $url = '/api/anulaciones/' . $this->solicitudId() . '/aprobar';
        $this->actingAs($this->jefe);
        for ($i = 0; $i < 5; $i++) $this->postJson($url, ['pin' => '0000'])->assertStatus(422);
        $this->postJson($url, ['pin' => '1234'])->assertStatus(422);
        $this->assertDatabaseHas('solicitudes_anulacion', ['estado' => 'pendiente']);
    }

    public function test_solo_acceso_total_administra_los_pin(): void
    {
        $gerente = $this->usuario('Gerente', null);
        $gerente->forceFill(['password' => 'clave-gerente'])->save();
        $datos = fn(string $pin, string $clave = 'clave-gerente') => ['empresa_id' => $this->empresaId, 'password' => $clave, 'pin' => $pin, 'pin_confirmation' => $pin];

        // Quien aprueba sin acceso total no los ve ni los cambia, ni el suyo
        $this->actingAs($this->jefe);
        $this->getJson("/api/pines?empresa_id={$this->empresaId}")->assertForbidden();
        $this->putJson("/api/pines/{$this->jefe->id}", $datos('5555', 'x'))->assertForbidden();

        $this->actingAs($gerente);
        $lista = collect($this->getJson("/api/pines?empresa_id={$this->empresaId}")->assertOk()->json('data'));
        $this->assertEqualsCanonicalizing([$this->jefe->id, $gerente->id], $lista->pluck('id')->all());  // el contador no autoriza
        $this->putJson("/api/pines/{$this->contador->id}", $datos('5555'))->assertStatus(422);
        $this->putJson("/api/pines/{$this->jefe->id}", $datos('5555', 'mala'))->assertStatus(422);
        $this->putJson("/api/pines/{$this->jefe->id}", $datos('12'))->assertStatus(422);
        $this->putJson("/api/pines/{$this->jefe->id}", $datos('5555'))->assertOk();
        $this->putJson("/api/pines/{$gerente->id}", $datos('7777'))->assertOk();                         // también el suyo
        $this->assertTrue(Hash::check('5555', $this->jefe->fresh()->pin_firma));

        $fila = DB::table('bitacora')->where('empresa_id', $this->empresaId)->where('entidad_id', $this->jefe->id)->where('modulo', 'usuarios')->get();
        $this->assertCount(1, $fila);
        $this->assertStringNotContainsString('5555', json_encode($fila));
    }

    public function test_no_se_cambia_el_pin_de_quien_trabaja_en_otra_empresa_ajena(): void
    {
        $gerente = $this->usuario('Gerente', null);
        $gerente->forceFill(['password' => 'clave-gerente'])->save();
        $datos = ['empresa_id' => $this->empresaId, 'password' => 'clave-gerente', 'pin' => '5555', 'pin_confirmation' => '5555'];

        $otra  = DB::table('empresas')->insertGetId(['nombre' => 'Otra', 'nombre_legal' => 'Otra SA']);
        $ajeno = $this->usuario('Ajeno', null, $otra);
        $this->actingAs($gerente)->putJson("/api/pines/{$ajeno->id}", $datos)->assertNotFound();
        $this->putJson("/api/pines/{$ajeno->id}", ['empresa_id' => $otra] + $datos)->assertForbidden();

        $rol = Rol::create(['nombre' => 'Ventas', 'modulos' => ['ventas']]);
        DB::table('usuarios_empresas')->insert(['usuario_id' => $this->jefe->id, 'empresa_id' => $otra, 'rol_id' => $rol->id, 'activo' => true]);
        $this->putJson("/api/pines/{$this->jefe->id}", $datos)->assertStatus(422);

        // El administrador del sistema sí puede, y también asigna el suyo
        $sa = User::create(['nombre' => 'SA', 'correo' => 'sa@a.com', 'password' => 'clave-sa']);
        $sa->forceFill(['es_super_admin' => true])->save();
        $this->actingAs($sa)->putJson("/api/pines/{$this->jefe->id}", ['password' => 'clave-sa'] + $datos)->assertOk();
        $this->putJson("/api/pines/{$sa->id}", ['password' => 'clave-sa'] + $datos)->assertOk();
    }

    public function test_venta_abono_compra_pago_y_gasto_tambien_piden_aprobacion(): void
    {
        $this->activar();
        $vende = $this->usuario('Ventas y compras', ['ventas', 'compras', 'finanzas']);
        $bodega = DB::table('bodegas')->insertGetId(['empresa_id' => $this->empresaId, 'nombre' => 'Tienda']);
        $prov = DB::table('proveedores')->insertGetId(['empresa_id' => $this->empresaId, 'nombre' => 'LED', 'activo' => true]);
        $cli  = DB::table('clientes')->insertGetId(['empresa_id' => $this->empresaId, 'nombre' => 'Ana', 'activo' => true]);
        $prod = \App\Models\Producto::create(['empresa_id' => $this->empresaId, 'nombre' => 'Panel', 'costo' => 50, 'precio_venta' => 100, 'activo' => true]);
        \App\Models\Existencia::create(['empresa_id' => $this->empresaId, 'bodega_id' => $bodega, 'producto_id' => $prod->id, 'cantidad' => 100, 'cantidad_reservada' => 0]);
        $stock = fn() => (float) DB::table('existencias')->where('producto_id', $prod->id)->value('cantidad');
        $aprobar = fn() => $this->actingAs($this->jefe)->postJson('/api/anulaciones/' . $this->solicitudId() . '/aprobar', ['pin' => '1234'])->assertOk();
        $pedir = function (string $url) use ($vende) {
            $this->actingAs($vende)->postJson($url)->assertStatus(422);                                 // siempre con motivo
            $this->postJson($url, ['motivo' => 'Equivocado'])->assertOk()->assertJsonPath('data.resultado', 'pendiente');
            $this->postJson($url, ['motivo' => 'Otra vez'])->assertStatus(422);
        };

        $this->actingAs($vende);
        $v = $this->postJson('/api/ventas', ['empresa_id' => $this->empresaId, 'bodega_id' => $bodega, 'cliente_id' => $cli, 'condicion' => 'credito', 'fecha_venta' => today()->toDateString(),
            'detalles' => [['producto_id' => $prod->id, 'cantidad' => 10, 'precio_unitario' => 100]]])->assertCreated()->json('data');
        $this->postJson("/api/ventas/{$v['id']}/abonos", ['monto' => 200, 'metodo_pago' => 'transferencia'])->assertCreated();
        $venta = fn() => DB::table('ventas')->find($v['id']);
        $saldo = (float) $venta()->saldo_pendiente;

        // Abono: el saldo solo vuelve al aprobar
        $pedir('/api/abonos/' . DB::table('abonos_venta')->max('id') . '/anular');
        $this->assertEquals($saldo, (float) $venta()->saldo_pendiente);
        $this->getJson("/api/abonos?empresa_id={$this->empresaId}")->assertJsonPath('data.0.anulacion.estado', 'pendiente');
        $aprobar();
        $this->assertEquals($saldo + 200, (float) $venta()->saldo_pendiente);

        // Venta: el stock solo vuelve al aprobar
        $pedir("/api/ventas/{$v['id']}/cancelar");
        $this->assertEquals(90, $stock());
        $this->getJson("/api/ventas?empresa_id={$this->empresaId}")->assertJsonPath('data.0.anulacion.estado', 'pendiente')->assertJsonPath('data.0.estado', 'completada');
        $aprobar();
        $this->assertEquals(100, $stock());
        $this->assertSame('cancelada', $venta()->estado);
        $this->assertSame('Equivocado', $venta()->motivo_cancelacion);

        // Pago a proveedor y compra
        $this->actingAs($vende);
        $c = $this->postJson('/api/compras', ['empresa_id' => $this->empresaId, 'proveedor_id' => $prov, 'bodega_id' => $bodega, 'numero_factura' => 'F-1', 'fecha_compra' => today()->toDateString(), 'condicion' => 'credito',
            'detalles' => [['producto_id' => $prod->id, 'cantidad' => 10, 'costo_unitario' => 100]]])->assertCreated()->json('data');
        $this->postJson("/api/compras/{$c['id']}/pagos", ['monto' => 300, 'metodo_pago' => 'transferencia'])->assertCreated();
        $compra = fn() => DB::table('compras')->find($c['id']);
        $debe = (float) $compra()->saldo_pendiente;
        $pedir('/api/pagos-compra/' . DB::table('pagos_compra')->max('id') . '/anular');
        $this->assertEquals($debe, (float) $compra()->saldo_pendiente);
        $aprobar();
        $this->assertEquals($debe + 300, (float) $compra()->saldo_pendiente);
        $pedir("/api/compras/{$c['id']}/cancelar");
        $this->assertSame('pendiente', $compra()->estado);
        $aprobar();
        $this->assertSame('cancelada', $compra()->estado);

        // Gasto
        $this->actingAs($vende);
        $cat = $this->getJson("/api/categorias-gasto?empresa_id={$this->empresaId}")->json('data.0.id');
        $g = $this->postJson('/api/gastos', ['empresa_id' => $this->empresaId, 'fecha' => today()->toDateString(), 'categoria_gasto_id' => $cat, 'descripcion' => 'Flete',
            'tipo_documento' => 'sin_documento', 'total' => 100, 'metodo_pago' => 'efectivo'])->assertCreated()->json('data.id');
        $pedir("/api/gastos/{$g}/anular");
        $this->assertDatabaseHas('gastos', ['id' => $g, 'anulado' => false]);
        $aprobar();
        $this->assertDatabaseHas('gastos', ['id' => $g, 'anulado' => true, 'motivo_anulacion' => 'Equivocado']);
    }

    public function test_quien_solo_vende_ve_solo_sus_solicitudes(): void
    {
        $this->activar();
        $m = $this->manual($this->cuenta());
        $this->postJson("/api/movimientos-banco/{$m}/anular", ['motivo' => 'Error'])->assertOk();

        $this->actingAs($this->usuario('Vendedor', ['ventas']));
        $this->getJson("/api/anulaciones/resumen?empresa_id={$this->empresaId}")->assertOk()->assertJsonPath('data.pendientes', 0);
        $this->getJson("/api/anulaciones?empresa_id={$this->empresaId}")->assertOk()->assertJsonCount(0, 'data.solicitudes');
    }

    public function test_no_se_reciben_ni_cancelan_compras_de_otra_empresa(): void
    {
        $prov = DB::table('proveedores')->insertGetId(['empresa_id' => $this->empresaId, 'nombre' => 'LED', 'activo' => true]);
        $bodega = DB::table('bodegas')->insertGetId(['empresa_id' => $this->empresaId, 'nombre' => 'Tienda']);
        $c = DB::table('compras')->insertGetId(['empresa_id' => $this->empresaId, 'proveedor_id' => $prov, 'bodega_id' => $bodega, 'usuario_id' => $this->contador->id, 'fecha_compra' => today(), 'estado' => 'pendiente']);
        $otra = DB::table('empresas')->insertGetId(['nombre' => 'Otra', 'nombre_legal' => 'Otra SA']);
        $this->actingAs($this->usuario('Ajeno', null, $otra));
        $this->postJson("/api/compras/{$c}/cancelar", ['motivo' => 'Error'])->assertNotFound();
        $this->postJson("/api/compras/{$c}/recibir")->assertNotFound();
        $this->assertDatabaseHas('compras', ['id' => $c, 'estado' => 'pendiente']);
    }
}
