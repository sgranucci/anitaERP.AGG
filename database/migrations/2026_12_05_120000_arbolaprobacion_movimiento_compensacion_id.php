<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E3: FK compensacion_id en movimientos de árbol (tipo CP).
 * Tabla compartida: corre en todos los entornos.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('arbolaprobacion_movimiento')) {
            return;
        }
        if (Schema::hasColumn('arbolaprobacion_movimiento', 'compensacion_id')) {
            return;
        }

        Schema::table('arbolaprobacion_movimiento', function (Blueprint $table) {
            $table->unsignedBigInteger('compensacion_id')->nullable()->after('articulo_id');
            if (Schema::hasTable('compensacion')) {
                $table->foreign('compensacion_id', 'fk_arbol_mov_compensacion')
                    ->references('id')->on('compensacion')
                    ->onDelete('cascade')
                    ->onUpdate('cascade');
            }
            $table->index('compensacion_id', 'ix_arbol_mov_compensacion');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('arbolaprobacion_movimiento')
            || ! Schema::hasColumn('arbolaprobacion_movimiento', 'compensacion_id')) {
            return;
        }

        Schema::table('arbolaprobacion_movimiento', function (Blueprint $table) {
            try {
                $table->dropForeign('fk_arbol_mov_compensacion');
            } catch (\Throwable) {
                //
            }
            try {
                $table->dropIndex('ix_arbol_mov_compensacion');
            } catch (\Throwable) {
                //
            }
            $table->dropColumn('compensacion_id');
        });
    }
};
