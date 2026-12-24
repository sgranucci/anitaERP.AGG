<?php

namespace App\Http\Controllers\Stock;

use App\Exports\Stock\StkmovAgrupacionReporteExport;
use App\Http\Controllers\Controller;
use App\Support\Configuracion\EmpresaLogoArchivo;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Reportes\DompdfListadoSupport;
use App\Support\Stock\StkmovAgrupacionReporteFiltros;
use App\Support\Stock\StkmovAgrupacionReporteSupport;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class StkmovAgrupacionReporteController extends Controller
{
    public function index(Request $request)
    {
        $this->assertBierzo();
        can('listar-reporte-movimientos-stock-agrupacion');

        $filtros = StkmovAgrupacionReporteFiltros::resolverDesdeRequest($request);
        if (! $request->boolean('consultar')) {
            $filtros['fecha_desde'] = $filtros['fecha_desde'] !== '' ? $filtros['fecha_desde'] : date('Y-m-01');
            $filtros['fecha_hasta'] = $filtros['fecha_hasta'] !== '' ? $filtros['fecha_hasta'] : date('Y-m-d');
        }

        $signos = StkmovAgrupacionReporteSupport::signosDe($filtros['comprobantes']);
        $filtros['comprobantes'] = array_keys($signos);
        $filtrosQuery = StkmovAgrupacionReporteFiltros::paraQueryString($filtros);
        $consultado = $request->boolean('consultar');
        $filas = null;
        $totales = null;
        $aviso = '';
        $error = null;
        $codigos = array_keys($signos);

        if ($consultado) {
            try {
                ini_set('memory_limit', '512M');
                ini_set('max_execution_time', '0');
                $resultado = $this->resultado($filtros);
                $totales = $resultado['totales'];
                $aviso = (string) ($resultado['aviso'] ?? '');
                $page = max(1, (int) $request->query('page', 1));
                $porPagina = 40;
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

        return view('stock.stkmov_agrupacion_reporte.index', [
            'filtros' => $filtros,
            'filtrosQuery' => $filtrosQuery,
            'consultado' => $consultado,
            'filas' => $filas,
            'totales' => $totales,
            'aviso' => $aviso,
            'error' => $error,
            'codigos' => $codigos,
            'catalogo' => StkmovAgrupacionReporteSupport::catalogo(),
            'subtitulo' => StkmovAgrupacionReporteFiltros::subtitulo($filtros, $codigos),
            'puede_configurar' => can('editar-stkmov-agrupacion-comprobante', false),
            'puede_ver_articulo' => can('editar-articulos', false) || can('listar-articulos', false),
        ]);
    }

    public function exportar(Request $request, ?string $formato = null)
    {
        $this->assertBierzo();
        can('listar-reporte-movimientos-stock-agrupacion');

        ini_set('memory_limit', '512M');
        ini_set('max_execution_time', '0');

        $filtros = StkmovAgrupacionReporteFiltros::resolverDesdeRequest($request);
        $filtros['comprobantes'] = array_keys(StkmovAgrupacionReporteSupport::signosDe($filtros['comprobantes']));
        $codigos = $filtros['comprobantes'];
        try {
            $resultado = $this->resultado($filtros);
        } catch (\Throwable $e) {
            return redirect()
                ->route('reporte_stkmov_agrupacion', StkmovAgrupacionReporteFiltros::paraQueryString($filtros))
                ->with('mensaje', $e->getMessage());
        }

        $titulo = 'Movimientos de stock';
        $subtitulo = StkmovAgrupacionReporteFiltros::subtitulo($filtros, $codigos);
        $formato = strtoupper((string) $formato);
        $logos = EmpresaLogoArchivo::logosCabeceraDesdeColeccion([]);

        if ($formato === 'PDF') {
            $html = view('stock.stkmov_agrupacion_reporte.listado', [
                'filas' => $resultado['filas'],
                'totales' => $resultado['totales'],
                'titulo' => $titulo,
                'subtitulo' => $subtitulo,
                'logosCabecera' => $logos,
                'puede_ver_articulo' => false,
            ])->render();
            $ruta = storage_path('pdf/listados/movimientos_stock_agrupacion.pdf');
            if (! is_dir(dirname($ruta))) {
                mkdir(dirname($ruta), 0775, true);
            }
            DompdfListadoSupport::guardarLegalLandscape($html, $ruta, [
                'titulo_corto' => 'Movimientos por agrupación',
            ]);

            return response()->download($ruta, 'movimientos_stock_agrupacion.pdf');
        }

        if ($formato === 'EXCEL' || $formato === 'CSV') {
            $export = new StkmovAgrupacionReporteExport(
                $resultado['filas'],
                $titulo,
                $subtitulo,
                $resultado['totales'],
            );
            if ($formato === 'CSV') {
                return $export->download('movimientos_stock_agrupacion.csv', \Maatwebsite\Excel\Excel::CSV);
            }

            return $export->download('movimientos_stock_agrupacion.xlsx');
        }

        return redirect()->route(
            'reporte_stkmov_agrupacion',
            StkmovAgrupacionReporteFiltros::paraQueryString($filtros)
        );
    }

    /**
     * @param  array{fecha_desde: string, fecha_hasta: string, comprobantes: list<string>}  $filtros
     * @return array{filas: list<array<string, mixed>>, totales: array<string, mixed>, aviso: string}
     */
    private function resultado(array $filtros): array
    {
        $signos = StkmovAgrupacionReporteSupport::signosDe($filtros['comprobantes'] ?? []);
        $filtros['comprobantes'] = array_keys($signos);
        $firma = md5(json_encode($filtros).'|'.json_encode($signos).'|grupos-venta-00G|sin-pv-villafranca');
        $cache = session('stkmov_agrupacion_reporte');
        if (is_array($cache) && ($cache['firma'] ?? '') === $firma && is_array($cache['resultado'] ?? null)) {
            return $cache['resultado'];
        }

        $resultado = StkmovAgrupacionReporteSupport::consultar($filtros);
        session(['stkmov_agrupacion_reporte' => [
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
