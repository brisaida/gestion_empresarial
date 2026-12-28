<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Anulaciones con aprobación (tarjetas de crédito y bancos). Es opcional por empresa:
 * con `empresas.aprobar_anulaciones` apagado, se anula directo como siempre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empresas', function (Blueprint $table) {
            $table->boolean('aprobar_anulaciones')->default(false);
        });

        Schema::create('solicitudes_anulacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->string('tipo', 30);                 // pago_tarjeta | cargo_tarjeta | movimiento_banco
            $table->unsignedBigInteger('registro_id');  // id del pago, cargo o movimiento
            $table->string('descripcion', 500);
            $table->decimal('monto', 14, 2);
            $table->string('moneda', 3)->default('HNL');
            $table->date('fecha_registro');
            $table->string('motivo', 500);
            $table->string('estado', 20)->default('pendiente'); // pendiente | aprobada | rechazada
            $table->foreignId('solicitado_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->foreignId('resuelto_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamp('resuelto_at')->nullable();
            $table->string('nota_resolucion', 500)->nullable();
            $table->timestamps();

            $table->index(['empresa_id', 'estado']);
            $table->index(['tipo', 'registro_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitudes_anulacion');
        Schema::table('empresas', fn(Blueprint $table) => $table->dropColumn('aprobar_anulaciones'));
    }
};
