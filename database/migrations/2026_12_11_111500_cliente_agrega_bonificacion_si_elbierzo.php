<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: la bonificación por cantidad queda siempre en «Agrega Bonificacion».
 * El combo del ABM ya no se edita; esta pasada alinea las fichas que estaban en no.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        if (! Schema::hasTable('cliente') || ! Schema::hasColumn('cliente', 'agregabonificacion')) {
            return;
        }

        DB::table('cliente')
            ->where(function ($query) {
                $query->whereNull('agregabonificacion')
                    ->orWhere('agregabonificacion', '<>', 'Agrega Bonificacion');
            })
            ->update(['agregabonificacion' => 'Agrega Bonificacion']);
    }

    public function down(): void
    {
        // No se restaura el «no» anterior: el alta y el guardado vuelven a grabar sí.
    }
};
