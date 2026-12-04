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
}
