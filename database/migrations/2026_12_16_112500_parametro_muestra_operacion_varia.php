<?php

use App\Support\Caja\IngresoEgresoOperacionVariaSupport;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Operación varia (OPV) por flag de configuración (cualquier entorno).
 * Siembra ie_muestra_operacion_varia: true en AGG; resto Oculta.
 * No pisa un valor ya cargado.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('parametro_sistema')) {
            return;
        }

        $clave = IngresoEgresoOperacionVariaSupport::CLAVE_MUESTRA;
        if (DB::table('parametro_sistema')->where('clave', $clave)->exists()) {
            return;
        }

        $valor = EntornoEmpresaSupport::esAgg() ? '1' : '0';

        DB::table('parametro_sistema')->insert([
            'clave' => $clave,
            'grupo' => 'Caja / Ingresos y egresos',
            'etiqueta' => 'Operación varia',
            'ayuda' => 'Si está activa, al cargar un ingreso o egreso aparece la opción Operación varia (OPV): solo asiento contable, sin cuentas de caja.',
            'tipo' => 'boolean',
            'valor' => $valor,
            'orden' => 20,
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
