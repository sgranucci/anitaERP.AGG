<?php

namespace Tests\Unit\Support\Contable;

use App\Support\Contable\AsientoConfirmacionImputacionFacturaSupport;
use PHPUnit\Framework\TestCase;

class AsientoConfirmacionImputacionFacturaSupportTest extends TestCase
{
    public function test_asiento_manual_no_aplica(): void
    {
        $this->assertFalse(AsientoConfirmacionImputacionFacturaSupport::aplica([
            'venta_id' => null,
            'comprobante_proveedor_id' => 0,
        ]));
    }

    public function test_factura_de_venta_y_comprobante_aplican(): void
    {
        $this->assertTrue(AsientoConfirmacionImputacionFacturaSupport::aplica(['venta_id' => 10]));
        $this->assertTrue(AsientoConfirmacionImputacionFacturaSupport::aplica(['comprobante_proveedor_id' => 33625]));
    }

    public function test_mismo_reparto_no_pide_confirmacion(): void
    {
        $lineas = [
            ['cuenta_id' => '1'],
            ['cuenta_id' => '2'],
        ];

        $this->assertSame([], AsientoConfirmacionImputacionFacturaSupport::motivos($lineas, $lineas));
    }

    public function test_quitar_renglones_o_cambiar_cuenta_pide_confirmacion(): void
    {
        $antes = [
            ['cuenta_id' => '2369'],
            ['cuenta_id' => '2251'],
            ['cuenta_id' => '2251'],
        ];
        $despues = [
            ['cuenta_id' => '1970'],
            ['cuenta_id' => '2251'],
        ];

        $motivos = AsientoConfirmacionImputacionFacturaSupport::motivos($antes, $despues);

        $this->assertCount(2, $motivos);
        $this->assertStringContainsString('quitaron renglones', $motivos[0]);
        $this->assertStringContainsString('Cambió la cuenta', $motivos[1]);
    }
}
