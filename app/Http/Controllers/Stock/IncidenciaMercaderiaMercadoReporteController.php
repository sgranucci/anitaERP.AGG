<?php

namespace App\Http\Controllers\Stock;

use App\Exports\Stock\IncidenciaMercaderiaMercadoReporteExport;
use App\Http\Controllers\Controller;
use App\Support\Configuracion\EmpresaLogoArchivo;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Reportes\DompdfListadoSupport;
use App\Support\Stock\IncidenciaMercaderiaMercadoReporteFiltros;
use App\Support\Stock\IncidenciaMercaderiaMercadoReporteSupport;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class IncidenciaMercaderiaMercadoReporteController extends Controller
{
    public function index(Request $request)
    {
        $this->assertBierzo();
        can('listar-reporte-incidencia-mercaderia-mercado');

        $filtros = IncidenciaMercaderiaMercadoReporteFiltros::resolverDesdeRequest($request);
        if (! $request->boolean('consultar')) {
            $filtros['fecha_desde'] = $filtros['fecha_desde'] !== '' ? $filtros['fecha_desde'] : date('Y-m-01');
            $filtros['fecha_hasta'] = $filtros['fecha_hasta'] !== '' ? $filtros['fecha_hasta'] : date('Y-m-d');
        }

        $filtrosQuery = IncidenciaMercaderiaMercadoReporteFiltros::paraQueryString($filtros);
        $consultado = $request->boolean('consultar');
        $filas = null;
        $columnas = [];
        $totales = null;
        $aviso = '';
        $error = null;

        if ($consultado) {
            try {
                ini_set('memory_limit', '512M');
                ini_set('max_execution_time', '0');
                $resultado = $this->resultado($filtros);
                $totales = $resultado['totales'];
                $columnas = $resultado['columnas'];
                $aviso = (string) ($resultado['aviso'] ?? '');
                $page = max(1, (int) $request->query('page', 1));
                $porPagina = 50;
                $slice = array_slice($resultado['filas'], ($page - 1) * $porPagina, $porPagina);
                $filas = new LengthAwarePaginator(
                    $slice,
                    count($resultado['filas']),
                    $porPagina,
                    $page,
                    ['path' => $request->url(), 'query' => $filtrosQuery]
                );
            } catch (\InvalidArgumentException $e) {
                $error = $e->getMessage();
                $consultado = false;
            } catch (\Throwable $e) {
                $error = $e->getMessage();
                $consultado = false;
            }
        }

        return view('stock.incidencia_mercaderia_mercado.index', [
            'filtros' => $filtros,
            'filtrosQuery' => $filtrosQuery,
            'consultado' => $consultado,
            'filas' => $filas,
            'columnas' => $columnas,
            'totales' => $totales,
            'aviso' => $aviso,
            'error' => $error,
            'tiposListado' => IncidenciaMercaderiaMercadoReporteFiltros::TIPOS_LISTADO,
            'subtitulo' => IncidenciaMercaderiaMercadoReporteFiltros::subtitulo($filtros),
            'puede_ver_articulo' => can('editar-articulos', false) || can('listar-articulos', false),
        ]);
    }

    public function exportar(Request $request, ?string $formato = null)
    {
        $this->assertBierzo();
        can('listar-reporte-incidencia-mercaderia-mercado');

        ini_set('memory_limit', '512M');
        ini_set('max_execution_time', '0');

        $filtros = IncidenciaMercaderiaMercadoReporteFiltros::resolverDesdeRequest($request);
        try {
            $resultado = $this->resultado($filtros);
        } catch (\Throwable $e) {
            return redirect()
                ->route('reporte_incidencia_mercaderia_mercado', IncidenciaMercaderiaMercadoReporteFiltros::paraQueryString($filtros))
                ->with('mensaje', $e->getMessage());
        }

        $titulo = 'Incidencia de mercadería en el mercado';
        $subtitulo = IncidenciaMercaderiaMercadoReporteFiltros::subtitulo($filtros);
        $formato = strtoupper((string) $formato);
        $logos = EmpresaLogoArchivo::logosCabeceraDesdeColeccion([]);

        if ($formato === 'PDF') {
            $html = view('stock.incidencia_mercaderia_mercado.listado', [
                'filas' => $resultado['filas'],
                'columnas' => $resultado['columnas'],
                'totales' => $resultado['totales'],
                'titulo' => $titulo,
                'subtitulo' => $subtitulo,
                'logosCabecera' => $logos,
                'puede_ver_articulo' => false,
            ])->render();
            $ruta = storage_path('pdf/listados/incidencia_mercaderia_mercado.pdf');
            if (! is_dir(dirname($ruta))) {
                mkdir(dirname($ruta), 0775, true);
            }
            DompdfListadoSupport::guardarLegalLandscape($html, $ruta, [
                'titulo_corto' => 'Incidencia mercadería',
            ]);

            return response()->download($ruta, 'incidencia_mercaderia_mercado.pdf');
        }

        if ($formato === 'EXCEL' || $formato === 'CSV') {
            $export = new IncidenciaMercaderiaMercadoReporteExport(
                $resultado['filas'],
                $resultado['columnas'],
                $titulo,
                $subtitulo,
                $resultado['totales'],
            );
            if ($formato === 'CSV') {
                return $export->download('incidencia_mercaderia_mercado.csv', \Maatwebsite\Excel\Excel::CSV);
            }

            return $export->download('incidencia_mercaderia_mercado.xlsx');
        }

        return redirect()->route(
            'reporte_incidencia_mercaderia_mercado',
            IncidenciaMercaderiaMercadoReporteFiltros::paraQueryString($filtros)
        );
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array{filas: list<array<string, mixed>>, columnas: list<array<string, mixed>>, totales: array<string, mixed>, aviso: string}
     */
    private function resultado(array $filtros): array
    {
        $firma = md5(json_encode($filtros));
        $cache = session('incidencia_mercaderia_mercado_reporte');
        if (is_array($cache) && ($cache['firma'] ?? '') === $firma && is_array($cache['resultado'] ?? null)) {
            return $cache['resultado'];
        }

        $resultado = IncidenciaMercaderiaMercadoReporteSupport::consultar($filtros);
        session(['incidencia_mercaderia_mercado_reporte' => [
            'firma' => $firma,
            'resultado' => $resultado,
        ]]);

        return $resultado;
    }

    private function assertBierzo(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            abort(404);
        }
    }
}
