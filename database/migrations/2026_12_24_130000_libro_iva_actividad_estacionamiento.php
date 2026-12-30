<?php

use App\Support\Contable\LibroIvaDigital\LibroIvaConfigSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * IVA Simple: las ventas emitidas desde estacionamiento van a la actividad 524120 aunque el punto de venta
 * tenga otra (parametros.iva_simple.actividad_estacionamiento). Solo BIYEMAS, KANDIKO y REBISCO.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->actividad('524120');
    }

    public function down(): void
    {
        $this->actividad(null);
    }

    private function actividad(?string $codigo): void
    {
        foreach (DB::table('libro_iva_config')->whereIn('empresa_id', $this->empresas())->get(['id', 'parametros']) as $config) {
            $parametros = json_decode((string) $config->parametros, true) ?: [];
            if ($codigo === null) {
                unset($parametros['iva_simple']['actividad_estacionamiento']);
            } else {
                $parametros['iva_simple']['actividad_estacionamiento'] = $codigo;
            }
            DB::table('libro_iva_config')->where('id', $config->id)->update([
                'parametros' => json_encode($parametros, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }
    }

    /** BIYEMAS, KANDIKO y REBISCO, si existen en esta instalación. */
    private function empresas(): array
    {
        return array_values(array_filter(array_map(
            static fn (string $cuit): ?int => LibroIvaConfigSupport::empresaIdPorCuit($cuit),
            ['30682403671', '30685217720', '30705464592'],
        )));
    }
};
