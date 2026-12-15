<?php

namespace App\Http\Controllers\Stock;

use App\Support\Database\SqlDialectSupport;
use App\Exports\Stock\PrecioExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\ValidacionPrecio;
use App\Http\Requests\ValidacionPrecioActualizacionCategoria;
use App\Imports\Stock\PrecioImport;
use App\Imports\Stock\PrecioImportFerli;
use App\Support\Stock\MovimientoStockFerliSupport;
use App\Models\Configuracion\Moneda;
use App\Models\Stock\Articulo;
use App\Models\Stock\Listaprecio;
use App\Models\Stock\Precio;
use App\Models\Stock\Talle;
use App\Queries\Stock\PrecioQueryInterface;
use App\Repositories\Stock\ArticuloRepositoryInterface;
use App\Repositories\Ventas\ClienteRepositoryInterface;
use App\Services\Stock\PrecioActualizacionCategoriaService;
use App\Services\Stock\PrecioImportPreviewService;
use App\Services\Stock\PrecioService;
use App\Support\Listado\QueryRetornoListado;
use App\Support\Stock\ArticuloFerliListadoFiltros;
use App\Support\Stock\ArticuloListadoFiltros;
use App\Support\Stock\PrecioImportColumnasSupport;
use App\Support\Stock\PrecioListadoFiltros;
use App\Models\Ventas\Cliente;
use Auth;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\HeadingRowImport;

class PrecioController extends Controller
{
    protected $precioService;

    private $clienteRepository;

    private $articuloRepository;

    public function __construct(
        PrecioService $precioservice,
        ArticuloRepositoryInterface $articulorepository,
        ClienteRepositoryInterface $clienterepository,
        private PrecioQueryInterface $precioQuery,
        private PrecioActualizacionCategoriaService $precioActualizacionCategoriaService,
        private PrecioImportPreviewService $precioImportPreviewService,
    ) {
        $this->precioService = $precioservice;
        $this->articuloRepository = $articulorepository;
        $this->clienteRepository = $clienterepository;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        can('listar-precios');

        if (MovimientoStockFerliSupport::esCalzadosFerli()) {
            $this->guardarFiltrosSesionFerli($request);

            return view('stock.precio.index_ferli');
        }

        if (! Precio::query()->exists()) {
            (new Precio)->sincronizarConAnita();
        }

        $filtros = PrecioListadoFiltros::resolverDesdeRequest($request);
        $listasPrecio = $this->listasPrecioParaFiltro();
        $datas = $this->precioQuery->leePrecios($filtros, true);

        return view('stock.precio.index', [
            'datas' => $datas,
            'listasPrecio' => $listasPrecio,
            'filtros' => $filtros,
            'filtrosQuery' => PrecioListadoFiltros::paraQueryString($filtros),
            'camposFiltro' => PrecioListadoFiltros::CAMPOS,
        ]);
    }

    /**
     * DataTables server-side Ferli (L8): evita cargar ~17k precios en HTML.
     */
    public function datatableFerli(Request $request)
    {
        can('listar-precios');

        if (! MovimientoStockFerliSupport::esCalzadosFerli()) {
            abort(404);
        }

        $canEdit = can('editar-precios', false);
        $canDelete = can('borrar-precios', false);
        $csrf = csrf_token();

        $columns = [
            0 => 'precio.id',
            1 => 'articulo.sku',
            2 => 'listaprecio.nombre',
            3 => 'precio.fechavigencia',
            4 => 'moneda.nombre',
            5 => 'precio.precio',
            6 => 'precio.precioanterior',
        ];

        $base = Precio::query()
            ->leftJoin('articulo', 'precio.articulo_id', '=', 'articulo.id')
            ->leftJoin('listaprecio', 'precio.listaprecio_id', '=', 'listaprecio.id')
            ->leftJoin('moneda', 'precio.moneda_id', '=', 'moneda.id')
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('combinacion')
                    ->whereRaw('combinacion.articulo_id = precio.articulo_id');
            });

        $this->aplicarFiltrosPreciosFerli($base, session('filtrosPrecios'));

        $recordsTotal = (clone $base)->count('precio.id');

        $search = $request->input('search.value');
        if ($search !== null && $search !== '') {
            $base->where(function ($q) use ($search) {
                $q->where('articulo.sku', 'like', "%{$search}%")
                    ->orWhere('articulo.descripcion', 'like', "%{$search}%")
                    ->orWhere('listaprecio.nombre', 'like', "%{$search}%")
                    ->orWhere('moneda.nombre', 'like', "%{$search}%")
                    ->orWhere('precio.id', 'like', "%{$search}%")
                    ->orWhere('precio.precio', 'like', "%{$search}%");
            });
        }

        $recordsFiltered = (clone $base)->count('precio.id');

        $orderCol = (int) $request->input('order.0.column', 0);
        $orderDir = $request->input('order.0.dir', 'desc') === 'asc' ? 'asc' : 'desc';
        $orderBy = $columns[$orderCol] ?? 'precio.id';

        $start = max(0, (int) $request->input('start', 0));
        $length = (int) $request->input('length', 10);
        if ($length < 1 || $length > 100) {
            $length = 10;
        }

        $rows = $base
            ->select(
                'precio.id',
                'precio.fechavigencia',
                'precio.precio',
                'precio.precioanterior',
                'articulo.sku',
                'articulo.descripcion',
                'listaprecio.nombre as lista_nombre',
                'moneda.nombre as moneda_nombre'
            )
            ->orderBy($orderBy, $orderDir)
            ->skip($start)
            ->take($length)
            ->get();

        $data = [];
        foreach ($rows as $precio) {
            $acciones = '';
            if ($canEdit) {
                $urlEdit = route('editar_precio', ['id' => $precio->id]);
                $acciones .= '<a href="'.$urlEdit.'" class="btn-accion-tabla tooltipsC" title="Editar este registro">'
                    .'<i class="fa fa-edit"></i></a> ';
            }
            if ($canDelete) {
                $urlDel = route('eliminar_precio', ['id' => $precio->id]);
                $acciones .= '<form action="'.$urlDel.'" class="d-inline form-eliminar" method="POST">'
                    .'<input type="hidden" name="_token" value="'.$csrf.'">'
                    .'<input type="hidden" name="_method" value="DELETE">'
                    .'<button type="submit" class="btn-accion-tabla eliminar tooltipsC" title="Eliminar este registro">'
                    .'<i class="fa fa-times-circle text-danger"></i></button></form>';
            }

            $data[] = [
                $precio->id,
                trim(($precio->sku ?? '').' '.($precio->descripcion ?? '')),
                $precio->lista_nombre ?? '',
                $precio->fechavigencia ? date('d/m/Y', strtotime($precio->fechavigencia)) : '',
                $precio->moneda_nombre ?? '',
                number_format((float) $precio->precio, 2, '.', ''),
                number_format((float) $precio->precioanterior, 2, '.', ''),
                $acciones,
            ];
        }

        return response()->json([
            'draw' => (int) $request->input('draw', 1),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
        ]);
    }

    private function guardarFiltrosSesionFerli(Request $request)
    {
        if ($request->url() != $request->fullUrl()) {
            $url = urldecode($request->fullUrl());
            $components = parse_url($url);
            parse_str($components['query'] ?? '', $filtros);
            session(['filtrosPrecios' => $filtros]);
        }
    }

    private function aplicarFiltrosPreciosFerli($query, $filtros)
    {
        if ($filtros == '' || empty($filtros['filter_column'])) {
            return;
        }

        for ($ii = 0; $ii < count($filtros['filter_column']); $ii++) {
            if (($filtros['filter_column'][$ii]['type'] ?? '') == '') {
                continue;
            }

            if (($filtros['filter_column'][$ii]['column'] ?? '') == 'estado'
                && $filtros['filter_column'][$ii]['type'] == '=') {
                switch ($filtros['filter_column'][$ii]['value']) {
                    case 'F':
                        $query->where('articulo.nofactura', '0');
                        break;
                    case 'N':
                        $query->where('articulo.nofactura', '1');
                        break;
                }
            }
        }
    }

    public function listar(Request $request, ?string $formato = null)
    {
        can('listar-precios');

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = PrecioListadoFiltros::resolverDesdeRequest($request);

        switch ($formato) {
            case 'PDF':
                $precios = $this->precioQuery->leePrecios($filtros, false);
                $fechaReferencia = $filtros['fecha_vigencia'];
                $listasPrecio = $this->listasPrecioParaFiltro();
                $subtituloFiltros = PrecioListadoFiltros::subtituloExport($filtros, $listasPrecio);
                $view = \View::make('stock.precio.listado', compact(
                    'precios',
                    'fechaReferencia',
                    'filtros',
                    'listasPrecio',
                    'subtituloFiltros'
                ))->render();
                $path = storage_path('pdf/listados');
                if (! is_dir($path)) {
                    mkdir($path, 0775, true);
                }
                $nombre_pdf = 'listado_precios';
                $pdf = \App::make('dompdf.wrapper');
                $pdf->setPaper('legal', 'landscape');
                $pdf->loadHTML($view, 'UTF-8')->save($path.'/'.$nombre_pdf.'.pdf');

                return response()->download($path.'/'.$nombre_pdf.'.pdf');

            case 'EXCEL':
                return (new PrecioExport($this->precioQuery))
                    ->parametros($filtros, $this->listasPrecioParaFiltro())
                    ->download('precios.xlsx');

            case 'CSV':
                return (new PrecioExport($this->precioQuery))
                    ->parametros($filtros, $this->listasPrecioParaFiltro())
                    ->download('precios.csv', ExcelFormat::CSV);
        }

        if (! Precio::query()->exists()) {
            (new Precio)->sincronizarConAnita();
        }

        $listasPrecio = $this->listasPrecioParaFiltro();
        $datas = $this->precioQuery->leePrecios($filtros, true);

        return view('stock.precio.index', [
            'datas' => $datas,
            'listasPrecio' => $listasPrecio,
            'filtros' => $filtros,
            'filtrosQuery' => PrecioListadoFiltros::paraQueryString($filtros),
            'camposFiltro' => PrecioListadoFiltros::CAMPOS,
        ]);
    }

    private function listasPrecioParaFiltro()
    {
        return Listaprecio::query()
            ->orderByRaw(SqlDialectSupport::ordenCodigoAsc('codigo'))
            ->orderBy('codigo')
            ->get(['id', 'codigo', 'nombre']);
    }

    public function asignaPrecio($articulo_id, $talle_id = null, $combinacion_id = 0)
    {
        if (MovimientoStockFerliSupport::esCalzadosFerli()) {
            $fechaHoy = Carbon::now();
            $talle_id = preg_replace('([^A-Za-z0-9,])', '', (string) $talle_id);
            $array_talle = explode(',', $talle_id);
            $array_precio = [];
            $combinacion_id = (int) ($combinacion_id ?: 0);
            if ($talle_id) {
                $talle = Talle::select('nombre', 'id')->whereIn('id', $array_talle)->get();
                $precioServiceFerli = app(\App\Services\Stock\PrecioServiceFerli::class);
                foreach ($talle as $value) {
                    $precio = $precioServiceFerli->asignaPrecio($articulo_id, $combinacion_id, $value->id, $fechaHoy);
                    if (count($precio) > 0) {
                        $array_precio[] = [
                            'precio' => $precio[0]['precio'],
                            'listaprecio_id' => $precio[0]['listaprecio_id'],
                            'moneda_id' => $precio[0]['moneda_id'],
                            'incluyeimpuesto' => $precio[0]['incluyeimpuesto'],
                        ];
                    } else {
                        $array_precio[] = [
                            'precio' => 0,
                            'listaprecio_id' => 0,
                            'moneda_id' => 1,
                            'incluyeimpuesto' => \App\Support\Ventas\ListaprecioIncluyeImpuestoSupport::defaultSinLista(),
                        ];
                    }
                }
            }

            return $array_precio;
        }

        return $this->asignaPrecioPorTalle($articulo_id, $talle_id);
    }

    public function asignaPrecioPorTalle($articulo_id, $talle_id)
    {
        $fechaHoy = Carbon::now();

        $talle_id = preg_replace('([^A-Za-z0-9,])', '', $talle_id);
        $array_talle = explode(',', $talle_id);
        $array_precio = [];
        if ($talle_id) {
            $talle = Talle::select('nombre', 'id')->whereIn('id', $array_talle)->get();

            foreach ($talle as $value) {
                $precio = $this->precioService->asignaPrecio($articulo_id, $value->id, $fechaHoy);

                if (count($precio) > 0) {
                    $precio_talle = $precio[0]['precio'];
                    $listaprecio_id = $precio[0]['listaprecio_id'];
                    $moneda_id = $precio[0]['moneda_id'];
                    $incluyeimpuesto = $precio[0]['incluyeimpuesto'];
                } else {
                    $precio_talle = 0;
                    $listaprecio_id = 0;
                    $moneda_id = 1;
                    $incluyeimpuesto = \App\Support\Ventas\ListaprecioIncluyeImpuestoSupport::defaultSinLista();
                }

                $array_precio[] = [
                    'precio' => $precio_talle,
                    'listaprecio_id' => $listaprecio_id,
                    'moneda_id' => $moneda_id,
                    'incluyeimpuesto' => $incluyeimpuesto,
                ];
            }
        }

        return $array_precio;
    }

    public function asignaPrecioPorCliente($articulo_id, $codigocliente)
    {
        $fechaHoy = Carbon::now();

        // Pedido/remito mandan código Anita; mostrador a veces mandaba el id ERP.
        // Código primero: un código numérico no debe resolverse como id.
        $cliente = $this->resolverClienteParaAsignarPrecio($codigocliente);

        $listaprecio_id = config('precio.listaprecio_default_id');

        // Asigna la lista del cliente, o deja lista precio default
        if ($cliente) {
            if ($cliente->listaprecio_id != null) {
                $listaprecio = Listaprecio::find($cliente->listaprecio_id);

                if ($listaprecio) {
                    $listaprecio_id = $cliente->listaprecio_id;
                }
            }
        }

        $precio = $this->precioService->asignaPrecioPorLista($articulo_id, $listaprecio_id, $fechaHoy);

        if (count($precio) === 0) {
            $listaFallback = \App\Support\Ventas\ArticuloListaprecioLineaVentasSupport::resolverFallback(
                (int) $articulo_id,
                $cliente ? (int) $cliente->id : null,
                $fechaHoy->toDateString(),
            );
            if ($listaFallback > 0 && $listaFallback !== (int) $listaprecio_id) {
                $listaprecio_id = $listaFallback;
                $precio = $this->precioService->asignaPrecioPorLista($articulo_id, $listaprecio_id, $fechaHoy);
            }
        }

        if (count($precio) > 0) {
            $vigente = end($precio);
            $precio_talle = $vigente['precio'];
            $listaprecio_id = $vigente['listaprecio_id'];
            $moneda_id = $vigente['moneda_id'];
            $incluyeimpuesto = $vigente['incluyeimpuesto'];
        } else {
            $precio_talle = 0;
            $listaprecio_id = \App\Support\Ventas\ArticuloListaprecioLineaVentasSupport::listaprecioIdValido($listaprecio_id)
                ? (int) $listaprecio_id
                : 0;
            $moneda_id = 1;
            $incluyeimpuesto = \App\Support\Ventas\ListaprecioIncluyeImpuestoSupport::flagParaLista(
                $listaprecio_id > 0 ? $listaprecio_id : null
            );
        }

        $array_precio[] = [
            'precio' => $precio_talle,
            'listaprecio_id' => $listaprecio_id,
            'moneda_id' => $moneda_id,
            'incluyeimpuesto' => $incluyeimpuesto,
        ];

        return $array_precio;
    }

    /**
     * Resuelve el cliente para tomar su lista: código Anita primero, id ERP si no hay código.
     */
    private function resolverClienteParaAsignarPrecio($codigoOId): ?Cliente
    {
        $raw = trim((string) $codigoOId);
        if ($raw === '') {
            return null;
        }

        $cliente = Cliente::query()->where('codigo', $raw)->first();
        if ($cliente) {
            return $cliente;
        }

        if (ctype_digit($raw)) {
            return Cliente::query()->find((int) $raw);
        }

        return null;
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function crear(Request $request)
    {
        can('crear-precios');
        $listaprecio_query = Listaprecio::all();
        $moneda_query = Moneda::all();

        $esEdicion = false;
        $retornoArticuloPrecios = $this->resolverRetornoArticuloPrecios($request);

        $precio = new Precio();
        $articuloId = (int) $request->query('articulo_id', 0);
        if ($articuloId <= 0 && $retornoArticuloPrecios !== null) {
            $articuloId = $retornoArticuloPrecios['articulo_id'];
        }
        if ($articuloId > 0) {
            $articulo = Articulo::query()
                ->select('id', 'sku', 'descripcion', 'detalle')
                ->find($articuloId);
            if ($articulo) {
                $precio->articulo_id = $articulo->id;
                $precio->setRelation('articulos', $articulo);
            }
        }

        $listaprecioId = (int) $request->query('listaprecio_id', 0);
        if ($listaprecioId > 0) {
            $listaprecio = Listaprecio::find($listaprecioId);
            if ($listaprecio) {
                $precio->listaprecio_id = $listaprecio->id;
                $precio->setRelation('listaprecios', $listaprecio);
            }
        }

        return view('stock.precio.crear', compact(
            'listaprecio_query',
            'moneda_query',
            'esEdicion',
            'retornoArticuloPrecios',
            'precio'
        ));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function guardar(ValidacionPrecio $request)
    {
        try {
            $precio = $this->precioService->crearDesdeFormulario($request);
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withInput()->with('mensaje', $e->getMessage());
        }

        // Lee nuevo precio con relaciones para interface Anita
        $precio = Precio::where('id', $precio->id)->with('articulos:id,descripcion,sku')->with('listaprecios')->with('monedas')->with('usuarios')->first();

        // Graba anita
        // $Precio = new Precio();
        // $Precio->guardarAnita($precio);

        return $this->redirectDespuesDeGuardarPrecio($request, 'Precio creado con exito');
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function editar(Request $request, $id)
    {
        can('editar-precios');

        $precio = Precio::where('id', $id)->with('articulos:id,descripcion,detalle,sku')->with('listaprecios')->with('monedas')->with('usuarios')->first();
        $listaprecio_query = Listaprecio::all();
        $moneda_query = Moneda::all();

        $esEdicion = true;
        $retornoArticuloPrecios = $this->resolverRetornoArticuloPrecios($request);

        return view('stock.precio.editar', compact('precio', 'listaprecio_query', 'moneda_query', 'esEdicion', 'retornoArticuloPrecios'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function actualizar(ValidacionPrecio $request, $id)
    {
        can('actualizar-precios');

        try {
            $resultado = $this->precioService->actualizarDesdeFormulario($request, (int) $id);
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withInput()->with('mensaje', $e->getMessage());
        }
        $precio = $resultado['precio'];

        // Lee precio con relaciones para interface Anita
        $precio = Precio::where('id', $precio->id)->with('articulos:id,descripcion,detalle,sku')->with('listaprecios')->with('monedas')->with('usuarios')->first();

        // Actualiza anita
        // $Precio = new Precio();
        // $Precio->actualizarAnita($precio);

        $mensaje = $resultado['creado_nueva_vigencia']
            ? 'Se registró una nueva vigencia de precio; el registro anterior se conservó en el historial.'
            : 'Precio actualizado con exito';

        return $this->redirectDespuesDeGuardarPrecio($request, $mensaje);
    }

    /**
     * Historial de precios de venta del artículo en todas las listas donde figura (JSON).
     */
    public function consultaPreciosArticulo(Request $request)
    {
        if (! can('listar-precios', false) && ! can('listar-articulos', false)) {
            return response()->json(['message' => 'No tiene permisos para esta consulta.'], 403);
        }

        $articuloId = (int) $request->query('articulo_id', 0);
        if ($articuloId <= 0) {
            return response()->json(['message' => 'Indique un artículo válido.'], 422);
        }

        $articulo = Articulo::query()->select('id', 'sku', 'descripcion')->find($articuloId);
        if (! $articulo) {
            return response()->json(['message' => 'Artículo no encontrado.'], 404);
        }

        $fechaRef = $request->query('fecha_referencia');
        if (! is_string($fechaRef) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaRef)) {
            $fechaRef = Carbon::today()->format('Y-m-d');
        }

        $listaprecioId = (int) $request->query('listaprecio_id', 0);
        $listaprecioId = $listaprecioId > 0 ? $listaprecioId : null;

        $data = $this->precioQuery->leeHistorialPreciosArticulo($articuloId, $fechaRef, $listaprecioId);

        $puedeEditar = can('editar-precios', false);
        foreach ($data['filas'] as &$fila) {
            $fila['puede_editar'] = $puedeEditar;
            if ($puedeEditar) {
                $fila['editar_url'] = route('editar_precio', ['id' => $fila['id']]);
            }
        }
        unset($fila);

        $data['puede_crear'] = can('crear-precios', false);
        if ($data['puede_crear']) {
            $data['crear_url'] = route('crear_precio');
        }

        return response()->json($data);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function eliminar(Request $request, $id)
    {
        can('borrar-precios');

        $precio = Precio::where('id', $id)->with('articulos:id,descripcion,detalle,sku')->with('listaprecios')->with('monedas')->with('usuarios')->first();

        // Elimina anita
        // $Precio = new Precio();
        // $Precio->eliminarAnita($precio->articulos->sku, $precio->listaprecios->codigo);

        if ($request->ajax()) {
            if (Precio::destroy($id)) {
                return response()->json(['mensaje' => 'ok']);
            } else {
                return response()->json(['mensaje' => 'ng']);
            }
        } else {
            abort(404);
        }
    }

    public function crearImportacion()
    {
        can('crear-precios');

        $listaprecio_query = Listaprecio::all();
        $moneda_query = Moneda::all();

        if (MovimientoStockFerliSupport::esCalzadosFerli()) {
            return view('stock.precio.crearimportacion_ferli', compact('listaprecio_query', 'moneda_query'));
        }

        return view('stock.precio.crearimportacion', compact('listaprecio_query', 'moneda_query'));
    }

    public function previewImportacion(Request $request)
    {
        can('crear-precios');

        $formato = (string) $request->input('formato', PrecioImportColumnasSupport::FORMATO_SIMPLE);

        $request->validate([
            'file' => 'required|file|mimetypes:application/vnd.ms-office,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel',
            'formato' => 'required|in:'.PrecioImportColumnasSupport::FORMATO_SIMPLE.','.PrecioImportColumnasSupport::FORMATO_LISTAS,
            'listaprecio_id' => 'nullable|integer|exists:listaprecio,id',
            'col_sku' => 'nullable|string|max:100',
            'col_descripcion' => 'nullable|string|max:100',
            'col_precio' => 'nullable|string|max:100',
            'fila_encabezado' => 'nullable|integer|min:1|max:50',
            'hoja_indice' => 'nullable|integer|min:1|max:50',
        ]);

        $preview = $this->precioImportPreviewService->previsualizar(
            $request->file('file'),
            $formato,
            $formato === PrecioImportColumnasSupport::FORMATO_SIMPLE ? (int) $request->input('listaprecio_id', 0) : null,
            $request->input('col_sku'),
            $request->input('col_descripcion'),
            $request->input('col_precio'),
            $request->filled('fila_encabezado') ? (int) $request->input('fila_encabezado') : null,
            $request->filled('hoja_indice') ? (int) $request->input('hoja_indice') : null
        );

        return response()->json($preview);
    }

    public function importar(Request $request)
    {
        if (MovimientoStockFerliSupport::esCalzadosFerli()) {
            return $this->importarFerli($request);
        }

        $formato = (string) $request->input('formato', PrecioImportColumnasSupport::FORMATO_SIMPLE);

        $this->validate($request, [
            'file' => 'required|mimetypes:'.
                'application/vnd.ms-office,'.
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,'.
                'application/vnd.ms-excel',
            'fechavigencia' => 'required|string',
            'moneda_id' => 'required|integer|exists:moneda,id',
            'formato' => 'required|in:'.PrecioImportColumnasSupport::FORMATO_SIMPLE.','.PrecioImportColumnasSupport::FORMATO_LISTAS,
            'listaprecio_id' => 'required_if:formato,'.PrecioImportColumnasSupport::FORMATO_SIMPLE.'|nullable|integer|exists:listaprecio,id',
            'col_sku' => 'required_if:formato,'.PrecioImportColumnasSupport::FORMATO_SIMPLE.'|nullable|string|max:100',
            'col_descripcion' => 'nullable|string|max:100',
            'col_precio' => 'required_if:formato,'.PrecioImportColumnasSupport::FORMATO_SIMPLE.'|nullable|string|max:100',
            'fila_encabezado' => 'nullable|integer|min:1|max:50',
            'hoja_indice' => 'nullable|integer|min:1|max:50',
        ]);

        $nombresHojas = PrecioImportColumnasSupport::listarNombresHojas($request->file('file'));
        $hojaIndice0 = PrecioImportColumnasSupport::indiceHojaDesdeRequest(
            $request->filled('hoja_indice') ? (int) $request->input('hoja_indice') : null,
            count($nombresHojas)
        );

        $filaEncabezado = PrecioImportColumnasSupport::detectarFilaEncabezado(
            $request->file('file'),
            $request->filled('fila_encabezado') ? (int) $request->input('fila_encabezado') : null,
            $hojaIndice0
        );

        $headings = null;
        if ($formato === PrecioImportColumnasSupport::FORMATO_LISTAS) {
            $headingsPorHoja = (new HeadingRowImport($filaEncabezado))->toArray($request->file('file'));
            $headings = $headingsPorHoja[$hojaIndice0] ?? null;
        }

        try {
            set_time_limit(0);

            DB::beginTransaction();

            $import = new PrecioImport(
                (string) $request->input('fechavigencia'),
                (int) $request->input('moneda_id'),
                $headings,
                $formato,
                $formato === PrecioImportColumnasSupport::FORMATO_SIMPLE ? (int) $request->input('listaprecio_id') : null,
                $request->input('col_sku'),
                $request->input('col_descripcion'),
                $request->input('col_precio'),
                $filaEncabezado,
                $hojaIndice0,
            );

            Excel::import($import, $request->file('file'));
            DB::commit();

            $listaprecioNombre = null;
            $listaprecioId = $formato === PrecioImportColumnasSupport::FORMATO_SIMPLE
                ? (int) $request->input('listaprecio_id')
                : null;
            if ($listaprecioId > 0) {
                $listaprecioNombre = Listaprecio::query()->whereKey($listaprecioId)->value('nombre');
            }

            $fechavigencia = (string) $request->input('fechavigencia');
            try {
                $fechavigenciaFmt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechavigencia)
                    ? Carbon::createFromFormat('Y-m-d', $fechavigencia)->format('d/m/Y')
                    : Carbon::createFromFormat('d-m-Y', $fechavigencia)->format('d/m/Y');
            } catch (\Throwable $e) {
                $fechavigenciaFmt = $fechavigencia;
            }

            $resultado = array_merge($import->resumen(), [
                'fila_encabezado' => $import->filaEncabezadoUsada(),
                'hoja_indice' => $hojaIndice0 + 1,
                'hoja_nombre' => $nombresHojas[$hojaIndice0] ?? null,
                'fechavigencia' => $fechavigenciaFmt,
                'listaprecio_id' => $listaprecioId,
                'listaprecio_nombre' => $listaprecioNombre,
            ]);

            return back()
                ->withInput()
                ->with('precio_import_resultado', $resultado);
        } catch (\Exception $exception) {
            DB::rollBack();

            return back()
                ->withInput()
                ->with('mensaje-error', $exception->getMessage());
        }
    }

    private function importarFerli(Request $request)
    {
        ini_set('memory_limit', '512M');
        ini_set('max_execution_time', '0');

        $this->validate($request, [
            'file' => 'required|mimetypes:'.
                'application/vnd.ms-office,'.
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,'.
                'application/vnd.ms-excel',
            'fechavigencia' => 'required|string',
            'moneda_id' => 'required|integer|exists:moneda,id',
        ]);

        $headings = (new HeadingRowImport(1))->toArray($request->file('file'));

        try {
            set_time_limit(0);

            DB::beginTransaction();
            Excel::import(new PrecioImportFerli(
                $request->input('fechavigencia'),
                (int) $request->input('moneda_id'),
                $headings
            ), $request->file('file'));
            DB::commit();

            return back()->with('mensaje', 'Precios importados correctamente');
        } catch (\Exception $exception) {
            DB::rollBack();

            return back()->with('mensaje', $exception->getMessage());
        }
    }

    public function limpiafiltro(Request $request)
    {
        session()->forget('filtrosPrecios');

        return json_encode(['ok']);
    }

    public function actualizarPorCategoria(Request $request)
    {
        can('actualizar-precios');

        $params = ['abrir_ajuste_precios' => 1];
        if ($request->filled('fecha_referencia')) {
            $params['fecha_vigencia'] = Carbon::parse($request->fecha_referencia)->format('Y-m-d');
        }
        if ($request->filled('listaprecio_id')) {
            $params['listaprecio_id'] = (int) $request->listaprecio_id;
        }

        return redirect()->route('precio', $params);
    }

    public function previewActualizacionCategoria(ValidacionPrecioActualizacionCategoria $request)
    {
        can('actualizar-precios');
        set_time_limit(0);

        try {
            $preview = $this->precioActualizacionCategoriaService->previsualizar(
                $this->seleccionAjustePrecio($request),
                $this->listasAjustePrecio($request),
                $request->fecha_referencia,
                $request->nueva_fechavigencia,
                (float) $request->porcentaje
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($preview);
    }

    public function aplicarActualizacionCategoria(ValidacionPrecioActualizacionCategoria $request)
    {
        can('actualizar-precios');
        set_time_limit(0);

        $listas = $this->listasAjustePrecio($request);

        try {
            $resultado = $this->precioActualizacionCategoriaService->aplicar(
                $this->seleccionAjustePrecio($request),
                $listas,
                $request->fecha_referencia,
                $request->nueva_fechavigencia,
                (float) $request->porcentaje
            );
        } catch (\InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->with('mensaje', $e->getMessage());
        }

        $mensaje = 'Se registraron '.$resultado['creados'].' nuevos precios con la vigencia indicada.';
        if ($resultado['omitidos'] > 0) {
            $mensaje .= ' Se omitieron '.$resultado['omitidos'].' registros (sin cambio, precio inválido o vigencia ya existente).';
        }

        $url = route('precio', array_filter([
            'fecha_vigencia' => $request->nueva_fechavigencia,
            'listaprecio_id' => $this->listaprecioIdRedireccion($listas),
        ], fn ($valor) => $valor !== null && $valor !== ''));

        if ($request->expectsJson()) {
            session()->flash('mensaje', $mensaje);

            return response()->json(['redirect' => $url, 'mensaje' => $mensaje]);
        }

        return redirect()->to($url)->with('mensaje', $mensaje);
    }

    /**
     * @return array{desde_id:?int,hasta_id:?int}
     */
    private function listasAjustePrecio(Request $request): array
    {
        $desde = (int) $request->input('listaprecio_desde_id');
        $hasta = (int) $request->input('listaprecio_hasta_id');

        return [
            'desde_id' => $desde > 0 ? $desde : null,
            'hasta_id' => $hasta > 0 ? $hasta : null,
        ];
    }

    /**
     * Una sola lista vuelve al filtro del listado. Un rango no, porque el listado filtra una lista.
     *
     * @param  array{desde_id:?int,hasta_id:?int}  $listas
     */
    private function listaprecioIdRedireccion(array $listas): ?int
    {
        $desde = $listas['desde_id'];
        $hasta = $listas['hasta_id'];
        if ($desde !== null && $hasta !== null && $desde !== $hasta) {
            return null;
        }

        return $desde ?? $hasta;
    }

    /**
     * @return array{alcance:string,criterio:string,desde_id:?int,hasta_id:?int,ids:array<int,int>}
     */
    private function seleccionAjustePrecio(Request $request): array
    {
        $alcance = (string) $request->input('alcance');
        $criterio = (string) $request->input('criterio');

        if ($criterio === 'lista') {
            $key = $alcance === 'articulo' ? 'articulo_ids' : 'categoria_ids';
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) $request->input($key, [])))));

            return [
                'alcance' => $alcance,
                'criterio' => 'lista',
                'desde_id' => null,
                'hasta_id' => null,
                'ids' => $ids,
            ];
        }

        $desdeKey = $alcance === 'articulo' ? 'articulo_desde_id' : 'categoria_desde_id';
        $hastaKey = $alcance === 'articulo' ? 'articulo_hasta_id' : 'categoria_hasta_id';
        $desde = (int) $request->input($desdeKey);
        $hasta = (int) $request->input($hastaKey);

        return [
            'alcance' => $alcance,
            'criterio' => 'rango',
            'desde_id' => $desde > 0 ? $desde : null,
            'hasta_id' => $hasta > 0 ? $hasta : null,
            'ids' => [],
        ];
    }

    /**
     * @return array{articulo_id:int,origen:string,fecha_referencia:string,filtros_query:array<string,string|int>,listado_qs:string,url_volver:string}|null
     */
    private function resolverRetornoArticuloPrecios(Request $request): ?array
    {
        $articuloId = (int) $request->input('retorno_articulo_id', $request->query('retorno_articulo_id', 0));
        $origen = (string) $request->input('retorno_origen', $request->query('retorno_origen', ''));

        if ($articuloId <= 0 || ! in_array($origen, ['index', 'editar'], true)) {
            return null;
        }

        $fecha = (string) $request->input('retorno_fecha_referencia', $request->query('retorno_fecha_referencia', ''));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            $fecha = Carbon::today()->format('Y-m-d');
        }

        $filtrosQuery = $this->parseRetornoListadoQsArticulo(
            (string) $request->input('retorno_listado_qs', $request->query('retorno_listado_qs', ''))
        );
        $listadoQs = $filtrosQuery !== [] ? http_build_query($filtrosQuery) : '';

        $retorno = [
            'articulo_id' => $articuloId,
            'origen' => $origen,
            'fecha_referencia' => $fecha,
            'filtros_query' => $filtrosQuery,
            'listado_qs' => $listadoQs,
            'url_volver' => '',
        ];
        $retorno['url_volver'] = $this->urlRetornoConsultaPreciosArticulo($retorno);

        return $retorno;
    }

    /**
     * @return array<string, string|int>
     */
    private function parseRetornoListadoQsArticulo(string $qs): array
    {
        $qs = trim($qs);
        if ($qs === '') {
            return [];
        }
        if (strlen($qs) > 2500) {
            $qs = substr($qs, 0, 2500);
        }

        parse_str($qs, $parsed);
        if (! is_array($parsed) || $parsed === []) {
            return [];
        }

        $fake = Request::create('/', 'GET', $parsed);

        $filtrosClass = MovimientoStockFerliSupport::esCalzadosFerli()
            ? ArticuloFerliListadoFiltros::class
            : ArticuloListadoFiltros::class;

        return QueryRetornoListado::desdeRequest($fake, $filtrosClass);
    }

    /**
     * @param  array{articulo_id:int,origen:string,fecha_referencia:string,filtros_query?:array<string,string|int>}  $retorno
     */
    private function urlRetornoConsultaPreciosArticulo(array $retorno): string
    {
        $params = array_merge($retorno['filtros_query'] ?? [], [
            'abrir_consulta_precios' => 1,
            'articulo_id' => $retorno['articulo_id'],
            'fecha_referencia' => $retorno['fecha_referencia'],
        ]);

        if ($retorno['origen'] === 'editar') {
            $url = route('editar_articulo', ['id' => $retorno['articulo_id']]);
        } elseif (MovimientoStockFerliSupport::esCalzadosFerli()) {
            $url = route('products.index');
        } else {
            $url = route('articulo');
        }

        return $url.'?'.http_build_query($params);
    }

    private function redirectDespuesDeGuardarPrecio(Request $request, string $mensaje)
    {
        $retorno = $this->resolverRetornoArticuloPrecios($request);
        if ($retorno === null) {
            return redirect('stock/precio')->with('mensaje', $mensaje);
        }

        return redirect($retorno['url_volver'])->with('mensaje', $mensaje);
    }
}
