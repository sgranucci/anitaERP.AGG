<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Contable\IngresosBrutos;

use App\Support\Contable\IngresosBrutos\IngresosBrutosFormatoRioNegroSupport;
use PHPUnit\Framework\TestCase;

final class IngresosBrutosFormatoRioNegroSupportTest extends TestCase
{
    public function test_linea_retencion_coincide_con_formato_anita(): void
    {
        $linea = IngresosBrutosFormatoRioNegroSupport::formatearLineaRetencion([
            'nro_cert' => 12345,
            'nro_documento' => '30-70822285-9',
            'fecha_retencion' => '2026-10-15',
            'base_calculo' => 1000.0,
            'alicuota' => 1.0,
            'importe' => 10.0,
        ], 1);

        $this->assertSame(
            "    1,1,1,000000012345,30708222859,15/10/2026,     1000.00, 1.00,       10.00,050,916\n",
            $linea
        );
    }

    public function test_generar_omite_devoluciones_de_otro_certificado(): void
    {
        $archivo = IngresosBrutosFormatoRioNegroSupport::generarArchivo([
            [
                'nro_cert' => 1,
                'nro_documento' => '20111111112',
                'fecha_retencion' => '2026-10-01',
                'base_calculo' => 100.0,
                'alicuota' => 1.0,
                'importe' => 1.0,
            ],
            [
                'nro_cert' => 2,
                'nro_documento' => '20111111112',
                'fecha_retencion' => '2026-10-02',
                'base_calculo' => 100.0,
                'alicuota' => 1.0,
                'importe' => -1.0,
            ],
        ]);

        $this->assertSame(1, substr_count($archivo, "\n"));
        $this->assertStringContainsString('000000000001', $archivo);
        $this->assertStringNotContainsString('000000000002', $archivo);
    }

    public function test_devolucion_del_mismo_certificado_sale_del_archivo(): void
    {
        $archivo = IngresosBrutosFormatoRioNegroSupport::generarArchivo([
            [
                'nro_cert' => 66183,
                'nro_documento' => '30-71225664-4',
                'fecha_retencion' => '2026-11-17',
                'base_calculo' => 2070343.30,
                'alicuota' => 5.0,
                'importe' => 103517.17,
            ],
            [
                'nro_cert' => 10,
                'nro_documento' => '20111111112',
                'fecha_retencion' => '2026-11-18',
                'base_calculo' => 200.0,
                'alicuota' => 1.0,
                'importe' => 2.0,
            ],
            [
                'nro_cert' => 66183,
                'nro_documento' => '30712256644',
                'fecha_retencion' => '2026-11-25',
                'base_calculo' => -103517.17,
                'alicuota' => 5.0,
                'importe' => -103517.17,
            ],
        ]);

        $this->assertSame(1, substr_count($archivo, "\n"));
        $this->assertStringNotContainsString('000000066183', $archivo);
        $this->assertStringContainsString('000000000010', $archivo);
        $this->assertStringContainsString('2.00', $archivo);
    }

    public function test_devolucion_parcial_reduce_la_base_del_certificado(): void
    {
        $archivo = IngresosBrutosFormatoRioNegroSupport::generarArchivo([
            [
                'nro_cert' => 50,
                'nro_documento' => '20111111112',
                'fecha_retencion' => '2026-11-10',
                'base_calculo' => 1000.0,
                'alicuota' => 5.0,
                'importe' => 50.0,
            ],
            [
                'nro_cert' => 50,
                'nro_documento' => '20111111112',
                'fecha_retencion' => '2026-11-20',
                'base_calculo' => -400.0,
                'alicuota' => 5.0,
                'importe' => -20.0,
            ],
        ]);

        $this->assertSame(1, substr_count($archivo, "\n"));
        $this->assertStringContainsString('000000000050', $archivo);
        $this->assertStringContainsString('600.00', $archivo);
        $this->assertStringContainsString('30.00', $archivo);
    }

    public function test_nombre_archivo_rentas_rn(): void
    {
        $this->assertSame(
            'R30708222859_20261001.txt',
            IngresosBrutosFormatoRioNegroSupport::nombreArchivo('30-70822285-9', '202610')
        );
    }
}
