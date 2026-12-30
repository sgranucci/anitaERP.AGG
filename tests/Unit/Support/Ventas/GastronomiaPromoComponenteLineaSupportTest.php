<?php

namespace Tests\Unit\Support\Ventas;

use App\Support\Ventas\GastronomiaPromoComponenteLineaSupport;
use PHPUnit\Framework\TestCase;

/**
 * Test puro (sin BD). Un renglón a $0 después de un ítem con precio es componente de promo.
 */
class GastronomiaPromoComponenteLineaSupportTest extends TestCase
{
    public function test_componentes_a_cero_despues_de_la_promo(): void
    {
        $ids = GastronomiaPromoComponenteLineaSupport::idsComponentes([
            (object) ['id' => 1, 'venta_id' => 10, 'numeroitem' => 1, 'precio' => 5800],
            (object) ['id' => 2, 'venta_id' => 10, 'numeroitem' => 2, 'precio' => 0],
            (object) ['id' => 3, 'venta_id' => 10, 'numeroitem' => 3, 'precio' => 0],
        ]);

        self::assertSame([2 => true, 3 => true], $ids);
    }

    public function test_invitacion_suelta_a_cero_no_es_componente(): void
    {
        $ids = GastronomiaPromoComponenteLineaSupport::idsComponentes([
            (object) ['id' => 8, 'venta_id' => 20, 'numeroitem' => 1, 'precio' => 0],
        ]);

        self::assertSame([], $ids);
    }

    public function test_cada_comprobante_reinicia_el_padre(): void
    {
        $ids = GastronomiaPromoComponenteLineaSupport::idsComponentes([
            (object) ['id' => 1, 'venta_id' => 10, 'numeroitem' => 1, 'precio' => 5800],
            (object) ['id' => 2, 'venta_id' => 10, 'numeroitem' => 2, 'precio' => 0],
            (object) ['id' => 3, 'venta_id' => 11, 'numeroitem' => 1, 'precio' => 0],
            (object) ['id' => 4, 'venta_id' => 11, 'numeroitem' => 2, 'precio' => 2500],
        ]);

        self::assertSame([2 => true], $ids);
    }
}
