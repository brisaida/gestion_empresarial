<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gastos operativos de la empresa (alquiler, luz, combustible, honorarios…) con su
 * documento fiscal. Se pagan en efectivo (de la caja abierta o no), por banco o con
 * una tarjeta de la empresa; el pago genera su movimiento en bancos o el cargo en la
 * tarjeta, y los de caja restan del efectivo esperado. Se anulan, nunca se borran.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categorias_gasto', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->string('nombre', 100);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('gastos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->foreignId('usuario_id')->constrained('usuarios');
            $table->string('numero', 20);                          // GAS-000001 por empresa
            $table->date('fecha');
            $table->foreignId('categoria_gasto_id')->constrained('categorias_gasto');
            $table->foreignId('proveedor_id')->nullable()->constrained('proveedores');
            $table->string('beneficiario', 150)->nullable();       // si no es un proveedor del catálogo
            $table->string('descripcion', 255);
            $table->string('tipo_documento', 15)->default('sin_documento'); // factura · recibo · sin_documento
            $table->string('numero_documento', 50)->nullable();
            $table->string('cai', 60)->nullable();
            $table->string('rtn', 20)->nullable();
            $table->decimal('subtotal', 14, 2);
            $table->decimal('isv', 14, 2)->default(0);
            $table->decimal('total', 14, 2);
            $table->string('metodo_pago', 15);                     // efectivo · debito · transferencia · cheque · tarjeta
            $table->foreignId('sesion_caja_id')->nullable()->constrained('sesiones_caja'); // efectivo que salió de la caja
            $table->foreignId('cuenta_bancaria_id')->nullable()->constrained('cuentas_bancarias');
            $table->foreignId('tarjeta_credito_id')->nullable()->constrained('tarjetas_credito');
            $table->string('referencia', 100)->nullable();
            $table->string('adjunto')->nullable();
            $table->text('observaciones')->nullable();
            $table->boolean('anulado')->default(false);
            $table->foreignId('anulado_por')->nullable()->constrained('usuarios');
            $table->timestamp('anulado_at')->nullable();
            $table->string('motivo_anulacion', 255)->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'numero']);
            $table->index(['empresa_id', 'fecha']);
        });

        Schema::table('movimientos_banco', function (Blueprint $table) {
            $table->foreignId('gasto_id')->nullable()->constrained('gastos');
        });
        Schema::table('cargos_tarjeta', function (Blueprint $table) {
            $table->foreignId('gasto_id')->nullable()->constrained('gastos');
        });
        Schema::table('sesiones_caja', function (Blueprint $table) {
            $table->decimal('total_gastos', 12, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sesiones_caja', fn(Blueprint $t) => $t->dropColumn('total_gastos'));
        foreach (['cargos_tarjeta', 'movimientos_banco'] as $tabla) {
            Schema::table($tabla, function (Blueprint $t) {
                $t->dropForeign(['gasto_id']);
                $t->dropColumn('gasto_id');
            });
        }
        Schema::dropIfExists('gastos');
        Schema::dropIfExists('categorias_gasto');
    }
};
