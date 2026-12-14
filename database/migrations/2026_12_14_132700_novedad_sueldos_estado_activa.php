<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El estado de la novedad solo dice si está disponible. "Incluida" pasa a
 * deducirse de la corrida y de las fechas, no se graba.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('novedad_sueldos')) {
            return;
        }

        DB::table('novedad_sueldos')
            ->whereIn('estado', ['pendiente', 'incluida'])
            ->update(['estado' => 'activa']);

        Schema::table('novedad_sueldos', function (Blueprint $table) {
            $table->string('estado', 20)->default('activa')->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('novedad_sueldos')) {
            return;
        }

        DB::table('novedad_sueldos')
            ->where('estado', 'activa')
            ->update(['estado' => 'pendiente']);

        Schema::table('novedad_sueldos', function (Blueprint $table) {
            $table->string('estado', 20)->default('pendiente')->change();
        });
    }
};
