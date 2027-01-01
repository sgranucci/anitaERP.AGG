<?php

namespace Tests\Unit\Support\Compras;

use App\Support\Compras\ComprobanteProveedorImputacionApSupport;
use Tests\TestCase;

/**
 * Tests sin RefreshDatabase: solo la lógica de comparación (usa config de moneda).
 */
class ComprobanteProveedorImputacionApSupportTest extends TestCase
{
    public function test_factura_haber_ap_mn_sin_distorsion(): void
    {
        $catalogo = $this->catalogo(10, 20, 30);
        $esperado = ComprobanteProveedorImputacionApSupport::esperadoHaberNetoComprobante(
            1000,
            1,
            1,
            '2026-08-01',
            false
        );
        $this->assertSame(1000.0, $esperado);

        $imputado = ComprobanteProveedorImputacionApSupport::imputacionTrio([
            ['cuentacontable_id' => 10, 'monto' => -1000, 'moneda_id' => 1, 'cotizacion' => 1, 'fecha' => '2026-08-01'],
        ], $catalogo, 'test');

        $this->assertSame(1000.0, $imputado['trio']);
        $this->assertSame(1000.0, $imputado['ap']);
        $this->assertSame(1000.0, $imputado['ap_mn']);
        $this->assertSame(ComprobanteProveedorImputacionApSupport::CUBETA_MN, $imputado['cubeta']);

        $eval = ComprobanteProveedorImputacionApSupport::evaluar(
            $esperado,
            $imputado['trio'],
            ComprobanteProveedorImputacionApSupport::CUBETA_MN,
            $imputado['cubeta'],
            true,
            false,
            ComprobanteProveedorImputacionApSupport::TIPO_COMPROBANTE
        );
        $this->assertTrue($eval['ok']);
        $this->assertSame(0.0, $eval['diferencia']);
    }

    public function test_nota_credito_debe_ap(): void
    {
        $esperado = ComprobanteProveedorImputacionApSupport::esperadoHaberNetoComprobante(
            500,
            1,
            1,
            '2026-08-01',
            true
        );
        $this->assertSame(-500.0, $esperado);
        $this->assertTrue(ComprobanteProveedorImputacionApSupport::esNotaCredito('R'));
    }

    public function test_factura_me_usa_cotizacion_de_la_operacion(): void
    {
        $catalogo = $this->catalogo(10, 20, 30);
        $esperado = ComprobanteProveedorImputacionApSupport::esperadoHaberNetoComprobante(
            100,
            2,
            1200,
            '2026-08-01',
            false
        );
        $this->assertSame(120000.0, $esperado);

        $imputado = ComprobanteProveedorImputacionApSupport::imputacionTrio([
            ['cuentacontable_id' => 20, 'monto' => -100, 'moneda_id' => 2, 'cotizacion' => 1200, 'fecha' => '2026-08-01'],
        ], $catalogo, 'test me');

        $this->assertSame(120000.0, $imputado['ap_me']);
        $this->assertSame(120000.0, $imputado['trio']);
    }

    public function test_aplicacion_opa_neto_cero_en_el_trio(): void
    {
        $catalogo = $this->catalogo(10, 20, 30);
        $imputado = ComprobanteProveedorImputacionApSupport::imputacionTrio([
            ['cuentacontable_id' => 10, 'monto' => 400, 'moneda_id' => 1, 'cotizacion' => 1, 'fecha' => '2026-08-01'],
            ['cuentacontable_id' => 30, 'monto' => -400, 'moneda_id' => 1, 'cotizacion' => 1, 'fecha' => '2026-08-01'],
        ], $catalogo, 'aplicacion');

        $this->assertSame(0.0, $imputado['trio']);
        $this->assertSame(ComprobanteProveedorImputacionApSupport::CUBETA_MIXTA, $imputado['cubeta']);

        $eval = ComprobanteProveedorImputacionApSupport::evaluar(
            ComprobanteProveedorImputacionApSupport::esperadoHaberNetoAplicacion(),
            $imputado['trio'],
            null,
            $imputado['cubeta'],
            true,
            false,
            ComprobanteProveedorImputacionApSupport::TIPO_APLICACION
        );
        $this->assertTrue($eval['ok']);
    }

    public function test_opa_debe_anticipo(): void
    {
        $esperado = ComprobanteProveedorImputacionApSupport::esperadoHaberNetoOpa(800, 1, 1, '2026-08-01');
        $this->assertSame(-800.0, $esperado);

        $catalogo = $this->catalogo(10, 20, 30);
        $imputado = ComprobanteProveedorImputacionApSupport::imputacionTrio([
            ['cuentacontable_id' => 30, 'monto' => 800, 'moneda_id' => 1, 'cotizacion' => 1, 'fecha' => '2026-08-01'],
        ], $catalogo, 'opa');

        $this->assertSame(-800.0, $imputado['anticipo']);
        $this->assertSame(-800.0, $imputado['trio']);
    }

    public function test_factura_que_imputa_anticipo_es_distorsion(): void
    {
        $catalogo = $this->catalogo(10, 20, 30);
        $imputado = ComprobanteProveedorImputacionApSupport::imputacionTrio([
            ['cuentacontable_id' => 30, 'monto' => -1000, 'moneda_id' => 1, 'cotizacion' => 1, 'fecha' => '2026-08-01'],
        ], $catalogo, 'mal');

        $eval = ComprobanteProveedorImputacionApSupport::evaluar(
            1000.0,
            $imputado['trio'],
            ComprobanteProveedorImputacionApSupport::CUBETA_MN,
            $imputado['cubeta'],
            true,
            false,
            ComprobanteProveedorImputacionApSupport::TIPO_COMPROBANTE
        );
        $this->assertFalse($eval['ok']);
        $this->assertContains('El comprobante imputó anticipo', $eval['alertas']);
        $this->assertContains('Cuenta distinta a la esperada (MN/ME/anticipo)', $eval['alertas']);
    }

    public function test_sin_asiento_alerta(): void
    {
        $eval = ComprobanteProveedorImputacionApSupport::evaluar(
            100.0,
            0.0,
            ComprobanteProveedorImputacionApSupport::CUBETA_MN,
            ComprobanteProveedorImputacionApSupport::CUBETA_NINGUNA,
            false,
            false,
            ComprobanteProveedorImputacionApSupport::TIPO_COMPROBANTE
        );
        $this->assertFalse($eval['ok']);
        $this->assertContains('Sin asiento', $eval['alertas']);
        $this->assertContains('Distorsión en AP/anticipo', $eval['alertas']);
    }

    public function test_tres_patas_cuadran(): void
    {
        $eval = ComprobanteProveedorImputacionApSupport::evaluarTresPatas(
            1500.0,
            1500.0,
            1500.0,
            true,
            true,
            true
        );
        $this->assertTrue($eval['ok']);
        $this->assertSame([], $eval['alertas']);
        $this->assertSame(0.0, $eval['diff_cc_asiento']);
        $this->assertSame(0.0, $eval['diff_asiento_ctamov']);
    }

    public function test_tres_patas_desvio_asiento_ctamov(): void
    {
        $eval = ComprobanteProveedorImputacionApSupport::evaluarTresPatas(
            1500.0,
            1500.0,
            1490.0,
            true,
            true,
            true
        );
        $this->assertFalse($eval['ok']);
        $this->assertContains('Asiento ≠ ctamov', $eval['alertas']);
        $this->assertContains('CC ≠ ctamov', $eval['alertas']);
        $this->assertSame(-10.0, $eval['diff_asiento_ctamov']);
    }

    public function test_tres_patas_sin_ctamov(): void
    {
        $eval = ComprobanteProveedorImputacionApSupport::evaluarTresPatas(
            100.0,
            100.0,
            0.0,
            true,
            true,
            false
        );
        $this->assertFalse($eval['ok']);
        $this->assertContains('Sin ctamov Anita', $eval['alertas']);
    }

    public function test_factura_anticipada_haber_ap_cuadra_con_cc(): void
    {
        $catalogo = $this->catalogo(10, 20, 30);
        $imputado = ComprobanteProveedorImputacionApSupport::imputacionTrio([
            ['cuentacontable_id' => 30, 'monto' => 1175000, 'moneda_id' => 1, 'cotizacion' => 1, 'fecha' => '2026-08-19'],
            ['cuentacontable_id' => 10, 'monto' => -1175000, 'moneda_id' => 1, 'cotizacion' => 1, 'fecha' => '2026-08-19'],
        ], $catalogo, 'anticipada');

        $this->assertSame(0.0, $imputado['trio']);
        $this->assertSame(1175000.0, $imputado['ap']);
        $this->assertSame(-1175000.0, $imputado['anticipo']);
        $this->assertSame(ComprobanteProveedorImputacionApSupport::CUBETA_MIXTA, $imputado['cubeta']);

        $eval = ComprobanteProveedorImputacionApSupport::evaluar(
            1175000.0,
            ComprobanteProveedorImputacionApSupport::haberAp($imputado),
            ComprobanteProveedorImputacionApSupport::CUBETA_MN,
            $imputado['cubeta'],
            true,
            false,
            ComprobanteProveedorImputacionApSupport::TIPO_COMPROBANTE
        );
        $this->assertTrue($eval['ok']);
        $this->assertSame([], $eval['alertas']);

        $tres = ComprobanteProveedorImputacionApSupport::evaluarTresPatas(
            1175000.0,
            $imputado['ap'],
            1175000.0,
            true,
            true,
            true,
            ComprobanteProveedorImputacionApSupport::TOLERANCIA,
            $imputado['anticipo'],
            -1175000.0
        );
        $this->assertTrue($tres['ok']);
        $this->assertSame([], $tres['alertas']);
    }

    public function test_tres_patas_anticipo_desfasado_en_ctamov(): void
    {
        $eval = ComprobanteProveedorImputacionApSupport::evaluarTresPatas(
            1175000.0,
            1175000.0,
            1175000.0,
            true,
            true,
            true,
            ComprobanteProveedorImputacionApSupport::TOLERANCIA,
            -1175000.0,
            0.0
        );
        $this->assertFalse($eval['ok']);
        $this->assertContains('Anticipo asiento ≠ ctamov', $eval['alertas']);
        $this->assertNotContains('CC ≠ asiento', $eval['alertas']);
    }

    public function test_clasificar_codigo_ap(): void
    {
        $catalogo = [
            'codigo_mn' => [211010001 => true],
            'codigo_me' => [211010011 => true],
            'codigo_anticipo' => [113010020 => true],
        ];
        $this->assertSame(
            ComprobanteProveedorImputacionApSupport::CUBETA_MN,
            ComprobanteProveedorImputacionApSupport::clasificarCodigo(211010001, $catalogo)
        );
        $this->assertSame(
            ComprobanteProveedorImputacionApSupport::CUBETA_ME,
            ComprobanteProveedorImputacionApSupport::clasificarCodigo(211010011, $catalogo)
        );
        $this->assertNull(ComprobanteProveedorImputacionApSupport::clasificarCodigo(111010001, $catalogo));
    }

    /**
     * El control solo mira proveedores: un debe a gasto/honorarios no debe
     * netearse contra el haber AP (falso desvío tipo FNS A 0001-71).
     */
    public function test_asiento_solo_suma_cuenta_proveedores_no_gastos(): void
    {
        $catalogo = $this->catalogo(320, 330, 30);
        $imputado = ComprobanteProveedorImputacionApSupport::imputacionTrio([
            ['cuentacontable_id' => 123, 'monto' => 1754392.5, 'moneda_id' => 1, 'cotizacion' => 1, 'fecha' => '2026-09-24'],
            ['cuentacontable_id' => 747, 'monto' => 8354250.0, 'moneda_id' => 1, 'cotizacion' => 1, 'fecha' => '2026-09-24'],
            ['cuentacontable_id' => 320, 'monto' => -10108642.5, 'moneda_id' => 1, 'cotizacion' => 1, 'fecha' => '2026-09-24'],
        ], $catalogo, 'FNS A 0001-71');

        $this->assertSame(10108642.5, $imputado['ap_mn']);
        $this->assertSame(0.0, $imputado['ap_me']);
        $this->assertSame(10108642.5, ComprobanteProveedorImputacionApSupport::haberAp($imputado));

        $eval = ComprobanteProveedorImputacionApSupport::evaluarTresPatas(
            10108642.5,
            ComprobanteProveedorImputacionApSupport::haberAp($imputado),
            10108642.5,
            true,
            true,
            true
        );
        $this->assertTrue($eval['ok']);
    }

    public function test_haber_de_la_cuenta_del_proveedor_no_netea_el_gasto_en_la_misma_cuenta(): void
    {
        $movimientos = [
            ['cuentacontable_id' => 516, 'monto' => 211764.71, 'moneda_id' => 1, 'cotizacion' => 1, 'fecha' => '2026-10-02'],
            ['cuentacontable_id' => 114, 'monto' => 22235.29, 'moneda_id' => 1, 'cotizacion' => 1, 'fecha' => '2026-10-02'],
            ['cuentacontable_id' => 516, 'monto' => -234211.76, 'moneda_id' => 1, 'cotizacion' => 1, 'fecha' => '2026-10-02'],
        ];

        $haber = ComprobanteProveedorImputacionApSupport::haberEnCuentaProveedor(
            $movimientos,
            516,
            false,
            'factura misma cuenta'
        );

        $this->assertSame(234211.76, $haber);
    }

    public function test_nota_credito_toma_el_debe_de_la_cuenta_del_proveedor(): void
    {
        $movimientos = [
            ['cuentacontable_id' => 80, 'monto' => 500.0, 'moneda_id' => 1, 'cotizacion' => 1, 'fecha' => '2026-10-02'],
            ['cuentacontable_id' => 80, 'monto' => -400.0, 'moneda_id' => 1, 'cotizacion' => 1, 'fecha' => '2026-10-02'],
        ];

        $haber = ComprobanteProveedorImputacionApSupport::haberEnCuentaProveedor(
            $movimientos,
            80,
            true,
            'nc misma cuenta'
        );

        $this->assertSame(-500.0, $haber);
    }

    public function test_borrador_no_cuenta_como_desvio(): void
    {
        $partes = ComprobanteProveedorImputacionApSupport::particionarControlDiario([
            ['estado' => 'CONTABILIZADO', 'ok' => true, 'comprobante_etiqueta' => 'OK-1'],
            ['estado' => 'BORRADOR', 'ok' => false, 'comprobante_etiqueta' => 'FGA A 0006-481'],
            ['estado' => 'CONTABILIZADO', 'ok' => false, 'comprobante_etiqueta' => 'DESVIO-1'],
        ]);

        $this->assertCount(1, $partes['ok']);
        $this->assertCount(1, $partes['desvios']);
        $this->assertCount(1, $partes['borradores']);
        $this->assertSame([], $partes['pendientes_sync']);
        $this->assertSame('FGA A 0006-481', $partes['borradores'][0]['comprobante_etiqueta']);
        $this->assertSame('DESVIO-1', $partes['desvios'][0]['comprobante_etiqueta']);
        $this->assertTrue(ComprobanteProveedorImputacionApSupport::esBorrador('borrador'));
        $this->assertFalse(ComprobanteProveedorImputacionApSupport::esBorrador('CONTABILIZADO'));
    }

    public function test_pendiente_sync_solo_sin_ctamov_no_cuenta_como_desvio(): void
    {
        $partes = ComprobanteProveedorImputacionApSupport::particionarControlDiario([
            [
                'estado' => 'CONTABILIZADO',
                'ok' => false,
                'anita_sync_estado' => 'PENDIENTE',
                'alertas' => ['Sin ctamov Anita'],
                'comprobante_etiqueta' => 'FIS A 0008-40939',
            ],
            [
                'estado' => 'CONTABILIZADO',
                'ok' => false,
                'anita_sync_estado' => 'PENDIENTE',
                'alertas' => ['Sin ctamov Anita', 'CC ≠ asiento'],
                'comprobante_etiqueta' => 'FIS A 0001-99',
            ],
            [
                'estado' => 'CONTABILIZADO',
                'ok' => false,
                'anita_sync_estado' => 'ERROR',
                'alertas' => ['Sin ctamov Anita'],
                'comprobante_etiqueta' => 'FIS A 0001-100',
            ],
        ]);

        $this->assertCount(1, $partes['pendientes_sync']);
        $this->assertSame('FIS A 0008-40939', $partes['pendientes_sync'][0]['comprobante_etiqueta']);
        $this->assertCount(2, $partes['desvios']);
        $this->assertSame(['FIS A 0001-99', 'FIS A 0001-100'], array_column($partes['desvios'], 'comprobante_etiqueta'));
        $this->assertTrue(ComprobanteProveedorImputacionApSupport::esPendienteSyncAnita('pendiente'));
        $this->assertFalse(ComprobanteProveedorImputacionApSupport::esPendienteSyncAnita('SYNC_OK'));
    }

    public function test_tres_patas_cc_debe_coincidir_con_factura(): void
    {
        $ok = ComprobanteProveedorImputacionApSupport::evaluarTresPatas(
            1500.0,
            1500.0,
            1500.0,
            true,
            true,
            true,
            ComprobanteProveedorImputacionApSupport::TOLERANCIA,
            0.0,
            0.0,
            1500.0
        );
        $this->assertTrue($ok['ok']);
        $this->assertSame(0.0, $ok['diff_cc_factura']);

        $desvio = ComprobanteProveedorImputacionApSupport::evaluarTresPatas(
            1400.0,
            1500.0,
            1500.0,
            true,
            true,
            true,
            ComprobanteProveedorImputacionApSupport::TOLERANCIA,
            0.0,
            0.0,
            1500.0
        );
        $this->assertFalse($desvio['ok']);
        $this->assertContains('CC ≠ factura', $desvio['alertas']);
        $this->assertContains('CC ≠ asiento', $desvio['alertas']);
        $this->assertSame(-100.0, $desvio['diff_cc_factura']);
    }

    public function test_linea_cc_factura_ignora_aplicaciones_y_opp(): void
    {
        $this->assertTrue(ComprobanteProveedorImputacionApSupport::esLineaCcFactura(365));
        $this->assertTrue(ComprobanteProveedorImputacionApSupport::esLineaCcFactura(365, null));
        $this->assertFalse(ComprobanteProveedorImputacionApSupport::esLineaCcFactura(null));
        $this->assertFalse(ComprobanteProveedorImputacionApSupport::esLineaCcFactura(0));
        $this->assertFalse(ComprobanteProveedorImputacionApSupport::esLineaCcFactura(365, 99));

        $deuda = (object) ['comprobante_proveedor_cuota_id' => 10, 'pagoproveedor_id' => null];
        $opp = (object) ['comprobante_proveedor_cuota_id' => null, 'pagoproveedor_id' => null];
        $this->assertTrue(ComprobanteProveedorImputacionApSupport::esLineaCcDeudaFactura($deuda));
        $this->assertFalse(ComprobanteProveedorImputacionApSupport::esLineaCcDeudaFactura($opp));
    }

    public function test_ingreso_egreso_no_exige_cuenta_corriente_si_el_debe_cuadra(): void
    {
        $lineas = [
            ['monto' => 100.0, 'codigo' => '114010002', 'comprobante_proveedor_id' => 0],
            ['monto' => 21.0, 'codigo' => '214010005', 'comprobante_proveedor_id' => 0],
        ];
        $conceptos = [
            ['monto' => 100.0, 'codigo' => '114010002'],
            ['monto' => 21.0, 'codigo' => '214010005'],
        ];

        $asiento = ComprobanteProveedorImputacionApSupport::importeDebeIngresoEgreso(9, $lineas, $conceptos);
        $this->assertSame(121.0, $asiento);

        $eval = ComprobanteProveedorImputacionApSupport::evaluarIngresoEgreso(121.0, $asiento, true);
        $this->assertTrue($eval['ok']);
        $this->assertSame([], $eval['alertas']);
    }

    public function test_ingreso_egreso_prioriza_fk_y_tolera_centavo_en_fallback(): void
    {
        $lineas = [
            ['monto' => 6559.13, 'codigo' => '114210001', 'comprobante_proveedor_id' => 32140],
            ['monto' => 31233.97, 'codigo' => '513000012', 'comprobante_proveedor_id' => 0],
        ];
        $conceptos = [
            ['monto' => 31233.96, 'codigo' => '513000012'],
            ['monto' => 6559.13, 'codigo' => '114210001'],
        ];

        $asiento = ComprobanteProveedorImputacionApSupport::importeDebeIngresoEgreso(32140, $lineas, $conceptos);
        $this->assertEqualsWithDelta(37793.10, $asiento, 0.001);

        $eval = ComprobanteProveedorImputacionApSupport::evaluarIngresoEgreso(37793.10, $asiento, true);
        $this->assertTrue($eval['ok']);
        $this->assertSame([], $eval['alertas']);
    }

    public function test_ingreso_egreso_no_toma_el_debe_de_otro_comprobante(): void
    {
        $lineas = [
            ['monto' => 80.0, 'codigo' => '114010002', 'comprobante_proveedor_id' => 1],
            ['monto' => 20.0, 'codigo' => '114010002', 'comprobante_proveedor_id' => 2],
        ];

        $this->assertSame(80.0, ComprobanteProveedorImputacionApSupport::importeDebeIngresoEgreso(1, $lineas, []));
        $this->assertSame(20.0, ComprobanteProveedorImputacionApSupport::importeDebeIngresoEgreso(2, $lineas, []));

        $eval = ComprobanteProveedorImputacionApSupport::evaluarIngresoEgreso(80.0, 20.0, true);
        $this->assertFalse($eval['ok']);
        $this->assertContains('Factura ≠ asiento I/E', $eval['alertas']);
        $this->assertNotContains('Sin CC', $eval['alertas']);
    }

    public function test_ingreso_egreso_en_dolares_expresa_factura_y_asiento_en_pesos(): void
    {
        $lineas = [
            ['monto' => 24.0, 'codigo' => '532040001', 'comprobante_proveedor_id' => 9, 'moneda_id' => 2, 'cotizacion' => 1490],
            ['monto' => 6.01, 'codigo' => '114010002', 'comprobante_proveedor_id' => 9, 'moneda_id' => 2, 'cotizacion' => 1490],
            ['monto' => -30.01, 'codigo' => '111050010', 'comprobante_proveedor_id' => 0, 'moneda_id' => 2, 'cotizacion' => 1490],
        ];

        $asiento = ComprobanteProveedorImputacionApSupport::importeDebeIngresoEgreso(9, $lineas, []);
        $factura = ComprobanteProveedorImputacionApSupport::facturaIngresoEgresoEnPesos(30.01, 46365.45, 2, $lineas, 9);

        $this->assertEqualsWithDelta(44714.90, $asiento, 0.001);
        $this->assertEqualsWithDelta(44714.90, $factura, 0.001);

        $eval = ComprobanteProveedorImputacionApSupport::evaluarIngresoEgreso($factura, $asiento, true);
        $this->assertTrue($eval['ok']);
        $this->assertSame([], $eval['alertas']);
    }

    /**
     * ICO A 0000-15516: IIBB USD 0,02 cargado después en el asiento (sin FK / sin
     * concepto) y con cotización distinta. El auditor engancha ese DEBE suelto y
     * usa la cotización de la operación: no debe alertar si el monto cuadra.
     */
    public function test_ingreso_egreso_engancha_debe_suelto_agregado_despues(): void
    {
        $lineas = [
            ['monto' => 0.72, 'codigo' => '114010009', 'comprobante_proveedor_id' => 36188, 'moneda_id' => 2, 'cotizacion' => 1580],
            ['monto' => 5.04, 'codigo' => '114010002', 'comprobante_proveedor_id' => 36188, 'moneda_id' => 2, 'cotizacion' => 1580],
            ['monto' => 0.06, 'codigo' => '214010005', 'comprobante_proveedor_id' => 36188, 'moneda_id' => 2, 'cotizacion' => 1580],
            ['monto' => 0.12, 'codigo' => '532050001', 'comprobante_proveedor_id' => 36188, 'moneda_id' => 2, 'cotizacion' => 1580],
            ['monto' => 24.0, 'codigo' => '532040001', 'comprobante_proveedor_id' => 36188, 'moneda_id' => 2, 'cotizacion' => 1580],
            ['monto' => 0.02, 'codigo' => '214010004', 'comprobante_proveedor_id' => 0, 'moneda_id' => 2, 'cotizacion' => 1625],
        ];
        $conceptos = [
            ['monto' => 0.06, 'codigo' => '214010005'],
            ['monto' => 0.12, 'codigo' => '532050001'],
            ['monto' => 24.0, 'codigo' => '532040001'],
            ['monto' => 0.72, 'codigo' => '114010009'],
            ['monto' => 5.04, 'codigo' => '114010002'],
        ];

        $factura = ComprobanteProveedorImputacionApSupport::facturaIngresoEgresoEnPesos(29.96, 47336.80, 2, $lineas, 36188);
        $asiento = ComprobanteProveedorImputacionApSupport::importeDebeIngresoEgreso(36188, $lineas, $conceptos, 0.05, $factura);

        $this->assertEqualsWithDelta(47336.80, $asiento, 0.001);
        $this->assertEqualsWithDelta(47336.80, $factura, 0.001);

        $eval = ComprobanteProveedorImputacionApSupport::evaluarIngresoEgreso($factura, $asiento, true);
        $this->assertTrue($eval['ok']);
        $this->assertSame([], $eval['alertas']);
    }

    public function test_ingreso_egreso_debe_suelto_con_monto_distinto_sigue_alertando(): void
    {
        $lineas = [
            ['monto' => 24.0, 'codigo' => '532040001', 'comprobante_proveedor_id' => 9, 'moneda_id' => 2, 'cotizacion' => 1580],
            ['monto' => 5.94, 'codigo' => '114010002', 'comprobante_proveedor_id' => 9, 'moneda_id' => 2, 'cotizacion' => 1580],
            ['monto' => 0.50, 'codigo' => '214010004', 'comprobante_proveedor_id' => 0, 'moneda_id' => 2, 'cotizacion' => 1625],
        ];

        $factura = ComprobanteProveedorImputacionApSupport::facturaIngresoEgresoEnPesos(29.96, 47336.80, 2, $lineas, 9);
        $asiento = ComprobanteProveedorImputacionApSupport::importeDebeIngresoEgreso(9, $lineas, [], 0.05, $factura);

        // DEBE enganchado: 24 + 5.94 + 0.50 = 30.44 × 1580 ≠ 29.96 × 1580
        $this->assertEqualsWithDelta(48095.20, $asiento, 0.001);
        $this->assertEqualsWithDelta(47336.80, $factura, 0.001);

        $eval = ComprobanteProveedorImputacionApSupport::evaluarIngresoEgreso($factura, $asiento, true);
        $this->assertFalse($eval['ok']);
        $this->assertContains('Factura ≠ asiento I/E', $eval['alertas']);
    }

    public function test_ingreso_egreso_no_engancha_debe_suelto_si_hay_otro_comprobante(): void
    {
        $lineas = [
            ['monto' => 100.0, 'codigo' => '532040001', 'comprobante_proveedor_id' => 1],
            ['monto' => 20.0, 'codigo' => '532040001', 'comprobante_proveedor_id' => 2],
            ['monto' => 5.0, 'codigo' => '214010004', 'comprobante_proveedor_id' => 0],
        ];

        $this->assertSame(100.0, ComprobanteProveedorImputacionApSupport::importeDebeIngresoEgreso(1, $lineas, []));
        $this->assertSame(20.0, ComprobanteProveedorImputacionApSupport::importeDebeIngresoEgreso(2, $lineas, []));
        $this->assertTrue(ComprobanteProveedorImputacionApSupport::debeIngresoEgresoTieneOtroComprobante($lineas, 1));
    }

    /**
     * ICO A 0000-15503: cabecera grabada como pesos (moneda_id=1, cotización 1) con
     * total en USD, y DEBE del asiento en USD×1580. Sin tomar la cotización del asiento
     * el control marca falso "Factura ≠ asiento I/E" (31,39 vs 49.596,20).
     */
    public function test_ingreso_egreso_cabecera_mn_con_asiento_me_usa_cotizacion_propia(): void
    {
        $lineas = [
            ['monto' => 24.0, 'codigo' => '532040001', 'comprobante_proveedor_id' => 36136, 'moneda_id' => 2, 'cotizacion' => 1580],
            ['monto' => 5.04, 'codigo' => '114010002', 'comprobante_proveedor_id' => 36136, 'moneda_id' => 2, 'cotizacion' => 1580],
            ['monto' => 1.44, 'codigo' => '214010004', 'comprobante_proveedor_id' => 36136, 'moneda_id' => 2, 'cotizacion' => 1580],
            ['monto' => 0.72, 'codigo' => '114010009', 'comprobante_proveedor_id' => 36136, 'moneda_id' => 2, 'cotizacion' => 1580],
            ['monto' => 0.13, 'codigo' => '532050001', 'comprobante_proveedor_id' => 36136, 'moneda_id' => 2, 'cotizacion' => 1580],
            ['monto' => 0.06, 'codigo' => '214010005', 'comprobante_proveedor_id' => 36136, 'moneda_id' => 2, 'cotizacion' => 1580],
            // HABER del banco: no debe engancharse al DEBE del ICO.
            ['monto' => -31.39, 'codigo' => '111050010', 'comprobante_proveedor_id' => 0, 'moneda_id' => 2, 'cotizacion' => 1580],
        ];

        $asiento = ComprobanteProveedorImputacionApSupport::importeDebeIngresoEgreso(36136, $lineas, []);
        $factura = ComprobanteProveedorImputacionApSupport::facturaIngresoEgresoEnPesos(31.39, 31.39, 1, $lineas, 36136);

        $this->assertEqualsWithDelta(49596.20, $asiento, 0.001);
        $this->assertEqualsWithDelta(49596.20, $factura, 0.001);

        $eval = ComprobanteProveedorImputacionApSupport::evaluarIngresoEgreso($factura, $asiento, true);
        $this->assertTrue($eval['ok']);
        $this->assertSame([], $eval['alertas']);
    }

    public function test_ingreso_egreso_cabecera_mn_no_toma_cotizacion_de_linea_ajena(): void
    {
        $lineas = [
            ['monto' => 100.0, 'codigo' => '532040001', 'comprobante_proveedor_id' => 1, 'moneda_id' => 1, 'cotizacion' => 1],
            ['monto' => 50.0, 'codigo' => '532040001', 'comprobante_proveedor_id' => 2, 'moneda_id' => 2, 'cotizacion' => 1580],
        ];

        $factura = ComprobanteProveedorImputacionApSupport::facturaIngresoEgresoEnPesos(100.0, 100.0, 1, $lineas, 1);
        $this->assertEqualsWithDelta(100.0, $factura, 0.001);
    }

    public function test_ingreso_egreso_sin_asiento_del_movimiento(): void
    {
        $eval = ComprobanteProveedorImputacionApSupport::evaluarIngresoEgreso(100.0, 0.0, false);
        $this->assertFalse($eval['ok']);
        $this->assertSame(['Sin asiento del I/E'], $eval['alertas']);
    }

    /**
     * FIB A 0016-1366: la factura cierra con el DEBE ligado (41.000). El I/E
     * también tiene 38.500 de movilidad sin factura. Ese suelto no se suma
     * al comprobante; el diagnóstico explica por qué no quedó vinculado.
     */
    public function test_ingreso_egreso_no_suma_debe_suelto_si_la_factura_ya_cierra(): void
    {
        $lineas = [
            ['monto' => 7115.70, 'codigo' => '130201000', 'comprobante_proveedor_id' => 35593, 'observacion' => 'Iva Bs.Loc.Ind.21 — COTILLON CIPO'],
            ['monto' => 33884.30, 'codigo' => '714150000', 'comprobante_proveedor_id' => 35593, 'observacion' => 'Gravado Bienes L.21 — COTILLON CIPO'],
            ['monto' => 38500.00, 'codigo' => '712260000', 'nombre_cuenta' => 'GASTOS DE MOVILIDAD Y VIATICOS', 'comprobante_proveedor_id' => 0, 'observacion' => 'Gravado Bienes L.21 — COTILLON CIPO'],
        ];
        $conceptos = [
            ['monto' => 33884.30, 'codigo' => '714150000', 'comprobante_proveedor_id' => 35593, 'comprobante_etiqueta' => 'FIB A 0016-1366', 'concepto_nombre' => 'Gravado Bienes L.21'],
            ['monto' => 7115.70, 'codigo' => '130201000', 'comprobante_proveedor_id' => 35593, 'comprobante_etiqueta' => 'FIB A 0016-1366', 'concepto_nombre' => 'Iva Bs.Loc.Ind.21'],
        ];

        $asiento = ComprobanteProveedorImputacionApSupport::importeDebeIngresoEgreso(35593, $lineas, $conceptos, 0.05, 41000.0);
        $this->assertEqualsWithDelta(41000.0, $asiento, 0.001);

        $eval = ComprobanteProveedorImputacionApSupport::evaluarIngresoEgreso(41000.0, $asiento, true);
        $this->assertTrue($eval['ok']);
        $this->assertSame([], $eval['alertas']);

        $diag = ComprobanteProveedorImputacionApSupport::diagnosticarDebeSinVinculoIngresoEgreso($lineas, $conceptos);
        $this->assertCount(1, $diag);
        $this->assertSame('facturas_cubiertas', $diag[0]['motivo_codigo']);
        $this->assertFalse($diag[0]['revisar']);
        $this->assertSame(38500.00, $diag[0]['monto']);
        $this->assertStringContainsString('no tiene factura asignada', $diag[0]['motivo']);
        $this->assertStringContainsString('FIB A 0016-1366', $diag[0]['motivo']);
        $this->assertStringContainsString('observación replica', $diag[0]['motivo']);
    }

    public function test_ingreso_egreso_diagnostica_empate_cuenta_importe_sin_fk(): void
    {
        $lineas = [
            ['monto' => 100.0, 'codigo' => '114010002', 'comprobante_proveedor_id' => 0],
        ];
        $conceptos = [
            ['monto' => 100.0, 'codigo' => '114010002', 'comprobante_proveedor_id' => 9, 'comprobante_etiqueta' => 'FIB A 0001-1', 'concepto_nombre' => 'Gravado'],
        ];

        $diag = ComprobanteProveedorImputacionApSupport::diagnosticarDebeSinVinculoIngresoEgreso($lineas, $conceptos);
        $this->assertCount(1, $diag);
        $this->assertSame('empate_no_grabado', $diag[0]['motivo_codigo']);
        $this->assertStringContainsString('FK no se grabó', $diag[0]['motivo']);
        $this->assertTrue($diag[0]['revisar']);
    }

    /** EGR 56290: una factura de 375.730 repartida en dos renglones sin asignar. */
    public function test_ingreso_egreso_diagnostica_factura_repartida_en_renglones_sueltos(): void
    {
        $lineas = [
            ['monto' => 187865.0, 'codigo' => '713113000', 'comprobante_proveedor_id' => 0],
            ['monto' => 187865.0, 'codigo' => '713113000', 'comprobante_proveedor_id' => 0],
            ['monto' => 283580.0, 'codigo' => '713265000', 'comprobante_proveedor_id' => 2],
        ];
        $conceptos = [
            ['monto' => 375730.0, 'codigo' => '713113000', 'comprobante_proveedor_id' => 1, 'comprobante_etiqueta' => 'FAC B 0001-1'],
            ['monto' => 283580.0, 'codigo' => '713265000', 'comprobante_proveedor_id' => 2, 'comprobante_etiqueta' => 'FAC B 0001-2'],
        ];

        $diag = ComprobanteProveedorImputacionApSupport::diagnosticarDebeSinVinculoIngresoEgreso($lineas, $conceptos);
        $this->assertCount(2, $diag);
        $this->assertSame('suma_completa_factura', $diag[0]['motivo_codigo']);
        $this->assertTrue($diag[0]['revisar']);
        $this->assertStringContainsString('FAC B 0001-1', $diag[0]['motivo']);
    }

    public function test_ingreso_egreso_debe_sin_vinculo_en_dolares_se_informa_en_pesos(): void
    {
        $lineas = [
            ['monto' => 10.0, 'codigo' => '1', 'comprobante_proveedor_id' => 1, 'moneda_id' => 2, 'cotizacion' => 1500],
            ['monto' => 2.0, 'codigo' => '2', 'comprobante_proveedor_id' => 0, 'moneda_id' => 2, 'cotizacion' => 1500],
        ];

        $diag = ComprobanteProveedorImputacionApSupport::diagnosticarDebeSinVinculoIngresoEgreso($lineas, [], 0.05, [1 => 15000.0]);
        $this->assertSame('facturas_cubiertas', $diag[0]['motivo_codigo']);
        $this->assertEqualsWithDelta(3000.0, $diag[0]['monto_ars'], 0.001);
    }

    /**
     * @return array{mn: array<int, true>, me: array<int, true>, anticipo: array<int, true>}
     */
    private function catalogo(int $mn, int $me, int $anticipo): array
    {
        return [
            'mn' => [$mn => true],
            'me' => [$me => true],
            'anticipo' => [$anticipo => true],
        ];
    }
}
