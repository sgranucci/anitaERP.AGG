<?php

namespace Tests\Unit\Sueldos;

use App\Support\Sueldos\LiquidacionSueldosListadoFiltros;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

class LiquidacionSueldosListadoFiltrosEmpresaTest extends TestCase
{
    public function test_sin_parametro_queda_en_todas(): void
    {
        $filtros = LiquidacionSueldosListadoFiltros::resolverDesdeRequest(Request::create('/corridas', 'GET'));

        $this->assertSame(LiquidacionSueldosListadoFiltros::SCOPE_TODAS, $filtros['empresa_scope']);
        $this->assertNull($filtros['empresa_id']);
        $this->assertSame(1, LiquidacionSueldosListadoFiltros::paraQueryString($filtros)['empresa_todas']);
        $this->assertFalse(LiquidacionSueldosListadoFiltros::tieneCriteriosAplicados($filtros));
    }

    public function test_empresa_id_selecciona_una(): void
    {
        $filtros = LiquidacionSueldosListadoFiltros::resolverDesdeRequest(
            Request::create('/corridas', 'GET', ['empresa_id' => 4])
        );

        $this->assertSame(LiquidacionSueldosListadoFiltros::SCOPE_UNA, $filtros['empresa_scope']);
        $this->assertSame(4, $filtros['empresa_id']);
        $query = LiquidacionSueldosListadoFiltros::paraQueryString($filtros);
        $this->assertSame(4, $query['empresa_id']);
        $this->assertArrayNotHasKey('empresa_todas', $query);
        $this->assertFalse(LiquidacionSueldosListadoFiltros::tieneCriteriosAplicados($filtros));
    }

    public function test_empresa_todas_pisa_un_id(): void
    {
        $filtros = LiquidacionSueldosListadoFiltros::resolverDesdeRequest(
            Request::create('/corridas', 'GET', ['empresa_todas' => 1, 'empresa_id' => 4])
        );

        $this->assertSame(LiquidacionSueldosListadoFiltros::SCOPE_TODAS, $filtros['empresa_scope']);
        $this->assertNull($filtros['empresa_id']);
    }

    public function test_acepta_el_select_viejo_del_panel(): void
    {
        $filtros = LiquidacionSueldosListadoFiltros::resolverDesdeRequest(
            Request::create('/corridas', 'GET', ['filtro_empresa_id' => 7])
        );

        $this->assertSame(7, $filtros['empresa_id']);
        $this->assertSame(LiquidacionSueldosListadoFiltros::SCOPE_UNA, $filtros['empresa_scope']);
    }

    public function test_filtro_limpiar_conserva_el_chip_y_borra_el_texto(): void
    {
        $filtros = LiquidacionSueldosListadoFiltros::resolverDesdeRequest(
            Request::create('/corridas', 'GET', [
                'filtro_limpiar' => 1,
                'empresa_id' => 3,
                'filtro_valor' => 'junio',
                'filtro_tipo' => 'mensual',
            ])
        );

        $this->assertSame(3, $filtros['empresa_id']);
        $this->assertSame(LiquidacionSueldosListadoFiltros::SCOPE_UNA, $filtros['empresa_scope']);
        $this->assertSame('', $filtros['valor']);
        $this->assertSame('', $filtros['tipo']);
        $this->assertSame(['empresa_id' => 3], LiquidacionSueldosListadoFiltros::querySoloEmpresa($filtros));
    }

    public function test_query_solo_empresa_descarta_el_resto_de_filtros(): void
    {
        $filtros = LiquidacionSueldosListadoFiltros::resolverDesdeRequest(
            Request::create('/corridas', 'GET', [
                'empresa_id' => 3,
                'filtro_valor' => 'junio',
                'filtro_tipo' => 'mensual',
            ])
        );

        $this->assertSame('junio', $filtros['valor']);
        $this->assertSame(['empresa_id' => 3], LiquidacionSueldosListadoFiltros::querySoloEmpresa($filtros));
    }
}
