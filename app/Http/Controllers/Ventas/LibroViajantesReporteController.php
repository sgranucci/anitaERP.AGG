<?php

declare(strict_types=1);

namespace App\Http\Controllers\Ventas;

use App\Exports\Ventas\LibroViajantesListadoExport;
use App\Http\Controllers\Controller;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Repositories\Configuracion\MonedaRepositoryInterface;
use App\Services\Ventas\LibroViajantesReporteService;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Reportes\DompdfListadoSupport;
use App\Support\Reportes\ReportePreferenciasUsuario;
use App\Support\Ventas\LibroViajantesListadoFiltros;
use App\Support\Ventas\LibroViajantesReporteCacheSupport;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Excel;

class LibroViajantesReporteController extends Controller
{
    private const PREFERENCIAS_CLAVE = 'libro_viajantes';

    public function __construct(
        private readonly LibroViajantesReporteService $reporteService,
        private readonly EmpresaRepositoryInterface $empresaRepository,
        private readonly MonedaRepositoryInterface $monedaRepository,
    ) {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        $this->assertEntornoElBierzo();
        can('listar-libro-viajantes');

        $empresaQuery = $this->empresaRepository->allFiltrado();
        $filtros = LibroViajantesListadoFiltros::resolverDesdeRequest($request);
        $filtros = $this->aplicarDefaultsFiltros($filtros, $empresaQuery);
        $this->assertAccesoEmpresa((int) ($filtros['empresa_id'] ?? 0));

        if ($request->boolean('consultar') && (int) ($filtros['empresa_id'] ?? 0) > 0) {
            ReportePreferenciasUsuario::persistir(self::PREFERENCIAS_CLAVE, [
                'empresa_id' => (int) $filtros['empresa_id'],
            ]);
            ReportePreferenciasUsuario::persistirString(
                self::PREFERENCIAS_CLAVE,
                'fuente',
                LibroViajantesListadoFiltros::normalizarFuente($filtros['fuente'] ?? null),
            );
        }

        $consultado = false;
        $filas = null;
        $filasVista = [];
        $totales = null;
        $errores = [];
        $avisos = [];

        if ($request->boolean('consultar') && LibroViajantesListadoFiltros::tieneCriteriosAplicados($filtros)) {
            ini_set('memory_limit', '-1');
            ini_set('max_execution_time', '0');

            $resultado = $this->resultadoCacheado($filtros, $request->boolean('refrescar_cache'));
            $totales = $resultado['totales'];
            $errores = $resultado['errores'] ?? [];
            $avisos = $resultado['avisos'] ?? [];
            $perPage = max(10, min(200, (int) $request->input('per_page', 50)));
            $filas = $this->reporteService->paginarFilas(
                $resultado['filas'],
                $perPage,
                max(1, (int) $request->input('page', 1)),
            );
            $filasVista = $filas->items();
            $consultado = true;
        }

        $filtrosQuery = LibroViajantesListadoFiltros::paraQueryString($filtros);
        if ($consultado) {
            $filtrosQuery['consultar'] = 1;
        }
        if ($request->has('per_page')) {
            $filtrosQuery['per_page'] = max(10, min(200, (int) $request->input('per_page', 50)));
        }
        if ($filas instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator) {
            $filas->appends($filtrosQuery);
        }

        return view('ventas.libro_viajantes.index', [
            'filtros' => $filtros,
            'filtrosQuery' => $filtrosQuery,
            'empresa_query' => $empresaQuery,
            'moneda_query' => $this->monedaRepository->all(),
            'consultado' => $consultado,
            'filas' => $filas,
            'filasVista' => $filasVista,
            'totales' => $totales,
            'errores' => $errores,
            'avisos' => $avisos,
            'periodo_texto' => LibroViajantesListadoFiltros::formatearPeriodoTexto($filtros),
            'fuente_texto' => LibroViajantesListadoFiltros::formatearFuenteTexto($filtros),
            'vendedor_texto' => LibroViajantesListadoFiltros::formatearVendedorTexto($filtros),
            'empresa_texto' => $this->etiquetaEmpresa((int) ($filtros['empresa_id'] ?? 0), $empresaQuery),
            'puede_ver_venta' => can('editar-factura', false) || can('listar-factura', false),
            'puede_ver_cliente' => can('editar-clientes', false) || can('listar-clientes', false),
            'puede_ver_cobranza' => can('editar-cobranza', false) || can('listar-cobranza', false),
            'puede_ver_vendedor' => can('editar-vendedores', false) || can('listar-vendedores', false),
        ]);
    }

    public function exportar(Request $request, string $formato)
    {
        $this->assertEntornoElBierzo();
        can('listar-libro-viajantes');

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $empresaQuery = $this->empresaRepository->allFiltrado();
        $filtros = LibroViajantesListadoFiltros::resolverDesdeRequest($request);
        $filtros = $this->aplicarDefaultsFiltros($filtros, $empresaQuery);
        $this->assertAccesoEmpresa((int) ($filtros['empresa_id'] ?? 0));

        if (! LibroViajantesListadoFiltros::tieneCriteriosAplicados($filtros)) {
            return redirect()->route('libro_viajantes');
        }

        $empresaTexto = $this->etiquetaEmpresa((int) ($filtros['empresa_id'] ?? 0), $empresaQuery);
        $titulo = 'Libro de viajantes - Ley 14546 Art.10';
        $subtitulo = $this->reporteService->armarSubtitulo($filtros, $empresaTexto);

        switch (strtoupper($formato)) {
            case 'PDF':
                $resultado = $this->resultadoCacheado($filtros, false);
                $html = view('ventas.libro_viajantes.listado', [
                    'filas' => $resultado['filas'],
                    'totales' => $resultado['totales'],
                    'filtros' => $filtros,
                    'titulo' => $titulo,
                    'subtitulo' => $subtitulo,
                    'puede_ver_venta' => false,
                    'puede_ver_cliente' => false,
                    'puede_ver_cobranza' => false,
                    'puede_ver_vendedor' => false,
                    'para_pdf' => true,
                ])->render();

                $ruta = storage_path('pdf/listados/libro_viajantes_'.date('Ymd_His').'_'.uniqid('', true).'.pdf');
                DompdfListadoSupport::guardarLegalLandscape($html, $ruta, [
                    'titulo_corto' => 'Libro viajantes',
                ]);

                return response()->download($ruta)->deleteFileAfterSend(true);

            case 'EXCEL':
                return (new LibroViajantesListadoExport($this->reporteService))
                    ->parametros($filtros, $titulo, $subtitulo)
                    ->download('libro_viajantes.xlsx');

            case 'CSV':
                return (new LibroViajantesListadoExport($this->reporteService))
                    ->parametros($filtros, $titulo, $subtitulo)
                    ->download('libro_viajantes.csv', Excel::CSV);
        }

        return redirect()->route(
            'libro_viajantes',
            array_merge(LibroViajantesListadoFiltros::paraQueryString($filtros), ['consultar' => 1]),
        );
    }

    /**
     * @param  \Illuminate\Support\Collection<int, mixed>  $empresaQuery
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    private function aplicarDefaultsFiltros(array $filtros, $empresaQuery): array
    {
        if ((int) ($filtros['empresa_id'] ?? 0) <= 0) {
            $preferida = ReportePreferenciasUsuario::leerEmpresaId(self::PREFERENCIAS_CLAVE);
            if ($preferida !== null && $this->empresaRepository->empresaIdPermitida($preferida)) {
                $filtros['empresa_id'] = $preferida;
            } elseif ($empresaQuery->count() === 1) {
                $filtros['empresa_id'] = (int) $empresaQuery->first()->id;
            }
        }

        if (($filtros['fecha_desde'] ?? '') === '') {
            $filtros['fecha_desde'] = date('Y-m-01');
        }
        if (($filtros['fecha_hasta'] ?? '') === '') {
            $filtros['fecha_hasta'] = date('Y-m-d');
        }

        [$desde, $hasta] = LibroViajantesListadoFiltros::normalizarRangoFechas(
            (string) ($filtros['fecha_desde'] ?? ''),
            (string) ($filtros['fecha_hasta'] ?? ''),
        );
        $filtros['fecha_desde'] = $desde;
        $filtros['fecha_hasta'] = $hasta;

        if (! request()->filled('fuente')) {
            $filtros['fuente'] = LibroViajantesListadoFiltros::normalizarFuente(
                ReportePreferenciasUsuario::leerString(
                    self::PREFERENCIAS_CLAVE,
                    'fuente',
                    LibroViajantesListadoFiltros::FUENTE_AMBOS,
                ),
            );
        }

        if ((int) ($filtros['moneda_id'] ?? 0) <= 0) {
            $filtros['moneda_id'] = 1;
        }

        return $filtros;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array{
     *   filas: list<array<string, mixed>>,
     *   totales: array<string, float|int>,
     *   errores: list<string>,
     *   avisos: list<string>
     * }
     */
    private function resultadoCacheado(array $filtros, bool $forzar): array
    {
        if (! $forzar) {
            $cached = LibroViajantesReporteCacheSupport::recuperar($filtros);
            if ($cached !== null) {
                return $cached;
            }
        }

        $resultado = $this->reporteService->generar($filtros);
        LibroViajantesReporteCacheSupport::guardar($filtros, $resultado);

        return $resultado;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, mixed>  $empresaQuery
     */
    private function etiquetaEmpresa(int $empresaId, $empresaQuery): string
    {
        if ($empresaId <= 0) {
            return '';
        }

        $emp = $empresaQuery->firstWhere('id', $empresaId);

        return trim((string) ($emp->nombre ?? ''));
    }

    private function assertAccesoEmpresa(int $empresaId): void
    {
        if ($empresaId <= 0) {
            return;
        }

        if (! $this->empresaRepository->empresaIdPermitida($empresaId)) {
            abort(403, 'No tiene acceso a la empresa seleccionada.');
        }
    }

    private function assertEntornoElBierzo(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            abort(404);
        }
    }
}
