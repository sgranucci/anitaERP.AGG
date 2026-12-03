<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * articulo.suma_kilos: si es false, el artículo no entra en totales de kilos
 * de remito / COT / certificado / abasto (El Bierzo: flete 903).
 *
 * Columna compartida con default true: no cambia sumas existentes hasta que
 * se destilde un artículo. En El Bierzo se marca el 903 (Flete) en false.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('articulo') && ! Schema::hasColumn('articulo', 'suma_kilos')) {
            Schema::table('articulo', function (Blueprint $table) {
                $table->boolean('suma_kilos')->default(true);
            });
        }

        if (EntornoEmpresaSupport::esElBierzo() && Schema::hasColumn('articulo', 'suma_kilos')) {
            DB::table('articulo')
                ->where(function ($q) {
                    $q->where('sku', '903')
                        ->orWhere('sku', '0000000000903');
                })
                ->update(['suma_kilos' => false]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('articulo', 'suma_kilos')) {
            Schema::table('articulo', function (Blueprint $table) {
                $table->dropColumn('suma_kilos');
            });
        }
    }
};
