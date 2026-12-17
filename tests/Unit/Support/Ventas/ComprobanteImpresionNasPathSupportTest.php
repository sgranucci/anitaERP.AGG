<?php

namespace Tests\Unit\Support\Ventas;

use App\Support\Ventas\ComprobanteImpresionFormulario;
use App\Support\Ventas\ComprobanteImpresionNasPathSupport;
use PHPUnit\Framework\TestCase;

class ComprobanteImpresionNasPathSupportTest extends TestCase
{
    public function test_periodo_carpeta_usa_anio_y_mes_con_nombre(): void
    {
        $this->assertSame('2026/12-Diciembre', ComprobanteImpresionNasPathSupport::periodoCarpeta('2026-12-10'));
        $this->assertSame('2025/01-Enero', ComprobanteImpresionNasPathSupport::periodoCarpeta('2025-01-31'));
        $this->assertSame('26-12', ComprobanteImpresionNasPathSupport::periodoCarpetaHistorico('2026-12-10'));
    }

    public function test_nombre_archivo_empieza_por_cuit_luego_comprobante_fecha_y_cliente(): void
    {
        $nombre = ComprobanteImpresionNasPathSupport::nombreArchivo(
            '2026-12-10',
            'FAC A-00010-00009007',
            'FRUTIVER SRL',
            '30-71559956-9',
        );

        $this->assertSame(
            '30-71559956-9 FAC A-00010-00009007 26-12-10 FRUTIVER SRL.pdf',
            $nombre
        );
        $this->assertTrue(str_starts_with($nombre, '30-71559956-9 '));
        $this->assertTrue(str_ends_with($nombre, ' FRUTIVER SRL.pdf'));
    }

    public function test_nombre_archivo_formatea_cuit_sin_guiones(): void
    {
        $nombre = ComprobanteImpresionNasPathSupport::nombreArchivo(
            '2026-12-10',
            'FAC A-00010-00009007',
            'FRUTIVER SRL',
            '30715599569',
        );

        $this->assertTrue(str_starts_with($nombre, '30-71559956-9 '));
    }

    public function test_destino_factura_usa_anio_mes_nombre_y_cuit_primero(): void
    {
        config([
            'impresion_comprobante.nas_facturas' => '/NAS/ComprobantesPDF/Facturas',
            'impresion_comprobante.nas_notas_debito' => '/NAS/ComprobantesPDF/Notas_De_Debito',
            'impresion_comprobante.nas_notas_credito' => '/NAS/ComprobantesPDF/Notas_De_Credito',
        ]);

        $path = ComprobanteImpresionNasPathSupport::destino(
            ComprobanteImpresionFormulario::FACTURA,
            '2026-12-10',
            'FAC A-00010-00009007',
            'FRUTIVER SRL',
            '30-71559956-9',
        );

        $this->assertSame(
            '/NAS/ComprobantesPDF/Facturas/2026/12-Diciembre/30-71559956-9 FAC A-00010-00009007 26-12-10 FRUTIVER SRL.pdf',
            $path
        );
    }

    public function test_destino_nc_y_nd_van_a_carpetas_propias(): void
    {
        config([
            'impresion_comprobante.nas_facturas' => '/NAS/ComprobantesPDF/Facturas',
            'impresion_comprobante.nas_notas_debito' => '/NAS/ComprobantesPDF/Notas_De_Debito',
            'impresion_comprobante.nas_notas_credito' => '/NAS/ComprobantesPDF/Notas_De_Credito',
        ]);

        $nc = ComprobanteImpresionNasPathSupport::destino(
            ComprobanteImpresionFormulario::FACTURA,
            '2026-03-05',
            'N/C A-00010-00000123',
            'CLIENTE SA',
            '30-11111111-1',
        );
        $nd = ComprobanteImpresionNasPathSupport::destino(
            ComprobanteImpresionFormulario::FACTURA,
            '2026-03-05',
            'N/D B-00010-00000456',
            'CLIENTE SA',
            '30-11111111-1',
        );

        $this->assertStringStartsWith('/NAS/ComprobantesPDF/Notas_De_Credito/2026/03-Marzo/', $nc);
        $this->assertStringContainsString(' N-C A-00010-00000123 ', $nc);
        $this->assertStringStartsWith('/NAS/ComprobantesPDF/Notas_De_Debito/2026/03-Marzo/', $nd);
        $this->assertStringContainsString(' N-D B-00010-00000456 ', $nd);
    }

    public function test_parsear_nombre_nuevo_y_historico(): void
    {
        $nuevo = ComprobanteImpresionNasPathSupport::parsearNombreArchivo(
            '30-71559956-9 FAC A-00010-00009007 26-12-10 FRUTIVER SRL.pdf'
        );
        $this->assertNotNull($nuevo);
        $this->assertSame('30-71559956-9', $nuevo['cuit']);
        $this->assertSame('30715599569', $nuevo['cuit_digitos']);
        $this->assertSame('2026-12-10', $nuevo['fecha']);
        $this->assertSame('FAC A-00010-00009007', $nuevo['codigo']);
        $this->assertSame('FRUTIVER SRL', $nuevo['nombre']);

        $historico = ComprobanteImpresionNasPathSupport::parsearNombreArchivo(
            '26-12-10 30-71559956-9 FAC A-00010-00009007 FRUTIVER SRL.pdf'
        );
        $this->assertNotNull($historico);
        $this->assertSame('30-71559956-9', $historico['cuit']);
        $this->assertSame('2026-12-10', $historico['fecha']);
        $this->assertSame('FAC A-00010-00009007', $historico['codigo']);
        $this->assertSame('FRUTIVER SRL', $historico['nombre']);

        $legado = ComprobanteImpresionNasPathSupport::parsearNombreArchivo(
            '14-09-01 30-68524184-2 FACTURA A 0005-00000001 DIST. HNOS TRAVE (TRAVE).pdf'
        );
        $this->assertNotNull($legado);
        $this->assertSame('FACTURA A 0005-00000001', $legado['codigo']);
        $this->assertSame('DIST. HNOS TRAVE (TRAVE)', $legado['nombre']);
        $this->assertSame('2014-09-01', $legado['fecha']);
    }

    public function test_periodos_entre_cubre_meses_con_nombre(): void
    {
        $this->assertSame(
            ['2026/11-Noviembre', '2026/12-Diciembre'],
            ComprobanteImpresionNasPathSupport::periodosEntre('2026-11-20', '2026-12-05')
        );
        $this->assertSame(
            ['26-11', '26-12'],
            ComprobanteImpresionNasPathSupport::periodosHistoricosEntre('2026-11-20', '2026-12-05')
        );
    }

    public function test_clasificar_tipo_venta(): void
    {
        $this->assertSame(
            ComprobanteImpresionNasPathSupport::TIPO_FACTURAS,
            ComprobanteImpresionNasPathSupport::clasificarTipoVenta('FAC A-00010-1')
        );
        $this->assertSame(
            ComprobanteImpresionNasPathSupport::TIPO_NOTAS_CREDITO,
            ComprobanteImpresionNasPathSupport::clasificarTipoVenta('N/C A-00010-1')
        );
        $this->assertSame(
            ComprobanteImpresionNasPathSupport::TIPO_NOTAS_DEBITO,
            ComprobanteImpresionNasPathSupport::clasificarTipoVenta('N/D B-00010-1')
        );
        $this->assertSame(
            ComprobanteImpresionNasPathSupport::TIPO_NOTAS_CREDITO,
            ComprobanteImpresionNasPathSupport::clasificarTipoVenta('N-C A-00010-1')
        );
        $this->assertSame(
            ComprobanteImpresionNasPathSupport::TIPO_NOTAS_DEBITO,
            ComprobanteImpresionNasPathSupport::clasificarTipoVenta('N-D B-00010-1')
        );
    }
}
