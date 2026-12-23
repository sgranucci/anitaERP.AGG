<?php

namespace Tests\Unit\Support\Contable\LibroIvaDigital;

use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalComprasAlicuotaSupport;
use PHPUnit\Framework\TestCase;

class LibroIvaDigitalComprasAlicuotaSupportTest extends TestCase
{
    public function test_factura_c_fce_no_informa_alicuotas(): void
    {
        $registro = LibroIvaDigitalComprasAlicuotaSupport::asegurarRegistro([
            'cabecera' => [
                'tipo_comprobante' => '211',
                'punto_venta' => 5,
                'numero_comprobante' => 1,
                'codigo_documento' => '80',
                'numero_identificacion' => '23947730959',
                'importe_total' => 5760000.0,
                'no_integra_neto' => 0.0,
                'operaciones_exentas' => 0.0,
                'percepciones_iva' => 0.0,
                'percepciones_nacionales' => 0.0,
                'percepciones_iibb' => 0.0,
                'percepciones_municipales' => 0.0,
                'impuestos_internos' => 0.0,
                'otros_tributos' => 0.0,
                'cantidad_alicuotas' => 0,
                'codigo_operacion' => ' ',
                'credito_fiscal_computable' => 0.0,
            ],
            'alicuotas' => [],
        ]);

        $this->assertSame(0, $registro['cabecera']['cantidad_alicuotas']);
        $this->assertSame([], $registro['alicuotas']);
        $this->assertEqualsWithDelta(5760000.0, (float) $registro['cabecera']['no_integra_neto'], 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $registro['cabecera']['otros_tributos'], 0.01);
    }

    public function test_factura_b_fce_no_informa_alicuotas(): void
    {
        $registro = LibroIvaDigitalComprasAlicuotaSupport::asegurarRegistro([
            'cabecera' => [
                'tipo_comprobante' => '206',
                'punto_venta' => 1,
                'numero_comprobante' => 10,
                'codigo_documento' => '80',
                'numero_identificacion' => '30707475680',
                'importe_total' => 121.0,
                'no_integra_neto' => 0.0,
                'operaciones_exentas' => 0.0,
                'percepciones_iva' => 0.0,
                'percepciones_nacionales' => 0.0,
                'percepciones_iibb' => 0.0,
                'percepciones_municipales' => 0.0,
                'impuestos_internos' => 0.0,
                'otros_tributos' => 0.0,
                'cantidad_alicuotas' => 1,
                'codigo_operacion' => ' ',
                'credito_fiscal_computable' => 21.0,
            ],
            'alicuotas' => [[
                'neto_gravado' => 100.0,
                'alicuota_iva' => '0005',
                'impuesto_liquidado' => 21.0,
            ]],
        ]);

        $this->assertSame(0, $registro['cabecera']['cantidad_alicuotas']);
        $this->assertSame([], $registro['alicuotas']);
    }
}
