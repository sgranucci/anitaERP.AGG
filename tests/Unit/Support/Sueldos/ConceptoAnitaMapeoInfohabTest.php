<?php

namespace Tests\Unit\Support\Sueldos;

use App\Support\Sueldos\AnitaInfohabRangos;
use App\Support\Sueldos\ConceptoAnitaMapeo;
use PHPUnit\Framework\TestCase;

class ConceptoAnitaMapeoInfohabTest extends TestCase
{
    public function test_biyemas_retencion_en_rango_1001(): void
    {
        $this->assertSame('retencion', ConceptoAnitaMapeo::tipo(1001, 2, 0));
        $this->assertSame('no_remunerativo', ConceptoAnitaMapeo::tipo(101, 2, 0));
    }

    public function test_interforming_retencion_en_rango_101(): void
    {
        $rangos = new AnitaInfohabRangos(1, 100, 101, 200, 201, 300, 301, 9999999);

        $this->assertSame('retencion', ConceptoAnitaMapeo::tipo(101, 2, 0, $rangos));
        $this->assertSame('retencion', ConceptoAnitaMapeo::tipo(111, 2, 0, $rangos));
        $this->assertSame('asignacion', ConceptoAnitaMapeo::tipo(201, 2, 0, $rangos));
        $this->assertSame('informativo', ConceptoAnitaMapeo::tipo(301, 2, 1, $rangos));
        $this->assertSame('contribucion', ConceptoAnitaMapeo::tipo(3500, 2, 0, $rangos));
        $this->assertSame('no_remunerativo', ConceptoAnitaMapeo::tipo(83, 2, 0, $rangos));
        $this->assertSame('remunerativo', ConceptoAnitaMapeo::tipo(1, 1, 0, $rangos));
        $this->assertSame('informativo', ConceptoAnitaMapeo::tipo(1001, 2, 1, $rangos));
        $this->assertSame('no_remunerativo', ConceptoAnitaMapeo::tipo(999999, 2, 0, $rangos, true));
        $this->assertSame('contribucion', ConceptoAnitaMapeo::tipo(999999, 2, 0, $rangos));
        $this->assertFalse(ConceptoAnitaMapeo::esContribucionEmpleador(999999, 0, $rangos, true));
    }
}
