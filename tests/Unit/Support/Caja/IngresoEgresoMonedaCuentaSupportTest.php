<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Caja;

use App\Support\Caja\IngresoEgresoMonedaCuentaSupport;
use PHPUnit\Framework\TestCase;

class IngresoEgresoMonedaCuentaSupportTest extends TestCase
{
    public function test_cuenta_en_dolares_con_renglon_en_pesos_informa_el_desvio(): void
    {
        $mensaje = IngresoEgresoMonedaCuentaSupport::primerDesvio(
            [249, 294],
            [1, 1],
            [1335000, -1335000],
            [
                249 => ['codigo' => '401058/7', 'nombre' => 'BBVA FRANCES C/C EN USD', 'moneda_id' => 2],
                294 => ['codigo' => '00001003', 'nombre' => 'MERCADOPAGO SALDO DISP', 'moneda_id' => 1],
            ],
            [1 => '$', 2 => 'U$S'],
        );

        $this->assertNotNull($mensaje);
        $this->assertStringContainsString('401058/7', $mensaje);
        $this->assertStringContainsString('U$S', $mensaje);
        $this->assertStringContainsString('renglón 1', $mensaje);
    }

    public function test_renglon_en_la_moneda_de_la_cuenta_pasa(): void
    {
        $mensaje = IngresoEgresoMonedaCuentaSupport::primerDesvio(
            [249, 294],
            [2, 1],
            [806.65, -1335000],
            [
                249 => ['codigo' => '401058/7', 'nombre' => 'BBVA FRANCES C/C EN USD', 'moneda_id' => 2],
                294 => ['codigo' => '00001003', 'nombre' => 'MERCADOPAGO SALDO DISP', 'moneda_id' => 1],
            ],
            [1 => '$', 2 => 'U$S'],
        );

        $this->assertNull($mensaje);
    }

    public function test_renglon_sin_importe_no_corta(): void
    {
        $mensaje = IngresoEgresoMonedaCuentaSupport::primerDesvio(
            [249],
            [1],
            [0],
            [
                249 => ['codigo' => '401058/7', 'nombre' => 'BBVA FRANCES C/C EN USD', 'moneda_id' => 2],
            ],
            [1 => '$', 2 => 'U$S'],
        );

        $this->assertNull($mensaje);
    }
}
