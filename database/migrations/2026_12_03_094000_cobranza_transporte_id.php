<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reparto (transporte) en cobranza — usado en El Bierzo para agrupar
 * facturación/cobranzas y grabar pag_transporte en Anita.
 * Columna nullable: en otros entornos queda sin uso.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('cobranza', 'transporte_id')) {
            return;
        }

        Schema::table('cobranza', function (Blueprint $table) {
            $table->unsignedBigInteger('transporte_id')->nullable()->after('cliente_id');
            $table->index('transporte_id', 'idx_cobranza_transporte_id');
            $table->foreign('transporte_id', 'fk_cobranza_transporte')
                ->references('id')->on('transporte')->onDelete('restrict');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('cobranza', 'transporte_id')) {
            return;
        }

        Schema::table('cobranza', function (Blueprint $table) {
            try {
                $table->dropForeign('fk_cobranza_transporte');
            } catch (\Throwable $e) {
                // Índice/FK puede no existir en installs parciales.
            }
            try {
                $table->dropIndex('idx_cobranza_transporte_id');
            } catch (\Throwable $e) {
                //
            }
            $table->dropColumn('transporte_id');
        });
    }
};
