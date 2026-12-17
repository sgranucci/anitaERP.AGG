<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cheque emitido discriminado en la pata banco del asiento (una línea por cheque).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('asiento_movimiento')) {
            return;
        }

        if (Schema::hasColumn('asiento_movimiento', 'cheque_id')) {
            return;
        }

        Schema::table('asiento_movimiento', function (Blueprint $table) {
            $table->unsignedBigInteger('cheque_id')->nullable()->after('nro_ordencompra');
            $table->index('cheque_id', 'asiento_movimiento_cheque_id_idx');
        });

        if (Schema::hasTable('cheque')) {
            Schema::table('asiento_movimiento', function (Blueprint $table) {
                $table->foreign('cheque_id', 'fk_asiento_movimiento_cheque')
                    ->references('id')
                    ->on('cheque')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('asiento_movimiento')
            || ! Schema::hasColumn('asiento_movimiento', 'cheque_id')) {
            return;
        }

        Schema::table('asiento_movimiento', function (Blueprint $table) {
            try {
                $table->dropForeign('fk_asiento_movimiento_cheque');
            } catch (\Throwable) {
                // Índice/FK puede no existir en installs parciales.
            }
            try {
                $table->dropIndex('asiento_movimiento_cheque_id_idx');
            } catch (\Throwable) {
                //
            }
            $table->dropColumn('cheque_id');
        });
    }
};
