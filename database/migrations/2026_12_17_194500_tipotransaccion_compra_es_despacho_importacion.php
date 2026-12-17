<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Flag ABM es_despacho_importacion (AFIP 066) para el Libro IVA Digital.
 * La detección en runtime usa solo este atributo (no abreviaturas).
 * Seed inicial en FAI/NCE si existen: cada empresa puede marcar otros tipos en el ABM.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tipotransaccion_compra')) {
            return;
        }

        if (! Schema::hasColumn('tipotransaccion_compra', 'es_despacho_importacion')) {
            Schema::table('tipotransaccion_compra', function (Blueprint $table) {
                $table->boolean('es_despacho_importacion')->default(false)->after('genera_bien_de_uso');
            });
        }

        DB::table('tipotransaccion_compra')
            ->whereRaw('UPPER(TRIM(abreviatura)) IN (?, ?)', ['FAI', 'NCE'])
            ->update(['es_despacho_importacion' => true]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('tipotransaccion_compra')) {
            return;
        }

        if (Schema::hasColumn('tipotransaccion_compra', 'es_despacho_importacion')) {
            Schema::table('tipotransaccion_compra', function (Blueprint $table) {
                $table->dropColumn('es_despacho_importacion');
            });
        }
    }
};
