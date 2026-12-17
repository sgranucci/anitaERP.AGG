<?php

namespace Tests\Unit\Support\Contable\LibroIvaDigital;

use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalComprasImportesSupport;
use PHPUnit\Framework\TestCase;

class LibroIvaDigitalComprasIvaImportacionResidualTest extends TestCase
{
    public function test_residual_de_iva_importacion_no_va_a_otros_tributos(): void
    {
        // Misma forma que un FAI: total = percepciones + IVA importación (sin neto en alícuotas).
        $registro = [
            'cabecera' => [
                'tipo_comprobante' => '001',
                'importe_total' => 500.0,
                'no_integra_neto' => 0,
                'operaciones_exentas' => 0,
                'percepciones_iva' => 290.0,
                'percepciones_nacionales' => 0,
                'percepciones_iibb' => 0,
                'percepciones_municipales' => 0,
                'impuestos_internos' => 0,
                'otros_tributos' => 0,
                'credito_fiscal_computable' => 210.0,
            ],
            'alicuotas' => [],
            'iva_importacion' => 210.0,
        ];

        $cerrado = LibroIvaDigitalComprasImportesSupport::cerrarRegistro($registro);

        $this->assertEqualsWithDelta(0.0, (float) $cerrado['cabecera']['otros_tributos'], 0.01);
        $this->assertEqualsWithDelta(210.0, (float) $cerrado['cabecera']['credito_fiscal_computable'], 0.01);
        $this->assertEqualsWithDelta(210.0, (float) ($cerrado['iva_importacion'] ?? 0), 0.01);
    }
}
