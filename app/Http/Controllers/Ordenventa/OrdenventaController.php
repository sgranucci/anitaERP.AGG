<?php

namespace App\Http\Controllers\Ordenventa;

use App\Http\Controllers\Controller;
use App\Http\Requests\ValidacionOrdenventa;
use App\Repositories\Ordenventa\OrdenventaRepositoryInterface;
use App\Repositories\Ordenventa\Concepto_OrdenventaRepositoryInterface;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Repositories\Configuracion\PaisRepositoryInterface;
use App\Repositories\Configuracion\LocalidadRepositoryInterface;
use App\Repositories\Configuracion\ProvinciaRepositoryInterface;
use App\Repositories\Configuracion\MonedaRepositoryInterface;
use App\Repositories\Configuracion\Arbolaprobacion_MovimientoRepositoryInterface;
use App\Repositories\Configuracion\Actividad_ArcaRepositoryInterface;
use App\Repositories\Contable\CentrocostoRepositoryInterface;
use App\Repositories\Ventas\FormapagoRepositoryInterface;
use App\Repositories\Ventas\PuntoventaRepositoryInterface;
use App\Repositories\Ventas\TipotransaccionRepositoryInterface;
use App\Repositories\Ventas\IncotermRepositoryInterface;
use App\Services\Ordenventa\OrdenventaService;
use App\Services\Ventas\FacturacionService;
use App\Services\Configuracion\ArbolaprobacionService;
use App\Models\Ordenventa\Ordenventa_Estado;
use App\Models\Ordenventa\Ordenventa;
use App\Queries\Ordenventa\OrdenventaQueryInterface;
use App\Exports\Ordenventa\OrdenventaExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Hash;
use Carbon\Carbon;
use DB;
use Exception;

class OrdenventaController extends Controller
{
    private $empresaRepository;
    private $centrocostoRepository;
    private $ordenventaRepository;
    private $concepto_ordenventaRepository;
    private $localidadRepository;
    private $provinciaRepository;
    private $paisRepository;
    private $monedaRepository;
    private $formapagoRepository;
    private $ordenventaQuery;
    private $ordenventaService;
    private $arbolaprobacionService;
    private $arbolaprobacion_movimientoRepository;
    private $puntoventaRepository;
	private $tipotransaccionRepository;
	private $incotermRepository;
    private $actividad_arcaRepository;

	public function __construct(OrdenventaRepositoryInterface $ordenventarepository,
                                Concepto_OrdenventaRepositoryInterface $concepto_ordenventarepository,
                                EmpresaRepositoryInterface $empresarepository,
                                CentrocostoRepositoryInterface $centrocostorepository,
                                LocalidadRepositoryInterface $localidadrepository,
                                ProvinciaRepositoryInterface $provinciarepository,
                                PaisRepositoryInterface $paisrepository,
                                FormapagoRepositoryInterface $formapagorepository,
                                MonedaRepositoryInterface $monedarepository,
                                OrdenventaService $ordenventaservice,
                                ArbolaprobacionService $arbolaprobacionservice,
                                OrdenventaQueryInterface $ordenventaquery,
                                PuntoventaRepositoryInterface $puntoventarepository,
							    TipotransaccionRepositoryInterface $tipotransaccionrepository,
								IncotermRepositoryInterface $incotermrepository,
                                Arbolaprobacion_MovimientoRepositoryInterface $arbolaprobacion_movimientorepository,
                                Actividad_ArcaRepositoryInterface $actividad_arcarepository
                                )
    {
        $this->ordenventaRepository = $ordenventarepository;
        $this->concepto_ordenventaRepository = $concepto_ordenventarepository;
        $this->empresaRepository = $empresarepository;
        $this->centrocostoRepository = $centrocostorepository;
        $this->localidadRepository = $localidadrepository;
        $this->provinciaRepository = $provinciarepository;
        $this->paisRepository = $paisrepository;
        $this->formapagoRepository = $formapagorepository;
        $this->monedaRepository = $monedarepository;
        $this->ordenventaService = $ordenventaservice;
        $this->arbolaprobacionService = $arbolaprobacionservice;
        $this->ordenventaQuery = $ordenventaquery;
		$this->puntoventaRepository = $puntoventarepository;
		$this->tipotransaccionRepository = $tipotransaccionrepository;
		$this->incotermRepository = $incotermrepository;        
        $this->arbolaprobacion_movimientoRepository = $arbolaprobacion_movimientorepository;
        $this->actividad_arcaRepository = $actividad_arcarepository;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        can('listar-orden-de-venta');
		
        $busqueda = $request->busqueda;

        $ordenventa = $this->ordenventaQuery->leeOrdenventa($busqueda, true);
        $estado_enum = Ordenventa_Estado::$enumEstado;
        $tratamiento_enum = Ordenventa::$enumTratamiento;
        $datas = ['ordenventa' => $ordenventa, 'busqueda' => $busqueda, 
                    'estado_enum' => $estado_enum, 'tratamiento_enum' => $tratamiento_enum];

        return view('ordenventa.ordenventa.index', $datas);
    }

    public function listar(Request $request, $formato = null, $busqueda = null)
    {
        can('listar-orden-de-venta'); 

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        switch($formato)
        {
        case 'PDF':
            $ordenventa = $this->ordenventaQuery->leeOrdenventa($busqueda, false);

            $view =  \View::make('ordenventa.ordenventa.listado', compact('ordenventa'))
                        ->render();
            $path = storage_path('pdf/listados');
            $nombre_pdf = 'listado_ordenventa';

            $pdf = \App::make('dompdf.wrapper');
            $pdf->setPaper('legal','landscape');
            $pdf->loadHTML($view)->save($path.'/'.$nombre_pdf.'.pdf');

            return response()->download($path.'/'.$nombre_pdf.'.pdf');
            break;

        case 'EXCEL':
            return (new OrdenventaExport($this->ordenventaQuery))
                        ->parametros($busqueda)
                        ->download('ordenventa.xlsx');
            break;

        case 'CSV':
            return (new OrdenventaExport($this->ordenventaQuery))
                        ->parametros($busqueda, true)
                        ->download('ordenventa.csv', \Maatwebsite\Excel\Excel::CSV);
            break;            
        }   

        $datas = ['ordenventa' => $ordenventa, 'busqueda' => $busqueda];

		return view('ordenventa.ordenventa.index', $datas);       
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function crear()
    {
        can('ingresar-orden-de-venta');

        $empresa_query = $this->empresaRepository->allFiltrado();
        $centrocosto_query = $this->centrocostoRepository->all();
        $pais_query = $this->paisRepository->all();
        $localidad_query = $this->localidadRepository->all();
        $provincia_query = $this->provinciaRepository->all();
        $formapago_query = $this->formapagoRepository->all();
        $moneda_query = $this->monedaRepository->all();
        $estado_enum = Ordenventa_Estado::$enumEstado;
        $tratamiento_enum = Ordenventa::$enumTratamiento;
        $incoterm_query = $this->incotermRepository->all();
        $tipotransaccion_query = $this->tipotransaccionRepository->all(['V','C'], ['A']);
        $puntoventa_query = $this->puntoventaRepository->all('A');
        $puntoventa_facturacion = config('ordenventa.PUNTOSDEVENTA_FACTURACION');
        $actividad_arca_query = $this->actividad_arcaRepository->all();
        $concepto_ordenventa_query = $this->concepto_ordenventaRepository->all();

        return view('ordenventa.ordenventa.crear', compact('empresa_query', 'centrocosto_query', 'concepto_ordenventa_query',
                                                            'pais_query', 'provincia_query', 'localidad_query', 'formapago_query',
                                                            'moneda_query', 'estado_enum', 'tratamiento_enum', 
                                                            'tipotransaccion_query', 'puntoventa_query', 'incoterm_query',
                                                            'puntoventa_facturacion', 'actividad_arca_query'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function guardar(ValidacionOrdenventa $request)
    {
        $ordenventa = $this->ordenventaService->guardaOrdenventa($request);

        if ($ordenventa['mensaje'] == 'ok') {
            return redirect('ordenventa/ordenventa')->with('mensaje', 'Orden de venta creada con éxito');
        }

        return redirect()->back()
            ->withInput()
            ->with('mensaje-error', $ordenventa['errores'] ?? 'No se pudo crear la orden de venta.');
	}

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function editar($id)
    {
        can('editar-orden-de-venta');

		$data = $this->ordenventaRepository->find($id);
        $empresa_query = $this->empresaRepository->allFiltrado();
        $centrocosto_query = $this->centrocostoRepository->all();
        $pais_query = $this->paisRepository->all();
        $moneda_query = $this->monedaRepository->all();
        $localidad_query = $this->localidadRepository->all();
        $provincia_query = $this->provinciaRepository->all();
        $formapago_query = $this->formapagoRepository->all();
        $estado_enum = Ordenventa_Estado::$enumEstado;
        $tratamiento_enum = Ordenventa::$enumTratamiento;
		$incoterm_query = $this->incotermRepository->all();
        $tipotransaccion_query = $this->tipotransaccionRepository->all(['V','C'], ['A']);
        $puntoventa_query = $this->puntoventaRepository->all('A');
        $puntoventa_facturacion = config('ordenventa.PUNTOSDEVENTA_FACTURACION');
        $actividad_arca_query = $this->actividad_arcaRepository->all();
        $concepto_ordenventa_query = $this->concepto_ordenventaRepository->all();
//dd($data);
        return view('ordenventa.ordenventa.editar', compact('data', 'empresa_query', 'centrocosto_query', 'concepto_ordenventa_query',
                                                            'pais_query', 'provincia_query', 'localidad_query', 'formapago_query',
                                                            'moneda_query','estado_enum', 'tratamiento_enum',
                                                            'incoterm_query', 'tipotransaccion_query', 'puntoventa_query',
                                                            'puntoventa_facturacion', 'actividad_arca_query'));
    }

    /**
     * Updote the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function actualizar(ValidacionOrdenventa $request, $id)
    {
        can('actualizar-orden-de-venta');

        $estadoAntes = optional($this->ordenventaRepository->find($id))->estado;
        $ordenventa = $this->ordenventaService->actualizaOrdenventa($request, $id);

        if ($ordenventa['mensaje'] == 'ok') {
            $mensaje = 'Orden de venta actualizada con éxito';
            if ($estadoAntes === 'RECHAZADA') {
                $mensaje .= '. El estado sigue en RECHAZADA: para volver a enviar al circuito use «Reenviar al árbol de aprobación» en la edición de la OV.';
            }

            return redirect('ordenventa/ordenventa')->with('mensaje', $mensaje);
        }

        return redirect()->back()
            ->withInput()
            ->with('mensaje-error', $ordenventa['errores'] ?? 'No se pudo actualizar la orden de venta.');
    }

    public function reenviarArbolAprobacion($id)
    {
        can('actualizar-orden-de-venta');

        $resultado = $this->ordenventaService->reenviarAlArbolAprobacion((int) $id);

        if ($resultado['mensaje'] === 'ok') {
            return redirect()->route('edita_ordenventa', ['id' => $id])
                ->with('mensaje', 'La orden de venta se envió nuevamente al árbol de aprobación.');
        }

        return redirect()->route('edita_ordenventa', ['id' => $id])
            ->with('mensaje-error', $resultado['errores'] ?? 'No se pudo reenviar la orden al árbol de aprobación.');
    }

    /**
     * Aviso previo: bloquea generar OV si no hay árbol/nivel aplicable.
     */
    public function avisoArbolGrabacion(Request $request)
    {
        if (! can('ingresar-orden-de-venta', false) && ! can('editar-orden-de-venta', false) && ! can('actualizar-orden-de-venta', false)) {
            return response()->json(['aviso' => 'No tiene permisos para esta consulta.'], 403);
        }

        $estado = (string) $request->query('estado', 'SOLICITADA');
        if ($estado !== '' && $estado !== 'SOLICITADA') {
            return response()->json(['aviso' => null]);
        }

        $aviso = $this->arbolaprobacionService->avisoGrabacionOrdenventaAjax([
            'ordenventa_id' => (int) $request->query('ordenventa_id', 0),
            'centrocosto_id' => (int) $request->query('centrocosto_id', 0),
            'monto' => $request->query('monto', 0),
            'moneda_id' => (int) $request->query('moneda_id', 0),
            'fecha' => $request->query('fecha', date('Y-m-d')),
        ]);

        return response()->json(['aviso' => $aviso]);
    }

    /**
     * IVA y percepciones del cliente sobre el bruto de los conceptos.
     */
    public function calculaImpuestos(Request $request, FacturacionService $facturacionService)
    {
        if (! can('ingresar-orden-de-venta', false) && ! can('editar-orden-de-venta', false) && ! can('actualizar-orden-de-venta', false)) {
            return response()->json(['error' => 'No tiene permisos para esta consulta.'], 403);
        }

        $lineas = $request->input('lineas', []);
        if (! is_array($lineas)) {
            $lineas = [];
        }

        $resultado = $facturacionService->calculaImpuestosBrutoOrdenventa(
            (int) $request->input('cliente_id', 0),
            (int) $request->input('empresa_id', 0),
            (string) $request->input('fecha', date('Y-m-d')),
            (float) str_replace(',', '.', (string) $request->input('bruto', 0)),
            $lineas
        );

        return response()->json($resultado);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function eliminar(Request $request, $id)
    {
        can('borrar-orden-de-venta');

        if ($request->ajax()) 
		{
			$fl_borro = false;
            
			if ($this->ordenventaRepository->delete($id))
				$fl_borro = true;

            if ($fl_borro) {
                return response()->json(['mensaje' => 'ok']);
            } else {
                return response()->json(['mensaje' => 'ng']);
            }
        } else {
            abort(404);
        }
    }

    public function leerHistoriaOrdenventa($ordenventa_id)
    {
        return $this->ordenventaService->leeHistoriaOrdenventa($ordenventa_id);
    }

    public function visualizar($id, $hash)
    {
        // Verifica hash de visualizacion leyendo aprobaciones
        $aprobacion_movimiento = $this->arbolaprobacion_movimientoRepository->findPorOrdenVenta($id);

        $flEncontro = false;
        $idAprobacion = 0;
        foreach($aprobacion_movimiento as $movimiento)
        {
            if ($movimiento->hashvisualizar == $hash)
            {
                $flEncontro = true;
                $idAprobacion = $movimiento->id;
            }
        }
        if ($flEncontro)
        {
            $data = $this->ordenventaRepository->find($id);
            $empresa_query = $this->empresaRepository->allFiltrado();
            $centrocosto_query = $this->centrocostoRepository->all();
            $pais_query = $this->paisRepository->all();
            $moneda_query = $this->monedaRepository->all();
            $localidad_query = $this->localidadRepository->all();
            $provincia_query = $this->provinciaRepository->all();
            $formapago_query = $this->formapagoRepository->all();
            $estado_enum = Ordenventa_Estado::$enumEstado;
            $tratamiento_enum = Ordenventa::$enumTratamiento;
            $visualizar = true;
            $concepto_ordenventa_query = $this->concepto_ordenventaRepository->all();
            $tipotransaccion_query = $this->tipotransaccionRepository->all(['V','C'], ['A']);
            $puntoventa_query = $this->puntoventaRepository->all('A');
            $puntoventa_facturacion = config('ordenventa.PUNTOSDEVENTA_FACTURACION');
            $incoterm_query = $this->incotermRepository->all();
            $actividad_arca_query = $this->actividad_arcaRepository->all();

            return view('ordenventa.ordenventa.editar', compact('data', 'empresa_query', 'centrocosto_query',
                                                                'pais_query', 'provincia_query', 'localidad_query', 'formapago_query',
                                                                'moneda_query','estado_enum', 'tratamiento_enum', 'visualizar',
                                                                'concepto_ordenventa_query', 'tipotransaccion_query', 'puntoventa_query',
                                                                'puntoventa_facturacion', 'incoterm_query', 'actividad_arca_query')); 
        }
        else
            return redirect()->route('inicio')->with('mensaje', 'No tienes permisos para visualizar la orden de venta')->send();
    }

    public function leerComprobantesOrdenventa($ordenventa_id)
    {
        return $this->ordenventaService->leeComprobantesOrdenventa($ordenventa_id);
    }

    public function actualizaSoloOrdenventa($estadoordenventa, $ordenventa_id)
    {
        return $this->ordenventaService->actualizaSoloOrdenventa(['estadoordenventa' => $estadoordenventa], $ordenventa_id);
    }
}
