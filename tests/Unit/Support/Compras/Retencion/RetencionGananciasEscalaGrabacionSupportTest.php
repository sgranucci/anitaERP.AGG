<?php

namespace Tests\Unit\Support\Compras\Retencion;

use App\Support\Compras\Retencion\RetencionGananciasEscalaGrabacionSupport;
use PHPUnit\Framework\TestCase;

class RetencionGananciasEscalaGrabacionSupportTest extends TestCase
{
    public function test_renglon_vacio_no_se_graba(): void
    {
        $this->assertFalse(RetencionGananciasEscalaGrabacionSupport::filaParaErp(0, 0, 0, 0, 0));
        $this->assertFalse(RetencionGananciasEscalaGrabacionSupport::filaParaAnita(0, 0, 0, 0));
    }

    public function test_renglon_solo_sobre_excedente_se_graba_en_erp(): void
    {
        $this->assertTrue(RetencionGananciasEscalaGrabacionSupport::filaParaErp(0, 0, 0, 0, 852000));
        $this->assertFalse(RetencionGananciasEscalaGrabacionSupport::filaParaAnita(0, 0, 0, 0));
    }

    public function test_tramo_con_hasta_se_graba_en_erp_y_anita(): void
    {
        $this->assertTrue(RetencionGananciasEscalaGrabacionSupport::filaParaErp(568000, 852000, 88750, 27, 426000));
        $this->assertTrue(RetencionGananciasEscalaGrabacionSupport::filaParaAnita(568000, 852000, 88750, 27));
    }

    public function test_tramo_abierto_sin_hasta_se_graba(): void
    {
        $this->assertTrue(RetencionGananciasEscalaGrabacionSupport::filaParaErp(852000, 0, 165430, 31, 568000));
        $this->assertTrue(RetencionGananciasEscalaGrabacionSupport::filaParaAnita(852000, 0, 165430, 31));
    }
}
