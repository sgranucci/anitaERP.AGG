<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Contable;

use App\Support\Contable\CalendarioImpositivoImpuestosSupport;
use Tests\TestCase;

class CalendarioImpositivoImpuestosSupportTest extends TestCase
{
    public function test_saldo_final_iva_a_pagar_cuando_no_hay_favor(): void
    {
        $this->assertSame(2180000.0, CalendarioImpositivoImpuestosSupport::saldoFinalIva(0.0, 2180000.0));
        $this->assertSame(2180000.0, CalendarioImpositivoImpuestosSupport::saldoFinalIva(-27.0, 2180000.0));
    }

    public function test_saldo_final_iva_a_favor_cuando_el_cierre_supera_el_haber(): void
    {
        $this->assertSame(-18510000.0, CalendarioImpositivoImpuestosSupport::saldoFinalIva(18510000.0, 1905000.0));
        $this->assertSame(-32480000.0, CalendarioImpositivoImpuestosSupport::saldoFinalIva(32480000.0, 0.0));
    }

    public function test_saldo_final_iva_ignora_apertura_ya_restada(): void
    {
        $this->assertSame(-12236.0, CalendarioImpositivoImpuestosSupport::saldoFinalIva(12236.0, 0.0));
    }
}
