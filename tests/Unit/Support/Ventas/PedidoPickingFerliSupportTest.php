<?php

namespace Tests\Unit\Support\Ventas;

use App\Support\Ventas\Ferli\NotaCreditoReabrePedidoOtFerliSupport;
use App\Support\Ventas\PedidoPickingFerliSupport as S;
use PHPUnit\Framework\TestCase;

/**
 * Test puro (sin BD): NC Ferli debe devolver el stock con el lote/OT original.
 */
class PedidoPickingFerliSupportTest extends TestCase
{
    public function test_reverso_conserva_lote_y_ot_y_invierte_cantidad(): void
    {
        $payload = S::payloadReversoConsumoPicking([
            'id' => 88,
            'lote' => '45210',
            'ordentrabajo_id' => 77,
            'pedido_combinacion_id' => 40184,
            'articulo_id' => 12,
            'combinacion_id' => 34,
            'modulo_id' => 5,
            'deposito_id' => 3,
            'loteimportacion_id' => 9,
            'tipotransaccion_id' => 4,
            'cantidad' => -12.0,
            'precio' => 1500,
        ], 99, '2026-09-18');

        self::assertNotNull($payload);
        self::assertSame('45210', $payload['lote']);
        self::assertSame(77, $payload['ordentrabajo_id']);
        self::assertSame(9, $payload['loteimportacion_id']);
        self::assertSame(12.0, $payload['cantidad']);
        self::assertSame(99, $payload['venta_id']);
        self::assertSame('Devolución NC OT/lote #88', $payload['concepto']);
        self::assertSame('2026-09-18', $payload['fecha']);
        self::assertNull($payload['movimientostock_id']);
    }

    public function test_nd_reverso_entrada_nc_saca_pares_con_mismo_lote(): void
    {
        $payload = S::payloadReversoEntradaDevolucionNc([
            'id' => 501,
            'lote' => '26748',
            'ordentrabajo_id' => 26748,
            'pedido_combinacion_id' => 34153,
            'articulo_id' => 12518,
            'combinacion_id' => 17172,
            'modulo_id' => 30,
            'deposito_id' => 1,
            'tipotransaccion_stock_id' => 46,
            'cantidad' => 12.0,
            'precio' => 58100,
            'concepto' => 'Devolución NC',
        ], 9001, '2026-11-16');

        self::assertNotNull($payload);
        self::assertSame('26748', $payload['lote']);
        self::assertSame(26748, $payload['ordentrabajo_id']);
        self::assertSame(34153, $payload['pedido_combinacion_id']);
        self::assertSame(-12.0, $payload['cantidad']);
        self::assertSame(9001, $payload['venta_id']);
        self::assertSame('Reverso Devolución NC #501', $payload['concepto']);
        self::assertSame('2026-11-16', $payload['fecha']);
    }

    public function test_devuelve_el_consumo_aunque_el_lote_este_en_cero(): void
    {
        self::assertFalse(S::esConsumoPickingRevertible([
            'lote' => '45210',
            'cantidad' => 12,
            'concepto' => 'Consumo de OT',
        ]));
        self::assertFalse(S::esConsumoPickingRevertible([
            'lote' => '45210',
            'cantidad' => -8,
            'concepto' => 'Devolución NC OT/lote #1',
        ]));
        self::assertTrue(S::esConsumoPickingRevertible([
            'lote' => '0',
            'cantidad' => -12,
            'concepto' => 'Consumo de OT',
        ]));
        self::assertTrue(S::conceptoApuntaAMovimiento('Devolución NC OT/lote #12', 12));
        self::assertFalse(S::conceptoApuntaAMovimiento('Devolución NC OT/lote #123', 12));
        self::assertTrue(S::conceptoApuntaAMovimiento('Devolución NC OT/lote #12 / NC 99', 12));

        $payload = S::payloadReversoConsumoPicking([
            'id' => 1,
            'lote' => '0',
            'cantidad' => -8,
            'concepto' => 'Consumo de OT',
            'articulo_id' => 5,
            'deposito_id' => 1,
        ], 9, '2026-10-15');
        self::assertNotNull($payload);
        self::assertSame(8.0, $payload['cantidad']);
        self::assertSame('0', $payload['lote']);
    }

    public function test_encabezado_excel_incluye_cliente_fecha_pedido_y_factura(): void
    {
        $enc = S::encabezadoExcel([
            [
                'cliente' => 'ACME SA',
                'pedido_codigo' => '9001',
                'factura' => 'FAC 00001-00001234',
                'fecha_picking' => '18/09/2026',
                'picking_codigo' => 7,
            ],
        ]);

        self::assertSame('PICKING #7', $enc['titulo']);
        self::assertContains('Fecha: 18/09/2026', $enc['lineas']);
        self::assertContains('Cliente: ACME SA', $enc['lineas']);
        self::assertContains('Pedido origen: 9001', $enc['lineas']);
        self::assertContains('Factura: FAC 00001-00001234', $enc['lineas']);
    }

    public function test_encabezado_excel_omite_factura_si_no_hay(): void
    {
        $enc = S::encabezadoExcel([
            [
                'cliente' => 'ACME SA',
                'pedido_codigo' => '9001',
                'factura' => '',
                'fecha_picking' => '18/09/2026',
                'picking_codigo' => 3,
            ],
        ]);

        self::assertSame('PICKING #3', $enc['titulo']);
        foreach ($enc['lineas'] as $linea) {
            self::assertStringNotContainsString('Factura:', $linea);
        }
    }

    public function test_nc_parcial_cubre_la_linea_cuando_la_cantidad_acreditada_alcanza_la_facturada(): void
    {
        self::assertTrue(NotaCreditoReabrePedidoOtFerliSupport::cantidadCubierta(12, 12));
        self::assertFalse(NotaCreditoReabrePedidoOtFerliSupport::cantidadCubierta(6, 12));
        self::assertFalse(NotaCreditoReabrePedidoOtFerliSupport::cantidadCubierta(12, 0));
    }

    public function test_precio_unitario_usa_el_de_los_talles_si_la_cabecera_difiere(): void
    {
        $talle = (object) ['cantidad' => 12, 'precio' => 17400];
        $linea = (object) [
            'precio' => 24000,
            'pedido_combinacion_talles' => [$talle],
        ];

        self::assertSame(17400.0, S::precioUnitarioLinea($linea));
    }

    public function test_precio_unitario_conserva_la_cabecera_si_los_talles_no_coinciden(): void
    {
        $linea = (object) [
            'precio' => 24000,
            'pedido_combinacion_talles' => [
                (object) ['cantidad' => 6, 'precio' => 17400],
                (object) ['cantidad' => 6, 'precio' => 19000],
            ],
        ];

        self::assertSame(24000.0, S::precioUnitarioLinea($linea));
    }

    public function test_precios_por_curva_agrupa_los_talles_por_precio(): void
    {
        $talle = static fn (string $nombre, float $cant, float $precio) => (object) [
            'talle_id' => (int) $nombre,
            'talles' => (object) ['nombre' => $nombre],
            'cantidad' => $cant,
            'precio' => $precio,
        ];
        $linea = (object) [
            'precio' => 68000,
            'pedido_combinacion_talles' => [
                $talle('23', 2, 28500),
                $talle('24', 2, 28500),
                $talle('27', 2, 33000),
                $talle('28', 2, 33000),
            ],
        ];

        $curvas = S::preciosPorCurva($linea);

        self::assertCount(2, $curvas);
        self::assertSame(28500.0, $curvas[0]['precio']);
        self::assertSame(['23' => 2.0, '24' => 2.0], $curvas[0]['medidas']);
        self::assertSame(33000.0, $curvas[1]['precio']);
        self::assertSame(['27' => 2.0, '28' => 2.0], $curvas[1]['medidas']);
    }

    public function test_precios_por_curva_con_un_solo_precio_devuelve_un_grupo(): void
    {
        $linea = (object) [
            'precio' => 68000,
            'pedido_combinacion_talles' => [
                (object) ['talle_id' => 1, 'cantidad' => 2, 'precio' => 40300],
                (object) ['talle_id' => 2, 'cantidad' => 2, 'precio' => 40300],
            ],
        ];

        self::assertCount(1, S::preciosPorCurva($linea));
    }

    public function test_impresion_deja_un_precio_en_una_sola_columna(): void
    {
        $precios = S::preciosParaImpresion([
            ['precio' => 42100.0, 'talles' => ['27', '33'], 'medidas' => ['27' => 1, '33' => 1]],
        ]);

        self::assertSame([['etiqueta' => 'Precio', 'precio' => 42100.0]], $precios);
        self::assertSame(['Precio'], S::etiquetasPrecioImpresion([
            ['precios' => $precios],
        ]));
    }

    public function test_impresion_abre_una_columna_por_tramo_de_precio(): void
    {
        $precios = S::preciosParaImpresion([
            ['precio' => 44800.0, 'talles' => ['40', '34', '35'], 'medidas' => []],
            ['precio' => 42100.0, 'talles' => ['27', '28', '33'], 'medidas' => []],
        ]);

        self::assertSame([
            ['etiqueta' => '27/33', 'precio' => 42100.0],
            ['etiqueta' => '34/40', 'precio' => 44800.0],
        ], $precios);
        self::assertSame(['Precio', '27/33', '34/40'], S::etiquetasPrecioImpresion([
            ['precios' => [['etiqueta' => 'Precio', 'precio' => 50000]]],
            ['precios' => $precios],
        ]));
    }

    public function test_mensaje_ot_asignada_a_otro_pedido(): void
    {
        $msg = S::mensajeOtAsignadaAOtroPedido('30797', '5042', 'CALZADOS LOS GALLEGOS');

        self::assertStringContainsString('30797', $msg);
        self::assertStringContainsString('5042', $msg);
        self::assertStringContainsString('CALZADOS LOS GALLEGOS', $msg);
        self::assertStringContainsString('No se puede usar en otro pedido', $msg);
    }

    public function test_descuentos_modal_toma_el_del_cliente(): void
    {
        $desc = S::descuentosModalFactura(5, [5, 5], [0, 0]);

        self::assertSame(5.0, $desc['descuentopie']);
        self::assertNull($desc['descuentolinea']);
    }

    public function test_descuentos_modal_usa_el_pedido_si_el_cliente_esta_en_cero(): void
    {
        $desc = S::descuentosModalFactura(0, ['5.00', 5], [10, 10]);

        self::assertSame(5.0, $desc['descuentopie']);
        self::assertSame(10.0, $desc['descuentolinea']);
    }

    public function test_descuentos_modal_no_inventa_linea_si_las_combinaciones_difieren(): void
    {
        $desc = S::descuentosModalFactura(0, [5, 8], [10, 12]);

        self::assertSame(0.0, $desc['descuentopie']);
        self::assertNull($desc['descuentolinea']);
    }

    public function test_numeracion_igual_a_la_del_lote_deja_preparar(): void
    {
        $curva = ['35' => 1, '36' => 2, '37' => 3, '38' => 3, '39' => 2, '40' => 1];

        self::assertNull(S::mensajeSiNumeracionSuperaElLote($curva, $curva));
    }

    public function test_sacar_menos_modulos_de_los_que_hay_deja_preparar(): void
    {
        // Lote con 3 módulos (36 pares) y pedido de 2 (24). El resto queda en el lote.
        self::assertNull(S::mensajeSiNumeracionSuperaElLote(
            ['36' => 2, '37' => 4, '38' => 6, '39' => 6, '40' => 4, '41' => 2],
            ['36' => 3, '37' => 6, '38' => 9, '39' => 9, '40' => 6, '41' => 3]
        ));
    }

    public function test_sacar_mas_modulos_de_los_que_hay_rechaza(): void
    {
        $msg = S::mensajeSiNumeracionSuperaElLote(
            ['36' => 4, '37' => 8, '38' => 12, '39' => 12, '40' => 8, '41' => 4],
            ['36' => 3, '37' => 6, '38' => 9, '39' => 9, '40' => 6, '41' => 3]
        );

        self::assertNotNull($msg);
        self::assertStringContainsString('no alcanza', $msg);
        self::assertStringContainsString('36: pide 4, hay 3', $msg);
        self::assertStringContainsString('41: pide 4, hay 3', $msg);
    }

    public function test_numeracion_ignora_talles_en_cero(): void
    {
        self::assertNull(S::mensajeSiNumeracionSuperaElLote(
            ['35' => 2, '36' => 0],
            ['35' => 2, '41' => 0]
        ));
    }

    public function test_curva_distinta_deja_preparar_si_cada_talle_alcanza(): void
    {
        // Pedido 1-2-3-3-2-1 contra lote con otra forma. Abierto o cerrado: hay pares de cada talle.
        self::assertNull(S::mensajeSiNumeracionSuperaElLote(
            ['35' => 1, '36' => 2, '37' => 3, '38' => 3, '39' => 2, '40' => 1],
            ['35' => 15, '36' => 15, '37' => 30, '38' => 45, '39' => 45, '40' => 30]
        ));
    }

    public function test_talle_con_dos_pares_rechaza_si_piden_tres(): void
    {
        $msg = S::mensajeSiNumeracionSuperaElLote(
            ['35' => 3],
            ['35' => 2]
        );

        self::assertNotNull($msg);
        self::assertStringContainsString('no alcanza', $msg);
        self::assertStringContainsString('35: pide 3, hay 2', $msg);
    }

    public function test_modulo_abierto_acepta_curva_distinta_si_cada_talle_alcanza(): void
    {
        // Pedido 5107 NELLIE 3-3-6-9-9-6 contra lote 503388 en 64-A.
        self::assertNull(S::mensajeSiNumeracionSuperaElLote(
            ['35' => 3, '36' => 3, '37' => 6, '38' => 9, '39' => 9, '40' => 6],
            ['35' => 10, '36' => 9, '37' => 19, '38' => 30, '39' => 31, '40' => 21]
        ));
    }

    public function test_rechaza_si_un_talle_pide_de_mas(): void
    {
        $msg = S::mensajeSiNumeracionSuperaElLote(
            ['35' => 3, '36' => 12],
            ['35' => 10, '36' => 9]
        );

        self::assertNotNull($msg);
        self::assertStringContainsString('no alcanza', $msg);
        self::assertStringContainsString('36: pide 12, hay 9', $msg);
    }

    public function test_talle_extra_en_el_lote_no_impide_si_los_pedidos_alcanzan(): void
    {
        self::assertNull(S::mensajeSiNumeracionSuperaElLote(
            ['35' => 1, '36' => 2],
            ['35' => 10, '36' => 9, '37' => 2]
        ));
    }

    public function test_elige_bucket_ot_lote_cero_cuando_hay_saldo_visible(): void
    {
        // Caso real OT 21205 dep 14: saldo en OT (lote=0); consumo viejo en L:codigo no debe ganar.
        $bucket = S::elegirBucketConsumoDesdeSaldos([
            ['lote' => '21205', 'ordentrabajo_id' => 0, 'saldo' => -12.0, 'talles' => []],
            ['lote' => 0, 'ordentrabajo_id' => 21205, 'saldo' => 72.0, 'talles' => ['36' => 72.0]],
        ], '21205', 21205);

        self::assertSame(0, $bucket['lote']);
        self::assertSame(21205, $bucket['ordentrabajo_id']);
        self::assertSame(72.0, $bucket['saldo']);
    }

    public function test_elige_bucket_lote_codigo_si_no_hay_ot_lote_cero(): void
    {
        // Alta cliente STOCK / legacy: stock vive en lote=código.
        $bucket = S::elegirBucketConsumoDesdeSaldos([
            ['lote' => '31135', 'ordentrabajo_id' => 31135, 'saldo' => 8.0, 'talles' => ['37' => 8.0]],
        ], '31135', 31135);

        self::assertSame('31135', $bucket['lote']);
        self::assertSame(31135, $bucket['ordentrabajo_id']);
        self::assertSame(8.0, $bucket['saldo']);
    }

    public function test_elige_bucket_fallback_sin_saldo_prefiere_ot(): void
    {
        $bucket = S::elegirBucketConsumoDesdeSaldos([], '21205', 21205);

        self::assertSame(0, $bucket['lote']);
        self::assertSame(21205, $bucket['ordentrabajo_id']);
        self::assertSame(0.0, $bucket['saldo']);
    }

    public function test_ot_asignada_con_saldo_en_lote_cero_no_toma_el_codigo(): void
    {
        // OT 21205: el alta vigente está en lote 0. Aunque el código tenga saldo, se consume el 0.
        $bucket = S::elegirBucketConsumoDesdeSaldos([
            ['lote' => '21205', 'ordentrabajo_id' => 0, 'saldo' => 50.0, 'talles' => []],
            ['lote' => 0, 'ordentrabajo_id' => 21205, 'saldo' => 72.0, 'talles' => ['36' => 72.0]],
        ], '21205', 21205);

        self::assertSame(0, $bucket['lote']);
        self::assertSame(21205, $bucket['ordentrabajo_id']);
        self::assertSame(72.0, $bucket['saldo']);
    }

    public function test_ot_asignada_sin_saldo_en_lote_cero_toma_el_lote_con_pares(): void
    {
        // OT 30147: la nota de crédito dejó los pares en el lote del código.
        // El lote 0 no tiene saldo; grabar el consumo ahí no netea en Stock por OT.
        $bucket = S::elegirBucketConsumoDesdeSaldos([
            ['lote' => 0, 'ordentrabajo_id' => 30147, 'saldo' => -13.0, 'talles' => []],
            ['lote' => '30147', 'ordentrabajo_id' => 30147, 'saldo' => 13.0, 'talles' => ['35' => 1.0]],
        ], '30147', 30147);

        self::assertSame('30147', $bucket['lote']);
        self::assertSame(30147, $bucket['ordentrabajo_id']);
        self::assertSame(13.0, $bucket['saldo']);
    }

    public function test_no_deja_bajar_si_el_lote_no_tiene_saldo(): void
    {
        $error = S::errorSiBucketNoAlcanza(0, [], 8, ['36' => 1, '37' => 2], '21108', '1');

        self::assertNotNull($error);
        self::assertStringContainsString('21108', $error);
    }

    public function test_no_deja_bajar_un_talle_que_no_alcanza_aunque_el_total_si(): void
    {
        $error = S::errorSiBucketNoAlcanza(
            8,
            ['36' => 1, '37' => 2, '38' => 2, '39' => 2, '40' => 1],
            8,
            ['36' => 2, '37' => 2, '38' => 2, '39' => 1, '40' => 1],
            '21108',
            '1'
        );

        self::assertNotNull($error);
        self::assertStringContainsString('36', $error);
    }

    public function test_deja_bajar_cuando_el_lote_alcanza_total_y_talles(): void
    {
        $error = S::errorSiBucketNoAlcanza(
            8,
            ['36' => 1, '37' => 2, '38' => 2, '39' => 2, '40' => 1],
            8,
            ['36' => 1, '37' => 2, '38' => 2, '39' => 2, '40' => 1],
            '21108',
            '1'
        );

        self::assertNull($error);
    }

    public function test_acota_devolucion_nc_con_emisiones_duplicadas_al_tope_del_pedido(): void
    {
        $grupo = [
            'cantidad' => 96.0,
            'deposito_id' => 1,
            'talles' => [
                ['talle_id' => 20, 'cantidad' => 4.0, 'precio' => 100],
                ['talle_id' => 21, 'cantidad' => 8.0, 'precio' => 100],
                ['talle_id' => 22, 'cantidad' => 12.0, 'precio' => 100],
                ['talle_id' => 23, 'cantidad' => 12.0, 'precio' => 100],
                ['talle_id' => 24, 'cantidad' => 8.0, 'precio' => 100],
                ['talle_id' => 25, 'cantidad' => 4.0, 'precio' => 100],
                // Segunda curva duplicada (venta_emision 2×).
                ['talle_id' => 20, 'cantidad' => 4.0, 'precio' => 100],
                ['talle_id' => 21, 'cantidad' => 8.0, 'precio' => 100],
                ['talle_id' => 22, 'cantidad' => 12.0, 'precio' => 100],
                ['talle_id' => 23, 'cantidad' => 12.0, 'precio' => 100],
                ['talle_id' => 24, 'cantidad' => 8.0, 'precio' => 100],
                ['talle_id' => 25, 'cantidad' => 4.0, 'precio' => 100],
            ],
        ];

        $acotado = S::acotarGrupoDevolucionNcAlPedido($grupo, 48.0);

        self::assertSame(48.0, $acotado['cantidad']);
        self::assertCount(6, $acotado['talles']);
        $porTalle = [];
        foreach ($acotado['talles'] as $talle) {
            $porTalle[(int) $talle['talle_id']] = (float) $talle['cantidad'];
        }
        self::assertSame(4.0, $porTalle[20]);
        self::assertSame(8.0, $porTalle[21]);
        self::assertSame(12.0, $porTalle[22]);
        self::assertSame(12.0, $porTalle[23]);
        self::assertSame(8.0, $porTalle[24]);
        self::assertSame(4.0, $porTalle[25]);
    }

    public function test_acota_devolucion_nc_sin_tope_solo_colapsa_duplicados(): void
    {
        $grupo = [
            'cantidad' => 24.0,
            'deposito_id' => 1,
            'talles' => [
                ['talle_id' => 20, 'cantidad' => 4.0, 'precio' => 50],
                ['talle_id' => 20, 'cantidad' => 4.0, 'precio' => 50],
                ['talle_id' => 21, 'cantidad' => 8.0, 'precio' => 50],
                ['talle_id' => 21, 'cantidad' => 8.0, 'precio' => 50],
            ],
        ];

        $acotado = S::acotarGrupoDevolucionNcAlPedido($grupo, 0.0);

        self::assertSame(24.0, $acotado['cantidad']);
        self::assertCount(2, $acotado['talles']);
    }
}
