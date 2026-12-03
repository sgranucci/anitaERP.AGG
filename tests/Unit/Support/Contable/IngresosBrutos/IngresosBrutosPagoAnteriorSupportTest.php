<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Contable\IngresosBrutos;

use App\Support\Contable\IngresosBrutos\IngresosBrutosPagoAnteriorSupport;
use PHPUnit\Framework\TestCase;

class IngresosBrutosPagoAnteriorSupportTest extends TestCase
{
    public function test_quincena_anterior_desde_segunda(): void
    {
        $this->assertSame(
            ['periodo' => '202511', 'quincena' => 1],
            IngresosBrutosPagoAnteriorSupport::periodoQuincenaAnterior('202511', 2),
        );
    }

    public function test_quincena_anterior_desde_primera_cruza_mes(): void
    {
        $this->assertSame(
            ['periodo' => '202510', 'quincena' => 2],
            IngresosBrutosPagoAnteriorSupport::periodoQuincenaAnterior('202511', 1),
        );
    }

    public function test_quincena_anterior_cruza_anio(): void
    {
        $this->assertSame(
            ['periodo' => '202412', 'quincena' => 2],
            IngresosBrutosPagoAnteriorSupport::periodoQuincenaAnterior('202501', 1),
        );
    }

    public function test_coincide_con_vep_tolerancia_un_peso(): void
    {
        $this->assertTrue(IngresosBrutosPagoAnteriorSupport::coincideConVep(4101671.70, 4101671.70));
        $this->assertTrue(IngresosBrutosPagoAnteriorSupport::coincideConVep(4101671.70, 4101670.70));
        $this->assertTrue(IngresosBrutosPagoAnteriorSupport::coincideConVep(4101671.70, 4101672.70));
        $this->assertFalse(IngresosBrutosPagoAnteriorSupport::coincideConVep(4101671.70, 4101673.70));
        $this->assertFalse(IngresosBrutosPagoAnteriorSupport::coincideConVep(100.0, 0.0));
    }

    public function test_referencia_prioriza_liquidacion_sobre_sp_y_calculado(): void
    {
        $this->assertSame(
            ['importe' => 100.0, 'origen' => 'liquidacion'],
            IngresosBrutosPagoAnteriorSupport::referenciaMatch(100.0, 200.0, 300.0),
        );
    }

    public function test_referencia_usa_sp_si_no_hay_liquidacion(): void
    {
        $this->assertSame(
            ['importe' => 4101671.70, 'origen' => 'sp'],
            IngresosBrutosPagoAnteriorSupport::referenciaMatch(null, 4101671.70, 99.0),
        );
    }

    public function test_referencia_usa_calculado_si_no_hay_liquidacion_ni_sp(): void
    {
        $this->assertSame(
            ['importe' => 55.5, 'origen' => 'calculado'],
            IngresosBrutosPagoAnteriorSupport::referenciaMatch(null, null, 55.5),
        );
    }

    public function test_referencia_vacia_sin_fuentes(): void
    {
        $this->assertSame(
            ['importe' => null, 'origen' => null],
            IngresosBrutosPagoAnteriorSupport::referenciaMatch(null, null, null),
        );
    }
}
