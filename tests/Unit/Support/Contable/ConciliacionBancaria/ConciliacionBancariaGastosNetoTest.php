<?php

namespace Tests\Unit\Support\Contable\ConciliacionBancaria;

use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaCodificacionSupport;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ConciliacionBancariaGastosNetoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Sin base de datos: las tablas de mapeo no existen, se usa config/conciliacion_bancaria.php.
        Schema::shouldReceive('hasTable')->andReturn(false);
        Cache::flush();
        // Reglas (parámetros de códigos default) sin tabla: mapa vacío → defaults del sistema.
        Cache::put('conciliacion_bancaria.reglas.mapa', [], 300);
    }

    /**
     * @return array<string, mixed>
     */
    private function movimiento(string $concepto, float $monto, string $dc, string $fecha): array
    {
        return [
            'process_date' => $fecha,
            'amount' => $monto,
            'debit_credit_type' => $dc,
            'code_description_ib' => $concepto,
            'code_description_bank' => '',
            'depositor_description' => '',
            'grouping_code_ib' => null,
            'operation_code_ib' => null,
        ];
    }

    public function test_resumen_netea_reverso_contra_debitos_del_mismo_codigo(): void
    {
        $movs = [
            $this->movimiento('IMPUESTO AL DEBITO', 6082855.99, 'D', '2026-11-02'),
            $this->movimiento('IMPUESTO AL DEBITO', 62175, 'C', '2026-11-24'),
            $this->movimiento('IMPUESTO AL DEBITO', 2868648.76, 'D', '2026-11-24'),
        ];

        $resumen = ConciliacionBancariaCodificacionSupport::resumirGastosDiarios($movs);

        $this->assertCount(1, $resumen);
        $this->assertSame(2, $resumen[0]['codigo']);
        // -6.082.855,99 + 62.175 - 2.868.648,76
        $this->assertSame(-8889329.75, round($resumen[0]['importe'], 2));
    }

    public function test_sin_netear_ignora_reversos_como_el_calculo_de_la_diferencia(): void
    {
        $movs = [
            $this->movimiento('IMPUESTO AL DEBITO', 6082855.99, 'D', '2026-11-02'),
            $this->movimiento('IMPUESTO AL DEBITO', 62175, 'C', '2026-11-24'),
            $this->movimiento('IMPUESTO AL DEBITO', 2868648.76, 'D', '2026-11-24'),
        ];

        $resumen = ConciliacionBancariaCodificacionSupport::resumirGastosDiarios($movs, [], null, false);

        $this->assertCount(1, $resumen);
        // Solo débitos: -6.082.855,99 - 2.868.648,76
        $this->assertSame(-8951504.75, round($resumen[0]['importe'], 2));
    }

    public function test_resumen_no_emite_codigo_cuyo_neto_es_positivo(): void
    {
        $movs = [
            $this->movimiento('IMPUESTO AL DEBITO', 62175, 'C', '2026-11-24'),
        ];

        $this->assertSame([], ConciliacionBancariaCodificacionSupport::resumirGastosDiarios($movs));
    }

    public function test_fdo_com_in_se_codifica_como_transferencia_codigo_10(): void
    {
        $mov = $this->movimiento('FDO.COM.IN', 30000000, 'D', '2026-11-27');

        $clasif = ConciliacionBancariaCodificacionSupport::clasificarMovimientoBanco($mov);

        $this->assertSame(10, $clasif['codigo']);
        $this->assertSame('concepto', $clasif['metodo']);
    }

    public function test_fdo_com_in_no_aparece_como_gasto(): void
    {
        $movs = [
            $this->movimiento('FDO.COM.IN', -30000000, 'D', '2026-11-27'),
        ];

        // Código 10 es transferencia: el resumen de gastos lo excluye.
        $this->assertSame([], ConciliacionBancariaCodificacionSupport::resumirGastosDiarios($movs));
    }

    public function test_com_lector_es_codigo_10_aunque_comparta_pcc_con_gastos(): void
    {
        $mov = $this->movimiento('COM.LECTOR', -2932913.32, 'D', '2026-11-04');
        $mov['grouping_code_ib'] = '4 1 7';
        $mov['operation_code_ib'] = '911';
        $mov['code_description_bank'] = 'FACSERDAT - DB FACT SERVI';

        $clasif = ConciliacionBancariaCodificacionSupport::clasificarMovimientoBanco($mov);

        $this->assertSame(10, $clasif['codigo']);
        $this->assertSame([], ConciliacionBancariaCodificacionSupport::resumirGastosDiarios([$mov]));
    }

    public function test_d_gtos_com_en_el_mismo_pcc_sigue_siendo_comision(): void
    {
        $mov = $this->movimiento('D GTOS COM', -1500, 'D', '2026-11-04');
        $mov['grouping_code_ib'] = '4 1 7';
        $mov['operation_code_ib'] = 'S36';

        $clasif = ConciliacionBancariaCodificacionSupport::clasificarMovimientoBanco($mov);

        $this->assertSame(7, $clasif['codigo']);
    }

    public function test_iibb_bs_as_es_percepcion_codigo_4(): void
    {
        $mov = $this->movimiento('IIBB BS AS', -9.10, 'D', '2026-11-27');
        $mov['grouping_code_ib'] = '6 6 4';
        $mov['operation_code_ib'] = 'U56';
        $mov['code_description_bank'] = 'PERIBCABA - PERCEP. IIBB';

        $clasif = ConciliacionBancariaCodificacionSupport::clasificarMovimientoBanco($mov);

        $this->assertSame(4, $clasif['codigo']);
        $resumen = ConciliacionBancariaCodificacionSupport::resumirGastosDiarios([$mov]);
        $this->assertCount(1, $resumen);
        $this->assertSame(4, $resumen[0]['codigo']);
    }

    public function test_caratula_no_suma_gastos_ya_cruzados_contra_un_asiento(): void
    {
        $conAsiento = $this->movimiento('IMPUESTO AL DEBITO', 1000, 'D', '2026-11-02');
        $conAsiento['hash'] = 'hash-con-asiento';
        $sinAsiento = $this->movimiento('IVA 21%', 200, 'D', '2026-11-03');
        $sinAsiento['hash'] = 'hash-sin-asiento';
        $pendiente = $this->movimiento('COM.TEF DN', 50, 'D', '2026-11-04');
        $pendiente['hash'] = 'hash-pendiente';

        $total = ConciliacionBancariaCodificacionSupport::sumarGastosSinContabilizar(
            [$conAsiento, $sinAsiento, $pendiente],
            [],
            ['hash-pendiente' => true],
            ['hash-con-asiento' => true],
        );

        // El de 1.000 ya tiene asiento. El de 50 sigue en pendientes banco. Queda el de 200, en negativo.
        $this->assertSame(-200.0, $total);
    }
}
