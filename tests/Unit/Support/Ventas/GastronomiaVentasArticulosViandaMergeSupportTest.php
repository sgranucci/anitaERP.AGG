<?php

namespace Tests\Unit\Support\Ventas;

use App\Support\Ventas\GastronomiaVentasArticulosViandaMergeSupport;
use PHPUnit\Framework\TestCase;

/**
 * Test puro (sin BD). Las viandas entran al informe de ventas de artículos como staff.
 */
class GastronomiaVentasArticulosViandaMergeSupportTest extends TestCase
{
    public function test_agrega_articulo_que_solo_tiene_vianda(): void
    {
        $filas = GastronomiaVentasArticulosViandaMergeSupport::fusionar(
            [
                $this->factura(10, 'V0950', 'CIGARRILLOS', 2483, 2483, 17381, 0, 0),
            ],
            [
                $this->vianda(11, 'V0951', 'REFRIGERIO LUNES', 483),
            ],
        );

        self::assertCount(2, $filas);
        self::assertSame('V0950', $filas[0]->sku);
        self::assertSame('V0951', $filas[1]->sku);
        self::assertSame(483.0, $filas[1]->cant_staff);
        self::assertSame(483.0, $filas[1]->cant_total);
        self::assertSame(0.0, $filas[1]->cant_externa);
        self::assertSame(0.0, $filas[1]->importe_externa);
    }

    public function test_suma_vianda_al_staff_ya_facturado(): void
    {
        $filas = GastronomiaVentasArticulosViandaMergeSupport::fusionar(
            [
                $this->factura(20, 'V0115', 'REFRIGERIO ENSALADA PERSONAL', 1, 0, 0, 0, 1),
            ],
            [
                $this->vianda(20, 'V0115', 'REFRIGERIO ENSALADA PERSONAL', 254),
            ],
        );

        self::assertCount(1, $filas);
        self::assertSame(255.0, $filas[0]->cant_staff);
        self::assertSame(255.0, $filas[0]->cant_total);
    }

    public function test_omite_vianda_en_cero_y_ordena_por_sku(): void
    {
        $filas = GastronomiaVentasArticulosViandaMergeSupport::fusionar(
            [
                $this->factura(3, 'V0971', 'GALLETITAS INVITACION', 200, 0, 0, 200, 0),
            ],
            [
                $this->vianda(4, 'V0957', 'REFRIGERIO DOMINGO', 0),
                $this->vianda(5, 'V0952', 'REFRIGERIO MARTES', 482),
            ],
        );

        self::assertCount(2, $filas);
        self::assertSame('V0952', $filas[0]->sku);
        self::assertSame('V0971', $filas[1]->sku);
    }

    public function test_conserva_la_parte_externa_de_descuentos_parciales(): void
    {
        $factura = $this->factura(30, 'V0102', 'REFRIGERIO', 3, 0, 0, 0, 3);
        $factura->cant_externa_parcial = 2.4;

        $filas = GastronomiaVentasArticulosViandaMergeSupport::fusionar([$factura], []);

        self::assertCount(1, $filas);
        self::assertSame(2.4, $filas[0]->cant_externa_parcial);
        self::assertSame(3.0, $filas[0]->cant_staff);
    }

    public function test_las_viandas_se_suman_desde_la_vigencia(): void
    {
        self::assertSame('2026-12-01', GastronomiaVentasArticulosViandaMergeSupport::fechaDesdeViandas(''));
        self::assertSame('2026-12-01', GastronomiaVentasArticulosViandaMergeSupport::fechaDesdeViandas('2026-11-01'));
        self::assertSame('2026-12-01', GastronomiaVentasArticulosViandaMergeSupport::fechaDesdeViandas('2026-12-01'));
        self::assertSame('2027-01-01', GastronomiaVentasArticulosViandaMergeSupport::fechaDesdeViandas('2027-01-01'));
    }

    private function factura(
        int $id,
        string $sku,
        string $descripcion,
        float $total,
        float $externa,
        float $importe,
        float $invitacion,
        float $staff,
    ): object {
        return (object) [
            'articulo_id' => $id,
            'sku' => $sku,
            'descripcion' => $descripcion,
            'cant_total' => $total,
            'cant_externa' => $externa,
            'importe_externa' => $importe,
            'cant_invitacion' => $invitacion,
            'cant_staff' => $staff,
        ];
    }

    private function vianda(int $id, string $sku, string $descripcion, float $cantStaff): object
    {
        return (object) [
            'articulo_id' => $id,
            'sku' => $sku,
            'descripcion' => $descripcion,
            'cant_staff' => $cantStaff,
        ];
    }
}
