<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retenciones de una OPA sin facturas aplicadas: base informada como neto gravado o
 * despejada con la tasa de IVA (mismo criterio que la solicitud anticipada).
 * La OPA queda por el total; las retenciones salen del desembolso.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pagoproveedor', function (Blueprint $table) {
            if (! Schema::hasColumn('pagoproveedor', 'retencion_activa')) {
                $table->boolean('retencion_activa')->default(false)->after('monto');
                $table->string('retencion_modo', 20)->nullable()->after('retencion_activa');
                $table->decimal('retencion_neto_gravado', 18, 2)->nullable()->after('retencion_modo');
                $table->decimal('retencion_tasa_iva', 8, 4)->nullable()->after('retencion_neto_gravado');
                $table->decimal('retencion_importe_iva', 18, 2)->nullable()->after('retencion_tasa_iva');
            }
        });
    }

    public function down(): void
    {
        Schema::table('pagoproveedor', function (Blueprint $table) {
            foreach ([
                'retencion_importe_iva',
                'retencion_tasa_iva',
                'retencion_neto_gravado',
                'retencion_modo',
                'retencion_activa',
            ] as $columna) {
                if (Schema::hasColumn('pagoproveedor', $columna)) {
                    $table->dropColumn($columna);
                }
            }
        });
    }
};
