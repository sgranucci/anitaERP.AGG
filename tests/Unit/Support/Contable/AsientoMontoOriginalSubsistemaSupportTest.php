<?php

namespace Tests\Unit\Support\Contable;

use App\Support\Contable\AsientoMontoOriginalSubsistemaSupport;
use App\Support\Contable\AsientoOrigenProcesoSupport;
use PHPUnit\Framework\TestCase;

class AsientoMontoOriginalSubsistemaSupportTest extends TestCase
{
    protected function tearDown(): void
    {
        AsientoOrigenProcesoSupport::forzarControlEdicionSubsistema(null);
        parent::tearDown();
    }

    public function test_asiento_manual_no_aplica(): void
    {
        $this->assertFalse(AsientoMontoOriginalSubsistemaSupport::aplica([
            'ordencompra_id' => 10,
        ]));
    }

    public function test_con_bloqueo_activo_un_pago_no_aplica(): void
    {
        AsientoOrigenProcesoSupport::forzarControlEdicionSubsistema(true);

        $this->assertFalse(AsientoMontoOriginalSubsistemaSupport::aplica([
            'pagoproveedor_id' => 7242,
        ]));
    }

    public function test_con_bloqueo_inactivo_un_pago_aplica(): void
    {
        AsientoOrigenProcesoSupport::forzarControlEdicionSubsistema(false);

        $this->assertTrue(AsientoMontoOriginalSubsistemaSupport::aplica([
            'pagoproveedor_id' => 7242,
        ]));
    }

    public function test_recepcion_aplica_aunque_el_bloqueo_este_activo(): void
    {
        AsientoOrigenProcesoSupport::forzarControlEdicionSubsistema(true);

        $this->assertTrue(AsientoMontoOriginalSubsistemaSupport::aplica([
            'recepcionproveedor_id' => 68532,
        ]));
    }

    public function test_redistribuir_lineas_con_el_mismo_total_no_difiere(): void
    {
        $original = AsientoMontoOriginalSubsistemaSupport::totalesDesdeMovimientos([
            ['monto' => 1000, 'moneda_id' => 1, 'cotizacion' => 1],
            ['monto' => -400, 'moneda_id' => 1, 'cotizacion' => 1],
            ['monto' => -600, 'moneda_id' => 1, 'cotizacion' => 1],
        ]);
        $nuevo = AsientoMontoOriginalSubsistemaSupport::totalesDesdePayload([
            'debes' => ['700,00', '300,00'],
            'haberes' => ['0', '1.000,00'],
            'moneda_ids' => [1, 1],
            'cotizaciones' => [1, 1],
        ]);

        $this->assertFalse(AsientoMontoOriginalSubsistemaSupport::difiere($original, $nuevo));
        $this->assertSame(1000.0, $original['debe_pesos']);
    }

    public function test_cambiar_el_total_difiere(): void
    {
        $original = AsientoMontoOriginalSubsistemaSupport::totalesDesdeMovimientos([
            ['monto' => 1000, 'moneda_id' => 1, 'cotizacion' => 1],
            ['monto' => -1000, 'moneda_id' => 1, 'cotizacion' => 1],
        ]);
        $nuevo = AsientoMontoOriginalSubsistemaSupport::totalesDesdePayload([
            'debes' => [1100],
            'haberes' => [1100],
            'moneda_ids' => [1, 1],
            'cotizaciones' => [1, 1],
        ]);

        $this->assertTrue(AsientoMontoOriginalSubsistemaSupport::difiere($original, $nuevo));
        $this->assertStringContainsString(
            'monto total original',
            AsientoMontoOriginalSubsistemaSupport::mensaje($original, $nuevo)
        );
    }

    public function test_cambiar_cotizacion_cambia_pesos_y_difiere(): void
    {
        $original = AsientoMontoOriginalSubsistemaSupport::totalesDesdeMovimientos([
            ['monto' => 100, 'moneda_id' => 2, 'cotizacion' => 1000],
            ['monto' => -100, 'moneda_id' => 2, 'cotizacion' => 1000],
        ]);
        $nuevo = AsientoMontoOriginalSubsistemaSupport::totalesDesdePayload([
            'debes' => [100],
            'haberes' => [100],
            'moneda_ids' => [2, 2],
            'cotizaciones' => [1100, 1100],
        ]);

        $this->assertSame(100000.0, $original['debe_pesos']);
        $this->assertSame(110000.0, $nuevo['debe_pesos']);
        $this->assertTrue(AsientoMontoOriginalSubsistemaSupport::difiere($original, $nuevo));
    }
}
