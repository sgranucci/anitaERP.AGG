<?php

namespace Tests\Unit\Support\Configuracion;

use App\Support\Configuracion\PadronIibbJobEjecucionSupport;
use PHPUnit\Framework\TestCase;

class PadronIibbJobEjecucionSupportTest extends TestCase
{
    public function test_ignora_max_attempts_si_la_importacion_sigue_viva(): void
    {
        $this->assertTrue(PadronIibbJobEjecucionSupport::ignorarFalloDuplicado(true, true, false));
    }

    public function test_no_ignora_max_attempts_si_nadie_esta_importando(): void
    {
        $this->assertFalse(PadronIibbJobEjecucionSupport::ignorarFalloDuplicado(true, false, false));
    }

    public function test_ignora_cualquier_failed_si_la_carga_ya_quedo_ok(): void
    {
        $this->assertTrue(PadronIibbJobEjecucionSupport::ignorarFalloDuplicado(false, false, true));
    }

    public function test_no_ignora_un_fallo_real(): void
    {
        $this->assertFalse(PadronIibbJobEjecucionSupport::ignorarFalloDuplicado(false, true, false));
    }

    public function test_clave_usa_carga_id_cuando_existe(): void
    {
        $this->assertSame(
            'padron-iibb-job:carga:58',
            PadronIibbJobEjecucionSupport::clave('App\\Jobs\\Configuracion\\ImportarPadronIibbArbaJob', 58, '/tmp/a.zip')
        );
    }
}
