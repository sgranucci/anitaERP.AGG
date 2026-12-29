<?php

namespace Tests\Unit\Support\Contable\LibroIvaDigital;

use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalComprasAlicuotaSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalComprasCuitSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalComprasImportesSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalComprasAnitaArmadoSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalFormatoSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalIdentificacionSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalMapeosSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalValidacionSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalVentasAgrupacionSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalVentasAlicuotaSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalVentasConsumidorFinalSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalVentasFslAnitaArmadoSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalVentasPeriodoSupport;
use PHPUnit\Framework\TestCase;

class LibroIvaDigitalVentasAlicuotaSupportTest extends TestCase
{
    public function test_factura_b_exenta_informa_una_alicuota_cero_y_codigo_e(): void
    {
        $registro = LibroIvaDigitalVentasAlicuotaSupport::asegurarRegistro([
            'cabecera' => $this->cabeceraFacturaBExenta(),
            'alicuotas' => [],
        ]);

        $this->assertSame(1, $registro['cabecera']['cantidad_alicuotas']);
        $this->assertSame('E', $registro['cabecera']['codigo_operacion']);
        $this->assertCount(1, $registro['alicuotas']);
        $this->assertSame('0003', $registro['alicuotas'][0]['alicuota_iva']);
        $this->assertSame(0.0, $registro['alicuotas'][0]['neto_gravado']);
        $this->assertSame(0.0, $registro['alicuotas'][0]['impuesto_liquidado']);
    }

    public function test_archivo_cbte_no_lleva_cantidad_alicuotas_en_cero(): void
    {
        $registro = LibroIvaDigitalVentasAlicuotaSupport::asegurarRegistro([
            'cabecera' => $this->cabeceraFacturaBExenta(),
            'alicuotas' => [],
        ]);
        $linea = LibroIvaDigitalFormatoSupport::registroVentasCbte($registro['cabecera']);
        $alic = LibroIvaDigitalFormatoSupport::registroVentasAlicuota($registro['alicuotas'][0]);

        $this->assertSame(266, strlen($linea));
        $this->assertSame('1', substr($linea, 241, 1));
        $this->assertSame('E', substr($linea, 242, 1));
        $this->assertSame(62, strlen($alic));
        $this->assertSame('0003', substr($alic, 43, 4));
    }

    public function test_factura_c_sigue_sin_alicuotas(): void
    {
        $registro = LibroIvaDigitalVentasAlicuotaSupport::asegurarRegistro([
            'cabecera' => [
                'tipo_comprobante' => '011',
                'punto_venta' => 1,
                'numero_comprobante' => 10,
                'cantidad_alicuotas' => 0,
                'codigo_operacion' => ' ',
            ],
            'alicuotas' => [],
        ]);

        $this->assertSame(0, $registro['cabecera']['cantidad_alicuotas']);
        $this->assertSame([], $registro['alicuotas']);
    }

    public function test_grupo_venta_global_diaria_exenta_consolida_alicuota_cero(): void
    {
        $a = LibroIvaDigitalVentasAlicuotaSupport::asegurarRegistro([
            'cabecera' => $this->cabeceraFacturaBExenta(['numero_comprobante' => 199471, 'importe_total' => 0.01, 'operaciones_exentas' => 0.01]),
            'alicuotas' => [],
        ]);
        $b = LibroIvaDigitalVentasAlicuotaSupport::asegurarRegistro([
            'cabecera' => $this->cabeceraFacturaBExenta(['numero_comprobante' => 199472, 'importe_total' => 0.01, 'operaciones_exentas' => 0.01]),
            'alicuotas' => [],
        ]);

        $grupo = LibroIvaDigitalVentasAgrupacionSupport::consolidarGrupoFacturaB([$a, $b]);

        $this->assertSame(1, $grupo['cabecera']['cantidad_alicuotas']);
        $this->assertSame('E', $grupo['cabecera']['codigo_operacion']);
        $this->assertSame('-VENTA GLOBAL DIARIA-', $grupo['cabecera']['nombre_comprador']);
        $this->assertSame(199471, $grupo['cabecera']['numero_comprobante']);
        $this->assertSame(199472, $grupo['cabecera']['numero_hasta']);
        $this->assertCount(1, $grupo['alicuotas']);
        $this->assertSame('0003', $grupo['alicuotas'][0]['alicuota_iva']);

        $linea = LibroIvaDigitalFormatoSupport::registroVentasCbte($grupo['cabecera']);
        $this->assertSame('1', substr($linea, 241, 1));
    }

    public function test_pes_fuerza_tipo_de_cambio_uno_aunque_la_cotizacion_sea_otra(): void
    {
        $this->assertSame(1.0, LibroIvaDigitalMapeosSupport::tipoCambioArca('PES', 1495.0));
        $this->assertSame(1495.0, LibroIvaDigitalMapeosSupport::tipoCambioArca('DOL', 1495.0));

        $cabecera = $this->cabeceraFacturaBExenta(['tipo_cambio' => 1495.0, 'codigo_moneda' => 'PES']);
        $linea = LibroIvaDigitalFormatoSupport::registroVentasCbte($cabecera);

        $this->assertSame(266, strlen($linea));
        $this->assertSame('PES', substr($linea, 228, 3));
        $this->assertSame('0001000000', substr($linea, 231, 10));
        $this->assertSame(1.0, LibroIvaDigitalFormatoSupport::parseTipoCambio10(substr($linea, 231, 10)));
    }

    public function test_validacion_detecta_tipo_de_cambio_distinto_de_uno_en_pes(): void
    {
        $linea = LibroIvaDigitalFormatoSupport::registroVentasCbte($this->cabeceraFacturaBExenta());
        $lineaMala = substr($linea, 0, 231).'1495000000'.substr($linea, 241);
        $avisos = LibroIvaDigitalValidacionSupport::validar([
            'ventas' => [
                'ventas_cbte' => $lineaMala,
                'ventas_alicuotas' => '',
                'resumen' => ['comprobantes' => 1, 'alicuotas' => 0, 'comprobantes_con_alicuotas' => 0, 'total_iva' => 0],
            ],
            'compras' => ['resumen' => ['comprobantes' => 0]],
            'iva_simple' => ['resumen' => ['total_iva_debito' => 0, 'sin_actividad_arca' => 0, 'total_iva_credito' => 0, 'renglones_credito' => 0]],
        ]);

        $this->assertNotEmpty($avisos);
        $hayTipoCambio = false;
        foreach ($avisos as $aviso) {
            if (str_contains($aviso, 'tipo de cambio')) {
                $hayTipoCambio = true;
                break;
            }
        }
        $this->assertTrue($hayTipoCambio, implode("\n", $avisos));
    }

    public function test_grupo_mixto_descarta_alicuota_cero_dummy(): void
    {
        $exenta = LibroIvaDigitalVentasAlicuotaSupport::asegurarRegistro([
            'cabecera' => $this->cabeceraFacturaBExenta(['numero_comprobante' => 10, 'importe_total' => 0.01, 'operaciones_exentas' => 0.01]),
            'alicuotas' => [],
        ]);
        $gravada = [
            'cabecera' => $this->cabeceraFacturaBExenta([
                'numero_comprobante' => 11,
                'importe_total' => 121.0,
                'operaciones_exentas' => 0.0,
                'cantidad_alicuotas' => 1,
                'codigo_operacion' => ' ',
            ]),
            'alicuotas' => [[
                'tipo_comprobante' => '006',
                'punto_venta' => 11,
                'numero_comprobante' => 11,
                'neto_gravado' => 100.0,
                'alicuota_iva' => '0005',
                'impuesto_liquidado' => 21.0,
            ]],
        ];

        $grupo = LibroIvaDigitalVentasAgrupacionSupport::consolidarGrupoFacturaB([$exenta, $gravada]);

        $this->assertSame(1, $grupo['cabecera']['cantidad_alicuotas']);
        $this->assertSame(' ', $grupo['cabecera']['codigo_operacion']);
        $this->assertSame('0005', $grupo['alicuotas'][0]['alicuota_iva']);
    }

    public function test_rmv_mapea_factura_b_con_documento_89_como_anita(): void
    {
        $this->assertSame('006', LibroIvaDigitalMapeosSupport::tipoComprobanteVentas('RMV', 'Z', 'RMV'));
        $this->assertSame('006', LibroIvaDigitalMapeosSupport::tipoComprobanteVentas('001', 'B', 'FAC'));
        $this->assertTrue(LibroIvaDigitalMapeosSupport::esRmv('RMV'));
        $this->assertFalse(LibroIvaDigitalMapeosSupport::esRmv('IZV'));

        $comprador = LibroIvaDigitalMapeosSupport::compradorRmv('Venta expendedoras');
        $this->assertSame('89', $comprador['codigo_documento']);
        $this->assertSame('1', $comprador['numero_identificacion']);
        $this->assertSame('Venta expendedoras', $comprador['nombre']);
    }

    public function test_factura_t_turiva_se_detecta_y_mapea_a_195(): void
    {
        $this->assertSame('T', LibroIvaDigitalMapeosSupport::letraDesdeCodigoVenta('FAC T 00128-00000155'));
        $this->assertSame('195', LibroIvaDigitalMapeosSupport::tipoComprobanteVentas('001', 'T', 'FAC'));
        $this->assertSame('196', LibroIvaDigitalMapeosSupport::tipoComprobanteVentas('002', 'T', 'NDB'));
        $this->assertSame('197', LibroIvaDigitalMapeosSupport::tipoComprobanteVentas('003', 'T', 'NCD'));
        $this->assertTrue(LibroIvaDigitalMapeosSupport::esLetraTuriva('T'));
        $this->assertTrue(LibroIvaDigitalMapeosSupport::esTipoTuriva('195'));
        $this->assertTrue(LibroIvaDigitalMapeosSupport::esTipoTuriva('196'));
        $this->assertTrue(LibroIvaDigitalMapeosSupport::esTipoTuriva('197'));
        $this->assertTrue(LibroIvaDigitalMapeosSupport::esCodigoVentaTuriva('FAC T 00128-00000155'));
        $this->assertTrue(LibroIvaDigitalMapeosSupport::esCodigoVentaTuriva('NCD T 00128-00000001'));
        $this->assertFalse(LibroIvaDigitalMapeosSupport::esCodigoVentaTuriva('FAC A 00001-00000001'));
        $this->assertFalse(LibroIvaDigitalMapeosSupport::esCodigoVentaTuriva('FAC B 00001-00000001'));
        $this->assertFalse(LibroIvaDigitalMapeosSupport::esTipoTuriva('001'));
        $this->assertFalse(LibroIvaDigitalMapeosSupport::esLetraTuriva('B'));
    }

    public function test_cuit_desde_leyenda_import_pxsol(): void
    {
        $this->assertSame(
            '30715375482',
            LibroIvaDigitalIdentificacionSupport::cuitDesdeLeyenda(
                'Importación ARCA FAC A 00127-00001107 CUIT 30715375482',
            ),
        );
        $this->assertSame(
            '30660806977',
            LibroIvaDigitalIdentificacionSupport::cuitDesdeLeyenda(
                'Importación ARCA FAC A 00127-00001106 CUIT 30660806977',
            ),
        );
        $this->assertSame('', LibroIvaDigitalIdentificacionSupport::cuitDesdeLeyenda('Sin dato fiscal'));
        $this->assertSame('', LibroIvaDigitalIdentificacionSupport::cuitDesdeLeyenda('CUIT 123'));
        $this->assertTrue(LibroIvaDigitalVentasConsumidorFinalSupport::letraExigeCuit('A'));
        $this->assertTrue(LibroIvaDigitalVentasConsumidorFinalSupport::letraExigeCuit('M'));
        $this->assertFalse(LibroIvaDigitalVentasConsumidorFinalSupport::letraExigeCuit('B'));
    }

    public function test_fbi_fsl_mapean_factura_b_sin_cae_informables(): void
    {
        $this->assertSame('006', LibroIvaDigitalMapeosSupport::tipoComprobanteVentas('FBI', 'B', 'FBI'));
        $this->assertSame('006', LibroIvaDigitalMapeosSupport::tipoComprobanteVentas('FSL', 'B', 'FSL'));
        $this->assertTrue(LibroIvaDigitalMapeosSupport::esSinCaeInformable('RMV'));
        $this->assertTrue(LibroIvaDigitalMapeosSupport::esSinCaeInformable('FBI'));
        $this->assertTrue(LibroIvaDigitalMapeosSupport::esSinCaeInformable('FSL'));
        $this->assertFalse(LibroIvaDigitalMapeosSupport::esSinCaeInformable('IZV'));
        $this->assertTrue(LibroIvaDigitalMapeosSupport::esFbiOFsl('FBI'));
        $this->assertTrue(LibroIvaDigitalMapeosSupport::esFbiOFsl('FSL'));
        $this->assertFalse(LibroIvaDigitalMapeosSupport::esFbiOFsl('RMV'));
        $this->assertSame(
            ['RMV', 'FBI', 'FSL'],
            LibroIvaDigitalMapeosSupport::abreviaturasSinCaeInformables(),
        );
    }

    public function test_fsl_anita_arma_factura_b_exenta_tipo_006(): void
    {
        $fila = [
            'ven_tipo' => 'FSL',
            'ven_letra' => 'B',
            'ven_sucursal' => '14',
            'ven_nro' => '6903',
            'ven_fecha' => '20260801',
            'ven_fecha_vto' => '20260801',
            'ven_monto' => '81952440.34',
            'ven_exento' => '81952440.34',
            'ven_gravado' => '0',
            'ven_impuesto1' => '0',
            'ven_nombre_cliente' => 'Venta maquinas',
        ];

        $reg = LibroIvaDigitalVentasFslAnitaArmadoSupport::armarRegistroLibro($fila, false);
        $this->assertNotNull($reg);
        $this->assertSame('006', $reg['cabecera']['tipo_comprobante']);
        $this->assertSame(14, $reg['cabecera']['punto_venta']);
        $this->assertSame(6903, $reg['cabecera']['numero_comprobante']);
        $this->assertSame('E', $reg['cabecera']['codigo_operacion']);
        $this->assertEqualsWithDelta(81952440.34, $reg['cabecera']['importe_total'], 0.01);
        $this->assertEqualsWithDelta(81952440.34, $reg['cabecera']['operaciones_exentas'], 0.01);
        $this->assertSame('99', $reg['cabecera']['codigo_documento']);
        $this->assertSame('0', $reg['cabecera']['numero_identificacion']);

        $exento = LibroIvaDigitalVentasFslAnitaArmadoSupport::filaIvaSimpleExento($fila);
        $this->assertNotNull($exento);
        $this->assertSame('920009', $exento['actividad_codigo']);
        $this->assertSame('3', $exento['tipo_operacion']);
        $this->assertEqualsWithDelta(81952440.34, $exento['exento'], 0.01);
        $this->assertSame('14|6903', LibroIvaDigitalVentasFslAnitaArmadoSupport::claveDesdeFilaAnita($fila));
    }

    public function test_fsl_anita_sin_sucursal_usa_punto_venta_default(): void
    {
        $fila = [
            'ven_tipo' => 'FSL',
            'ven_nro' => '100',
            'ven_fecha' => '20260715',
            'ven_exento' => '500.50',
            'ven_nombre_cliente' => 'Sala de máquinas',
        ];

        $this->assertNull(LibroIvaDigitalVentasFslAnitaArmadoSupport::armarRegistroLibro($fila, false));
        $reg = LibroIvaDigitalVentasFslAnitaArmadoSupport::armarRegistroLibro($fila, false, 14);
        $this->assertNotNull($reg);
        $this->assertSame(14, $reg['cabecera']['punto_venta']);
        $this->assertSame(100, $reg['cabecera']['numero_comprobante']);
        $this->assertSame('99', $reg['cabecera']['codigo_documento']);
        $this->assertNotNull(LibroIvaDigitalVentasFslAnitaArmadoSupport::filaIvaSimpleExento($fila, false, 14));
        $this->assertNull(LibroIvaDigitalVentasFslAnitaArmadoSupport::filaIvaSimpleExento($fila));
    }

    public function test_fsl_anita_reintegro_neto_conserva_signo_y_marca_restitucion(): void
    {
        $fila = [
            'ven_tipo' => 'FSL',
            'ven_letra' => 'B',
            'ven_sucursal' => '39',
            'ven_nro' => '7248',
            'ven_fecha' => '20260814',
            'ven_exento' => '-58691547.80',
            'ven_monto' => '-58691547.80',
            'ven_nombre_cliente' => 'Venta maquinas',
        ];

        $reg = LibroIvaDigitalVentasFslAnitaArmadoSupport::armarRegistroLibro($fila, false);
        $this->assertNotNull($reg);
        $this->assertEqualsWithDelta(-58691547.80, $reg['cabecera']['importe_total'], 0.01);
        $this->assertEqualsWithDelta(-58691547.80, $reg['cabecera']['operaciones_exentas'], 0.01);
        $this->assertTrue($reg['iva_simple']['restitucion']);

        $exento = LibroIvaDigitalVentasFslAnitaArmadoSupport::filaIvaSimpleExento($fila);
        $this->assertNotNull($exento);
        $this->assertTrue($exento['restitucion']);
        $this->assertSame('2', $exento['tipo_operacion']);
        $this->assertEqualsWithDelta(-58691547.80, $exento['exento'], 0.01);
    }

    public function test_fecha_jornada_usa_jornada_y_cae_si_falta(): void
    {
        $this->assertSame(
            '20260731',
            LibroIvaDigitalVentasPeriodoSupport::fechaYmd('2026-07-31', '2026-08-01', true),
        );
        $this->assertSame(
            '20260801',
            LibroIvaDigitalVentasPeriodoSupport::fechaYmd('2026-07-31', '2026-08-01', false),
        );
        $this->assertSame(
            '20260801',
            LibroIvaDigitalVentasPeriodoSupport::fechaYmd(null, '2026-08-01', true),
        );
    }

    public function test_compra_ico_sin_cuit_resuelve_total_coin_y_fiserv(): void
    {
        $this->assertTrue(LibroIvaDigitalComprasCuitSupport::esCuitValido(LibroIvaDigitalComprasCuitSupport::CUIT_TOTAL_COIN));
        $this->assertTrue(LibroIvaDigitalComprasCuitSupport::esCuitValido(LibroIvaDigitalComprasCuitSupport::CUIT_FISERV));

        $this->assertSame(
            LibroIvaDigitalComprasCuitSupport::CUIT_TOTAL_COIN,
            LibroIvaDigitalComprasCuitSupport::resolver('0', 'TOTAL COIN MAQUINAS 10231/0'),
        );
        $this->assertSame(
            LibroIvaDigitalComprasCuitSupport::CUIT_FISERV,
            LibroIvaDigitalComprasCuitSupport::resolver('', 'MEDIO DE COBRO FISE 10233/0'),
        );

        $registro = LibroIvaDigitalComprasAlicuotaSupport::asegurarRegistro([
            'cabecera' => [
                'tipo_comprobante' => '002',
                'punto_venta' => 0,
                'numero_comprobante' => 15320,
                'codigo_documento' => '80',
                'numero_identificacion' => '0',
                'nombre_vendedor' => 'TOTAL COIN MAQUINAS 10231/0',
                'cantidad_alicuotas' => 0,
                'codigo_operacion' => ' ',
                'operaciones_exentas' => 100.0,
            ],
            'alicuotas' => [],
        ]);

        $this->assertSame(LibroIvaDigitalComprasCuitSupport::CUIT_TOTAL_COIN, $registro['cabecera']['numero_identificacion']);
        $this->assertSame(LibroIvaDigitalComprasCuitSupport::CUIT_TOTAL_COIN, $registro['alicuotas'][0]['numero_identificacion']);
        $this->assertSame('80', $registro['cabecera']['codigo_documento']);
        $this->assertSame(1, $registro['cabecera']['punto_venta']);
    }

    public function test_compra_ico_resuelve_mercado_pago_afip_arba_y_visa(): void
    {
        $this->assertSame(
            LibroIvaDigitalComprasCuitSupport::CUIT_MERCADO_PAGO,
            LibroIvaDigitalComprasCuitSupport::resolver('', 'MERCADO PAGO        15161/0'),
        );
        $this->assertSame(
            LibroIvaDigitalComprasCuitSupport::CUIT_AFIP,
            LibroIvaDigitalComprasCuitSupport::resolver('0', 'AFIP'),
        );
        $this->assertSame(
            LibroIvaDigitalComprasCuitSupport::CUIT_ARBA,
            LibroIvaDigitalComprasCuitSupport::resolver('', 'ARBA'),
        );
        $this->assertSame(
            LibroIvaDigitalComprasCuitSupport::CUIT_MUNICIPALIDAD_AVELLANEDA,
            LibroIvaDigitalComprasCuitSupport::resolver('', 'MUNICIPALIDAD DE AVELLANEDA'),
        );
        $this->assertSame(
            LibroIvaDigitalComprasCuitSupport::CUIT_VISA_PRISMA,
            LibroIvaDigitalComprasCuitSupport::resolver('', 'VISA CORPORATE'),
        );

        $registro = LibroIvaDigitalComprasAlicuotaSupport::asegurarRegistro([
            'cabecera' => [
                'tipo_comprobante' => '002',
                'punto_venta' => 1,
                'numero_comprobante' => 15403,
                'codigo_documento' => '80',
                'numero_identificacion' => '0',
                'nombre_vendedor' => 'MERCADO PAGO        15161/0',
                'cantidad_alicuotas' => 0,
                'codigo_operacion' => ' ',
                'operaciones_exentas' => 100.0,
            ],
            'alicuotas' => [],
        ]);

        $this->assertSame('80', $registro['cabecera']['codigo_documento']);
        $this->assertSame(LibroIvaDigitalComprasCuitSupport::CUIT_MERCADO_PAGO, $registro['cabecera']['numero_identificacion']);
        $this->assertTrue(LibroIvaDigitalComprasCuitSupport::tieneCuitVendedor($registro));
    }

    public function test_compra_sin_cuit_ni_alias_usa_documento_99(): void
    {
        $registro = LibroIvaDigitalComprasAlicuotaSupport::asegurarRegistro([
            'cabecera' => [
                'tipo_comprobante' => '002',
                'punto_venta' => 1,
                'numero_comprobante' => 1,
                'codigo_documento' => '80',
                'numero_identificacion' => '0',
                'nombre_vendedor' => 'ICO BANCARIO SIN ALIAS 999/0',
                'cantidad_alicuotas' => 0,
                'codigo_operacion' => ' ',
                'operaciones_exentas' => 50.0,
            ],
            'alicuotas' => [],
        ]);

        $this->assertSame('99', $registro['cabecera']['codigo_documento']);
        $this->assertSame('0', $registro['cabecera']['numero_identificacion']);
        $this->assertSame('99', $registro['alicuotas'][0]['codigo_documento']);
        $this->assertFalse(LibroIvaDigitalComprasCuitSupport::tieneCuitVendedor($registro));
    }

    public function test_identificacion_80_o_96_con_cero_pasa_a_99(): void
    {
        $this->assertSame(
            ['codigo_documento' => '99', 'numero_identificacion' => '0'],
            LibroIvaDigitalIdentificacionSupport::asegurar('80', '0'),
        );
        $this->assertSame(
            ['codigo_documento' => '99', 'numero_identificacion' => '0'],
            LibroIvaDigitalIdentificacionSupport::asegurar('96', ''),
        );
        $this->assertSame(
            ['codigo_documento' => '80', 'numero_identificacion' => '30711942838'],
            LibroIvaDigitalIdentificacionSupport::asegurar('80', '30711942838'),
        );
        $this->assertSame(
            ['codigo_documento' => '99', 'numero_identificacion' => '0'],
            LibroIvaDigitalIdentificacionSupport::asegurar('99', '0'),
        );
    }

    public function test_compra_factura_a_exenta_informa_alicuota_cero(): void
    {
        $registro = LibroIvaDigitalComprasAlicuotaSupport::asegurarRegistro([
            'cabecera' => [
                'tipo_comprobante' => '001',
                'punto_venta' => 151,
                'numero_comprobante' => 427352,
                'codigo_documento' => '80',
                'numero_identificacion' => '30682737650',
                'cantidad_alicuotas' => 0,
                'codigo_operacion' => ' ',
                'operaciones_exentas' => 20418928.23,
            ],
            'alicuotas' => [],
        ]);

        $this->assertSame(1, $registro['cabecera']['cantidad_alicuotas']);
        $this->assertSame('E', $registro['cabecera']['codigo_operacion']);
        $this->assertSame('0003', $registro['alicuotas'][0]['alicuota_iva']);
        $this->assertSame('80', $registro['alicuotas'][0]['codigo_documento']);
        $this->assertSame('30682737650', $registro['alicuotas'][0]['numero_identificacion']);
    }

    public function test_compra_punto_venta_cero_pasa_a_uno(): void
    {
        $registro = LibroIvaDigitalComprasAlicuotaSupport::asegurarRegistro([
            'cabecera' => [
                'tipo_comprobante' => '002',
                'punto_venta' => 0,
                'numero_comprobante' => 15348,
                'codigo_documento' => '80',
                'numero_identificacion' => '30500010084',
                'cantidad_alicuotas' => 1,
                'codigo_operacion' => ' ',
            ],
            'alicuotas' => [[
                'tipo_comprobante' => '002',
                'punto_venta' => 0,
                'numero_comprobante' => 15348,
                'neto_gravado' => 100.0,
                'alicuota_iva' => '0005',
                'impuesto_liquidado' => 21.0,
            ]],
        ]);

        $this->assertSame(1, $registro['cabecera']['punto_venta']);
        $this->assertSame(1, $registro['alicuotas'][0]['punto_venta']);
        $linea = LibroIvaDigitalFormatoSupport::registroComprasCbte(array_merge(
            $this->cabeceraCompraMinima(),
            $registro['cabecera'],
        ));
        $this->assertSame(325, strlen($linea));
        $this->assertSame('00001', substr($linea, 11, 5));
    }

    public function test_compra_factura_c_sigue_sin_alicuotas(): void
    {
        $registro = LibroIvaDigitalComprasAlicuotaSupport::asegurarRegistro([
            'cabecera' => [
                'tipo_comprobante' => '011',
                'punto_venta' => 3,
                'numero_comprobante' => 10,
                'importe_total' => 500000.0,
                'cantidad_alicuotas' => 0,
                'codigo_operacion' => ' ',
            ],
            'alicuotas' => [],
        ]);

        $this->assertSame(0, $registro['cabecera']['cantidad_alicuotas']);
        $this->assertSame([], $registro['alicuotas']);
        $this->assertEqualsWithDelta(500000.0, $registro['cabecera']['no_integra_neto'], 0.001);
    }

    public function test_compra_factura_b_exenta_no_informa_alicuotas(): void
    {
        $registro = LibroIvaDigitalComprasAlicuotaSupport::asegurarRegistro([
            'cabecera' => [
                'tipo_comprobante' => '006',
                'punto_venta' => 1,
                'numero_comprobante' => 124278,
                'codigo_documento' => '80',
                'numero_identificacion' => '30648839088',
                'importe_total' => 3563158.51,
                'operaciones_exentas' => 3563158.51,
                'cantidad_alicuotas' => 1,
                'codigo_operacion' => 'E',
            ],
            'alicuotas' => [[
                'tipo_comprobante' => '006',
                'punto_venta' => 1,
                'numero_comprobante' => 124278,
                'neto_gravado' => 0.0,
                'alicuota_iva' => '0003',
                'impuesto_liquidado' => 0.0,
            ]],
        ]);

        $this->assertSame(0, $registro['cabecera']['cantidad_alicuotas']);
        $this->assertSame([], $registro['alicuotas']);
        $this->assertEqualsWithDelta(3563158.51, $registro['cabecera']['importe_total'], 0.001);
        $this->assertEqualsWithDelta(3563158.51, $registro['cabecera']['operaciones_exentas'], 0.001);
    }

    public function test_cuit_vendedor_igual_informante_se_detecta(): void
    {
        $registro = [
            'cabecera' => [
                'codigo_documento' => '80',
                'numero_identificacion' => '30-68240367-1',
            ],
            'alicuotas' => [],
        ];
        $this->assertTrue(LibroIvaDigitalComprasCuitSupport::esCuitInformante($registro, '30682403671'));
        $this->assertFalse(LibroIvaDigitalComprasCuitSupport::esCuitInformante($registro, '30710310862'));
    }

    public function test_cuit_vendedor_con_mas_de_once_digitos_queda_en_11(): void
    {
        $this->assertSame(
            '30525390086',
            LibroIvaDigitalIdentificacionSupport::cuitOnceDigitos('0030525390086'),
        );
        $this->assertSame(
            ['codigo_documento' => '80', 'numero_identificacion' => '30525390086'],
            LibroIvaDigitalIdentificacionSupport::asegurar('80', '0030525390086'),
        );
        $this->assertSame(
            '30525390086',
            LibroIvaDigitalComprasCuitSupport::resolver('30-52539008-6 extra 99', ''),
        );
    }

    public function test_compra_impuesto_en_alicuota_cero_pasa_a_otros_tributos(): void
    {
        // Caso BBVA: gravado 21% + «IMPUESTO A LOS DEB Y CRED» mal puesto en 0003.
        $registro = LibroIvaDigitalComprasAlicuotaSupport::asegurarRegistro([
            'cabecera' => [
                'tipo_comprobante' => '001',
                'punto_venta' => 1,
                'numero_comprobante' => 300426,
                'codigo_documento' => '80',
                'numero_identificacion' => '30500003193',
                'importe_total' => 10598.35,
                'credito_fiscal_computable' => 10287.05,
                'cantidad_alicuotas' => 2,
            ],
            'alicuotas' => [
                [
                    'tipo_comprobante' => '001',
                    'punto_venta' => 1,
                    'numero_comprobante' => 300426,
                    'neto_gravado' => 311.3,
                    'alicuota_iva' => '0005',
                    'impuesto_liquidado' => 56.6,
                ],
                [
                    'tipo_comprobante' => '001',
                    'punto_venta' => 1,
                    'numero_comprobante' => 300426,
                    'neto_gravado' => 0.0,
                    'alicuota_iva' => '0003',
                    'impuesto_liquidado' => 10230.45,
                ],
            ],
        ]);

        $this->assertCount(1, $registro['alicuotas']);
        $this->assertSame('0005', $registro['alicuotas'][0]['alicuota_iva']);
        $this->assertEqualsWithDelta(56.6, $registro['alicuotas'][0]['impuesto_liquidado'], 0.001);
        $this->assertEqualsWithDelta(56.6, $registro['cabecera']['credito_fiscal_computable'], 0.001);
        $this->assertEqualsWithDelta(10230.45, $registro['cabecera']['otros_tributos'], 0.001);
        $this->assertEqualsWithDelta(
            0.0,
            LibroIvaDigitalComprasImportesSupport::residualCabecera(
                $registro['cabecera'],
                $registro['alicuotas'],
            ),
            0.02,
        );
    }

    public function test_descuento_gravado_netea_el_neto_y_cierra_la_alicuota(): void
    {
        $neto = LibroIvaDigitalComprasImportesSupport::absolutoInformable(1503418.05 + (-559911.93));
        $iva = 198136.30;
        $this->assertEqualsWithDelta(943506.12, $neto, 0.001);
        $this->assertEqualsWithDelta(198136.29, round($neto * 0.21, 2), 0.02);

        $registro = LibroIvaDigitalComprasAlicuotaSupport::asegurarRegistro([
            'cabecera' => [
                'tipo_comprobante' => '001',
                'punto_venta' => 607,
                'numero_comprobante' => 438695,
                'codigo_documento' => '80',
                'numero_identificacion' => '30525390086',
                'importe_total' => 1240422.80,
                'no_integra_neto' => 67442.35,
                'percepciones_iva' => 28305.19,
                'percepciones_iibb' => 3032.84,
                'cantidad_alicuotas' => 1,
            ],
            'alicuotas' => [[
                'tipo_comprobante' => '001',
                'punto_venta' => 607,
                'numero_comprobante' => 438695,
                'neto_gravado' => $neto,
                'alicuota_iva' => '0005',
                'impuesto_liquidado' => $iva,
            ]],
        ]);

        $residual = LibroIvaDigitalComprasImportesSupport::residualCabecera(
            $registro['cabecera'],
            $registro['alicuotas'],
        );
        $this->assertEqualsWithDelta(0.0, $residual, 0.02);
    }

    public function test_descuento_exento_mayor_al_no_gravado_conserva_signo_y_cierra_total(): void
    {
        $registro = LibroIvaDigitalComprasAlicuotaSupport::asegurarRegistro([
            'cabecera' => [
                'tipo_comprobante' => '001',
                'punto_venta' => 9904,
                'numero_comprobante' => 2691570,
                'codigo_documento' => '80',
                'numero_identificacion' => '30535324183',
                'importe_total' => 22170271.01,
                'no_integra_neto' => 0.0,
                'operaciones_exentas' => LibroIvaDigitalComprasImportesSupport::importeNeteado(3457361.80 + (-70425644.38)),
                'percepciones_iva' => 1315819.72,
                'cantidad_alicuotas' => 2,
            ],
            'alicuotas' => [
                [
                    'tipo_comprobante' => '001',
                    'punto_venta' => 9904,
                    'numero_comprobante' => 2691570,
                    'neto_gravado' => 43860657.17,
                    'alicuota_iva' => '0006',
                    'impuesto_liquidado' => 11842377.44,
                ],
                [
                    'tipo_comprobante' => '001',
                    'punto_venta' => 9904,
                    'numero_comprobante' => 2691570,
                    'neto_gravado' => 26545206.00,
                    'alicuota_iva' => '0005',
                    'impuesto_liquidado' => 5574493.26,
                ],
            ],
        ]);

        $this->assertLessThan(0.0, $registro['cabecera']['operaciones_exentas']);
        $this->assertEqualsWithDelta(
            0.0,
            LibroIvaDigitalComprasImportesSupport::residualCabecera($registro['cabecera'], $registro['alicuotas']),
            0.02,
        );
    }

    public function test_iva_10_5_con_neto_etiquetado_21_se_reubica(): void
    {
        $registro = LibroIvaDigitalComprasAlicuotaSupport::asegurarRegistro([
            'cabecera' => [
                'tipo_comprobante' => '002',
                'punto_venta' => 0,
                'numero_comprobante' => 15321,
                'codigo_documento' => '80',
                'numero_identificacion' => '30500010084',
                'importe_total' => 18010232.91,
                'percepciones_iva' => 241186.94,
                'percepciones_iibb' => 1607.91,
                'cantidad_alicuotas' => 2,
            ],
            'alicuotas' => [
                [
                    'tipo_comprobante' => '002',
                    'punto_venta' => 0,
                    'numero_comprobante' => 15321,
                    'neto_gravado' => 0.0,
                    'alicuota_iva' => '0004',
                    'impuesto_liquidado' => 1688308.59,
                ],
                [
                    'tipo_comprobante' => '002',
                    'punto_venta' => 0,
                    'numero_comprobante' => 15321,
                    'neto_gravado' => 16079129.47,
                    'alicuota_iva' => '0005',
                    'impuesto_liquidado' => 0.0,
                ],
            ],
        ]);

        $this->assertCount(1, $registro['alicuotas']);
        $this->assertSame('0004', $registro['alicuotas'][0]['alicuota_iva']);
        $this->assertEqualsWithDelta(16079129.47, $registro['alicuotas'][0]['neto_gravado'], 0.02);
        $this->assertEqualsWithDelta(1688308.59, $registro['alicuotas'][0]['impuesto_liquidado'], 0.02);
        $this->assertEqualsWithDelta(
            1688308.59,
            round($registro['alicuotas'][0]['neto_gravado'] * 10.5 / 100, 2),
            0.02,
        );
        $this->assertEqualsWithDelta(
            0.0,
            LibroIvaDigitalComprasImportesSupport::residualCabecera($registro['cabecera'], $registro['alicuotas']),
            0.02,
        );
    }

    public function test_sirtac_de_medio_de_cobro_va_a_otros_tributos(): void
    {
        $this->assertTrue(
            LibroIvaDigitalComprasImportesSupport::esRetencionMedioCobro(
                611,
                'RETENCIONES SIRTAC',
                'MEDIO DE COBRO FISE 15101/0',
            ),
        );
        $this->assertFalse(
            LibroIvaDigitalComprasImportesSupport::esRetencionMedioCobro(
                611,
                'RETENCIONES SIRTAC',
                'BANCO MACRO NUEVAS',
            ),
        );
        $this->assertSame(
            'otros',
            LibroIvaDigitalComprasImportesSupport::destinoRubroLid(611, 'RETENCIONES SIRTAC', 'N', 'MEDIO DE COBRO FISE'),
        );
        $this->assertSame(
            'no_integra',
            LibroIvaDigitalComprasImportesSupport::destinoRubroLid(611, 'RETENCIONES SIRTAC', 'N', 'BANCO MACRO'),
        );
    }

    public function test_conversion_a_pesos_conserva_el_neto_cargado(): void
    {
        $neto = round(48.27 * 1495, 2);
        $iva = round(10.14 * 1495, 2);
        $registro = LibroIvaDigitalComprasImportesSupport::reconciliarAlicuotasRedondeo([
            'cabecera' => [
                'importe_total' => round(58.41 * 1495, 2),
                'no_integra_neto' => 0.0,
            ],
            'alicuotas' => [[
                'neto_gravado' => $neto,
                'alicuota_iva' => '0005',
                'impuesto_liquidado' => $iva,
            ]],
        ]);

        $this->assertEqualsWithDelta($neto, $registro['alicuotas'][0]['neto_gravado'], 0.001);
        $this->assertEqualsWithDelta($iva, $registro['alicuotas'][0]['impuesto_liquidado'], 0.001);
        $this->assertEqualsWithDelta(
            0.0,
            LibroIvaDigitalComprasImportesSupport::residualCabecera($registro['cabecera'], $registro['alicuotas']),
            0.02,
        );
    }

    public function test_conversion_alinea_iva_si_en_dolares_ya_cerraba(): void
    {
        $netoUsd = 140.09;
        $ivaUsd = 29.42;
        $cot = 1560.0;
        $neto = round($netoUsd * $cot, 2);
        $iva = round($ivaUsd * $cot, 2);
        $total = round(169.51 * $cot, 2);
        $registro = LibroIvaDigitalComprasImportesSupport::ajustarIvaConversionPesos([
            'cabecera' => [
                'importe_total' => $total,
                'no_integra_neto' => 0.0,
                'credito_fiscal_computable' => $iva,
            ],
            'alicuotas' => [[
                'neto_gravado' => $neto,
                'alicuota_iva' => '0005',
                'impuesto_liquidado' => $iva,
            ]],
        ], [[
            'neto' => $netoUsd,
            'iva' => $ivaUsd,
            'tasa' => 21.0,
            'codigo_lid' => '0005',
        ]], $cot);

        $this->assertEqualsWithDelta($neto, $registro['alicuotas'][0]['neto_gravado'], 0.001);
        $this->assertEqualsWithDelta(round($neto * 0.21, 2), $registro['alicuotas'][0]['impuesto_liquidado'], 0.001);
        $this->assertEqualsWithDelta($total, $registro['cabecera']['importe_total'], 0.001);
        $this->assertEqualsWithDelta(
            0.0,
            LibroIvaDigitalComprasImportesSupport::residualCabecera($registro['cabecera'], $registro['alicuotas']),
            0.001,
        );
        $this->assertGreaterThan(0.01, (float) $registro['cabecera']['no_integra_neto']);
    }

    public function test_conversion_no_corrige_alicuota_que_en_origen_no_cerraba(): void
    {
        $registro = LibroIvaDigitalComprasImportesSupport::ajustarIvaConversionPesos([
            'cabecera' => [
                'importe_total' => 173250.0,
                'no_integra_neto' => 0.0,
            ],
            'alicuotas' => [[
                'neto_gravado' => 156000.0,
                'alicuota_iva' => '0005',
                'impuesto_liquidado' => 16380.0,
            ]],
        ], [[
            'neto' => 100.0,
            'iva' => 10.5,
            'tasa' => 21.0,
            'codigo_lid' => '0005',
        ]], 1560.0);

        $this->assertEqualsWithDelta(16380.0, $registro['alicuotas'][0]['impuesto_liquidado'], 0.001);
        $this->assertEqualsWithDelta(0.0, (float) ($registro['cabecera']['no_integra_neto'] ?? 0), 0.001);
    }

    public function test_conversion_si_el_iva_sube_y_no_hay_cabecera_mueve_el_total(): void
    {
        $neto = 11750194.0;
        $iva = 2467537.60;
        $total = round($neto + $iva, 2);
        $registro = LibroIvaDigitalComprasImportesSupport::ajustarIvaConversionPesos([
            'cabecera' => [
                'importe_total' => $total,
                'no_integra_neto' => 0.0,
                'credito_fiscal_computable' => $iva,
            ],
            'alicuotas' => [[
                'neto_gravado' => $neto,
                'alicuota_iva' => '0005',
                'impuesto_liquidado' => $iva,
            ]],
        ], [[
            'neto' => 7484.20,
            'iva' => 1571.68,
            'tasa' => 21.0,
            'codigo_lid' => '0005',
        ]], 1570.0);

        $esperado = round($neto * 0.21, 2);
        $this->assertEqualsWithDelta($esperado, $registro['alicuotas'][0]['impuesto_liquidado'], 0.001);
        $this->assertEqualsWithDelta($neto, $registro['alicuotas'][0]['neto_gravado'], 0.001);
        $this->assertEqualsWithDelta(round($total + ($esperado - $iva), 2), $registro['cabecera']['importe_total'], 0.001);
        $this->assertEqualsWithDelta(
            0.0,
            LibroIvaDigitalComprasImportesSupport::residualCabecera($registro['cabecera'], $registro['alicuotas']),
            0.001,
        );
    }

    public function test_un_centavo_de_alicuota_queda_como_la_factura_electronica(): void
    {
        $registro = LibroIvaDigitalComprasImportesSupport::reconciliarAlicuotasRedondeo([
            'cabecera' => [
                'importe_total' => 121.05,
                'no_integra_neto' => 0.0,
            ],
            'alicuotas' => [[
                'neto_gravado' => 100.05,
                'alicuota_iva' => '0005',
                'impuesto_liquidado' => 21.0,
            ]],
        ]);

        $this->assertEqualsWithDelta(100.05, $registro['alicuotas'][0]['neto_gravado'], 0.001);
        $this->assertEqualsWithDelta(21.0, $registro['alicuotas'][0]['impuesto_liquidado'], 0.001);
        $this->assertArrayNotHasKey('otros_tributos', $registro['cabecera']);
        $this->assertEqualsWithDelta(0.0, $registro['cabecera']['no_integra_neto'], 0.001);
    }

    public function test_factura_b_informa_el_neto_de_arca_sin_no_gravado(): void
    {
        $registro = LibroIvaDigitalVentasAlicuotaSupport::asegurarRegistro([
            'cabecera' => $this->cabeceraFacturaBExenta([
                'importe_total' => 55000.0,
                'operaciones_exentas' => 0.0,
                'cantidad_alicuotas' => 1,
            ]),
            'alicuotas' => [[
                'neto_gravado' => 45454.55,
                'alicuota_iva' => '0005',
                'impuesto_liquidado' => 9545.45,
            ]],
        ]);

        $this->assertEqualsWithDelta(45454.55, $registro['alicuotas'][0]['neto_gravado'], 0.001);
        $this->assertEqualsWithDelta(9545.45, $registro['alicuotas'][0]['impuesto_liquidado'], 0.001);
        $this->assertEqualsWithDelta(0.0, $registro['cabecera']['no_integra_neto'], 0.001);
        $this->assertEqualsWithDelta(0.0, $registro['cabecera']['operaciones_exentas'], 0.001);
        $this->assertEqualsWithDelta(
            0.0,
            LibroIvaDigitalComprasImportesSupport::residualCabecera($registro['cabecera'], $registro['alicuotas']),
            0.001,
        );
    }

    public function test_iva_huerfano_sin_neto_pasa_a_otros_tributos(): void
    {
        $registro = LibroIvaDigitalComprasAlicuotaSupport::asegurarRegistro([
            'cabecera' => [
                'tipo_comprobante' => '001',
                'punto_venta' => 3,
                'numero_comprobante' => 1136,
                'codigo_documento' => '80',
                'numero_identificacion' => '27149564409',
                'importe_total' => 139099.23,
                'cantidad_alicuotas' => 2,
                'otros_tributos' => 0.0,
            ],
            'alicuotas' => [
                [
                    'tipo_comprobante' => '001',
                    'punto_venta' => 3,
                    'numero_comprobante' => 1136,
                    'neto_gravado' => 112176.8,
                    'alicuota_iva' => '0005',
                    'impuesto_liquidado' => 23557.13,
                ],
                [
                    'tipo_comprobante' => '001',
                    'punto_venta' => 3,
                    'numero_comprobante' => 1136,
                    'neto_gravado' => 0.0,
                    'alicuota_iva' => '0004',
                    'impuesto_liquidado' => 3365.3,
                ],
            ],
        ]);

        $this->assertCount(1, $registro['alicuotas']);
        $this->assertSame('0005', $registro['alicuotas'][0]['alicuota_iva']);
        $this->assertEqualsWithDelta(3365.3, $registro['cabecera']['otros_tributos'], 0.02);
        $this->assertEqualsWithDelta(
            0.0,
            LibroIvaDigitalComprasImportesSupport::residualCabecera($registro['cabecera'], $registro['alicuotas']),
            0.02,
        );
    }

    public function test_ajuste_redondeo_no_deja_otros_tributos_negativos(): void
    {
        $registro = LibroIvaDigitalComprasImportesSupport::reconciliarAlicuotasRedondeo([
            'cabecera' => [
                'tipo_comprobante' => '001',
                'importe_total' => 3843077.45,
                'impuestos_internos' => 194552.14,
                'otros_tributos' => 0.0,
            ],
            'alicuotas' => [[
                'neto_gravado' => 2892566.86,
                'alicuota_iva' => '0005',
                'impuesto_liquidado' => 607439.06,
            ]],
        ]);

        $this->assertEqualsWithDelta(2892566.86, $registro['alicuotas'][0]['neto_gravado'], 0.02);
        $this->assertGreaterThanOrEqual(-0.001, (float) ($registro['cabecera']['otros_tributos'] ?? 0));
        $this->assertEqualsWithDelta(
            194552.14,
            (float) $registro['cabecera']['impuestos_internos'],
            0.02,
        );
    }

    public function test_validacion_iva_simple_suma_restitucion_debito_de_nc(): void
    {
        $avisos = LibroIvaDigitalValidacionSupport::validar([
            'ventas' => [
                'ventas_cbte' => '',
                'ventas_alicuotas' => '',
                'resumen' => ['comprobantes' => 1, 'alicuotas' => 0, 'total_iva' => 103473256.49, 'total_exento' => 0],
            ],
            'compras' => ['compras_cbte' => '', 'resumen' => ['comprobantes' => 0, 'total_iva' => 0]],
            'iva_simple' => [
                'resumen' => [
                    'total_iva_debito' => 101233170.77,
                    'total_iva_restitucion_debito' => 2240085.72,
                    'sin_actividad_arca' => 0,
                    'total_iva_credito' => 0,
                    'renglones_credito' => 0,
                ],
                'resumen_por_actividad' => [],
            ],
        ]);

        foreach ($avisos as $aviso) {
            $this->assertStringNotContainsString('difiere del CSV IVA Simple', $aviso);
        }
    }

    public function test_clave_natural_compras_anita_es_estable(): void
    {
        $a = LibroIvaDigitalComprasAnitaArmadoSupport::claveNatural('123', 'FNU', 'A', 1, 55);
        $b = LibroIvaDigitalComprasAnitaArmadoSupport::claveNatural('000123', 'fnu', 'a', 1, 55);
        $this->assertSame($a, $b);
        $this->assertSame('000123|FNU|A|1|55|STD', $a);

        $ncAnita = LibroIvaDigitalComprasAnitaArmadoSupport::claveNatural('123', 'N/C', 'A', 1, 55);
        $ncErp = LibroIvaDigitalComprasAnitaArmadoSupport::claveNatural('000123', 'NC', 'A', 1, 55);
        $this->assertSame($ncAnita, $ncErp);
        $this->assertSame('000123|NC|A|1|55|STD', $ncAnita);

        $fce = LibroIvaDigitalComprasAnitaArmadoSupport::claveNatural('123', 'FIB', 'A', 3, 43, true);
        $this->assertSame('000123|FIB|A|3|43|FCE', $fce);
        $this->assertNotSame(
            LibroIvaDigitalComprasAnitaArmadoSupport::claveNatural('123', 'FIB', 'A', 3, 43, false),
            $fce,
        );

        $this->assertTrue(LibroIvaDigitalComprasAnitaArmadoSupport::esNotaCreditoAbreviatura('N/C'));
        $this->assertTrue(LibroIvaDigitalComprasAnitaArmadoSupport::esNotaCreditoAbreviatura('NCD'));
        $this->assertTrue(LibroIvaDigitalComprasAnitaArmadoSupport::esNotaCreditoAbreviatura('CRE'));
        $this->assertFalse(LibroIvaDigitalComprasAnitaArmadoSupport::esNotaCreditoAbreviatura('FAC'));
        $this->assertSame(1.0, LibroIvaDigitalComprasAnitaArmadoSupport::coeficienteMoneda('PES', 1482));
        $this->assertSame(1450.0, LibroIvaDigitalComprasAnitaArmadoSupport::coeficienteMoneda('DOL', 1450));
    }

    public function test_tipo_comprobante_compras_respeta_marca_fce(): void
    {
        $this->assertSame('001', LibroIvaDigitalMapeosSupport::tipoComprobanteCompras('001', 'A', false));
        $this->assertSame('201', LibroIvaDigitalMapeosSupport::tipoComprobanteCompras('001', 'A', true));
        $this->assertSame('006', LibroIvaDigitalMapeosSupport::tipoComprobanteCompras('001', 'B', false));
        $this->assertSame('206', LibroIvaDigitalMapeosSupport::tipoComprobanteCompras('001', 'B', true));
        $this->assertSame('011', LibroIvaDigitalMapeosSupport::tipoComprobanteCompras('001', 'C', false));
        $this->assertSame('211', LibroIvaDigitalMapeosSupport::tipoComprobanteCompras('001', 'C', true));
        $this->assertSame('002', LibroIvaDigitalMapeosSupport::tipoComprobanteCompras('002', 'A', false));
        $this->assertSame('202', LibroIvaDigitalMapeosSupport::tipoComprobanteCompras('002', 'A', true));
        $this->assertSame('003', LibroIvaDigitalMapeosSupport::tipoComprobanteCompras('003', 'A', false));
        $this->assertSame('203', LibroIvaDigitalMapeosSupport::tipoComprobanteCompras('003', 'A', true));
        $this->assertSame('008', LibroIvaDigitalMapeosSupport::tipoComprobanteCompras('003', 'B', false));
        $this->assertSame('208', LibroIvaDigitalMapeosSupport::tipoComprobanteCompras('003', 'B', true));
        // Ya FCE o TurIVA: no vuelve a sumar 200.
        $this->assertSame('201', LibroIvaDigitalMapeosSupport::aplicarMarcaFce('201', true));
        $this->assertSame('195', LibroIvaDigitalMapeosSupport::aplicarMarcaFce('195', true));
        $this->assertTrue(LibroIvaDigitalMapeosSupport::esTipoNotaCredito('203'));
        $this->assertTrue(LibroIvaDigitalMapeosSupport::esTipoNotaCredito('208'));
        $this->assertTrue(LibroIvaDigitalMapeosSupport::esTipoNotaCredito('213'));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    /**
     * @return array<string, mixed>
     */
    private function cabeceraCompraMinima(): array
    {
        return [
            'fecha' => '20260701',
            'tipo_comprobante' => '002',
            'punto_venta' => 1,
            'numero_comprobante' => 1,
            'despacho_importacion' => '',
            'codigo_documento' => '80',
            'numero_identificacion' => '30500010084',
            'nombre_vendedor' => 'BANCO MACRO',
            'importe_total' => 121.0,
            'codigo_moneda' => 'PES',
            'tipo_cambio' => 1.0,
            'cantidad_alicuotas' => 1,
            'codigo_operacion' => ' ',
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function cabeceraFacturaBExenta(array $overrides = []): array
    {
        return array_merge([
            'fecha' => '20260701',
            'tipo_comprobante' => '006',
            'punto_venta' => 11,
            'numero_comprobante' => 199471,
            'numero_hasta' => 199471,
            'codigo_documento' => '99',
            'numero_identificacion' => '0',
            'nombre_comprador' => '-CONSUMIDOR FINAL-',
            'importe_total' => 1.10,
            'no_integra_neto' => 0.0,
            'percepcion_no_categorizados' => 0.0,
            'operaciones_exentas' => 1.10,
            'percepciones_nacionales' => 0.0,
            'percepciones_iibb' => 0.0,
            'percepciones_municipales' => 0.0,
            'impuestos_internos' => 0.0,
            'codigo_moneda' => 'PES',
            'tipo_cambio' => 1.0,
            'cantidad_alicuotas' => 0,
            'codigo_operacion' => ' ',
            'otros_tributos' => 0.0,
            'fecha_vencimiento' => '00000000',
        ], $overrides);
    }

    public function test_total_igual_al_neto_no_inventa_iva_21(): void
    {
        $comp = LibroIvaDigitalVentasAlicuotaSupport::completarAlicuotaSinIvaLiquidado(
            637185.78,
            21.0,
            637185.78,
        );

        $this->assertSame(0.0, $comp['neto']);
        $this->assertSame(0.0, $comp['iva']);
        $this->assertSame(637185.78, $comp['exento']);
    }

    public function test_si_el_total_incluye_iva_reconstruye_la_linea_faltante(): void
    {
        $comp = LibroIvaDigitalVentasAlicuotaSupport::completarAlicuotaSinIvaLiquidado(
            526599.81,
            21.0,
            637185.78,
        );

        $this->assertSame(526599.81, $comp['neto']);
        $this->assertSame(110585.97, $comp['iva']);
        $this->assertSame(0.0, $comp['exento']);
    }

    public function test_cortesia_centavo_no_pasa_a_exento_por_redondeo(): void
    {
        $comp = LibroIvaDigitalVentasAlicuotaSupport::completarAlicuotaSinIvaLiquidado(
            0.01,
            21.0,
            0.01,
        );

        $this->assertSame(0.01, $comp['neto']);
        $this->assertSame(0.0, $comp['iva']);
        $this->assertSame(0.0, $comp['exento']);
    }
}
