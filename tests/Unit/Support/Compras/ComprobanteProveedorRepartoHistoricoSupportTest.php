<?php

namespace Tests\Unit\Support\Compras;

use App\Support\Compras\ComprobanteProveedorRepartoHistoricoSupport;
use PHPUnit\Framework\TestCase;

class ComprobanteProveedorRepartoHistoricoSupportTest extends TestCase
{
    private const REPARTO = [[204, 847000.0], [404, 637000.0], [504, 2027000.0], [704, 407000.0]];

    public function test_avisa_importes_distintos_en_un_solo_centro(): void
    {
        $actual = array_map(static fn (array $r) => [904, $r[1]], self::REPARTO);

        $this->assertSame(
            [504, 204, 404, 704],
            ComprobanteProveedorRepartoHistoricoSupport::centrosEsperados($actual, [self::REPARTO, self::REPARTO])
        );
    }

    public function test_reconoce_las_proporciones_aunque_cambie_el_total(): void
    {
        $this->assertSame([410, 401], ComprobanteProveedorRepartoHistoricoSupport::centrosEsperados(
            [[401, 112400.0], [401, 28100.0]],
            [[[410, 800.0], [401, 200.0]], [[401, 50.0], [410, 200.0]]]
        ));
    }

    public function test_no_avisa_si_ya_esta_repartido(): void
    {
        $this->assertNull(ComprobanteProveedorRepartoHistoricoSupport::centrosEsperados(
            self::REPARTO,
            [self::REPARTO, self::REPARTO]
        ));
    }

    public function test_no_avisa_con_una_sola_coincidencia(): void
    {
        $this->assertNull(ComprobanteProveedorRepartoHistoricoSupport::centrosEsperados(
            [[502, 80.0], [502, 20.0]],
            [[[302, 80.0], [1402, 20.0]]]
        ));
    }

    public function test_no_avisa_un_solo_renglon(): void
    {
        $this->assertNull(ComprobanteProveedorRepartoHistoricoSupport::centrosEsperados(
            [[410, 100.0]],
            array_fill(0, 6, [[410, 80.0], [401, 20.0]])
        ));
    }

    public function test_avisa_otras_proporciones_si_casi_siempre_viene_repartido(): void
    {
        $repartido = [[210, 70.0], [510, 20.0], [410, 10.0]];
        $actual = [[410, 36.0], [410, 24.0], [410, 40.0]];

        $this->assertSame([210, 510, 410], ComprobanteProveedorRepartoHistoricoSupport::centrosEsperados(
            $actual,
            [...array_fill(0, 5, $repartido), [[410, 100.0]]]
        ));
        $this->assertNull(ComprobanteProveedorRepartoHistoricoSupport::centrosEsperados(
            $actual,
            [...array_fill(0, 4, $repartido), [[410, 100.0]], [[410, 100.0]]]
        ));
    }
}
