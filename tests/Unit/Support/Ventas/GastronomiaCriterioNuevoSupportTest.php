<?php

namespace Tests\Unit\Support\Ventas;

use App\Support\Ventas\GastronomiaAnaliticoReporteFiltros;
use App\Support\Ventas\GastronomiaArticulosVendidosCacheSupport;
use App\Support\Ventas\GastronomiaCriterioNuevoSupport;
use App\Support\Ventas\GastronomiaVentasArticulosReporteFiltros;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

/**
 * Test puro (sin BD). Sin tilde, los reportes salen con el método anterior.
 */
class GastronomiaCriterioNuevoSupportTest extends TestCase
{
    public function test_por_defecto_usa_el_metodo_anterior(): void
    {
        $filtros = GastronomiaVentasArticulosReporteFiltros::resolverDesdeRequest(new Request);

        self::assertFalse(GastronomiaCriterioNuevoSupport::activo($filtros));
        self::assertFalse(GastronomiaCriterioNuevoSupport::activo([]));
        self::assertSame('', GastronomiaCriterioNuevoSupport::sufijoSubtitulo($filtros));
        self::assertArrayNotHasKey(
            GastronomiaCriterioNuevoSupport::CAMPO,
            GastronomiaVentasArticulosReporteFiltros::paraQueryString($filtros),
        );
    }

    public function test_el_tilde_viaja_a_paginacion_y_exportacion(): void
    {
        $filtros = GastronomiaVentasArticulosReporteFiltros::resolverDesdeRequest(
            new Request([GastronomiaCriterioNuevoSupport::CAMPO => '1']),
        );

        self::assertTrue(GastronomiaCriterioNuevoSupport::activo($filtros));
        self::assertSame(
            1,
            GastronomiaVentasArticulosReporteFiltros::paraQueryString($filtros)[GastronomiaCriterioNuevoSupport::CAMPO],
        );
    }

    public function test_el_cache_no_mezcla_los_dos_metodos(): void
    {
        $anterior = ['empresa_ids' => [1], 'fecha_desde' => '2026-12-01', 'fecha_hasta' => '2026-12-27'];
        $nuevo = $anterior + [GastronomiaCriterioNuevoSupport::CAMPO => true];

        self::assertNotSame(
            GastronomiaAnaliticoReporteFiltros::firma($anterior),
            GastronomiaAnaliticoReporteFiltros::firma($nuevo),
        );
        self::assertNotSame(
            GastronomiaArticulosVendidosCacheSupport::firma($anterior),
            GastronomiaArticulosVendidosCacheSupport::firma($nuevo),
        );
    }
}
