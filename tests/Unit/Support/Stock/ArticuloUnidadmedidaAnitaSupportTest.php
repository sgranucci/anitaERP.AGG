<?php

namespace Tests\Unit\Support\Stock;

use App\Support\Stock\ArticuloUnidadmedidaAnitaSupport;
use PHPUnit\Framework\TestCase;

class ArticuloUnidadmedidaAnitaSupportTest extends TestCase
{
    public function test_codigo_anita_desde_abreviatura_un_no_es_gramos(): void
    {
        $this->assertSame(1, ArticuloUnidadmedidaAnitaSupport::codigoAnitaDesdeAbreviatura('UN'));
        $this->assertSame(9, ArticuloUnidadmedidaAnitaSupport::codigoAnitaDesdeAbreviatura('GR'));
        $this->assertSame(2, ArticuloUnidadmedidaAnitaSupport::codigoAnitaDesdeAbreviatura('KG'));
        $this->assertSame(4, ArticuloUnidadmedidaAnitaSupport::codigoAnitaDesdeAbreviatura('LT'));
    }

    public function test_abreviatura_desde_codigo_anita(): void
    {
        $this->assertSame('UN', ArticuloUnidadmedidaAnitaSupport::abreviaturaDesdeCodigoAnita(1));
        $this->assertSame('GR', ArticuloUnidadmedidaAnitaSupport::abreviaturaDesdeCodigoAnita(9));
        $this->assertSame('', ArticuloUnidadmedidaAnitaSupport::abreviaturaDesdeCodigoAnita(0));
    }

    public function test_normaliza_alias_unidad(): void
    {
        $this->assertSame('UN', ArticuloUnidadmedidaAnitaSupport::normalizarAbreviatura('Unid.'));
        $this->assertSame('KG', ArticuloUnidadmedidaAnitaSupport::normalizarAbreviatura('kgs'));
        $this->assertSame('LT', ArticuloUnidadmedidaAnitaSupport::normalizarAbreviatura('L'));
    }
}
