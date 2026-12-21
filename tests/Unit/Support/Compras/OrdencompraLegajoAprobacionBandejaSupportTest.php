<?php

namespace Tests\Unit\Support\Compras;

use App\Support\Compras\OrdencompraLegajoAprobacionBandejaSupport;
use Tests\TestCase;

class OrdencompraLegajoAprobacionBandejaSupportTest extends TestCase
{
    public function test_aviso_de_com_pide_pasar_a_compras(): void
    {
        $aviso = OrdencompraLegajoAprobacionBandejaSupport::mensajeAviso(
            ['Falta asignar COM a: FC A 0004-00081344. Asigná la COM o marcá la factura como pendiente de entrega.'],
            ['FC A 0004-00081344']
        );

        $this->assertStringContainsString('No se puede aprobar este legajo', $aviso);
        $this->assertStringContainsString('FC A 0004-00081344', $aviso);
        $this->assertStringContainsString('Pasalo a Compras para que asignen la COM', $aviso);
    }

    public function test_motivo_devolucion_usa_facturas_sin_com(): void
    {
        $motivo = OrdencompraLegajoAprobacionBandejaSupport::motivoDevolucion([
            'errores' => ['Falta asignar COM a: FC A 0014-00006091.'],
            'faltan_com' => ['FC A 0014-00006091'],
        ]);

        $this->assertSame('Falta asignar COM a: FC A 0014-00006091.', $motivo);
    }

    public function test_adapta_error_de_com_para_la_bandeja(): void
    {
        $this->assertSame(
            'Falta asignar COM a: FC A 0014-00006091.',
            OrdencompraLegajoAprobacionBandejaSupport::adaptarErrorParaBandeja(
                'Falta asignar COM a: FC A 0014-00006091. Asigná la COM o marcá la factura como pendiente de entrega.'
            )
        );
    }

    public function test_motivo_devolucion_respeta_observacion(): void
    {
        $motivo = OrdencompraLegajoAprobacionBandejaSupport::motivoDevolucion(
            ['faltan_com' => ['FC A 1']],
            '  Falta COM de la segunda factura  '
        );

        $this->assertSame('Falta COM de la segunda factura', $motivo);
    }
}
