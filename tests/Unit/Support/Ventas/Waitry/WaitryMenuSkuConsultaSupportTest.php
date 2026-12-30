<?php

namespace Tests\Unit\Support\Ventas\Waitry;

use App\Support\Ventas\Waitry\WaitryMenuSkuConsultaSupport;
use PHPUnit\Framework\TestCase;

final class WaitryMenuSkuConsultaSupportTest extends TestCase
{
    public function test_encuentra_sku_en_categoria_publica(): void
    {
        $data = [
            'ok' => true,
            'response' => [
                [
                    'title' => 'Sandwiches',
                    'categories' => [
                        [
                            'name' => 'Sandwiches',
                            'items' => [
                                ['externalId' => 'V0241', 'externalCode' => 'V0241', 'name' => 'Sandwich Jamon Cocido'],
                                ['externalId' => 'v0242', 'externalCode' => 'V0242', 'name' => 'Sandwich Queso'],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->assertTrue(WaitryMenuSkuConsultaSupport::skuEnMenu($data, 'V0242'));
        $this->assertTrue(WaitryMenuSkuConsultaSupport::skuEnMenu($data, 'v0241'));
        $this->assertFalse(WaitryMenuSkuConsultaSupport::skuEnMenu($data, 'V0999'));
    }

    public function test_sin_items_no_marca_el_sku(): void
    {
        $this->assertFalse(WaitryMenuSkuConsultaSupport::skuEnMenu([
            'response' => [
                ['title' => 'SIN MENU', 'categories' => []],
            ],
        ], 'V0242'));
    }
}
