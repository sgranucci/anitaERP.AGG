<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Stock;

use App\Support\Stock\FacturaEnvaseLectorSupport as Lector;
use PHPUnit\Framework\TestCase;

/** Renglones reales leídos por OCR. Sin base de datos. */
final class FacturaEnvaseLectorSupportTest extends TestCase
{
    public function test_lee_unidades_por_envase(): void
    {
        $this->assertSame(6, Lector::unidades('197249 LEVITE POMELO 6X500 4 12720.92 0.00 50883.68'));
        $this->assertSame(6, Lector::unidades('197249 LEVITE POMELO 6X5OO 4 12720.92'));
        $this->assertSame(48, Lector::unidades('TE1007 Jamon y Queso Caja x 48 5 38,107.64 190,538.18'));
        $this->assertSame(12, Lector::unidades('1620 BENEDICTINO MIN. CON GAS 500CC PETX12 4,00 8.948,07'));
        $this->assertSame(6, Lector::unidades('1418 SCHWEPPES TONICA 354CC LATAX6 4,00 7.301,42'));
    }

    public function test_no_confunde_medidas_ni_contenidos(): void
    {
        $this->assertNull(Lector::unidades('1340 2 CAMISETA AD 50X50 BLANCA 3.346,0000 6.692,00'));
        $this->assertNull(Lector::unidades('AZUCAR L5H X 5K EN SOB. 13.603,96'));
        $this->assertNull(Lector::unidades('6203-TOALLA ELITE JUMBO NATURAL X 300M.X2 ROLLOS'));
        $this->assertNull(Lector::unidades('403H MILA PE POLLO (200-250GR) (5K) 5.00 63124.00'));
    }

    public function test_busca_por_codigo_y_descarta_codigos_cortos(): void
    {
        $texto = "197251 LEVITE PERA 6X500 8 12720.92\n197249 LEVITE POMELO 61500 12 12720.92\n197249 LEVITE POMELO 6X500 6 12720.92";

        $this->assertSame(6, Lector::buscar($texto, ['197249'], 'AGUA SAB LEVITE POMELO', 0.0)['unidades']);
        $this->assertNull(Lector::buscar($texto, ['1'], 'AGUA SAB LEVITE POMELO', 0.0));
    }

    public function test_sin_codigo_exige_precio_y_palabra(): void
    {
        $texto = '2463 AQUARIUS PERA 500CC PETX8 5,00 9.587,22 0,00 47.936,11';

        $this->assertSame(8, Lector::buscar($texto, [], 'AQUARIUS PERA 500 CC', 9587.22)['unidades']);
        $this->assertNull(Lector::buscar($texto, [], 'AQUARIUS PERA 500 CC', 9000.0));
        $this->assertNull(Lector::buscar($texto, [], 'SPRITE ZERO', 9587.22));
        // El subtotal de otro renglón no identifica al artículo.
        $this->assertNull(Lector::buscar($texto, [], 'AQUARIUS PERA 500 CC', 47936.11));
    }

    public function test_renglones_contradictorios_no_avisan(): void
    {
        $this->assertNull(Lector::buscar("197249 LEVITE 6X500\n197249 LEVITE 8X500", ['197249'], 'LEVITE', 0.0));
    }
}
