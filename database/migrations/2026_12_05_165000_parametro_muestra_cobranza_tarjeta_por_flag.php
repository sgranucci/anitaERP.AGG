<?php

use App\Support\Caja\IngresoEgresoConfiguracionSupport;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cobranza de tarjeta por flag de configuración (cualquier entorno).
 * Siembra ie_muestra_cobranza_tarjeta: true solo en Ferli; resto Oculta.
 * No pisa un valor ya cargado.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('parametro_sistema')) {
            return;
        }

        $clave = IngresoEgresoConfiguracionSupport::CLAVE_MUESTRA_COBRANZA_TARJETA;
        if (DB::table('parametro_sistema')->where('clave', $clave)->exists()) {
            return;
        }

        $valor = EntornoEmpresaSupport::esFerli() ? '1' : '0';

        DB::table('parametro_sistema')->insert([
            'clave' => $clave,
            'grupo' => 'Caja / Ingresos y egresos',
            'etiqueta' => 'Cobranza de tarjeta',
            'ayuda' => 'Si está activa, al cargar un ingreso o egreso aparece la opción Cobranza de tarjeta.',
            'tipo' => 'boolean',
            'valor' => $valor,
            'orden' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Cache::forget('parametro_sistema.mapa');
    }

    public function down(): void
    {
        // No borra: puede estar prendido por config operativa.
    }
};
