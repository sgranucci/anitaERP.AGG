<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FDO.COM.IN (suscripción/rescate de fondo común de inversión, cód. op. 705) es una
 * transferencia de fondos y se codifica como 10, no como gasto (7).
 *
 * Las tablas de mapeo se siembran desde config solo cuando están vacías, así que los
 * cambios en config/conciliacion_bancaria.php no llegan a una base ya sembrada.
 * Esta migración agrega las filas faltantes (idempotente).
 */
return new class extends Migration
{
    private const CACHE_KEY = 'conciliacion_bancaria.codificacion_mapas_v1';

    public function up(): void
    {
        $now = now();

        if (Schema::hasTable('conciliacion_bancaria_concepto')
            && ! DB::table('conciliacion_bancaria_concepto')->where('patron', 'FDO.COM.IN')->exists()) {
            $orden = (int) DB::table('conciliacion_bancaria_concepto')->max('orden');
            DB::table('conciliacion_bancaria_concepto')->insert([
                'patron' => 'FDO.COM.IN',
                'codigo' => '10',
                'descripcion' => 'TRANSFERENCIAS/PAGOS/DEPOSITOS',
                'es_acumulado' => false,
                'orden' => $orden + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (Schema::hasTable('conciliacion_bancaria_cod_op')
            && ! DB::table('conciliacion_bancaria_cod_op')->where('cod_op', '705')->exists()) {
            $orden = (int) DB::table('conciliacion_bancaria_cod_op')->max('orden');
            DB::table('conciliacion_bancaria_cod_op')->insert([
                'cod_op' => '705',
                'codigo' => '10',
                'orden' => $orden + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Cache::forget(self::CACHE_KEY);
    }

    public function down(): void
    {
        if (Schema::hasTable('conciliacion_bancaria_concepto')) {
            DB::table('conciliacion_bancaria_concepto')->where('patron', 'FDO.COM.IN')->delete();
        }
        if (Schema::hasTable('conciliacion_bancaria_cod_op')) {
            DB::table('conciliacion_bancaria_cod_op')->where('cod_op', '705')->delete();
        }

        Cache::forget(self::CACHE_KEY);
    }
};
