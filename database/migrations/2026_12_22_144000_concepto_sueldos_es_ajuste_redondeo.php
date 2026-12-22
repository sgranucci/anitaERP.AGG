<?php

use App\Support\Sueldos\ConceptoAjusteRedondeoSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marca en el maestro el concepto de ajuste por redondeo.
 * Tabla compartida; default false. El backfill no usa códigos: fórmula ERP o descripción.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('concepto_sueldos')) {
            return;
        }

        if (! Schema::hasColumn('concepto_sueldos', 'es_ajuste_redondeo')) {
            Schema::table('concepto_sueldos', function (Blueprint $table) {
                $col = $table->boolean('es_ajuste_redondeo')->default(false)
                    ->comment('1 = ajuste por redondeo del neto (Anita lo liquida fuera del grupo)');
                if (Schema::hasColumn('concepto_sueldos', 'formula_local_protegida')) {
                    $col->after('formula_local_protegida');
                }
            });
        }

        $filas = DB::table('concepto_sueldos')->get(['id', 'descripcion', 'formula', 'es_ajuste_redondeo']);
        foreach ($filas as $fila) {
            if ((bool) ($fila->es_ajuste_redondeo ?? false)) {
                continue;
            }
            if (! ConceptoAjusteRedondeoSupport::esConcepto($fila)) {
                continue;
            }
            DB::table('concepto_sueldos')->where('id', $fila->id)->update([
                'es_ajuste_redondeo' => true,
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('concepto_sueldos') && Schema::hasColumn('concepto_sueldos', 'es_ajuste_redondeo')) {
            Schema::table('concepto_sueldos', function (Blueprint $table) {
                $table->dropColumn('es_ajuste_redondeo');
            });
        }
    }
};
