<?php

namespace Tests\Unit\Support\Ventas;

use App\Models\Ventas\Cliente;
use App\Support\Ventas\ArcaApocClienteOperacionValidacionSupport;
use PHPUnit\Framework\TestCase;

class ArcaApocClienteOperacionRegularizadoTest extends TestCase
{
    public function test_regularizado_no_bloquea_aunque_este_marcado_apocrifo(): void
    {
        $cliente = new Cliente();
        $cliente->estado = Cliente::ESTADO_REGULARIZADO;
        $cliente->facturas_apocrifas = true;
        $cliente->facturas_apocrifas_detalle = json_encode([
            'mensaje' => 'Figura en APOC',
        ]);

        $this->assertNull(ArcaApocClienteOperacionValidacionSupport::bloqueoOperacion($cliente, false));
    }
}
