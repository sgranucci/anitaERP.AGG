<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Flag ABM es_factura_importacion: factura / NC del exterior.
 * Runtime usa solo este atributo (no abreviaturas).
 * Seed inicial en FAM/NCM si existen: cada empresa marca sus tipos en el ABM.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tipotransaccion_compra')) {
            return;
        }

        if (! Schema::hasColumn('tipotransaccion_compra', 'es_factura_importacion')) {
            Schema::table('tipotransaccion_compra', function (Blueprint $table) {
                $columna = $table->boolean('es_factura_importacion')->default(false);
                if (Schema::hasColumn('tipotransaccion_compra', 'es_despacho_importacion')) {
                    $columna->after('es_despacho_importacion');
                }
            });
        }

        DB::table('tipotransaccion_compra')
            ->whereRaw('UPPER(TRIM(abreviatura)) IN (?, ?)', ['FAM', 'NCM'])
            ->update(['es_factura_importacion' => true]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('tipotransaccion_compra')) {
            return;
        }

        if (Schema::hasColumn('tipotransaccion_compra', 'es_factura_importacion')) {
            Schema::table('tipotransaccion_compra', function (Blueprint $table) {
                $table->dropColumn('es_factura_importacion');
            });
        }
    }
};
