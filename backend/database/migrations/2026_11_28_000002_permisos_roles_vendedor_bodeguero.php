<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Los roles de ejemplo "Vendedor" y "Bodeguero" se crearon con acceso total (modulos = null).
 * Se les ponen permisos acordes a su nombre. Solo si siguen con acceso total (no se tocan si alguien ya los ajustó).
 */
return new class extends Migration
{
    private const PERMISOS = [
        'Vendedor'  => ['dashboard', 'ventas', 'cotizaciones'],
        'Bodeguero' => ['inventario', 'traslados'],
    ];

    public function up(): void
    {
        foreach (self::PERMISOS as $nombre => $modulos) {
            DB::table('roles')->where('nombre', $nombre)->whereNull('modulos')
                ->update(['modulos' => json_encode($modulos), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // json no se puede comparar con "=" en Postgres: se compara en PHP
        foreach (self::PERMISOS as $nombre => $modulos) {
            DB::table('roles')->where('nombre', $nombre)->get(['id', 'modulos'])
                ->filter(fn($r) => json_decode((string) $r->modulos, true) === $modulos)
                ->each(fn($r) => DB::table('roles')->where('id', $r->id)->update(['modulos' => null]));
        }
    }
};
