<?php

use App\Support\Caja\IngresoEgresoMultichequeSupport;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Flag Visible/Oculta para el escenario IMC en I/E (El Bierzo), como cobranza de tarjeta en Ferli.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        if (! Schema::hasTable('parametro_sistema')) {
            return;
        }

        $clave = IngresoEgresoMultichequeSupport::CLAVE_MUESTRA;
        $existente = DB::table('parametro_sistema')->where('clave', $clave)->first();
        $payload = [
            'grupo' => 'Caja / Ingresos y egresos',
            'etiqueta' => 'Ingreso Multicheque',
            'ayuda' => 'Si está activa, al cargar un ingreso o egreso aparece la opción Ingreso Multicheque (IMC).',
            'tipo' => 'boolean',
            'valor' => '1',
            'orden' => 15,
            'updated_at' => now(),
        ];

        if ($existente) {
            return;
        }

        DB::table('parametro_sistema')->insert(array_merge($payload, [
            'clave' => $clave,
            'created_at' => now(),
        ]));

        Cache::forget('parametro_sistema.mapa');
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        if (! Schema::hasTable('parametro_sistema')) {
            return;
        }

        DB::table('parametro_sistema')
            ->where('clave', IngresoEgresoMultichequeSupport::CLAVE_MUESTRA)
            ->delete();
        Cache::forget('parametro_sistema.mapa');
    }
};
