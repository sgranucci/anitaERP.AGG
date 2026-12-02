<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Contable\CanonEntidades;

use App\Support\Contable\CanonEntidades\CanonEntidadesCalculoSupport;
use App\Support\Contable\CanonEntidades\CanonEntidadesNotaSupport;
use App\Support\Contable\CanonEntidades\CanonEntidadesReglasSupport;
use PHPUnit\Framework\TestCase;

class CanonEntidadesNotaSupportTest extends TestCase
{
    public function test_defaults_bsa_hospital_sin_cheque(): void
    {
        $meta = CanonEntidadesNotaSupport::metaPresentacion(CanonEntidadesReglasSupport::CODIGO_BSA);

        $this->assertSame('HOSPITAL', $meta['titulo']);
        $this->assertSame('HOSP.', $meta['etiqueta_corta']);
        $this->assertFalse($meta['mostrar_cheque']);
        $this->assertFalse($meta['mostrar_antes_dia_10']);
        $this->assertTrue($meta['mostrar_detalle_bingo_escalonado']);
    }

    public function test_defaults_rsa_con_cheque_bomberos(): void
    {
        $meta = CanonEntidadesNotaSupport::metaPresentacion(CanonEntidadesReglasSupport::CODIGO_RSA);

        $this->assertSame('BOMBEROS', $meta['titulo']);
        $this->assertTrue($meta['mostrar_cheque']);
        $this->assertStringContainsString('Florencio Varela', $meta['cheque_a_la_orden']);
    }

    public function test_resumen_biyemas_arma_rollovers_como_excel_manual(): void
    {
        $calc = CanonEntidadesCalculoSupport::calcular([
            $this->dia('2026-10-01', 100_000_000.0, 1_500_000.0),
            $this->dia('2026-10-02', 50_000_000.0, 48_984_000.0),
        ], CanonEntidadesReglasSupport::REGLA_BIYEMAS);

        $resumen = CanonEntidadesNotaSupport::armarResumen(
            $calc['totales'],
            $calc['tarifas'],
            true
        );

        // 50.484.000 × 2% = 1.009.680; escalonado = 30.000 + 1.591.980 = 1.621.980
        $this->assertEquals(1_009_680.0, $resumen['bingo_2pct_plano']);
        $this->assertEquals(1_621_980.0, $resumen['canon_bin']);
        $this->assertEquals(612_300.0, $resumen['diferencia_rollovers']);
        $this->assertEquals(1_500_000.0, $resumen['tramo1_base']);
        $this->assertEquals(48_984_000.0, $resumen['tramo2_base']);
        $this->assertEquals(30_000.0, $resumen['tramo1_importe']);
        $this->assertEquals(1_591_980.0, $resumen['tramo2_importe']);
    }

    public function test_filas_ocultan_win_negativo_en_columna_maquinas(): void
    {
        $filas = CanonEntidadesNotaSupport::filasParaNota([
            [
                'fecha' => '15/10/2026',
                'win_electronico' => -86_095_761.0,
                'ventas_bingo' => 2_670_000.0,
                'excluido_maq' => true,
            ],
            [
                'fecha' => '16/10/2026',
                'win_electronico' => 67_857_981.0,
                'ventas_bingo' => 0.0,
                'excluido_maq' => false,
            ],
        ]);

        $this->assertSame(0.0, $filas[0]['maquinas']);
        $this->assertSame(-86_095_761.0, $filas[0]['win_negativo']);
        $this->assertSame(67_857_981.0, $filas[1]['maquinas']);
        $this->assertNull($filas[1]['win_negativo']);
    }

    /**
     * @return array<string, mixed>
     */
    private function dia(string $iso, float $win, float $bingo): array
    {
        [$y, $m, $d] = explode('-', $iso);

        return [
            'fecha' => $d.'/'.$m.'/'.$y,
            'fecha_iso' => $iso,
            'win_electronico' => $win,
            'ventas_bingo' => $bingo,
            'tiene_flash' => true,
        ];
    }
}
