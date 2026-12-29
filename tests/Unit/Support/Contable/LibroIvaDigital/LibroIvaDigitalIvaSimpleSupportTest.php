<?php

namespace Tests\Unit\Support\Contable\LibroIvaDigital;

use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalConceptoIvacompraSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalIvaSimpleSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalMapeosSupport;
use PHPUnit\Framework\TestCase;

class LibroIvaDigitalIvaSimpleSupportTest extends TestCase
{
    public function test_credito_parea_neto_e_iva_de_la_misma_alicuota(): void
    {
        $acum = [];
        LibroIvaDigitalIvaSimpleSupport::acumularCredito($acum, [
            'concepto_iva_simple' => 3,
            'tasa' => 21,
            'neto' => 100.0,
            'iva' => 0.0,
        ]);
        LibroIvaDigitalIvaSimpleSupport::acumularCredito($acum, [
            'concepto_iva_simple' => 3,
            'tasa' => 21,
            'neto' => 0.0,
            'iva' => 21.0,
        ]);

        $this->assertCount(1, $acum);
        $armado = LibroIvaDigitalIvaSimpleSupport::lineasDesdeAcumuladoCredito($acum);
        $this->assertSame(['3;5;100,00;21,00;21,00;'], $armado['lineas']);
        $this->assertSame(100.0, $armado['detalle'][0]['neto']);
        $this->assertSame(21.0, $armado['detalle'][0]['iva']);
    }

    public function test_concepto_iva_simple_sale_del_nombre_de_gravado_no_del_iva(): void
    {
        $this->assertSame(3, LibroIvaDigitalConceptoIvacompraSupport::conceptoIvaSimpleDesdeNombre('Servicios gravados 21%'));
        $this->assertSame(1, LibroIvaDigitalConceptoIvacompraSupport::conceptoIvaSimpleDesdeNombre('IVA 21%'));
        $this->assertSame(2, LibroIvaDigitalConceptoIvacompraSupport::conceptoIvaSimpleDesdeNombre('Locación de inmueble'));
        $this->assertSame(4, LibroIvaDigitalConceptoIvacompraSupport::conceptoIvaSimpleDesdeNombre('Bienes de uso'));
        $this->assertSame(4, LibroIvaDigitalConceptoIvacompraSupport::conceptoIvaSimpleDesdeNombre('Gravado Bs.de Uso 21'));
        $this->assertSame(4, LibroIvaDigitalConceptoIvacompraSupport::conceptoIvaSimpleDesdeNombre('Iva Bs. Uso 21'));
        $this->assertSame(3, LibroIvaDigitalConceptoIvacompraSupport::conceptoIvaSimpleDesdeNombre('Iva Serv.Dir.21'));
        $this->assertSame(1, LibroIvaDigitalConceptoIvacompraSupport::conceptoIvaSimpleDesdeNombre('Iva Bs.Loc.Dir.21'));
        $this->assertSame(2, LibroIvaDigitalConceptoIvacompraSupport::conceptoIvaSimpleDesdeNombre('Iva Loc.Dir.21'));
    }

    public function test_concepto_iva_simple_prioriza_abreviatura_anita(): void
    {
        $this->assertSame(3, LibroIvaDigitalConceptoIvacompraSupport::resolverConceptoIvaSimple('Gravado al 21%', 'FDS'));
        $this->assertSame(4, LibroIvaDigitalConceptoIvacompraSupport::resolverConceptoIvaSimple('Gravado al 21%', 'FDU'));
        $this->assertSame(2, LibroIvaDigitalConceptoIvacompraSupport::resolverConceptoIvaSimple('Gravado al 21%', 'FNL'));
        $this->assertSame(1, LibroIvaDigitalConceptoIvacompraSupport::resolverConceptoIvaSimple('Iva Serv.Dir.21', 'FDB'));
    }

    public function test_factura_a_con_condicion_cf_va_como_ri(): void
    {
        $this->assertSame(1, LibroIvaDigitalMapeosSupport::tipoSujetoCompradorIvaSimple('5', '001'));
        $this->assertSame(1, LibroIvaDigitalMapeosSupport::tipoSujetoCompradorIvaSimple('5', null, 'A'));
        $this->assertSame(3, LibroIvaDigitalMapeosSupport::tipoSujetoCompradorIvaSimple('5', '006'));
        $this->assertSame(2, LibroIvaDigitalMapeosSupport::tipoSujetoCompradorIvaSimple('6', '001'));

        $armado = LibroIvaDigitalIvaSimpleSupport::debitoDesdeRegistrosLibro([[
            'iva_simple' => [
                'actividad_codigo' => '551022',
                'tipo_sujeto' => 3,
                'restitucion' => false,
            ],
            'cabecera' => ['tipo_comprobante' => '001', 'operaciones_exentas' => 0],
            'alicuotas' => [[
                'neto_gravado' => 100.0,
                'impuesto_liquidado' => 21.0,
                'alicuota_iva' => '0005',
            ]],
        ]]);
        $this->assertSame(1, $armado['detalle'][0]['tipo_sujeto']);
    }

    public function test_prorrateo_global_deja_iva_computable_en_cero(): void
    {
        $acum = [];
        LibroIvaDigitalIvaSimpleSupport::acumularCredito($acum, [
            'concepto' => 1,
            'tasa' => 21,
            'neto' => 100.0,
            'iva' => 21.0,
        ], true);

        $armado = LibroIvaDigitalIvaSimpleSupport::lineasDesdeAcumuladoCredito($acum);
        $this->assertSame(['1;5;100,00;21,00;0,00;'], $armado['lineas']);
        $this->assertSame(0.0, $armado['detalle'][0]['iva_computable']);
    }

    public function test_credito_fn_emite_iva_computable_cero_explicito(): void
    {
        $armado = LibroIvaDigitalIvaSimpleSupport::creditoDesdeRegistrosLibro([
            [
                'iva_simple' => [
                    'restitucion' => false,
                    'abreviatura_tipo' => 'FNS',
                ],
                'cabecera' => [
                    'tipo_comprobante' => '001',
                    'operaciones_exentas' => 0.0,
                    'no_integra_neto' => 0.0,
                    'importe_total' => 121.0,
                ],
                'alicuotas' => [[
                    'neto_gravado' => 100.0,
                    'impuesto_liquidado' => 21.0,
                    'alicuota_iva' => '0005',
                    'concepto_iva_simple' => 3,
                ]],
            ],
        ]);

        $this->assertSame(0.0, $armado['detalle'][0]['iva_computable']);
        $this->assertSame(
            '3;5;100,00;21,00;0,00;',
            LibroIvaDigitalIvaSimpleSupport::lineaCreditoFiscal($armado['detalle'][0]),
        );
    }

    public function test_iva_computable_por_tipo_compra_aplica_coeficiente_indirecto(): void
    {
        $this->assertSame(
            10.5,
            LibroIvaDigitalIvaSimpleSupport::ivaComputablePorTipoCompra('FIB', 21.0, 0.5),
        );
        $this->assertSame(
            8.4,
            LibroIvaDigitalIvaSimpleSupport::ivaComputablePorTipoCompra('ICO', 21.0, 0.4),
        );
        $this->assertSame(
            0.0,
            LibroIvaDigitalIvaSimpleSupport::ivaComputablePorTipoCompra('FNS', 21.0, 0.5),
        );
        $this->assertSame(
            21.0,
            LibroIvaDigitalIvaSimpleSupport::ivaComputablePorTipoCompra('FDB', 21.0, 0.5),
        );
        $this->assertSame(
            0.0,
            LibroIvaDigitalIvaSimpleSupport::ivaComputablePorTipoCompra('FIB', 21.0, 0.5, true),
        );
    }

    public function test_credito_desde_libro_aplica_coeficiente_a_fi(): void
    {
        $armado = LibroIvaDigitalIvaSimpleSupport::creditoDesdeRegistrosLibro([
            [
                'iva_simple' => [
                    'restitucion' => false,
                    'abreviatura_tipo' => 'FIS',
                ],
                'cabecera' => [
                    'tipo_comprobante' => '001',
                    'operaciones_exentas' => 0.0,
                    'no_integra_neto' => 0.0,
                    'importe_total' => 121.0,
                ],
                'alicuotas' => [[
                    'neto_gravado' => 100.0,
                    'impuesto_liquidado' => 21.0,
                    'alicuota_iva' => '0005',
                    'concepto_iva_simple' => 3,
                ]],
            ],
        ], false, 0.8);

        $this->assertCount(1, $armado['detalle']);
        $this->assertSame(21.0, $armado['detalle'][0]['iva']);
        $this->assertSame(16.8, $armado['detalle'][0]['iva_computable']);
        $this->assertSame(
            '3;5;100,00;21,00;16,80;',
            LibroIvaDigitalIvaSimpleSupport::lineaCreditoFiscal($armado['detalle'][0]),
        );
    }

    public function test_resumen_por_concepto_separa_restitucion(): void
    {
        $credito = [[
            'concepto' => 1,
            'neto' => 100.0,
            'iva' => 21.0,
            'iva_computable' => 21.0,
        ]];
        $restitucion = [[
            'concepto' => 1,
            'neto' => 10.0,
            'iva' => 2.1,
        ]];

        $resumen = LibroIvaDigitalIvaSimpleSupport::resumenPorConcepto($credito, $restitucion);
        $this->assertCount(1, $resumen);
        $this->assertSame('Bienes', $resumen[0]['concepto_nombre']);
        $this->assertSame(1, $resumen[0]['renglones_credito']);
        $this->assertSame(1, $resumen[0]['renglones_restitucion']);
        $this->assertSame(100.0, $resumen[0]['neto_gravado']);
        $this->assertSame(10.0, $resumen[0]['neto_restitucion']);
        $this->assertSame(21.0, $resumen[0]['iva_credito']);
        $this->assertSame(2.1, $resumen[0]['iva_restitucion']);
    }

    public function test_debito_desde_libro_incluye_exento_como_tipo_3(): void
    {
        $armado = LibroIvaDigitalIvaSimpleSupport::debitoDesdeRegistrosLibro([
            [
                'iva_simple' => [
                    'actividad_codigo' => '561011',
                    'actividad_nombre' => 'Gastronomía',
                    'tipo_sujeto' => 3,
                    'restitucion' => false,
                ],
                'cabecera' => [
                    'operaciones_exentas' => 1200.00,
                    'no_integra_neto' => 34.56,
                ],
                'alicuotas' => [[
                    'neto_gravado' => 100.0,
                    'impuesto_liquidado' => 21.0,
                    'alicuota_iva' => '0005',
                ]],
            ],
        ]);

        $this->assertCount(2, $armado['detalle']);
        $gravado = null;
        $exento = null;
        foreach ($armado['detalle'] as $fila) {
            if (($fila['tipo_operacion'] ?? '') === '1') {
                $gravado = $fila;
            }
            if (($fila['tipo_operacion'] ?? '') === '3') {
                $exento = $fila;
            }
        }
        $this->assertNotNull($gravado);
        $this->assertNotNull($exento);
        $this->assertSame(100.0, $gravado['neto']);
        $this->assertSame(21.0, $gravado['iva']);
        $this->assertSame(1234.56, $exento['exento']);
        $this->assertSame('561011', $exento['actividad_codigo']);
        $this->assertSame(
            '561011;3;;;;;;1234,56;',
            LibroIvaDigitalIvaSimpleSupport::lineaDebitoFiscal($exento),
        );
    }

    public function test_credito_desde_libro_no_mete_exento_en_el_csv(): void
    {
        $armado = LibroIvaDigitalIvaSimpleSupport::creditoDesdeRegistrosLibro([
            [
                'iva_simple' => ['restitucion' => false],
                'cabecera' => [
                    'tipo_comprobante' => '001',
                    'operaciones_exentas' => 50.0,
                    'no_integra_neto' => 10.0,
                    'importe_total' => 181.0,
                ],
                'alicuotas' => [[
                    'neto_gravado' => 100.0,
                    'impuesto_liquidado' => 21.0,
                    'alicuota_iva' => '0005',
                    'concepto_iva_simple' => 3,
                ]],
            ],
            [
                'iva_simple' => ['restitucion' => false],
                'cabecera' => [
                    'tipo_comprobante' => '011',
                    'operaciones_exentas' => 80.0,
                    'no_integra_neto' => 0.0,
                    'importe_total' => 80.0,
                ],
                'alicuotas' => [],
            ],
        ]);

        $this->assertCount(1, $armado['detalle']);
        $this->assertSame(100.0, $armado['detalle'][0]['neto']);
        $this->assertSame(21.0, $armado['detalle'][0]['iva']);
        $this->assertSame(50.0, $armado['total_exento']);
        $this->assertSame(10.0, $armado['total_no_integra']);
        $this->assertSame(80.0, $armado['total_monotributo']);
    }

    public function test_credito_desde_libro_resta_descuento_exento_negativo(): void
    {
        $armado = LibroIvaDigitalIvaSimpleSupport::creditoDesdeRegistrosLibro([
            [
                'iva_simple' => ['restitucion' => false],
                'cabecera' => [
                    'tipo_comprobante' => '001',
                    'operaciones_exentas' => 100.0,
                    'no_integra_neto' => 0.0,
                    'importe_total' => 221.0,
                ],
                'alicuotas' => [[
                    'neto_gravado' => 100.0,
                    'impuesto_liquidado' => 21.0,
                    'alicuota_iva' => '0005',
                    'concepto_iva_simple' => 1,
                ]],
            ],
            [
                'iva_simple' => ['restitucion' => false],
                'cabecera' => [
                    'tipo_comprobante' => '001',
                    'operaciones_exentas' => -40.0,
                    'no_integra_neto' => 0.0,
                    'importe_total' => 81.0,
                ],
                'alicuotas' => [[
                    'neto_gravado' => 100.0,
                    'impuesto_liquidado' => 21.0,
                    'alicuota_iva' => '0005',
                    'concepto_iva_simple' => 1,
                ]],
            ],
        ]);

        $this->assertSame(60.0, $armado['total_exento']);
    }

    public function test_nota_credito_por_tipo_003_se_resta_como_en_portal(): void
    {
        $armado = LibroIvaDigitalIvaSimpleSupport::creditoDesdeRegistrosLibro([
            [
                'iva_simple' => ['restitucion' => false],
                'cabecera' => ['tipo_comprobante' => '001'],
                'alicuotas' => [[
                    'neto_gravado' => 200.0,
                    'impuesto_liquidado' => 42.0,
                    'alicuota_iva' => '0005',
                    'concepto_iva_simple' => 1,
                ]],
            ],
            [
                'iva_simple' => ['restitucion' => false],
                'cabecera' => ['tipo_comprobante' => '003'],
                'alicuotas' => [[
                    'neto_gravado' => 50.0,
                    'impuesto_liquidado' => 10.5,
                    'alicuota_iva' => '0005',
                    'concepto_iva_simple' => 1,
                ]],
            ],
        ]);

        $this->assertSame(200.0, $armado['total_neto_facturas']);
        $this->assertSame(50.0, $armado['total_neto_nc']);
        $this->assertSame(150.0, $armado['total_neto_portal']);
        $this->assertSame(42.0, $armado['total_iva_facturas']);
        $this->assertSame(10.5, $armado['total_iva_nc']);
        $this->assertSame(31.5, $armado['total_iva_portal']);
    }

    public function test_restitucion_exenta_informa_el_monto_en_el_campo_7(): void
    {
        $armado = LibroIvaDigitalIvaSimpleSupport::debitoDesdeRegistrosLibro([
            [
                'iva_simple' => [
                    'actividad_codigo' => '524120',
                    'actividad_nombre' => 'Estacionamiento',
                    'tipo_sujeto' => 1,
                    'restitucion' => true,
                ],
                'cabecera' => [
                    'operaciones_exentas' => 1500.5,
                ],
                'alicuotas' => [],
            ],
        ]);

        $this->assertCount(1, $armado['detalle_restitucion']);
        $this->assertSame('561012', $armado['detalle_restitucion'][0]['actividad_codigo']);
        $this->assertSame(
            '561012;2;;;;;1500,50;',
            LibroIvaDigitalIvaSimpleSupport::lineaDebitoFiscal($armado['detalle_restitucion'][0], true),
        );
        $this->assertSame(
            '',
            LibroIvaDigitalIvaSimpleSupport::lineaDebitoFiscal([
                'actividad_codigo' => '920009',
                'tipo_operacion' => '2',
                'exento' => 0,
            ], true),
        );
    }

    public function test_factura_b_negativa_resta_el_exento_del_debito(): void
    {
        $armado = LibroIvaDigitalIvaSimpleSupport::debitoDesdeRegistrosLibro([
            [
                'iva_simple' => [
                    'actividad_codigo' => '561012',
                    'tipo_sujeto' => 3,
                    'restitucion' => false,
                ],
                'cabecera' => ['operaciones_exentas' => 1000.0],
                'alicuotas' => [],
            ],
            [
                'iva_simple' => [
                    'actividad_codigo' => '561012',
                    'tipo_sujeto' => 3,
                    'restitucion' => false,
                ],
                'cabecera' => ['operaciones_exentas' => -400.0],
                'alicuotas' => [],
            ],
        ]);

        $this->assertCount(1, $armado['detalle']);
        $this->assertSame(600.0, $armado['detalle'][0]['exento']);
    }
}
