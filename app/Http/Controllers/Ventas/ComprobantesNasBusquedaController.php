<?php

namespace App\Http\Controllers\Ventas;

use App\Http\Controllers\Controller;
use App\Services\Ventas\ComprobantesNasBusquedaService;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\ComprobantesNasBusquedaFiltros;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ComprobantesNasBusquedaController extends Controller
{
    public function __construct(
        private readonly ComprobantesNasBusquedaService $busquedaService,
    ) {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        $this->assertElBierzo();
        can('listar-comprobantes-nas');

        $filtros = ComprobantesNasBusquedaFiltros::resolverDesdeRequest($request);
        $consultado = false;
        $filas = null;

        if ($request->boolean('consultar') && ComprobantesNasBusquedaFiltros::tieneCriteriosAplicados($filtros)) {
            ini_set('memory_limit', '512M');
            ini_set('max_execution_time', '120');

            $perPage = max(10, min(200, (int) $request->input('per_page', 50)));
            $page = max(1, (int) $request->input('page', 1));
            $filas = $this->busquedaService->paginar($filtros, $perPage, $page);
            $consultado = true;
        }

        $filtrosQuery = ComprobantesNasBusquedaFiltros::paraQueryString($filtros);
        if ($consultado) {
            $filtrosQuery['consultar'] = 1;
        }
        if ($filas instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator) {
            $filas->appends($filtrosQuery);
        }

        return view('ventas.comprobantes_nas.index', [
            'filtros' => $filtros,
            'filtrosQuery' => $filtrosQuery,
            'consultado' => $consultado,
            'filas' => $filas,
            'avisos' => $consultado ? $this->busquedaService->avisos() : [],
            'opcionesTipo' => ComprobantesNasBusquedaFiltros::opcionesTipo(),
        ]);
    }

    public function verPdf(Request $request): BinaryFileResponse
    {
        $this->assertElBierzo();
        can('listar-comprobantes-nas');

        $ruta = $this->busquedaService->resolverRutaPorToken((string) $request->query('token', ''));
        if ($ruta === null) {
            abort(404, 'PDF no encontrado en el NAS');
        }

        $nombre = basename($ruta);

        return response()->file($ruta, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nombre.'"',
        ]);
    }

    private function assertElBierzo(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            abort(404);
        }
    }
}
