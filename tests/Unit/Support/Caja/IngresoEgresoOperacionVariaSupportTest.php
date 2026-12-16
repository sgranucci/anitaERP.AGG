<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Caja;

use App\Models\Caja\Tipotransaccion_Caja;
use App\Support\Caja\IngresoEgresoOperacionVariaSupport;
use PHPUnit\Framework\TestCase;

class IngresoEgresoOperacionVariaSupportTest extends TestCase
{
    public function test_es_opv_por_abreviatura_y_operacion(): void
    {
        $porAbrev = new Tipotransaccion_Caja([
            'abreviatura' => 'OPV',
            'operacion' => 'I',
        ]);
        $porOp = new Tipotransaccion_Caja([
            'abreviatura' => 'XXX',
            'operacion' => 'V',
        ]);
        $otro = new Tipotransaccion_Caja([
            'abreviatura' => 'EGR',
            'operacion' => 'E',
        ]);

        $this->assertTrue(IngresoEgresoOperacionVariaSupport::esOpv($porAbrev));
        $this->assertTrue(IngresoEgresoOperacionVariaSupport::esOpv($porOp));
        $this->assertFalse(IngresoEgresoOperacionVariaSupport::esOpv($otro));
        $this->assertFalse(IngresoEgresoOperacionVariaSupport::esOpv(null));
    }

    public function test_es_opv_desde_data_por_hint(): void
    {
        $this->assertTrue(IngresoEgresoOperacionVariaSupport::esOpvDesdeData([
            'tipo_abreviatura' => 'OPV',
        ]));
        $this->assertTrue(IngresoEgresoOperacionVariaSupport::esOpvDesdeData([
            'tipo_operacion' => 'V',
        ]));
        $this->assertFalse(IngresoEgresoOperacionVariaSupport::esOpvDesdeData([
            'tipo_abreviatura' => 'EGR',
            'tipotransaccion_caja_id' => 0,
        ]));
    }

    public function test_assert_sin_comprobantes_iva_rechaza_lista(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('no admite comprobantes');

        IngresoEgresoOperacionVariaSupport::assertSinComprobantesIva([
            'tipo_abreviatura' => 'OPV',
            'comprobantes_ivacompra_json' => json_encode([
                ['total' => 100],
            ]),
        ]);
    }

    public function test_assert_sin_comprobantes_iva_permite_vacio(): void
    {
        IngresoEgresoOperacionVariaSupport::assertSinComprobantesIva([
            'tipo_abreviatura' => 'OPV',
            'comprobantes_ivacompra_json' => '[]',
        ]);
        IngresoEgresoOperacionVariaSupport::assertSinComprobantesIva([
            'tipo_abreviatura' => 'EGR',
            'comprobantes_ivacompra_json' => json_encode([['total' => 10]]),
        ]);

        $this->assertTrue(true);
    }

    public function test_clave_muestra_es_parametro_sistema(): void
    {
        $this->assertSame('ie_muestra_operacion_varia', IngresoEgresoOperacionVariaSupport::CLAVE_MUESTRA);
    }
}
