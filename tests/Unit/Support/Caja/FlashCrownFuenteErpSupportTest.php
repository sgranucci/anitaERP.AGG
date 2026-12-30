<?php

namespace Tests\Unit\Support\Caja;

use App\Support\Caja\Flash\FlashCrownFuenteErpSupport;
use Tests\TestCase;

class FlashCrownFuenteErpSupportTest extends TestCase
{
    public function test_antes_del_corte_puede_leer_anita(): void
    {
        self::assertTrue(FlashCrownFuenteErpSupport::leeAnita('2026-12-31'));
        self::assertFalse(FlashCrownFuenteErpSupport::soloErp('2026-12-31'));
    }

    public function test_desde_el_corte_solo_erp(): void
    {
        self::assertTrue(FlashCrownFuenteErpSupport::soloErp('2027-01-01'));
        self::assertFalse(FlashCrownFuenteErpSupport::leeAnita('2027-01-01'));
        self::assertTrue(FlashCrownFuenteErpSupport::soloErp('2027-01-02'));
    }
}
