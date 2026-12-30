<?php

namespace App\Http\Controllers\Ventas;

use App\Exports\Ventas\EstadisticaVentasLineaArticulosExport;
use App\Http\Controllers\Controller;
use App\Services\Ventas\EstadisticaVentasLineaArticulosReporteService;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Reportes\DompdfListadoSupport;
use App\Support\Ventas\EstadisticaVentasLineaArticulosListadoFiltros;
use App\Support\Ventas\Ferli\VentaOrigenPuntoventaSupport;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Excel;

class EstadisticaVentasLineaArticulosController extends Controller
{
    private const PER_PAGE_FILAS = 50;

    private const PERMISO = 'listar-estadistica-ventas-linea-articulos';

    public function __construct(
        private readonly EstadisticaVentasLineaArticulosReporteService $reporteService,
    ) {}

    public function index(Request $request)
    {
        $this->assertFerli();
        can(self::PERMISO);

        $filtros = EstadisticaVentasLineaArticulosListadoFiltros::resolverDesdeRequest($request);
        $filtros = $this->aplicarDefaultsFiltros($filtros);
        $filtros = EstadisticaVentasLineaArticulosListadoFiltros::enriquecerMaestros($filtros);

        $consultado = $request->boolean('consultar')
            && EstadisticaVentasLineaArticulosListadoFiltros::tieneCriteriosAplicados($filtros);

        if ($request->boolean('consultar') && ! $consultado) {
            return redirect()
                ->route('estadistica_ventas_linea_articulos', EstadisticaVentasLineaArticulosListadoFiltros::paraQueryString($filtros))
                ->with('error', 'Indicá el rango de fechas para consultar.');
        }

        $resultado = null;
        $filasPag = null;
        $filasVista = [];

        if ($consultado) {
            ini_set('memory_limit', '-1');
            ini_set('max_execution_time', '0');

            try {
                $resultado = $this->reporteService->generar($filtros);
            } catch (\Throwable $e) {
                return redirect()
                    ->route('estadistica_ventas_linea_articulos', EstadisticaVentasLineaArticulosListadoFiltros::paraQueryString($filtros))
                    ->with('error', 'No se pudo armar el reporte: '.$e->getMessage());
            }
            $perPage = max(10, min(200, (int) $request->input('per_page', self::PER_PAGE_FILAS)));
            $filasPag = $this->reporteService->paginarFilas(
                $resultado['filas'],
                $perPage,
                max(1, (int) $request->input('page', 1)),
            );
            $filasVista = $filasPag->items();
        }

        $filtrosQuery = EstadisticaVentasLineaArticulosListadoFiltros::paraQueryString($filtros);
        if ($consultado) {
            $filtrosQuery['consultar'] = 1;
        }
        if ($request->has('per_page')) {
            $filtrosQuery['per_page'] = (int) $request->input('per_page');
        }
        if ($filasPag instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator) {
            $filasPag->appends($filtrosQuery);
        }

        return view('ventas.estadistica_ventas_linea_articulos.index', [
            'filtros' => $filtros,
            'filtrosQuery' => $filtrosQuery,
            'origenes' => VentaOrigenPuntoventaSupport::ORIGENES,
            'consultado' => $consultado,
            'resultado' => $resultado,
            'filas_pag' => $filasPag,
            'filas_vista' => $filasVista,
            'periodo_texto' => EstadisticaVentasLineaArticulosListadoFiltros::formatearPeriodoTexto($filtros),
            'puede_ver_articulo' => can('editar-articulos', false) || can('listar-articulos', false),
            'puede_ver_linea' => can('editar-lineas', false) || can('listar-lineas', false),
        ]);
    }

    public function exportar(Request $request, string $formato)
    {
        $this->assertFerli();
        can(self::PERMISO);

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = EstadisticaVentasLineaArticulosListadoFiltros::resolverDesdeRequest($request);
        $filtros = $this->aplicarDefaultsFiltros($filtros);
        $filtros = EstadisticaVentasLineaArticulosListadoFiltros::enriquecerMaestros($filtros);

        if (! $request->boolean('consultar')
            || ! EstadisticaVentasLineaArticulosListadoFiltros::tieneCriteriosAplicados($filtros)) {
            return redirect()
                ->route('estadistica_ventas_linea_articulos', EstadisticaVentasLineaArticulosListadoFiltros::paraQueryString($filtros))
                ->with('errores', ['Consulte el reporte antes de exportar.']);
        }

        try {
            $resultado = $this->reporteService->generar($filtros);
        } catch (\Throwable $e) {
            return redirect()
                ->route('estadistica_ventas_linea_articulos', array_merge(
                    EstadisticaVentasLineaArticulosListadoFiltros::paraQueryString($filtros),
                    ['consultar' => 1],
                ))
                ->with('errores', ['No se pudo exportar: '.$e->getMessage()]);
        }
        if (($resultado['filas'] ?? []) === []) {
            return redirect()
                ->route('estadistica_ventas_linea_articulos', array_merge(
                    EstadisticaVentasLineaArticulosListadoFiltros::paraQueryString($filtros),
                    ['consultar' => 1],
                ))
                ->with('errores', ['No hay ventas en el período para los filtros aplicados.']);
        }

        $titulo = 'Estadística de ventas por línea y artículos';
        $subtitulo = (string) ($resultado['subtitulo'] ?? '');

        switch (strtoupper($formato)) {
            case 'PDF':
                $view = \View::make('ventas.estadistica_ventas_linea_articulos.listado', [
                    'resultado' => $resultado,
                    'filtros' => $filtros,
                    'titulo' => $titulo,
                    'subtitulo' => $subtitulo,
                    'puede_ver_articulo' => false,
                    'puede_ver_linea' => false,
                    'para_pdf' => true,
                ])->render();

                $ruta = storage_path('pdf/listados/listado_estadistica_ventas_linea_articulos.pdf');
                DompdfListadoSupport::guardarLegalLandscape($view, $ruta, [
                    'titulo_corto' => 'Estadística línea/artículos',
                ]);

                return response()->download($ruta)->deleteFileAfterSend(true);

            case 'EXCEL':
                return (new EstadisticaVentasLineaArticulosExport($this->reporteService))
                    ->parametros($filtros, $titulo, $subtitulo, (string) ($resultado['nombreempresa'] ?? ''))
                    ->download('estadistica_ventas_linea_articulos.xlsx');

            case 'CSV':
                return (new EstadisticaVentasLineaArticulosExport($this->reporteService))
                    ->parametros($filtros, $titulo, $subtitulo, (string) ($resultado['nombreempresa'] ?? ''), true)
                    ->download('estadistica_ventas_linea_articulos.csv', Excel::CSV);
        }

        return redirect()->route(
            'estadistica_ventas_linea_articulos',
            EstadisticaVentasLineaArticulosListadoFiltros::paraQueryString($filtros),
        );
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    private function aplicarDefaultsFiltros(array $filtros): array
    {
        $hoy = now()->format('Y-m-d');
        if (($filtros['fecha_desde'] ?? '') === '') {
            $filtros['fecha_desde'] = $hoy;
        }
        if (($filtros['fecha_hasta'] ?? '') === '') {
            $filtros['fecha_hasta'] = $filtros['fecha_desde'];
        }
        $filtros['origenes'] = EstadisticaVentasLineaArticulosListadoFiltros::origenesDe($filtros);
        $filtros['origen'] = EstadisticaVentasLineaArticulosListadoFiltros::origenDesdeLista($filtros['origenes']);

        return $filtros;
    }

    private function assertFerli(): void
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            abort(404);
        }
    }
}
