<?php

namespace Tests\Unit\Support\Compras;

use App\Support\Compras\OrdencompraLegajoBandejaFiltros;
use App\Support\Compras\OrdencompraListadoFiltros;
use Illuminate\Http\Request;
use Tests\TestCase;

class OrdencompraLegajoBandejaFiltrosTest extends TestCase
{
    public function test_default_usa_primera_empresa_y_pendientes(): void
    {
        $filtros = OrdencompraLegajoBandejaFiltros::resolverDesdeRequest(
            Request::create('/compras/legajos', 'GET'),
            4
        );

        $this->assertSame(4, $filtros['empresa_id']);
        $this->assertSame('una', $filtros['empresa_scope']);
        $this->assertSame(OrdencompraLegajoBandejaFiltros::VISTA_PENDIENTES, $filtros['vista']);
        $this->assertSame(OrdencompraLegajoBandejaFiltros::TAB_TODOS, $filtros['tab']);
        $this->assertSame('', $filtros['atajo']);
        $this->assertSame(OrdencompraListadoFiltros::MODO_TODOS, $filtros['modo']);
    }

    public function test_conserva_vista_atajo_y_documentos(): void
    {
        $filtros = OrdencompraLegajoBandejaFiltros::resolverDesdeRequest(
            Request::create('/compras/legajos', 'GET', [
                'vista' => OrdencompraLegajoBandejaFiltros::VISTA_CXP,
                'tab' => OrdencompraLegajoBandejaFiltros::TAB_GASTRONOMIA,
                'atajo' => OrdencompraLegajoBandejaFiltros::ATAJO_LISTO_CARGAR,
                'nro_oc' => '4012',
                'nro_factura' => '1234',
                'nro_com' => '88',
                'nro_op' => '55',
                'nro_cliente' => '86691-1',
                'empresa_todas' => 1,
            ])
        );

        $this->assertSame(OrdencompraLegajoBandejaFiltros::VISTA_CXP, $filtros['vista']);
        $this->assertSame(OrdencompraLegajoBandejaFiltros::TAB_GASTRONOMIA, $filtros['tab']);
        $this->assertSame('', $filtros['atajo']);
        $this->assertSame('4012', $filtros['nro_oc']);
        $this->assertSame('1234', $filtros['nro_factura']);
        $this->assertSame('88', $filtros['nro_com']);
        $this->assertSame('55', $filtros['nro_op']);
        $this->assertSame('86691-1', $filtros['nro_cliente']);
        $this->assertNull($filtros['empresa_id']);
    }

    public function test_buscar_por_nro_oc_limpia_atajo_devueltos(): void
    {
        $filtros = OrdencompraLegajoBandejaFiltros::resolverDesdeRequest(
            Request::create('/compras/legajos', 'GET', [
                'vista' => OrdencompraLegajoBandejaFiltros::VISTA_CXP,
                'atajo' => OrdencompraLegajoBandejaFiltros::ATAJO_DEVUELTOS,
                'nro_oc' => '226595',
            ])
        );

        $this->assertSame('', $filtros['atajo']);
        $this->assertSame('226595', $filtros['nro_oc']);
        $this->assertSame(OrdencompraLegajoBandejaFiltros::VISTA_CXP, $filtros['vista']);
        $this->assertSame('todas', $filtros['empresa_scope']);
        $this->assertNull($filtros['empresa_id']);
    }

    public function test_buscar_por_nro_factura_limpia_atajo_y_abre_todas_las_empresas(): void
    {
        $filtros = OrdencompraLegajoBandejaFiltros::resolverDesdeRequest(
            Request::create('/compras/legajos', 'GET', [
                'vista' => OrdencompraLegajoBandejaFiltros::VISTA_PENDIENTES,
                'atajo' => OrdencompraLegajoBandejaFiltros::ATAJO_LISTO_CARGAR,
                'nro_factura' => '17467',
                'empresa_id' => 1,
            ]),
            1
        );

        $this->assertSame('', $filtros['atajo']);
        $this->assertSame('17467', $filtros['nro_factura']);
        $this->assertSame('todas', $filtros['empresa_scope']);
        $this->assertNull($filtros['empresa_id']);
        $this->assertSame(OrdencompraLegajoBandejaFiltros::VISTA_PENDIENTES, $filtros['vista']);
    }

    public function test_campos_directos_abren_todas_las_empresas(): void
    {
        foreach (['nro_oc' => '225626', 'nro_com' => '169874', 'nro_op' => '58625', 'nro_cliente' => '9102535', 'filtro_valor' => 'PINTURERIAS REX'] as $campo => $valor) {
            $filtros = OrdencompraLegajoBandejaFiltros::resolverDesdeRequest(
                Request::create('/compras/legajos', 'GET', [
                    'vista' => OrdencompraLegajoBandejaFiltros::VISTA_PENDIENTES,
                    'atajo' => OrdencompraLegajoBandejaFiltros::ATAJO_DEVUELTOS,
                    $campo => $valor,
                    'empresa_id' => 1,
                ]),
                1
            );

            $this->assertSame('', $filtros['atajo'], $campo);
            $this->assertSame('todas', $filtros['empresa_scope'], $campo);
            $this->assertNull($filtros['empresa_id'], $campo);
        }
    }

    public function test_numero_documento_acepta_formato_afip(): void
    {
        $this->assertSame(17467, OrdencompraLegajoBandejaFiltros::numeroDocumentoDesdeTexto('17467'));
        $this->assertSame(17467, OrdencompraLegajoBandejaFiltros::numeroDocumentoDesdeTexto('00017467'));
        $this->assertSame(17467, OrdencompraLegajoBandejaFiltros::numeroDocumentoDesdeTexto('0370-00017467'));
        $this->assertSame(17467, OrdencompraLegajoBandejaFiltros::numeroDocumentoDesdeTexto('A 0370-00017467'));
        $this->assertNull(OrdencompraLegajoBandejaFiltros::numeroDocumentoDesdeTexto('PINTURERIAS REX'));
    }

    public function test_listo_cargar_desde_pendientes_abre_cuentas_a_pagar(): void
    {
        $filtros = OrdencompraLegajoBandejaFiltros::resolverDesdeRequest(
            Request::create('/compras/legajos', 'GET', [
                'vista' => OrdencompraLegajoBandejaFiltros::VISTA_PENDIENTES,
                'atajo' => OrdencompraLegajoBandejaFiltros::ATAJO_LISTO_CARGAR,
            ])
        );

        $this->assertSame(OrdencompraLegajoBandejaFiltros::VISTA_CXP, $filtros['vista']);
        $this->assertSame(OrdencompraLegajoBandejaFiltros::ATAJO_LISTO_CARGAR, $filtros['atajo']);
    }

    public function test_query_string_incluye_bandeja_y_filtros_inteligentes(): void
    {
        $q = OrdencompraLegajoBandejaFiltros::paraQueryString([
            'vista' => OrdencompraLegajoBandejaFiltros::VISTA_PAGOS,
            'tab' => OrdencompraLegajoBandejaFiltros::TAB_RESTO,
            'atajo' => OrdencompraLegajoBandejaFiltros::ATAJO_CON_PAGO,
            'nro_factura' => '99',
            'nro_cliente' => '03114013-7',
            'empresa_id' => 2,
            'empresa_scope' => 'una',
            'modo' => OrdencompraListadoFiltros::MODO_CAMPO,
            'campo' => 'nombreproveedor',
            'operador' => 'contiene',
            'valor' => 'Kandiko',
        ]);

        $this->assertSame(OrdencompraLegajoBandejaFiltros::VISTA_PAGOS, $q['vista']);
        $this->assertSame(OrdencompraLegajoBandejaFiltros::TAB_RESTO, $q['tab']);
        $this->assertSame(OrdencompraLegajoBandejaFiltros::ATAJO_CON_PAGO, $q['atajo']);
        $this->assertSame('99', $q['nro_factura']);
        $this->assertSame('03114013-7', $q['nro_cliente']);
        $this->assertSame(2, $q['empresa_id']);
        $this->assertSame(OrdencompraListadoFiltros::MODO_CAMPO, $q['filtro_modo']);
        $this->assertSame('Kandiko', $q['filtro_valor']);
    }

    public function test_defaults_cuentas_a_pagar(): void
    {
        $q = OrdencompraLegajoBandejaFiltros::defaultsCuentasAPagarQuery();

        $this->assertSame(OrdencompraLegajoBandejaFiltros::VISTA_CXP, $q['vista']);
        $this->assertSame(OrdencompraLegajoBandejaFiltros::TAB_TODOS, $q['tab']);
        $this->assertSame(1, $q['empresa_todas']);
        $this->assertSame(OrdencompraLegajoBandejaFiltros::ATAJO_LISTO_CARGAR, $q['atajo']);
    }

    public function test_atajo_devueltos_fuerza_vista_pendientes(): void
    {
        $filtros = OrdencompraLegajoBandejaFiltros::resolverDesdeRequest(
            Request::create('/compras/legajos', 'GET', [
                'vista' => OrdencompraLegajoBandejaFiltros::VISTA_CXP,
                'atajo' => OrdencompraLegajoBandejaFiltros::ATAJO_DEVUELTOS,
            ])
        );

        $this->assertSame(OrdencompraLegajoBandejaFiltros::VISTA_PENDIENTES, $filtros['vista']);
        $this->assertSame(OrdencompraLegajoBandejaFiltros::ATAJO_DEVUELTOS, $filtros['atajo']);
    }

    public function test_contexto_incluye_atajo_y_nros(): void
    {
        $this->assertFalse(
            OrdencompraLegajoBandejaFiltros::requestTraeContexto(
                Request::create('/compras/legajos', 'GET')
            )
        );
        $this->assertTrue(
            OrdencompraLegajoBandejaFiltros::requestTraeContexto(
                Request::create('/compras/legajos', 'GET', ['atajo' => 'listo_cargar'])
            )
        );
        $this->assertTrue(
            OrdencompraLegajoBandejaFiltros::requestTraeContexto(
                Request::create('/compras/legajos', 'GET', ['nro_oc' => '12'])
            )
        );
        $this->assertTrue(
            OrdencompraLegajoBandejaFiltros::requestTraeContexto(
                Request::create('/compras/legajos', 'GET', ['nro_cliente' => '86691-1'])
            )
        );
    }
}
