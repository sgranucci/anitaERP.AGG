<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drop de mesa: monto de efectivo aparte del voucher (sin fichas).
 * Los drops históricos con billetaje ARS en líneas siguen leyéndose como efectivo.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! EntornoEmpresaSupport::esCrown()) {
            return;
        }
        if (! Schema::hasTable('tesoreria_crown_mesa')
            || Schema::hasColumn('tesoreria_crown_mesa', 'efectivo')) {
            return;
        }

        Schema::table('tesoreria_crown_mesa', function (Blueprint $table) {
            $table->decimal('efectivo', 14, 2)->default(0)->after('voucher');
        });
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esCrown()) {
            return;
        }
        if (! Schema::hasTable('tesoreria_crown_mesa')
            || ! Schema::hasColumn('tesoreria_crown_mesa', 'efectivo')) {
            return;
        }

        Schema::table('tesoreria_crown_mesa', function (Blueprint $table) {
            $table->dropColumn('efectivo');
        });
    }
};
