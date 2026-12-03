<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\ComprobanteImpresionFormulario;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Origen de sesión aplicable al programa de impresión.
 *
 * - Columna compartida (null = cualquier origen).
 * - En El Bierzo, REPARTO_91_99 queda restringido a sesiones de Remito:
 *   las facturas de repartos 91-99 resuelven por DEFAULT e imprimen Factura.
 * - REPARTO_101 no se toca.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('comprobante_impresion_programa')) {
            return;
        }

        if (! Schema::hasColumn('comprobante_impresion_programa', 'origen_aplicable')) {
            Schema::table('comprobante_impresion_programa', function (Blueprint $table) {
                // plan_con_envios existe en todos los clientes; pedido_solo_si_cliente_divide solo El Bierzo.
                $table->string('origen_aplicable', 20)->nullable()->after('plan_con_envios');
            });
        }

        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        DB::table('comprobante_impresion_programa')
            ->where('codigo', 'REPARTO_91_99')
            ->update([
                'origen_aplicable' => ComprobanteImpresionFormulario::REMITO,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('comprobante_impresion_programa')) {
            return;
        }

        if (EntornoEmpresaSupport::esElBierzo()) {
            DB::table('comprobante_impresion_programa')
                ->where('codigo', 'REPARTO_91_99')
                ->update([
                    'origen_aplicable' => null,
                    'updated_at' => now(),
                ]);
        }

        if (Schema::hasColumn('comprobante_impresion_programa', 'origen_aplicable')) {
            Schema::table('comprobante_impresion_programa', function (Blueprint $table) {
                $table->dropColumn('origen_aplicable');
            });
        }
    }
};
