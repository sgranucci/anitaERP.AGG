<?php
namespace App\Services\Ventas;

use Symfony\Component\Process\Process;
use App\Repositories\Ventas\PedidoRepositoryInterface;
use App\Repositories\Ventas\Pedido_CombinacionRepositoryInterface;
use App\Repositories\Ventas\Pedido_ArticuloRepositoryInterface;
use App\Repositories\Ventas\Pedido_Articulo_EstadoRepositoryInterface;
use App\Repositories\Ventas\Pedido_Articulo_CajaRepositoryInterface;
use App\Repositories\Ventas\Cliente_EntregaRepositoryInterface;
use App\Repositories\Ventas\Ordentrabajo_Combinacion_TalleRepositoryInterface;
use App\Repositories\Ventas\Ordentrabajo_TareaRepositoryInterface;
use App\Repositories\Ventas\OrdentrabajoRepositoryInterface;
use App\Repositories\Configuracion\SeteosalidaRepositoryInterface;
use App\Models\Configuracion\Salida;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Configuracion\SalidaImpresionFallbackSupport;
use App\Support\Configuracion\SeteoSalidaProgramaSupport;
use App\Support\Ventas\ClienteEntregaPedidoSupport;
use App\Support\Ventas\ComprobanteImpresionDespachoSupport;
use App\Support\Ventas\PedidoBierzoAnitaNumeracionSupport;
use App\Support\Ventas\ClienteArticuloSuspendidoSupport;
use App\Support\Ventas\ClientePoliticaComercialSupport;
use App\Support\Ventas\ClienteProvinciaIibbSupport;
use App\Support\Ventas\Ferli\FerliL8AltasBloqueadasSupport;
use App\Support\Ventas\PedidoEstadoErpSupport;
use App\Support\Ventas\PedidoImpresionErpLogSupport;
use App\Support\Ventas\PedidoOrigenSupport;
use App\Models\Ventas\Pedido;
use App\Support\Ventas\PedidoItemCierreFaltaStockSupport;
use App\Support\Ventas\PedidoPrefacturaDescuentoSupport;
use App\Support\Ventas\PuntoventaEmpresaSupport;
use App\Services\Configuracion\ImpuestoService;
use App\Services\Stock\Articulo_MovimientoService;
use App\Services\Stock\PrecioService;
use App\Services\Ventas\PedidoProduccionAvisoService;
use App\Queries\Ventas\PedidoQueryInterface;
use App\Queries\Ventas\ClienteQueryInterface;
use App\Queries\Ventas\OrdentrabajoQueryInterface;
use App\Models\Stock\Articulo;
use App\Models\Stock\Mventa;
use App\Models\Stock\Combinacion;
use App\Models\Stock\Categoria;
use App\Models\Stock\Talle;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Illuminate\Support\Facades\App;
use PDF;
use Auth;
use Exception;

class PedidoService 
{
	public const MENSAJE_PEDIDO_ORIGEN_ANITA = 'Pedido del sistema viejo: los renglones y la pesada se modifican en Anita. '
		.'En el ERP solo se cambian reparto, fecha de entrega y cajas reales.';

	protected $pedidoRepository;
	protected $pedido_articuloRepository;
	protected $pedido_articulo_talleRepository;
	protected $pedido_articulo_estadoRepository;
	protected $pedido_articulo_cajaRepository;
	protected $ordentrabajo_combinacion_talleRepository;
	protected $ordentrabajo_tareaRepository;
    protected $ordentrabajoQuery;
	protected $ordentrabajoRepository;
	protected $ordentrabajoService;
	protected $pedidoQuery;
	protected $clienteQuery;
	protected $impuestoService;
	protected $articulo_movimientoService;
	protected $precioService;
	protected $seteosalidaRepository;
	protected $cliente_entregaRepository;
	protected $pedidoProduccionAvisoService;

    public function __construct(PedidoRepositoryInterface $pedidorepository,
								Pedido_ArticuloRepositoryInterface $pedidoarticulorepository,
								Pedido_Articulo_EstadoRepositoryInterface $pedidoarticuloestadorepository,
								Pedido_Articulo_CajaRepositoryInterface $pedidoarticulocajarepository,
    							Ordentrabajo_Combinacion_TalleRepositoryInterface $ordentrabajocombinaciontallerepository,
								Ordentrabajo_TareaRepositoryInterface $ordentrabajotarearepository,
								OrdentrabajoRepositoryInterface $ordentrabajorepository,
								OrdentrabajoQueryInterface $ordentrabajoquery,
								PedidoQueryInterface $pedidoquery,
								PrecioService $precioservice,
								ClienteQueryInterface $clientequery,
								ImpuestoService $impuestoservice,
								OrdentrabajoService $ordentrabajoservice,
								Articulo_MovimientoService $articulo_movimientoservice,
								SeteosalidaRepositoryInterface $seteosalidarepository,
								Cliente_EntregaRepositoryInterface $cliente_entregarepository,
								PedidoProduccionAvisoService $pedidoproduccionavisoservice
								)
    {
        $this->pedidoRepository = $pedidorepository;
		$this->pedido_articuloRepository = $pedidoarticulorepository;
		$this->pedido_articulo_estadoRepository = $pedidoarticuloestadorepository;
		$this->pedido_articulo_cajaRepository = $pedidoarticulocajarepository;
        $this->ordentrabajo_combinacion_talleRepository = $ordentrabajocombinaciontallerepository;
		$this->ordentrabajo_tareaRepository = $ordentrabajotarearepository;
		$this->ordentrabajoRepository = $ordentrabajorepository;
		$this->ordentrabajoQuery = $ordentrabajoquery;
        $this->pedidoQuery = $pedidoquery;
        $this->clienteQuery = $clientequery;
        $this->impuestoService = $impuestoservice;
		$this->articulo_movimientoService = $articulo_movimientoservice;
		$this->ordentrabajoService = $ordentrabajoservice;
		$this->precioService = $precioservice;
		$this->seteosalidaRepository = $seteosalidarepository;
		$this->cliente_entregaRepository = $cliente_entregarepository;
		$this->pedidoProduccionAvisoService = $pedidoproduccionavisoservice;
    }

	public function leePedido($id)
	{
        $pedido = $this->pedidoRepository->find($id);

        return $pedido;
	}

	public function leePedidosPorEstado($cliente_id, $estado)
	{
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        //$hay_pedidos = $this->pedidoQuery->first();

		//if (!$hay_pedidos)
		//{
		//	$this->pedidoRepository->sincronizarConAnita();
		//	$this->pedido_articuloRepository->sincronizarConAnita();
		//	$this->pedido_articulo_talleRepository->sincronizarConAnita();
		//}
		$pedidos = $this->pedidoQuery->allPedidoIndex($cliente_id, $estado);
		$datas = [];
        foreach($pedidos as $pedido)
        {
            $pares = 0;
            $qPendiente = 0;
            $qProduccion = 0;
            $qFacturado = 0;
			$qAnulado = 0;
            foreach($pedido->pedido_articulos as $item)
            {
                $pares += $item->cantidad;
                $qPendiente++;

				$estadoPedido = $this->pedido_articulo_estadoRepository->traeEstado($item->id);

				if ($estadoPedido)
				{
					if($estadoPedido->estado == 'A')
						$qAnulado++;
				}
            }
			// Determina el estado
			$estadoPedido = "Pendiente";
			if ($qPendiente > 0 && $qProduccion > 0)
				$estadoPedido = "Pendiente/parcial";
			if ($qPendiente == 0 && $qProduccion > 0)
				$estadoPedido = "En proceso";
			if ($qFacturado == $qProduccion && $qFacturado > 0)
				$estadoPedido = "Facturado";
			else
			{
				if ($qFacturado > 0)
					$estadoPedido .= " y facturado parcial";
			}
			if ($qAnulado > 0)
			{
				if ($estadoPedido != "Pendiente")
					$estadoPedido .= "/Anulado";
				else
					$estadoPedido = "Anulado";
			}
			if ($estado == 'P' ? $qPendiente > 0 || ($qProduccion > 0 && $qFacturado < $qProduccion) : 
				($estado == 'E' ? $qProduccion > 0: ($estado == 'F' ? $qFacturado > 0 : 
				($estado == 'A' ? $qAnulado > 0 : false))))
			{
				$datas[] = ['id' => $pedido->id,
						'fecha' => $pedido->fecha,
						'nombrecliente' => $pedido->clientes->nombre,
						'codigo' => $pedido->codigo,
						'nombremarca' => $pedido->mventas->nombre,
						'pares' => $pares,
						'estado' => $estadoPedido
				];
			}
        }
		return $datas;
	}

	public function leePedidosPorEstadoSinPaginar($busqueda, $estado = '', $reparto = '', $fechaentrega = '')
	{
		ini_set('memory_limit', '512M');
        ini_set('max_execution_time', '2400');

		$pedidos = $this->pedidoQuery->allPedidoIndexSinPaginar($busqueda, $estado, $reparto, $fechaentrega);

		return $pedidos;
	}

	public function leePedidosPorEstadoPaginando($busqueda, $estado, $reparto, $fechaentrega)
	{
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

		$pedidos = $this->pedidoQuery->allPedidoIndexPaginando($busqueda, $estado, $reparto, $fechaentrega);

		return $pedidos;
	}

	/**
	 * Listado index con filtros inteligentes.
	 *
	 * @param  array<string, mixed>  $filtros
	 */
	public function leePedidosIndex(array $filtros, bool $flPaginando = true)
	{
		ini_set('memory_limit', '-1');
		ini_set('max_execution_time', '0');

		return $this->pedidoQuery->allPedidoIndexFiltros($filtros, $flPaginando);
	}

	/**
	 * Totales por reparto del index (kilos, cantidad, último pedido del grupo).
	 *
	 * @param  array<string, mixed>  $filtros
	 * @return \Illuminate\Support\Collection<string, object>
	 */
	public function totalesPedidosIndexPorReparto(array $filtros)
	{
		return $this->pedidoQuery->totalesPedidoIndexPorReparto($filtros);
	}

	/**
	 * @param  array<string, mixed>  $filtros
	 * @return \Illuminate\Support\Collection<string, object>
	 */
	public function accionesPedidoIndexPorReparto(array $filtros)
	{
		return $this->pedidoQuery->accionesPedidoIndexPorReparto($filtros);
	}

	/**
	 * @param  array<string, mixed>  $filtros
	 * @return list<int>
	 */
	public function ventaIdsIndexPorReparto(array $filtros, int $transporteId): array
	{
		return $this->pedidoQuery->ventaIdsIndexPorReparto($filtros, $transporteId);
	}

	/**
	 * @param  array<string, mixed>  $filtros
	 * @return list<int>
	 */
	public function pedidoIdsIndexPorReparto(array $filtros, int $transporteId): array
	{
		return $this->pedidoQuery->pedidoIdsIndexPorReparto($filtros, $transporteId);
	}

	public function listarPedido($id)
	{
		$resultado = $this->imprimirPedido((int) $id);

		if ($resultado['ok']) {
			return redirect()->back()->with('mensaje', $resultado['mensaje']);
		}

		return redirect()->back()->with('errores', [$resultado['mensaje']]);
	}

	/**
	 * @return array{ok:bool,mensaje:string}
	 */
	public function imprimirPedido(int $id): array
	{
	  	ini_set('memory_limit', '512M');

		$usuario_id = (int) (Auth::id() ?: 0);
		$salidaUsadaId = null;
		$resultado = [
			'ok' => false,
			'mensaje' => 'No se pudo imprimir el pedido.',
		];

		$programa = SeteoSalidaProgramaSupport::VENTAS_PEDIDO;
        $seteosalida = $this->seteosalidaRepository->buscaSeteo($usuario_id, $programa);

		if (! $seteosalida || ! $seteosalida->salidas) {
			$resultado = [
				'ok' => false,
				'mensaje' => 'No hay impresora configurada para pedidos. Use «Configura salida» en el listado.',
			];
			PedidoImpresionErpLogSupport::registrar($id, false, $resultado['mensaje'], null, $usuario_id ?: null);

			return $resultado;
		}

		$salidaPrincipal = $seteosalida->salidas;
		if ($salidaPrincipal->esSinImpresion()) {
			$mensaje = 'No se envió a impresora: la salida configurada no imprime.';
			PedidoImpresionErpLogSupport::registrar(
				$id,
				true,
				$mensaje,
				(int) $salidaPrincipal->id,
				$usuario_id ?: null
			);

			return [
				'ok' => true,
				'omitida' => true,
				'mensaje' => $mensaje,
			];
		}

		if (! SalidaImpresionFallbackSupport::comandoImpresionValido($salidaPrincipal)) {
			$resultado = [
				'ok' => false,
				'mensaje' => 'El comando de la impresora configurada debe incluir %s (ruta del PDF).',
			];
			PedidoImpresionErpLogSupport::registrar(
				$id,
				false,
				$resultado['mensaje'],
				(int) ($salidaPrincipal->id ?? 0) ?: null,
				$usuario_id ?: null
			);

			return $resultado;
		}

		$nombreReporte = null;

		try {
			$pedido = $this->pedidoParaPdf($id);
			if (! $pedido) {
				$resultado = [
					'ok' => false,
					'mensaje' => 'Pedido no encontrado',
				];
				PedidoImpresionErpLogSupport::registrar(
					$id,
					false,
					$resultado['mensaje'],
					(int) $salidaPrincipal->id,
					$usuario_id ?: null
				);

				return $resultado;
			}
			$nombre_pdf = $this->nombreArchivoPdfPedido($id, $pedido);

			$view = View::make('exports.ventas.pedido', compact('pedido'))->render();
			$path = storage_path('pdf/pedido');

			if (! is_dir($path) && ! mkdir($path, 0777, true) && ! is_dir($path)) {
				throw new Exception('No se pudo crear el directorio de PDF de pedidos.');
			}

	        $pdf = App::make('dompdf.wrapper');
	        $pdf->setPaper('a4', 'portrait');
	        $pdf->loadHTML($view)->save($path.'/'.$nombre_pdf.'.pdf');

			$nombreReporte = $path.'/'.$nombre_pdf.'.pdf';

			$salidasIntentar = collect([$salidaPrincipal]);
			if (config('pedido.imprimir_fallback_habilitado', true)) {
				$salidasIntentar = $salidasIntentar->merge(
					SalidaImpresionFallbackSupport::alternativasPorMismoUso($salidaPrincipal, $programa)
						->filter(fn (Salida $salida) => SalidaImpresionFallbackSupport::comandoImpresionValido($salida))
				)->unique('id')->values();
			}

			$errores = [];
			$nombrePrincipal = (string) $salidaPrincipal->nombre;

			foreach ($salidasIntentar as $salida) {
				$errorImpresion = $this->ejecutarImpresionPedidoEnSalida($salida, $nombreReporte);
				if ($errorImpresion === null) {
					$mensaje = 'Impresión exitosa.';
					if ((int) $salida->id !== (int) $salidaPrincipal->id) {
						$mensaje = sprintf(
							'Impresión exitosa en %s (impresora alternativa; falló %s).',
							$salida->nombre,
							$nombrePrincipal
						);
					}

					$resultado = [
						'ok' => true,
						'mensaje' => $mensaje,
					];
					$salidaUsadaId = (int) $salida->id;
					PedidoImpresionErpLogSupport::registrar(
						$id,
						true,
						$mensaje,
						$salidaUsadaId,
						$usuario_id ?: null
					);

					return $resultado;
				}

				$errores[] = $salida->nombre.': '.$errorImpresion;
			}

			$resultado = [
				'ok' => false,
				'mensaje' => 'No se pudo imprimir el pedido. '.implode(' · ', $errores),
			];
			PedidoImpresionErpLogSupport::registrar(
				$id,
				false,
				$resultado['mensaje'],
				(int) $salidaPrincipal->id,
				$usuario_id ?: null
			);

			return $resultado;
		} catch (Exception $e) {
			$resultado = [
				'ok' => false,
				'mensaje' => 'No se pudo imprimir el pedido: '.$e->getMessage(),
			];
			PedidoImpresionErpLogSupport::registrar(
				$id,
				false,
				$resultado['mensaje'],
				isset($salidaPrincipal) ? (int) $salidaPrincipal->id : null,
				$usuario_id ?: null
			);

			return $resultado;
		} finally {
			if ($nombreReporte !== null && is_file($nombreReporte)) {
				@unlink($nombreReporte);
			}
		}
	}

	private function ejecutarImpresionPedidoEnSalida(Salida $salida, string $rutaPdf): ?string
	{
		$comando = sprintf(\App\Support\Ventas\NcjetdirectSalidaSupport::normalizarPlantilla(trim((string) $salida->comando)), $rutaPdf);
		if (trim($comando) === '') {
			return 'comando de impresora vacío';
		}

		$process = Process::fromShellCommandline($comando);
		$process->setTimeout((int) config('pedido.imprimir_timeout_segundos', 60));
		$process->setEnv([
			'IMPRESION_PEDIDO_TIMEOUT' => (string) config('pedido.imprimir_esperar_job_segundos', 60),
		] + ComprobanteImpresionDespachoSupport::variablesEntornoPapel());
		$process->run();

		if ($process->isSuccessful()) {
			return null;
		}

		$detalle = trim($process->getErrorOutput());
		if ($detalle === '') {
			$detalle = trim($process->getOutput());
		}

		return $detalle !== '' ? $detalle : 'el comando de impresión falló';
	}

	public function listarPedidoPdf($id)
	{
		$ruta = $this->generarPdfPedidoArchivo($id);
		if ($ruta === '') {
			return back()->with('errores', ['Pedido no encontrado']);
		}

		return response()->download($ruta);
	}

	public function generarPdfPedidoArchivo($id): string
	{
	  	ini_set('memory_limit', '512M');

		$pedido = $this->pedidoParaPdf($id);
		if (! $pedido) {
			return '';
		}

		$nombre_pdf = $this->nombreArchivoPdfPedido($id, $pedido);

		$view =  View::make('exports.ventas.pedido', compact('pedido'))
			    ->render();
		$path = storage_path('pdf/pedido');
		if (! is_dir($path)) {
			mkdir($path, 0775, true);
		}

        $pdf = App::make('dompdf.wrapper');
        $pdf->setPaper('a4', 'portrait');
        $pdf->loadHTML($view)->save($path.'/'.$nombre_pdf.'.pdf');

		return $path.'/'.$nombre_pdf.'.pdf';
	}

	private function nombreArchivoPdfPedido($id, $pedido): string
	{
		$nombreCliente = preg_replace('/[^\w\-]+/', '_', (string) optional($pedido->clientes)->nombre);

		return 'pedido-'.$id.'-'.$nombreCliente;
	}

	private function pedidoParaPdf($id)
	{
		$data = $this->pedidoQuery->leePedidoporId($id);
		$pedido = $data[0] ?? null;
		if (! $pedido) {
			return null;
		}
		$pedido->load('ventas');

		return $pedido;
	}

	public function listarPreFactura($id, $items_id, $descuentoLinea = null)
	{
	  	ini_set('memory_limit', '512M');

		$data = $this->pedidoQuery->leePedidoporId($id);
		$pedido = $data[0];
		$nombre_pdf = $this->nombreArchivoPdfPedido($id, $pedido);

		$itemsId = explode(",", $items_id);
		$descuentoLinea = PedidoPrefacturaDescuentoSupport::normalizar($descuentoLinea);

		// Arma tablas para calculo de impuestos
		// Lee el cliente
		$cliente = $this->clienteQuery->traeClienteporId($pedido->cliente_id);

		if ($cliente)
		{
			// Asigna el descuento de cliente siempre
			if ($cliente->descuento != 0)
				$pedido->descuento = $cliente->descuento;
		}

		$tblImpuesto = [];
		foreach($pedido->pedido_articulos as $pedidoitem)
		{
			$articulo = Articulo::where('id',$pedidoitem->articulo_id)->first();

			if ($articulo && in_array($pedidoitem->id, $itemsId))
			{
				$precio = $this->precioService->
									asignaPrecio($articulo->id, 0, Carbon::now());

				if ($descuentoLinea > 0)
					$precioArticulo = $precio[0]['precio'] * (1 - ($descuentoLinea / 100));
				else
					$precioArticulo = $precio[0]['precio'];										

				for ($i = 0, $flEncontro = false; $i < count($tblImpuesto); $i++)
				{
					if ($tblImpuesto[$i]['precio'] == $precioArticulo &&
						$tblImpuesto[$i]['sku'] == $articulo->sku)
					{
						$flEncontro = true;
						break;
					}
				}
				if (!$flEncontro)
				{
					$tblImpuesto[] = ["sku" => $articulo->sku,
							"descripcion" => $articulo->descripcion,
							"caja" => $item->caja,
							"pieza" => $item->pieza,
							"kilo" => $item->kilo,
							"pesada" => $item->pesada,
							"precio" => $precioArticulo,
							"descuento" => $pedidoitem->descuento,
							"descuentointegrado" => $pedidoitem->descuentointegrado,
							"descuentofinal" => $pedido->descuento,
							"descuentointegradofinal" => $pedido->descuentointegrado,
							"incluyeimpuesto" => $precio[0]['incluyeimpuesto'],
							"impuesto_id" => $articulo->impuesto_id,
							"id" => $pedidoitem->id
							];
				}
				else
				{
					$tblImpuesto[$i]['cantidad'] += $item->cantidad;
				}
			}
		}
		// Arma datos del cliente (empresa = sucursal de facturación del usuario)
		$entregaPrefactura = null;
		if ((int) ($pedido->cliente_entrega_id ?? 0) > 0) {
			$entregaPrefactura = $this->cliente_entregaRepository->find($pedido->cliente_entrega_id);
		}
		$datosCliente = [ "condicioniva_id" => $cliente->condicioniva_id,
						  "numerodocumento" => $cliente->numerodocumento,
						  "retieneiva" => $cliente->retieneiva,
						  "condicioniibb_id" => $cliente->condicioniibb_id,
						  "provincia" => ClienteProvinciaIibbSupport::idParaPercepcionAdmin($cliente, $entregaPrefactura),
						  "id" => $cliente->id,
						  "empresa_id" => PuntoventaEmpresaSupport::empresaIdDesdePreferenciaFacturacion(),
						];

		// Calcula impuestos
		$fechaFactura = Carbon::now()->format('Y-m-d');
		$conceptosTotales = $this->impuestoService->calculaImpuestoVenta($tblImpuesto, $datosCliente, $fechaFactura);

		$view =  View::make('exports.ventas.prefactura', compact('pedido', 'itemsId', 'conceptosTotales', 'tblImpuesto'))
			    ->render();
		$path = storage_path('pdf/pedido');
		if (! is_dir($path)) {
			mkdir($path, 0775, true);
		}

        $pdf = App::make('dompdf.wrapper');
        $pdf->setPaper('a4', 'portrait');
        $pdf->loadHTML($view)->save($path.'/'.$nombre_pdf.'.pdf');
        $pdf->download($nombre_pdf.'.pdf');

		return response()->download($path.'/'.$nombre_pdf.'.pdf');
  	}

	// Anula item del pedido y reasigna la OT
	public function anularItemPedido($id, $codigoot, $motivocierrepedido_id, $cliente_id = null)
	{
	  	$pedido_articulo = $this->pedido_articuloRepository->findOrFail($id);

		if (PedidoOrigenSupport::esDeAnita((int) $pedido_articulo->pedido_id)) {
			return ['retorno' => 'error', 'error' => self::MENSAJE_PEDIDO_ORIGEN_ANITA];
		}

		// Si el pedido estaba en stock borra el movimiento
		$flBorraStock = false;
		if ($pedido_articulo->cliente_id == config("consprod.CLIENTE_STOCK"))
			$flBorraStock = true;

		$orden = 0;
		if ($pedido_articulo)
		{
		  	// Trae numero de item para grabar en Anita
		  	$orden = $pedido_articulo->numeroitem;

		  	$data = [];
		  	if ($pedido_articulo->estado == 'A')
			{
			  	$nuevoestado = 'P';
			  	$observacion = 'recuperado';
			}
			else
			{
			  	$nuevoestado = 'A';
			  	$observacion = 'anulado';
			}
			$data = ['estado' => $nuevoestado];

			DB::beginTransaction();
			try {
				$pedido = $this->pedido_articuloRepository->updatePorId($data, $id);

				if ($pedido)
				{
					if ($cliente_id == 0)
						$cliente_id = null;
					
					// Graba estado
					$pedido_articulo_estado = $this->pedido_articulo_estadoRepository->create([
						'pedido_articulo_id' => $pedido_articulo->id,
						'motivocierrepedido_id' => $motivocierrepedido_id,
						'cliente_id' => $cliente_id,
						'estado' => $nuevoestado,
						'observacion' => $observacion
					]);
				}
				DB::commit();
			} catch (\Exception $e) {
				DB::rollback();
				return $e->getMessage();
				$observacion = 'error';
			}
			
			return(['retorno'=>$observacion]);
		}
		else
			return(['retorno'=>'error']);
	}

	public function leerHistoriaItemPedido($id)
	{
		return $this->pedido_articulo_estadoRepository->leerHistoriaItemPedido($id);
	}

	// Actualiza datos solo en tabla pedido

	public function actualizaSoloPedido($data, $id)
	{
		return $this->pedidoRepository->update($data, $id);
	}

	public function guardaPedido($data, $funcion, $id = null)
	{
	  	ini_set('memory_limit', '512M');

		if ($funcion !== 'create' && $id !== null && EntornoEmpresaSupport::esElBierzo()) {
			$pedidoActual = Pedido::query()->find($id);
			if ($pedidoActual !== null && PedidoOrigenSupport::esDeAnita($pedidoActual)) {
				return app(PedidoOrigenAnitaEdicionService::class)->guardar($pedidoActual, $data);
			}
		}
		unset($data['origen']);

		$cliente = $this->clienteQuery->traeClienteporId($data['cliente_id']);

		if (!$cliente)
			return ['error' => 'Cliente inexistente'];

		if ($funcion === 'create') {
			$errorL8 = FerliL8AltasBloqueadasSupport::errorSiNoPuedeCrearPedido();
			if ($errorL8 !== null) {
				return $errorL8;
			}
			$errorPolitica = ClientePoliticaComercialSupport::errorSiNoPermite($cliente, ClientePoliticaComercialSupport::OP_PEDIDO);
			if ($errorPolitica !== null) {
				return $errorPolitica;
			}
		}

		$errorEntrega = ClienteEntregaPedidoSupport::validarSeleccionParaCliente(
			(int) $data['cliente_id'],
			(int) ($data['cliente_entrega_id'] ?? 0) ?: null,
			$data['lugarentrega'] ?? null
		);
		if ($errorEntrega !== null) {
			return $errorEntrega;
		}

		$errorListaprecio = \App\Support\Ventas\ArticuloListaprecioLineaVentasSupport::validarLineas(
			$data['articulo_ids'] ?? null,
			$data['listasprecios_id'] ?? null,
			$data['codigoarticulos'] ?? null,
		);
		if ($errorListaprecio !== null) {
			return $errorListaprecio;
		}

		$errorSuspendido = ClienteArticuloSuspendidoSupport::validarLineas(
			(int) $data['cliente_id'],
			$data['articulo_ids'] ?? null,
			$data['codigoarticulos'] ?? null,
		);
		if ($errorSuspendido !== null) {
			return $errorSuspendido;
		}

		$entregasCliente = $this->cliente_entregaRepository->leeClienteEntrega($data['cliente_id']);
		$entrega = $entregasCliente->firstWhere('id', (int) ($data['cliente_entrega_id'] ?? 0));
		if ($entrega) {
			$data['lugarentrega'] = ClienteEntregaPedidoSupport::etiquetaEntrega($entrega);
		} elseif ((int) ($data['cliente_entrega_id'] ?? 0) <= 0) {
			$data['cliente_entrega_id'] = null;
		}

		// Hidden vacío o "0" no puede ir al FK; Reparto es obligatorio en pedido.
		$transporteId = (int) ($data['transporte_id'] ?? 0);
		if ($transporteId <= 0) {
			return ['error' => 'Debe indicar el Reparto del pedido.'];
		}
		$data['transporte_id'] = $transporteId;
		$zonavtaId = (int) ($data['zonavta_id'] ?? 0);
		$data['zonavta_id'] = $zonavtaId > 0 ? $zonavtaId : null;

		if ($funcion == 'create')
		{	
			$data['estado'] = PedidoEstadoErpSupport::PENDIENTE;
			$data['estadopedido'] = 'Pendiente';
		} else {
			$data['estado'] = PedidoEstadoErpSupport::normalizarEstadoCabecera(
				$data['estado'] ?? null,
				$data['estadopedido'] ?? null
			);
		}

		$data['tipo'] = 'PED';
		$data['letra'] = $cliente->condicionivas->letra;
		$data['sucursal'] = 1;
		$data['usuario_id'] = Auth::user()->id;
		$data['descuentointegrado'] = ' ';

		if (!array_key_exists('leyenda',$data))
			$data['leyenda'] = ' ';

		if (! array_key_exists('caja_reales', $data) || $data['caja_reales'] === '' || $data['caja_reales'] === null) {
			unset($data['caja_reales']);
		} else {
			$data['caja_reales'] = max(0, (int) $data['caja_reales']);
		}

		$articuloIdsAvisoProduccion = [];

		DB::beginTransaction();

		try 
		{
			if ($funcion == 'create')
			{
				if (EntornoEmpresaSupport::esElBierzo()) {
					$nroAnita = PedidoBierzoAnitaNumeracionSupport::reservarSiguiente();
					$data['codigo'] = PedidoBierzoAnitaNumeracionSupport::formatearCodigo($nroAnita);
				} else {
					$id = $this->pedidoRepository->all()->last();

					if ($id)
						$data['codigo'] = $id->id + 1;
					else
						$data['codigo'] = 1;
				}
				$data['nro'] = 0;
				$data['origen'] = PedidoOrigenSupport::ERP;

				// Guarda maestro de pedidos 
				$pedido = $this->pedidoRepository->create($data);
			}
			else
			{
				$data['nro'] = substr($data['codigo'], 12, 8);

				// Actualiza maestro de pedidos
				$pedido = $this->pedidoRepository->update($data, $id);
			}
			
			// Guarda items
			if ($pedido)
			{
				if ($funcion == 'create')
					$id = $pedido->id;

				$data['pedido_id'] = $id;

				if ($funcion == 'update')
				{
					// Trae todos los id
					$pedido_articulo = $this->pedido_articuloRepository->findPorPedidoId($id)->toArray();
					$q_pedido_articulo = count($pedido_articulo);
				}
				// Graba articulos del pedido
				if (isset($data))
				{
					$articulos = $data['articulo_ids'];
					$unidadmedida_ids = $data['unidadmedida_ids'];
					$numeroitems = $data['items'];
					$cajas = $data['cajas'];
					$piezas = $data['piezas'];
					$kilos = $data['kilos'];
					$pesadas = $data['pesadas'];
					$precios = $data['precios'];
					$listaprecios = $data['listasprecios_id'];
					$incluyeimpuestos = $data['incluyeimpuestos'];
					$monedas = $data['monedas_id'];
					$descuentoventa_ids = $data['descuentoventaanterior_ids'] ?? [];
					$descuentos = $data['descuentos'] ?? [];
					$loteids = $data['loteids'] ?? [];
					$observaciones = $data['observaciones'] ?? [];
					$ids = $data['ids'] ?? [];
					$estadosItems = $data['estados'] ?? [];

					if ($funcion == 'update')
					{
						// Match por ids[] del formulario (no por orden de SKU de findPorPedidoId):
						// en El Bierzo el listado se reordena por SKU y un save posicional
						// pisaba descuentoventa_id / artículos entre renglones.
						$idsExistentes = [];
						$estadosGuardados = [];
						foreach ($pedido_articulo as $filaExistente) {
							$idExistente = (int) (is_array($filaExistente)
								? ($filaExistente['id'] ?? 0)
								: ($filaExistente->id ?? 0));
							$idsExistentes[] = $idExistente;
							$estadosGuardados[$idExistente] = data_get($filaExistente, 'estado');
						}
						$idsExistentes = array_values(array_filter($idsExistentes, static fn (int $x) => $x > 0));
						$setExistentes = array_fill_keys($idsExistentes, true);
						$idsConservar = [];

						for ($i = 0; $i < count($articulos); $i++)
						{
							if ($articulos[$i] === '' || $articulos[$i] === null) {
								continue;
							}

							$dtoRaw = $descuentoventa_ids[$i] ?? null;
							$descuentoventaId = ($dtoRaw === '' || $dtoRaw === null) ? null : (int) $dtoRaw;
							$payload = [
								"pedido_id" => $id,
								"articulo_id" => $articulos[$i],
								"unidadmedida_id" => $unidadmedida_ids[$i] ?? null,
								"numeroitem" => $numeroitems[$i] ?? ($i + 1),
								"caja" => $cajas[$i] ?? 0,
								"pieza" => $piezas[$i] ?? 0,
								"kilo" => $kilos[$i] ?? 0,
								"pesada" => $pesadas[$i] ?? 0,
								"precio" => $precios[$i] ?? 0,
								"listaprecio_id" => $listaprecios[$i] ?? null,
								"incluyeimpuesto" => $incluyeimpuestos[$i] ?? 'N',
								"moneda_id" => $monedas[$i] ?? null,
								"descuentoventa_id" => $descuentoventaId,
								"descuento" => $descuentos[$i] ?? 0,
								"descuentointegrado" => '',
								"lote_id" => $loteids[$i] ?? null,
								"observacion" => $observaciones[$i] ?? null,
								"estado" => PedidoEstadoErpSupport::normalizarEstadoItem($estadosItems[$i] ?? null),
							];

							$lineaId = (int) ($ids[$i] ?? 0);
							if ($lineaId > 0 && isset($setExistentes[$lineaId])) {
								// El estado de un renglón existente lo cambian anular/recuperar y la emisión.
								// estados[] puede venir viejo y desharía la anulación.
								$payload['estado'] = PedidoEstadoErpSupport::normalizarEstadoItem($estadosGuardados[$lineaId] ?? null);
								$this->pedido_articuloRepository->updatePorId($payload, $lineaId);
								$idsConservar[] = $lineaId;
							} else {
								$this->pedido_articuloRepository->create($payload);
								$articuloIdsAvisoProduccion[] = $articulos[$i];
							}
						}

						foreach ($idsExistentes as $existenteId) {
							if (! in_array($existenteId, $idsConservar, true)) {
								$this->pedido_articuloRepository->delete($existenteId);
							}
						}
					}
					else
					{
						for ($i_movimiento = 0; $i_movimiento < count($articulos); $i_movimiento++)
						{
							if ($articulos[$i_movimiento] != '')
							{
								$dtoRaw = $descuentoventa_ids[$i_movimiento] ?? null;
								$descuentoventaId = ($dtoRaw === '' || $dtoRaw === null) ? null : (int) $dtoRaw;
								$this->pedido_articuloRepository->create([
										"pedido_id" => $id,
										"articulo_id" => $articulos[$i_movimiento],
										"unidadmedida_id" => $unidadmedida_ids[$i_movimiento],
										"numeroitem" => $numeroitems[$i_movimiento],
										"caja" => $cajas[$i_movimiento],
										"pieza" => $piezas[$i_movimiento],
										"kilo" => $kilos[$i_movimiento],
										"pesada" => $pesadas[$i_movimiento],
										"precio" => $precios[$i_movimiento] ?? 0,
										"listaprecio_id" => $listaprecios[$i_movimiento],
										"incluyeimpuesto" => $incluyeimpuestos[$i_movimiento],
										"moneda_id" => $monedas[$i_movimiento],
										"descuentoventa_id" => $descuentoventaId,
										"descuento" => $descuentos[$i_movimiento] ?? 0,
										"descuentointegrado" => '',
										"lote_id" => $loteids[$i_movimiento],
										"observacion" => $observaciones[$i_movimiento],
										"estado" => PedidoEstadoErpSupport::normalizarEstadoItem($estadosItems[$i_movimiento] ?? PedidoEstadoErpSupport::PENDIENTE)
									]);
								$articuloIdsAvisoProduccion[] = $articulos[$i_movimiento];
							}
						}
					}
				}
				else
				{
					$pedido_articulo = $this->pedido_articuloRepository->where('pedido_id', $id)->delete();
				}

				// Guarda pesada
				if ($funcion == 'update')
				{
					// Trae todos los id
					$pedido_articulo_caja = $this->pedido_articulo_cajaRepository->findPorPedidoId($id)->toArray();
					$q_pedido_articulo_caja = count($pedido_articulo_caja);
				}
				// Graba articulos del pedido
				if (isset($data['pedido_articulo_ids']))
				{
					$pedido_articulo_ids = $data['pedido_articulo_ids'];
					$numerocajapesadas = $data['numerocajapesadas'];
					$piezapesadas = $data['piezapesadas'];
					$kilopesadas = $data['kilopesadas'];
					$lotepesadas = $data['lotepesadas'];
					$fechavencimientopesadas = $data['fechavencimientopesadas'];
					$creousuariopesada_ids = $data['creousuariopesada_ids'];

					if ($funcion == 'update')
					{
						$_id = $pedido_articulo_caja;

						// Borra los que sobran
						if ($q_pedido_articulo_caja > count($pedido_articulo_ids))
						{
							for ($d = count($pedido_articulo_ids); $d < $q_pedido_articulo_caja; $d++)
								$pedido_articulo_caja = $this->pedido_articulo_cajaRepository->delete($_id[$d]);
						}

						// Actualiza los que ya existian
						for ($i = 0; $i < $q_pedido_articulo_caja && $i < count($pedido_articulo_ids); $i++)
						{
							if ($i < count($pedido_articulo_ids))
							{						
								$pedido_articulo_caja = $this->pedido_articulo_cajaRepository->update([
										"pedido_id" => $id,
										"pedido_articulo_id" => $pedido_articulo_ids[$i],
										"numerocaja" => $numerocajapesadas[$i],
										"pieza" => $piezapesadas[$i],
										"kilo" => $kilopesadas[$i],
										"lote" => $lotepesadas[$i],
										"fechavencimiento" => $fechavencimientopesadas[$i],
										"creousuario_id" => $creousuariopesada_ids[$i]
										], $_id[$i]);							
							}
						}
						if ($q_pedido_articulo_caja > count($pedido_articulo_ids))
							$i = $d; 
					}
					else
						$i = 0;

					for ($i_movimiento = $i; $i_movimiento < count($pedido_articulo_ids); $i_movimiento++)
					{
						if ($pedido_articulo_ids[$i_movimiento] != '') 
						{
							$pedido_articulo_caja = $this->pedido_articulo_cajaRepository->create([
									"pedido_id" => $id,
									"pedido_articulo_id" => $pedido_articulo_ids[$i_movimiento],
									"numerocaja" => $numerocajapesadas[$i_movimiento],
									"pieza" => $piezapesadas[$i_movimiento],
									"kilo" => $kilopesadas[$i_movimiento],
									"lote" => $lotepesadas[$i_movimiento],
									"fechavencimiento" => $fechavencimientopesadas[$i_movimiento],
									"creousuario_id" => $creousuariopesada_ids[$i_movimiento]		
								]);
						}
					}
				}
				else
				{
					$pedido_articulo_caja = $this->pedido_articulo_cajaRepository->deletePorPedidoId($id);
				}

				if (EntornoEmpresaSupport::esElBierzo()) {
					$syncAlEditar = (bool) config('facturacion.ANITA_PEDIDO_SYNC_AL_EDITAR', false);
					if ($funcion === 'create' || $syncAlEditar) {
						$data['codigo'] = app(PedidoBierzoAnitaBridgeService::class)->sincronizar((int) $id);
					}
				}
			}

			DB::commit();
		} catch (\Exception $e) 
		{
			DB::rollback();

			return ['error' => $e->getMessage()];
		}

		if ($articuloIdsAvisoProduccion !== []) {
			$this->pedidoProduccionAvisoService->despacharSiCorresponde((int) $id, $articuloIdsAvisoProduccion);
		}

		app(PedidoInterformingArbolIntegracionService::class)
			->dispararAlGuardarSeguro((int) ($data['pedido_id'] ?? 0));

		return ['id'=>$data['pedido_id'], 'codigo'=>$data['codigo']];
	}

	public function guardaItemPedido($data, $funcion, $id)
	{
		$data['usuario_id'] = Auth::user()->id;

		DB::beginTransaction();

		try 
		{
			$ordentrabajo_stock_id = 0;

			// Borra las medidas
			if ($funcion == 'update' && $data['pedido_articulo_id'] > 0)
			{
				// Lee Ot para sacar datos de stock
				$ordentrabajo_combinacion_talle = $this->ordentrabajo_combinacion_talleRepository
													   ->findPorOrdenTrabajoId($data['ordentrabajo_id']);

				if ($ordentrabajo_combinacion_talle)
					$ordentrabajo_stock_id = $ordentrabajo_combinacion_talle[0]->ordentrabajo_stock_id;
			
				$this->pedido_articulo_talleRepository->deleteporpedido_articulo($data['pedido_articulo_id']);
			}

			// Abre medidas de cada item
			$jtalles = json_decode($data['data']);
			$totPares = 0;
			foreach ($jtalles as $value)
			{
				// Guarda apertura de talles
				if ($value->cantidad ?? '' > 0)
				{
					$totPares += $value->cantidad;

					// Guarda pedido
					$pedido_articulo_talle = $this->pedido_articulo_talleRepository->create(
																$data['pedido_articulo_id'], 
																$value->talle_id, 
																$value->cantidad, 
																$value->precio
																);

					// Guarda ot
					if ($data['ordentrabajo_id'] > 0 && $funcion == 'update') 
					{
						$talle = Talle::find($value->talle_id);
						if ($talle)
							$medida = $talle->nombre;
						else
							$medida = '';

						$dataErp = array(
									'ordentrabajo_id' => $data['ordentrabajo_id'],
									'pedido_articulo_talle_id' => $pedido_articulo_talle->id,
									'cliente_id' => $data['cliente_id'],
									'usuario_id' => $data['usuario_id'],
									'ordentrabajo_stock_id' => $ordentrabajo_stock_id,
									'estado' => ''
								);

						$this->ordentrabajo_combinacion_talleRepository->create($dataErp);

						// Guarda cada talle en articulo_movimiento_talle
						if ($ordentrabajo_stock_id != 0 || $data['cliente_id'] == config("consprod.CLIENTE_STOCK"))
						{
							$dataStk = [];
							$dataStk['pedido_articulo_talle_id'] = $pedido_articulo_talle->id;
							$dataStk['talle_id'] = $value->talle_id;
							$dataStk['cantidad'] = $value->cantidad;
							$dataStk['precio'] = $value->precio;
		
							$this->articulo_movimientoService->guardaArticuloMovimientoTalle($data['pedido_articulo_id'], $dataStk);
						}
					}
				}
			}

			// Actualiza cantidad de pares en pedido_articulo
			$this->pedido_articuloRepository->update(['cantidad' => $totPares], $data['pedido_articulo_id']);
			
			// Actualiza cantidad de pares en articulo_movimiento
			if ($ordentrabajo_stock_id != 0 || $data['cliente_id'] == config("consprod.CLIENTE_STOCK"))
				$this->articulo_movimientoService->guardaArticuloMovimientoPorPedidoCombinacionId($data['pedido_articulo_id'], ['cantidad' => $totPares]);
			
			DB::commit();
		} catch (\Exception $e) 
		{
			DB::rollback();
			dd($e->getMessage());
			return $e->getMessage();
		}
	}

	public function borraPedido($id)
	{
		$fl_borro = false;

		$data = $this->pedidoQuery->leePedidoporId($id);
		if (! $data || ! isset($data[0])) {
			return false;
		}

		$codigo = (string) ($data[0]->codigo ?? '');

		if (PedidoOrigenSupport::esDeAnita((int) $id)) {
			Log::info('pedido.anita.eliminar_bloqueado_origen_anita', ['pedido_id' => (int) $id, 'codigo' => $codigo]);

			return false;
		}

		// El Bierzo: borrar Anita antes del ERP. Si Anita falla, no se toca el ERP.
		if (EntornoEmpresaSupport::esElBierzo()) {
			try {
				app(PedidoBierzoAnitaBridgeService::class)->eliminar($codigo);
			} catch (\Throwable $e) {
				Log::warning('pedido.anita.eliminar_fallo', [
					'pedido_id' => (int) $id,
					'codigo' => $codigo,
					'error' => $e->getMessage(),
				]);

				return false;
			}
		}

        if (($pedido = $this->pedidoRepository->delete($id)))
		{
			$tipo = substr($codigo, 0, 3);
			$letra = substr($codigo, 4, 1);
			$sucursal = substr($codigo, 6, 5);
			$nro = substr($codigo, 12, 8);

        	$pedido_articulo = $this->pedido_articuloRepository->deleteporpedido($id, $tipo, $letra, $sucursal, $nro);

			$fl_borro = true;
		}

		return ($fl_borro);
	}

	// Cierre de pedidos pendientes por fecha 

	public function cierrePedido($data)
	{
		// Trae pedidos por fecha
		$pedidos_combinacion = $this->pedido_articuloRepository->leePedidosSinOtPorFecha($data['hastafecha']);

		$motivocierrepedido_id = $data['motivocierrepedido_id'];

		foreach($pedidos_combinacion as $pedido)
		{
			// Trae estado
			$estado = $this->pedido_articulo_estadoRepository->traeEstado($pedido->id);
			if ($estado ? $estado->estado != 'A' : true)
			{
			  	$nuevoestado = 'A';
			  	$estado = 'anulado';
			
				$data = ['estado' => $nuevoestado];

				DB::beginTransaction();
				try {
					$this->pedido_articuloRepository->updatePorId($data, $pedido->id);
					
					// Graba estado
					$pedido_articulo_estado = $this->pedido_articulo_estadoRepository->create([
						'pedido_articulo_id' => $pedido->id,
						'motivocierrepedido_id' => $motivocierrepedido_id,
						'estado' => $nuevoestado,
						'observacion' => 'Cierre de pedido'
					]);

					DB::commit();
				} catch (\Exception $e) {
					DB::rollback();
					return $e->getMessage();
				}
			}
		}

		return 'correcto';
	}

	public function estadoPedido($pedido_id, $funcion = null)
	{
		// Lee el pedido
		$pedido = $this->pedidoQuery->leePedidoporId($pedido_id);

		$qPendiente = 0;
		$qProduccion = 0;
		$qFacturado = 0;
		$qAnulado = 0;
		foreach($pedido[0]->pedido_articulos as $item)
		{
			$qPendiente++;
			// Lee estado del pedido
			$estadoPedido = $this->pedido_articulo_estadoRepository->traeEstado($item->id);

			if ($estadoPedido)
			{
				if($estadoPedido->estado == 'A')
					$qAnulado++;
			}
		}
		// Determina el estado
		$estadoPedido = "Pendiente";
		if ($qPendiente > 0 && $qProduccion > 0)
			$estadoPedido = "Pendiente/parcial en produccion";
		if ($qPendiente == 0 && $qProduccion > 0)
			$estadoPedido = "En produccion";
		if ($qFacturado == $qProduccion && $qFacturado > 0)
			$estadoPedido = "Facturado";
		else
		{
			if ($qFacturado > 0)
				$estadoPedido .= " y facturado parcial";
		}
		if ($qAnulado > 0)
		{
			if ($estadoPedido != "Pendiente")
				$estadoPedido .= "/Anulado";
			else
				$estadoPedido = "Anulado";
		}

		if ($funcion == "update")
			$pedido = $this->pedidoRepository->update(['estadopedido' => $estadoPedido], $pedido_id);		

		return $estadoPedido;
	}	

	public function cerrarItemsSinPesadaPorFaltaStock(int $pedidoId): int
	{
		return PedidoItemCierreFaltaStockSupport::cerrarItemsSinPesadaDelPedido($pedidoId);
	}

	public function itemFacturado($pedido_articulo_id)
	{
		// Lee movimientos del pedido para ver si fue facturado
		$articulo_movimiento = $this->articulo_movimientoService->findPorPedidoArticuloId($pedido_articulo_id);

		$numeroFactura = '-1';
		if ($articulo_movimiento)
		{
			$numeroFactura = $articulo_movimiento->ventas->numerocomprobante;
		}

		return ['numerofactura' => $numeroFactura];
	}

	// Genera datos para reporte de kilos por pedido
	public function generaDatosKiloPedido($tipolistado, $estado, 
												$desdefecha, $hastafecha, 
												$codigodesdetransporte, $codigohastatransporte)
	{
		ini_set('memory_limit', '512M');

		return $this->pedidoQuery->findPorKiloPedido(
			$tipolistado,
			$estado,
			$desdefecha,
			$hastafecha,
			$codigodesdetransporte,
			$codigohastatransporte,
		);
	}
}
