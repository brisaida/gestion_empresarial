<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Historial de un apartado de banco: cada vez que se le agrega o se le retira dinero.
 * El monto del apartado es la suma de sus movimientos (agregar − retirar).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('movimientos_apartado', function (Blueprint $table) {
            $table->id();
            $table->foreignId('apartado_banco_id')->constrained('apartados_banco')->cascadeOnDelete();
            $table->string('tipo', 10); // agregar | retirar
            $table->decimal('monto', 14, 2);
            $table->decimal('saldo', 14, 2); // monto del apartado después del movimiento
            $table->string('nota', 255)->nullable();
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamps();

            $table->index('apartado_banco_id');
        });

        // Apartados existentes: su monto actual queda como primer movimiento.
        foreach (DB::table('apartados_banco')->where('monto', '>', 0)->get() as $a) {
            DB::table('movimientos_apartado')->insert([
                'apartado_banco_id' => $a->id, 'tipo' => 'agregar', 'monto' => $a->monto, 'saldo' => $a->monto,
                'nota' => 'Monto inicial', 'created_at' => $a->created_at, 'updated_at' => $a->created_at,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('movimientos_apartado');
    }
};
