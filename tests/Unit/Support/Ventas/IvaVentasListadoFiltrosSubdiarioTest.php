<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Ventas;

use App\Support\Ventas\IvaVentasListadoFiltros;
use PHPUnit\Framework\TestCase;

final class IvaVentasListadoFiltrosSubdiarioTest extends TestCase
{
    public function test_pasa_subdiario_incluye_factura_t_en_recomendado_y_en_a(): void
    {
        $this->assertTrue(IvaVentasListadoFiltros::pasaSubdiario(
            'T',
            IvaVentasListadoFiltros::SUBDIARIO_VENTAS_A_B
        ));
        $this->assertTrue(IvaVentasListadoFiltros::pasaSubdiario(
            'T',
            IvaVentasListadoFiltros::SUBDIARIO_VENTAS_A
        ));
        $this->assertFalse(IvaVentasListadoFiltros::pasaSubdiario(
            'T',
            IvaVentasListadoFiltros::SUBDIARIO_VENTAS_B
        ));
    }

    public function test_pasa_subdiario_incluye_exportacion_y_m(): void
    {
        foreach (['E', 'M'] as $letra) {
            $this->assertTrue(IvaVentasListadoFiltros::pasaSubdiario(
                $letra,
                IvaVentasListadoFiltros::SUBDIARIO_VENTAS_A_B
            ));
            $this->assertTrue(IvaVentasListadoFiltros::pasaSubdiario(
                $letra,
                IvaVentasListadoFiltros::SUBDIARIO_VENTAS_A
            ));
        }
    }

    public function test_letras_vacias_pasan_todas(): void
    {
        $this->assertTrue(IvaVentasListadoFiltros::pasaLetras('A', ['letras' => []]));
        $this->assertTrue(IvaVentasListadoFiltros::pasaLetras('B', []));
        $this->assertSame([], IvaVentasListadoFiltros::normalizarLetras(null));
        $this->assertSame('', IvaVentasListadoFiltros::formatearLetrasTexto(['letras' => []]));
    }

    public function test_letras_una_o_varias(): void
    {
        $this->assertTrue(IvaVentasListadoFiltros::pasaLetras('a', ['letras' => ['A', 'T']]));
        $this->assertTrue(IvaVentasListadoFiltros::pasaLetras('T', ['letras' => ['A', 'T']]));
        $this->assertFalse(IvaVentasListadoFiltros::pasaLetras('B', ['letras' => ['A', 'T']]));
        $this->assertSame(['A', 'T'], IvaVentasListadoFiltros::normalizarLetras(['a', 'T', 'X', 'A']));
        $this->assertSame('Letras: A, T', IvaVentasListadoFiltros::formatearLetrasTexto(['letras' => ['A', 'T']]));
    }
}
