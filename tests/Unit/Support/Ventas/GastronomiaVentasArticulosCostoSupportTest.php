<?php

namespace Tests\Unit\Support\Ventas;

use App\Support\Ventas\GastronomiaVentasArticulosCostoSupport;
use PHPUnit\Framework\TestCase;

/**
 * Test puro (sin BD). Descuento parcial: la parte externa del costo sale de la venta interna.
 */
class GastronomiaVentasArticulosCostoSupportTest extends TestCase
{
    public function test_sin_descuento_parcial_el_costo_no_cambia(): void
    {
        // 3 invitaciones + 2 staff, costo 1000
        self::assertSame(5000.0, GastronomiaVentasArticulosCostoSupport::ventaInternaCosto(3, 2, 0, 1000));
        self::assertSame(4000.0, GastronomiaVentasArticulosCostoSupport::ventaExternaCosto(4, 0, 1000));
    }

    public function test_comedor_20_por_ciento_pasa_80_por_ciento_a_externa(): void
    {
        // 10 porciones de staff con comedor 20%: 2 internas, 8 externas, costo 1000
        $externaParcial = 8.0;

        self::assertSame(2000.0, GastronomiaVentasArticulosCostoSupport::ventaInternaCosto(0, 10, $externaParcial, 1000));
        self::assertSame(8000.0, GastronomiaVentasArticulosCostoSupport::ventaExternaCosto(0, $externaParcial, 1000));
    }

    public function test_el_total_de_costo_se_conserva(): void
    {
        $costo = 2214.97;
        $interna = GastronomiaVentasArticulosCostoSupport::ventaInternaCosto(2, 5, 3.6, $costo);
        $externa = GastronomiaVentasArticulosCostoSupport::ventaExternaCosto(1, 3.6, $costo);

        self::assertEqualsWithDelta(8 * $costo, $interna + $externa, 0.02);
    }

    public function test_nota_de_credito_parcial_resta_de_ambos_lados(): void
    {
        // Devolución de 1 unidad con comedor 20%: el signo negativo llega en cantExternaParcial
        // y la cantidad interna también viene negativa, así que el total queda neto.
        $interna = GastronomiaVentasArticulosCostoSupport::ventaInternaCosto(0, -1, -0.8, 1000);
        $externa = GastronomiaVentasArticulosCostoSupport::ventaExternaCosto(0, -0.8, 1000);

        self::assertSame(-200.0, $interna);
        self::assertSame(-800.0, $externa);
    }
}
