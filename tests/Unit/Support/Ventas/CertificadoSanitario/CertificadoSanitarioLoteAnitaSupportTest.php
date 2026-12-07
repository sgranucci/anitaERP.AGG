<?php

namespace Tests\Unit\Support\Ventas\CertificadoSanitario;

use App\Support\Ventas\CertificadoSanitario\CertificadoSanitarioLoteAnitaSupport;
use PHPUnit\Framework\TestCase;

/**
 * Test puro (sin BD). Semana / fallback / detección lote inventado como certsan.fc.
 */
class CertificadoSanitarioLoteAnitaSupportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        CertificadoSanitarioLoteAnitaSupport::resetCache();
    }

    public function test_lote_por_semana_20261207(): void
    {
        // 49 domingos desde 1/1/2026 hasta 7/12/2026 → fallback 05026
        self::assertSame(49, CertificadoSanitarioLoteAnitaSupport::calculaSemana(20261207));
        self::assertSame('05026', CertificadoSanitarioLoteAnitaSupport::lotePorSemana(20261207));
        self::assertNotSame('05007', CertificadoSanitarioLoteAnitaSupport::lotePorSemana(20261207));
    }

    public function test_detecta_lote_inventado_b(): void
    {
        self::assertTrue(CertificadoSanitarioLoteAnitaSupport::esLoteInventadoB('B261207'));
        self::assertFalse(CertificadoSanitarioLoteAnitaSupport::esLoteInventadoB('04826'));
        self::assertFalse(CertificadoSanitarioLoteAnitaSupport::esLoteInventadoB('0319261'));
    }

    public function test_lote_busqueda_con_iniciales(): void
    {
        self::assertSame('04826', CertificadoSanitarioLoteAnitaSupport::loteParaBusquedaMovimientos('04826', ''));
        self::assertSame('XX04826', CertificadoSanitarioLoteAnitaSupport::loteParaBusquedaMovimientos('04826', 'XX'));
        self::assertSame('XX04826', CertificadoSanitarioLoteAnitaSupport::loteParaBusquedaMovimientos('XX04826', 'XX'));
    }
}
