<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Efectivo que sale o entra de la caja abierta sin ser un gasto ni un documento:
 * retiros (resguardo, el dueño se lleva efectivo), fondo (se agrega cambio) u otros.
 * Los gastos en efectivo de caja son `gastos` con sesion_caja_id, no van aquí.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('movimientos_caja', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->foreignId('sesion_caja_id')->constrained('sesiones_caja');
            $table->foreignId('usuario_id')->constrained('usuarios');
            $table->string('tipo', 10);                  // entrada · salida
            $table->string('concepto', 10);              // retiro · fondo · otro
            $table->decimal('monto', 12, 2);
            $table->string('descripcion', 255);
            $table->boolean('anulado')->default(false);
            $table->foreignId('anulado_por')->nullable()->constrained('usuarios');
            $table->timestamp('anulado_at')->nullable();
            $table->string('motivo_anulacion', 255)->nullable();
            $table->timestamps();

            $table->index('sesion_caja_id');
        });

        Schema::table('sesiones_caja', function (Blueprint $table) {
            $table->decimal('total_retiros', 12, 2)->nullable();
            $table->decimal('total_entradas', 12, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sesiones_caja', fn(Blueprint $t) => $t->dropColumn(['total_retiros', 'total_entradas']));
        Schema::dropIfExists('movimientos_caja');
    }
};
