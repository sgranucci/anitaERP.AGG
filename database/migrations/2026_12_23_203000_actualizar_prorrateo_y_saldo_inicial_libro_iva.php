<?php

use App\Support\Contable\LibroIvaDigital\LibroIvaConfigSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $ventasHaber = [
            '413010-001',
            '414010-001',
            '415010-002',
            '415010-003',
            '415010-004',
            '415010-005',
            '416010-001',
            '541010-007',
        ];
        $saldoInicialCuentas = ['114010-002', '114010-003'];

        foreach ($this->empresas() as $empresaId) {
            $config = DB::table('libro_iva_config')->where('empresa_id', $empresaId)->first();
            if ($config === null) {
                continue;
            }
            $parametros = json_decode((string) $config->parametros, true) ?: [];
            $parametros['prorrateo']['ventas_haber'] = $ventasHaber;
            $parametros['prorrateo']['saldo_inicial_cuentas'] = $saldoInicialCuentas;
            DB::table('libro_iva_config')
                ->where('id', $config->id)
                ->update([
                    'parametros' => json_encode($parametros),
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        foreach ($this->empresas() as $empresaId) {
            $config = DB::table('libro_iva_config')->where('empresa_id', $empresaId)->first();
            if ($config === null) {
                continue;
            }
            $parametros = json_decode((string) $config->parametros, true) ?: [];
            unset($parametros['prorrateo']['ventas_haber'], $parametros['prorrateo']['saldo_inicial_cuentas']);
            DB::table('libro_iva_config')
                ->where('id', $config->id)
                ->update([
                    'parametros' => json_encode($parametros),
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
