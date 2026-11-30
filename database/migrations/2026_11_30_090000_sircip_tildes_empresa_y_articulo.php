<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SIRCIP: dos tildes, ambas con default 0 (no cambian nada hasta que se marcan).
 *
 * - empresa_jurisdiccion_iibb.sircip: la empresa percibe SIRCIP en esa provincia
 *   (junto con es_agente_percepcion y provincia.sircip_desde).
 * - articulo.sin_percepcion_sircip: bien de uso / insumo de fórmula; su neto no
 *   integra la base de la percepción SIRCIP.
 *
 * Columnas en tablas compartidas con default seguro: corren en todos los clientes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('empresa_jurisdiccion_iibb') && ! Schema::hasColumn('empresa_jurisdiccion_iibb', 'sircip')) {
            Schema::table('empresa_jurisdiccion_iibb', function (Blueprint $table) {
                $table->boolean('sircip')->default(false)->after('consulta_padron');
            });
        }

        if (Schema::hasTable('articulo') && ! Schema::hasColumn('articulo', 'sin_percepcion_sircip')) {
            Schema::table('articulo', function (Blueprint $table) {
                $table->boolean('sin_percepcion_sircip')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('empresa_jurisdiccion_iibb', 'sircip')) {
            Schema::table('empresa_jurisdiccion_iibb', function (Blueprint $table) {
                $table->dropColumn('sircip');
            });
        }
        if (Schema::hasColumn('articulo', 'sin_percepcion_sircip')) {
            Schema::table('articulo', function (Blueprint $table) {
                $table->dropColumn('sin_percepcion_sircip');
            });
        }
    }
};
