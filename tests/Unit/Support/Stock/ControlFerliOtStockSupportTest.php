<?php

namespace Tests\Unit\Support\Stock;

use App\Support\Stock\ControlFerliOtStockSupport;
use App\Support\Ventas\PedidoPickingFerliSupport;
use PHPUnit\Framework\TestCase;

/**
 * Test puro (sin BD): partes del control stock:control-ferli-ot que no leen la base.
 */
class ControlFerliOtStockSupportTest extends TestCase
{
    public function test_residuo_del_reemplazo_excel(): void
    {
        // OT 21214, depósito 1: 72 de alta, 48 consumidos, el CONOT no restó y el ALTAP no repuso.
        $filas = [
            ['concepto' => 'Alta de produccion', 'cantidad' => 72.0],
            ['concepto' => 'Consumo de OT', 'cantidad' => -12.0],
            ['concepto' => 'Consumo de OT', 'cantidad' => -36.0],
            ['concepto' => 'Reemplazo stock Excel Ferli L12 (ALTAP)', 'cantidad' => 0.0],
            ['concepto' => 'Consumo de OT', 'cantidad' => -12.0],
            ['concepto' => 'Devolución NC OT/lote #1', 'cantidad' => 12.0],
        ];

        $r = ControlFerliOtStockSupport::residuoReemplazoExcel($filas);

        self::assertTrue($r['tiene_reemplazo']);
        self::assertSame(24.0, $r['residuo']);
        self::assertSame(24.0, $r['saldo']);
    }

    public function test_conot_que_lleva_a_cero_no_deja_residuo(): void
    {
        $filas = [
            ['concepto' => 'Alta de produccion', 'cantidad' => 60.0],
            ['concepto' => 'Reemplazo stock Excel Ferli L12 (CONOT)', 'cantidad' => -60.0],
            ['concepto' => 'Reemplazo stock Excel Ferli L12 (ALTAP)', 'cantidad' => 36.0],
        ];

        $r = ControlFerliOtStockSupport::residuoReemplazoExcel($filas);

        self::assertSame(0.0, $r['residuo']);
        self::assertSame(36.0, $r['saldo']);
    }

    public function test_bucket_sin_reemplazo(): void
    {
        $r = ControlFerliOtStockSupport::residuoReemplazoExcel([
            ['concepto' => 'Alta de produccion', 'cantidad' => 12.0],
        ]);

        self::assertFalse($r['tiene_reemplazo']);
    }

    public function test_solo_los_errores_cuentan_como_divergencia(): void
    {
        $controles = [
            'reporte_vs_canonico' => ['severidad' => ControlFerliOtStockSupport::SEVERIDAD_ERROR, 'cantidad' => 2],
            'movimiento_sin_talles' => ['severidad' => ControlFerliOtStockSupport::SEVERIDAD_ERROR, 'cantidad' => 1],
            'bucket_negativo' => ['severidad' => ControlFerliOtStockSupport::SEVERIDAD_AVISO, 'cantidad' => 927],
        ];

        self::assertSame(3, ControlFerliOtStockSupport::cantidadDivergencias($controles));
        self::assertSame(0, ControlFerliOtStockSupport::cantidadDivergencias([]));
    }

    public function test_prefijos_de_devolucion_de_consumo(): void
    {
        $prefijos = PedidoPickingFerliSupport::prefijosConceptoReversoConsumo();

        self::assertContains('Devolución NC OT/lote #', $prefijos);
        self::assertContains('Devolución picking #', $prefijos);
        self::assertContains('Devolución NC picking #', $prefijos);
    }

    public function test_ejemplo_legible_sin_json(): void
    {
        $texto = ControlFerliOtStockSupport::formatearEjemplo([
            'id' => 180628,
            'fecha' => '2026-11-17',
            'articulo_id' => 12689,
            'combinacion_id' => 17669,
            'lote' => '30785',
            'ordentrabajo_id' => 30785,
            'deposito_id' => 1,
            'cantidad' => 12,
            'suma_talles' => 11,
            'concepto' => 'Devolución picking #171024',
        ], [
            'articulos' => [12689 => 'ABC123 — Zapatilla demo'],
            'combinaciones' => [17669 => '01 — Negro'],
            'depositos' => [1 => '01 — Planta'],
        ]);

        self::assertStringContainsString('Artículo: ABC123 — Zapatilla demo', $texto);
        self::assertStringContainsString('Combinación: 01 — Negro', $texto);
        self::assertStringContainsString('Depósito: 01 — Planta', $texto);
        self::assertStringContainsString('Movimiento: 180628', $texto);
        self::assertStringContainsString('Fecha: 17/11/2026', $texto);
        self::assertStringContainsString('Cantidad: 12', $texto);
        self::assertStringContainsString('Suma talles: 11', $texto);
        self::assertStringNotContainsString('180.628', $texto);
        self::assertStringNotContainsString('{', $texto);
    }

    public function test_bucket_compuesto_se_expande(): void
    {
        $ejemplo = ControlFerliOtStockSupport::expandirBucketEnEjemplo([
            'bucket' => '12299|16464|OT:21199|D:1',
            'residuo' => 60,
            'saldo' => 2,
        ]);

        self::assertSame(12299, $ejemplo['articulo_id']);
        self::assertSame(16464, $ejemplo['combinacion_id']);
        self::assertSame(21199, $ejemplo['ordentrabajo_id']);
        self::assertSame(1, $ejemplo['deposito_id']);
        self::assertSame('21199', $ejemplo['lote_ot']);
        self::assertArrayNotHasKey('bucket', $ejemplo);
    }

    public function test_detalle_legible_resume_casos(): void
    {
        $detalle = ControlFerliOtStockSupport::detalleLegible([
            'buckets' => 100,
            'controles' => [
                'cabecera_distinta_talles' => [
                    'severidad' => ControlFerliOtStockSupport::SEVERIDAD_ERROR,
                    'descripcion' => 'Movimiento de lote/OT con cantidad distinta de la suma de talles',
                    'cantidad' => 2,
                    'pares' => -24,
                    'ejemplos' => [
                        [
                            'id' => 1,
                            'fecha' => '2026-11-17',
                            'articulo_id' => 10,
                            'combinacion_id' => 20,
                            'deposito_id' => 1,
                            'cantidad' => 12,
                            'suma_talles' => 11,
                            'concepto' => 'Consumo de OT',
                        ],
                    ],
                ],
                'bucket_negativo' => [
                    'severidad' => ControlFerliOtStockSupport::SEVERIDAD_AVISO,
                    'descripcion' => 'Bucket con saldo negativo (oculto en Stock por OT)',
                    'cantidad' => 0,
                    'pares' => 0,
                    'ejemplos' => [],
                ],
            ],
        ], [
            'articulos' => [],
            'combinaciones' => [],
            'depositos' => [],
        ]);

        self::assertStringContainsString('Errores (hay que corregir): 2', $detalle);
        self::assertStringContainsString('[ERROR] Movimiento de lote/OT', $detalle);
        self::assertStringContainsString('1) Artículo: #10', $detalle);
        self::assertStringContainsString('Fecha: 17/11/2026', $detalle);
        self::assertStringContainsString('… y 1 caso más', $detalle);
        self::assertStringNotContainsString('bucket_negativo', $detalle);
    }

    public function test_aviso_con_fecha_en_ejemplo(): void
    {
        $texto = ControlFerliOtStockSupport::formatearEjemplo([
            'bucket' => '12299|16464|OT:21199|D:1',
            'fecha' => '2026-11-20',
            'saldo' => -12,
        ], [
            'articulos' => [12299 => 'SKU — Demo'],
            'combinaciones' => [16464 => '01 — Beige'],
            'depositos' => [1 => '01 — Planta'],
        ]);

        self::assertStringContainsString('Fecha: 20/11/2026', $texto);
        self::assertStringContainsString('Saldo: -12', $texto);
        self::assertStringContainsString('Lote/OT: 21199', $texto);
    }
}
