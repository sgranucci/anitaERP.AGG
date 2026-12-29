<?php

use App\Support\Contable\LibroIvaDigital\LibroIvaConfigSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * V09: no avisar gastos sin IVA por debajo de un neto de $1.000.
 * Solo BIYEMAS, KANDIKO y REBISCO. No aplica a los Error que ARCA rechaza.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->minimo(1000);
    }

    public function down(): void
    {
        $this->minimo(0);
    }

    private function minimo(float $valor): void
    {
        foreach (DB::table('libro_iva_config')->whereIn('empresa_id', $this->empresas())->get(['id', 'parametros']) as $config) {
            $parametros = json_decode((string) $config->parametros, true) ?: [];
            $parametros['topes']['v09_minimo'] = $valor;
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
