<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La marca de conciliado pasa a ser la única fuente del estado "conciliado" de un movimiento.
 *
 * - conciliado_at: fecha y hora exactas en que se concilió (fecha_conciliacion queda por compatibilidad).
 * - par_id / grupo_id: de qué cruce nace la marca. Sin ninguno, es una marca suelta (import de Anita,
 *   marcado manual). Al desconciliar el cruce se borran sus marcas.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('conciliacion_bancaria_marca')) {
            return;
        }

        Schema::table('conciliacion_bancaria_marca', function (Blueprint $table) {
            if (! Schema::hasColumn('conciliacion_bancaria_marca', 'conciliado_at')) {
                $table->dateTime('conciliado_at')->nullable()->after('fecha_conciliacion');
            }
            if (! Schema::hasColumn('conciliacion_bancaria_marca', 'par_id')) {
                $table->unsignedBigInteger('par_id')->nullable()->after('usuario_id');
                $table->index('par_id', 'cbm_idx_par');
            }
            if (! Schema::hasColumn('conciliacion_bancaria_marca', 'grupo_id')) {
                $table->unsignedBigInteger('grupo_id')->nullable()->after('par_id');
                $table->index('grupo_id', 'cbm_idx_grupo');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('conciliacion_bancaria_marca')) {
            return;
        }

        Schema::table('conciliacion_bancaria_marca', function (Blueprint $table) {
            foreach (['cbm_idx_par', 'cbm_idx_grupo'] as $idx) {
                try {
                    $table->dropIndex($idx);
                } catch (\Throwable) {
                    // índice inexistente
                }
            }
            foreach (['conciliado_at', 'par_id', 'grupo_id'] as $col) {
                if (Schema::hasColumn('conciliacion_bancaria_marca', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
