<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Contable\IngresosBrutos;

use App\Support\Contable\IngresosBrutos\IngresosBrutosListadoFiltros;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

class IngresosBrutosListadoFiltrosPeriodoTest extends TestCase
{
    public function test_sin_periodo_usa_el_mes_anterior(): void
    {
        $filtros = IngresosBrutosListadoFiltros::resolverDesdeRequest(Request::create('/ingresos-brutos', 'GET'));

        $this->assertSame(
            date('Ym', strtotime('first day of last month')),
            $filtros['periodo']
        );
    }

    public function test_respeta_el_mes_elegido(): void
    {
        $filtros = IngresosBrutosListadoFiltros::resolverDesdeRequest(Request::create('/ingresos-brutos', 'GET', [
            'periodo_anio' => 2026,
            'periodo_mes_num' => '01',
        ]));

        $this->assertSame('202601', $filtros['periodo']);
    }

    public function test_pago_a_cuenta_salta_sin_fechas_toma_hoy(): void
    {
        $filtros = $this->resolverPagoCuentaSalta(['liquidacion' => 3]);

        $this->assertSame(0, $filtros['liquidacion']);
        $this->assertSame(date('Y-m-d'), $filtros['fecha_desde']);
        $this->assertSame(date('Y-m-d'), $filtros['fecha_hasta']);
    }

    public function test_pago_a_cuenta_salta_sin_hasta_es_un_solo_dia(): void
    {
        $filtros = $this->resolverPagoCuentaSalta(['fecha_desde' => '2026-12-16']);

        $this->assertSame('2026-12-16', $filtros['fecha_hasta']);
        $this->assertSame('16/12/2026', IngresosBrutosListadoFiltros::formatearPeriodoTexto($filtros));
    }

    public function test_pago_a_cuenta_salta_respeta_el_rango_elegido(): void
    {
        $filtros = $this->resolverPagoCuentaSalta(['fecha_desde' => '2026-12-16', 'fecha_hasta' => '2026-12-18']);

        $this->assertSame('2026-12-16', $filtros['fecha_desde']);
        $this->assertSame('2026-12-18', $filtros['fecha_hasta']);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function resolverPagoCuentaSalta(array $query): array
    {
        return IngresosBrutosListadoFiltros::resolverDesdeRequest(Request::create('/ingresos-brutos', 'GET', $query + [
            'tipo' => IngresosBrutosListadoFiltros::TIPO_ACTA_SALTA,
        ]));
    }
}
