<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Compras;

use App\Support\Compras\PagoproveedorPdfLoteFiltros;
use Illuminate\Http\Request;
use Tests\TestCase;

class PagoproveedorPdfLoteFiltrosTest extends TestCase
{
    public function test_rango_y_tipos_por_defecto(): void
    {
        $request = Request::create('/compras/pagoproveedor-pdf-lote', 'GET', [
            'empresa_id' => 3,
            'numero_desde' => '126500',
            'numero_hasta' => '126520',
            'sucursal' => '1',
        ]);

        $filtros = PagoproveedorPdfLoteFiltros::resolverDesdeRequest($request);

        $this->assertSame(3, $filtros['empresa_id']);
        $this->assertSame(126500, $filtros['numero_desde']);
        $this->assertSame(126520, $filtros['numero_hasta']);
        $this->assertSame(1, $filtros['sucursal']);
        $this->assertSame(['opp', 'opa'], $filtros['tipos']);
        $this->assertTrue($filtros['solo_activas']);
        $this->assertTrue(PagoproveedorPdfLoteFiltros::tieneCriteriosAplicados($filtros));
        $this->assertNull(PagoproveedorPdfLoteFiltros::mensajeError($filtros));
    }

    public function test_rechaza_rango_invertido_y_acepta_ids(): void
    {
        $request = Request::create('/compras/pagoproveedor-pdf-lote', 'GET', [
            'empresa_id' => 3,
            'numero_desde' => 200,
            'numero_hasta' => 100,
            'tipos_enviados' => 1,
            'tipos' => ['opp'],
            'ids' => ['10', '0', '10', '22'],
        ]);

        $filtros = PagoproveedorPdfLoteFiltros::resolverDesdeRequest($request);

        $this->assertFalse(PagoproveedorPdfLoteFiltros::tieneCriteriosAplicados($filtros));
        $this->assertNotNull(PagoproveedorPdfLoteFiltros::mensajeError($filtros));
        $this->assertSame([10, 22], PagoproveedorPdfLoteFiltros::idsDesdeRequest($request));
    }

    public function test_seleccion_separa_orden_e_ingreso_egreso(): void
    {
        $request = Request::create('/compras/pagoproveedor-pdf-lote/descargar', 'GET', [
            'ids' => ['pp:30183', 'ie:194104', '22', 'ie:0', 'x'],
        ]);

        $this->assertSame([
            'pp' => [30183, 22],
            'ie' => [194104],
        ], PagoproveedorPdfLoteFiltros::seleccionDesdeRequest($request));
    }

    public function test_limpia_numero_con_texto(): void
    {
        $request = Request::create('/compras/pagoproveedor-pdf-lote', 'GET', [
            'empresa_id' => 1,
            'numero_desde' => 'OPP 126512',
            'tipos_enviados' => 1,
            'tipos' => ['opa'],
            'solo_activas' => 0,
        ]);

        $filtros = PagoproveedorPdfLoteFiltros::resolverDesdeRequest($request);

        $this->assertSame(126512, $filtros['numero_desde']);
        $this->assertNull($filtros['numero_hasta']);
        $this->assertSame(['opa'], $filtros['tipos']);
        $this->assertFalse($filtros['solo_activas']);
        $this->assertTrue(PagoproveedorPdfLoteFiltros::tieneCriteriosAplicados($filtros));
    }
}
