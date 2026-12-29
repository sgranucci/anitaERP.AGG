<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla compartida por todos los clientes: el default es el comportamiento actual.
 * Los tipos que no mueven stock se destildan en el ABM, no acá.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('tipoarticulo', 'mueve_stock')) {
            return;
        }
        Schema::table('tipoarticulo', function (Blueprint $table) {
            $table->boolean('mueve_stock')->default(true);
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('tipoarticulo', 'mueve_stock')) {
            return;
        }
        Schema::table('tipoarticulo', function (Blueprint $table) {
            $table->dropColumn('mueve_stock');
        });
    }
};
