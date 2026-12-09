<?php

namespace Tests\Unit\Support\Sueldos;

use App\Support\Sueldos\NovedadSueldosListadoFiltros;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

class NovedadSueldosListadoFiltrosTest extends TestCase
{
    public function test_por_defecto_muestra_todas_las_empresas(): void
    {
        $filtros = NovedadSueldosListadoFiltros::resolverDesdeRequest(Request::create('/sueldos/novedad'));

        $this->assertNull($filtros['empresa_id']);
        $this->assertSame(NovedadSueldosListadoFiltros::SCOPE_TODAS, $filtros['empresa_scope']);
        $this->assertNull(NovedadSueldosListadoFiltros::empresaFiltrada($filtros));
        $this->assertSame(['empresa_todas' => 1], NovedadSueldosListadoFiltros::querySoloEmpresa($filtros));
        $this->assertSame(1, NovedadSueldosListadoFiltros::paraQueryString($filtros)['empresa_todas']);
    }

    public function test_empresa_todas_gana_sobre_empresa_id(): void
    {
        $filtros = NovedadSueldosListadoFiltros::resolverDesdeRequest(Request::create('/sueldos/novedad', 'GET', [
            'empresa_id' => 5,
            'empresa_todas' => 1,
        ]));

        $this->assertNull(NovedadSueldosListadoFiltros::empresaFiltrada($filtros));
    }

    public function test_chip_de_una_empresa(): void
    {
        $filtros = NovedadSueldosListadoFiltros::resolverDesdeRequest(Request::create('/sueldos/novedad', 'GET', [
            'empresa_id' => 4,
        ]));

        $this->assertSame(4, NovedadSueldosListadoFiltros::empresaFiltrada($filtros));
        $this->assertSame(['empresa_id' => 4], NovedadSueldosListadoFiltros::querySoloEmpresa($filtros));
        $qs = NovedadSueldosListadoFiltros::paraQueryString($filtros);
        $this->assertSame(4, $qs['empresa_id']);
        $this->assertArrayNotHasKey('empresa_todas', $qs);
    }

    public function test_corrida_y_empleado_viajan_en_la_query(): void
    {
        $filtros = NovedadSueldosListadoFiltros::resolverDesdeRequest(Request::create('/sueldos/novedad', 'GET', [
            'liquidacion_id' => 12,
            'empleado_id' => 30,
        ]));

        $this->assertFalse(NovedadSueldosListadoFiltros::tieneCriteriosTexto($filtros));
        $this->assertTrue(NovedadSueldosListadoFiltros::tieneCriteriosAplicados($filtros));
        $qs = NovedadSueldosListadoFiltros::paraQueryString($filtros);
        $this->assertSame(12, $qs['liquidacion_id']);
        $this->assertSame(30, $qs['empleado_id']);
    }

    public function test_la_vista_no_pisa_empresa_corrida_ni_empleado(): void
    {
        $base = array_merge(NovedadSueldosListadoFiltros::filtrosVacios(), [
            'empresa_id' => 7,
            'empresa_scope' => NovedadSueldosListadoFiltros::SCOPE_UNA,
            'liquidacion_id' => 3,
            'empleado_id' => 9,
        ]);

        $fusion = NovedadSueldosListadoFiltros::fusionarDesdeVista($base, [
            'modo' => 'qbe',
            'empresa_id' => 99,
            'empresa_scope' => NovedadSueldosListadoFiltros::SCOPE_TODAS,
            'liquidacion_id' => 100,
            'empleado_id' => 200,
            'qbe' => [
                'entre_grupos' => 'and',
                'grupos' => [[
                    'logic' => 'and',
                    'not' => false,
                    'criterios' => [[
                        'campo' => 'concepto',
                        'op' => 'contiene',
                        'valor' => 'presentismo',
                        'valor_hasta' => '',
                    ]],
                ]],
            ],
        ]);

        $this->assertSame(7, $fusion['empresa_id']);
        $this->assertSame(NovedadSueldosListadoFiltros::SCOPE_UNA, $fusion['empresa_scope']);
        $this->assertSame(3, $fusion['liquidacion_id']);
        $this->assertSame(9, $fusion['empleado_id']);
        $this->assertSame('qbe', $fusion['modo']);
        $this->assertTrue(NovedadSueldosListadoFiltros::tieneCriteriosTexto($fusion));
    }

    public function test_limpiar_conserva_empresa_y_quita_la_busqueda(): void
    {
        $filtros = NovedadSueldosListadoFiltros::resolverDesdeRequest(Request::create('/sueldos/novedad', 'GET', [
            'filtro_limpiar' => 1,
            'empresa_id' => 2,
            'filtro_valor' => 'perez',
        ]));

        $this->assertTrue($filtros['_limpiar']);
        $this->assertSame(2, NovedadSueldosListadoFiltros::empresaFiltrada($filtros));
        $this->assertFalse(NovedadSueldosListadoFiltros::tieneCriteriosTexto($filtros));

        $fusion = NovedadSueldosListadoFiltros::fusionarDesdeVista($filtros, [
            'modo' => 'todos',
            'valor' => 'gomez',
        ]);

        $this->assertSame(2, $fusion['empresa_id']);
        $this->assertFalse(NovedadSueldosListadoFiltros::tieneCriteriosTexto($fusion));
        $this->assertArrayNotHasKey('_limpiar', $fusion);
    }

    public function test_busqueda_rapida_descarta_el_qbe(): void
    {
        $filtros = NovedadSueldosListadoFiltros::resolverDesdeRequest(Request::create('/sueldos/novedad', 'GET', [
            'filtro_busqueda_rapida' => 1,
            'filtro_valor' => 'ana',
            'qbe' => [
                'grupos' => [[
                    'criterios' => [['campo' => 'legajo', 'op' => 'igual', 'valor' => '10']],
                ]],
            ],
        ]));

        $this->assertSame(NovedadSueldosListadoFiltros::MODO_TODOS, $filtros['modo']);
        $this->assertSame('ana', $filtros['valor']);
        $this->assertSame('ana', NovedadSueldosListadoFiltros::paraQueryString($filtros)['filtro_valor']);
    }

    public function test_vigencia_no_es_filtrable_ni_ordenable(): void
    {
        $this->assertArrayNotHasKey('vigencia', NovedadSueldosListadoFiltros::campos());
        $this->assertArrayNotHasKey('vigencia', NovedadSueldosListadoFiltros::camposOrdenables());
        $this->assertArrayHasKey('empresa', NovedadSueldosListadoFiltros::campos());
        $this->assertArrayHasKey('concepto', NovedadSueldosListadoFiltros::camposOrdenables());
    }
}
