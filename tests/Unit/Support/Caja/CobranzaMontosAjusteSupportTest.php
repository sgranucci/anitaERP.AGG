<?php

namespace Tests\Unit\Support\Caja;

use App\Support\Caja\CobranzaMontosAjusteSupport;
use Tests\TestCase;

final class CobranzaMontosAjusteSupportTest extends TestCase
{
    public function test_ajusta_centavo_en_ultimo_medio_dentro_de_tolerancia(): void
    {
        $medios = [
            ['cuentacaja_id' => 1, 'moneda_id' => 1, 'monto' => 12200.01, 'cotizacion' => 1., 'observacion' => ''],
        ];

        $ajustados = CobranzaMontosAjusteSupport::ajustarMediosPagoAlTotal($medios, 12200.);

        $this->assertSame(12200., round((float) $ajustados[0]['monto'], 2));
    }

    public function test_ajusta_varios_medios_al_total(): void
    {
        $medios = [
            ['cuentacaja_id' => 1, 'moneda_id' => 1, 'monto' => 100.01, 'cotizacion' => 1., 'observacion' => ''],
            ['cuentacaja_id' => 2, 'moneda_id' => 1, 'monto' => 200.01, 'cotizacion' => 1., 'observacion' => ''],
        ];

        $ajustados = CobranzaMontosAjusteSupport::ajustarMediosPagoAlTotal($medios, 300.);

        $this->assertSame(300., round(array_sum(array_column($ajustados, 'monto')), 2));
    }

    public function test_no_ajusta_si_diferencia_supera_tolerancia(): void
    {
        $medios = [
            ['cuentacaja_id' => 1, 'moneda_id' => 1, 'monto' => 100., 'cotizacion' => 1., 'observacion' => ''],
        ];

        $ajustados = CobranzaMontosAjusteSupport::ajustarMediosPagoAlTotal($medios, 100.05);

        $this->assertSame(100., round((float) $ajustados[0]['monto'], 2));
    }

    public function test_acepta_y_ajusta_diferencia_igual_a_la_tolerancia(): void
    {
        foreach ([[10035.90, 10035.92], [113870.22, 113870.24], [30451.22, 30451.24], [10035.92, 10035.90]] as [$cobrado, $factura]) {
            $this->assertFalse(CobranzaMontosAjusteSupport::superaTolerancia($cobrado, $factura));

            $medios = [['cuentacaja_id' => 1, 'moneda_id' => 1, 'monto' => $cobrado, 'cotizacion' => 1.]];
            $ajustados = CobranzaMontosAjusteSupport::ajustarMediosPagoAlTotal($medios, $factura);

            $this->assertSame($factura, round((float) $ajustados[0]['monto'], 2));
        }
    }

    public function test_respeta_la_tolerancia_configurada(): void
    {
        $this->assertFalse(CobranzaMontosAjusteSupport::superaTolerancia(10035., 10035.92, 1.));
        $this->assertFalse(CobranzaMontosAjusteSupport::superaTolerancia(10036.92, 10035.92, 1.));
        $this->assertTrue(CobranzaMontosAjusteSupport::superaTolerancia(10034.91, 10035.92, 1.));

        $medios = [
            ['cuentacaja_id' => 1, 'moneda_id' => 1, 'monto' => 1000., 'cotizacion' => 1.],
            ['cuentacaja_id' => 2, 'moneda_id' => 1, 'monto' => 0.50, 'cotizacion' => 1.],
        ];
        $ajustados = CobranzaMontosAjusteSupport::ajustarMediosPagoAlTotal($medios, 999.70, null, 1.);

        $this->assertSame(999.20, round((float) $ajustados[0]['monto'], 2));
        $this->assertSame(0.50, round((float) $ajustados[1]['monto'], 2));
    }

    public function test_rechaza_diferencia_mayor_a_la_tolerancia(): void
    {
        $this->assertTrue(CobranzaMontosAjusteSupport::superaTolerancia(10035.89, 10035.92));
        $this->assertTrue(CobranzaMontosAjusteSupport::superaTolerancia(10035.95, 10035.92));
    }
}
