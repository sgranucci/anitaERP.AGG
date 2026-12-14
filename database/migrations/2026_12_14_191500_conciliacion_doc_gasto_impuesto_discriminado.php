<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Código 2 (imp. débitos/créditos) ya no va a una sola cuenta 532050000.
 * El egreso lo discrimina por extracto (débito vs crédito) en 33 % / 67 %
 * con conceptos 550/551/552/555 (ver config documento_gastos.impuesto_debito_credito).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('conciliacion_bancaria_doc_gasto')) {
            return;
        }

        DB::table('conciliacion_bancaria_doc_gasto')
            ->where('codigo', '2')
            ->update([
                'cuenta_codigo' => null,
                'concepto_ivacompra_codigo' => null,
            ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('conciliacion_bancaria_doc_gasto')) {
            return;
        }

        DB::table('conciliacion_bancaria_doc_gasto')
            ->where('codigo', '2')
            ->update([
                'cuenta_codigo' => '532050000',
                'concepto_ivacompra_codigo' => null,
            ]);
    }
};
