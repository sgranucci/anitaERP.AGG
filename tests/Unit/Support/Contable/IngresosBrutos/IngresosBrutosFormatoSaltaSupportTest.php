<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Contable\IngresosBrutos;

use App\Support\Contable\IngresosBrutos\IngresosBrutosFormatoActaSaltaSupport;
use App\Support\Contable\IngresosBrutos\IngresosBrutosFormatoSircarSupport;
use PHPUnit\Framework\TestCase;

final class IngresosBrutosFormatoSaltaSupportTest extends TestCase
{
    public function test_acta_repite_el_archivo_aceptado(): void
    {
        $linea = IngresosBrutosFormatoActaSaltaSupport::formatearLinea('Pastron', 10.2, 22649.71);

        $this->assertSame("Pastron|10.20|kilogramo|22649.71|\n", $linea);
    }

    public function test_precio_unitario_aplica_el_descuento_del_renglon(): void
    {
        $this->assertSame(16838.37, IngresosBrutosFormatoActaSaltaSupport::precioUnitario(18522.02, 9.09));
        $this->assertSame(16660.55, IngresosBrutosFormatoActaSaltaSupport::precioUnitario(18326.42, 9.09));
        $this->assertSame(22649.71, IngresosBrutosFormatoActaSaltaSupport::precioUnitario(22649.71, 0));
    }

    public function test_acta_deja_afuera_el_flete(): void
    {
        $this->assertTrue(IngresosBrutosFormatoActaSaltaSupport::excluido('Flete'));
        $this->assertFalse(IngresosBrutosFormatoActaSaltaSupport::excluido('Fiambre p/emp.1154'));
    }

    public function test_sircar_percepcion_diseno_1(): void
    {
        $linea = IngresosBrutosFormatoSircarSupport::formatearPercepcion([
            'tipo_documento' => 'F',
            'letra' => 'A',
            'sucursal' => 5,
            'nro_comp' => 360721,
            'nro_documento' => '30-50515037-2',
            'fecha_retencion' => '2026-12-16',
            'base_calculo' => 3026262.69,
            'alicuota' => 3.6,
            'importe' => 108945.46,
        ], 1);

        $this->assertSame(
            "1,1,A,000500360721,30505150372,16/12/2026,3026262.69,3.60,108945.46,005,917\n",
            $linea
        );
    }

    public function test_sircar_nota_de_credito_va_en_negativo(): void
    {
        $linea = IngresosBrutosFormatoSircarSupport::formatearPercepcion([
            'tipo_documento' => 'C',
            'letra' => 'A',
            'sucursal' => 10,
            'nro_comp' => 12,
            'nro_documento' => '20111111112',
            'fecha_retencion' => '2026-12-01',
            'base_calculo' => -100.5,
            'alicuota' => 3.6,
            'importe' => -3.62,
        ], 2);

        $this->assertSame(
            "2,102,A,001000000012,20111111112,01/12/2026,-100.50,3.60,-3.62,005,917\n",
            $linea
        );
    }

    public function test_base_sujeto_pisa_el_total_del_comprobante(): void
    {
        $registros = IngresosBrutosFormatoSircarSupport::aplicarBaseSujeto([
            [
                'base_calculo' => 3861511.19,
                'base_sujeto' => 3026262.69,
                'importe' => 108945.46,
            ],
        ]);

        $this->assertSame(3026262.69, $registros[0]['base_calculo']);
    }
}
