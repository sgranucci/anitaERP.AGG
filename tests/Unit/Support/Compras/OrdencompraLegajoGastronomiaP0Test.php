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

    public function test_es_sector_disparo_gastronomia_sin_circuito_da_false(): void
    {
        $oc = new \App\Models\Compras\Ordencompra();
        $oc->empresa_id = 0;
        $oc->centrocosto_id = 0;

        $this->assertFalse(OrdencompraLegajoGastronomiaSupport::esSectorDisparoGastronomia($oc, 4));
        $this->assertFalse(OrdencompraLegajoGastronomiaSupport::esSectorDisparoGastronomia(null, 4));
    }

    public function test_provision_por_precarga_suma_solo_coms_asignadas(): void
    {
        $ref = new \ReflectionClass(OrdencompraLegajoGastronomiaSupport::class);
        $method = $ref->getMethod('aplicarImportesDesdeRecepcion');
        $method->setAccessible(true);

        $resumen = [
            'id' => 1312,
            'neto' => null,
            'iva' => null,
            'total' => null,
            'total_label' => 'Total factura',
            'importes_desde_recepcion' => false,
        ];
        $out = $method->invoke(null, $resumen, 76790.03);

        $this->assertTrue($out['importes_desde_recepcion']);
        $this->assertSame(76790.03, $out['neto']);
        $this->assertSame(76790.03, $out['total']);
        $this->assertSame('Total (provisión COM)', $out['total_label']);
    }
}
