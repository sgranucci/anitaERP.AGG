<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Contable;

use App\Services\Contable\CalendarioImpositivo\ImpuestosSpAgregador;
use App\Support\Contable\CalendarioImpositivoImpuestosSupport;
use Tests\TestCase;

class CalendarioImpositivoIvaSaldoFinalTest extends TestCase
{
    public function test_mes_a_pagar_cuando_el_saldo_a_favor_no_supera_el_haber(): void
    {
        $this->assertSame(2180000.0, CalendarioImpositivoImpuestosSupport::saldoFinalIva(0.0, 2180000.0));
    }

    public function test_mes_a_favor_es_el_cierre_aunque_haya_haber_de_reclasificacion(): void
    {
        $this->assertSame(-18510000.0, CalendarioImpositivoImpuestosSupport::saldoFinalIva(18510000.0, 1905000.0));
    }

    public function test_sin_movimiento_queda_en_cero(): void
    {
        $this->assertSame(0.0, CalendarioImpositivoImpuestosSupport::saldoFinalIva(0.0, 0.0));
    }

    public function test_publicidad_rebisco_netea_provision_y_reversion(): void
    {
        $agregador = new ImpuestosSpAgregador();
        $porLinea = [
            'seguridad_higiene' => [202603 => 30_000_000.0],
            'publicidad' => [202603 => 0.0],
        ];

        $out = $agregador->aplicarAjustePublicidadRebisco($porLinea, [
            202603 => 480_000.0,
        ]);

        $this->assertSame(29_520_000.0, $out['seguridad_higiene'][202603]);
        $this->assertSame(480_000.0, $out['publicidad'][202603]);
    }
}
