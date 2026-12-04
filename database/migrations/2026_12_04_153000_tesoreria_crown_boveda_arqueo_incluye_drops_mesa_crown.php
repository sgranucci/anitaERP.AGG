<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marca arqueos de bóveda cuyo Actual ya incluye billetaje DROP de mesa
 * (para no restar/duplicar al congelar stock_dia ni al encadenar turnos).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! EntornoEmpresaSupport::esCrown()) {
            return;
        }
        if (! Schema::hasTable('tesoreria_crown_boveda_arqueo')
            || Schema::hasColumn('tesoreria_crown_boveda_arqueo', 'incluye_drops_mesa')) {
            return;
        }
        Schema::table('tesoreria_crown_boveda_arqueo', function (Blueprint $table) {
            $table->boolean('incluye_drops_mesa')->default(false)->after('observacion');
        });
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esCrown()) {
            return;
        }
        if (! Schema::hasTable('tesoreria_crown_boveda_arqueo')
            || ! Schema::hasColumn('tesoreria_crown_boveda_arqueo', 'incluye_drops_mesa')) {
            return;
        }
        Schema::table('tesoreria_crown_boveda_arqueo', function (Blueprint $table) {
            $table->dropColumn('incluye_drops_mesa');
        });
    }
};
