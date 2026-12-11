<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Index de clientes: consulta Anita «nombre empieza con» (LIKE 'texto%').
 * Sin este índice MySQL hace full scan + filesort en ~11k filas.
 */
return new class extends Migration
{
    private const INDICE = 'cliente_nombre_index';

    public function up(): void
    {
        if (! Schema::hasTable('cliente') || Schema::hasIndex('cliente', self::INDICE)) {
            return;
        }

        Schema::table('cliente', function (Blueprint $table) {
            $table->index('nombre', self::INDICE);
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('cliente') || ! Schema::hasIndex('cliente', self::INDICE)) {
            return;
        }

        Schema::table('cliente', function (Blueprint $table) {
            $table->dropIndex(self::INDICE);
        });
    }
};
