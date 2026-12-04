<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tilde en condición de venta: abre modal de cobranza en facturación mostrador.
 * En El Bierzo marca Contado / Contado efectivo.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('condicionventa') && ! Schema::hasColumn('condicionventa', 'abre_cobranza')) {
            Schema::table('condicionventa', function (Blueprint $table) {
                $table->boolean('abre_cobranza')->default(false)->after('codigo');
            });
        }

        if (! EntornoEmpresaSupport::esElBierzo() || ! Schema::hasColumn('condicionventa', 'abre_cobranza')) {
            return;
        }

        // Contado y Contado efectivo (Bierzo).
        DB::table('condicionventa')
            ->where(function ($q) {
                $q->where('nombre', 'like', 'Contado%')
                    ->orWhereRaw('UPPER(nombre) = ?', ['CONTADO']);
            })
            ->update(['abre_cobranza' => true]);
    }

    public function down(): void
    {
        if (Schema::hasTable('condicionventa') && Schema::hasColumn('condicionventa', 'abre_cobranza')) {
            Schema::table('condicionventa', function (Blueprint $table) {
                $table->dropColumn('abre_cobranza');
            });
        }
    }
};
