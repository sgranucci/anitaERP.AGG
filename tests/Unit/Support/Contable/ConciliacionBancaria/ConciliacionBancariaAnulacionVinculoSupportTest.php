<?php

namespace Tests\Unit\Support\Contable\ConciliacionBancaria;

use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaAnulacionVinculoSupport;
use PHPUnit\Framework\TestCase;

class ConciliacionBancariaAnulacionVinculoSupportTest extends TestCase
{
    public function test_par_por_ref_par_anulacion_sin_mirar_texto(): void
    {
        $original = [
            'tipo_comp' => 'OPP',
            'nro' => '69310',
            'descripcion' => 'Deposito loteria bingo 09.12.2026',
            'caja_movimiento_id' => 194115,
            'ref_par_anulacion' => 'CM:194115',
            'es_anulacion_caja' => false,
        ];
        $anula = [
            'tipo_comp' => 'OPP',
            'nro' => '69311',
            'descripcion' => 'ANULA OPP 99999 texto equivocado',
            'caja_movimiento_id' => 194116,
            'ref_par_anulacion' => 'CM:194115',
            'es_anulacion_caja' => true,
        ];

        $this->assertSame('CM:194115', ConciliacionBancariaAnulacionVinculoSupport::extraerReferenciaEstructural($original));
        $this->assertSame('CM:194115', ConciliacionBancariaAnulacionVinculoSupport::extraerReferenciaEstructural($anula));
        $this->assertTrue(ConciliacionBancariaAnulacionVinculoSupport::esAnulacionEstructural($anula));
        $this->assertFalse(ConciliacionBancariaAnulacionVinculoSupport::esAnulacionEstructural($original));
    }

    public function test_deposito_sin_vinculo_no_comparte_ref_con_anula(): void
    {
        $anula = [
            'ref_par_anulacion' => 'CM:194115',
            'es_anulacion_caja' => true,
            'descripcion' => 'ANULA OPP 69310 Deposito loteria bingo 09.12.2026',
        ];
        $corregido = [
            'tipo_comp' => 'OPP',
            'nro' => '69312',
            'descripcion' => 'Deposito loteria bingo 09.10.2026',
            'caja_movimiento_id' => 194118,
            'ref_par_anulacion' => '',
            'es_anulacion_caja' => false,
        ];

        $this->assertSame('CM:194115', ConciliacionBancariaAnulacionVinculoSupport::extraerReferenciaEstructural($anula));
        $this->assertNull(ConciliacionBancariaAnulacionVinculoSupport::extraerReferenciaEstructural($corregido));
    }

    public function test_sin_ref_estructural_devuelve_null_para_fallback_texto(): void
    {
        $mov = [
            'tipo_comp' => 'OPP',
            'nro' => '126282',
            'descripcion' => 'ANULA OPP 126282 Pago: METROGAS',
        ];

        $this->assertNull(ConciliacionBancariaAnulacionVinculoSupport::extraerReferenciaEstructural($mov));
        $this->assertFalse(ConciliacionBancariaAnulacionVinculoSupport::esAnulacionEstructural($mov));
    }

    public function test_caja_movimiento_id_desde_asiento_fks(): void
    {
        $mov = [
            'asiento_id' => 181605,
            'asiento_fks' => ['caja_movimiento_id' => 194116],
        ];

        $this->assertSame(194116, ConciliacionBancariaAnulacionVinculoSupport::cajaMovimientoId($mov));
    }

    public function test_ref_pago_estructural(): void
    {
        $anula = [
            'ref_par_anulacion' => 'PP:500',
            'es_anulacion_pago' => true,
        ];

        $this->assertSame('PP:500', ConciliacionBancariaAnulacionVinculoSupport::extraerReferenciaEstructural($anula));
        $this->assertTrue(ConciliacionBancariaAnulacionVinculoSupport::esAnulacionEstructural($anula));
    }
}
