<?php

namespace App\Http\Controllers\Stock;

use App\Exports\Stock\StkmovIntAgrupacionReporteExport;
use App\Http\Controllers\Controller;
use App\Models\Stock\StkmovAgrupacionComprobante;
use App\Support\Configuracion\EmpresaLogoArchivo;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Reportes\DompdfListadoSupport;
use App\Support\Stock\StkmovIntAgrupacionReporteFiltros;
use App\Support\Stock\StkmovIntAgrupacionReporteSupport;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class StkmovIntAgrupacionReporteController extends Controller
{
    public function index(Request $request)
    {
        $this->assertBierzo();
        can('listar-reporte-movimientos-stock-agrupacion-int');

        $filtros = StkmovIntAgrupacionReporteFiltros::resolverDesdeRequest($request);
        if (! $request->boolean('consultar')) {
            $filtros['fecha_desde'] = $filtros['fecha_desde'] !== '' ? $filtros['fecha_desde'] : date('Y-m-01');
            $filtros['fecha_hasta'] = $filtros['fecha_hasta'] !== '' ? $filtros['fecha_hasta'] : date('Y-m-d');
        }

        $filtrosQuery = StkmovIntAgrupacionReporteFiltros::paraQueryString($filtros);
        $consultado = $request->boolean('consultar');
        $filas = null;
        $totales = null;
        $aviso = '';
        $error = null;
        $codigos = array_keys(StkmovAgrupacionComprobante::mapaSignos());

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

        return view('stock.stkmov_int_agrupacion_reporte.index', [
            'filtros' => $filtros,
            'filtrosQuery' => $filtrosQuery,
            'consultado' => $consultado,
            'filas' => $filas,
            'totales' => $totales,
            'aviso' => $aviso,
            'error' => $error,
            'codigos' => $codigos,
            'subtitulo' => StkmovIntAgrupacionReporteFiltros::subtitulo($filtros, $codigos),
            'puede_configurar' => can('editar-stkmov-agrupacion-comprobante', false),
            'puede_ver_articulo' => can('editar-articulos', false) || can('listar-articulos', false),
        ]);
    }

    public function exportar(Request $request, ?string $formato = null)
    {
        $this->assertBierzo();
        can('listar-reporte-movimientos-stock-agrupacion-int');

        ini_set('memory_limit', '512M');
        ini_set('max_execution_time', '0');

        $filtros = StkmovIntAgrupacionReporteFiltros::resolverDesdeRequest($request);
        $codigos = array_keys(StkmovAgrupacionComprobante::mapaSignos());
        try {
            $resultado = $this->resultado($filtros);
        } catch (\Throwable $e) {
            return redirect()
                ->route('reporte_stkmov_int_agrupacion', StkmovIntAgrupacionReporteFiltros::paraQueryString($filtros))
                ->with('mensaje', $e->getMessage());
        }

        $titulo = 'Kilos vendidos totales';
        $subtitulo = StkmovIntAgrupacionReporteFiltros::subtitulo($filtros, $codigos);
        $formato = strtoupper((string) $formato);
        $logos = EmpresaLogoArchivo::logosCabeceraDesdeColeccion([]);

        if ($formato === 'PDF') {
            $html = view('stock.stkmov_int_agrupacion_reporte.listado', [
                'filas' => $resultado['filas'],
                'totales' => $resultado['totales'],
                'titulo' => $titulo,
                'subtitulo' => $subtitulo,
                'logosCabecera' => $logos,
                'puede_ver_articulo' => false,
            ])->render();
            $ruta = storage_path('pdf/listados/movimientos_stock_agrupacion_int.pdf');
            if (! is_dir(dirname($ruta))) {
                mkdir(dirname($ruta), 0775, true);
            }
            DompdfListadoSupport::guardarLegalLandscape($html, $ruta, [
                'titulo_corto' => 'Kilos vendidos totales',
            ]);

            return response()->download($ruta, 'kilos_vendidos_totales.pdf');
        }

        if ($formato === 'EXCEL' || $formato === 'CSV') {
            $export = new StkmovIntAgrupacionReporteExport(
                $resultado['filas'],
                $titulo,
                $subtitulo,
                $resultado['totales'],
            );
            if ($formato === 'CSV') {
                return $export->download('kilos_vendidos_totales.csv', \Maatwebsite\Excel\Excel::CSV);
            }

            return $export->download('kilos_vendidos_totales.xlsx');
        }

        return redirect()->route(
            'reporte_stkmov_int_agrupacion',
            StkmovIntAgrupacionReporteFiltros::paraQueryString($filtros)
        );
    }

    /**
     * @param  array{fecha_desde: string, fecha_hasta: string}  $filtros
     * @return array{filas: list<array<string, mixed>>, totales: array<string, mixed>, aviso: string}
     */
    private function resultado(array $filtros): array
    {
        $firma = md5(json_encode($filtros).'|int|'.json_encode(StkmovAgrupacionComprobante::mapaSignos()));
        $cache = session('stkmov_int_agrupacion_reporte');
        if (is_array($cache) && ($cache['firma'] ?? '') === $firma && is_array($cache['resultado'] ?? null)) {
            return $cache['resultado'];
        }

        $resultado = StkmovIntAgrupacionReporteSupport::consultar($filtros);
        session(['stkmov_int_agrupacion_reporte' => [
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
