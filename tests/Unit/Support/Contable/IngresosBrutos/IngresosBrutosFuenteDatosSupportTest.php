<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Contable\IngresosBrutos;

use App\Support\Contable\IngresosBrutos\IngresosBrutosFuenteDatosSupport;
use PHPUnit\Framework\TestCase;

class IngresosBrutosFuenteDatosSupportTest extends TestCase
{
    public function test_desde_octubre_no_consulta_anita(): void
    {
        $this->assertNull(IngresosBrutosFuenteDatosSupport::tramoAnita('2026-10-01', '2026-10-15'));
        $this->assertNull(IngresosBrutosFuenteDatosSupport::tramoAnita('2026-11-16', '2026-11-30'));
    }

    public function test_antes_de_octubre_consulta_anita(): void
    {
        $this->assertSame(
            ['2026-09-01', '2026-09-15'],
            IngresosBrutosFuenteDatosSupport::tramoAnita('2026-09-01', '2026-09-15'),
        );
    }

    public function test_rango_que_cruza_el_corte_corta_anita_en_septiembre(): void
    {
        $this->assertSame(
            ['2026-09-16', '2026-09-30'],
            IngresosBrutosFuenteDatosSupport::tramoAnita('2026-09-16', '2026-10-15'),
        );
    }
}
