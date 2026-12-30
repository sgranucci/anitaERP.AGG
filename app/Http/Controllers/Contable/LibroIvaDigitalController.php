<?php

namespace App\Http\Controllers\Contable;

use App\Http\Controllers\Controller;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Services\Contable\LibroIvaDigital\LibroIvaDigitalBorradorService;
use App\Services\Contable\LibroIvaDigitalService;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Reportes\ReportePreferenciasUsuario;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Cookie;

class LibroIvaDigitalController extends Controller
{
    private const PREFERENCIAS_CLAVE = 'libro_iva_digital';

    public function __construct(
        private readonly LibroIvaDigitalService $libroIvaDigitalService,
        private readonly EmpresaRepositoryInterface $empresaRepository,
        private readonly LibroIvaDigitalBorradorService $borradorService,
    ) {
    }

    public function index(Request $request)
    {
        can('listar-libro-iva-digital');

        $empresaQuery = $this->empresaRepository->allFiltrado();
        $filtros = $this->filtrosDesdeRequest($request, $empresaQuery);
        $resultado = null;
        $consultado = false;

        if ($request->boolean('consultar') && $filtros['empresa_id'] && $filtros['periodo']) {
            $this->persistirPreferencias($filtros);
        }

        $borrador = null;
        $borradorError = null;
        if (($request->boolean('consultar') || $request->boolean('mostrado')) && $filtros['empresa_id'] && $filtros['periodo']) {
            $this->prepararRuntime(true);
            ignore_user_abort(true);
            $config = $this->borradorService->config((int) $filtros['empresa_id']);
            if ($config !== null && $config['activo']) {
                try {
                    $obtenido = $this->borradorService->obtener(
                        (int) $filtros['empresa_id'],
                        (int) $filtros['anio'],
                        (int) $filtros['mes'],
                        $this->opcionesDesdeFiltros($filtros),
                    );
                    $borrador = $obtenido['calculo'];
                    $resultado = $obtenido['resultado'];
                } catch (\Throwable $e) {
                    report($e);
                    $borradorError = 'No se pudo calcular el borrador: '.$e->getMessage();
                }
            }
            $resultado ??= $this->libroIvaDigitalService->generarCompacto(
                (int) $filtros['empresa_id'],
                (int) $filtros['anio'],
                (int) $filtros['mes'],
                $this->opcionesDesdeFiltros($filtros),
            );
            $consultado = true;
        }

        return view('contable.libro_iva_digital.index', [
            'empresa_query' => $empresaQuery,
            'filtros' => $filtros,
            'consultado' => $consultado,
            'resultado' => $resultado,
            'borrador' => $borrador,
            'borrador_error' => $borradorError,
            'tab_activa' => $request->query('tab') === 'detalle' ? 'detalle' : 'borrador',
        ]);
    }

    public function exportar(Request $request): BinaryFileResponse
    {
        can('exportar-libro-iva-digital');

        $empresaQuery = $this->empresaRepository->allFiltrado();
        $filtros = $this->filtrosDesdeRequest($request, $empresaQuery);

        if (! $filtros['empresa_id'] || ! $filtros['periodo']) {
            abort(422, 'Debe indicar empresa y período.');
        }

        $this->prepararRuntime(true);
        ignore_user_abort(true);

        $resultado = $this->libroIvaDigitalService->obtenerParaExportar(
            (int) $filtros['empresa_id'],
            (int) $filtros['anio'],
            (int) $filtros['mes'],
            $this->opcionesDesdeFiltros($filtros),
        );

        $zipPath = $this->libroIvaDigitalService->crearZipDescarga($resultado, (int) $filtros['empresa_id']);

        return $this->respuestaZip(
            $request,
            $zipPath,
            $this->libroIvaDigitalService->nombreZipDescarga($resultado, (int) $filtros['empresa_id']),
        );
    }

    public function exportarIvaSimple(Request $request): BinaryFileResponse
    {
        can('exportar-libro-iva-digital');

        $empresaQuery = $this->empresaRepository->allFiltrado();
        $filtros = $this->filtrosDesdeRequest($request, $empresaQuery);

        if (! $filtros['empresa_id'] || ! $filtros['periodo']) {
            abort(422, 'Debe indicar empresa y período.');
        }

        $this->prepararRuntime(true);
        ignore_user_abort(true);

        $resultado = $this->libroIvaDigitalService->obtenerParaExportar(
            (int) $filtros['empresa_id'],
            (int) $filtros['anio'],
            (int) $filtros['mes'],
            $this->opcionesDesdeFiltros($filtros),
        );

        $zipPath = $this->libroIvaDigitalService->crearZipIvaSimple($resultado, (int) $filtros['empresa_id']);

        return $this->respuestaZip(
            $request,
            $zipPath,
            $this->libroIvaDigitalService->nombreZipDescarga($resultado, (int) $filtros['empresa_id'], 'iva_simple'),
        );
    }

    private function respuestaZip(Request $request, string $zipPath, string $nombreDescarga): BinaryFileResponse
    {
        $respuesta = response()->download($zipPath, $nombreDescarga)->deleteFileAfterSend(true);
        $respuesta->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate');
        $respuesta->headers->set('Pragma', 'no-cache');
        $token = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $request->query('descarga_token', '')) ?? '';
        if ($token !== '') {
            $respuesta->headers->setCookie(Cookie::create(
                'lid_descarga',
                $token,
                time() + 120,
                '/',
                null,
                false,
                false,
                false,
                Cookie::SAMESITE_LAX,
            ));
        }

        return $respuesta;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array{
     *     por_fecha_jornada: bool,
     *     prorrateo_cf_global: bool,
     *     coeficiente_iva_indirecto: float,
     *     completar_compras_anita: bool,
     *     completar_fsl_anita: bool,
     *     compras_fecha_iva: bool
     * }
     */
    private function opcionesDesdeFiltros(array $filtros): array
    {
        return [
            'por_fecha_jornada' => (bool) ($filtros['por_fecha_jornada'] ?? false),
            'prorrateo_cf_global' => (bool) ($filtros['prorrateo_cf_global'] ?? false),
            'coeficiente_iva_indirecto' => (float) ($filtros['coeficiente_iva_indirecto'] ?? 1.0),
            'completar_compras_anita' => (bool) ($filtros['completar_compras_anita'] ?? true),
            'completar_fsl_anita' => (bool) ($filtros['completar_fsl_anita'] ?? true),
            'compras_fecha_iva' => (bool) ($filtros['compras_fecha_iva'] ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    private function persistirPreferencias(array $filtros): void
    {
        ReportePreferenciasUsuario::persistir(self::PREFERENCIAS_CLAVE, [
            'empresa_id' => $filtros['empresa_id'],
            'periodo' => $filtros['periodo'],
        ]);
        foreach ([
            'por_fecha_jornada',
            'prorrateo_cf_global',
            'completar_compras_anita',
            'completar_fsl_anita',
            'compras_fecha_iva',
        ] as $campo) {
            ReportePreferenciasUsuario::persistirBool(
                self::PREFERENCIAS_CLAVE,
                $campo,
                (bool) $filtros[$campo],
            );
        }
        if (EntornoEmpresaSupport::esCrown()) {
            ReportePreferenciasUsuario::persistirFloat(
                self::PREFERENCIAS_CLAVE,
                'coeficiente_iva_indirecto',
                (float) ($filtros['coeficiente_iva_indirecto'] ?? 1.0),
            );
        }
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, int|string|float>
     */
    private function queryFiltros(array $filtros, bool $mostrado): array
    {
        $query = [
            'empresa_id' => $filtros['empresa_id'],
            'mes' => $filtros['mes'],
            'anio' => $filtros['anio'],
            'por_fecha_jornada' => (int) ($filtros['por_fecha_jornada'] ?? 0),
            'prorrateo_cf_global' => (int) ($filtros['prorrateo_cf_global'] ?? 0),
            'completar_compras_anita' => (int) ($filtros['completar_compras_anita'] ?? 0),
            'completar_fsl_anita' => (int) ($filtros['completar_fsl_anita'] ?? 0),
            'compras_fecha_iva' => (int) ($filtros['compras_fecha_iva'] ?? 0),
        ];
        if (EntornoEmpresaSupport::esCrown()) {
            $query['coeficiente_iva_indirecto'] = number_format(
                (float) ($filtros['coeficiente_iva_indirecto'] ?? 1.0),
                4,
                '.',
                '',
            );
        }
        if ($mostrado) {
            $query['mostrado'] = 1;
        }

        return $query;
    }

    private function prepararRuntime(bool $cerrarSesion): void
    {
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');
        if (! $cerrarSesion) {
            return;
        }
        session()->save();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    /**
     * @param  \Illuminate\Support\Collection<int, mixed>|null  $empresaQuery
     * @return array{
     *     empresa_id:?int,
     *     periodo:?string,
     *     anio:?int,
     *     mes:?int,
     *     por_fecha_jornada:int,
     *     prorrateo_cf_global:int,
     *     coeficiente_iva_indirecto:float,
     *     completar_compras_anita:int,
     *     completar_fsl_anita:int,
     *     compras_fecha_iva:int
     * }
     */
    private function filtrosDesdeRequest(Request $request, $empresaQuery = null): array
    {
        $empresaId = $this->enteroOpcional($request->input('empresa_id'));
        $periodo = trim((string) $request->input('periodo', ''));
        $mesReq = $request->input('mes');
        $anioReq = $request->input('anio');
        $tieneMesAnio = $mesReq !== null && $mesReq !== '' && $anioReq !== null && $anioReq !== '';

        if ($empresaId === null && $periodo === '' && ! $tieneMesAnio && $empresaQuery !== null) {
            $empresaId = ReportePreferenciasUsuario::leerEmpresaId(self::PREFERENCIAS_CLAVE);
            $periodo = ReportePreferenciasUsuario::leerPeriodo(self::PREFERENCIAS_CLAVE);
        }

        if ($empresaId === null && $empresaQuery !== null && $empresaQuery->count() === 1) {
            $empresaId = (int) $empresaQuery->first()->id;
        }

        if ($empresaId !== null && $empresaQuery !== null) {
            $permitidos = $empresaQuery->pluck('id')->map(fn ($id) => (int) $id)->all();
            if ($permitidos !== [] && ! in_array($empresaId, $permitidos, true)) {
                $empresaId = null;
            }
        }

        $anio = null;
        $mes = null;

        if ($tieneMesAnio) {
            $mes = max(1, min(12, (int) $mesReq));
            $anio = max(2000, min(2100, (int) $anioReq));
            $periodo = sprintf('%04d-%02d', $anio, $mes);
        } elseif ($periodo !== '') {
            try {
                $periodo = normalizarPeriodoParaUrl($periodo);
            } catch (\InvalidArgumentException) {
                $periodo = '';
            }
        }

        if ($periodo === '') {
            $periodo = date('Y-m', strtotime('first day of last month'));
        }

        if ($anio === null || $mes === null) {
            if (preg_match('/^(\d{4})-(\d{2})$/', $periodo, $m)) {
                $anio = (int) $m[1];
                $mes = (int) $m[2];
            }
        }

        return [
            'empresa_id' => $empresaId,
            'periodo' => $periodo,
            'anio' => $anio,
            'mes' => $mes,
            'por_fecha_jornada' => $this->boolFiltro($request, 'por_fecha_jornada', true) ? 1 : 0,
            'prorrateo_cf_global' => $this->boolFiltro($request, 'prorrateo_cf_global', false) ? 1 : 0,
            'coeficiente_iva_indirecto' => $this->coeficienteIvaIndirectoDesdeRequest($request),
            'completar_compras_anita' => $this->boolFiltro($request, 'completar_compras_anita', true) ? 1 : 0,
            'completar_fsl_anita' => $this->boolFiltro($request, 'completar_fsl_anita', true) ? 1 : 0,
            // Ferli: por defecto fecha IVA en el TXT; resto: fecha impresa del comprobante.
            'compras_fecha_iva' => $this->boolFiltro(
                $request,
                'compras_fecha_iva',
                EntornoEmpresaSupport::esFerli(),
            ) ? 1 : 0,
        ];
    }

    private function coeficienteIvaIndirectoDesdeRequest(Request $request): float
    {
        if (! EntornoEmpresaSupport::esCrown()) {
            return 1.0;
        }

        if ($request->exists('coeficiente_iva_indirecto')) {
            $crudo = str_replace(',', '.', trim((string) $request->input('coeficiente_iva_indirecto')));
            if ($crudo === '' || ! is_numeric($crudo)) {
                return 1.0;
            }

            return max(0.0, min(100.0, (float) $crudo));
        }

        return max(
            0.0,
            min(100.0, ReportePreferenciasUsuario::leerFloat(
                self::PREFERENCIAS_CLAVE,
                'coeficiente_iva_indirecto',
                1.0,
            )),
        );
    }

    private function boolFiltro(Request $request, string $campo, bool $default): bool
    {
        if ($request->exists($campo)) {
            return $request->boolean($campo);
        }

        return ReportePreferenciasUsuario::leerBool(self::PREFERENCIAS_CLAVE, $campo, $default);
    }

    private function enteroOpcional(mixed $valor): ?int
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        return (int) $valor;
    }
}
