<?php

declare(strict_types=1);

namespace App\Http\Controllers\Contable;

use App\Exports\Contable\CanonEntidadesListadoExport;
use App\Http\Controllers\Controller;
use App\Models\Contable\Canon_Entidades_Config;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Services\Contable\CanonEntidades\CanonEntidadesReporteService;
use App\Services\Contable\CanonEntidades\CanonEntidadesSolicitudpagoService;
use App\Support\Contable\CanonEntidades\CanonEntidadesListadoFiltros;
use App\Support\Contable\CanonEntidades\CanonEntidadesNotaSupport;
use App\Support\Reportes\ReportePreferenciasUsuario;
use Illuminate\Http\Request;
use RuntimeException;

class CanonEntidadesReporteController extends Controller
{
    private const PREFERENCIAS_CLAVE = 'canon_entidades';

    public function __construct(
        private readonly CanonEntidadesReporteService $reporteService,
        private readonly EmpresaRepositoryInterface $empresaRepository,
        private readonly CanonEntidadesSolicitudpagoService $solicitudpagoService,
    ) {
        $this->middleware('auth');
    }

    /**
     * Vista previa (GET, solo lectura) de las solicitudes de pago del canon entidades.
     */
    public function previewSolicitudPago(Request $request)
    {
        if (! can('exportar-canon-entidades', false) || ! can('crear-solicitud-pago', false)) {
            return response()->json(['error' => 'Sin permiso.'], 403);
        }

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        try {
            $filtros = CanonEntidadesListadoFiltros::resolverDesdeRequest($request);
            $preview = $this->solicitudpagoService->preview($filtros);

            return response()->json($preview);
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage(), 'puede_generar' => false], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['error' => 'No se pudo armar la vista previa.', 'puede_generar' => false], 500);
        }
    }

    /**
     * Confirma (POST): crea las dos solicitudes con el formulario adjunto y las envía a aprobación.
     */
    public function generarSolicitudPago(Request $request)
    {
        can('exportar-canon-entidades');
        if (! can('crear-solicitud-pago', false)) {
            can('crear-solicitud-pago');
        }

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $validated = $request->validate([
            'empresa_id' => ['required', 'integer'],
            'periodo' => ['required', 'string'],
            'fecha_vencimiento' => ['required', 'string'],
            'observacion' => ['nullable', 'string', 'max:160'],
            'generar_igual' => ['nullable', 'boolean'],
            'confirmo_dias' => ['nullable', 'boolean'],
        ], [], [
            'fecha_vencimiento' => 'vencimiento',
        ]);

        $filtros = CanonEntidadesListadoFiltros::resolverDesdeRequest($request);
        $redirectQuery = array_merge(
            CanonEntidadesListadoFiltros::paraQueryString($filtros),
            ['consultar' => 1]
        );

        try {
            $sps = $this->solicitudpagoService->confirmar(
                $filtros,
                (string) $validated['fecha_vencimiento'],
                isset($validated['observacion']) ? (string) $validated['observacion'] : null,
                $request->boolean('generar_igual'),
                $request->boolean('confirmo_dias'),
            );

            // Orden del lote: [0] máquinas, [1] bingo (solo si el canon de bingo del período es > 0).
            $partes = [];
            foreach ($sps as $i => $sp) {
                $partes[] = '#'.(int) $sp->codigo.' ('.($i === 0 ? 'máquinas' : 'bingo').')';
            }
            $etiqueta = count($partes) === 1 ? 'Solicitud de pago ' : 'Solicitudes de pago ';
            $mensaje = $etiqueta.implode(' y ', $partes).' generada'.(count($partes) === 1 ? '' : 's').', con el formulario adjunto y enviada'.(count($partes) === 1 ? '' : 's').' a aprobación.';

            return redirect()
                ->route('canon_entidades', $redirectQuery)
                ->with('mensaje', $mensaje);
        } catch (RuntimeException $e) {
            return redirect()
                ->route('canon_entidades', $redirectQuery)
                ->with('mensaje_error', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return redirect()
                ->route('canon_entidades', $redirectQuery)
                ->with('mensaje_error', 'No se pudieron generar las solicitudes de pago.');
        }
    }

    public function index(Request $request)
    {
        can('listar-canon-entidades');

        $empresaQuery = $this->empresaRepository->allFiltrado();
        $filtros = CanonEntidadesListadoFiltros::resolverDesdeRequest($request);
        $filtros = $this->aplicarPreferencias($request, $filtros, $empresaQuery);

        $consultado = false;
        $resultado = null;

        if ($request->boolean('consultar') && CanonEntidadesListadoFiltros::tieneCriteriosAplicados($filtros)) {
            ini_set('memory_limit', '-1');
            ini_set('max_execution_time', '0');

            ReportePreferenciasUsuario::persistir(self::PREFERENCIAS_CLAVE, [
                'empresa_id' => (int) ($filtros['empresa_id'] ?? 0),
            ]);

            $resultado = $this->reporteService->generar($filtros);
            $consultado = true;
        }

        $filtrosQuery = CanonEntidadesListadoFiltros::paraQueryString($filtros);
        if ($consultado) {
            $filtrosQuery['consultar'] = 1;
        }

        return view('contable.canon_entidades.index', [
            'filtros' => $filtros,
            'filtrosQuery' => $filtrosQuery,
            'empresa_query' => $empresaQuery,
            'consultado' => $consultado,
            'resultado' => $resultado,
            'periodo_texto' => CanonEntidadesListadoFiltros::formatearPeriodoTexto($filtros),
        ]);
    }

    public function listar(Request $request, ?string $formato = null)
    {
        can('exportar-canon-entidades');

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = CanonEntidadesListadoFiltros::resolverDesdeRequest($request);
        if (! CanonEntidadesListadoFiltros::tieneCriteriosAplicados($filtros)) {
            return redirect()->route('canon_entidades');
        }

        $resultado = $this->reporteService->generar($filtros);
        $identidad = $resultado['identidad'] ?? [];
        $nombreEmpresa = (string) ($identidad['nombre'] ?? '');
        $filasParaLogo = [(object) ['nombreempresa' => $nombreEmpresa]];
        $periodo = CanonEntidadesListadoFiltros::formatearPeriodoTexto($filtros);
        $titulo = 'F2015 · Canon entidades de bien público';
        $subtitulo = trim($nombreEmpresa.($periodo !== '' ? ' — '.$periodo : ''));

        switch (strtoupper((string) $formato)) {
            case 'PDF':
                $view = \View::make('contable.canon_entidades.listado', [
                    'filasParaLogo' => $filasParaLogo,
                    'resultado' => $resultado,
                    'titulo' => $titulo,
                    'subtitulo' => $subtitulo,
                ])->render();
                $path = storage_path('pdf/listados');
                if (! is_dir($path)) {
                    mkdir($path, 0755, true);
                }
                $nombrePdf = 'listado_canon_entidades_'.date('Ymd_His');
                $pdf = \App::make('dompdf.wrapper');
                $pdf->setPaper('legal', 'landscape');
                $pdf->loadHTML($view)->save($path.'/'.$nombrePdf.'.pdf');

                return response()->download($path.'/'.$nombrePdf.'.pdf');

            case 'EXCEL':
                return (new CanonEntidadesListadoExport(
                    $filasParaLogo,
                    $resultado,
                    $titulo,
                    $subtitulo,
                ))->download('listado_canon_entidades_'.date('Ymd_His').'.xlsx');

            case 'CSV':
                return (new CanonEntidadesListadoExport(
                    $filasParaLogo,
                    $resultado,
                    $titulo,
                    $subtitulo,
                    true,
                ))->download('listado_canon_entidades_'.date('Ymd_His').'.csv', \Maatwebsite\Excel\Excel::CSV, [
                    'Content-Type' => 'text/csv; charset=UTF-8',
                ]);

            default:
                return redirect()->route('canon_entidades', CanonEntidadesListadoFiltros::paraQueryString($filtros));
        }
    }

    public function exportarFormulario(Request $request)
    {
        can('exportar-canon-entidades');

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = CanonEntidadesListadoFiltros::resolverDesdeRequest($request);
        if (! CanonEntidadesListadoFiltros::tieneCriteriosAplicados($filtros)) {
            return redirect()->route('canon_entidades');
        }

        $resultado = $this->reporteService->generar($filtros);
        $identidad = $resultado['identidad'] ?? [];
        $slug = preg_replace('/\W+/', '_', (string) ($identidad['nombre'] ?? 'canon')) ?: 'canon';
        $periodo = (string) ($filtros['periodo'] ?? date('Ym'));

        $view = \View::make('contable.canon_entidades.formulario', [
            'resultado' => $resultado,
            'filtros' => $filtros,
            'periodo_texto' => CanonEntidadesListadoFiltros::formatearPeriodoTexto($filtros),
            'fecha_emision' => now(),
        ])->render();

        $path = storage_path('pdf/listados');
        if (! is_dir($path)) {
            mkdir($path, 0755, true);
        }
        $nombrePdf = 'formulario_canon_entidades_'.$slug.'_'.$periodo;
        $pdf = \App::make('dompdf.wrapper');
        $pdf->setPaper('A4', 'portrait');
        $pdf->loadHTML($view)->save($path.'/'.$nombrePdf.'.pdf');

        return response()->download($path.'/'.$nombrePdf.'.pdf');
    }

    /**
     * Nota de liquidación para presentar ante Lotería (layout diario máquinas/bingo).
     */
    public function exportarNota(Request $request)
    {
        can('exportar-canon-entidades');

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = CanonEntidadesListadoFiltros::resolverDesdeRequest($request);
        if (! CanonEntidadesListadoFiltros::tieneCriteriosAplicados($filtros)) {
            return redirect()->route('canon_entidades');
        }

        $resultado = $this->reporteService->generar($filtros);
        if ((int) ($resultado['totales']['dias_rango'] ?? 0) <= 0) {
            return redirect()
                ->route('canon_entidades', array_merge(
                    CanonEntidadesListadoFiltros::paraQueryString($filtros),
                    ['consultar' => 1]
                ))
                ->with('mensaje_error', 'No hay días en el período para armar la nota.');
        }

        $identidad = $resultado['identidad'] ?? [];
        $codigo = (string) ($identidad['codigo'] ?? '');
        $empresaId = (int) ($filtros['empresa_id'] ?? 0);
        $config = $empresaId > 0
            ? Canon_Entidades_Config::query()->where('empresa_id', $empresaId)->first()
            : null;

        $meta = CanonEntidadesNotaSupport::metaPresentacion($codigo, $config);
        $tarifas = $resultado['tarifas'] ?? [];
        $bingoEscalonado = ! empty($identidad['bingo_escalonado']);
        $resumen = CanonEntidadesNotaSupport::armarResumen(
            $resultado['totales'] ?? [],
            is_array($tarifas) ? $tarifas : [],
            $bingoEscalonado
        );
        $filasNota = CanonEntidadesNotaSupport::filasParaNota($resultado['filas'] ?? []);

        $view = \View::make('contable.canon_entidades.nota', [
            'identidad' => $identidad,
            'meta' => $meta,
            'resumen' => $resumen,
            'filas_nota' => $filasNota,
            'periodo_texto' => CanonEntidadesListadoFiltros::formatearPeriodoTexto($filtros),
        ])->render();

        $path = storage_path('pdf/listados');
        if (! is_dir($path)) {
            mkdir($path, 0755, true);
        }
        $periodo = (string) ($filtros['periodo'] ?? date('Ym'));
        $slugCodigo = preg_replace('/\W+/', '', $codigo !== '' ? $codigo : 'ENT') ?: 'ENT';
        $nombrePdf = 'nota_loteria_canon_entidades_'.$slugCodigo.'_'.$periodo;
        $pdf = \App::make('dompdf.wrapper');
        $pdf->setPaper('A4', 'portrait');
        $pdf->loadHTML($view)->save($path.'/'.$nombrePdf.'.pdf');

        return response()->download($path.'/'.$nombrePdf.'.pdf');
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
        }

        if ((int) ($filtros['empresa_id'] ?? 0) <= 0 && $empresaQuery->count() === 1) {
            $filtros['empresa_id'] = (int) $empresaQuery->first()->id;
        }

        return $filtros;
    }
}
