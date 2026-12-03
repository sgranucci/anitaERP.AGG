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
