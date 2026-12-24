<?php

namespace Tests\Unit\Support\Contable\LibroIvaDigital;

use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalVentasAgrupacionSupport;
use PHPUnit\Framework\TestCase;

class LibroIvaDigitalVentasAgrupacionSupportTest extends TestCase
{
    public function test_grupo_de_una_sola_actividad_no_lleva_detalle_para_iva_simple(): void
    {
        $consolidado = LibroIvaDigitalVentasAgrupacionSupport::consolidarGrupoFacturaB([
            $this->registro(1, '561012', 100.0),
            $this->registro(2, '561012', 50.0),
        ]);

        $this->assertSame(false, isset($consolidado['partes_iva_simple']));
        $this->assertSame('561012', $consolidado['iva_simple']['actividad_codigo']);
        $this->assertSame(150.0, $consolidado['alicuotas'][0]['neto_gravado']);
    }

    public function test_grupo_que_mezcla_actividades_lleva_una_parte_por_factura(): void
    {
        $consolidado = LibroIvaDigitalVentasAgrupacionSupport::consolidarGrupoFacturaB([
            $this->registro(1, '561012', 100.0),
            $this->registro(2, '524120', 50.0),
        ]);

        $this->assertSame(2, count($consolidado['partes_iva_simple']));
        $this->assertSame('524120', $consolidado['partes_iva_simple'][1]['iva_simple']['actividad_codigo']);
        $this->assertSame(150.0, $consolidado['alicuotas'][0]['neto_gravado']);
    }

    /**
     * @return array<string, mixed>
     */
    private function registro(int $numero, string $actividad, float $neto): array
    {
        $iva = round($neto * 0.21, 2);

        return [
            'cabecera' => [
                'fecha' => '20261101',
                'tipo_comprobante' => '006',
                'punto_venta' => 20,
                'numero_comprobante' => $numero,
                'numero_hasta' => $numero,
                'codigo_documento' => '99',
                'numero_identificacion' => '0',
                'nombre_comprador' => 'CONSUMIDOR FINAL',
                'importe_total' => $neto + $iva,
                'no_integra_neto' => 0.0,
                'operaciones_exentas' => 0.0,
                'percepciones_nacionales' => 0.0,
                'percepciones_iibb' => 0.0,
                'impuestos_internos' => 0.0,
                'codigo_moneda' => 'PES',
                'tipo_cambio' => 1.0,
                'cantidad_alicuotas' => 1,
                'codigo_operacion' => ' ',
                'otros_tributos' => 0,
                'fecha_vencimiento' => '00000000',
            ],
            'alicuotas' => [[
                'tipo_comprobante' => '006',
                'punto_venta' => 20,
                'numero_comprobante' => $numero,
                'neto_gravado' => $neto,
                'alicuota_iva' => '0005',
                'impuesto_liquidado' => $iva,
            ]],
            'iva_simple' => [
                'actividad_codigo' => $actividad,
                'actividad_nombre' => '',
                'tipo_sujeto' => 3,
                'restitucion' => false,
            ],
        ];
    }
}
