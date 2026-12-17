<?php

namespace App\Http\Controllers\Stock;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Exports\Stock\ListaprecioListadoExport;
use App\Models\Stock\Listaprecio;
use App\Models\Stock\Tiponumeracion;
use App\Http\Requests\ValidacionListaprecio;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Listado\ListadoFiltrosMemoriaSupport;
use App\Support\Listado\QueryRetornoListado;
use App\Support\Navegacion\RetornoLlamadorSupport;
use App\Support\Reportes\DompdfListadoSupport;
use App\Support\Stock\ListaprecioListadoFiltros;
use Auth;

class ListaprecioController extends Controller
{
    private const SESION_FILTROS = 'filtros_listaprecio';

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        can('listar-listaprecio');

        if (ListadoFiltrosMemoriaSupport::solicitudLimpia($request)) {
            ListadoFiltrosMemoriaSupport::olvidar(self::SESION_FILTROS);

            return redirect()->route('listaprecio');
        }

        if (! ListadoFiltrosMemoriaSupport::requestTraeFiltros($request)) {
            $guardados = ListadoFiltrosMemoriaSupport::restaurar(self::SESION_FILTROS);
            if ($guardados !== []) {
                return redirect()->route('listaprecio', $guardados);
            }
        }

        if (! Listaprecio::query()->exists()) {
            (new Listaprecio())->sincronizarConAnita();
        }

        $filtros = ListaprecioListadoFiltros::resolverDesdeRequest($request);
        $query = Listaprecio::query()->with(['tiposnumeracion:id,nombre']);
        ListaprecioListadoFiltros::aplicar($query, $filtros);
        $datas = $query->orderBy('nombre')->orderBy('codigo')->paginate(10);
        $filtrosQuery = ListaprecioListadoFiltros::paraQueryString($filtros);
        $memoria = $filtrosQuery;
        $page = (int) $request->query('page', 0);
        if ($page > 1) {
            $memoria['page'] = $page;
        }
        ListadoFiltrosMemoriaSupport::persistir(self::SESION_FILTROS, $memoria);

        $esFerli = EntornoEmpresaSupport::esFerli();

        return view('stock.listaprecio.index', compact('datas', 'filtros', 'filtrosQuery', 'esFerli'));
    }

    public function listar(Request $request, $formato = null, $busqueda = null)
    {
        can('listar-listaprecio');

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = ListaprecioListadoFiltros::resolverDesdeRequest($request, $busqueda);
        $esFerli = EntornoEmpresaSupport::esFerli();

        switch ($formato) {
            case 'PDF':
                $query = Listaprecio::query()->with(['tiposnumeracion:id,nombre']);
                ListaprecioListadoFiltros::aplicar($query, $filtros);
                $datas = $query->orderBy('nombre')->orderBy('codigo')->get();
                $html = view('stock.listaprecio.listado', compact('datas', 'esFerli'))->render();
                $ruta = storage_path('pdf/listados/listado_listaprecio.pdf');
                DompdfListadoSupport::guardarLegalLandscape($html, $ruta, [
                    'titulo_corto' => 'Listas de precio',
                ]);

                return response()->download($ruta);

            case 'EXCEL':
                return (new ListaprecioListadoExport)
                    ->parametros($filtros)
                    ->download('listaprecio.xlsx');

            case 'CSV':
                return (new ListaprecioListadoExport)
                    ->parametros($filtros)
                    ->download('listaprecio.csv', \Maatwebsite\Excel\Excel::CSV);
        }

        return redirect()->route('listaprecio', ListaprecioListadoFiltros::paraQueryString($filtros));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function crear(Request $request)
    {
        can('crear-listaprecio');
        $tiponumeracion_query = Tiponumeracion::all();
        $filtrosQuery = QueryRetornoListado::desdeRequest($request, ListaprecioListadoFiltros::class);
        $data = new Listaprecio();

        return view('stock.listaprecio.crear', compact('tiponumeracion_query', 'filtrosQuery', 'data'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function guardar(ValidacionListaprecio $request)
    {
		$listaprecio = Listaprecio::create([
			"nombre" => $request->nombre,
			"formula" => $request->formula,
			"incluyeimpuesto" => $request->incluyeimpuesto,
			"codigo" => $request->codigo,
            "desdetalle" => $this->talleOpcional($request->desdetalle),
            "hastatalle" => $this->talleOpcional($request->hastatalle),
            "tiponumeracion_id" => $request->tiponumeracion_id ?: null,
			"usuarioultcambio_id" => Auth::user()->id,
				]);

		// Graba anita
		$Listaprecio = new Listaprecio();
        $Listaprecio->guardarAnita($request, $listaprecio->id);

        return redirect()
            ->route('listaprecio', QueryRetornoListado::desdeRequest($request, ListaprecioListadoFiltros::class))
            ->with('mensaje', 'Lista de precio creada con exito');
    }


    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function editar(Request $request, $id)
    {
        $soloConsulta = QueryRetornoListado::esModalConsulta($request) || $request->query('vista') === 'consulta';
        if ($soloConsulta) {
            if (! $this->puedeConsultarListaprecio() && ! can('editar-listaprecio', false)) {
                abort(403);
            }
        } else {
            can('editar-listaprecio');
        }

        $data = Listaprecio::findOrFail($id);
        $tiponumeracion_query = Tiponumeracion::all();
        $puedeActualizar = can('actualizar-listaprecio', false);
        $urlRetorno = RetornoLlamadorSupport::desdeRequest($request);
        $filtrosQuery = $soloConsulta
            ? []
            : QueryRetornoListado::desdeRequest($request, ListaprecioListadoFiltros::class);

        return view('stock.listaprecio.editar', compact(
            'data',
            'tiponumeracion_query',
            'soloConsulta',
            'puedeActualizar',
            'urlRetorno',
            'filtrosQuery'
        ));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function actualizar(ValidacionListaprecio $request, $id)
    {
        can('actualizar-listaprecio');

        $listaprecio = Listaprecio::findOrFail($id);

		$listaprecio->nombre = $request->nombre;
		$listaprecio->formula = $request->formula;
		$listaprecio->incluyeimpuesto = $request->incluyeimpuesto;
		$listaprecio->codigo = $request->codigo;
        $listaprecio->desdetalle = $this->talleOpcional($request->desdetalle);
        $listaprecio->hastatalle = $this->talleOpcional($request->hastatalle);
        $listaprecio->tiponumeracion_id = $request->tiponumeracion_id ?: null;
		$listaprecio->usuarioultcambio_id = Auth::user()->id;

		$listaprecio->save();

		// Actualiza anita
		$Listaprecio = new Listaprecio();
        $Listaprecio->actualizarAnita($request, $id);

        if (QueryRetornoListado::esModalConsulta($request) || $request->input('vista') === 'consulta') {
            $params = [
                'id' => $id,
                'origen' => 'modal_consulta',
                'vista' => 'consulta',
            ];
            $retorno = RetornoLlamadorSupport::desdeRequest($request);
            if ($retorno !== '') {
                $params['retorno'] = $retorno;
            }

            return redirect()
                ->route('editar_listaprecio', $params)
                ->with('mensaje', 'Lista de precio actualizada con exito');
        }

        return redirect()
            ->route('listaprecio', QueryRetornoListado::desdeRequest($request, ListaprecioListadoFiltros::class))
            ->with('mensaje', 'Lista de precio actualizada con exito');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function eliminar(Request $request, $id)
    {
        can('borrar-listaprecio');

        $listaprecio = Listaprecio::findOrFail($id);

		// Elimina anita
		$Listaprecio = new Listaprecio();
        $Listaprecio->eliminarAnita($listaprecio->codigo);

        if ($request->ajax()) {
            if (Listaprecio::destroy($id)) {
                return response()->json(['mensaje' => 'ok']);
            } else {
                return response()->json(['mensaje' => 'ng']);
            }
        } else {
            abort(404);
        }
    }

    public function consultaListaprecio(Request $request)
    {
        if (! $this->puedeConsultarListaprecio()) {
            abort(403);
        }

        ini_set('max_execution_time', '300');
        ini_set('memory_limit', '512M');

        $consulta = strtoupper(trim((string) ($request->get('consulta') ?? '')));
        $query = Listaprecio::query()->select('id', 'nombre', 'codigo');
        if ($consulta !== '') {
            $query->where(function ($q) use ($consulta) {
                $q->where('id', 'LIKE', '%'.$consulta.'%')
                    ->orWhere('nombre', 'LIKE', '%'.$consulta.'%')
                    ->orWhere('codigo', 'LIKE', '%'.$consulta.'%');
            });
        }

        $data = $query->orderBy('nombre')->orderBy('codigo')->limit(200)->get();
        $puedeAbrirAbm = can('editar-listaprecio', false) || can('listar-listaprecio', false);

        $output = ['data' => ''];
        if ($data->isEmpty()) {
            $output['data'] = '<tr><td colspan="4">Sin resultados</td></tr>';
        } else {
            foreach ($data as $row) {
                $output['data'] .= '<tr>';
                $output['data'] .= '<td class="id">'.e($row->id).'</td>';
                $output['data'] .= '<td class="nombre">'.e($row->nombre).'</td>';
                $output['data'] .= '<td class="codigo">'.e($row->codigo).'</td>';
                $output['data'] .= '<td class="text-nowrap">';
                $output['data'] .= '<a class="btn btn-warning btn-sm eligeconsultalistaprecio">Elegir</a>';
                if ($puedeAbrirAbm) {
                    $paramsUrl = [
                        'id' => $row->id,
                        'origen' => 'modal_consulta',
                        'vista' => 'consulta',
                    ];
                    $retorno = RetornoLlamadorSupport::desdeReferer($request);
                    if ($retorno !== '') {
                        $paramsUrl['retorno'] = $retorno;
                    }
                    $url = route('editar_listaprecio', $paramsUrl);
                    $output['data'] .= ' <a class="btn btn-info btn-sm" href="'.e($url).'" target="_blank" rel="noopener">Consultar</a>';
                }
                $output['data'] .= '</td></tr>';
            }
        }

        return json_encode($output, JSON_UNESCAPED_UNICODE);
    }

    public function leeUnListaprecioPorCodigo(string $codigo)
    {
        if (! $this->puedeConsultarListaprecio()) {
            abort(403);
        }

        return $this->findListaprecioPorCodigo($codigo);
    }

    /**
     * Desde/hasta talle solo se cargan en Ferli. En el resto de instalaciones
     * las columnas son NOT NULL y el alta debe persistir cadena vacía.
     */
    private function talleOpcional(mixed $valor): string
    {
        $valor = trim((string) ($valor ?? ''));

        return $valor;
    }

    private function puedeConsultarListaprecio(): bool
    {
        return can('listar-listaprecio', false)
            || can('listar-clientes', false)
            || can('editar-clientes', false)
            || can('crear-clientes', false)
            || can('listar-precios', false)
            || can('crear-precios', false)
            || can('editar-precios', false)
            || can('actualizar-precios', false)
            || can('listar-articulos', false)
            || can('listar-local-venta', false)
            || can('crear-local-venta', false)
            || can('editar-local-venta', false)
            || can('actualizar-local-venta', false);
    }

    private function findListaprecioPorCodigo(string $codigo): ?Listaprecio
    {
        $codigo = trim($codigo);
        if ($codigo === '') {
            return null;
        }

        $listaprecio = Listaprecio::query()
            ->select('id', 'nombre', 'codigo')
            ->where('codigo', $codigo)
            ->first();
        if ($listaprecio) {
            return $listaprecio;
        }

        $alt = ltrim($codigo, '0');
        if ($alt !== '' && $alt !== $codigo) {
            $listaprecio = Listaprecio::query()
                ->select('id', 'nombre', 'codigo')
                ->where('codigo', $alt)
                ->first();
            if ($listaprecio) {
                return $listaprecio;
            }
        }

        if (ctype_digit($codigo)) {
            return Listaprecio::query()
                ->select('id', 'nombre', 'codigo')
                ->whereKey((int) $codigo)
                ->first();
        }

        return null;
    }
}
