<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Redondeo máximo (en pesos) entre lo cobrado y el total de la factura de mostrador.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('facturacion_mostrador_config')
            || Schema::hasColumn('facturacion_mostrador_config', 'tolerancia_redondeo')) {
            return;
        }

        Schema::table('facturacion_mostrador_config', function (Blueprint $table) {
            $table->decimal('tolerancia_redondeo', 10, 2)->default(1.00)->after('tipotransaccion_caja_id');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('facturacion_mostrador_config')
            || ! Schema::hasColumn('facturacion_mostrador_config', 'tolerancia_redondeo')) {
            return;
        }

        Schema::table('facturacion_mostrador_config', function (Blueprint $table) {
            $table->dropColumn('tolerancia_redondeo');
        });
    }
};
