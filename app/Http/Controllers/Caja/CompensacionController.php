<?php

namespace App\Http\Controllers\Caja;

use App\Http\Controllers\Controller;
use App\Models\Caja\Compensacion;
use App\Models\Caja\CompensacionArchivo;
use App\Models\Caja\CompensacionVinculo;
use App\Models\Configuracion\Moneda;
use App\Repositories\Configuracion\EmpresaRepository;
use App\Services\Caja\CompensacionAnitaSyncService;
use App\Services\Caja\CompensacionArbolIntegracionService;
use App\Services\Caja\CompensacionResidualService;
use App\Services\Caja\CompensacionService;
use App\Exports\Caja\CompensacionListadoExport;
use App\Support\Caja\CompensacionAbiertosSupport;
use App\Support\Caja\CompensacionConfigSupport;
use App\Support\Caja\CompensacionListadoColumnas;
use App\Support\Caja\CompensacionListadoFiltros;
use App\Support\Caja\CompensacionListadoPreferenciasUsuario;
use App\Support\Configuracion\EmpresaLogoArchivo;
use App\Support\Listado\ListadoAgrupacionSupport;
use App\Support\Listado\ListadoColumnaEtiquetaSupport;
use App\Support\Listado\ListadoCortesSupport;
use App\Support\Listado\ListadoDisenadorPreviewSupport;
use App\Support\Listado\ListadoFiltrosMemoriaSupport;
use App\Support\Listado\ListadoGrillaConfigSupport;
use App\Support\Listado\ListadoOrdenamientoSupport;
use App\Support\Listado\ListadoQbeSupport;
use App\Support\Listado\ListadoVistaMenuSupport;
use App\Support\Listado\ListadoVistaSupport;
use App\Support\Listado\ListadoVisualSupport;
use App\Support\Reportes\DompdfListadoSupport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class CompensacionController extends Controller
{
    public function __construct(
        private EmpresaRepository $empresaRepository,
        private CompensacionService $compensacionService,
        private CompensacionResidualService $residualService,
        private CompensacionAnitaSyncService $anitaSyncService,
    ) {
    }

    public function index(Request $request)
    {
        can('listar-compensacion-cliente-proveedor');

        $claveMemoria = 'filtros_compensacion';
        if (ListadoFiltrosMemoriaSupport::solicitudLimpia($request)) {
            ListadoFiltrosMemoriaSupport::olvidar($claveMemoria);
        } elseif (! ListadoFiltrosMemoriaSupport::requestTraeFiltros($request)) {
            $guardados = ListadoFiltrosMemoriaSupport::restaurar($claveMemoria);
            if ($guardados !== []) {
                return redirect()->route('compensacion_cliente_proveedor', $guardados);
            }
        }

        $usuarioId = (int) auth()->id();
        $forzarEstandar = $request->boolean('vista_estandar');
        $vistaActiva = null;
        if ($request->filled('vista_id')) {
            $vistaActiva = ListadoVistaSupport::findParaUsuario(
                (int) $request->input('vista_id'),
                CompensacionListadoColumnas::RECURSO,
                $usuarioId
            );
        } elseif (! $forzarEstandar && $request->query->count() === 0) {
            $vistaActiva = ListadoVistaSupport::defaultDelUsuario(CompensacionListadoColumnas::RECURSO, $usuarioId)
                ?? ListadoVistaSupport::defaultDelRol(CompensacionListadoColumnas::RECURSO, (int) session('rol_id'));
        }

        $filtrosRequest = ListadoVistaSupport::prepararQbeContraVista(
            CompensacionListadoFiltros::resolverDesdeRequest($request),
            $request
        );
        $filtros = $filtrosRequest;
        if ($vistaActiva && is_array($vistaActiva->filtros_json)) {
            $filtros = CompensacionListadoFiltros::fusionarDesdeVista($filtros, $vistaActiva->filtros_json);
        }
        unset($filtros['_qbe_explicito'], $filtros['_limpiar']);
        ListadoVistaSupport::recordarQbeSiEnvio($vistaActiva, $request, $filtros);
        if ($vistaActiva && ($request->exists('sort') || $request->exists('group'))) {
            if ($request->exists('sort')) {
                $filtros['sort'] = $filtrosRequest['sort'] ?? [];
            }
            if ($request->exists('group')) {
                $filtros['agrupar'] = $filtrosRequest['agrupar'] ?? [];
            }
            ListadoVistaSupport::recordarOrdenYAgrupar($vistaActiva, $filtros['sort'] ?? [], $filtros['agrupar'] ?? []);
        }
        if ($request->boolean('quitar_orden')) {
            $filtros['sort'] = [];
        }

        $empresaId = (int) ($filtros['empresa_id'] ?? 0);
        if ($empresaId > 0 && ! $this->empresaRepository->empresaIdPermitida($empresaId)) {
            abort(403);
        }

        $catalogo = CompensacionListadoColumnas::catalogoActivo();
        $etiquetasInstalacion = ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
            CompensacionListadoColumnas::RECURSO,
            $catalogo
        );
        $grillaLayout = $vistaActiva && is_array($vistaActiva->columnas_json) && $vistaActiva->columnas_json !== []
            ? CompensacionListadoPreferenciasUsuario::normalizarLayout($vistaActiva->columnas_json)
            : CompensacionListadoPreferenciasUsuario::grillaEstandar();
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($grillaLayout);
        $etiquetas = ListadoGrillaConfigSupport::etiquetasDesdeLayout($grillaLayout);

        $query = $this->queryListado($filtros);
        $coleccion = (clone $query)->paginate(15);
        $cortes = ListadoCortesSupport::calcular(
            clone $query,
            (array) ($filtros['agrupar'] ?? []),
            CompensacionListadoFiltros::camposOrdenables(),
            'compensacion.id',
            [CompensacionListadoColumnas::class, 'valorCelda'],
            [CompensacionListadoColumnas::class, 'sqlAgrupacion'],
            $etiquetas,
            [['key' => 'importe', 'column' => 'compensacion.importe_compensado', 'label' => 'Importe']]
        );
        $totalImporte = (float) (clone $query)->getQuery()->reorder()->sum('compensacion.importe_compensado');

        $camposFiltro = CompensacionListadoFiltros::camposQbeDisponibles();
        foreach ($camposFiltro as $key => $meta) {
            $camposFiltro[$key]['label'] = $etiquetas[$key] ?? $etiquetasInstalacion[$key] ?? $meta['label'];
        }
        $filtrosQuery = CompensacionListadoFiltros::paraQueryString($filtros);
        $filtrosQuery['columnas'] = implode(',', $columnasVisibles);
        if ($vistaActiva) {
            $filtrosQuery['vista_id'] = $vistaActiva->id;
        } elseif ($forzarEstandar) {
            $filtrosQuery['vista_estandar'] = 1;
        }
        ListadoFiltrosMemoriaSupport::persistir($claveMemoria, $filtrosQuery);

        return view('caja.compensacion.index', [
            'coleccion' => $coleccion,
            'empresa_query' => $this->empresaRepository->allFiltrado(),
            'filtros' => $filtros,
            'filtrosQuery' => $filtrosQuery,
            'camposFiltro' => $camposFiltro,
            'columnasVisibles' => $columnasVisibles,
            'grillaLayout' => $grillaLayout,
            'catalogoColumnas' => $catalogo,
            'etiquetasColumnas' => $etiquetas,
            'etiquetasInstalacion' => $etiquetasInstalacion,
            'vistasListado' => ListadoVistaSupport::listarParaUsuario(CompensacionListadoColumnas::RECURSO, $usuarioId),
            'vistaActiva' => $vistaActiva,
            'workbenchListo' => ListadoVistaSupport::tablasDisponibles(),
            'rolesVista' => ListadoVisualSupport::rolesParaInstalacion(),
            'cortes' => $cortes,
            'totalImporte' => $totalImporte,
            'estados' => CompensacionListadoFiltros::estados(),
            'graficoCmp' => $this->graficoImportePorEstado($filtros),
        ]);
    }

    public function previewWorkbench(Request $request)
    {
        can('listar-compensacion-cliente-proveedor');
        $filtros = CompensacionListadoFiltros::resolverDesdeRequest($request);
        $layout = CompensacionListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $etiquetas = ListadoGrillaConfigSupport::etiquetasDesdeLayout($layout);
        $page = $this->queryListado($filtros)->paginate(ListadoDisenadorPreviewSupport::LIMITE_MUESTRA);
        $orden = ListadoOrdenamientoSupport::normalizar($request->input('sort', $filtros['sort'] ?? []), CompensacionListadoFiltros::camposOrdenables());
        $agrupar = ListadoAgrupacionSupport::normalizar($request->input('group', $filtros['agrupar'] ?? []), CompensacionListadoFiltros::camposOrdenables());

        return response()->json(ListadoDisenadorPreviewSupport::payload(
            $layout,
            $orden,
            $agrupar,
            $page->getCollection(),
            [CompensacionListadoColumnas::class, 'valorCelda'],
            (int) $page->total(),
            $etiquetas
        ));
    }

    public function guardarVistaListado(Request $request)
    {
        can('listar-compensacion-cliente-proveedor');
        $filtros = CompensacionListadoFiltros::resolverDesdeRequest($request);
        $layout = CompensacionListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $vista = ListadoVistaSupport::guardar(
            CompensacionListadoColumnas::RECURSO,
            (int) auth()->id(),
            (string) $request->input('nombre', ''),
            [
                'modo' => $filtros['modo'],
                'qbe' => $filtros['qbe'],
                'sort' => $filtros['sort'],
                'orden' => $filtros['sort'],
                'agrupar' => $filtros['agrupar'],
            ],
            $layout,
            $request->boolean('es_default'),
            $request->boolean('compartida'),
            $request->filled('vista_id') ? (int) $request->input('vista_id') : null
        );
        if (! $vista) {
            return redirect()->route('compensacion_cliente_proveedor', CompensacionListadoFiltros::paraQueryString($filtros))
                ->withErrors(['general' => 'No se pudo guardar la vista.']);
        }
        ListadoVistaMenuSupport::sincronizar($vista, $request->boolean('crear_en_menu'));
        ListadoVisualSupport::asignarRol($vista, $request, CompensacionListadoColumnas::RECURSO);
        $qs = CompensacionListadoFiltros::paraQueryString($filtros);
        $qs['vista_id'] = $vista->id;

        return redirect()->route('compensacion_cliente_proveedor', $qs)->with('mensaje', 'Vista «'.$vista->nombre.'» guardada.');
    }

    public function eliminarVistaListado(int $id)
    {
        can('listar-compensacion-cliente-proveedor');
        $ok = ListadoVistaSupport::eliminar($id, CompensacionListadoColumnas::RECURSO, (int) auth()->id());

        return redirect()->route('compensacion_cliente_proveedor', ['vista_estandar' => 1])
            ->with($ok ? 'mensaje' : 'error', $ok ? 'Vista eliminada.' : 'No se pudo eliminar la vista.');
    }

    public function guardarColumnasListado(Request $request)
    {
        can('listar-compensacion-cliente-proveedor');
        $layout = CompensacionListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $vistaId = (int) $request->input('vista_id', 0);
        if ($vistaId > 0 && $request->boolean('actualizar_vista')) {
            $vista = ListadoVistaSupport::findParaUsuario($vistaId, CompensacionListadoColumnas::RECURSO, (int) auth()->id());
            if ($vista && (int) $vista->usuario_id === (int) auth()->id()) {
                $vista->columnas_json = $layout;
                $vista->save();
            }
        } else {
            CompensacionListadoPreferenciasUsuario::persistirGrillaEstandar($layout);
        }
        $filtros = CompensacionListadoFiltros::resolverDesdeRequest($request);
        $qs = CompensacionListadoFiltros::paraQueryString($filtros);
        $qs[$vistaId > 0 ? 'vista_id' : 'vista_estandar'] = $vistaId > 0 ? $vistaId : 1;

        return redirect()->route('compensacion_cliente_proveedor', $qs)->with('mensaje', 'Grilla actualizada.');
    }

    public function guardarEtiquetasListado(Request $request)
    {
        can('listar-compensacion-cliente-proveedor');
        $etiquetas = $request->input('etiquetas', []);
        ListadoColumnaEtiquetaSupport::guardar(
            CompensacionListadoColumnas::RECURSO,
            is_array($etiquetas) ? $etiquetas : [],
            array_keys(CompensacionListadoColumnas::catalogoActivo())
        );

        return redirect()->route('compensacion_cliente_proveedor', CompensacionListadoFiltros::paraQueryString(
            CompensacionListadoFiltros::resolverDesdeRequest($request)
        ))->with('mensaje', 'Etiquetas actualizadas.');
    }

    public function listar(Request $request, $formato = null)
    {
        can('listar-compensacion-cliente-proveedor');
        ini_set('memory_limit', '512M');
        ini_set('max_execution_time', '120');

        $filtros = CompensacionListadoFiltros::resolverDesdeRequest($request);
        $empresaId = (int) ($filtros['empresa_id'] ?? 0);
        if ($empresaId > 0 && ! $this->empresaRepository->empresaIdPermitida($empresaId)) {
            abort(403);
        }

        $formato = strtoupper((string) ($formato ?: $request->input('formato', '')));
        if (! in_array($formato, ['PDF', 'EXCEL', 'CSV'], true)) {
            return redirect()->route('compensacion_cliente_proveedor', CompensacionListadoFiltros::paraQueryString($filtros));
        }

        if ($formato === 'PDF') {
            $datas = $this->queryListado($filtros)->get();
            foreach ($datas as $row) {
                $row->setAttribute('nombreempresa', $row->empresa->nombre ?? '');
            }
            $subtitulo = trim(implode(' · ', array_filter([
                ! empty($filtros['estado']) ? 'Estado '.$filtros['estado'] : null,
                $empresaId > 0 ? 'Empresa #'.$empresaId : null,
                CompensacionListadoFiltros::tieneCriteriosTexto($filtros) ? 'Consulta avanzada aplicada' : null,
            ])));
            $html = view('caja.compensacion.listado', [
                'datas' => $datas,
                'subtitulo' => $subtitulo,
            ])->render();
            $dir = storage_path('pdf/listados');
            if (! is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            $path = $dir.'/listado_compensacion.pdf';
            DompdfListadoSupport::guardarLegalLandscape($html, $path, [
                'titulo_corto' => 'Compensaciones',
            ]);

            return response()->download($path);
        }

        if ($empresaId <= 0) {
            $filtros['empresa_ids'] = $this->empresaRepository->allFiltrado()->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        $export = (new CompensacionListadoExport)->parametros($filtros);
        if ($formato === 'CSV') {
            return $export->download('compensacion.csv', \Maatwebsite\Excel\Excel::CSV);
        }

        return $export->download('compensacion.xlsx');
    }

    public function crear(Request $request)
    {
        can('crear-compensacion-cliente-proveedor');
        $empresaQuery = $this->empresaRepository->allFiltrado();
        $empresaId = (int) ($request->input('empresa_id') ?: ($empresaQuery->count() === 1 ? $empresaQuery->first()->id : 0));
        if ($empresaId > 0 && ! $this->empresaRepository->empresaIdPermitida($empresaId)) {
            abort(403);
        }

        $vinculos = collect();
        if ($empresaId > 0) {
            $vinculos = CompensacionVinculo::query()
                ->with(['cliente:id,codigo,nombre', 'proveedor:id,codigo,nombre'])
                ->where('empresa_id', $empresaId)
                ->where('activo', true)
                ->orderByDesc('id')
                ->get()
                ->filter(fn (CompensacionVinculo $v) => $v->acuerdoActivo() !== null)
                ->values();
        }

        $cfg = $empresaId > 0 ? CompensacionConfigSupport::configParaEmpresa($empresaId) : null;
        $monedas = Moneda::query()->orderBy('id')->get(['id', 'nombre', 'abreviatura']);

        return view('caja.compensacion.crear', [
            'empresa_query' => $empresaQuery,
            'empresa_id' => $empresaId > 0 ? $empresaId : null,
            'vinculos' => $vinculos,
            'monedas' => $monedas,
            'config' => $cfg,
        ]);
    }

    public function guardar(Request $request)
    {
        can('crear-compensacion-cliente-proveedor');
        $data = $this->validarCabecera($request);
        if (! $this->empresaRepository->empresaIdPermitida((int) $data['empresa_id'])) {
            abort(403);
        }

        $lineasCliente = $this->parseLineasCliente($request);
        $lineasProveedor = $this->parseLineasProveedor($request);
        $archivos = $request->file('nombrearchivos', []) ?: [];
        if (! is_array($archivos)) {
            $archivos = [$archivos];
        }

        $postear = $request->boolean('postear');
        if ($postear) {
            can('postear-compensacion-cliente-proveedor');
        }

        try {
            $forzar = $postear && can('aprobar-compensacion-cliente-proveedor', false);
            $cmp = $this->compensacionService->crear(
                array_merge($data, ['postear' => false]),
                $lineasCliente,
                $lineasProveedor,
                $archivos,
            );
            if ($postear) {
                $cmp = $forzar
                    ? $this->compensacionService->aprobarYPostear($cmp)
                    : $this->compensacionService->postear($cmp);
            }
        } catch (RuntimeException $e) {
            return redirect()->back()->withInput()->withErrors(['general' => $e->getMessage()]);
        }

        $msg = match ($cmp->estado) {
            Compensacion::ESTADO_POSTEADA => 'Compensación '.$cmp->numeroFormateado().' posteada.',
            Compensacion::ESTADO_A_APROBAR => 'Compensación '.$cmp->numeroFormateado().' guardada a aprobar (supera umbral).',
            default => 'Compensación '.$cmp->numeroFormateado().' guardada en borrador.',
        };

        return redirect()
            ->route('consultar_compensacion', $cmp->id)
            ->with('mensaje', $msg);
    }

    public function consultar($id)
    {
        can('listar-compensacion-cliente-proveedor');
        $cmp = $this->cargar($id);
        $residual = $this->residualService->info($cmp);
        $cfg = CompensacionConfigSupport::configParaEmpresa((int) $cmp->empresa_id);
        $movimientosArbol = app(CompensacionArbolIntegracionService::class)
            ->findPorCompensacion((int) $cmp->id);

        return view('caja.compensacion.consultar', [
            'data' => $cmp,
            'residual' => $residual,
            'movimientos_arbol' => $movimientosArbol,
            'puede_postear' => can('postear-compensacion-cliente-proveedor', false)
                && in_array($cmp->estado, [Compensacion::ESTADO_BORRADOR, Compensacion::ESTADO_A_APROBAR], true),
            'puede_aprobar' => can('aprobar-compensacion-cliente-proveedor', false)
                && $cmp->estado === Compensacion::ESTADO_A_APROBAR,
            'puede_anular' => can('anular-compensacion-cliente-proveedor', false)
                && $cmp->estado === Compensacion::ESTADO_POSTEADA,
            'puede_anular_fisica' => can('anular-compensacion-cliente-proveedor', false)
                && $cmp->estado === Compensacion::ESTADO_POSTEADA
                && (bool) $cfg->permite_anulacion_fisica
                && optional($cmp->fecha)->format('Y-m') === now()->format('Y-m'),
            'puede_residual' => can('crear-compensacion-cliente-proveedor', false)
                && ($residual['tiene'] ?? false),
            'puede_reintentar_anita' => can('postear-compensacion-cliente-proveedor', false)
                && $cmp->estado === Compensacion::ESTADO_POSTEADA
                && in_array((string) $cmp->anita_estado, [
                    CompensacionAnitaSyncService::ESTADO_PENDIENTE,
                    CompensacionAnitaSyncService::ESTADO_ERROR,
                ], true)
                && (int) $cmp->anita_intentos < max(1, (int) $cfg->anita_reintentos_max),
        ]);
    }

    public function borradorResidual($id)
    {
        can('crear-compensacion-cliente-proveedor');
        $cmp = $this->cargar($id);
        try {
            $draft = $this->residualService->crearBorrador($cmp);
        } catch (RuntimeException $e) {
            return redirect()->back()->withErrors(['general' => $e->getMessage()]);
        }

        $msg = 'Borrador '.$draft['etiqueta'].' generado por residual de '.$cmp->numeroFormateado().'.';
        if (! empty($draft['url'])) {
            return redirect()->to($draft['url'])->with('mensaje', $msg);
        }

        return redirect()->route('consultar_compensacion', $cmp->id)->with('mensaje', $msg);
    }

    public function reintentarAnita($id)
    {
        can('postear-compensacion-cliente-proveedor');
        $cmp = $this->cargar($id);
        if ($cmp->estado !== Compensacion::ESTADO_POSTEADA) {
            return redirect()->back()->withErrors(['general' => 'Solo se reintenta Anita en CMP posteadas.']);
        }
        $cmp = $this->anitaSyncService->sincronizarDespuesPosteo($cmp);
        $msg = $cmp->anita_estado === CompensacionAnitaSyncService::ESTADO_OK
            ? 'Anita sincronizada.'
            : 'Anita sigue pendiente: '.($cmp->anita_ultimo_error ?: $cmp->anita_estado);

        return redirect()->route('consultar_compensacion', $cmp->id)->with('mensaje', $msg);
    }

    public function pdf($id)
    {
        can('listar-compensacion-cliente-proveedor');
        $cmp = $this->cargar($id);
        $cmp->setAttribute('nombreempresa', $cmp->empresa->nombre ?? '');
        $logos = EmpresaLogoArchivo::logosCabeceraDesdeColeccion(collect([$cmp]));
        $pdf = Pdf::loadView('caja.compensacion.comprobante', [
            'data' => $cmp,
            'logosCabecera' => $logos,
        ])->setPaper('a4');

        $dir = storage_path('pdf/compensacion');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $path = $dir.'/cmp_'.$cmp->id.'.pdf';
        $pdf->save($path);

        return response()->download($path, $cmp->numeroFormateado().'.pdf');
    }

    public function postear($id)
    {
        can('postear-compensacion-cliente-proveedor');
        $cmp = $this->cargar($id);
        try {
            $forzar = can('aprobar-compensacion-cliente-proveedor', false);
            $cmp = $forzar
                ? $this->compensacionService->aprobarYPostear($cmp)
                : $this->compensacionService->postear($cmp);
        } catch (RuntimeException $e) {
            return redirect()->back()->withErrors(['general' => $e->getMessage()]);
        }

        $msg = $cmp->estado === Compensacion::ESTADO_A_APROBAR
            ? 'Quedó a aprobar (supera umbral).'
            : 'Compensación '.$cmp->numeroFormateado().' posteada.';

        return redirect()->route('consultar_compensacion', $cmp->id)->with('mensaje', $msg);
    }

    public function aprobar($id)
    {
        can('aprobar-compensacion-cliente-proveedor');
        $cmp = $this->cargar($id);
        try {
            $cmp = $this->compensacionService->aprobarYPostear($cmp);
        } catch (RuntimeException $e) {
            return redirect()->back()->withErrors(['general' => $e->getMessage()]);
        }

        return redirect()
            ->route('consultar_compensacion', $cmp->id)
            ->with('mensaje', 'Compensación '.$cmp->numeroFormateado().' aprobada y posteada.');
    }

    public function revertir(Request $request, $id)
    {
        can('anular-compensacion-cliente-proveedor');
        $cmp = $this->cargar($id);
        try {
            $cmp = $this->compensacionService->revertir(
                $cmp,
                $request->input('fecha') ?: now()->toDateString()
            );
        } catch (RuntimeException $e) {
            return redirect()->back()->withErrors(['general' => $e->getMessage()]);
        }

        return redirect()
            ->route('consultar_compensacion', $cmp->id)
            ->with('mensaje', 'Compensación '.$cmp->numeroFormateado().' revertida.');
    }

    public function anular(Request $request, $id)
    {
        can('anular-compensacion-cliente-proveedor');
        $cmp = $this->cargar($id);
        try {
            $cmp = $this->compensacionService->anularFisica(
                $cmp,
                $request->input('fecha') ?: now()->toDateString()
            );
        } catch (RuntimeException $e) {
            return redirect()->back()->withErrors(['general' => $e->getMessage()]);
        }

        return redirect()
            ->route('consultar_compensacion', $cmp->id)
            ->with('mensaje', 'Compensación '.$cmp->numeroFormateado().' anulada.');
    }

    public function toggleLitigio(Request $request, string $tipo, $id)
    {
        can('crear-compensacion-cliente-proveedor');
        if (! in_array($tipo, ['cliente', 'proveedor'], true)) {
            abort(404);
        }
        $data = $request->validate([
            'en_litigio' => 'required|boolean',
        ]);

        if ($tipo === 'cliente') {
            $empresaId = (int) (\App\Models\Ventas\Cliente_Cuentacorriente::query()->whereKey($id)->value('empresa_id') ?? 0);
        } else {
            $empresaId = (int) (\App\Models\Compras\Proveedor_Cuentacorriente::query()->whereKey($id)->value('empresa_id') ?? 0);
        }
        if ($empresaId <= 0 || ! $this->empresaRepository->empresaIdPermitida($empresaId)) {
            abort(403);
        }

        try {
            $result = $this->compensacionService->toggleLitigio(
                $tipo,
                (int) $id,
                (bool) $data['en_litigio']
            );
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }

        return response()->json(array_merge(['ok' => true], $result));
    }

    public function abiertos(Request $request)
    {
        if (! can('crear-compensacion-cliente-proveedor', false)
            && ! can('listar-compensacion-cliente-proveedor', false)) {
            abort(403);
        }

        $empresaId = (int) $request->input('empresa_id');
        $vinculoId = (int) $request->input('vinculo_id');
        $monedaId = (int) $request->input('moneda_id', 1);
        $fecha = (string) ($request->input('fecha') ?: now()->toDateString());
        if ($empresaId <= 0 || $vinculoId <= 0 || ! $this->empresaRepository->empresaIdPermitida($empresaId)) {
            return response()->json(['cliente' => [], 'proveedor' => [], 'error' => 'Parámetros inválidos'], 422);
        }

        $vinculo = CompensacionVinculo::query()
            ->whereKey($vinculoId)
            ->where('empresa_id', $empresaId)
            ->where('activo', true)
            ->first();
        if ($vinculo === null) {
            return response()->json(['cliente' => [], 'proveedor' => [], 'error' => 'Vínculo no encontrado'], 404);
        }
        $acuerdo = $vinculo->acuerdoActivo();
        $permiteNoVencidas = $acuerdo?->permite_no_vencidas;
        if ($permiteNoVencidas === null) {
            $cfg = CompensacionConfigSupport::configParaEmpresa($empresaId);
            $permiteNoVencidas = (bool) $cfg->permite_no_vencidas_default;
        }

        $cxc = CompensacionAbiertosSupport::particionarPorLitigio(
            CompensacionAbiertosSupport::cliente(
                $empresaId,
                (int) $vinculo->cliente_id,
                $monedaId,
                (bool) $permiteNoVencidas,
                $fecha,
            )
        );
        $cxp = CompensacionAbiertosSupport::particionarPorLitigio(
            CompensacionAbiertosSupport::proveedor(
                $empresaId,
                (int) $vinculo->proveedor_id,
                $monedaId,
                (bool) $permiteNoVencidas,
                $fecha,
            )
        );

        return response()->json([
            'cliente' => $cxc['compensables'],
            'proveedor' => $cxp['compensables'],
            'cliente_litigio' => $cxc['litigio'],
            'proveedor_litigio' => $cxp['litigio'],
            'permite_no_vencidas' => (bool) $permiteNoVencidas,
            'puede_litigio' => can('crear-compensacion-cliente-proveedor', false),
        ]);
    }

    public function preview(Request $request)
    {
        can('crear-compensacion-cliente-proveedor');
        $data = $this->validarCabecera($request);
        if (! $this->empresaRepository->empresaIdPermitida((int) $data['empresa_id'])) {
            abort(403);
        }

        return response()->json(
            $this->compensacionService->preview(
                $data,
                $this->parseLineasCliente($request),
                $this->parseLineasProveedor($request),
            )
        );
    }

    public function descargarArchivo($id, $archivoId)
    {
        can('listar-compensacion-cliente-proveedor');
        $cmp = $this->cargar($id);
        $arch = CompensacionArchivo::query()
            ->where('compensacion_id', $cmp->id)
            ->whereKey($archivoId)
            ->firstOrFail();
        $path = $arch->storagePath();
        if (! Storage::exists($path)) {
            abort(404);
        }

        return Storage::download($path, $arch->nombrearchivo);
    }

    private function queryListado(array $filtros): Builder
    {
        $query = Compensacion::query()
            ->leftJoin('empresa', 'empresa.id', '=', 'compensacion.empresa_id')
            ->leftJoin('cliente', 'cliente.id', '=', 'compensacion.cliente_id')
            ->leftJoin('proveedor', 'proveedor.id', '=', 'compensacion.proveedor_id')
            ->leftJoin('moneda', 'moneda.id', '=', 'compensacion.moneda_id')
            ->leftJoin('usuario', 'usuario.id', '=', 'compensacion.usuario_id')
            ->select([
                'compensacion.*',
                'empresa.nombre as nombreempresa',
                'cliente.codigo as codigocliente',
                'cliente.nombre as nombrecliente',
                'proveedor.codigo as codigoproveedor',
                'proveedor.nombre as nombreproveedor',
                'moneda.abreviatura as abreviaturamoneda',
                'usuario.nombre as nombreusuario',
            ])
            ->with([
                'cliente:id,codigo,nombre',
                'proveedor:id,codigo,nombre',
                'moneda:id,abreviatura',
                'empresa:id,nombre',
                'usuario:id,nombre,usuario',
            ]);

        $this->empresaRepository->aplicarFiltroEmpresasAsignadas($query, 'compensacion.empresa_id');
        CompensacionListadoFiltros::aplicar($query, $filtros);

        return $query;
    }

    /**
     * @return array{labels:list<string>,montos:list<float>,cantidades:list<int>,total:int}
     */
    private function graficoImportePorEstado(array $filtros): array
    {
        $rows = (clone $this->queryListado($filtros))
            ->setEagerLoads([])
            ->reorder()
            ->selectRaw('compensacion.estado as estado, COUNT(*) as cantidad, COALESCE(SUM(compensacion.importe_compensado),0) as importe')
            ->groupBy('compensacion.estado')
            ->orderBy('compensacion.estado')
            ->get();

        $labels = [];
        $montos = [];
        $cantidades = [];
        $total = 0;
        foreach ($rows as $row) {
            $labels[] = str_replace('_', ' ', (string) ($row->estado ?? ''));
            $montos[] = round((float) ($row->importe ?? 0), 2);
            $cant = (int) ($row->cantidad ?? 0);
            $cantidades[] = $cant;
            $total += $cant;
        }

        return [
            'labels' => $labels,
            'montos' => $montos,
            'cantidades' => $cantidades,
            'total' => $total,
        ];
    }

    private function cargar($id): Compensacion
    {
        $cmp = Compensacion::query()
            ->with([
                'cliente:id,codigo,nombre,numerodocumento',
                'proveedor:id,codigo,nombre,nroinscripcion',
                'moneda:id,abreviatura,nombre',
                'empresa:id,nombre',
                'vinculo',
                'acuerdo.archivos',
                'lineasCliente.cuentacorriente.ventas:id,codigo',
                'lineasProveedor.cuentacorriente.comprobante_proveedores',
                'archivos',
                'asiento:id,numeroasiento,fecha',
                'usuario:id,nombre,usuario',
            ])
            ->findOrFail($id);
        if (! $this->empresaRepository->empresaIdPermitida((int) $cmp->empresa_id)) {
            abort(403);
        }

        return $cmp;
    }

    /**
     * @return array<string, mixed>
     */
    private function validarCabecera(Request $request): array
    {
        return $request->validate([
            'empresa_id' => 'required|integer|min:1',
            'vinculo_id' => 'required|integer|min:1',
            'fecha' => 'required|date',
            'moneda_id' => 'required|integer|min:1',
            'cotizacion' => 'nullable|numeric|min:0',
            'modo_asiento' => 'nullable|in:PUENTE,DIRECTO',
            'observaciones' => 'nullable|string|max:2000',
        ]);
    }

    /**
     * @return list<array{cliente_cuentacorriente_id:int,importe_aplicado:float|string}>
     */
    private function parseLineasCliente(Request $request): array
    {
        $ids = $request->input('cxc_id', []);
        $importes = $request->input('cxc_importe', []);
        if (! is_array($ids)) {
            return [];
        }
        $out = [];
        foreach ($ids as $i => $id) {
            $out[] = [
                'cliente_cuentacorriente_id' => (int) $id,
                'importe_aplicado' => $importes[$i] ?? 0,
            ];
        }

        return $out;
    }

    /**
     * @return list<array{proveedor_cuentacorriente_id:int,importe_aplicado:float|string}>
     */
    private function parseLineasProveedor(Request $request): array
    {
        $ids = $request->input('cxp_id', []);
        $importes = $request->input('cxp_importe', []);
        if (! is_array($ids)) {
            return [];
        }
        $out = [];
        foreach ($ids as $i => $id) {
            $out[] = [
                'proveedor_cuentacorriente_id' => (int) $id,
                'importe_aplicado' => $importes[$i] ?? 0,
            ];
        }

        return $out;
    }
}
