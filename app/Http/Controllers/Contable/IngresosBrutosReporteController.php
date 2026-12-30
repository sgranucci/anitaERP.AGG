<?php

declare(strict_types=1);

namespace App\Http\Controllers\Contable;

use App\Exports\Contable\IngresosBrutosListadoExport;
use App\Http\Controllers\Controller;
use App\Models\Configuracion\Provincia;
use App\Models\Contable\Iibb_Presentacion_Config;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Services\Contable\IngresosBrutos\IngresosBrutosLiquidacionArbaService;
use App\Services\Contable\IngresosBrutos\IngresosBrutosReporteService;
use App\Services\Contable\IngresosBrutos\IngresosBrutosSolicitudpagoArbaService;
use App\Support\Contable\IngresosBrutos\IngresosBrutosAgenteOpcionesSupport;
use App\Support\Contable\IngresosBrutos\IngresosBrutosConciliacionPendienteSupport;
use App\Support\Contable\IngresosBrutos\IngresosBrutosListadoFiltros;
use App\Support\Reportes\ReportePreferenciasUsuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Schema;

class IngresosBrutosReporteController extends Controller
{
    private const PREFERENCIAS_CLAVE = 'ingresos_brutos';

    public function __construct(
        private readonly IngresosBrutosReporteService $reporteService,
        private readonly EmpresaRepositoryInterface $empresaRepository,
        private readonly IngresosBrutosLiquidacionArbaService $liquidacionArba,
        private readonly IngresosBrutosSolicitudpagoArbaService $solicitudArba,
    ) {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        can('listar-ingresos-brutos');

        $empresaQuery = $this->empresaRepository->allFiltrado();
        $filtros = $this->filtrosEfectivos($request, $empresaQuery);
        $tiposPorEmpresa = IngresosBrutosAgenteOpcionesSupport::mapaPorEmpresas(
            $empresaQuery->pluck('id')->map(static fn ($id) => (int) $id)->all(),
        );
        $empresaId = (int) ($filtros['empresa_id'] ?? 0);
        $tiposEnum = $tiposPorEmpresa[$empresaId] ?? IngresosBrutosAgenteOpcionesSupport::tiposParaEmpresa($empresaId);

        $consultado = false;
        $resultado = null;

        if ($request->boolean('consultar') && IngresosBrutosListadoFiltros::tieneCriteriosAplicados($filtros)) {
            ini_set('memory_limit', '-1');
            ini_set('max_execution_time', '0');

            ReportePreferenciasUsuario::persistir(self::PREFERENCIAS_CLAVE, [
                'empresa_id' => (int) ($filtros['empresa_id'] ?? 0),
            ]);
            \Illuminate\Support\Facades\Cache::forever(
                generaKey(ReportePreferenciasUsuario::clave(self::PREFERENCIAS_CLAVE, 'provincia_id')),
                (string) ((int) ($filtros['provincia_id'] ?? 0)),
            );
            \Illuminate\Support\Facades\Cache::forever(
                generaKey(ReportePreferenciasUsuario::clave(self::PREFERENCIAS_CLAVE, 'tipo')),
                (string) ($filtros['tipo'] ?? ''),
            );

            $resultado = $this->reporteService->generar($filtros);
            $consultado = true;
        }

        $filtrosQuery = IngresosBrutosListadoFiltros::paraQueryString($filtros);
        if ($consultado) {
            $filtrosQuery['consultar'] = 1;
        }

        // Liquidación ARBA: neteo, liquidación vigente y solicitud de pago (solo retenciones por quincena).
        $arba = null;
        $arbaLiquidacion = null;
        $arbaSolicitud = null;
        if ($consultado && $resultado !== null && IngresosBrutosLiquidacionArbaService::esArbaLiquidable($filtros) && $this->arbaDisponible()) {
            $decisiones = session()->get(IngresosBrutosLiquidacionArbaService::claveDecisiones($filtros), []);
            $arba = $this->liquidacionArba->calcular($filtros, $resultado, is_array($decisiones) ? $decisiones : []);
            $config = $resultado['config'] ?? null;
            if ($config instanceof Iibb_Presentacion_Config) {
                $arbaLiquidacion = $this->liquidacionArba->liquidacionVigente(
                    (int) $arba['empresa_id'],
                    (int) $config->id,
                    (string) $arba['periodo'],
                    (int) $arba['quincena'],
                );
                $arbaSolicitud = $this->solicitudArba->preview(
                    (int) $arba['empresa_id'],
                    (string) $arba['periodo'],
                    (int) $arba['quincena'],
                    $arbaLiquidacion,
                );
            }
            $resultado['conciliacion'] = IngresosBrutosConciliacionPendienteSupport::aplicar(
                (array) ($resultado['conciliacion'] ?? []),
                $arba,
                (array) ($resultado['registros'] ?? []),
            );
        }

        $provincia = null;
        if ((int) ($filtros['provincia_id'] ?? 0) > 0) {
            $provincia = Provincia::query()->find((int) $filtros['provincia_id']);
        }

        return view('contable.ingresos_brutos.index', [
            'filtros' => $filtros,
            'filtrosQuery' => $filtrosQuery,
            'empresa_query' => $empresaQuery,
            'tipos_enum' => $tiposEnum,
            'tipos_por_empresa' => $tiposPorEmpresa,
            'provincias_fisco' => [
                'caba' => IngresosBrutosAgenteOpcionesSupport::datosProvincia(IngresosBrutosAgenteOpcionesSupport::JURISDICCION_CABA),
                'arba' => IngresosBrutosAgenteOpcionesSupport::datosProvincia(IngresosBrutosAgenteOpcionesSupport::JURISDICCION_BUENOS_AIRES),
                'rio_negro' => IngresosBrutosAgenteOpcionesSupport::datosProvincia(IngresosBrutosAgenteOpcionesSupport::JURISDICCION_RIO_NEGRO),
                'salta' => IngresosBrutosAgenteOpcionesSupport::datosProvincia(IngresosBrutosAgenteOpcionesSupport::JURISDICCION_SALTA),
            ],
            'sin_agente' => $empresaId > 0 && $tiposEnum === [],
            'es_agip' => IngresosBrutosListadoFiltros::esPresentacionAgip((string) ($filtros['tipo'] ?? '')),
            'es_rio_negro' => IngresosBrutosListadoFiltros::esPresentacionRioNegro((string) ($filtros['tipo'] ?? '')),
            'es_salta_sircar' => IngresosBrutosListadoFiltros::esPresentacionSaltaSircar((string) ($filtros['tipo'] ?? '')),
            'es_acta_salta' => IngresosBrutosListadoFiltros::esActaSalta((string) ($filtros['tipo'] ?? '')),
            'liquidaciones_enum' => IngresosBrutosListadoFiltros::LIQUIDACIONES,
            'provincia' => $provincia,
            'consultado' => $consultado,
            'resultado' => $resultado,
            'periodo_texto' => IngresosBrutosListadoFiltros::formatearPeriodoTexto($filtros),
            'arba' => $arba,
            'arba_liquidacion' => $arbaLiquidacion,
            'arba_solicitud' => $arbaSolicitud,
        ]);
    }

    /**
     * La sección ARBA necesita las tablas de neteo y liquidación (migración 2026_11_25_120000).
     * Sin migrar, la pantalla IIBB sigue funcionando y solo oculta la sección.
     */
    private function arbaDisponible(): bool
    {
        foreach (['iibb_neteo_devolucion', 'iibb_neteo_aplicacion', 'iibb_liquidacion_arba', 'iibb_solicitudpago_config'] as $tabla) {
            if (! Schema::hasTable($tabla)) {
                return false;
            }
        }

        // Parámetros nuevos (migración 2026_11_25_200000): sin ellos la liquidación no puede calcularse.
        $columnas = [
            'iibb_presentacion_config' => ['tolerancia_conciliacion', 'palabras_banco'],
            'iibb_solicitudpago_config' => ['dias_duplicado', 'dias_aviso_pendiente'],
        ];
        foreach ($columnas as $tabla => $lista) {
            foreach ($lista as $columna) {
                if (! Schema::hasColumn($tabla, $columna)) {
                    return false;
                }
            }
        }

        return true;
    }

    public function exportar(Request $request)
    {
        can('exportar-ingresos-brutos');

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = $this->filtrosEfectivos($request);
        if (! IngresosBrutosListadoFiltros::tieneCriteriosAplicados($filtros)) {
            return redirect()->route('ingresos_brutos');
        }

        $resultado = $this->reporteService->generar($filtros);
        $nombre = (string) ($resultado['nombre_archivo'] ?? 'iibb.txt');
        $principal = (string) ($resultado['archivo_arba'] ?? '');
        $notas = (string) ($resultado['archivo_nc'] ?? '');
        $nombreNc = (string) ($resultado['nombre_archivo_nc'] ?? 'notas-credito.txt');

        if ($notas !== '' && $principal !== '') {
            return $this->descargarZipAgip($principal, $nombre, $notas, $nombreNc);
        }
        if ($notas !== '' && $principal === '') {
            $nombre = $nombreNc;
            $principal = $notas;
        }

        return Response::make($principal, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$nombre.'"',
        ]);
    }

    public function listar(Request $request, ?string $formato = null)
    {
        can('exportar-ingresos-brutos');

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = $this->filtrosEfectivos($request);
        if (! IngresosBrutosListadoFiltros::tieneCriteriosAplicados($filtros)) {
            return redirect()->route('ingresos_brutos');
        }

        $resultado = $this->reporteService->generar($filtros);
        if (IngresosBrutosLiquidacionArbaService::esArbaLiquidable($filtros) && $this->arbaDisponible()) {
            $decisiones = session()->get(IngresosBrutosLiquidacionArbaService::claveDecisiones($filtros), []);
            $arbaExport = $this->liquidacionArba->calcular($filtros, $resultado, is_array($decisiones) ? $decisiones : []);
            $resultado['conciliacion'] = IngresosBrutosConciliacionPendienteSupport::aplicar(
                (array) ($resultado['conciliacion'] ?? []),
                $arbaExport,
                (array) ($resultado['registros'] ?? []),
            );
        }
        $registros = $resultado['registros'] ?? [];
        $totales = $resultado['totales'] ?? [];
        $conciliacion = $resultado['conciliacion'] ?? [];

        $empresa = $this->empresaRepository->allFiltrado()
            ->firstWhere('id', (int) ($filtros['empresa_id'] ?? 0));
        $nombreEmpresa = (string) ($empresa->nombre ?? '');
        $filasParaLogo = [(object) ['nombreempresa' => $nombreEmpresa]];

        $tipoLabel = IngresosBrutosListadoFiltros::TIPOS[(string) ($filtros['tipo'] ?? '')] ?? 'IIBB';
        $periodo = IngresosBrutosListadoFiltros::formatearPeriodoTexto($filtros);
        $titulo = 'Ingresos Brutos — '.$tipoLabel;
        $subtitulo = trim($nombreEmpresa.($periodo !== '' ? ' — '.$periodo : ''));

        switch (strtoupper((string) $formato)) {
            case 'PDF':
                $view = \View::make('contable.ingresos_brutos.listado', [
                    'filasParaLogo' => $filasParaLogo,
                    'registros' => $registros,
                    'totales' => $totales,
                    'conciliacion' => $conciliacion,
                    'titulo' => $titulo,
                    'subtitulo' => $subtitulo,
                ])->render();
                $path = storage_path('pdf/listados');
                if (! is_dir($path)) {
                    mkdir($path, 0755, true);
                }
                $nombrePdf = 'listado_ingresos_brutos_'.date('Ymd_His');
                $pdf = \App::make('dompdf.wrapper');
                $pdf->setPaper('legal', 'landscape');
                $pdf->loadHTML($view)->save($path.'/'.$nombrePdf.'.pdf');

                return response()->download($path.'/'.$nombrePdf.'.pdf');

            case 'EXCEL':
                return (new IngresosBrutosListadoExport(
                    $filasParaLogo,
                    $registros,
                    $totales,
                    $conciliacion,
                    $titulo,
                    $subtitulo,
                ))->download('listado_ingresos_brutos_'.date('Ymd_His').'.xlsx');

            case 'CSV':
                return (new IngresosBrutosListadoExport(
                    $filasParaLogo,
                    $registros,
                    $totales,
                    $conciliacion,
                    $titulo,
                    $subtitulo,
                ))->download('listado_ingresos_brutos_'.date('Ymd_His').'.csv', \Maatwebsite\Excel\Excel::CSV, [
                    'Content-Type' => 'text/csv; charset=UTF-8',
                ]);

            default:
                return redirect()->route('ingresos_brutos', IngresosBrutosListadoFiltros::paraQueryString($filtros));
        }
    }

    /**
     * @param  \Illuminate\Support\Collection<int, mixed>  $empresaQuery
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    private function aplicarPreferencias(Request $request, array $filtros, $empresaQuery): array
    {
        if (! $request->boolean('consultar')) {
            if ((int) ($filtros['empresa_id'] ?? 0) <= 0) {
                $empresaPref = ReportePreferenciasUsuario::leerEmpresaId(self::PREFERENCIAS_CLAVE);
                if ($empresaPref && $empresaQuery->contains('id', $empresaPref)) {
                    $filtros['empresa_id'] = $empresaPref;
                } elseif ($empresaQuery->count() === 1) {
                    $filtros['empresa_id'] = (int) $empresaQuery->first()->id;
                }
            }
            if ((int) ($filtros['provincia_id'] ?? 0) <= 0) {
                $provPref = (int) ReportePreferenciasUsuario::leerString(self::PREFERENCIAS_CLAVE, 'provincia_id', '0');
                if ($provPref > 0) {
                    $filtros['provincia_id'] = $provPref;
                }
            }
            $tipoPref = IngresosBrutosListadoFiltros::normalizarTipo(
                ReportePreferenciasUsuario::leerString(self::PREFERENCIAS_CLAVE, 'tipo', '')
            );
            if ($tipoPref !== '' && array_key_exists($tipoPref, IngresosBrutosListadoFiltros::TIPOS)) {
                if (! $request->filled('tipo')) {
                    $filtros['tipo'] = $tipoPref;
                }
            }
        }

        if ((int) ($filtros['empresa_id'] ?? 0) <= 0 && $empresaQuery->count() === 1) {
            $filtros['empresa_id'] = (int) $empresaQuery->first()->id;
        }

        // Default Buenos Aires si no hay provincia.
        if ((int) ($filtros['provincia_id'] ?? 0) <= 0) {
            $ba = Provincia::query()
                ->where('nombre', 'Buenos Aires')
                ->orWhere('codigoexterno', '2')
                ->orderBy('id')
                ->first();
            if ($ba !== null) {
                $filtros['provincia_id'] = (int) $ba->id;
            }
        }

        return $filtros;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, mixed>|null  $empresaQuery
     * @return array<string, mixed>
     */
    private function filtrosEfectivos(Request $request, $empresaQuery = null): array
    {
        $filtros = IngresosBrutosListadoFiltros::resolverDesdeRequest($request);
        if ($empresaQuery !== null) {
            $filtros = $this->aplicarPreferencias($request, $filtros, $empresaQuery);
        }

        $permitidos = IngresosBrutosAgenteOpcionesSupport::tiposParaEmpresa((int) ($filtros['empresa_id'] ?? 0));
        $tipo = IngresosBrutosListadoFiltros::normalizarTipo((string) ($filtros['tipo'] ?? ''));
        $filtros['tipo'] = $tipo;
        if ($tipo !== '' && ! array_key_exists($tipo, $permitidos)) {
            $filtros['tipo'] = (string) (array_key_first($permitidos) ?? '');
        }

        return IngresosBrutosListadoFiltros::alinearProvincia($filtros);
    }

    private function descargarZipAgip(string $principal, string $nombre, string $notas, string $nombreNc)
    {
        $zipPath = tempnam(sys_get_temp_dir(), 'agip');
        if ($zipPath === false) {
            return Response::make($principal, 200, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="'.$nombre.'"',
            ]);
        }

        $zip = new \ZipArchive();
        $zip->open($zipPath, \ZipArchive::OVERWRITE);
        $zip->addFromString($nombre, $principal);
        $zip->addFromString($nombreNc, $notas);
        $zip->close();

        $nombreZip = preg_replace(
            '/-(retenciones-percepciones|retenciones|percepciones)\.txt$/',
            '.zip',
            $nombre
        ) ?: 'AGIP.zip';

        return response()->download($zipPath, $nombreZip)->deleteFileAfterSend(true);
    }
}
