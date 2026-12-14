<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Anita guarda las dos salidas: vacempl (programada) y vacreal (la de verdad,
 * que puede moverse si se enferma). El tramo (fecha_desde/hasta) no se pisa.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('empleado_ausencia_sueldos')) {
            return;
        }
        if (! Schema::hasColumn('empleado_ausencia_sueldos', 'fecha_programada')) {
            Schema::table('empleado_ausencia_sueldos', function (Blueprint $table) {
                $table->date('fecha_programada')->nullable()->after('fecha_hasta');
            });
        }
        if (! Schema::hasColumn('empleado_ausencia_sueldos', 'fecha_real')) {
            Schema::table('empleado_ausencia_sueldos', function (Blueprint $table) {
                $table->date('fecha_real')->nullable()->after('fecha_programada');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('empleado_ausencia_sueldos')) {
            return;
        }
        if (Schema::hasColumn('empleado_ausencia_sueldos', 'fecha_real')) {
            Schema::table('empleado_ausencia_sueldos', function (Blueprint $table) {
                $table->dropColumn('fecha_real');
            });
        }
        if (Schema::hasColumn('empleado_ausencia_sueldos', 'fecha_programada')) {
            Schema::table('empleado_ausencia_sueldos', function (Blueprint $table) {
                $table->dropColumn('fecha_programada');
            });
        }
    }
};
