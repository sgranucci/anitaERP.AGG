<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Ventas;

use App\Support\Ventas\FacturaPdfPaginacionSupport;
use PHPUnit\Framework\TestCase;

final class FacturaPdfPaginacionSupportTest extends TestCase
{
    public function test_pocos_items_van_en_una_sola_pagina(): void
    {
        $this->assertCount(1, FacturaPdfPaginacionSupport::paginas($this->items(2), 'admin'));
        $this->assertCount(1, FacturaPdfPaginacionSupport::paginas($this->items(16), 'admin'));
    }

    public function test_mas_que_ultima_parte_reservando_pie(): void
    {
        // 18 no entra con pie (máx. 16): 16 en intermedia + 2 con totales/QR/CAE.
        $paginas = FacturaPdfPaginacionSupport::paginas($this->items(18), 'admin');

        $this->assertCount(2, $paginas);
        $this->assertCount(FacturaPdfPaginacionSupport::ITEMS_ULTIMA_ADMIN, $paginas[0]);
        $this->assertCount(2, $paginas[1]);
    }

    public function test_capacidad_anterior_llena_primera_y_deja_resto_con_pie(): void
    {
        // 20 → 16 + 4 (no 20 en una hoja que empuje el QR solo a la 2.ª).
        $paginas = FacturaPdfPaginacionSupport::paginas($this->items(20), 'admin');

        $this->assertCount(2, $paginas);
        $this->assertCount(FacturaPdfPaginacionSupport::ITEMS_ULTIMA_ADMIN, $paginas[0]);
        $this->assertCount(4, $paginas[1]);
    }

    public function test_mas_de_una_hoja_llena_la_primera_y_deja_el_resto_al_final(): void
    {
        $paginas = FacturaPdfPaginacionSupport::paginas($this->items(21), 'admin');

        $this->assertCount(2, $paginas);
        $this->assertCount(FacturaPdfPaginacionSupport::ITEMS_ANTERIOR_ADMIN, $paginas[0]);
        $this->assertCount(1, $paginas[1]);
    }

    public function test_tres_hojas_cuando_hace_falta(): void
    {
        $paginas = FacturaPdfPaginacionSupport::paginas($this->items(37), 'admin');

        $this->assertCount(3, $paginas);
        $this->assertCount(20, $paginas[0]);
        $this->assertCount(16, $paginas[1]);
        $this->assertCount(1, $paginas[2]);
    }

    public function test_importe_renglon_bierzo_usa_precio_sin_descuento(): void
    {
        $importe = FacturaPdfPaginacionSupport::importeRenglon([
            'cantidad' => 2,
            'preciosindescuento' => 10.5,
            'precio' => 9,
        ], true);

        $this->assertSame(21.0, $importe);
    }

    /**
     * @return list<array{sku: string}>
     */
    private function items(int $n): array
    {
        $filas = [];
        for ($i = 1; $i <= $n; $i++) {
            $filas[] = ['sku' => (string) $i];
        }

        return $filas;
    }
}
