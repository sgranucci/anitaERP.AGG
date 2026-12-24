<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cada concepto de OV indica si entra en la base de percepción de IVA.
 * Los existentes quedan marcados como que sí van.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('concepto_ordenventa')) {
            return;
        }

        if (! Schema::hasColumn('concepto_ordenventa', 'incluye_percepcion_iva')) {
            Schema::table('concepto_ordenventa', function (Blueprint $table) {
                $table->boolean('incluye_percepcion_iva')->default(true)->after('tratamiento_fiscal');
            });
        }

        DB::table('concepto_ordenventa')->update(['incluye_percepcion_iva' => true]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('concepto_ordenventa')) {
            return;
        }

        if (Schema::hasColumn('concepto_ordenventa', 'incluye_percepcion_iva')) {
            Schema::table('concepto_ordenventa', function (Blueprint $table) {
                $table->dropColumn('incluye_percepcion_iva');
            });
        }
    }
};
