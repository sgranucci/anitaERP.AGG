<?php

namespace Tests\Unit\Support\Compras;

use App\Support\Compras\OrdencompraLegajoGastronomiaSupport;
use Tests\TestCase;

class OrdencompraLegajoGastronomiaP0Test extends TestCase
{
    public function test_sin_movimientos_no_esta_autorizado(): void
    {
        $this->assertFalse(OrdencompraLegajoGastronomiaSupport::autorizacionCompletaDesdeEstados([]));
    }

    public function test_pendiente_bloquea_aunque_haya_aprobado_viejo(): void
    {
        $this->assertFalse(OrdencompraLegajoGastronomiaSupport::autorizacionCompletaDesdeEstados([
            'Pendiente',
            'Aprobado',
        ]));
    }

    public function test_rechazo_reciente_no_autoriza(): void
    {
        $this->assertFalse(OrdencompraLegajoGastronomiaSupport::autorizacionCompletaDesdeEstados([
            'Rechazado',
            'Aprobado',
        ]));
    }

    public function test_aprobado_reciente_sin_pendiente_autoriza(): void
    {
        $this->assertTrue(OrdencompraLegajoGastronomiaSupport::autorizacionCompletaDesdeEstados([
            'Aprobado',
            'Sin efecto',
        ]));
    }

    public function test_sin_efecto_solo_no_autoriza(): void
    {
        $this->assertFalse(OrdencompraLegajoGastronomiaSupport::autorizacionCompletaDesdeEstados([
            'Sin efecto',
        ]));
    }

    public function test_adapta_mensajes_de_paquete_cxp_a_gastronomia(): void
    {
        $this->assertSame(
            'Debe asignar la recepción COM a la factura del legajo antes de enviarlo a Gastronomía.',
            OrdencompraLegajoGastronomiaSupport::adaptarMensajePaqueteParaGastronomia(
                'Debe asignar la recepción COM a la factura del legajo antes de enviarlo a Cuentas a pagar.'
            )
        );

        $this->assertSame(
            'Todas las facturas del legajo están pendientes de entrega. Liberá al menos una (o asigná COM) para enviar algo a Gastronomía.',
            OrdencompraLegajoGastronomiaSupport::adaptarMensajePaqueteParaGastronomia(
                'Todas las facturas del legajo están pendientes de entrega. Liberá al menos una (o asigná COM) para enviar algo a Cuentas a pagar.'
            )
        );
    }
}
