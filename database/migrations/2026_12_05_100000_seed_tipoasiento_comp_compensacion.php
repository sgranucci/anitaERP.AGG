<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tipo de asiento COMP (Compensación cliente-proveedor).
 * Idempotente en todos los entornos.
 */
return new class extends Migration
{
    private const ABREV = 'COMP';

    private const NOMBRE = 'Compensación';

    public function up(): void
    {
        if (! Schema::hasTable('tipoasiento')) {
            return;
        }

        $existe = DB::table('tipoasiento')->where('abreviatura', self::ABREV)->exists();
        if ($existe) {
            return;
        }

        $now = now();
        DB::table('tipoasiento')->insert([
            'nombre' => self::NOMBRE,
            'abreviatura' => self::ABREV,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        // No borrar: puede tener asientos referenciados.
    }
};
