<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tipificación Impuestos: proveedor “Factura A con leyenda / operación sujeta a retención”.
 * Disparador del régimen código 12 sin potestad de Cuentas a Cobrar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proveedor', function (Blueprint $table) {
            if (! Schema::hasColumn('proveedor', 'retencion_factura_a_leyenda')) {
                $table->boolean('retencion_factura_a_leyenda')
                    ->default(false)
                    ->after('retencionganancia_id');
            }
        });

        $retencionId = DB::table('retencionganancia')
            ->where('codigo', '12')
            ->value('id');

        if ($retencionId) {
            DB::table('proveedor')
                ->where('retencionganancia_id', (int) $retencionId)
                ->update(['retencion_factura_a_leyenda' => true]);
        }
    }

    public function down(): void
    {
        Schema::table('proveedor', function (Blueprint $table) {
            if (Schema::hasColumn('proveedor', 'retencion_factura_a_leyenda')) {
                $table->dropColumn('retencion_factura_a_leyenda');
            }
        });
    }
};
