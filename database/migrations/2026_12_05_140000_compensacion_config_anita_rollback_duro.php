<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Flag opcional: si Anita falla al postear, deshace el posteo ERP (rollback duro).
 * Default false = política D5 (ERP queda + reintento).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('compensacion_config')) {
            return;
        }
        if (Schema::hasColumn('compensacion_config', 'anita_rollback_duro')) {
            return;
        }
        Schema::table('compensacion_config', function (Blueprint $table) {
            $table->boolean('anita_rollback_duro')->default(false)->after('anita_reintentos_max');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('compensacion_config')) {
            return;
        }
        if (! Schema::hasColumn('compensacion_config', 'anita_rollback_duro')) {
            return;
        }
        Schema::table('compensacion_config', function (Blueprint $table) {
            $table->dropColumn('anita_rollback_duro');
        });
    }
};
