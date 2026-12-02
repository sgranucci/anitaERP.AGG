<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Contable\Sicore;

use App\Support\Contable\Sicore\SicoreCompensacionSupport;
use App\Support\Contable\Sicore\SicoreLiquidacionTipoSupport;
use PHPUnit\Framework\TestCase;

class SicoreCompensacionSupportTest extends TestCase
{
    public function test_1q_no_admite_compensaciones(): void
    {
        $filas = SicoreCompensacionSupport::parsear('1q', [
            'comp_origen' => ['787'],
            'comp_destino' => ['217'],
            'comp_importe' => ['338251.74'],
        ]);

        $this->assertSame([], $filas);
    }

    public function test_dj_parsea_filas_con_importe_en_formato_argentino_y_salta_vacias(): void
    {
        $filas = SicoreCompensacionSupport::parsear('dj', [
            'comp_origen' => ['787', ''],
            'comp_destino' => ['217', ''],
            'comp_importe' => ['338.251,74', '0'],
        ]);

        $this->assertSame([
            ['origen' => '787', 'destino' => '217', 'importe' => 338251.74],
        ], $filas);
    }

    public function test_admite_origen_igual_a_destino(): void
    {
        $filas = SicoreCompensacionSupport::parsear('dj', [
            'comp_origen' => ['217'],
            'comp_destino' => ['217'],
            'comp_importe' => ['100'],
        ]);

        $this->assertSame([
            ['origen' => '217', 'destino' => '217', 'importe' => 100.0],
        ], $filas);
    }

    public function test_rechaza_importe_cero_o_codigo_faltante(): void
    {
        try {
            SicoreCompensacionSupport::parsear('dj', [
                'comp_origen' => ['787'],
                'comp_destino' => ['217'],
                'comp_importe' => ['0'],
            ]);
            $this->fail('Se esperaba error por importe cero.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('mayor a cero', $e->getMessage());
        }

        $this->expectException(\RuntimeException::class);
        SicoreCompensacionSupport::parsear('dj', [
            'comp_origen' => ['787'],
            'comp_destino' => [''],
            'comp_importe' => ['100'],
        ]);
    }

    public function test_totales_recibida_y_cedida_siempre_cierran(): void
    {
        $t = SicoreCompensacionSupport::totales([
            ['origen' => '787', 'destino' => '217', 'importe' => 300000.0],
            ['origen' => '787', 'destino' => '767', 'importe' => 38251.74],
        ]);

        $this->assertSame(300000.0, $t['recibida']['217']);
        $this->assertSame(38251.74, $t['recibida']['767']);
        $this->assertSame(338251.74, $t['cedida']['787']);
        $this->assertSame(
            round(array_sum($t['cedida']), 2),
            round(array_sum($t['recibida']), 2),
        );
    }
}
