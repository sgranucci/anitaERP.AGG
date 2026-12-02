<?php

declare(strict_types=1);

namespace App\Http\Controllers\Contable;

use App\Exports\Contable\LibroDiarioExport;
use App\Http\Controllers\Controller;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Repositories\Configuracion\MonedaRepositoryInterface;
use App\Services\Contable\LibroDiarioReporteService;
use App\Support\Configuracion\EmpresaLogoArchivo;
use App\Support\Contable\LibroDiario\LibroDiarioAgrupacionSupport;
use App\Support\Contable\LibroDiario\LibroDiarioListadoFiltros;
use App\Support\Contable\LibroDiario\LibroDiarioModuloSupport;
use App\Support\Reportes\DompdfListadoSupport;
use App\Support\Reportes\ReportePreferenciasUsuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Maatwebsite\Excel\Excel;

class LibroDiarioController extends Controller
{
    private const SESSION_CACHE_KEY = 'libro_diario_resultado_cache';

    private const PREFERENCIAS_CLAVE = 'libro_diario';

    public function __construct(
        private readonly LibroDiarioReporteService $reporteService,
        private readonly EmpresaRepositoryInterface $empresaRepository,
        private readonly MonedaRepositoryInterface $monedaRepository,
    ) {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        can('listar-libro-diario');

        $empresaQuery = $this->empresaRepository->allFiltrado();
        $monedaQuery = $this->monedaRepository->all();
        $filtros = LibroDiarioListadoFiltros::resolverDesdeRequest($request);
        $filtros = $this->aplicarPreferenciasYDefaultsEmpresas($request, $filtros, $empresaQuery);

        $this->assertAccesoEmpresas($filtros['empresa_ids'] ?? []);

        if ($request->boolean('consultar')) {
            ReportePreferenciasUsuario::persistir(self::PREFERENCIAS_CLAVE, [
                'empresa_ids' => $filtros['empresa_ids'] ?? [],
                'consolidar_empresas' => (bool) ($filtros['consolidar_empresas'] ?? true),
            ]);
            ReportePreferenciasUsuario::persistirString(
                self::PREFERENCIAS_CLAVE,
                'tipo_informe',
                (string) ($filtros['tipo_informe'] ?? LibroDiarioListadoFiltros::TIPO_BORRADOR)
            );
        }

        $consultado = false;
        $resultado = null;
        $bloques = null;

        if ($request->boolean('consultar') && LibroDiarioListadoFiltros::tieneCriteriosAplicados($filtros)) {
            ini_set('memory_limit', '1024M');
            set_time_limit(300);
            $resultado = $this->generarYCachear($filtros);
            $consultado = true;
        } elseif (LibroDiarioListadoFiltros::tieneCriteriosAplicados($filtros)) {
            $resultado = $this->leerCache($filtros);
            if ($resultado !== null) {
                $consultado = true;
            }
        }

        $filtrosQuery = LibroDiarioListadoFiltros::paraQueryString($filtros);
        if ($request->has('per_page')) {
            $filtrosQuery['per_page'] = max(5, min(100, (int) $request->input('per_page', 20)));
        }

        if ($consultado && $resultado !== null) {
            $perPage = max(5, min(100, (int) $request->input('per_page', 20)));
            $bloques = $this->reporteService->paginarBloques(
                $resultado,
                $perPage,
                max(1, (int) $request->input('page', 1))
            );
            $bloques->appends($filtrosQuery);
        }

        $empresaRef = (int) (($filtros['empresa_ids'] ?? [])[0] ?? 0);
        $criteriosUi = $filtros['criterios_agrupacion']
            ?? LibroDiarioAgrupacionSupport::criteriosParaEmpresa($empresaRef > 0 ? $empresaRef : null);

        $moneda = $this->monedaRepository->findPorId((int) ($filtros['moneda_id'] ?? 1));

        return view('contable.libro_diario.index', [
            'empresa_query' => $empresaQuery,
            'moneda_query' => $monedaQuery,
            'moneda' => $moneda,
            'filtros' => $filtros,
            'filtrosQuery' => $filtrosQuery,
            'consultado' => $consultado,
            'bloques' => $bloques,
            'totales' => $resultado['totales'] ?? null,
            'subtitulo' => $resultado['subtitulo'] ?? '',
            'advertencias' => $resultado['advertencias'] ?? [],
            'criterios_ui' => $criteriosUi,
            'modulos_etiquetas' => LibroDiarioModuloSupport::etiquetas(),
            'mes_actual' => (int) date('n'),
            'anio_actual' => (int) date('Y'),
            'puede_ver_asiento' => can('listar-asiento', false) || can('editar-asiento', false),
            'empresas_texto' => $this->reporteService->formatearEmpresasTexto($filtros),
            'multiempresa' => count($filtros['empresa_ids'] ?? []) > 1
                && empty($filtros['consolidar_empresas']),
        ]);
    }

    public function exportar(Request $request, string $formato)
    {
        can('listar-libro-diario');

        ini_set('memory_limit', '1024M');
        set_time_limit(300);

        $empresaQuery = $this->empresaRepository->allFiltrado();
        $filtros = LibroDiarioListadoFiltros::resolverDesdeRequest($request);
        $filtros = $this->aplicarPreferenciasYDefaultsEmpresas($request, $filtros, $empresaQuery);
        $this->assertAccesoEmpresas($filtros['empresa_ids'] ?? []);

        if (! LibroDiarioListadoFiltros::tieneCriteriosAplicados($filtros)) {
            return redirect()
                ->route('libro_diario', LibroDiarioListadoFiltros::paraQueryString($filtros))
                ->with('error', 'Indique empresa y período para exportar.');
        }

        $resultado = $this->leerCache($filtros) ?? $this->generarYCachear($filtros);
        $formato = strtoupper($formato);

        return match ($formato) {
            'PDF' => $this->exportarPdf($resultado, $filtros),
            'EXCEL', 'CSV' => $this->exportarExcel($resultado, $filtros, $formato),
            default => redirect()
                ->route('libro_diario', LibroDiarioListadoFiltros::paraQueryString($filtros))
                ->with('error', 'Formato no soportado.'),
        };
    }

    /**
     * @param  array<string, mixed>  $resultado
     * @param  array<string, mixed>  $filtros
     */
    private function exportarPdf(array $resultado, array $filtros)
    {
        $coleccion = collect($resultado['bloques'] ?? [])->map(function (array $b) {
            $b['nombreempresa'] = $b['nombreempresa'] ?? '';

            return (object) $b;
        });
        $logosCabecera = EmpresaLogoArchivo::logosCabeceraDesdeColeccion($coleccion);

        $html = view('contable.libro_diario.listado', [
            'bloques' => $resultado['bloques'] ?? [],
            'totales' => $resultado['totales'] ?? [],
            'subtitulo' => $resultado['subtitulo'] ?? '',
            'titulo' => (($filtros['tipo_informe'] ?? '') === LibroDiarioListadoFiltros::TIPO_DEFINITIVO)
                ? 'Libro Diario'
                : 'Asientos Borrador',
            'logosCabecera' => $logosCabecera,
            'totalFilas' => (int) (($resultado['totales']['asientos'] ?? 0)),
            'reporteService' => $this->reporteService,
        ])->render();

        $ruta = storage_path('pdf/listados/listado_libro_diario.pdf');
        DompdfListadoSupport::guardarLegalLandscape($html, $ruta, [
            'titulo_corto' => 'Libro diario',
        ]);

        return response()->download($ruta)->deleteFileAfterSend(true);
    }

    /**
     * @param  array<string, mixed>  $resultado
     * @param  array<string, mixed>  $filtros
     */
    private function exportarExcel(array $resultado, array $filtros, string $formato)
    {
        $export = app(LibroDiarioExport::class)->parametros($filtros, $resultado);
        $nombre = 'libro_diario_'.date('Ymd_His');

        if ($formato === 'CSV') {
            return $export->download($nombre.'.csv', Excel::CSV);
        }

        return $export->download($nombre.'.xlsx', Excel::XLSX);
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    private function generarYCachear(array $filtros): array
    {
        $resultado = $this->reporteService->generarDesdeFiltros($filtros);
        $firma = LibroDiarioListadoFiltros::firma($filtros);
        Cache::put(self::SESSION_CACHE_KEY.':'.auth()->id().':'.$firma, $resultado, now()->addMinutes(30));
        session([self::SESSION_CACHE_KEY => ['firma' => $firma]]);

        return $resultado;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>|null
     */
    private function leerCache(array $filtros): ?array
    {
        $firma = LibroDiarioListadoFiltros::firma($filtros);
        $meta = session(self::SESSION_CACHE_KEY);
        if (! is_array($meta) || ($meta['firma'] ?? '') !== $firma) {
            return null;
        }

        $cached = Cache::get(self::SESSION_CACHE_KEY.':'.auth()->id().':'.$firma);

        return is_array($cached) ? $cached : null;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @param  \Illuminate\Support\Collection<int, mixed>  $empresaQuery
     * @return array<string, mixed>
     */
    private function aplicarPreferenciasYDefaultsEmpresas(Request $request, array $filtros, $empresaQuery): array
    {
        $permitidos = $empresaQuery->pluck('id')->map(fn ($id) => (int) $id)->all();

        if (! $request->has('consolidar_empresas')) {
            $filtros['consolidar_empresas'] = ReportePreferenciasUsuario::leerBool(
                self::PREFERENCIAS_CLAVE,
                'consolidar_empresas',
                true,
            );
        }

        if (($filtros['empresa_ids'] ?? []) === []) {
            $cached = ReportePreferenciasUsuario::leerEmpresaIds(self::PREFERENCIAS_CLAVE);
            if ($cached !== null && $cached !== []) {
                $filtros['empresa_ids'] = ReportePreferenciasUsuario::filtrarEmpresaIdsPermitidas($cached, $permitidos);
            }
        }

        if (($filtros['empresa_ids'] ?? []) === [] && $empresaQuery->count() >= 1) {
            $filtros['empresa_ids'] = $empresaQuery->count() === 1
                ? [(int) $empresaQuery->first()->id]
                : $empresaQuery->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        $filtros['empresa_id'] = (int) (($filtros['empresa_ids'][0] ?? 0));

        if (! $request->boolean('consultar') && ! $request->filled('tipo_informe')) {
            $tipoPref = ReportePreferenciasUsuario::leerString(self::PREFERENCIAS_CLAVE, 'tipo_informe', '');
            if (in_array($tipoPref, [LibroDiarioListadoFiltros::TIPO_BORRADOR, LibroDiarioListadoFiltros::TIPO_DEFINITIVO], true)) {
                $filtros['tipo_informe'] = $tipoPref;
            }
        }

        return $filtros;
    }

    /**
     * @param  list<int>  $empresaIds
     */
    private function assertAccesoEmpresas(array $empresaIds): void
    {
        foreach ($empresaIds as $empresaId) {
            if (! $this->empresaRepository->empresaIdPermitida((int) $empresaId)) {
                abort(403, 'No tiene acceso a la empresa seleccionada.');
            }
        }
    }
}
