<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bucket de OT y consumo de compañero resueltos al grabar el movimiento.
 * Null = fila anterior sin resolver: la lectura sigue deduciéndolos de lote/OT e historia.
 * Columnas nullables en tabla compartida: corren en todos los clientes sin efecto fuera de Ferli.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('articulo_movimiento')) {
            return;
        }
        Schema::table('articulo_movimiento', function (Blueprint $table) {
            if (! Schema::hasColumn('articulo_movimiento', 'ot_bucket_id')) {
                $table->unsignedBigInteger('ot_bucket_id')->nullable()->after('lote');
                $table->index(['ot_bucket_id', 'articulo_id', 'combinacion_id'], 'am_ot_bucket_idx');
            }
            if (! Schema::hasColumn('articulo_movimiento', 'consumo_companero')) {
                $table->boolean('consumo_companero')->nullable()->after('ot_bucket_id');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('articulo_movimiento')) {
            return;
        }
        Schema::table('articulo_movimiento', function (Blueprint $table) {
            if (Schema::hasColumn('articulo_movimiento', 'consumo_companero')) {
                $table->dropColumn('consumo_companero');
            }
            if (Schema::hasColumn('articulo_movimiento', 'ot_bucket_id')) {
                $table->dropIndex('am_ot_bucket_idx');
                $table->dropColumn('ot_bucket_id');
            }
        });
    }
};
