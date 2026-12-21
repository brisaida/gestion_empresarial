<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A qué cargos de la tarjeta se aplica un pago al banco. Un pago puede repartirse en
 * varios cargos; lo que no se aplica a ninguno (y los pagos sin aplicaciones) cubre los
 * cargos más antiguos primero, como el abono general en cuentas por cobrar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aplicaciones_pago_tarjeta', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pago_tarjeta_id')->constrained('pagos_tarjeta')->cascadeOnDelete();
            $table->foreignId('cargo_tarjeta_id')->constrained('cargos_tarjeta');
            $table->decimal('monto', 14, 2);
            $table->timestamps();

            $table->index('cargo_tarjeta_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aplicaciones_pago_tarjeta');
    }
};
