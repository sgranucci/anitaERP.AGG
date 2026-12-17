<?php

namespace Tests\Unit\Support\Ventas\Ferli;

use App\Support\Ventas\Ferli\OrdentrabajoStockAsociacionSupport as S;
use PHPUnit\Framework\TestCase;

/**
 * Test puro (sin BD): asociación OT stock / tickets de empaque.
 */
class OrdentrabajoStockAsociacionSupportTest extends TestCase
{
    public function test_firma_une_articulo_y_combinacion(): void
    {
        self::assertSame('12286|16433', S::firma(12286, 16433));
    }

    public function test_empaque_descarta_otra_pieza(): void
    {
        $firmasStock = [S::firma(12286, 16433)]; // ATENEA BEIGE
        $lineas = [
            [
                'ordentrabajo_id' => 31169,
                'ordentrabajo_codigo' => '31169',
                'cliente_nombre' => 'KANTCHEFF',
                'pedido_codigo' => '5099',
                'pedido_combinacion_id' => 40186,
                'articulo_id' => 11917,
                'combinacion_id' => 15200,
                'articulo' => 'XOANA 01',
                'sku' => '63365501',
                'combinacion' => 'QUARTZO',
                'talle' => '39',
                'cantidad' => 1.0,
            ],
            [
                'ordentrabajo_id' => 31169,
                'ordentrabajo_codigo' => '31169',
                'cliente_nombre' => 'KANTCHEFF',
                'pedido_codigo' => '5102',
                'pedido_combinacion_id' => 40187,
                'articulo_id' => 12623,
                'combinacion_id' => 17459,
                'articulo' => 'BELLA PIN 03',
                'sku' => '43507703',
                'combinacion' => 'OFF WHITE',
                'talle' => '35',
                'cantidad' => 2.0,
            ],
        ];

        $tickets = S::armarTicketsAsociadas('30808', $firmasStock, $lineas);

        self::assertSame([], $tickets);
    }

    public function test_empaque_agrupa_por_pedido_y_usa_pieza_real(): void
    {
        $firma = S::firma(12286, 16433);
        $lineas = [
            [
                'ordentrabajo_id' => 32001,
                'ordentrabajo_codigo' => '32001',
                'cliente_nombre' => 'CLIENTE A',
                'pedido_codigo' => '6001',
                'pedido_combinacion_id' => 5001,
                'articulo_id' => 12286,
                'combinacion_id' => 16433,
                'articulo' => 'ATENEA 01',
                'sku' => '83117601',
                'combinacion' => 'BEIGE',
                'talle' => '37',
                'cantidad' => 4.0,
            ],
            [
                'ordentrabajo_id' => 32001,
                'ordentrabajo_codigo' => '32001',
                'cliente_nombre' => 'CLIENTE A',
                'pedido_codigo' => '6001',
                'pedido_combinacion_id' => 5001,
                'articulo_id' => 12286,
                'combinacion_id' => 16433,
                'articulo' => 'ATENEA 01',
                'sku' => '83117601',
                'combinacion' => 'BEIGE',
                'talle' => '38',
                'cantidad' => 6.0,
            ],
            [
                'ordentrabajo_id' => 32002,
                'ordentrabajo_codigo' => '32002',
                'cliente_nombre' => 'CLIENTE B',
                'pedido_codigo' => '6002',
                'pedido_combinacion_id' => 5002,
                'articulo_id' => 12286,
                'combinacion_id' => 16433,
                'articulo' => 'ATENEA 01',
                'sku' => '83117601',
                'combinacion' => 'BEIGE',
                'talle' => '36',
                'cantidad' => 2.0,
            ],
        ];

        $tickets = S::armarTicketsAsociadas('30808', [$firma], $lineas);

        self::assertCount(2, $tickets);
        self::assertSame('32001', $tickets[0]['codigo_ot']);
        self::assertSame('30808', $tickets[0]['codigo_ot_stock']);
        self::assertSame('6001', $tickets[0]['pedido']);
        self::assertSame('ATENEA 01', $tickets[0]['articulo']);
        self::assertSame('83117601', $tickets[0]['sku']);
        self::assertSame('BEIGE', $tickets[0]['combinacion']);
        self::assertSame(10.0, $tickets[0]['pares']);
        self::assertCount(2, $tickets[0]['medidas']);

        self::assertSame('32002', $tickets[1]['codigo_ot']);
        self::assertSame('6002', $tickets[1]['pedido']);
        self::assertSame(2.0, $tickets[1]['pares']);
    }

    public function test_empaque_omite_facturadas_y_ya_impresas(): void
    {
        $firma = S::firma(1, 2);
        $lineas = [
            [
                'ordentrabajo_id' => 10,
                'ordentrabajo_codigo' => '10',
                'cliente_nombre' => 'A',
                'pedido_codigo' => '1',
                'pedido_combinacion_id' => 100,
                'articulo_id' => 1,
                'combinacion_id' => 2,
                'articulo' => 'X',
                'sku' => 'X',
                'combinacion' => 'Y',
                'talle' => '35',
                'cantidad' => 1.0,
            ],
            [
                'ordentrabajo_id' => 11,
                'ordentrabajo_codigo' => '11',
                'cliente_nombre' => 'B',
                'pedido_codigo' => '2',
                'pedido_combinacion_id' => 101,
                'articulo_id' => 1,
                'combinacion_id' => 2,
                'articulo' => 'X',
                'sku' => 'X',
                'combinacion' => 'Y',
                'talle' => '36',
                'cantidad' => 1.0,
            ],
        ];

        $tickets = S::armarTicketsAsociadas(
            '9',
            [$firma],
            $lineas,
            [10 => true],
            [101 => true]
        );

        self::assertSame([], $tickets);
    }
}
