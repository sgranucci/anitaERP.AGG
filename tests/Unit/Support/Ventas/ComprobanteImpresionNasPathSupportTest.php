<?php

namespace Tests\Unit\Support\Ventas;

use App\Support\Ventas\ComprobanteImpresionFormulario;
use App\Support\Ventas\ComprobanteImpresionNasPathSupport;
use PHPUnit\Framework\TestCase;

class ComprobanteImpresionNasPathSupportTest extends TestCase
{
    public function test_periodo_carpeta_usa_yy_mm_no_yyyy_mm(): void
    {
        $this->assertSame('26-12', ComprobanteImpresionNasPathSupport::periodoCarpeta('2026-12-10'));
        $this->assertSame('25-01', ComprobanteImpresionNasPathSupport::periodoCarpeta('2025-01-31'));
    }

    public function test_nombre_archivo_pone_fecha_antes_del_cliente(): void
    {
        $nombre = ComprobanteImpresionNasPathSupport::nombreArchivo(
            '2026-12-10',
            'FAC A-00010-00009007',
            'FRUTIVER SRL',
            '30-71559956-9',
        );

        $this->assertSame(
            '26-12-10 30-71559956-9 FAC A-00010-00009007 FRUTIVER SRL.pdf',
            $nombre
        );
        $this->assertTrue(str_starts_with($nombre, '26-12-10 '));
        $this->assertTrue(str_ends_with($nombre, ' FRUTIVER SRL.pdf'));
    }

    public function test_destino_factura_usa_carpeta_yy_mm(): void
    {
        config(['impresion_comprobante.nas_facturas' => '/NAS/ComprobantesPDF/Facturas']);

        $path = ComprobanteImpresionNasPathSupport::destino(
            ComprobanteImpresionFormulario::FACTURA,
            '2026-12-10',
            'FAC A-00010-00009007',
            'FRUTIVER SRL',
            '30-71559956-9',
        );

        $this->assertSame(
            '/NAS/ComprobantesPDF/Facturas/26-12/26-12-10 30-71559956-9 FAC A-00010-00009007 FRUTIVER SRL.pdf',
            $path
        );
        $this->assertStringNotContainsString('/2026-12/', $path);
    }
}
