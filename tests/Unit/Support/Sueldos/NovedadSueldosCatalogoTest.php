<?php

namespace Tests\Unit\Support\Sueldos;

use App\Support\Sueldos\NovedadSueldosCatalogo;
use PHPUnit\Framework\TestCase;

class NovedadSueldosCatalogoTest extends TestCase
{
    public function test_estado_grabado_es_activa_o_anulada(): void
    {
        $this->assertSame(['activa', 'anulada'], NovedadSueldosCatalogo::estadosPermitidos());
        $this->assertSame('activa', NovedadSueldosCatalogo::normalizarEstado('pendiente'));
        $this->assertSame('activa', NovedadSueldosCatalogo::normalizarEstado('incluida'));
        $this->assertSame('activa', NovedadSueldosCatalogo::normalizarEstado(''));
        $this->assertSame('anulada', NovedadSueldosCatalogo::normalizarEstado('anulada'));
        $this->assertSame('activa', NovedadSueldosCatalogo::interpretarEstadoImport('incluida'));
        $this->assertSame('activa', NovedadSueldosCatalogo::interpretarEstadoImport('P'));
        $this->assertSame('anulada', NovedadSueldosCatalogo::interpretarEstadoImport('X'));
        $this->assertNull(NovedadSueldosCatalogo::interpretarEstadoImport('otro'));
    }

    public function test_situacion_se_deduce_y_no_se_graba(): void
    {
        $vigente = (object) [
            'estado' => 'activa',
            'fecha_desde' => '2026-01-01',
            'liquidacion_id' => 10,
            'liquidacion_estado' => 'cerrada',
            'liquidacion_numero' => 4,
        ];
        $this->assertSame('Vigente', NovedadSueldosCatalogo::etiquetaSituacion($vigente));

        $liquidada = (object) [
            'estado' => 'incluida',
            'fecha_desde' => null,
            'liquidacion_id' => 10,
            'liquidacion_estado' => 'calculada',
            'liquidacion_numero' => 88,
        ];
        $this->assertSame('Liquidada · N° 88', NovedadSueldosCatalogo::etiquetaSituacion($liquidada));

        $abierta = (object) [
            'estado' => 'pendiente',
            'fecha_desde' => null,
            'liquidacion_id' => 10,
            'liquidacion_estado' => 'borrador',
        ];
        $this->assertSame('Sin liquidar', NovedadSueldosCatalogo::etiquetaSituacion($abierta));

        $suelta = (object) [
            'estado' => 'activa',
            'fecha_desde' => null,
            'liquidacion_id' => null,
        ];
        $this->assertSame('Sin liquidar', NovedadSueldosCatalogo::etiquetaSituacion($suelta));

        $anulada = (object) [
            'estado' => 'anulada',
            'fecha_desde' => '2026-01-01',
        ];
        $this->assertSame('Anulada', NovedadSueldosCatalogo::etiquetaSituacion($anulada));
    }
}
