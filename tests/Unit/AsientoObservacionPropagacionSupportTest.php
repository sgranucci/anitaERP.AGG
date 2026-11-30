<?php

namespace Tests\Unit;

use App\Support\Contable\AsientoObservacionPropagacionSupport;
use PHPUnit\Framework\TestCase;

class AsientoObservacionPropagacionSupportTest extends TestCase
{
    public function test_propaga_a_lineas_vacias_o_iguales_a_la_cabecera_anterior(): void
    {
        $r = AsientoObservacionPropagacionSupport::propagarALineas(
            'Pago prov',
            'Prestamo Bibank C1',
            ['', ' pago  PROV ', 'Detalle propio'],
            3
        );

        $this->assertSame(['Prestamo Bibank C1', 'Prestamo Bibank C1', 'Detalle propio'], $r);
    }

    public function test_sin_cambio_de_cabecera_no_toca_las_lineas(): void
    {
        $r = AsientoObservacionPropagacionSupport::propagarALineas('Igual', 'Igual', ['', 'x'], 2);

        $this->assertSame(['', 'x'], $r);
    }

    public function test_cabecera_anterior_vacia_solo_completa_lineas_vacias(): void
    {
        $r = AsientoObservacionPropagacionSupport::propagarALineas('', 'Nueva', ['', 'x'], 2);

        $this->assertSame(['Nueva', 'x'], $r);
    }
}
