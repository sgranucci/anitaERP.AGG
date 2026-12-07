<?php

namespace App\Http\Controllers\Ventas;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;
use App\Models\Ventas\Vendedor;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Repositories\Ventas\VendedorRepositoryInterface;
use App\Repositories\Ventas\VendedorasociadoRepositoryInterface;
use App\Http\Requests\ValidacionVendedor;
use App\ApiAnita;
use App\Exports\Ventas\VendedorListadoExport;
use App\Support\Listado\ListadoAgrupacionSupport;
use App\Support\Listado\ListadoColumnaEtiquetaSupport;
use App\Support\Listado\ListadoDisenadorPreviewSupport;
use App\Support\Listado\ListadoGrillaConfigSupport;
use App\Support\Listado\ListadoOrdenamientoSupport;
use App\Support\Listado\ListadoVistaMenuSupport;
use App\Support\Listado\ListadoVistaSupport;
use App\Support\Listado\RecuerdaFiltrosListado;
use App\Support\Reportes\DompdfListadoSupport;
use App\Support\Ventas\VendedorListadoColumnas;
use App\Support\Ventas\VendedorListadoFiltros;
use App\Support\Ventas\VendedorListadoPreferenciasUsuario;
use App\Support\Ventas\VendedorListadoQuery;
use DB;

class VendedorController extends Controller
{
    use RecuerdaFiltrosListado;

    private const SESSION_FILTROS = 'filtros_vendedor';

    private const RUTA_INDEX = 'vendedor';

    private const PERMISO_LISTAR = 'listar-vendedores';

    private $empresaRepository;
    private $vendedorRepository;
    private $vendedorasociadoRepository;
    
	public function __construct(EmpresaRepositoryInterface $empresarepository,
                                VendedorRepositoryInterface $vendedorRepository,
                                VendedorAsociadoRepositoryInterface $vendedorasociadoRepository)
    {
        $this->empresaRepository = $empresarepository;
        $this->vendedorRepository = $vendedorRepository;
        $this->vendedorasociadoRepository = $vendedorasociadoRepository;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        can(self::PERMISO_LISTAR);

        $forzarEstandar = $request->boolean('vista_estandar') || $request->input('vista_modo') === 'estandar';
        // Limpiar / visita sin query: vuelve a Activos + Todas mis empresas, o restaura el último filtro.
        $redir = $this->redirigirMemoriaOLimpiar($request, self::RUTA_INDEX, ['empresa_todas' => 1], $forzarEstandar);
        if ($redir) {
            return $redir;
        }

        $recurso = VendedorListadoColumnas::RECURSO;
        $campos = VendedorListadoFiltros::camposOrdenables();
        $usuarioId = auth()->id() ? (int) auth()->id() : null;
        $vistas = ListadoVistaSupport::listarParaUsuario($recurso, $usuarioId);
        $vistaActiva = null;

        if ($request->filled('vista_id')) {
            $vistaActiva = ListadoVistaSupport::findParaUsuario((int) $request->input('vista_id'), $recurso, $usuarioId);
        } elseif (
            ! $forzarEstandar
            && ! $request->has('filtro_valor')
            && ! $request->has('qbe')
            && ! $request->boolean('limpiar_filtros')
            && ! $request->boolean('filtro_limpiar')
            && ! $request->has('filtro_estado')
            && ! $request->has('empresa_id')
            && ! $request->has('empresa_todas')
        ) {
            $vistaActiva = ListadoVistaSupport::defaultDelUsuario($recurso, $usuarioId);
        }

        $filtrosRequest = ListadoVistaSupport::prepararQbeContraVista(
            VendedorListadoFiltros::resolverDesdeRequest($request),
            $request
        );
        $filtros = $filtrosRequest;
        if ($vistaActiva && is_array($vistaActiva->filtros_json)) {
            $filtros = VendedorListadoFiltros::fusionarDesdeVista($filtros, $vistaActiva->filtros_json);
        }
        unset($filtros['_qbe_explicito']);
        ListadoVistaSupport::recordarQbeSiEnvio($vistaActiva, $request, $filtros);
        if ($vistaActiva && ($request->exists('group') || $request->exists('sort'))) {
            if ($request->exists('group')) {
                $filtros['agrupar'] = $filtrosRequest['agrupar'] ?? [];
            }
            if ($request->exists('sort')) {
                $filtros['sort'] = $filtrosRequest['sort'] ?? [];
            }
            ListadoVistaSupport::recordarOrdenYAgrupar($vistaActiva, $filtros['sort'] ?? [], $filtros['agrupar'] ?? []);
        }
        if ($request->boolean('quitar_orden')) {
            $filtros['sort'] = [];
            if ($vistaActiva) {
                ListadoVistaSupport::recordarOrdenYAgrupar($vistaActiva, [], $filtros['agrupar'] ?? []);
            }
            $params = VendedorListadoFiltros::paraQueryString($filtros);
            if ($vistaActiva) {
                $params['vista_id'] = $vistaActiva->id;
            } elseif ($forzarEstandar) {
                $params['vista_estandar'] = 1;
            }

            return redirect()->route(self::RUTA_INDEX, $params)->with('mensaje', 'Se quitó el orden de la grilla.');
        }

        $catalogo = VendedorListadoColumnas::catalogoActivo();
        $etiquetasInstalacion = ListadoColumnaEtiquetaSupport::etiquetasEfectivas($recurso, $catalogo);
        if ($vistaActiva && is_array($vistaActiva->columnas_json) && $vistaActiva->columnas_json !== []) {
            $grillaLayout = VendedorListadoPreferenciasUsuario::normalizarLayout($vistaActiva->columnas_json);
        } else {
            $grillaLayout = VendedorListadoPreferenciasUsuario::grillaEstandar();
        }
        $columnasVisibles = ListadoGrillaConfigSupport::keysVisibles($grillaLayout);
        $etiquetas = ListadoGrillaConfigSupport::etiquetasDesdeLayout($grillaLayout);

        $datas = VendedorListadoQuery::lee($filtros, true);
        $resumen = VendedorListadoQuery::resumen($filtros);

        $cortes = ['activo' => false];
        if (ListadoAgrupacionSupport::normalizar($filtros['agrupar'] ?? [], $campos) !== []) {
            $cortes = VendedorListadoQuery::cortes($filtros);
        }

        $camposFiltro = VendedorListadoFiltros::camposQbeDisponibles();
        foreach ($camposFiltro as $key => $meta) {
            $camposFiltro[$key]['label'] = $etiquetas[$key] ?? $etiquetasInstalacion[$key] ?? $meta['label'];
        }

        $filtrosQuery = VendedorListadoFiltros::paraQueryString($filtros);
        $filtrosQuery['columnas'] = implode(',', $columnasVisibles);
        if ($vistaActiva) {
            $filtrosQuery['vista_id'] = $vistaActiva->id;
        } elseif ($forzarEstandar) {
            $filtrosQuery['vista_estandar'] = 1;
        }
        $filtrosQuery = $this->recordarFiltrosListadoSiCorresponde($request, $filtrosQuery);

        return view('ventas.vendedor.index', [
            'datas' => $datas,
            'resumen' => $resumen,
            'filtros' => $filtros,
            'filtrosQuery' => $filtrosQuery,
            'camposFiltro' => $camposFiltro,
            'columnasVisibles' => $columnasVisibles,
            'grillaLayout' => $grillaLayout,
            'catalogoColumnas' => $catalogo,
            'etiquetasColumnas' => $etiquetas,
            'etiquetasInstalacion' => $etiquetasInstalacion,
            'vistasListado' => $vistas,
            'vistaActiva' => $vistaActiva,
            'workbenchListo' => ListadoVistaSupport::tablasDisponibles(),
            'cortes' => $cortes,
            'empresa_query' => $this->empresaRepository->allFiltrado(),
            'puedeCrear' => can('crear-vendedores', false),
            'puedeEditar' => can('editar-vendedores', false),
            'puedeEliminar' => can('borrar-vendedores', false),
        ]);
    }

    public function listar(Request $request, $formato = null, $busqueda = null)
    {
        can(self::PERMISO_LISTAR);
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = VendedorListadoFiltros::resolverDesdeRequest($request, $busqueda);
        $columnasRequest = $request->input('columnas');
        if (is_string($columnasRequest)) {
            $columnasRequest = array_filter(array_map('trim', explode(',', $columnasRequest)));
        }
        $columnasVisibles = VendedorListadoPreferenciasUsuario::resolverColumnas(
            is_array($columnasRequest) ? $columnasRequest : null
        );
        $etiquetas = ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
            VendedorListadoColumnas::RECURSO,
            VendedorListadoColumnas::catalogoActivo()
        );

        switch ($formato) {
            case 'PDF':
                $datas = VendedorListadoQuery::lee($filtros, false);
                // Vendedores sin empresa (todas): el logo de cabecera es el de la instalación.
                $datas->each(static function ($row): void {
                    if (trim((string) ($row->nombreempresa ?? '')) === '') {
                        $row->nombreempresa = (string) config('app.empresa');
                    }
                });
                $view = \View::make('ventas.vendedor.listado', [
                    'datas' => $datas,
                    'resumen' => VendedorListadoQuery::resumen($filtros),
                    'columnasVisibles' => $columnasVisibles,
                    'etiquetasColumnas' => $etiquetas,
                    'filtros' => $filtros,
                ])->render();
                $rutaPdf = storage_path('pdf/listados/listado_vendedor.pdf');
                DompdfListadoSupport::guardarLegalLandscape($view, $rutaPdf, [
                    'titulo_corto' => 'Vendedores',
                    'dompdf' => [
                        'isFontSubsettingEnabled' => false,
                        'isJavascriptEnabled' => false,
                    ],
                ]);

                return response()->download($rutaPdf);

            case 'EXCEL':
                return app(VendedorListadoExport::class)
                    ->parametros($filtros, $columnasVisibles, $etiquetas)
                    ->download('vendedores.xlsx');

            case 'CSV':
                return app(VendedorListadoExport::class)
                    ->parametros($filtros, $columnasVisibles, $etiquetas)
                    ->download('vendedores.csv', \Maatwebsite\Excel\Excel::CSV);
        }

        return redirect()->route(self::RUTA_INDEX, VendedorListadoFiltros::paraQueryString($filtros));
    }

    public function previewWorkbench(Request $request)
    {
        can(self::PERMISO_LISTAR);

        $campos = VendedorListadoFiltros::camposOrdenables();
        $filtros = VendedorListadoFiltros::resolverDesdeRequest($request);
        $filtros['_per_page'] = ListadoDisenadorPreviewSupport::LIMITE_MUESTRA;
        $layout = VendedorListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $etiquetas = ListadoGrillaConfigSupport::etiquetasDesdeLayout($layout);
        $page = VendedorListadoQuery::lee($filtros, true);
        $orden = ListadoOrdenamientoSupport::normalizar($request->input('sort', $filtros['sort'] ?? []), $campos);
        $agrupar = ListadoAgrupacionSupport::normalizar($request->input('group', $filtros['agrupar'] ?? []), $campos);
        $filtrosCortes = $filtros;
        $filtrosCortes['agrupar'] = $agrupar;

        return response()->json(ListadoDisenadorPreviewSupport::payload(
            $layout,
            $orden,
            $agrupar,
            $page->getCollection(),
            static fn (object $row, string $key): string => VendedorListadoColumnas::valorCelda($row, $key),
            (int) $page->total(),
            $etiquetas,
            $agrupar !== [] ? VendedorListadoQuery::cortes($filtrosCortes) : ['activo' => false]
        ));
    }

    public function guardarVistaListado(Request $request)
    {
        can(self::PERMISO_LISTAR);

        $filtros = VendedorListadoFiltros::resolverDesdeRequest($request);
        $layout = VendedorListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $orden = $filtros['sort'] ?? [];
        $vista = ListadoVistaSupport::guardar(
            VendedorListadoColumnas::RECURSO,
            (int) auth()->id(),
            (string) $request->input('nombre', ''),
            [
                'modo' => $filtros['modo'],
                'qbe' => $filtros['qbe'] ?? [],
                'sort' => $orden,
                'orden' => $orden,
                'agrupar' => $filtros['agrupar'] ?? [],
            ],
            $layout,
            $request->boolean('es_default'),
            $request->boolean('compartida'),
            $request->filled('vista_id') ? (int) $request->input('vista_id') : null
        );
        if (! $vista) {
            return redirect()->route(self::RUTA_INDEX, VendedorListadoFiltros::paraQueryString($filtros))
                ->with('error', 'No se pudo guardar la vista.');
        }
        ListadoVistaMenuSupport::sincronizar($vista, $request->boolean('crear_en_menu'));
        $qs = VendedorListadoFiltros::paraQueryString($filtros);
        $qs['columnas'] = implode(',', ListadoGrillaConfigSupport::keysVisibles($layout));
        $qs['vista_id'] = $vista->id;

        return redirect()->route(self::RUTA_INDEX, $qs)->with('mensaje', 'Vista «'.$vista->nombre.'» guardada.');
    }

    public function eliminarVistaListado(int $id)
    {
        can(self::PERMISO_LISTAR);
        $ok = ListadoVistaSupport::eliminar($id, VendedorListadoColumnas::RECURSO, (int) auth()->id());

        return redirect()->route(self::RUTA_INDEX, ['vista_estandar' => 1])
            ->with($ok ? 'mensaje' : 'error', $ok ? 'Vista eliminada.' : 'No se pudo eliminar la vista.');
    }

    public function guardarColumnasListado(Request $request)
    {
        can(self::PERMISO_LISTAR);
        $layout = VendedorListadoPreferenciasUsuario::normalizarLayout($request->input('grilla'));
        $vistaId = $request->filled('vista_id') ? (int) $request->input('vista_id') : 0;
        if ($vistaId > 0 && $request->boolean('actualizar_vista')) {
            $vista = ListadoVistaSupport::findParaUsuario(
                $vistaId,
                VendedorListadoColumnas::RECURSO,
                (int) auth()->id()
            );
            if ($vista && (int) $vista->usuario_id === (int) auth()->id()) {
                $vista->columnas_json = $layout;
                $vista->save();
            }
        } else {
            VendedorListadoPreferenciasUsuario::persistirGrillaEstandar($layout);
        }
        $qs = VendedorListadoFiltros::paraQueryString(VendedorListadoFiltros::resolverDesdeRequest($request));
        $qs['columnas'] = implode(',', ListadoGrillaConfigSupport::keysVisibles($layout));
        $qs[$vistaId > 0 ? 'vista_id' : 'vista_estandar'] = $vistaId > 0 ? $vistaId : 1;

        return redirect()->route(self::RUTA_INDEX, $qs)->with('mensaje', 'Grilla actualizada.');
    }

    public function guardarEtiquetasListado(Request $request)
    {
        can(self::PERMISO_LISTAR);
        $etiquetas = $request->input('etiquetas', []);
        ListadoColumnaEtiquetaSupport::guardar(
            VendedorListadoColumnas::RECURSO,
            is_array($etiquetas) ? $etiquetas : [],
            array_keys(VendedorListadoColumnas::catalogoActivo())
        );

        return redirect()->route(
            self::RUTA_INDEX,
            VendedorListadoFiltros::paraQueryString(VendedorListadoFiltros::resolverDesdeRequest($request))
        )->with('mensaje', 'Etiquetas actualizadas.');
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function crear()
    {
        can('crear-vendedores');

        $empresa_query = $this->empresaRepository->allFiltrado();
        $aplicasobre_enum = Vendedor::$enumAplicaSobre;
        $estado_enum = Vendedor::$enumEstado;

        return view('ventas.vendedor.crear', compact('empresa_query', 'aplicasobre_enum', 'estado_enum'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function guardar(ValidacionVendedor $request)
    {
        try
        {
            DB::beginTransaction();

            $data = $request->all();
            $codigo = trim((string) ($data['codigo'] ?? ''));
            if ($codigo === '' || config('app.empresa') !== 'INTERFORMING') {
                $codigo = '';
                self::ultimoCodigo($codigo);
            }
            $data['codigo'] = $codigo;

            $vendedor = $this->vendedorRepository->create($data);
            
            $vendedor_ids = $request->input('vendedor_ids', []);
            for ($i=0; $i < count($vendedor_ids); $i++) {
                if ($vendedor_ids[$i] != '') 
                {
                    $this->vendedorasociadoRepository->create([
                                                        'vendedor_id' => $vendedor->id,
                                                        'vendedorasociado_id' => $vendedor_ids[$i]
                                                        ]);
                }
            }

            DB::commit();
        
            return redirect('ventas/vendedor')->with('mensaje', 'Vendedor creado con éxito');

        } catch (\Exception $exception) {
            DB::rollBack();
            
            return back()
                ->with('mensaje', $exception->getMessage());
        }        
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function editar($id, $remoto = null)
    {
        can('editar-vendedores');
        
        $data = $this->vendedorRepository->findOrFail($id);

        $empresa_query = $this->empresaRepository->allFiltrado();
        $aplicasobre_enum = Vendedor::$enumAplicaSobre;
        $estado_enum = Vendedor::$enumEstado;

        return view('ventas.vendedor.editar', compact('data', 'empresa_query', 'aplicasobre_enum', 'estado_enum'));
    }

    public function editarRemoto($id)
    {
        can('editar-vendedores');

        // Trae direccion remota
        $urlOrigen = request()->headers->get('referer');

        $data = $this->vendedorRepository->findOrFail($id);

        $empresa_query = $this->empresaRepository->allFiltrado();
        $aplicasobre_enum = Vendedor::$enumAplicaSobre;
        $estado_enum = Vendedor::$enumEstado;

        return view('ventas.vendedor.editar', compact('data', 'empresa_query', 'aplicasobre_enum', 'estado_enum', 'urlOrigen'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function actualizar(ValidacionVendedor $request, $id)
    {
        can('actualizar-vendedores');

        try
        {
            DB::beginTransaction();

            $vendedor = $this->vendedorRepository->update($request->all(), $id);

            // Borra las anteriores tasas
            $this->vendedorasociadoRepository->deletePorVendedor($id);

            $vendedor_ids = $request->input('vendedor_ids', []);
            for ($i=0; $i < count($vendedor_ids); $i++) {
                if ($vendedor_ids[$i] != '') 
                {
                    $this->vendedorasociadoRepository->create([
                                                        'vendedor_id' => $id,
                                                        'vendedorasociado_id' => $vendedor_ids[$i]
                                                        ]);
                }
            }

            DB::commit();
        
            return redirect('ventas/vendedor')->with('mensaje', 'Vendedor actualizado con exito');

        } catch (\Exception $exception) {
            DB::rollBack();
            
            return back()
                ->with('mensaje', $exception->getMessage());
        }        
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function eliminar(Request $request, $id)
    {
        can('borrar-vendedores');

        $vendedor = Vendedor::findOrFail($id);

        $codigo = $vendedor->codigo;

		// Elimina anita
		$Vendedor = new Vendedor();
        $Vendedor->eliminarAnita($codigo);

        if ($request->ajax()) {
            if (Vendedor::destroy($id)) {
                return response()->json(['mensaje' => 'ok']);
            } else {
                return response()->json(['mensaje' => 'ng']);
            }
        } else {
            abort(404);
        }
    }

    // Devuelve ultimo codigo de vendedor + 1 para agregar nuevos en Anita

	private function ultimoCodigo(&$codigo) {
        $apiAnita = new ApiAnita();
        $data = array( 'acc' => 'list', 
				'tabla' => 'vendedor', 
				'sistema' => 'ventas',
				'campos' => " max(vend_codigo) as codigo "
				);
        $dataAnita = json_decode($apiAnita->apiCall($data));

		if ($dataAnita[0]->codigo != '')
		{
			$numero = filter_var($dataAnita[0]->codigo, FILTER_SANITIZE_NUMBER_INT);
			$numero = $numero + 1;

			$codigo = $numero;
		}
		else
			$codigo = 1;
	}    

    public function consultaVendedor(Request $request)
    {
        if (! can('listar-vendedores', false)
            && ! can('crear-vendedores', false)
            && ! can('editar-vendedores', false)
            && ! can('actualizar-vendedores', false)
            && ! can('listar-clientes', false)
            && ! can('editar-clientes', false)
            && ! can('crear-clientes', false)
            && ! can('crear-factura', false)
            && ! can('editar-factura', false)
            && ! can('listar-factura', false)
            && ! can('generar-nota-de-credito', false)
            && ! can('listar-analisis-entregas', false)
            && ! can('listar-pedidos', false)
            && ! can('crear-pedidos', false)
            && ! can('editar-pedidos', false)
            && ! can('listar-programa-impresion', false)
            && ! can('crear-programa-impresion', false)
            && ! can('editar-programa-impresion', false)
            && ! can('actualizar-programa-impresion', false)) {
            abort(403);
        }

        return ($this->vendedorRepository->consultaVendedor($request->consulta));
	}

    public function leeUnVendedor($codigoVendedor)
    {
        return ($this->vendedorRepository->findPorCodigo($codigoVendedor));
	}   
}
