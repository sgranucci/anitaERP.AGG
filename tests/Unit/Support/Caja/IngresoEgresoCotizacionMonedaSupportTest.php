<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Caja;

use App\Support\Caja\IngresoEgresoCotizacionMonedaSupport;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class IngresoEgresoCotizacionMonedaSupportTest extends TestCase
{
    public function test_corta_la_cuenta_de_caja_en_dolares_sin_cotizacion(): void
    {
        $this->expectException(InvalidArgumentException::class);

        IngresoEgresoCotizacionMonedaSupport::assertCotizacionEnMonedaExtranjera([
            'cuentacaja_ids' => [5],
            'moneda_ids' => [2],
            'cotizaciones' => [1],
            'montos' => [100],
        ]);
    }

    public function test_corta_el_asiento_y_los_cheques_en_dolares_sin_cotizacion(): void
    {
        $asiento = [
            'monedaasiento_ids' => [2],
            'cotizacionasientos' => [1],
            'debeasientos' => [100],
            'haberasientos' => [0],
        ];
        $this->assertSame('cotizacionasientos', IngresoEgresoCotizacionMonedaSupport::campoConError($asiento));

        $cheque = [
            'moneda_emitido_ids' => [2],
            'cotizacioncheque_emitidos' => [0],
            'montocheque_emitidos' => [50],
        ];
        $this->assertSame('cotizacioncheque_emitidos', IngresoEgresoCotizacionMonedaSupport::campoConError($cheque));

        foreach ([$asiento, $cheque] as $data) {
            try {
                IngresoEgresoCotizacionMonedaSupport::assertCotizacionEnMonedaExtranjera($data);
                $this->fail('Debía cortar por cotización en moneda extranjera.');
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('cotización', $e->getMessage());
            }
        }
    }

    public function test_pasa_en_pesos_con_cotizacion_valida_y_en_renglones_sin_importe(): void
    {
        $casos = [
            'pesos' => [
                'cuentacaja_ids' => [5],
                'moneda_ids' => [1],
                'cotizaciones' => [1],
                'montos' => [100],
            ],
            'dolares con cotización' => [
                'cuentacaja_ids' => [5],
                'moneda_ids' => [2],
                'cotizaciones' => [1490],
                'montos' => [100],
            ],
            'renglón en dólares sin importe' => [
                'cuentacaja_ids' => [5],
                'moneda_ids' => [2],
                'cotizaciones' => [0],
                'montos' => [0],
            ],
        ];

        foreach ($casos as $nombre => $data) {
            IngresoEgresoCotizacionMonedaSupport::assertCotizacionEnMonedaExtranjera($data);
            $this->assertTrue(true, $nombre);
        }
    }

    public function test_alinea_comprobante_en_pesos_a_caja_en_dolares(): void
    {
        $alineados = IngresoEgresoCotizacionMonedaSupport::alinearComprobantesConCaja(
            [
                ['total' => 31.39, 'moneda_id' => 1, 'cotizacion' => 1],
            ],
            [
                ['monto' => -31.39, 'moneda_id' => 2, 'cotizacion' => 1580],
            ]
        );

        $this->assertSame(2, $alineados[0]['moneda_id']);
        $this->assertEqualsWithDelta(1580.0, $alineados[0]['cotizacion'], 0.0001);
    }

    public function test_moneda_operacion_prioriza_me_con_importe(): void
    {
        $op = IngresoEgresoCotizacionMonedaSupport::monedaOperacionDesdeLineasCaja([
            ['monto' => 10, 'moneda_id' => 1, 'cotizacion' => 1],
            ['monto' => -31.39, 'moneda_id' => 2, 'cotizacion' => 1580],
        ]);

        $this->assertNotNull($op);
        $this->assertSame(2, $op['moneda_id']);
        $this->assertEqualsWithDelta(1580.0, $op['cotizacion'], 0.0001);
    }

    public function test_alinea_asiento_con_cotizacion_distinta_a_la_de_caja(): void
    {
        // EGR 10291: línea suelta del asiento a 1625 con caja a 1580.
        $data = IngresoEgresoCotizacionMonedaSupport::alinearCotizacionesConOperacion([
            'moneda_ids' => [2],
            'cotizaciones' => [1580],
            'montos' => [-29.96],
            'monedaasiento_ids' => [2, 2, 2],
            'cotizacionasientos' => [1580, 1580, 1625],
            'debeasientos' => [0, 29.94, 0.02],
            'haberasientos' => [29.96, 0, 0],
            'moneda_emitido_ids' => [2],
            'cotizacioncheque_emitidos' => [1625],
            'montocheque_emitidos' => [0],
        ]);

        $this->assertEqualsWithDelta(1580.0, (float) $data['cotizacionasientos'][0], 0.0001);
        $this->assertEqualsWithDelta(1580.0, (float) $data['cotizacionasientos'][1], 0.0001);
        $this->assertEqualsWithDelta(1580.0, (float) $data['cotizacionasientos'][2], 0.0001);
        $this->assertEqualsWithDelta(1580.0, (float) $data['cotizacioncheque_emitidos'][0], 0.0001);
    }

    public function test_corta_si_la_caja_tiene_dos_cotizaciones_para_la_misma_moneda(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('más de una cotización');

        IngresoEgresoCotizacionMonedaSupport::alinearCotizacionesConOperacion([
            'moneda_ids' => [2, 2],
            'cotizaciones' => [1580, 1625],
            'montos' => [-20, -10],
        ]);
    }
}
