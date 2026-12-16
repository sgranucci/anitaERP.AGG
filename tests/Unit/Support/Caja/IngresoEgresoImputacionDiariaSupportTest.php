<?php

namespace Tests\Unit\Support\Caja;

use App\Support\Caja\IngresoEgresoImputacionDiariaSupport;
use Tests\TestCase;

class IngresoEgresoImputacionDiariaSupportTest extends TestCase
{
    public function test_ing_cuadra_caja_asiento_tesmov_ctamov(): void
    {
        $eval = IngresoEgresoImputacionDiariaSupport::evaluar(
            1000.0,
            0.0,
            1000.0,
            1000.0,
            1000.0,
            1000.0,
            1000.0,
            1000.0,
            1000.0,
            true,
            true,
            true,
            true,
            true,
            'ING',
            0,
            0,
            0
        );

        $this->assertTrue($eval['ok']);
        $this->assertSame([], $eval['alertas']);
    }

    public function test_opp_ie_no_exige_caja_igual_asiento(): void
    {
        $eval = IngresoEgresoImputacionDiariaSupport::evaluar(
            800.0,
            0.0,
            1500.0,
            800.0,
            800.0,
            1500.0,
            1500.0,
            1500.0,
            1500.0,
            true,
            true,
            true,
            true,
            true,
            'OPP',
            0,
            0,
            0
        );

        $this->assertTrue($eval['ok']);
        $this->assertNotContains('Caja ≠ asiento', $eval['alertas']);
    }

    public function test_tra_tesmov_segun_sucursal_auxpag(): void
    {
        $this->assertSame(['TED'], IngresoEgresoImputacionDiariaSupport::tiposTesmovTraDesdeSucursalAxp(0));
        $this->assertSame(['TEH'], IngresoEgresoImputacionDiariaSupport::tiposTesmovTraDesdeSucursalAxp(1));
        $this->assertSame(
            ['TED', 'TEH'],
            IngresoEgresoImputacionDiariaSupport::tiposTesmovTraDesdeSucursalAxp(-1)
        );
    }

    public function test_tra_pierna_alfanumerica_cuando_auxpag_quedo_en_ceros(): void
    {
        $macro = (object) ['tesv_cuenta' => '00000127', 'tesv_importe' => 4800000];
        $mp = (object) ['tesv_cuenta' => '0000GMEP', 'tesv_importe' => 4800000];

        $piernaMacro = IngresoEgresoImputacionDiariaSupport::elegirFilasTesmovPierna(
            [$macro, $mp],
            '00000127'
        );
        $piernaMp = IngresoEgresoImputacionDiariaSupport::elegirFilasTesmovPierna(
            [$mp],
            '00000000'
        );

        $this->assertSame([$macro], $piernaMacro);
        $this->assertSame([$mp], $piernaMp);
        $this->assertSame(
            [],
            IngresoEgresoImputacionDiariaSupport::elegirFilasTesmovPierna([$mp], '00000127')
        );
    }

    public function test_tra_pierna_con_barra_o_guion_matchea_imputacion_de_auxpag(): void
    {
        $frances = (object) ['tesv_cuenta' => '000625-9', 'tesv_importe' => 14800000];
        $nacion = (object) ['tesv_cuenta' => '050563/5', 'tesv_importe' => 14800000];
        $efectivo = (object) ['tesv_cuenta' => '00104/82', 'tesv_importe' => 878400];

        $this->assertSame(
            [$frances],
            IngresoEgresoImputacionDiariaSupport::elegirFilasTesmovPierna([$frances, $nacion], '00006259')
        );
        $this->assertSame(
            [$nacion],
            IngresoEgresoImputacionDiariaSupport::elegirFilasTesmovPierna([$frances, $nacion], '00505635')
        );
        $this->assertSame(
            [$efectivo],
            IngresoEgresoImputacionDiariaSupport::elegirFilasTesmovPierna([$efectivo, $frances], '00010482')
        );
        $this->assertSame(
            [],
            IngresoEgresoImputacionDiariaSupport::elegirFilasTesmovPierna([$frances], '00000024')
        );
    }

    public function test_moneda_de_la_cuenta_cruza_codigo_con_guion_contra_el_erp(): void
    {
        $exactas = ['00000024' => 2];
        $porImputacion = ['00006259' => 1];

        $this->assertSame(2, IngresoEgresoImputacionDiariaSupport::monedaCuentaEnMapas('00000024', $exactas, $porImputacion));
        $this->assertSame(1, IngresoEgresoImputacionDiariaSupport::monedaCuentaEnMapas('000625-9', $exactas, $porImputacion));
        $this->assertNull(IngresoEgresoImputacionDiariaSupport::monedaCuentaEnMapas('050563/5', $exactas, $porImputacion));
    }

    public function test_tra_cuadra_con_maximo_de_piernas(): void
    {
        $eval = IngresoEgresoImputacionDiariaSupport::evaluar(
            714000000.0,
            0.0,
            357000000.0,
            357000000.0,
            714000000.0,
            357000000.0,
            357000000.0,
            357000000.0,
            357000000.0,
            true,
            true,
            true,
            true,
            true,
            'TRA',
            0,
            0,
            0
        );

        $this->assertTrue($eval['ok']);
        $this->assertSame([], $eval['alertas']);
    }

    public function test_egr_dolares_pasa_a_pesos_caja_asiento_tesmov_y_ctamov(): void
    {
        $caja = IngresoEgresoImputacionDiariaSupport::aPesos(63.43, 2, 1490);
        $this->assertSame(94510.7, $caja);

        $balance = IngresoEgresoImputacionDiariaSupport::balanceAsientoEnPesos([
            (object) ['monto' => -63.43, 'moneda_id' => 2, 'cotizacion' => 1490],
            (object) ['monto' => 0.98, 'moneda_id' => 2, 'cotizacion' => 1490],
            (object) ['monto' => 62.45, 'moneda_id' => 2, 'cotizacion' => 1490],
        ]);
        $this->assertTrue($balance['balanceado']);
        $this->assertSame(94510.7, $balance['total_debe']);
        $this->assertSame(94510.7, $balance['total_haber']);

        $pesosSinCotizacion = IngresoEgresoImputacionDiariaSupport::balanceAsientoEnPesos([
            (object) ['monto' => 1000, 'moneda_id' => 1, 'cotizacion' => 1490],
            (object) ['monto' => -1000, 'moneda_id' => 1, 'cotizacion' => 1490],
        ]);
        $this->assertSame(1000.0, $pesosSinCotizacion['total_debe']);

        $tesmov = IngresoEgresoImputacionDiariaSupport::tesmovImporteEnPesos((object) [
            'tesv_importe' => 63.43,
            'tesv_cod_mon' => 2,
            'tesv_cotizacion' => 1490,
        ]);
        $this->assertSame(94510.7, $tesmov);

        // Ferli no trae tesv_cod_mon: la moneda es la de la cuenta (tesmae / cuentacaja).
        $sinCodigo = IngresoEgresoImputacionDiariaSupport::tesmovImporteEnPesos((object) [
            'tesv_importe' => 7.49,
            'tesv_cuenta' => '00000024',
            'tesv_cotizacion' => 1415,
        ], 2);
        $this->assertSame(10598.35, $sinCodigo);
        $cuentaEnPesos = IngresoEgresoImputacionDiariaSupport::tesmovImporteEnPesos((object) [
            'tesv_importe' => 7.49,
            'tesv_cotizacion' => 1415,
        ], 1);
        $this->assertSame(7.49, $cuentaEnPesos);
        $pesos = IngresoEgresoImputacionDiariaSupport::tesmovImporteEnPesos((object) [
            'tesv_importe' => 1000,
            'tesv_cotizacion' => 1,
        ]);
        $this->assertSame(1000.0, $pesos);

        $ctamov = IngresoEgresoImputacionDiariaSupport::totalesCtamovEnPesos([
            (object) ['ctav_d_h' => 'H', 'ctav_importe' => 63.43, 'ctav_cod_mon' => '2', 'ctav_cotizacion' => 1490],
            (object) ['ctav_d_h' => 'D', 'ctav_importe' => 63.43, 'ctav_cod_mon' => '2', 'ctav_cotizacion' => 1490],
        ]);
        $this->assertSame(94510.7, $ctamov['total_debe']);
        $this->assertSame(94510.7, $ctamov['total_haber']);
    }

    public function test_linea_en_dolares_sin_cotizacion_toma_la_del_resto_del_asiento(): void
    {
        // Una línea quedó en 1: si se la convierte como peso el asiento deja de balancear
        // y el control informa un desvío del orden de la cotización.
        $balance = IngresoEgresoImputacionDiariaSupport::balanceAsientoEnPesos([
            (object) ['monto' => -63.43, 'moneda_id' => 2, 'cotizacion' => 1490],
            (object) ['monto' => 0.98, 'moneda_id' => 2, 'cotizacion' => 1],
            (object) ['monto' => 62.45, 'moneda_id' => 2, 'cotizacion' => 1490],
        ], '2026-09-30');

        $this->assertTrue($balance['balanceado']);
        $this->assertSame(94510.7, $balance['total_debe']);
        $this->assertSame(94510.7, $balance['total_haber']);
    }

    public function test_linea_suelta_con_otra_cotizacion_usa_la_de_la_operacion(): void
    {
        // EGR 10291 KSA: IIBB 0,02 quedó a 1625 y el resto a 1580. En ME cierra;
        // el control no debe inventar $0,90 de desvío.
        $balance = IngresoEgresoImputacionDiariaSupport::balanceAsientoEnPesos([
            (object) ['monto' => -29.96, 'moneda_id' => 2, 'cotizacion' => 1580],
            (object) ['monto' => 0.72, 'moneda_id' => 2, 'cotizacion' => 1580],
            (object) ['monto' => 5.04, 'moneda_id' => 2, 'cotizacion' => 1580],
            (object) ['monto' => 0.06, 'moneda_id' => 2, 'cotizacion' => 1580],
            (object) ['monto' => 0.12, 'moneda_id' => 2, 'cotizacion' => 1580],
            (object) ['monto' => 24.0, 'moneda_id' => 2, 'cotizacion' => 1580],
            (object) ['monto' => 0.02, 'moneda_id' => 2, 'cotizacion' => 1625],
        ], '2026-11-30');

        $this->assertTrue($balance['balanceado']);
        $this->assertSame(47336.8, $balance['total_debe']);
        $this->assertSame(47336.8, $balance['total_haber']);

        $ctamov = IngresoEgresoImputacionDiariaSupport::totalesCtamovEnPesos([
            (object) ['ctav_d_h' => 'H', 'ctav_importe' => 29.96, 'ctav_cod_mon' => '2', 'ctav_cotizacion' => 1580],
            (object) ['ctav_d_h' => 'D', 'ctav_importe' => 0.72, 'ctav_cod_mon' => '2', 'ctav_cotizacion' => 1580],
            (object) ['ctav_d_h' => 'D', 'ctav_importe' => 5.04, 'ctav_cod_mon' => '2', 'ctav_cotizacion' => 1580],
            (object) ['ctav_d_h' => 'D', 'ctav_importe' => 0.06, 'ctav_cod_mon' => '2', 'ctav_cotizacion' => 1580],
            (object) ['ctav_d_h' => 'D', 'ctav_importe' => 0.12, 'ctav_cod_mon' => '2', 'ctav_cotizacion' => 1580],
            (object) ['ctav_d_h' => 'D', 'ctav_importe' => 24.0, 'ctav_cod_mon' => '2', 'ctav_cotizacion' => 1580],
            (object) ['ctav_d_h' => 'D', 'ctav_importe' => 0.02, 'ctav_cod_mon' => '2', 'ctav_cotizacion' => 1625],
        ]);
        $this->assertTrue($ctamov['balanceado']);
        $this->assertSame(47336.8, $ctamov['total_debe']);
        $this->assertSame(47336.8, $ctamov['total_haber']);
    }

    public function test_tesmov_en_dolares_sin_codigo_de_moneda_se_pasa_a_pesos_si_cierra(): void
    {
        // Ferli no trae tesv_cod_mon: 7,49 USD × 1.415 = 10.598,35 de la caja.
        $pesos = IngresoEgresoImputacionDiariaSupport::reconciliarTesmovEnPesos(
            7.49,
            10598.35,
            [2 => 1415.0]
        );
        $this->assertSame(10598.35, $pesos);

        $yaEnPesos = IngresoEgresoImputacionDiariaSupport::reconciliarTesmovEnPesos(
            100000.0,
            100000.0,
            [2 => 1415.0]
        );
        $this->assertSame(100000.0, $yaEnPesos);

        $desvioReal = IngresoEgresoImputacionDiariaSupport::reconciliarTesmovEnPesos(
            400.0,
            600.0,
            [2 => 1415.0]
        );
        $this->assertSame(400.0, $desvioReal);
    }

    public function test_egr_desvio_caja_asiento_y_tesmov(): void
    {
        $eval = IngresoEgresoImputacionDiariaSupport::evaluar(
            500.0,
            100.0,
            900.0,
            600.0,
            400.0,
            900.0,
            900.0,
            900.0,
            900.0,
            true,
            true,
            true,
            true,
            true,
            'EGR',
            1,
            0,
            0
        );

        $this->assertFalse($eval['ok']);
        $this->assertContains('Caja ≠ asiento', $eval['alertas']);
        $this->assertContains('Caja ≠ tesmov', $eval['alertas']);
    }

    public function test_faltantes_y_cheque(): void
    {
        $eval = IngresoEgresoImputacionDiariaSupport::evaluar(
            100.0,
            50.0,
            0.0,
            150.0,
            0.0,
            0.0,
            0.0,
            0.0,
            0.0,
            false,
            true,
            false,
            false,
            false,
            'TRA',
            2,
            1,
            2
        );

        $this->assertFalse($eval['ok']);
        $this->assertContains('Sin asiento', $eval['alertas']);
        $this->assertContains('Sin tesmov Anita', $eval['alertas']);
        $this->assertContains('Sin ctamov Anita', $eval['alertas']);
        $this->assertContains('Sin pago Anita', $eval['alertas']);
        $this->assertContains('Cheque sin cpromae', $eval['alertas']);
        $this->assertContains('Cheque sin tesmov CHP', $eval['alertas']);
    }

    public function test_asiento_desbalanceado_y_ctamov_distinto(): void
    {
        $eval = IngresoEgresoImputacionDiariaSupport::evaluar(
            100.0,
            0.0,
            100.0,
            100.0,
            100.0,
            90.0,
            100.0,
            100.0,
            80.0,
            true,
            false,
            true,
            true,
            true,
            'ING',
            0,
            0,
            0
        );

        $this->assertFalse($eval['ok']);
        $this->assertContains('Asiento desbalanceado', $eval['alertas']);
        $this->assertContains('Asiento ≠ ctamov', $eval['alertas']);
    }

    public function test_opp_solo_cheque_toma_el_tesmov_chp_imputado(): void
    {
        $auxpag = [
            (object) ['axp_tipo_ap' => 'CHP', 'axp_nro' => 70399670, 'axp_banco' => '00000226'],
            (object) ['axp_tipo_ap' => 'CHP', 'axp_nro' => 70399670, 'axp_banco' => '226'],
            (object) ['axp_tipo_ap' => 'RGP', 'axp_nro' => 0, 'axp_banco' => '00000001'],
        ];
        $tesmov = [
            (object) ['tesv_tipo' => 'CHP', 'tesv_nro' => 70399670, 'tesv_cuenta' => '00000226', 'tesv_importe' => 150000000],
            (object) ['tesv_tipo' => 'CHP', 'tesv_nro' => 10041691, 'tesv_cuenta' => '00003112', 'tesv_importe' => 314642.05],
        ];

        $filas = IngresoEgresoImputacionDiariaSupport::filasTesmovChpDeComprobante($auxpag, $tesmov);

        $this->assertCount(1, $filas);
        $this->assertSame(70399670, (int) $filas[0]->tesv_nro);
        $this->assertSame(150000000.0, (float) $filas[0]->tesv_importe);
    }

    public function test_aop_usa_tesmov_acp_no_chp_del_original(): void
    {
        $this->assertSame('CHP', IngresoEgresoImputacionDiariaSupport::tipoTesmovChequePropioParaComprobante('OPP'));
        $this->assertSame('CHP', IngresoEgresoImputacionDiariaSupport::tipoTesmovChequePropioParaComprobante('OPA'));
        $this->assertSame('ACP', IngresoEgresoImputacionDiariaSupport::tipoTesmovChequePropioParaComprobante('AOP'));

        $auxpag = [
            (object) ['axp_tipo_ap' => 'CHP', 'axp_nro' => 82048726, 'axp_banco' => '00000127'],
        ];
        $tesmovAcp = [
            (object) ['tesv_tipo' => 'ACP', 'tesv_nro' => 82048726, 'tesv_cuenta' => '00000127', 'tesv_importe' => 1271153.4],
            (object) ['tesv_tipo' => 'CHP', 'tesv_nro' => 82048726, 'tesv_cuenta' => '00000127', 'tesv_importe' => 1271153.4],
        ];

        $filas = IngresoEgresoImputacionDiariaSupport::filasTesmovChpDeComprobante($auxpag, $tesmovAcp);
        $this->assertCount(1, $filas);
        $this->assertSame(82048726, (int) $filas[0]->tesv_nro);
        $this->assertSame(1271153.4, (float) $filas[0]->tesv_importe);
    }
}
