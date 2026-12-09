<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Ventas;

use App\Support\Ventas\PedidoFacturaFleteSupport;
use PHPUnit\Framework\TestCase;

/**
 * Tests puros (sin BD) del parseo de kilos del request de flete.
 */
final class PedidoFacturaFleteSupportTest extends TestCase
{
    public function test_kilos_desde_request_vacio(): void
    {
        $this->assertSame(0.0, PedidoFacturaFleteSupport::kilosDesdeRequest([]));
        $this->assertSame(0.0, PedidoFacturaFleteSupport::kilosDesdeRequest(['flete_kilos' => '']));
        $this->assertSame(0.0, PedidoFacturaFleteSupport::kilosDesdeRequest(['flete_kilos' => null]));
    }

    public function test_kilos_desde_request_numero_y_coma(): void
    {
        $this->assertSame(12.5, PedidoFacturaFleteSupport::kilosDesdeRequest(['flete_kilos' => '12,5']));
        $this->assertSame(12.5, PedidoFacturaFleteSupport::kilosDesdeRequest(['flete_kilos' => 12.5]));
        $this->assertSame(10.0, PedidoFacturaFleteSupport::kilosDesdeRequest(['flete_kilos' => '10']));
    }
}
