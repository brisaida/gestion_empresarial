<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Precio de venta sugerido al registrar una compra.
 * - detalle_compras.precio_venta_nuevo: precio que el usuario eligió en la compra; se aplica al recibirla.
 * - empresas.redondeo_precio: múltiplo al que se redondea hacia arriba el precio sugerido (0 = sin redondeo, 1, 5, 10).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('detalle_compras', function (Blueprint $table) {
            $table->decimal('precio_venta_nuevo', 14, 4)->nullable()->after('costo_unitario');
        });
        Schema::table('empresas', function (Blueprint $table) {
            $table->unsignedSmallInteger('redondeo_precio')->default(0)->after('dias_credito');
        });
    }

    public function down(): void
    {
        Schema::table('detalle_compras', fn(Blueprint $t) => $t->dropColumn('precio_venta_nuevo'));
        Schema::table('empresas', fn(Blueprint $t) => $t->dropColumn('redondeo_precio'));
    }
};
