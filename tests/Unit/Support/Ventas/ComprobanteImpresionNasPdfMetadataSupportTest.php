<?php

namespace Tests\Unit\Support\Ventas;

use App\Support\Ventas\ComprobanteImpresionNasPdfMetadataSupport;
use PHPUnit\Framework\TestCase;
use setasign\Fpdi\Fpdi;

class ComprobanteImpresionNasPdfMetadataSupportTest extends TestCase
{
    public function test_prepara_copia_con_metadatos_sin_tocar_el_origen(): void
    {
        $origen = tempnam(sys_get_temp_dir(), 'pdf_src_');
        $this->assertNotFalse($origen);
        $origenPdf = $origen.'.pdf';
        @unlink($origen);

        $pdf = new Fpdi;
        $pdf->AddPage();
        $pdf->SetFont('Helvetica', '', 12);
        $pdf->Cell(40, 10, 'Factura test');
        $pdf->Output('F', $origenPdf);
        $this->assertFileExists($origenPdf);
        $hashOrigen = hash_file('sha256', $origenPdf);

        $copia = ComprobanteImpresionNasPdfMetadataSupport::prepararCopiaConMetadatos($origenPdf, [
            'cuit' => '30-71559956-9',
            'codigo' => 'FAC A-00010-00009007',
            'fecha' => '2026-12-10',
            'nombre' => 'FRUTIVER SRL',
            'formulario' => 'FACTURA',
        ]);

        $this->assertFileExists($copia);
        $this->assertNotSame($origenPdf, $copia);
        $this->assertSame($hashOrigen, hash_file('sha256', $origenPdf));
        $this->assertGreaterThan(0, filesize($copia));

        @unlink($origenPdf);
        @unlink($copia);
    }
}
