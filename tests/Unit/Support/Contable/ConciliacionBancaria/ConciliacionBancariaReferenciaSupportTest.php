<?php

namespace Tests\Unit\Support\Contable\ConciliacionBancaria;

use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaReferenciaSupport;
use PHPUnit\Framework\TestCase;

class ConciliacionBancariaReferenciaSupportTest extends TestCase
{
    public function test_anulacion_egr_de_transferencia_apunta_al_egr_anulado(): void
    {
        $anula = [
            'tipo_comp' => 'EGR',
            'nro_asiento_fmt' => '371264',
            'descripcion' => 'ANULA EGR 15267 Trf bsa a rsa',
        ];

        $this->assertSame('15267', ConciliacionBancariaReferenciaSupport::extraerTransferenciaAnulada($anula));
        $this->assertSame('15267', ConciliacionBancariaReferenciaSupport::extraerReferenciaTransferencia($anula));
    }

    public function test_egr_original_de_transferencia_usa_su_nro(): void
    {
        $original = [
            'tipo_comp' => 'EGR',
            'nro' => '15267',
            'nro_asiento_fmt' => '371037',
            'descripcion' => 'Trf bsa a rsa',
        ];

        $this->assertNull(ConciliacionBancariaReferenciaSupport::extraerTransferenciaAnulada($original));
        $this->assertSame('15267', ConciliacionBancariaReferenciaSupport::extraerReferenciaTransferencia($original));
    }

    public function test_anulacion_egr_sin_descripcion_de_transferencia_no_cuenta_como_tra(): void
    {
        $anula = [
            'tipo_comp' => 'EGR',
            'descripcion' => 'ANULA EGR 15267 Honorarios',
        ];

        $this->assertNull(ConciliacionBancariaReferenciaSupport::extraerTransferenciaAnulada($anula));
        $this->assertNull(ConciliacionBancariaReferenciaSupport::extraerReferenciaTransferencia($anula));
        $this->assertSame('15267', ConciliacionBancariaReferenciaSupport::extraerEgresoIngresoAnulado($anula));
        $this->assertSame('15267', ConciliacionBancariaReferenciaSupport::extraerReferenciaEgresoIngreso($anula));
    }

    public function test_egr_comun_sin_transferencia_no_es_referencia_de_tra(): void
    {
        $egr = [
            'tipo_comp' => 'EGR',
            'nro' => '15267',
            'descripcion' => 'Pago servicios',
        ];

        $this->assertNull(ConciliacionBancariaReferenciaSupport::extraerReferenciaTransferencia($egr));
        $this->assertSame('15267', ConciliacionBancariaReferenciaSupport::extraerReferenciaEgresoIngreso($egr));
    }

    public function test_egr_comision_y_anula_egr_comparten_referencia(): void
    {
        $original = [
            'tipo_comp' => 'EGR',
            'nro' => '10317',
            'nro_asiento_fmt' => '239868',
            'descripcion' => 'comision',
        ];
        $anula = [
            'tipo_comp' => 'EGR',
            'nro' => '10318',
            'nro_asiento_fmt' => '239869',
            'descripcion' => 'ANULA EGR 10317 comision',
        ];

        $this->assertNull(ConciliacionBancariaReferenciaSupport::extraerReferenciaTransferencia($original));
        $this->assertSame('10317', ConciliacionBancariaReferenciaSupport::extraerReferenciaEgresoIngreso($original));
        $this->assertSame('10317', ConciliacionBancariaReferenciaSupport::extraerReferenciaEgresoIngreso($anula));
    }

    public function test_tra_sigue_igual(): void
    {
        $tra = [
            'tipo_comp' => 'TRA',
            'nro' => '0004079',
            'descripcion' => 'Trf bsa a rsa',
        ];
        $anulaTra = [
            'tipo_comp' => 'TRA',
            'descripcion' => 'ANULA TRA 4079 Trf bsa a rsa',
        ];

        $this->assertSame('4079', ConciliacionBancariaReferenciaSupport::extraerReferenciaTransferencia($tra));
        $this->assertSame('4079', ConciliacionBancariaReferenciaSupport::extraerReferenciaTransferencia($anulaTra));
    }

    public function test_anulacion_ing_de_transferencia_apunta_al_ing_anulado(): void
    {
        $anula = [
            'tipo_comp' => 'ING',
            'nro' => '54578',
            'nro_asiento_fmt' => '239618',
            'descripcion' => 'ANULA ING 54559 Trf bsa a rsa',
        ];

        $this->assertSame('54559', ConciliacionBancariaReferenciaSupport::extraerTransferenciaAnulada($anula));
        $this->assertSame('54559', ConciliacionBancariaReferenciaSupport::extraerReferenciaTransferencia($anula));
    }

    public function test_ing_original_de_transferencia_usa_su_nro(): void
    {
        $original = [
            'tipo_comp' => 'ING',
            'nro' => '54559',
            'nro_asiento_fmt' => '239453',
            'descripcion' => 'Trf bsa a rsa',
        ];

        $this->assertNull(ConciliacionBancariaReferenciaSupport::extraerTransferenciaAnulada($original));
        $this->assertSame('54559', ConciliacionBancariaReferenciaSupport::extraerReferenciaTransferencia($original));
    }

    public function test_anulacion_ing_sin_descripcion_de_transferencia_no_cuenta_como_tra(): void
    {
        $anula = [
            'tipo_comp' => 'ING',
            'descripcion' => 'ANULA ING 54559 Depósito cliente',
        ];

        $this->assertNull(ConciliacionBancariaReferenciaSupport::extraerTransferenciaAnulada($anula));
        $this->assertNull(ConciliacionBancariaReferenciaSupport::extraerReferenciaTransferencia($anula));
        $this->assertSame('54559', ConciliacionBancariaReferenciaSupport::extraerEgresoIngresoAnulado($anula));
        $this->assertSame('54559', ConciliacionBancariaReferenciaSupport::extraerReferenciaEgresoIngreso($anula));
    }

    public function test_canje_extrae_cheque_propio(): void
    {
        $canje = [
            'tipo_comp' => 'CAN',
            'nro' => '371509',
            'descripcion' => 'Canje: ch. propio N° 82048538 BANCO MACRO S.A. $1.168.315,50 a ENERGY SAVER S.A',
        ];

        $this->assertTrue(ConciliacionBancariaReferenciaSupport::esCanjeChequeContable($canje));
        $this->assertNull(ConciliacionBancariaReferenciaSupport::extraerChequeContable($canje));
        $this->assertSame('82048538', ConciliacionBancariaReferenciaSupport::extraerChequeCanjeContable($canje));
        $this->assertNull(ConciliacionBancariaReferenciaSupport::extraerChequeCanjeVigenteContable($canje));
        $this->assertSame('82048538', ConciliacionBancariaReferenciaSupport::extraerChequeParaAnulacion($canje));
        $this->assertSame('82048538', ConciliacionBancariaReferenciaSupport::extraerChequeContableParaBanco($canje));

        $anula = [
            'tipo_comp' => 'CAN',
            'descripcion' => 'Canje: anula ch. propio N° 82020303',
        ];
        $transferencia = [
            'tipo_comp' => 'CAN',
            'descripcion' => 'Canje: transferencia reemplazo de ch. propio N° 82020303',
        ];
        $this->assertSame('82020303', ConciliacionBancariaReferenciaSupport::extraerChequeCanjeContable($anula));
        $this->assertSame('82020303', ConciliacionBancariaReferenciaSupport::extraerChequeCanjeContable($transferencia));
        $this->assertNull(ConciliacionBancariaReferenciaSupport::extraerChequeCanjeVigenteContable($transferencia));
    }

    public function test_canje_con_vigente_en_texto_prioriza_nuevo_para_banco(): void
    {
        $canje = [
            'tipo_comp' => 'CAN',
            'nro' => '371509',
            'descripcion' => 'Canje: ch. propio N° 82048538 BANCO MACRO S.A. $1.168.315,50 a ENERGY SAVER S.A reemplazado por Ch N° 82048654',
        ];

        $this->assertSame('82048538', ConciliacionBancariaReferenciaSupport::extraerChequeCanjeContable($canje));
        $this->assertSame('82048654', ConciliacionBancariaReferenciaSupport::extraerChequeCanjeVigenteContable($canje));
        $this->assertSame('82048654', ConciliacionBancariaReferenciaSupport::extraerChequeContableParaBanco($canje));

        $reemplazo = [
            'tipo_comp' => 'CAN',
            'descripcion' => 'Canje: ch. propio N° 82048538 reemplazado por Ch N° 82048654',
        ];
        $this->assertSame('82048538', ConciliacionBancariaReferenciaSupport::extraerChequeCanjeContable($reemplazo));
        $this->assertSame('82048654', ConciliacionBancariaReferenciaSupport::extraerChequeCanjeVigenteContable($reemplazo));
        $this->assertSame('82048654', ConciliacionBancariaReferenciaSupport::extraerChequeContableParaBanco($reemplazo));
    }

    public function test_cheque_vigente_post_canje_prioriza_numero_nuevo(): void
    {
        $opp = [
            'tipo_comp' => 'OPP',
            'descripcion' => 'OPP 370494 ENERGY SAVER S Ch: 82048538',
            'cheque_vigente' => '82048654',
        ];
        $banco = [
            'voucher_number' => '82048654',
            'code_description_ib' => 'CH DEP 48 82048654 CHEQUE P/CAMARA',
        ];

        $this->assertSame('82048654', ConciliacionBancariaReferenciaSupport::extraerChequeContableParaBanco($opp));
        $this->assertTrue(ConciliacionBancariaReferenciaSupport::coincideCheque($opp, $banco));
        $this->assertFalse(ConciliacionBancariaReferenciaSupport::chequeNoCoincideConBanco($opp, $banco));
    }

    public function test_cheques_distintos_sin_canje_no_coinciden_por_importe(): void
    {
        $opp = [
            'tipo_comp' => 'OPP',
            'descripcion' => 'OPP Ch: 11111111',
        ];
        $banco = [
            'voucher_number' => '22222222',
            'code_description_ib' => 'CH DEP 48 22222222 CHEQUE P/CAMARA',
        ];

        $this->assertFalse(ConciliacionBancariaReferenciaSupport::coincideCheque($opp, $banco));
        $this->assertTrue(ConciliacionBancariaReferenciaSupport::chequeNoCoincideConBanco($opp, $banco));
    }

    public function test_canje_extrae_cheque_terceros(): void
    {
        $canje = [
            'tipo_comp' => 'IEV',
            'descripcion' => 'Canje: ch. terceros N° 70507390 BANCO GALICIA $100,00 a PROVEEDOR SA',
        ];

        $this->assertTrue(ConciliacionBancariaReferenciaSupport::esCanjeChequeContable($canje));
        $this->assertSame('70507390', ConciliacionBancariaReferenciaSupport::extraerChequeCanjeContable($canje));
    }

    public function test_texto_sin_canje_no_toma_ch_propio_como_cheque_de_anulacion(): void
    {
        $mov = [
            'tipo_comp' => 'EGR',
            'descripcion' => 'Pago ch. propio N° 82048538 varios',
        ];

        $this->assertFalse(ConciliacionBancariaReferenciaSupport::esCanjeChequeContable($mov));
        $this->assertNull(ConciliacionBancariaReferenciaSupport::extraerChequeCanjeContable($mov));
        $this->assertNull(ConciliacionBancariaReferenciaSupport::extraerChequeParaAnulacion($mov));
    }

    public function test_opp_y_anula_opp_sin_cheque_comparten_referencia_de_orden(): void
    {
        $original = [
            'tipo_comp' => 'OPP',
            'nro' => '371342',
            'descripcion' => 'Pago: METROGAS S.A. #126282',
        ];
        $anula = [
            'tipo_comp' => 'OPP',
            'nro' => '371343',
            'descripcion' => 'ANULA OPP 126282 Pago: METROGAS S.A. #126282',
        ];

        $this->assertNull(ConciliacionBancariaReferenciaSupport::extraerChequeParaAnulacion($original));
        $this->assertNull(ConciliacionBancariaReferenciaSupport::extraerReferenciaTransferencia($original));
        $this->assertSame('126282', ConciliacionBancariaReferenciaSupport::extraerReferenciaOrdenPago($original));
        $this->assertSame('126282', ConciliacionBancariaReferenciaSupport::extraerOrdenPagoAnulada($anula));
        $this->assertSame('126282', ConciliacionBancariaReferenciaSupport::extraerReferenciaOrdenPago($anula));
    }

    public function test_egr_comun_con_numeral_no_es_referencia_de_orden_pago(): void
    {
        $egr = [
            'tipo_comp' => 'EGR',
            'descripcion' => 'Pago servicios #126282',
        ];

        $this->assertNull(ConciliacionBancariaReferenciaSupport::extraerReferenciaOrdenPago($egr));
    }

    public function test_opp_sin_numeral_usa_nro_anita_para_cruzar_con_anula(): void
    {
        $original = [
            'tipo_comp' => 'OPP',
            'nro' => '69192',
            'nro_asiento_fmt' => '239632',
            'descripcion' => 'Orden de pago BANCO MACRO S.A.',
        ];
        $anula = [
            'tipo_comp' => 'OPP',
            'nro' => '69193',
            'nro_asiento_fmt' => '239633',
            'descripcion' => 'ANULA OPP 69192 Orden de pago BANCO MACRO S.A.',
        ];

        $this->assertNull(ConciliacionBancariaReferenciaSupport::extraerOrdenPagoContable($original));
        $this->assertSame('69192', ConciliacionBancariaReferenciaSupport::extraerReferenciaOrdenPago($original));
        $this->assertSame('69192', ConciliacionBancariaReferenciaSupport::extraerReferenciaOrdenPago($anula));
    }

    public function test_opp_orden_de_pago_nro_en_descripcion(): void
    {
        $original = [
            'tipo_comp' => 'OPP',
            'nro' => '0',
            'descripcion' => 'Orden de pago Nro. 125457',
        ];

        $this->assertSame('125457', ConciliacionBancariaReferenciaSupport::extraerOrdenPagoContable($original));
        $this->assertSame('125457', ConciliacionBancariaReferenciaSupport::extraerReferenciaOrdenPago($original));
    }

    public function test_iev_reemplazo_echeq_reconoce_prefijo_y_pata(): void
    {
        $debe = [
            'tipo_comp' => 'IEV',
            'descripcion' => 'REEMPLAZO DE ECHEQ NRO 7580341',
            'debe' => 21100.01,
            'haber' => 0,
        ];
        $haber = [
            'tipo_comp' => 'IEV',
            'descripcion' => 'REEMPLAZO DE ECHEQ NRO 7580341',
            'debe' => 0,
            'haber' => 21100.01,
        ];

        $this->assertSame('7580341', \App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaReemplazoEcheqSupport::prefijoDesdeDescripcion($debe));
        $this->assertTrue(\App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaReemplazoEcheqSupport::esPataAnulacion($debe));
        $this->assertTrue(\App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaReemplazoEcheqSupport::esPataVigente($haber));
        $this->assertFalse(\App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaReferenciaSupport::esCanjeChequeContable($debe));
    }
}
