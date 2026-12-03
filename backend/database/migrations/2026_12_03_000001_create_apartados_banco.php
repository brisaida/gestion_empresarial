<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Apartados de una cuenta bancaria: montos fijos que la empresa separa del saldo
 * (reserva, aguinaldo, compra de mercadería…). No son movimientos: no cambian el
 * saldo ni la conciliación, solo calculan el disponible (saldo − apartados).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('apartados_banco', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->foreignId('cuenta_bancaria_id')->constrained('cuentas_bancarias');
            $table->string('nombre', 100);
            $table->decimal('monto', 14, 2);
            $table->string('nota', 255)->nullable();
            $table->timestamps();

            $table->index('cuenta_bancaria_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('apartados_banco');
    }
};
