<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Ventas;

use App\Models\Stock\Articulo;
use App\Models\Stock\Unidadmedida;
use App\Support\Ventas\ArticuloCantidadAKilosSupport;
use Tests\TestCase;

/**
 * Test puro (sin BD): UN/CAJ con peso → kilos; KG queda igual.
 */
final class ArticuloCantidadAKilosSupportTest extends TestCase
{
    public function test_unidad_con_peso_convierte_a_kilos(): void
    {
        $articulo = $this->articuloConUm('UN', 0.15, 30);

        $this->assertSame(112.5, ArticuloCantidadAKilosSupport::aKilos(750.0, $articulo));
    }

    public function test_caja_con_peso_y_envase_convierte_a_kilos(): void
    {
        $articulo = $this->articuloConUm('CAJ', 0.15, 30);

        // 25 cajas × 30 un × 0.15 kg
        $this->assertSame(112.5, ArticuloCantidadAKilosSupport::aKilos(25.0, $articulo));
    }

    public function test_kilo_no_convierte(): void
    {
        $articulo = $this->articuloConUm('KG', 1.0, 0);

        $this->assertSame(112.5, ArticuloCantidadAKilosSupport::aKilos(112.5, $articulo));
    }

    public function test_total_kilos_incluye_bonificacion(): void
    {
        $articulo = $this->articuloConUm('UN', 0.15, 30);
        $total = ArticuloCantidadAKilosSupport::totalKilosDesdeItems(
            [
                ['articulo_id' => 1, 'cantidad' => 750.0, 'kilodescuento' => 0.0],
                ['articulo_id' => 1, 'cantidad' => 0.0, 'kilodescuento' => 30.0],
            ],
            [1 => $articulo],
            true
        );

        $this->assertSame(117.0, $total);
    }

    public function test_total_kilos_excluye_sin_suma_kilos(): void
    {
        $mercaderia = $this->articuloConUm('KG', 1.0, 0);
        $flete = $this->articuloConUm('KG', 1.0, 0);
        $flete->suma_kilos = false;

        $total = ArticuloCantidadAKilosSupport::totalKilosDesdeItems(
            [
                ['articulo_id' => 1, 'cantidad' => 22.0, 'kilodescuento' => 0.0],
                ['articulo_id' => 2, 'cantidad' => 22.0, 'kilodescuento' => 0.0],
            ],
            [1 => $mercaderia, 2 => $flete],
            true
        );

        $this->assertSame(22.0, $total);
    }

    private function articuloConUm(string $abreviatura, float $peso, float $uxe): Articulo
    {
        $um = new Unidadmedida;
        $um->abreviatura = $abreviatura;

        $articulo = new Articulo;
        $articulo->peso = $peso;
        $articulo->unidadesxenvase = $uxe;
        $articulo->setRelation('unidadesdemedidas', $um);

        return $articulo;
    }
}
