<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gastos fijos (recurrentes): alquiler, luz, internet, planilla… No se registran solos;
 * son recordatorios mensuales que se registran con el formulario ya lleno. Un gasto fijo
 * se registra una sola vez por mes (gastos.gasto_fijo_id + gastos.periodo, sin anulados).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gastos_fijos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->string('nombre', 100);
            $table->foreignId('categoria_gasto_id')->constrained('categorias_gasto');
            $table->foreignId('proveedor_id')->nullable()->constrained('proveedores');
            $table->string('beneficiario', 150)->nullable();
            $table->decimal('monto', 14, 2)->nullable();             // null o monto_variable = se escribe cada mes
            $table->boolean('monto_variable')->default(false);
            $table->unsignedTinyInteger('dia_mes');                   // 1–31 (se ajusta a fin de mes)
            $table->string('metodo_pago', 15)->default('transferencia');
            $table->foreignId('cuenta_bancaria_id')->nullable()->constrained('cuentas_bancarias');
            $table->foreignId('tarjeta_credito_id')->nullable()->constrained('tarjetas_credito');
            $table->string('tipo_documento', 15)->default('factura');
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::table('gastos', function (Blueprint $table) {
            $table->foreignId('gasto_fijo_id')->nullable()->constrained('gastos_fijos');
            $table->char('periodo', 7)->nullable();                   // 2026-12
            $table->index(['gasto_fijo_id', 'periodo']);
        });
    }

    public function down(): void
    {
        Schema::table('gastos', function (Blueprint $t) {
            $t->dropIndex(['gasto_fijo_id', 'periodo']);
            $t->dropForeign(['gasto_fijo_id']);
            $t->dropColumn(['gasto_fijo_id', 'periodo']);
        });
        Schema::dropIfExists('gastos_fijos');
    }
};
