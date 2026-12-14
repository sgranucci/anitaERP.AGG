<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bien_uso') || ! Schema::hasColumn('bien_uso', 'tipo_bien')) {
            return;
        }

        Schema::table('bien_uso', function (Blueprint $table) {
            $table->char('tipo_bien', 1)
                ->nullable()
                ->comment('I=instalaciones, M=maquinas, P=pcs; null=no es inventario IT')
                ->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('bien_uso') || ! Schema::hasColumn('bien_uso', 'tipo_bien')) {
            return;
        }

        if (DB::table('bien_uso')->whereNull('tipo_bien')->exists()) {
            return;
        }

        Schema::table('bien_uso', function (Blueprint $table) {
            $table->char('tipo_bien', 1)
                ->nullable(false)
                ->comment('I=instalaciones, M=maquinas, P=pcs')
                ->change();
        });
    }
};
