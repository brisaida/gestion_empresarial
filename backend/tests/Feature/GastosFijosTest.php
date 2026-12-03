<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GastosFijosTest extends TestCase
{
    use RefreshDatabase;

    private int $empresaId;
    private int $proveedorId;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 09:00:00');
        $this->empresaId   = DB::table('empresas')->insertGetId(['nombre' => 'Prueba', 'nombre_legal' => 'Prueba SA']);
        $this->proveedorId = DB::table('proveedores')->insertGetId(['empresa_id' => $this->empresaId, 'nombre' => 'Inmobiliaria', 'rtn' => '0801', 'activo' => true]);
        $admin = User::create(['nombre' => 'Admin', 'correo' => 'a@a.com', 'password' => 'x']);
        $admin->forceFill(['es_super_admin' => true])->save();
        $this->actingAs($admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function categoria(string $nombre): int
    {
        return collect($this->getJson("/api/categorias-gasto?empresa_id={$this->empresaId}")->json('data'))->firstWhere('nombre', $nombre)['id'];
    }

    private function fijo(array $extra): int
    {
        return $this->postJson('/api/gastos-fijos', $extra + [
            'empresa_id' => $this->empresaId, 'categoria_gasto_id' => $this->categoria('Alquiler'),
            'metodo_pago' => 'efectivo', 'monto_variable' => false,
        ])->assertCreated()->json('data.id');
    }

    private function estado(?string $periodo = null): array
    {
        $q = "/api/gastos-fijos?empresa_id={$this->empresaId}" . ($periodo ? "&periodo={$periodo}" : '');
        return collect($this->getJson($q)->assertOk()->json('data.fijos'))->keyBy('nombre')->all();
    }

    public function test_estados_del_mes_y_registrar_una_sola_vez(): void
    {
        $alquiler = $this->fijo(['nombre' => 'Alquiler local', 'proveedor_id' => $this->proveedorId, 'monto' => 15000, 'dia_mes' => 5]);
        $this->fijo(['nombre' => 'Internet', 'monto' => 1200, 'dia_mes' => 14]);
        $this->fijo(['nombre' => 'Luz', 'categoria_gasto_id' => $this->categoria('Energía eléctrica'), 'monto_variable' => true, 'dia_mes' => 31]);
        $this->postJson('/api/gastos-fijos', ['empresa_id' => $this->empresaId, 'nombre' => 'Sin monto', 'categoria_gasto_id' => $this->categoria('Agua'),
            'metodo_pago' => 'efectivo', 'dia_mes' => 3])->assertStatus(422);

        $e = $this->estado();
        $this->assertSame('vencido', $e['Alquiler local']['estado']);
        $this->assertSame('vence_pronto', $e['Internet']['estado']);
        $this->assertSame('pendiente', $e['Luz']['estado']);
        $this->assertSame('2026-12-31', $e['Luz']['vence']);
        $this->assertSame('0801', $e['Alquiler local']['rtn']);

        // Febrero: el día 31 se ajusta a fin de mes
        $this->assertSame('2027-02-28', $this->estado('2027-02')['Luz']['vence']);

        $gasto = [
            'empresa_id' => $this->empresaId, 'categoria_gasto_id' => $this->categoria('Alquiler'), 'descripcion' => 'Alquiler diciembre',
            'tipo_documento' => 'recibo', 'total' => 15000, 'metodo_pago' => 'efectivo', 'gasto_fijo_id' => $alquiler, 'periodo' => '2026-12',
        ];
        $g = $this->postJson('/api/gastos', $gasto)->assertCreated()->json('data');
        $this->assertSame('2026-12', $g['periodo']);
        $this->postJson('/api/gastos', $gasto)->assertStatus(422)->assertJsonPath('message', fn($m) => str_contains($m, 'ya está registrado'));

        $e = $this->estado();
        $this->assertSame('registrado', $e['Alquiler local']['estado']);
        $this->assertSame($g['numero'], $e['Alquiler local']['gasto']['numero']);
        $this->assertSame('pendiente', $this->estado('2027-01')['Alquiler local']['estado']);   // otro mes: sin registrar

        // Al anularlo vuelve a quedar pendiente y se puede registrar otra vez
        $this->postJson("/api/gastos/{$g['id']}/anular", ['motivo' => 'Monto equivocado'])->assertOk();
        $this->assertSame('vencido', $this->estado()['Alquiler local']['estado']);
        $this->postJson('/api/gastos', $gasto)->assertCreated();
    }

    public function test_editar_desactivar_y_dashboard(): void
    {
        // Sin gastos ni fijos, el dashboard no muestra el bloque
        $this->assertNull($this->getJson("/api/dashboard?empresa_id={$this->empresaId}")->assertOk()->json('data.gastos'));

        $id = $this->fijo(['nombre' => 'Alquiler', 'monto' => 15000, 'dia_mes' => 5]);
        $this->fijo(['nombre' => 'Internet', 'monto' => 1200, 'dia_mes' => 12]);
        $d = $this->getJson("/api/dashboard?empresa_id={$this->empresaId}")->json('data.gastos');
        $this->assertSame(1, $d['fijos_vencidos']);
        $this->assertSame(1, $d['fijos_vence_pronto']);
        $this->assertEquals(0, $d['gastos_mes']);

        $this->putJson("/api/gastos-fijos/{$id}", ['nombre' => 'Alquiler local', 'categoria_gasto_id' => $this->categoria('Alquiler'),
            'monto' => 16000, 'dia_mes' => 20, 'metodo_pago' => 'efectivo', 'activo' => false])->assertOk();
        $this->assertArrayNotHasKey('Alquiler local', $this->estado());
        $inactivos = $this->getJson("/api/gastos-fijos?empresa_id={$this->empresaId}&todos=1")->json('data.inactivos');
        $this->assertSame('Alquiler local', $inactivos[0]['nombre']);

        // Tarjeta obligatoria si se paga con tarjeta
        $this->postJson('/api/gastos-fijos', ['empresa_id' => $this->empresaId, 'nombre' => 'Software', 'categoria_gasto_id' => $this->categoria('Otros'),
            'monto' => 500, 'dia_mes' => 1, 'metodo_pago' => 'tarjeta'])->assertStatus(422);

        $this->assertGreaterThanOrEqual(3, DB::table('bitacora')->where('entidad_tipo', 'GastoFijo')->count());
    }
}
