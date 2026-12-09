<?php

namespace Tests\Unit\Support\Contable;

use App\Support\Contable\AsientoBalanceSupport;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * Comprobante proveedor #36256: factura en dólares con diferencia de cambio en pesos.
 * Sumar montos crudos marcaba desbalance (−32.175); en pesos el asiento cierra.
 */
class AsientoBalanceSupportPesosMixtoTest extends TestCase
{
    public function test_neto_en_pesos_cierra_con_diferencia_de_cambio(): void
    {
        $lineas = [
            ['monto' => 225.22, 'moneda_id' => 2, 'cotizacion' => 1610],
            ['monto' => 2145.0, 'moneda_id' => 2, 'cotizacion' => 1625],
            ['monto' => -2370.22, 'moneda_id' => 2, 'cotizacion' => 1610],
            ['monto' => -32175.0, 'moneda_id' => 1, 'cotizacion' => 1],
        ];

        $this->assertSame(0.0, AsientoBalanceSupport::netoFirmadoEnPesos($lineas));
    }

    public function test_payload_en_pesos_rechaza_el_desbalance_del_iibb(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('no balancea');

        AsientoBalanceSupport::assertNetoEnPesosDesdePayload([
            'debes' => [84437479.39, 635423.89],
            'haberes' => [0, 73272.52],
            'moneda_ids' => [1, 1],
            'cotizaciones' => [1, 1],
        ]);
    }

    public function test_payload_mixto_que_cierra_en_pesos_pasa(): void
    {
        AsientoBalanceSupport::assertNetoEnPesosDesdePayload([
            'debes' => [225.22, 2145.0, 0, 0],
            'haberes' => [0, 0, 2370.22, 32175],
            'moneda_ids' => [2, 2, 2, 1],
            'cotizaciones' => [1610, 1625, 1610, 1],
        ]);

        $this->assertTrue(true);
    }

    public function test_suma_cruda_sin_cotizacion_da_falso_descuadre(): void
    {
        $lineas = [
            ['monto' => 225.22, 'moneda_id' => 2, 'cotizacion' => 1610],
            ['monto' => 2145.0, 'moneda_id' => 2, 'cotizacion' => 1625],
            ['monto' => -2370.22, 'moneda_id' => 2, 'cotizacion' => 1610],
            ['monto' => -32175.0, 'moneda_id' => 1, 'cotizacion' => 1],
        ];

        $crudo = round(array_sum(array_column($lineas, 'monto')), 2);
        $this->assertSame(-32175.0, $crudo);
        $this->assertNotSame($crudo, AsientoBalanceSupport::netoFirmadoEnPesos($lineas));
    }

    public function test_detalle_incluye_cuenta_y_centro_de_costo(): void
    {
        $linea = new stdClass;
        $linea->monto = -32175.0;
        $linea->moneda_id = 1;
        $linea->cotizacion = 1.0;
        $linea->cuentacontable_id = 1;
        $linea->centrocosto_id = 2;

        $cuenta = new stdClass;
        $cuenta->codigo = '532020001';
        $cuenta->nombre = 'DIFERENCIAS DE CAMBIO';
        $linea->cuentacontables = $cuenta;

        $cc = new stdClass;
        $cc->codigo = '89';
        $cc->nombre = 'Maquinas';
        $linea->centrocostos = $cc;

        $detalle = AsientoBalanceSupport::detalleCuentasYCentrosParaMensaje([$linea]);

        $this->assertStringContainsString('532020001 DIFERENCIAS DE CAMBIO', $detalle);
        $this->assertStringContainsString('CC 89 Maquinas', $detalle);
        $this->assertStringContainsString('-32.175,00', $detalle);
    }
}
