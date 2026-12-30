<?php

namespace Tests\Unit\Support\Compras;

use App\Support\Compras\ComprobanteProveedorLeyendaOcSupport;
use PHPUnit\Framework\TestCase;

class ComprobanteProveedorLeyendaOcSupportTest extends TestCase
{
    public function test_leyenda_deterministica_usa_items_de_la_oc(): void
    {
        $texto = ComprobanteProveedorLeyendaOcSupport::leyendaDeterministica([
            ['descripcion' => 'Asado', 'detalle' => '', 'cantidad' => 10],
            ['descripcion' => 'Asado', 'detalle' => '', 'cantidad' => 5],
            ['descripcion' => 'Servicio', 'detalle' => 'Limpieza de planta', 'cantidad' => 1],
        ]);

        $this->assertSame('Compra de 15 × Asado, Limpieza de planta', $texto);
    }

    public function test_sin_items_usa_detalle_de_cabecera(): void
    {
        $this->assertSame(
            'Mantenimiento mensual',
            ComprobanteProveedorLeyendaOcSupport::leyendaDeterministica([], 'Mantenimiento mensual')
        );
    }

    public function test_rechaza_leyenda_con_marca_reescrita(): void
    {
        $items = [
            ['descripcion' => 'AGUA SAB LEVITE POMELO X 500', 'detalle' => '', 'cantidad' => 7],
        ];

        $this->assertFalse(ComprobanteProveedorLeyendaOcSupport::leyendaAncladaAItems(
            'Compra de agua Sablevito',
            $items
        ));
        $this->assertTrue(ComprobanteProveedorLeyendaOcSupport::leyendaAncladaAItems(
            'Compra de agua SAB LEVITE pomelo',
            $items
        ));
    }

    public function test_recorta_al_tope_de_leyenda(): void
    {
        $largo = str_repeat('a', 300);
        $recortado = ComprobanteProveedorLeyendaOcSupport::recortar($largo);

        $this->assertSame(255, mb_strlen($recortado));
        $this->assertTrue(str_ends_with($recortado, '…'));
    }
}
