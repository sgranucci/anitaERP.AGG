<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Preferencia de facturación mostrador (El Bierzo): kilos/piezas tipeados
 * ya incluyen la bonificación. Columna en usuario (como precio neto);
 * la UI solo se muestra en El Bierzo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuario', function (Blueprint $table) {
            if (! Schema::hasColumn('usuario', 'factura_kilos_finales_bonificacion')) {
                $table->boolean('factura_kilos_finales_bonificacion')->nullable()->after('factura_concepto_precio_neto');
            }
        });
    }

    public function down(): void
    {
        Schema::table('usuario', function (Blueprint $table) {
            if (Schema::hasColumn('usuario', 'factura_kilos_finales_bonificacion')) {
                $table->dropColumn('factura_kilos_finales_bonificacion');
            }
        });
    }
};
