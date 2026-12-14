<?php

namespace Tests\Unit\Support\Sueldos;

use App\Support\Listado\ListadoGrillaConfigSupport;
use App\Support\Sueldos\NovedadSueldosListadoColumnas;
use PHPUnit\Framework\TestCase;

class NovedadSueldosListadoColumnasTest extends TestCase
{
    public function test_default_muestra_la_grilla_actual_con_empresa_y_scroll_horizontal(): void
    {
        $visibles = NovedadSueldosListadoColumnas::defaultsVisibles();

        $this->assertSame(
            ['corrida', 'periodo', 'empresa', 'legajo', 'empleado', 'concepto', 'valor1', 'valor2', 'estado', 'situacion', 'vigencia', 'origen'],
            $visibles
        );

        $catalogo = NovedadSueldosListadoColumnas::catalogoActivo();
        $suma = array_sum(array_map(static fn (string $key): int => (int) $catalogo[$key]['ancho'], $visibles));
        $this->assertGreaterThan(ListadoGrillaConfigSupport::ANCHO_PRESUPUESTO_PANTALLA, $suma);
    }

    public function test_normalizar_visibles_descarta_claves_desconocidas(): void
    {
        $this->assertSame(['empresa', 'valor1'], NovedadSueldosListadoColumnas::normalizarVisibles(['empresa', 'xx', 'valor1']));
        $this->assertSame(NovedadSueldosListadoColumnas::defaultsVisibles(), NovedadSueldosListadoColumnas::normalizarVisibles(['xx']));
        $this->assertSame(
            NovedadSueldosListadoColumnas::defaultsVisibles(),
            NovedadSueldosListadoColumnas::normalizarVisibles([
                'corrida', 'periodo', 'empresa', 'legajo', 'empleado', 'concepto',
                'valor1', 'valor2', 'estado', 'vigencia', 'origen',
            ])
        );
    }

    public function test_valor_celda_concepto_estado_y_vigencia(): void
    {
        $row = (object) [
            'concepto_maestro_codigo' => 150,
            'concepto_descripcion' => 'Presentismo',
            'estado' => 'pendiente',
            'fecha_desde' => '2026-01-01',
            'fecha_hasta' => null,
            'valor1' => 1234.5,
            'nombreempresa' => 'Ferli SA',
        ];

        $this->assertSame('150 — Presentismo', NovedadSueldosListadoColumnas::valorCelda($row, 'concepto'));
        $this->assertSame('Activa', NovedadSueldosListadoColumnas::valorCelda($row, 'estado'));
        $this->assertSame('Vigente', NovedadSueldosListadoColumnas::valorCelda($row, 'situacion'));
        $this->assertSame('01/01/2026 — ∞', NovedadSueldosListadoColumnas::valorCelda($row, 'vigencia'));
        $this->assertSame('1.234,50', NovedadSueldosListadoColumnas::valorCelda($row, 'valor1'));
        $this->assertSame('Ferli SA', NovedadSueldosListadoColumnas::valorCelda($row, 'empresa'));
    }

    public function test_vigencia_sin_fechas_es_one_shot(): void
    {
        $row = (object) ['fecha_desde' => null, 'fecha_hasta' => null];

        $this->assertSame('one-shot', NovedadSueldosListadoColumnas::valorCelda($row, 'vigencia'));
    }

    public function test_solo_valores_son_numericos(): void
    {
        $this->assertTrue(NovedadSueldosListadoColumnas::esNumerica('valor1'));
        $this->assertTrue(NovedadSueldosListadoColumnas::esNumerica('valor2'));
        $this->assertFalse(NovedadSueldosListadoColumnas::esNumerica('concepto'));
        $this->assertSame(['valor1', 'valor2'], array_column(NovedadSueldosListadoColumnas::MEDIDAS, 'key'));
    }
}
