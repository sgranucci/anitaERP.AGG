<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RIN y REX numeran series distintas por local.
 * La unique vieja (local + numero) quedó junto a uq_ri_local_tipo_numero
 * y bloquea el primer RIN de Pinamar (ya hay REX nº 1).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            return;
        }

        if (! Schema::hasTable('remito_interno')) {
            return;
        }

        try {
            Schema::table('remito_interno', function (Blueprint $table) {
                $table->dropUnique('uq_ri_local_numero');
            });
        } catch (\Throwable $e) {
            // índice ausente
        }
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            return;
        }

        if (! Schema::hasTable('remito_interno')) {
            return;
        }

        try {
            Schema::table('remito_interno', function (Blueprint $table) {
                $table->unique(['local_venta_id', 'numero'], 'uq_ri_local_numero');
            });
        } catch (\Throwable $e) {
            // unique ya existe o hay colisiones RIN/REX
        }
    }
};
