<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Facturas Local pregunta por cada venta si es la NC de una emisión (venta_nc_id).
 * Sin índice recorría la tabla entera por venta (28/12/2026: ~34 s y 163 millones de filas).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('facturacion_local_emision') && ! Schema::hasIndex('facturacion_local_emision', 'idx_fle_venta_nc')) {
            Schema::table('facturacion_local_emision', function (Blueprint $table) {
                $table->index('venta_nc_id', 'idx_fle_venta_nc');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('facturacion_local_emision') && Schema::hasIndex('facturacion_local_emision', 'idx_fle_venta_nc')) {
            Schema::table('facturacion_local_emision', function (Blueprint $table) {
                $table->dropIndex('idx_fle_venta_nc');
            });
        }
    }
};
