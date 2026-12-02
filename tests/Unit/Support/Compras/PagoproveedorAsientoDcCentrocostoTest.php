<?php

namespace Tests\Unit\Support\Compras;

use App\Support\Compras\PagoproveedorAsientoArmadoSupport;
use PHPUnit\Framework\TestCase;

class PagoproveedorAsientoDcCentrocostoTest extends TestCase
{
    public function test_reparte_dc_por_destino_y_no_por_origen_de_cabecera(): void
    {
        $comprobante = (object) [
            'ordencompras' => (object) [
                'id' => 0,
                'centrocosto_id' => 19, // origen 103
                'ordencompra_articulos' => [
                    (object) ['centrocostodestino_id' => 5, 'cantidad' => 1, 'precio' => 100], // 89
                ],
            ],
            'proveedores' => (object) ['centrocostocompra_id' => 85],
        ];

        $tramos = PagoproveedorAsientoArmadoSupport::repartirDcPorCentroDestino(-6548933.45, $comprobante);

        $this->assertSame([-6548933.45], array_values($tramos));
        $this->assertSame([5], array_keys($tramos));
        $this->assertArrayNotHasKey(19, $tramos);
    }

    public function test_reparte_dc_en_varios_destinos_por_peso(): void
    {
        $comprobante = (object) [
            'ordencompras' => (object) [
                'id' => 0,
                'centrocosto_id' => 19,
                'ordencompra_articulos' => [
                    (object) ['centrocostodestino_id' => 5, 'cantidad' => 1, 'precio' => 100],
                    (object) ['centrocostodestino_id' => 9, 'cantidad' => 3, 'precio' => 100],
                ],
            ],
        ];

        $tramos = PagoproveedorAsientoArmadoSupport::repartirDcPorCentroDestino(-100.0, $comprobante);

        $this->assertSame(-25.0, $tramos[5]);
        $this->assertSame(-75.0, $tramos[9]);
        $this->assertArrayNotHasKey(19, $tramos);
    }

    public function test_reaplicar_cc_dc_del_form_pisa_origen_con_destino(): void
    {
        $asiento = [
            [
                'cuentacontable_id' => 1,
                'codigo' => '211010011',
                'nombre' => 'PROVEEDORES ME',
                'moneda_id' => 1,
                'cotizacion' => 1575,
                'centrocosto_id' => 0,
                'debe' => 100.0,
                'haber' => '',
                'observacion' => 'Pago: X #1',
                'carga_cuentacontable_manual' => 'N',
            ],
            [
                'cuentacontable_id' => 2,
                'codigo' => '532020001',
                'nombre' => 'DIFERENCIAS DE CAMBIO',
                'moneda_id' => 1,
                'cotizacion' => 1575,
                'centrocosto_id' => 19, // origen incorrecto
                'debe' => 50.0,
                'haber' => '',
                'observacion' => 'Pago: X #1',
                'carga_cuentacontable_manual' => 'N',
            ],
        ];

        // Sin aplicaciones con DC persistida no cambia (no inventa).
        $sinDc = PagoproveedorAsientoArmadoSupport::reaplicarCcDcDesdeComprobantes($asiento, [
            (object) [
                'diferencias_cambio' => 0,
                'proveedor_cuentacorriente_ids' => 0,
            ],
        ]);
        $this->assertSame(19, $sinDc[1]['centrocosto_id']);
    }
}
