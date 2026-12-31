<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Crown: Monotributo nació con coniva=N (seed 2026_10_16).
 * ImpuestoService trata coniva=N como sin IVA y fuerza Exento aunque el
 * renglón diga Gravado. Al monotributista se le emite Factura A con IVA
 * discriminado (Ley 27.618) → coniva=S.
 * En compras el proveedor monotributista sigue sin IVA
 * (OrdencompraTotalesResumen::flConIvaDesdeCondicioniva).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! EntornoEmpresaSupport::esCrown()) {
            return;
        }
        if (! Schema::hasTable('condicioniva')) {
            return;
        }

        DB::table('condicioniva')
            ->where('id', 4)
            ->where('nombre', 'Monotributo')
            ->where('coniva', 'N')
            ->update([
                'coniva' => 'S',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esCrown()) {
            return;
        }
        if (! Schema::hasTable('condicioniva')) {
            return;
        }

        DB::table('condicioniva')
            ->where('id', 4)
            ->where('nombre', 'Monotributo')
            ->where('coniva', 'S')
            ->update([
                'coniva' => 'N',
                'updated_at' => now(),
            ]);
    }
};
