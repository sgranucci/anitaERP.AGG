<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: agente de percepción CABA (901) sin iibb_presentacion_config.
 * Sin esa fila el reporte AGIP de noviembre (y cualquier mes) sale vacío
 * aunque venta_impuesto ya tenga "Perc. Capital Federal …".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        if (! Schema::hasTable('iibb_presentacion_config')) {
            return;
        }

        $provinciaId = (int) (DB::table('provincia')
            ->where('jurisdiccion', '901')
            ->orderBy('id')
            ->value('id') ?? 0);
        if ($provinciaId <= 0) {
            return;
        }

        $now = now();
        $items = [
            [
                'tipo' => 'percepciones',
                'nombre' => 'Percepciones CABA (AGIP)',
                'descripcion' => 'Percepciones IIBB en ventas. Cuenta desde provincia_cuentacontableiibb.',
            ],
            [
                'tipo' => 'retenciones',
                'nombre' => 'Retenciones CABA (AGIP)',
                'descripcion' => 'Retenciones IIBB a proveedores (si la empresa es agente de retención).',
            ],
        ];

        foreach ($items as $item) {
            $configId = (int) (DB::table('iibb_presentacion_config')
                ->where('provincia_id', $provinciaId)
                ->where('tipo', $item['tipo'])
                ->value('id') ?? 0);

            if ($configId <= 0) {
                $configId = (int) DB::table('iibb_presentacion_config')->insertGetId([
                    'provincia_id' => $provinciaId,
                    'tipo' => $item['tipo'],
                    'nombre' => $item['nombre'],
                    'descripcion' => $item['descripcion'],
                    'codigo_actividad_arba' => null,
                    'frecuencia' => 'mensual',
                    'activo' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('iibb_presentacion_config')->where('id', $configId)->update([
                    'nombre' => $item['nombre'],
                    'descripcion' => $item['descripcion'],
                    'frecuencia' => 'mensual',
                    'activo' => true,
                    'updated_at' => $now,
                ]);
            }

            if ($item['tipo'] !== 'percepciones' || $configId <= 0) {
                continue;
            }
            if (! Schema::hasTable('iibb_presentacion_config_cuenta')
                || ! Schema::hasTable('provincia_cuentacontableiibb')) {
                continue;
            }

            $vinculos = DB::table('provincia_cuentacontableiibb')
                ->where('provincia_id', $provinciaId)
                ->whereNotNull('cuentacontable_id')
                ->get(['empresa_id', 'cuentacontable_id']);

            foreach ($vinculos as $vinculo) {
                $empresaId = (int) $vinculo->empresa_id;
                $cuentaId = (int) $vinculo->cuentacontable_id;
                if ($empresaId <= 0 || $cuentaId <= 0) {
                    continue;
                }
                $ya = DB::table('iibb_presentacion_config_cuenta')
                    ->where('iibb_presentacion_config_id', $configId)
                    ->where('empresa_id', $empresaId)
                    ->where('cuentacontable_id', $cuentaId)
                    ->exists();
                if ($ya) {
                    continue;
                }
                DB::table('iibb_presentacion_config_cuenta')->insert([
                    'iibb_presentacion_config_id' => $configId,
                    'empresa_id' => $empresaId,
                    'cuentacontable_id' => $cuentaId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        if (! Schema::hasTable('iibb_presentacion_config')) {
            return;
        }

        $provinciaId = (int) (DB::table('provincia')
            ->where('jurisdiccion', '901')
            ->orderBy('id')
            ->value('id') ?? 0);
        if ($provinciaId <= 0) {
            return;
        }

        $ids = DB::table('iibb_presentacion_config')
            ->where('provincia_id', $provinciaId)
            ->whereIn('tipo', ['retenciones', 'percepciones'])
            ->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }

        if (Schema::hasTable('iibb_presentacion_config_cuenta')) {
            DB::table('iibb_presentacion_config_cuenta')
                ->whereIn('iibb_presentacion_config_id', $ids)
                ->delete();
        }
        DB::table('iibb_presentacion_config')->whereIn('id', $ids)->delete();
    }
};
