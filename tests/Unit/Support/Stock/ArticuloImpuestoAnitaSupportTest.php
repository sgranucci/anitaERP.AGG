<?php

namespace Tests\Unit\Support\Stock;

use App\Support\Stock\ArticuloImpuestoAnitaSupport;
use Tests\TestCase;

class ArticuloImpuestoAnitaSupportTest extends TestCase
{
    public function test_codigo_anita_desde_valor_mapea_por_alicuota(): void
    {
        config(['app.empresa' => 'INTERFORMING']);

        $this->assertSame(3, ArticuloImpuestoAnitaSupport::codigoAnitaDesdeValor(21.0));
        $this->assertSame(2, ArticuloImpuestoAnitaSupport::codigoAnitaDesdeValor(10.5));
        $this->assertSame(1, ArticuloImpuestoAnitaSupport::codigoAnitaDesdeValor(0.0));
    }

    public function test_tasa_desde_codigo_anita_convencion_anita(): void
    {
        config(['app.empresa' => 'INTERFORMING']);

        $this->assertSame(21.0, ArticuloImpuestoAnitaSupport::tasaDesdeCodigoAnita('3'));
        $this->assertSame(10.5, ArticuloImpuestoAnitaSupport::tasaDesdeCodigoAnita('2'));
        $this->assertSame(0.0, ArticuloImpuestoAnitaSupport::tasaDesdeCodigoAnita('1'));
        $this->assertSame(0.0, ArticuloImpuestoAnitaSupport::tasaDesdeCodigoAnita('0'));
    }
}
