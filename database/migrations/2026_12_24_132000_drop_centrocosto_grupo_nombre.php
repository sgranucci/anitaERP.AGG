<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El nombre del grupo vive en centrocosto_grupo. No se copia en cada centro.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('centrocosto') || ! Schema::hasColumn('centrocosto', 'grupo_nombre')) {
            return;
        }

        Schema::table('centrocosto', function (Blueprint $table) {
            $table->dropColumn('grupo_nombre');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('centrocosto') || Schema::hasColumn('centrocosto', 'grupo_nombre')) {
            return;
        }

        Schema::table('centrocosto', function (Blueprint $table) {
            $table->string('grupo_nombre', 80)->nullable()->after('grupo_codigo');
        });
    }
};
