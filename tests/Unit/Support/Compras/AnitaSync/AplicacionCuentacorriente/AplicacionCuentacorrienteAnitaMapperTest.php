<?php

namespace Tests\Unit\Support\Compras\AnitaSync\AplicacionCuentacorriente;

use App\Support\Compras\AnitaSync\AplicacionCuentacorriente\AplicacionCuentacorrienteAnitaLadoSupport;
use App\Support\Compras\AnitaSync\AplicacionCuentacorriente\AplmovpAnitaMapper;
use App\Support\Compras\AnitaSync\AplicacionCuentacorriente\PromovPagadoAnitaMapper;
use PHPUnit\Framework\TestCase;

class AplicacionCuentacorrienteAnitaMapperTest extends TestCase
{
    public function test_t_pagado_es_el_absoluto_de_la_suma_de_aplicaciones(): void
    {
        $this->assertSame(9055.89, AplicacionCuentacorrienteAnitaLadoSupport::tPagadoDesdeSumaAplicaciones(-9055.89));
        $this->assertSame(100.0, AplicacionCuentacorrienteAnitaLadoSupport::tPagadoDesdeSumaAplicaciones(100));
        $this->assertSame(0.0, AplicacionCuentacorrienteAnitaLadoSupport::tPagadoDesdeSumaAplicaciones(0));
    }

    public function test_t_pagado_desde_filas_aplmovp(): void
    {
        $filas = [
            ['aplvp_monto' => '2536426.2', 'aplvp_fecha' => '20260903', 'aplvp_tipo_cob' => 'OPP'],
            ['aplvp_monto' => '160373.4', 'aplvp_fecha' => '20260923', 'aplvp_tipo_cob' => 'NCB'],
        ];
        $this->assertSame(
            2696799.6,
            AplicacionCuentacorrienteAnitaLadoSupport::tPagadoDesdeFilasAplmovp($filas)
        );
        $this->assertSame(
            '20260923',
            AplicacionCuentacorrienteAnitaLadoSupport::fechaPagoYmdDesdeFilasAplmovp($filas)
        );
        $this->assertSame(0.0, AplicacionCuentacorrienteAnitaLadoSupport::tPagadoDesdeFilasAplmovp([]));
        $this->assertSame('0', AplicacionCuentacorrienteAnitaLadoSupport::fechaPagoYmdDesdeFilasAplmovp([]));

        // AOP anula OPP previa (caso DUPLA).
        $conAop = [
            ['aplvp_monto' => '1144492.17', 'aplvp_fecha' => '20260917', 'aplvp_tipo_cob' => 'OPP'],
            ['aplvp_monto' => '1130054.94', 'aplvp_fecha' => '20260918', 'aplvp_tipo_cob' => 'OPP'],
            ['aplvp_monto' => '14437.23', 'aplvp_fecha' => '20260921', 'aplvp_tipo_cob' => 'OPP'],
            ['aplvp_monto' => '1144492.17', 'aplvp_fecha' => '20260921', 'aplvp_tipo_cob' => 'AOP'],
        ];
        $this->assertSame(
            1144492.17,
            AplicacionCuentacorrienteAnitaLadoSupport::tPagadoDesdeFilasAplmovp($conAop)
        );
    }

    public function test_where_documento_aplmovp_cubre_deuda_y_credito(): void
    {
        $lado = AplicacionCuentacorrienteAnitaLadoSupport::armar('1831', 'FAC', 'A', 4, 31, 117763, 1);
        $where = AplmovpAnitaMapper::whereDocumento($lado);
        $this->assertStringContainsString("aplvp_proveedor = '001831'", $where);
        $this->assertStringContainsString("aplvp_tipo = 'FAC'", $where);
        $this->assertStringContainsString("aplvp_nro = '31'", $where);
        $this->assertStringContainsString("aplvp_nro_cuota = '1'", $where);
        $this->assertStringContainsString("aplvp_tipo_cob = 'FAC'", $where);
        $this->assertStringContainsString("aplvp_nro_cob = '31'", $where);
    }

    public function test_aplmovp_inserta_deuda_cuota_y_referencia_del_credito(): void
    {
        $deuda = AplicacionCuentacorrienteAnitaLadoSupport::armar('3593', 'FNB', 'A', 7, 857, 427700, 1, 1, '2', 1515);
        $credito = AplicacionCuentacorrienteAnitaLadoSupport::armar('3593', 'OPA', 'A', 1, 124102);

        $valores = AplmovpAnitaMapper::valoresInsert($deuda, $credito, '20260820', 9055.89);
        $this->assertStringContainsString("'003593'", $valores);
        $this->assertStringContainsString("'FNB'", $valores);
        $this->assertStringContainsString("'857'", $valores);
        $this->assertStringContainsString("'1'", $valores);
        $this->assertStringContainsString("'20260820'", $valores);
        $this->assertStringContainsString("'9055.8900'", $valores);
        $this->assertStringContainsString("'OPA'", $valores);
        $this->assertStringContainsString("'124102'", $valores);
        $this->assertStringContainsString("'427700'", $valores);
        $this->assertStringContainsString("'2'", $valores);
        $this->assertStringContainsString("'1515.0000'", $valores);

        $update = AplmovpAnitaMapper::valoresUpdate($deuda, $credito);
        $this->assertStringContainsString("aplvp_nro_cuota = '1'", $update);
        $this->assertStringContainsString("aplvp_ref_tipo = 'OPA'", $update);
        $this->assertStringContainsString("aplvp_ref_letra = 'A'", $update);
        $this->assertStringContainsString("aplvp_ref_sucursal = '1'", $update);
        $this->assertStringContainsString("aplvp_ref_nro = '124102'", $update);
        $this->assertStringContainsString("aplvp_nro_interno = '427700'", $update);
        $this->assertStringContainsString("aplvp_ref_interno = '0'", $update);
        $this->assertStringContainsString("aplvp_cod_mon = '2'", $update);
        $this->assertStringContainsString("aplvp_cotizacion = '1515.0000'", $update);

        $where = AplmovpAnitaMapper::whereFila($deuda, $credito, '20260820', 9055.89);
        $this->assertStringContainsString("aplvp_tipo = 'FNB'", $where);
        $this->assertStringContainsString("aplvp_tipo_cob = 'OPA'", $where);
        $this->assertStringContainsString("aplvp_nro = '857'", $where);
        $this->assertStringContainsString("aplvp_nro_cob = '124102'", $where);
    }

    public function test_aplmovp_nc_repite_la_nc_en_referencia_e_interno(): void
    {
        $deuda = AplicacionCuentacorrienteAnitaLadoSupport::armar('3593', 'FNS', 'A', 7, 789, 111, 1);
        $credito = AplicacionCuentacorrienteAnitaLadoSupport::armar('3593', 'NCL', 'A', 7, 94, 222, 1);

        $update = AplmovpAnitaMapper::valoresUpdate($deuda, $credito);
        $this->assertStringContainsString("aplvp_tipo_cob = 'NCL'", $update);
        $this->assertStringContainsString("aplvp_nro_cob = '94'", $update);
        $this->assertStringContainsString("aplvp_ref_tipo = 'NCL'", $update);
        $this->assertStringContainsString("aplvp_ref_nro = '94'", $update);
        $this->assertStringContainsString("aplvp_nro_interno = '111'", $update);
        $this->assertStringContainsString("aplvp_ref_interno = '222'", $update);
    }

    public function test_promov_update_graba_pagado_y_referencia(): void
    {
        $deuda = AplicacionCuentacorrienteAnitaLadoSupport::armar('3593', 'FNB', 'A', 7, 857, 427704, 1);
        $credito = AplicacionCuentacorrienteAnitaLadoSupport::armar('3593', 'OPA', 'A', 1, 124102);

        $where = PromovPagadoAnitaMapper::whereCuota($deuda);
        $this->assertStringContainsString("prov_tipo = 'FNB'", $where);
        $this->assertStringContainsString("prov_nro = '857'", $where);
        $this->assertStringContainsString("prov_nro_interno = '427704'", $where);
        $this->assertStringContainsString("prov_nro_cuota = '1'", $where);

        $valores = PromovPagadoAnitaMapper::valoresUpdate(9055.89, '20260820', $credito);
        $this->assertStringContainsString("prov_t_pagado = '9055.8900'", $valores);
        $this->assertStringContainsString("prov_fecha_pago = '20260820'", $valores);
        $this->assertStringContainsString("prov_ref_tipo = 'OPA'", $valores);
        $this->assertStringContainsString("prov_ref_nro = '124102'", $valores);
    }

    public function test_promov_sin_pagado_limpia_referencia(): void
    {
        $valores = PromovPagadoAnitaMapper::valoresUpdate(0, '20260820', null);
        $this->assertStringContainsString("prov_t_pagado = '0'", $valores);
        $this->assertStringContainsString("prov_fecha_pago = '0'", $valores);
        $this->assertStringContainsString("prov_ref_nro = '0'", $valores);
    }

    public function test_promov_cabecera_op_usa_monto_moneda_y_cotizacion_del_pago(): void
    {
        $valores = \App\Support\Compras\AnitaSync\AplicacionCuentacorriente\PromovPagoAnitaMapper::valoresUpdateCabecera(
            146912851.56,
            '1',
            1530
        );
        $this->assertStringContainsString("prov_monto = '146912851.5600'", $valores);
        $this->assertStringContainsString("prov_cod_mon = '1'", $valores);
        $this->assertStringContainsString("prov_cotizacion = '1530.0000'", $valores);
        $this->assertStringContainsString("prov_t_pagado = '0'", $valores);
        $this->assertStringContainsString("prov_ref_nro = '0'", $valores);
    }

    public function test_cabecera_op_en_pesos_no_hereda_moneda_dolar_de_la_cc(): void
    {
        $lado = AplicacionCuentacorrienteAnitaLadoSupport::armar('4217', 'OPP', ' ', 2, 57815, 0, 0, 2, '2', 1535);
        $pago = new \App\Models\Compras\Pagoproveedor;
        $pago->moneda_id = 1;
        $pago->cotizacion = 1535;
        $moneda = new \App\Models\Configuracion\Moneda;
        $moneda->id = 1;
        $moneda->codigo = '1';
        $pago->setRelation('monedas', $moneda);

        $alineado = AplicacionCuentacorrienteAnitaLadoSupport::alinearMonedaDesdePago($lado, $pago);

        $this->assertSame('1', $alineado['cod_mon']);
        $this->assertSame(1535.0, $alineado['cotizacion']);
    }

    public function test_aplicacion_propia_de_opa_queda_en_cuota_cero_con_apa(): void
    {
        $opa = AplicacionCuentacorrienteAnitaLadoSupport::armar('3593', 'OPA', 'A', 1, 124102, 0, 0, 1, '2', 1515);
        $valores = AplmovpAnitaMapper::valoresInsertPropia($opa, 'APA', 0, 1401, '20260820', 9055.89);
        $this->assertStringContainsString("'OPA'", $valores);
        $this->assertStringContainsString("'0'", $valores);
        $this->assertStringContainsString("'APA'", $valores);
        $this->assertStringContainsString("'1401'", $valores);
        $this->assertStringContainsString("'9055.8900'", $valores);

        $where = AplmovpAnitaMapper::whereDocumento($opa);
        $this->assertStringContainsString("aplvp_nro_cuota = '0'", $where);
    }

    public function test_opa_aplicada_por_opp_conserva_cuota_cero(): void
    {
        $opa = AplicacionCuentacorrienteAnitaLadoSupport::armar('2221', 'OPA', 'A', 0, 6779, 0, 0);
        $opp = AplicacionCuentacorrienteAnitaLadoSupport::armar('2221', 'OPP', 'A', 0, 219900, 0, 0);
        $this->assertSame(0, AplmovpAnitaMapper::nroCuota($opa));

        $valores = AplmovpAnitaMapper::valoresInsert($opa, $opp, '20261112', 5760000.0);
        // proveedor, tipo, letra, sucursal, nro, nro_cuota=0
        $this->assertMatchesRegularExpression("/'OPA',\s*'A',\s*'0',\s*'6779',\s*'0'/", $valores);

        $update = AplmovpAnitaMapper::valoresUpdate($opa, $opp);
        $this->assertStringContainsString("aplvp_nro_cuota = '0'", $update);
    }

    public function test_aplicacion_propia_de_nota_referencia_anc(): void
    {
        $nota = AplicacionCuentacorrienteAnitaLadoSupport::armar('3593', 'CNB', 'A', 7, 94, 426854, 1, 1, '2', 1510);
        $valores = AplmovpAnitaMapper::valoresInsertPropia($nota, 'ANC', 7, 94, '20260820', 10786.16);
        $this->assertStringContainsString("'CNB'", $valores);
        $this->assertStringContainsString("'ANC'", $valores);
        $this->assertStringContainsString("'426854'", $valores);
        $this->assertStringContainsString("'10786.1600'", $valores);
    }

    public function test_t_pagado_de_anticipo_no_suma_la_factura(): void
    {
        $filas = [
            ['aplvp_tipo' => 'FNB', 'aplvp_tipo_cob' => 'OPA', 'aplvp_monto' => '9055.89', 'aplvp_fecha' => '20260820'],
            ['aplvp_tipo' => 'OPA', 'aplvp_tipo_cob' => 'OPA', 'aplvp_monto' => '9055.89', 'aplvp_fecha' => '20260820'],
        ];
        $elegidas = AplicacionCuentacorrienteAnitaLadoSupport::filasParaTPagado($filas, 'OPA');
        $this->assertCount(1, $elegidas);
        $this->assertSame('OPA', $elegidas[0]['aplvp_tipo']);
        $this->assertSame(9055.89, AplicacionCuentacorrienteAnitaLadoSupport::tPagadoDesdeFilasAplmovp($elegidas));

        $soloFactura = AplicacionCuentacorrienteAnitaLadoSupport::filasParaTPagado([$filas[0]], 'OPA');
        $this->assertSame('FNB', $soloFactura[0]['aplvp_tipo']);
    }

    public function test_promov_opa_sin_interno_no_filtra_nro_interno(): void
    {
        $opa = AplicacionCuentacorrienteAnitaLadoSupport::armar('3593', 'OPA', 'A', 1, 124102);
        $where = PromovPagadoAnitaMapper::whereCuota($opa);
        $this->assertStringContainsString("prov_tipo = 'OPA'", $where);
        $this->assertStringContainsString("prov_nro = '124102'", $where);
        $this->assertStringNotContainsString('prov_nro_interno', $where);
    }

    public function test_cabeceras_promov_del_comprobante_no_atan_el_proveedor(): void
    {
        $where = PromovPagadoAnitaMapper::whereCabecerasComprobante('OPA', 1, 77768);
        $this->assertStringContainsString("prov_tipo = 'OPA'", $where);
        $this->assertStringContainsString("prov_sucursal = '1'", $where);
        $this->assertStringContainsString("prov_nro = '77768'", $where);
        $this->assertStringNotContainsString('prov_proveedor', $where);
        $this->assertStringNotContainsString('prov_empresa', $where);

        $conEmpresa = PromovPagadoAnitaMapper::whereCabecerasComprobante('OPP', 2, 100, 2);
        $this->assertStringContainsString('prov_empresa = 2', $conEmpresa);
    }

    public function test_aplmovp_de_otro_proveedor_filtra_el_credito_de_la_op(): void
    {
        $opa = AplicacionCuentacorrienteAnitaLadoSupport::armar('1665', 'OPA', ' ', 1, 77768);
        $where = AplmovpAnitaMapper::whereCreditoDeOtroProveedor($opa);
        $this->assertStringContainsString("aplvp_tipo_cob = 'OPA'", $where);
        $this->assertStringContainsString("aplvp_nro_cob = '77768'", $where);
        $this->assertStringContainsString("aplvp_proveedor <> '001665'", $where);
    }
}
