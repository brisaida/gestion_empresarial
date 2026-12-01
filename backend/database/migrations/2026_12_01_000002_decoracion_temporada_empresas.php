<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Decoración de temporada (foquitos y saludo navideño) dentro del sistema: cada empresa la puede apagar. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empresas', function (Blueprint $table) {
            $table->boolean('decoracion_temporada')->default(true)->after('redondeo_precio');
        });
    }

    public function down(): void
    {
        Schema::table('empresas', fn(Blueprint $t) => $t->dropColumn('decoracion_temporada'));
    }
};
