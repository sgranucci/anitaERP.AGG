<?php

use App\Support\Contable\LibroIvaDigital\LibroIvaConfigSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const CUIT_KANDIKO = '30685217720';

    private const CUIT_REBISCO = '30705464592';

    public function up(): void
    {
        $baseParametros = [
            'cuentas_iva' => [
                '114010-001', '114010-002', '114010-003', '114010-006',
                '114010-008', '114010-009', '114010-010', '114010-011',
                '114010-013', '214010-009',
            ],
            'cuenta_retenciones_iva' => '114010-008',
            'prorrateo' => [
                'sala' => ['411010-001', '521030-001', '521020-001', '521020-002', '521020-003'],
                'maquinas' => ['412010-001', '412020-001', '412030-001', '412040-001', '521010-001', '521010-002'],
                'shows' => ['415010-006'],
            ],
            'debito_otros_conceptos' => [
                'alicuota' => 0.21,
                'actividad' => '561012',
            ],
            'cigarrillos' => [
                'actividad' => '471190',
                'actividad_origen' => '561012',
                'tipo_sujeto' => 3,
                'alicuota_codigo' => 5,
            ],
            'bienes_de_uso_ventas' => [
                'actividad_origen' => '477890',
                'actividad_destino' => '920009',
                'tipo_operacion' => '2',
            ],
            'topes' => [
                'v02' => 1,
                'v04' => 50,
                'v09_minimo' => 0,
            ],
        ];

        $paramKandiko = $baseParametros + [
            'invitaciones' => [
                'divisor_iva' => 1.21,
                'cuentas_bar' => ['413010-001', '414010-001'],
                'incluye_cigarrillos_en_bar' => true,
                'cuenta_credito_gastronomia' => '114010-010',
                'cuenta_alquileres' => '114010-006',
                'cuits_alquiler_gastronomia' => [],
            ],
        ];

        $paramRebisco = $baseParametros + [
            'invitaciones' => [
                'divisor_iva' => 1.21,
                'cuentas_bar' => ['413010-001', '414010-001'],
                'incluye_cigarrillos_en_bar' => false,
                'cuenta_credito_gastronomia' => '114010-010',
                'cuenta_alquileres' => '114010-006',
                'cuits_alquiler_gastronomia' => [],
            ],
        ];

        $kandiko = LibroIvaConfigSupport::empresaIdPorCuit(self::CUIT_KANDIKO);
        $rebisco = LibroIvaConfigSupport::empresaIdPorCuit(self::CUIT_REBISCO);

        foreach ([[$kandiko, $paramKandiko], [$rebisco, $paramRebisco]] as [$empresaId, $parametros]) {
            if ($empresaId === null) {
                continue;
            }
            DB::table('libro_iva_config')->where('empresa_id', $empresaId)->update([
                'activo' => true,
                'prorrateo_global' => true,
                'parametros' => json_encode($parametros),
                'updated_at' => now(),
            ]);
        }

        $reglasComunes = [
            ['114010-001', null, 'directo', 100.0, false, 'Directo 100%'],
            ['114010-010', null, 'directo', 100.0, false, 'Gastronomía directo 100%'],
            ['114010-013', null, 'directo', 100.0, false, 'Directo 100%'],
            ['114010-002', null, 'prorrateo', null, false, 'Prorrateo'],
            ['114010-003', null, 'prorrateo', null, false, 'Prorrateo'],
            ['114010-006', null, 'prorrateo', null, true, 'Alquileres por proveedor'],
            ['521130-001', null, 'no_computable', 0.0, false, 'No computable 0%'],
        ];

        $reglasPorEmpresa = [
            (int) $kandiko => array_merge($reglasComunes, [
                ['114010-006', '30658461008', 'prorrateo', null, false, 'WILDESUR SA — prorrateo'],
                ['114010-006', '30713274700', 'directo', 100.0, false, 'CONDOMINIO MUGICA — directo 100%'],
            ]),
            (int) $rebisco => array_merge($reglasComunes, [
                ['114010-006', '30704769500', 'directo', 13.746474544692047, false, 'EASY GAME S.A. — directo 13,746474544692047%'],
                ['114010-006', '30662030364', 'directo', 100.0, false, 'REAL VIDEO S.A. — directo 100%'],
                ['114010-006', '20174194069', 'directo', 100.0, false, 'MALVETTI MASSARE BLAS MAURICIO — directo 100%'],
            ]),
        ];

        unset($reglasPorEmpresa[0]);

        foreach ($reglasPorEmpresa as $empresaId => $reglas) {
            DB::table('libro_iva_config_cuenta')->where('empresa_id', $empresaId)->delete();
            foreach ($reglas as [$cuenta, $cuit, $clase, $pct, $reqProv, $obs]) {
                DB::table('libro_iva_config_cuenta')->insert([
                    'empresa_id' => $empresaId,
                    'cuenta_codigo' => $cuenta,
                    'proveedor_cuit' => $cuit,
                    'clase' => $clase,
                    'porcentaje' => $pct,
                    'requiere_proveedor' => $reqProv,
                    'vigencia_desde' => '2026-01-01',
                    'vigencia_hasta' => null,
                    'observacion' => $obs,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        // Marcar asientos de liquidación IVA de noviembre 2026 para KANDIKO y REBISCO
        if ($kandiko !== null) {
            DB::table('asiento')->where('empresa_id', $kandiko)->whereIn('numeroasiento', [234522, 234523])->update(['es_liquidacion_iva' => true]);
        }
        if ($rebisco !== null) {
            DB::table('asiento')->where('empresa_id', $rebisco)->whereIn('numeroasiento', [239903, 239904])->update(['es_liquidacion_iva' => true]);
        }
    }

    public function down(): void
    {
        $empresas = array_values(array_filter([
            LibroIvaConfigSupport::empresaIdPorCuit(self::CUIT_KANDIKO),
            LibroIvaConfigSupport::empresaIdPorCuit(self::CUIT_REBISCO),
        ]));
        DB::table('libro_iva_config')->whereIn('empresa_id', $empresas)->update([
            'activo' => false,
            'parametros' => null,
            'updated_at' => now(),
        ]);
        DB::table('libro_iva_config_cuenta')->whereIn('empresa_id', $empresas)->delete();
    }
};
