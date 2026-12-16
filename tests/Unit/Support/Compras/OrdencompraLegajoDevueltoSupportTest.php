<?php

namespace Tests\Unit\Support\Compras;

use App\Support\Compras\OrdencompraLegajoDevueltoSupport;
use PHPUnit\Framework\TestCase;

class OrdencompraLegajoDevueltoSupportTest extends TestCase
{
    public function test_marcar_y_quitar_nota(): void
    {
        $marcada = OrdencompraLegajoDevueltoSupport::marcarNota(
            'Diferencia de importe factura vs recepción fuera de tolerancia',
            'COM 100 vs FC 40',
            'Seguimiento proveedor'
        );

        $this->assertTrue(OrdencompraLegajoDevueltoSupport::esNotaDevuelto($marcada));
        $this->assertStringStartsWith('Devuelto:', $marcada);
        $this->assertStringContainsString('Seguimiento proveedor', $marcada);

        $limpia = OrdencompraLegajoDevueltoSupport::quitarMarca($marcada);
        $this->assertSame('Seguimiento proveedor', $limpia);
    }

    public function test_motivo_desde_nota(): void
    {
        $nota = OrdencompraLegajoDevueltoSupport::marcarNota('Diferencia de importe', '', null);
        $this->assertSame('Diferencia de importe', OrdencompraLegajoDevueltoSupport::motivoDesdeNota($nota));
    }

    public function test_detecta_observacion_devolucion(): void
    {
        $this->assertTrue(OrdencompraLegajoDevueltoSupport::esObservacionDevolucion(
            'Diferencia de importe factura vs recepción fuera de tolerancia'
        ));
        $this->assertTrue(OrdencompraLegajoDevueltoSupport::esObservacionDevolucion('Rechazo Gastronomía'));
        $this->assertFalse(OrdencompraLegajoDevueltoSupport::esObservacionDevolucion('Enviar a Cuentas a pagar'));
    }

    public function test_es_devuelto_pendiente_solo_en_compras(): void
    {
        $nota = OrdencompraLegajoDevueltoSupport::marcarNota('Motivo X', '', null);
        $this->assertTrue(OrdencompraLegajoDevueltoSupport::esDevueltoPendiente($nota, null, true));
        $this->assertFalse(OrdencompraLegajoDevueltoSupport::esDevueltoPendiente($nota, null, false));

        $hist = ['observacion' => 'Diferencia de importe fuera de tolerancia', 'leyenda' => ''];
        $this->assertTrue(OrdencompraLegajoDevueltoSupport::esDevueltoPendiente(null, $hist, true));
    }
}
