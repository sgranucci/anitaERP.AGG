<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cada concepto de orden de venta lleva su tipo de IVA.
 * Sellos y similares pueden ir como Exento o No Gravado.
 *
 * En algún entorno la tabla quedó con el esquema viejo (empresa_id /
 * cuentacontable_id, sin observacion). Esta migración no asume esa columna.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('concepto_ordenventa')) {
            return;
        }

        if (! Schema::hasColumn('concepto_ordenventa', 'observacion')) {
            Schema::table('concepto_ordenventa', function (Blueprint $table) {
                $columna = $table->text('observacion')->nullable();
                if (Schema::hasColumn('concepto_ordenventa', 'nombre')) {
                    $columna->after('nombre');
                }
            });
        }

        if (! Schema::hasColumn('concepto_ordenventa', 'impuesto_id')) {
            Schema::table('concepto_ordenventa', function (Blueprint $table) {
                $columna = $table->unsignedBigInteger('impuesto_id')->nullable();
                if (Schema::hasColumn('concepto_ordenventa', 'observacion')) {
                    $columna->after('observacion');
                }
                if (Schema::hasTable('impuesto')) {
                    $table->foreign('impuesto_id', 'fk_concepto_ordenventa_impuesto')
                        ->references('id')->on('impuesto')
                        ->onDelete('restrict')->onUpdate('cascade');
                }
            });
        }

        if (! Schema::hasColumn('concepto_ordenventa', 'tratamiento_fiscal')) {
            Schema::table('concepto_ordenventa', function (Blueprint $table) {
                $columna = $table->string('tratamiento_fiscal', 20)->nullable();
                if (Schema::hasColumn('concepto_ordenventa', 'impuesto_id')) {
                    $columna->after('impuesto_id');
                }
            });
        }

        $impuestoDefault = (int) config('ordenventa.IMPUESTO_ID', 3);
        if ($impuestoDefault > 0 && Schema::hasTable('impuesto') && DB::table('impuesto')->where('id', $impuestoDefault)->exists()) {
            DB::table('concepto_ordenventa')
                ->whereNull('impuesto_id')
                ->update(['impuesto_id' => $impuestoDefault]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('concepto_ordenventa')) {
            return;
        }

        Schema::table('concepto_ordenventa', function (Blueprint $table) {
            if (Schema::hasColumn('concepto_ordenventa', 'tratamiento_fiscal')) {
                $table->dropColumn('tratamiento_fiscal');
            }
            if (Schema::hasColumn('concepto_ordenventa', 'impuesto_id')) {
                $table->dropForeign('fk_concepto_ordenventa_impuesto');
                $table->dropColumn('impuesto_id');
            }
        });
    }
};
