<?php

namespace Tests\Unit\Support\Contable;

use App\Support\Contable\AsientoOrigenProcesoSupport;
use PHPUnit\Framework\TestCase;

class AsientoOrigenProcesoSupportTest extends TestCase
{
    protected function tearDown(): void
    {
        AsientoOrigenProcesoSupport::forzarControlEdicionSubsistema(null);
        parent::tearDown();
    }

    public function test_orden_de_compra_sola_no_bloquea_un_asiento_contable(): void
    {
        $asiento = (object) [
            'ordencompra_id' => 25202,
            'recepcionproveedor_id' => null,
            'comprobante_proveedor_id' => null,
        ];

        $this->assertFalse(AsientoOrigenProcesoSupport::tieneOrigenProceso($asiento));
        $this->assertSame('', AsientoOrigenProcesoSupport::mensajeBloqueo($asiento, 'revertir'));
        $this->assertSame(['ordencompra_id' => 25202], AsientoOrigenProcesoSupport::fksActivas($asiento));
    }

    public function test_recepcion_con_orden_de_compra_permite_editar_pero_bloquea_revertir(): void
    {
        $asiento = [
            'ordencompra_id' => 25202,
            'recepcionproveedor_id' => 68532,
        ];

        $this->assertTrue(AsientoOrigenProcesoSupport::tieneOrigenProceso($asiento));
        $this->assertFalse(AsientoOrigenProcesoSupport::bloqueaEdicion($asiento));
        $this->assertSame(
            ['recepcionproveedor_id' => 68532],
            AsientoOrigenProcesoSupport::fksOrigenProceso($asiento)
        );
        $this->assertSame([], AsientoOrigenProcesoSupport::fksQueBloqueanEdicion($asiento));
        $this->assertSame('', AsientoOrigenProcesoSupport::mensajeBloqueo($asiento, 'editar'));
        $this->assertStringContainsString(
            'Recepción proveedor #68532',
            AsientoOrigenProcesoSupport::mensajeBloqueo($asiento, 'revertir')
        );
        $this->assertStringNotContainsString(
            'Orden de compra',
            AsientoOrigenProcesoSupport::mensajeBloqueo($asiento, 'revertir')
        );
    }

    public function test_comprobante_proveedor_permite_editar_desde_contable(): void
    {
        $asiento = (object) [
            'comprobante_proveedor_id' => 9101,
            'ordencompra_id' => null,
        ];

        $this->assertTrue(AsientoOrigenProcesoSupport::tieneOrigenProceso($asiento));
        $this->assertFalse(AsientoOrigenProcesoSupport::bloqueaEdicion($asiento));
        $this->assertSame('', AsientoOrigenProcesoSupport::mensajeBloqueo($asiento, 'editar'));
        $this->assertStringContainsString(
            'Comprobante proveedor #9101',
            AsientoOrigenProcesoSupport::mensajeBloqueo($asiento, 'borrar')
        );
    }

    public function test_pago_a_proveedor_bloquea_edicion_desde_contable(): void
    {
        $asiento = (object) [
            'pagoproveedor_id' => 7242,
            'caja_movimiento_id' => null,
        ];

        $this->assertTrue(AsientoOrigenProcesoSupport::tieneOrigenProceso($asiento));
        $this->assertTrue(AsientoOrigenProcesoSupport::bloqueaEdicion($asiento));
        $mensaje = AsientoOrigenProcesoSupport::mensajeBloqueo($asiento, 'editar');
        $this->assertStringContainsString('No se puede editar', $mensaje);
        $this->assertStringContainsString('Pago a proveedor #7242', $mensaje);
        $this->assertStringContainsString('operación de origen', $mensaje);
    }

    public function test_con_el_control_inactivo_un_pago_se_edita_pero_no_se_revierte(): void
    {
        AsientoOrigenProcesoSupport::forzarControlEdicionSubsistema(false);
        $asiento = (object) [
            'pagoproveedor_id' => 7242,
        ];

        $this->assertFalse(AsientoOrigenProcesoSupport::bloqueaEdicion($asiento));
        $this->assertSame('', AsientoOrigenProcesoSupport::mensajeBloqueo($asiento, 'editar'));
        $this->assertStringContainsString(
            'Pago a proveedor #7242',
            AsientoOrigenProcesoSupport::mensajeBloqueo($asiento, 'revertir')
        );
    }
}
