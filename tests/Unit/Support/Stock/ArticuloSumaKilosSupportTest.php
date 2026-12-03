<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Stock;

use App\Support\Stock\ArticuloSumaKilosSupport;
use PHPUnit\Framework\TestCase;

/**
 * Test puro (sin BD). Sin columna / sin cache: todo suma salvo vacío y texto*.
 */
final class ArticuloSumaKilosSupportTest extends TestCase
{
    protected function tearDown(): void
    {
        ArticuloSumaKilosSupport::flushCache();
        parent::tearDown();
    }

    public function test_excluye_vacio_y_texto(): void
    {
        $this->assertTrue(ArticuloSumaKilosSupport::excluyeSkuDeKilos(''));
        $this->assertTrue(ArticuloSumaKilosSupport::excluyeSkuDeKilos('texto'));
        $this->assertTrue(ArticuloSumaKilosSupport::excluyeSkuDeKilos('texto123'));
    }

    public function test_sin_bd_sku_comun_suma(): void
    {
        $this->assertFalse(ArticuloSumaKilosSupport::excluyeSkuDeKilos('108'));
        $this->assertTrue(ArticuloSumaKilosSupport::skuSuma('108'));
        $this->assertTrue(ArticuloSumaKilosSupport::articuloSuma(null));
        $this->assertSame(12.5, ArticuloSumaKilosSupport::kilosSiSuma(null, 12.5));
    }

    public function test_normaliza_sku(): void
    {
        $this->assertSame('903', ArticuloSumaKilosSupport::skuNormalizado('0000000000903'));
        $this->assertSame('108', ArticuloSumaKilosSupport::skuNormalizado('0000000000108'));
    }
}
