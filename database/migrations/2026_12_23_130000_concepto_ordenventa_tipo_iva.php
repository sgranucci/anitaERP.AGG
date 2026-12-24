<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cada concepto de orden de venta lleva su tipo de IVA.
 * Sellos y similares pueden ir como Exento o No Gravado.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('concepto_ordenventa')) {
            return;
        }

        if (! Schema::hasColumn('concepto_ordenventa', 'impuesto_id')) {
            Schema::table('concepto_ordenventa', function (Blueprint $table) {
                $table->unsignedBigInteger('impuesto_id')->nullable()->after('observacion');
                $table->foreign('impuesto_id', 'fk_concepto_ordenventa_impuesto')
                    ->references('id')->on('impuesto')
                    ->onDelete('restrict')->onUpdate('cascade');
            });
        }

        if (! Schema::hasColumn('concepto_ordenventa', 'tratamiento_fiscal')) {
            Schema::table('concepto_ordenventa', function (Blueprint $table) {
                $table->string('tratamiento_fiscal', 20)->nullable()->after('impuesto_id');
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
