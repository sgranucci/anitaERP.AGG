<?php

use App\Support\Contable\LibroIvaDigital\LibroIvaConfigSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * V02: margen de $100 por comprobante entre el IVA del asiento y el IVA del libro.
 * Solo BIYEMAS, KANDIKO y REBISCO. No cambia V04 ni el V02 de IVA contra alícuota.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->margen(100);
    }

    public function down(): void
    {
        $this->margen(null);
    }

    private function margen(?float $valor): void
    {
        if (! Schema::hasTable('libro_iva_config')) {
            return;
        }
        foreach (DB::table('libro_iva_config')->whereIn('empresa_id', $this->empresas())->get(['id', 'parametros']) as $config) {
            $parametros = json_decode((string) $config->parametros, true) ?: [];
            if ($valor === null) {
                unset($parametros['topes']['v02_asiento']);
            } else {
                $parametros['topes']['v02_asiento'] = $valor;
            }
            DB::table('libro_iva_config')->where('id', $config->id)->update([
                'parametros' => json_encode($parametros, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }
    }

    /** @return list<int> */
    private function empresas(): array
    {
        return array_values(array_filter(array_map(
            static fn (string $cuit): ?int => LibroIvaConfigSupport::empresaIdPorCuit($cuit),
            ['30682403671', '30685217720', '30705464592'],
        )));
    }
};
