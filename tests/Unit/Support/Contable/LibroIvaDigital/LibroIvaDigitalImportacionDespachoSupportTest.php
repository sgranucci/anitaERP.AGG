<?php

namespace Tests\Unit\Support\Contable\LibroIvaDigital;

use App\Services\Contable\LibroIvaDigital\LibroIvaDigitalImportacionesGenerador;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalFormatoSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalMapeosSupport;
use PHPUnit\Framework\TestCase;

class LibroIvaDigitalImportacionDespachoSupportTest extends TestCase
{
    public function test_normaliza_despacho_a_16(): void
    {
        $this->assertSame(
            '26001AB1234567',
            LibroIvaDigitalMapeosSupport::normalizarDespachoImportacion(' 26001AB1234567XX ')
        );
        $this->assertSame('', LibroIvaDigitalMapeosSupport::normalizarDespachoImportacion(''));
    }

    public function test_es_despacho_solo_por_flag_no_por_abreviatura(): void
    {
        $conFlag = (object) ['es_despacho_importacion' => true, 'abreviatura' => 'XXX'];
        $faiSinFlag = (object) ['abreviatura' => 'FAI'];
        $faiFlagOff = (object) ['abreviatura' => 'FAI', 'es_despacho_importacion' => false];
        $otroConFlag = (object) ['abreviatura' => 'DGA', 'es_despacho_importacion' => true];

        $this->assertTrue(LibroIvaDigitalMapeosSupport::esDespachoImportacion($conFlag));
        $this->assertFalse(LibroIvaDigitalMapeosSupport::esDespachoImportacion($faiSinFlag));
        $this->assertFalse(LibroIvaDigitalMapeosSupport::esDespachoImportacion($faiFlagOff));
        $this->assertTrue(LibroIvaDigitalMapeosSupport::esDespachoImportacion($otroConFlag));
    }

    public function test_es_factura_importacion_solo_por_flag_no_por_abreviatura(): void
    {
        $conFlag = (object) ['es_factura_importacion' => true, 'abreviatura' => 'XXX'];
        $famSinFlag = (object) ['abreviatura' => 'FAM'];
        $famFlagOff = (object) ['abreviatura' => 'FAM', 'es_factura_importacion' => false];
        $otroConFlag = (object) ['abreviatura' => 'EXT', 'es_factura_importacion' => true];

        $this->assertTrue(LibroIvaDigitalMapeosSupport::esFacturaImportacion($conFlag));
        $this->assertFalse(LibroIvaDigitalMapeosSupport::esFacturaImportacion($famSinFlag));
        $this->assertFalse(LibroIvaDigitalMapeosSupport::esFacturaImportacion($famFlagOff));
        $this->assertTrue(LibroIvaDigitalMapeosSupport::esFacturaImportacion($otroConFlag));
        $this->assertFalse(LibroIvaDigitalMapeosSupport::esDespachoImportacion($conFlag));
    }

    public function test_registro_desde_compra_arma_066_con_credito_fiscal(): void
    {
        $generador = new LibroIvaDigitalImportacionesGenerador();
        $armado = $generador->registroDesdeCompra([
            'cabecera' => [
                'fecha' => '20261105',
                'importe_total' => 5346238.05,
                'no_integra_neto' => 0,
                'operaciones_exentas' => 19460,
                'percepciones_iva' => 2180973.12,
                'percepciones_nacionales' => 654285.12,
                'percepciones_iibb' => 200479.85,
                'percepciones_municipales' => 0,
                'impuestos_internos' => 0,
                'codigo_moneda' => 'PES',
                'tipo_cambio' => 1,
                'codigo_operacion' => ' ',
                'otros_tributos' => 2291027.96,
            ],
            'alicuotas' => [],
            'iva_importacion' => 2291027.96,
            'tasa_iva_importacion' => 21.0,
            'iva_simple' => ['restitucion' => false],
        ], '26001TEST1234567');

        $this->assertNotNull($armado);
        $this->assertSame('26001TEST1234567', $armado['despacho']);

        $cbte = $armado['compras_cbte'];
        $this->assertSame(LibroIvaDigitalMapeosSupport::TIPO_DESPACHO_IMPORTACION, substr($cbte, 8, 3));
        $this->assertSame('26001TEST1234567', rtrim(substr($cbte, 36, 16)));
        $credito = LibroIvaDigitalFormatoSupport::parseImporte15(substr($cbte, 239, 15));
        $otros = LibroIvaDigitalFormatoSupport::parseImporte15(substr($cbte, 254, 15));
        $this->assertEqualsWithDelta(2291027.96, $credito, 0.01);
        $this->assertEqualsWithDelta(0.0, $otros, 0.01);

        $alic = $armado['alicuota'];
        $this->assertSame(50, strlen($alic));
        $neto = LibroIvaDigitalFormatoSupport::parseImporte15(substr($alic, 16, 15));
        $iva = LibroIvaDigitalFormatoSupport::parseImporte15(substr($alic, 35, 15));
        $this->assertEqualsWithDelta(2291027.96 / 0.21, $neto, 0.02);
        $this->assertEqualsWithDelta(2291027.96, $iva, 0.01);
    }
}
