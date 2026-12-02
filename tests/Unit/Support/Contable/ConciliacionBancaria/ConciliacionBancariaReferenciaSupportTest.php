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

    public function test_anulacion_egr_sin_descripcion_de_transferencia_no_cuenta(): void
    {
        $anula = [
            'tipo_comp' => 'EGR',
            'descripcion' => 'ANULA EGR 15267 Honorarios',
        ];

        $this->assertNull(ConciliacionBancariaReferenciaSupport::extraerTransferenciaAnulada($anula));
        $this->assertNull(ConciliacionBancariaReferenciaSupport::extraerReferenciaTransferencia($anula));
    }

    public function test_egr_comun_sin_transferencia_no_es_referencia(): void
    {
        $egr = [
            'tipo_comp' => 'EGR',
            'nro' => '15267',
            'descripcion' => 'Pago servicios',
        ];

        $this->assertNull(ConciliacionBancariaReferenciaSupport::extraerReferenciaTransferencia($egr));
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

    public function test_anulacion_ing_sin_descripcion_de_transferencia_no_cuenta(): void
    {
        $anula = [
            'tipo_comp' => 'ING',
            'descripcion' => 'ANULA ING 54559 Depósito cliente',
        ];

        $this->assertNull(ConciliacionBancariaReferenciaSupport::extraerTransferenciaAnulada($anula));
        $this->assertNull(ConciliacionBancariaReferenciaSupport::extraerReferenciaTransferencia($anula));
    }
}
