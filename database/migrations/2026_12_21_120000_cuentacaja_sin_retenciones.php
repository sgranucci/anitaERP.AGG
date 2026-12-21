<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tilde "pago sin retenciones" de cuenta de caja: una OP pagada con esa cuenta no genera
 * Ganancias/IVA/SUSS/IIBB y no admite otros medios.
 * Queda marcada la TARJETA CORPORATIVA BSA (cód. 152, Cta. Puente Compensaciones) que pidió
 * Rubén Barrera (21/12/2026).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cuentacaja')) {
            return;
        }

        if (! Schema::hasColumn('cuentacaja', 'sin_retenciones')) {
            Schema::table('cuentacaja', function (Blueprint $table) {
                $table->boolean('sin_retenciones')->default(false)->after('operativa');
            });
        }

        DB::table('cuentacaja')->whereNull('sin_retenciones')->update(['sin_retenciones' => false]);

        DB::table('cuentacaja')
            ->where('codigo', '152')
            ->where('nombre', 'TARJETA CORPORATIVA BSA')
            ->update(['sin_retenciones' => true]);
    }

    public function down(): void
    {
        if (Schema::hasTable('cuentacaja') && Schema::hasColumn('cuentacaja', 'sin_retenciones')) {
            Schema::table('cuentacaja', function (Blueprint $table) {
                $table->dropColumn('sin_retenciones');
            });
        }
    }
};
