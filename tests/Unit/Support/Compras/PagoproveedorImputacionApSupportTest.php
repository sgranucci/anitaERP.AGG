<?php

namespace Tests\Unit\Support\Compras;

use App\Support\Compras\ComprobanteProveedorImputacionApCuentasSupport;
use App\Support\Compras\ComprobanteProveedorImputacionApSupport;
use App\Support\Compras\PagoproveedorImputacionApSupport;
use Tests\TestCase;

class PagoproveedorImputacionApSupportTest extends TestCase
{
    public function test_opp_y_opa_son_credito_aop_invierte(): void
    {
        $this->assertSame('OPP', PagoproveedorImputacionApSupport::tipoDesdeComprobante('OPP'));
        $this->assertSame('OPA', PagoproveedorImputacionApSupport::tipoDesdeComprobante('opa'));
        $this->assertSame('AOP', PagoproveedorImputacionApSupport::tipoDesdeComprobante('AOP'));
        $this->assertSame(-1, PagoproveedorImputacionApSupport::signoHaberNeto('OPP'));
        $this->assertSame(-1, PagoproveedorImputacionApSupport::signoHaberNeto('OPA'));
        $this->assertSame(1, PagoproveedorImputacionApSupport::signoHaberNeto('AOP'));
    }

    public function test_cuatro_patas_cuadran(): void
    {
        $eval = PagoproveedorImputacionApSupport::evaluarCuatroPatas(
            -1500.0,
            -1500.0,
            -1500.0,
            -1500.0,
            true,
            true,
            true,
            true,
            PagoproveedorImputacionApSupport::TOLERANCIA,
            -200.0,
            -200.0,
            -1500.0
        );

        $this->assertTrue($eval['ok']);
        $this->assertSame([], $eval['alertas']);
        $this->assertSame(0.0, $eval['diff_cc_asiento']);
        $this->assertSame(0.0, $eval['diff_cc_op']);
    }

    public function test_cuatro_patas_desvio_promov_y_ctamov(): void
    {
        $eval = PagoproveedorImputacionApSupport::evaluarCuatroPatas(
            -1500.0,
            -1500.0,
            -1400.0,
            -1490.0,
            true,
            true,
            true,
            true,
            PagoproveedorImputacionApSupport::TOLERANCIA,
            0.0,
            0.0,
            -1500.0
        );

        $this->assertFalse($eval['ok']);
        $this->assertContains('Promov ≠ OP', $eval['alertas']);
        $this->assertContains('Asiento ≠ ctamov', $eval['alertas']);
        $this->assertContains('CC ≠ ctamov', $eval['alertas']);
        $this->assertSame(100.0, $eval['diff_cc_promov']);
        $this->assertSame(10.0, $eval['diff_asiento_ctamov']);
    }

    public function test_cuatro_patas_faltantes(): void
    {
        $eval = PagoproveedorImputacionApSupport::evaluarCuatroPatas(
            0.0,
            0.0,
            0.0,
            0.0,
            false,
            false,
            false,
            false
        );

        $this->assertFalse($eval['ok']);
        $this->assertContains('Sin CC', $eval['alertas']);
        $this->assertContains('Sin asiento', $eval['alertas']);
        $this->assertContains('Sin promov Anita', $eval['alertas']);
        $this->assertContains('Sin ctamov Anita', $eval['alertas']);
    }

    public function test_cruzada_no_compara_promov_contra_ap(): void
    {
        $eval = PagoproveedorImputacionApSupport::evaluarCuatroPatas(
            -29788595.85,
            -29788595.85,
            -38558862.30,
            -29788595.85,
            true,
            true,
            true,
            true,
            PagoproveedorImputacionApSupport::TOLERANCIA,
            0.0,
            0.0,
            -38558862.30
        );

        $this->assertTrue($eval['ok']);
        $this->assertSame([], $eval['alertas']);
        $this->assertSame(-8770266.45, $eval['diff_cc_promov']);
    }

    public function test_anticipo_desfasado_no_confunde_el_trio(): void
    {
        $eval = PagoproveedorImputacionApSupport::evaluarCuatroPatas(
            -1500.0,
            -1500.0,
            -1500.0,
            -1500.0,
            true,
            true,
            true,
            true,
            PagoproveedorImputacionApSupport::TOLERANCIA,
            -400.0,
            0.0
        );

        $this->assertFalse($eval['ok']);
        $this->assertContains('Anticipo asiento ≠ ctamov', $eval['alertas']);
        $this->assertNotContains('CC ≠ asiento', $eval['alertas']);
    }

    public function test_pre_carga_no_cuenta_como_desvio(): void
    {
        $partes = PagoproveedorImputacionApSupport::particionarControlDiario([
            ['estado' => 'CONFIRMADA', 'ok' => true, 'etiqueta' => 'OK-1'],
            ['estado' => 'PRE CARGA', 'ok' => false, 'etiqueta' => 'OPP 1-99'],
            ['estado' => 'PAGADA', 'ok' => false, 'etiqueta' => 'DESVIO-1'],
        ]);

        $this->assertCount(1, $partes['ok']);
        $this->assertCount(1, $partes['desvios']);
        $this->assertCount(1, $partes['borradores']);
        $this->assertSame('OPP 1-99', $partes['borradores'][0]['etiqueta']);
        $this->assertTrue(PagoproveedorImputacionApSupport::esBorrador('pre carga'));
        $this->assertTrue(PagoproveedorImputacionApSupport::esAnulado('REVERTIDA'));
        $this->assertFalse(PagoproveedorImputacionApSupport::esBorrador('CONFIRMADA'));
    }

    public function test_origen_ie_por_solicitud_o_tipo(): void
    {
        $this->assertTrue(PagoproveedorImputacionApSupport::esOrigenIngresoEgreso(15, 'OPP'));
        $this->assertTrue(PagoproveedorImputacionApSupport::esOrigenIngresoEgreso(null, 'ING'));
        $this->assertTrue(PagoproveedorImputacionApSupport::esOrigenIngresoEgreso(0, 'tra'));
        $this->assertFalse(PagoproveedorImputacionApSupport::esOrigenIngresoEgreso(null, 'OPP'));
        $this->assertFalse(PagoproveedorImputacionApSupport::esOrigenIngresoEgreso(0, 'OPP'));
    }

    public function test_opa_sobrante_sin_asiento_se_suma_al_origen(): void
    {
        $this->assertTrue(PagoproveedorImputacionApSupport::opaSobranteVaEnAsientoDelOrigen(
            'OPA',
            false,
            24279,
            true
        ));
        $this->assertFalse(PagoproveedorImputacionApSupport::opaSobranteVaEnAsientoDelOrigen(
            'OPA',
            true,
            24279,
            true
        ));
        $this->assertFalse(PagoproveedorImputacionApSupport::opaSobranteVaEnAsientoDelOrigen(
            'OPP',
            false,
            24279,
            true
        ));
        $this->assertFalse(PagoproveedorImputacionApSupport::opaSobranteVaEnAsientoDelOrigen(
            'OPA',
            false,
            24279,
            false
        ));
        $this->assertFalse(PagoproveedorImputacionApSupport::opaSobranteVaEnAsientoDelOrigen(
            'OPA',
            false,
            0,
            true
        ));
    }

    public function test_pago_tesoreria_sin_ap_sale_del_control_de_proveedores(): void
    {
        $this->assertTrue(PagoproveedorImputacionApSupport::esPagoSinTrioAp(false, true, 0.0));
        $this->assertFalse(PagoproveedorImputacionApSupport::esPagoSinTrioAp(true, true, 0.0));
        $this->assertFalse(PagoproveedorImputacionApSupport::esPagoSinTrioAp(false, true, -325219869.18));
        $this->assertFalse(PagoproveedorImputacionApSupport::esPagoSinTrioAp(false, false, 0.0));
    }

    public function test_cabecera_anita_sin_contabilidad_sale_del_control(): void
    {
        $this->assertTrue(PagoproveedorImputacionApSupport::esCabeceraAnitaSinContabilidad(
            false,
            false,
            'Importado desde Anita — OPP documento (sin cuenta corriente)',
            null
        ));
        $this->assertTrue(PagoproveedorImputacionApSupport::esCabeceraAnitaSinContabilidad(
            false,
            false,
            'PAGO LOTERIA',
            'Importado desde Anita (OPP sin cuenta corriente)'
        ));
        $this->assertFalse(PagoproveedorImputacionApSupport::esCabeceraAnitaSinContabilidad(
            true,
            false,
            'Importado desde Anita — OPP documento (sin cuenta corriente)',
            null
        ));
        $this->assertFalse(PagoproveedorImputacionApSupport::esCabeceraAnitaSinContabilidad(
            false,
            false,
            'OPP nativa sin marker',
            null
        ));
        $this->assertTrue(PagoproveedorImputacionApSupport::marcaImportAnitaSinCc(
            'Importado desde Anita (OPA sin cuenta corriente)'
        ));
        $this->assertFalse(PagoproveedorImputacionApSupport::marcaImportAnitaSinCc('Importado desde Anita'));
    }

    public function test_asiento_de_subdiario_anita_no_exige_ctamov_ni_cabecera(): void
    {
        $this->assertTrue(PagoproveedorImputacionApSupport::asientoCopiadoDeSubdiario('subdiario'));
        $this->assertTrue(PagoproveedorImputacionApSupport::asientoCopiadoDeSubdiario('subhist'));
        $this->assertTrue(PagoproveedorImputacionApSupport::asientoCopiadoDeSubdiario(
            '',
            '[SUBD] T OPP A 1 125225'
        ));
        $this->assertFalse(PagoproveedorImputacionApSupport::asientoCopiadoDeSubdiario(''));
        $this->assertFalse(PagoproveedorImputacionApSupport::asientoCopiadoDeSubdiario('ctamov'));
        $this->assertFalse(PagoproveedorImputacionApSupport::asientoCopiadoDeSubdiario(null, 'Pago: MARANSI'));

        $eval = PagoproveedorImputacionApSupport::evaluarCuatroPatas(
            -2171122.0,
            -2171122.0,
            -2171122.0,
            0.0,
            true,
            true,
            true,
            false,
            PagoproveedorImputacionApSupport::TOLERANCIA,
            0.0,
            0.0,
            null,
            false
        );

        $this->assertTrue($eval['ok']);
        $this->assertSame([], $eval['alertas']);
    }

    public function test_subdiario_con_cc_distinta_del_asiento_sigue_en_desvio(): void
    {
        $eval = PagoproveedorImputacionApSupport::evaluarCuatroPatas(
            -1000.0,
            -2171122.0,
            -2171122.0,
            0.0,
            true,
            true,
            true,
            false,
            PagoproveedorImputacionApSupport::TOLERANCIA,
            0.0,
            0.0,
            null,
            false
        );

        $this->assertFalse($eval['ok']);
        $this->assertContains('CC ≠ asiento', $eval['alertas']);
        $this->assertNotContains('Sin ctamov Anita', $eval['alertas']);
        $this->assertNotContains('Promov ≠ OP', $eval['alertas']);
    }

    public function test_sin_cc_con_trio_ap_sigue_siendo_desvio(): void
    {
        $eval = PagoproveedorImputacionApSupport::evaluarCuatroPatas(
            0.0,
            -1500.0,
            0.0,
            -1500.0,
            false,
            true,
            false,
            true
        );

        $this->assertFalse($eval['ok']);
        $this->assertContains('Sin CC', $eval['alertas']);
        $this->assertContains('Sin promov Anita', $eval['alertas']);
        $this->assertNotContains('Sin asiento', $eval['alertas']);
        $this->assertNotContains('Sin ctamov Anita', $eval['alertas']);
    }

    public function test_cuenta_interco_homologada_entra_al_trio_del_asiento(): void
    {
        $catalogo = [
            'mn' => [320 => true],
            'me' => [],
            'anticipo' => [],
            'codigo_mn' => [211010001 => true],
            'codigo_me' => [],
            'codigo_anticipo' => [],
        ];
        $movimientos = [
            ['cuentacontable_id' => 1390, 'monto' => 25480017.79, 'moneda_id' => 1, 'cotizacion' => 1, 'fecha' => '2026-12-30'],
        ];

        ComprobanteProveedorImputacionApCuentasSupport::registrarCuentaProveedor(
            $catalogo,
            447,
            216010003,
            false
        );
        $sinHomologar = ComprobanteProveedorImputacionApSupport::imputacionTrio(
            $movimientos,
            $catalogo,
            'OPP interco maestro'
        );
        $this->assertSame(0.0, $sinHomologar['trio']);
        $this->assertSame(
            ComprobanteProveedorImputacionApSupport::CUBETA_MN,
            ComprobanteProveedorImputacionApSupport::clasificarCodigo(216010003, $catalogo)
        );

        ComprobanteProveedorImputacionApCuentasSupport::registrarCuentaProveedor(
            $catalogo,
            1390,
            216010003,
            false
        );
        $homologada = ComprobanteProveedorImputacionApSupport::imputacionTrio(
            $movimientos,
            $catalogo,
            'OPP interco Kandiko'
        );
        $this->assertSame(-25480017.79, $homologada['trio']);
    }
}
