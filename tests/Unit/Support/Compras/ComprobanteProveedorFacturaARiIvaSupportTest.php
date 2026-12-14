<?php

namespace Tests\Unit\Support\Compras;

use App\Models\Configuracion\Condicioniva;
use App\Support\Compras\ComprobanteProveedorFacturaARiIvaSupport;
use Tests\TestCase;

class ComprobanteProveedorFacturaARiIvaSupportTest extends TestCase
{
    private function ri(): Condicioniva
    {
        return new Condicioniva([
            'id' => 1,
            'nombre' => 'Responsable Inscripto',
            'letra' => 'A',
            'letra_compras' => 'A',
        ]);
    }

    public function test_factura_a_ri_con_gravado_sin_iva_bloquea(): void
    {
        $lineas = [
            ['concepto_ivacompra_id' => 50, 'monto' => 1000],
            ['concepto_ivacompra_id' => 140, 'monto' => 210],
        ];
        $tipos = [50 => 'G', 140 => 'B'];

        $mensaje = ComprobanteProveedorFacturaARiIvaSupport::mensajeSiFaltaIva(
            'A',
            $this->ri(),
            $lineas,
            $tipos,
        );

        $this->assertNotNull($mensaje);
        $this->assertStringContainsString('con gravado y sin IVA discriminado', $mensaje);
    }

    public function test_factura_a_ri_con_gravado_e_iva_ok(): void
    {
        $lineas = [
            ['concepto_ivacompra_id' => 50, 'monto' => 1000],
            ['concepto_ivacompra_id' => 311, 'monto' => 210],
        ];
        $tipos = [50 => 'G', 311 => 'I'];

        $this->assertNull(ComprobanteProveedorFacturaARiIvaSupport::mensajeSiFaltaIva(
            'A',
            $this->ri(),
            $lineas,
            $tipos,
        ));
    }

    public function test_solo_percepcion_sin_gravado_ok(): void
    {
        $lineas = [
            ['concepto_ivacompra_id' => 103, 'monto' => 5000],
            ['concepto_ivacompra_id' => 140, 'monto' => 100],
        ];
        $tipos = [103 => 'P', 140 => 'B'];

        $this->assertNull(ComprobanteProveedorFacturaARiIvaSupport::mensajeSiFaltaIva(
            'A',
            $this->ri(),
            $lineas,
            $tipos,
        ));
    }

    public function test_solo_exento_sin_gravado_ok(): void
    {
        $lineas = [
            ['concepto_ivacompra_id' => 1, 'monto' => 8000],
        ];
        $meta = [
            1 => ['tipoconcepto' => 'E', 'codigo' => '1'],
        ];

        $this->assertNull(ComprobanteProveedorFacturaARiIvaSupport::mensajeSiFaltaIva(
            'A',
            $this->ri(),
            $lineas,
            $meta,
        ));
    }

    public function test_exento_mas_gravado_sin_iva_bloquea(): void
    {
        $lineas = [
            ['concepto_ivacompra_id' => 1, 'monto' => 1000],
            ['concepto_ivacompra_id' => 50, 'monto' => 2000],
        ];
        $meta = [
            1 => ['tipoconcepto' => 'E', 'codigo' => '1'],
            50 => ['tipoconcepto' => 'G', 'codigo' => '50'],
        ];

        $this->assertNotNull(ComprobanteProveedorFacturaARiIvaSupport::mensajeSiFaltaIva(
            'A',
            $this->ri(),
            $lineas,
            $meta,
        ));
    }

    public function test_letra_c_no_aplica(): void
    {
        $this->assertNull(ComprobanteProveedorFacturaARiIvaSupport::mensajeSiFaltaIva(
            'C',
            $this->ri(),
            [['concepto_ivacompra_id' => 50, 'monto' => 1000]],
            [50 => 'G'],
        ));
    }

    public function test_suma_iva_usa_abs_en_nc(): void
    {
        $suma = ComprobanteProveedorFacturaARiIvaSupport::sumaIvaAbsoluta(
            [['concepto_ivacompra_id' => 503, 'monto' => -43797.60]],
            [503 => 'I'],
        );

        $this->assertSame(43797.60, $suma);
    }
}
