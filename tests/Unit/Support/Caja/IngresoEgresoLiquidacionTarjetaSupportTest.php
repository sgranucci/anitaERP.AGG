<?php

namespace Tests\Unit\Support\Caja;

use App\Support\Caja\IngresoEgresoLiquidacionTarjetaSupport;
use PHPUnit\Framework\TestCase;

class IngresoEgresoLiquidacionTarjetaSupportTest extends TestCase
{
    public function test_el_neto_es_el_bruto_menos_los_gastos(): void
    {
        $this->assertTrue(IngresoEgresoLiquidacionTarjetaSupport::cierra(1435700.00, 93689.27, 1342010.73));
        $this->assertFalse(IngresoEgresoLiquidacionTarjetaSupport::cierra(1435700.00, 93689.27, 1342000.00));
    }

    public function test_cierra_con_gastos_mayores_al_bruto(): void
    {
        // Cupones 32.000 − gastos 69.743 = −37.743 → caja con 37.743 (egreso).
        $this->assertTrue(IngresoEgresoLiquidacionTarjetaSupport::cierra(32000.00, 69743.00, 37743.00));
        $this->assertFalse(IngresoEgresoLiquidacionTarjetaSupport::cierra(32000.00, 69743.00, 32000.00));
        $this->assertSame(32000.0, IngresoEgresoLiquidacionTarjetaSupport::importeAsientoNoEnCaja(32000.00, 69743.00));
        $this->assertSame(93689.27, IngresoEgresoLiquidacionTarjetaSupport::importeAsientoNoEnCaja(1435700.00, 93689.27));
    }

    public function test_importe_no_en_caja_desde_payload_liquidacion(): void
    {
        // EGR 78211 Ferli: cupones 32.000, gastos DTC 87.231,28 → caja 55.231,28.
        $noEnCaja = IngresoEgresoLiquidacionTarjetaSupport::importeAsientoNoEnCajaDesdeComprobantes([
            [
                'tipo_tesoreria' => 'LIQUIDACION_TARJETA',
                'leyenda' => 'LT:267:32000.00',
                'bruto_cupones' => 32000,
                'total' => 87231.28,
            ],
        ]);
        $this->assertSame(32000.0, $noEnCaja);
        $this->assertTrue(IngresoEgresoLiquidacionTarjetaSupport::cierra(32000.0, 87231.28, 55231.28));
        $this->assertSame(0.0, IngresoEgresoLiquidacionTarjetaSupport::importeAsientoNoEnCajaDesdeComprobantes([]));
    }

    public function test_la_leyenda_guarda_la_tarjeta_y_el_bruto(): void
    {
        $leyenda = IngresoEgresoLiquidacionTarjetaSupport::leyenda(267, 1435700, 'VISA');
        $marca = IngresoEgresoLiquidacionTarjetaSupport::parsearLeyenda($leyenda);

        $this->assertSame(267, $marca['cuentacaja_tarjeta_id']);
        $this->assertSame(1435700.0, $marca['bruto_cupones']);
        $this->assertStringContainsString('VISA', $leyenda);
    }

    public function test_rearmar_la_leyenda_no_duplica_la_marca(): void
    {
        $primera = IngresoEgresoLiquidacionTarjetaSupport::leyenda(267, 100, 'nota');
        $segunda = IngresoEgresoLiquidacionTarjetaSupport::leyenda(268, 200, $primera);

        $this->assertSame(1, substr_count($segunda, 'LT:'));
        $this->assertSame(268, IngresoEgresoLiquidacionTarjetaSupport::parsearLeyenda($segunda)['cuentacaja_tarjeta_id']);
    }
}
