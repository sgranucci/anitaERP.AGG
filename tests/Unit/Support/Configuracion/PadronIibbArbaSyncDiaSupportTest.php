<?php

namespace Tests\Unit\Support\Configuracion;

use App\Support\Configuracion\PadronIibbArbaSyncDiaSupport;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class PadronIibbArbaSyncDiaSupportTest extends TestCase
{
    public function test_corre_el_anteultimo_dia_aunque_el_siguiente_ya_este(): void
    {
        $hoy = Carbon::parse('2027-01-30');

        $this->assertTrue(PadronIibbArbaSyncDiaSupport::correspondeHoy($hoy, '2027-02-01'));
    }

    public function test_el_ultimo_dia_reintenta_si_falta_el_mes_siguiente(): void
    {
        $hoy = Carbon::parse('2027-01-31');

        $this->assertTrue(PadronIibbArbaSyncDiaSupport::correspondeHoy($hoy, '2027-01-01'));
    }

    public function test_el_ultimo_dia_se_salta_si_el_siguiente_ya_esta(): void
    {
        $hoy = Carbon::parse('2027-01-31');

        $this->assertFalse(PadronIibbArbaSyncDiaSupport::correspondeHoy($hoy, '2027-02-01'));
    }

    public function test_no_corre_un_dia_cualquiera(): void
    {
        $hoy = Carbon::parse('2027-01-15');

        $this->assertFalse(PadronIibbArbaSyncDiaSupport::correspondeHoy($hoy, '2027-01-01'));
    }

    public function test_febrero_no_bisiesto_anteultimo_es_27(): void
    {
        $this->assertTrue(PadronIibbArbaSyncDiaSupport::correspondeHoy(Carbon::parse('2027-02-27'), '2027-02-01'));
        $this->assertFalse(PadronIibbArbaSyncDiaSupport::correspondeHoy(Carbon::parse('2027-02-26'), '2027-02-01'));
        $this->assertTrue(PadronIibbArbaSyncDiaSupport::correspondeHoy(Carbon::parse('2027-02-28'), '2027-02-01'));
        $this->assertFalse(PadronIibbArbaSyncDiaSupport::correspondeHoy(Carbon::parse('2027-02-28'), '2027-03-01'));
    }

    public function test_febrero_bisiesto_anteultimo_es_28(): void
    {
        $this->assertTrue(PadronIibbArbaSyncDiaSupport::correspondeHoy(Carbon::parse('2028-02-28'), '2028-02-01'));
        $this->assertTrue(PadronIibbArbaSyncDiaSupport::correspondeHoy(Carbon::parse('2028-02-29'), '2028-02-01'));
        $this->assertFalse(PadronIibbArbaSyncDiaSupport::correspondeHoy(Carbon::parse('2028-02-29'), '2028-03-01'));
    }
}
