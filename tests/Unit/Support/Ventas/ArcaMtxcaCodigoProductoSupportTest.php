<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Ventas;

use App\Support\Ventas\ArcaMtxcaCodigoProductoSupport;
use App\Support\Ventas\GtinEan13Support;
use PHPUnit\Framework\TestCase;

/**
 * Test puro (sin BD). codigoMtx de MTXCA usa el EAN, no el nomenclador COT.
 */
final class ArcaMtxcaCodigoProductoSupportTest extends TestCase
{
    public function test_prioriza_ean_de_la_linea(): void
    {
        self::assertSame(
            '7798199021083',
            ArcaMtxcaCodigoProductoSupport::paraItem('7798199021083', '7790001001153'),
        );
    }

    public function test_nomenclador_no_pisa_el_codigo_de_barras(): void
    {
        self::assertSame(
            '7798199021083',
            ArcaMtxcaCodigoProductoSupport::paraItem('160100', '7798199021083'),
        );
        self::assertNull(ArcaMtxcaCodigoProductoSupport::aceptable('160100'));
    }

    public function test_sin_gtin_usa_placeholder(): void
    {
        self::assertSame(
            GtinEan13Support::PLACEHOLDER_MTXCA,
            ArcaMtxcaCodigoProductoSupport::paraItem('160100', '0000000000111'),
        );
    }

    public function test_acepta_placeholder_de_concepto(): void
    {
        self::assertSame(
            GtinEan13Support::PLACEHOLDER_MTXCA,
            ArcaMtxcaCodigoProductoSupport::paraItem(GtinEan13Support::PLACEHOLDER_MTXCA, ''),
        );
    }
}
