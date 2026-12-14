<?php

declare(strict_types=1);

namespace App\Http\Controllers\Stock;

use App\Exports\Stock\DiferenciasCostoReporteExport;
use App\Http\Controllers\Controller;
use App\Services\Stock\DiferenciasCostoReporteService;
use App\Support\Reportes\DompdfListadoSupport;
use App\Support\Reportes\ReportePreferenciasUsuario;
use App\Support\Stock\DiferenciasCostoReporteFiltros;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Excel;

class DiferenciasCostoReporteController extends Controller
{
    private const PREFERENCIAS_CLAVE = DiferenciasCostoReporteFiltros::PREFERENCIAS_CLAVE;

    private const PER_PAGE = 50;

    private const MAX_FILAS_PDF = 3000;

    public function __construct(
        private DiferenciasCostoReporteService $service,
    ) {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        can('listar-reporte-diferencias-costo');

        $filtros = DiferenciasCostoReporteFiltros::resolverDesdeRequest($request);
        $filtros = $this->aplicarPreferenciasYDefaults($request, $filtros);

        $consultado = $request->boolean('consultar')
            && DiferenciasCostoReporteFiltros::tieneCriteriosAplicados($filtros);

        $resultado = null;
        $filas = null;

        if ($consultado) {
            ini_set('memory_limit', '-1');
            ini_set('max_execution_time', '300');

            ReportePreferenciasUsuario::persistirBool(
                self::PREFERENCIAS_CLAVE,
                'incluir_recetas',
                ! empty($filtros['incluir_recetas']),
            );
            ReportePreferenciasUsuario::persistirBool(
                self::PREFERENCIAS_CLAVE,
                'solo_diferencias',
                ! empty($filtros['solo_diferencias']),
            );

            $resultado = $this->service->generar($filtros);
            $perPage = max(10, min(200, (int) $request->input('per_page', self::PER_PAGE)));
            $page = max(1, (int) $request->input('page', 1));
            $filas = $this->service->paginarFilas($resultado['filas'] ?? [], $perPage, $page);
        }

        $filtrosQuery = DiferenciasCostoReporteFiltros::paraQueryString($filtros);
        if ($consultado) {
            $filtrosQuery['consultar'] = 1;
        }
        if ($request->has('per_page')) {
            $filtrosQuery['per_page'] = (int) $request->input('per_page');
        }
        if ($filas instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator) {
            $filas->appends($filtrosQuery);
        }

        return view('stock.diferencias_costo.index', [
            'filtros' => $filtros,
            'filtrosQuery' => $filtrosQuery,
            'consultado' => $consultado,
            'resultado' => $resultado,
            'filas' => $filas,
            'periodo_texto' => DiferenciasCostoReporteFiltros::formatearPeriodoTexto($filtros),
            'subtitulo' => $this->service->subtituloFiltros($filtros),
            'tipos' => DiferenciasCostoReporteFiltros::tiposDisponibles(),
            'puede_ver_recepcion' => can('editar-recepcion-proveedor', false) || can('listar-recepcion-proveedor', false),
        ]);
    }

    public function exportar(Request $request, ?string $formato = null)
    {
        can('listar-reporte-diferencias-costo');

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = DiferenciasCostoReporteFiltros::resolverDesdeRequest($request);
        $filtros = $this->aplicarPreferenciasYDefaults($request, $filtros);

        if (! DiferenciasCostoReporteFiltros::tieneCriteriosAplicados($filtros)) {
            return redirect()->route('reporte_diferencias_costo');
        }

        $resultado = $this->service->generar($filtros);
        $titulo = 'Diferencias de costo de compra';
        $subtitulo = $this->service->subtituloFiltros($filtros);
        $filas = $resultado['filas'] ?? [];
        $totales = $resultado['totales'] ?? [];

        switch (strtoupper((string) $formato)) {
            case 'PDF':
                if (count($filas) > self::MAX_FILAS_PDF) {
                    return redirect()
                        ->route('reporte_diferencias_costo', array_merge(
                            DiferenciasCostoReporteFiltros::paraQueryString($filtros),
                            ['consultar' => 1]
                        ))
                        ->with(
                            'mensaje-aviso',
                            'El PDF no admite '.count($filas).' filas (máximo '.self::MAX_FILAS_PDF
                            .'). Bajá el período en Excel o CSV.'
                        );
                }

                $html = view('stock.diferencias_costo.listado', [
                    'filas' => $filas,
                    'totales' => $totales,
                    'titulo' => $titulo,
                    'subtitulo' => $subtitulo,
                    'puede_ver_recepcion' => false,
                ])->render();

                $ruta = storage_path('pdf/listados/diferencias_costo.pdf');
                if (! is_dir(dirname($ruta))) {
                    mkdir(dirname($ruta), 0775, true);
                }
                DompdfListadoSupport::guardarLegalLandscape($html, $ruta, [
                    'titulo_corto' => 'Diferencias de costo',
                ]);

                return response()->download($ruta);

            case 'EXCEL':
                return (new DiferenciasCostoReporteExport($filas, $titulo, $subtitulo, $totales))
                    ->download('diferencias_costo.xlsx');

            case 'CSV':
                return (new DiferenciasCostoReporteExport($filas, $titulo, $subtitulo, $totales))
                    ->download('diferencias_costo.csv', Excel::CSV);
        }

        return redirect()->route(
            'reporte_diferencias_costo',
            array_merge(DiferenciasCostoReporteFiltros::paraQueryString($filtros), ['consultar' => 1])
        );
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    private function aplicarPreferenciasYDefaults(Request $request, array $filtros): array
    {
        $defaults = DiferenciasCostoReporteFiltros::defaults();

        if (empty($filtros['fecha_desde'])) {
            $filtros['fecha_desde'] = $defaults['fecha_desde'];
        }
        if (empty($filtros['fecha_hasta']) && ! $request->has('fecha_hasta')) {
            $filtros['fecha_hasta'] = $defaults['fecha_hasta'];
        }

        if (! $request->has('incluir_recetas') && ! $request->boolean('consultar')) {
            $filtros['incluir_recetas'] = ReportePreferenciasUsuario::leerBool(
                self::PREFERENCIAS_CLAVE,
                'incluir_recetas',
                true,
            );
        }

        if (! $request->has('solo_diferencias') && ! $request->boolean('consultar')) {
            $filtros['solo_diferencias'] = ReportePreferenciasUsuario::leerBool(
                self::PREFERENCIAS_CLAVE,
                'solo_diferencias',
                true,
            );
        }

        return $filtros;
    }
}
