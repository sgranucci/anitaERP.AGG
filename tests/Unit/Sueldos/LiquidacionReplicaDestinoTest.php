<?php

namespace Tests\Unit\Sueldos;

use App\Support\Sueldos\LiquidacionReplicaDestino;
use PHPUnit\Framework\TestCase;

class LiquidacionReplicaDestinoTest extends TestCase
{
    public function test_solo_empresa_actual_no_replica_corrida_ni_novedades(): void
    {
        $r = LiquidacionReplicaDestino::resolver('actual', 1, [1, 2, 3], [2], false);

        $this->assertSame([], $r['corridas']);
        $this->assertSame([], $r['novedades']);
    }

    public function test_elegir_replica_la_corrida_solo_a_las_marcadas_del_grupo(): void
    {
        $r = LiquidacionReplicaDestino::resolver('elegir', 1, [1, 2, 3, 4], [2, 4, 9, 1], false);

        $this->assertSame([2, 4], $r['corridas']);
        $this->assertSame([], $r['novedades']);
    }

    public function test_el_boton_de_novedades_copia_al_resto_del_grupo(): void
    {
        $r = LiquidacionReplicaDestino::resolver('actual', 1, [1, 2, 3], [], true);

        $this->assertSame([], $r['corridas']);
        $this->assertSame([2, 3], $r['novedades']);
    }

    public function test_elegir_y_novedades_son_independientes(): void
    {
        $r = LiquidacionReplicaDestino::resolver('elegir', 5, [5, 6, 7], [6], true);

        $this->assertSame([6], $r['corridas']);
        $this->assertSame([6, 7], $r['novedades']);
    }

    public function test_novedades_van_solo_a_las_empresas_marcadas(): void
    {
        $r = LiquidacionReplicaDestino::resolver('actual', 1, [1, 2, 3], [], true, [3, 1, 9]);

        $this->assertSame([], $r['corridas']);
        $this->assertSame([3], $r['novedades']);
    }

    public function test_sin_grupo_usa_las_empresas_elegidas(): void
    {
        $r = LiquidacionReplicaDestino::resolver('elegir', 1, [], [1, 8, 8, 0], true);

        $this->assertSame([8], $r['corridas']);
        $this->assertSame([8], $r['novedades']);
    }
}
