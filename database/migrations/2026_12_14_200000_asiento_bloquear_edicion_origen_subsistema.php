<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Control de edición de asientos nacidos en un subsistema.
 * En AGG queda inactivo: Contable modifica cualquier asiento.
 * En el resto sigue activo. Se cambia desde Configuración de asientos.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('configuracion_asiento_contable')) {
            return;
        }

        if (Schema::hasColumn('configuracion_asiento_contable', 'bloquear_edicion_origen_subsistema')) {
            return;
        }

        $activo = ! EntornoEmpresaSupport::esAgg();

        Schema::table('configuracion_asiento_contable', function (Blueprint $table) use ($activo) {
            $table->boolean('bloquear_edicion_origen_subsistema')
                ->default($activo)
                ->comment('1 = el ABM no edita asientos nacidos en un subsistema');
        });

        DB::table('configuracion_asiento_contable')->update([
            'bloquear_edicion_origen_subsistema' => $activo,
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('configuracion_asiento_contable')) {
            return;
        }

        if (! Schema::hasColumn('configuracion_asiento_contable', 'bloquear_edicion_origen_subsistema')) {
            return;
        }

        Schema::table('configuracion_asiento_contable', function (Blueprint $table) {
            $table->dropColumn('bloquear_edicion_origen_subsistema');
        });
    }
};
