<?php
namespace App\Services\Ventas;

use App\Repositories\Ventas\PedidoRepositoryInterface;
use App\Repositories\Ventas\Pedido_CombinacionRepositoryInterface;
use App\Repositories\Ventas\Pedido_Combinacion_TalleRepositoryInterface;
use App\Repositories\Ventas\Pedido_Combinacion_EstadoRepositoryInterface;
use App\Repositories\Ventas\Ordentrabajo_Combinacion_TalleRepositoryInterface;
use App\Repositories\Ventas\Ordentrabajo_TareaRepositoryInterface;
use App\Repositories\Ventas\OrdentrabajoRepositoryInterface;
use App\Services\Configuracion\ImpuestoService;
use App\Support\Ventas\PuntoventaEmpresaSupport;
use App\Support\Ventas\ClientePoliticaComercialSupport;
use App\Support\Ventas\Ferli\FerliL8AltasBloqueadasSupport;
use App\Support\Ventas\Ferli\OrdentrabajoStockAsociacionSupport;
use App\Support\Ventas\ClienteProvinciaIibbSupport;
use App\Support\Ventas\PedidoPickingFerliSupport;
use App\Support\Ventas\PedidoPrefacturaDescuentoSupport;
use App\Models\Ventas\Cliente_Entrega;
use App\Services\Stock\Articulo_MovimientoService;
use App\Services\Stock\PrecioServiceFerli;
use App\Queries\Ventas\PedidoQueryFerli;
use App\Queries\Ventas\ClienteQueryInterface;
use App\Queries\Ventas\OrdentrabajoQueryInterface;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\Pedido_Combinacion;
use App\Models\Ventas\Ordentrabajo_Combinacion_Talle;
use App\Models\Stock\Articulo;
use App\Models\Stock\Mventa;
use App\Models\Stock\Combinacion;
use App\Models\Stock\Categoria;
use App\Models\Stock\Talle;
use App\Models\Stock\Articulo_Movimiento;
use App\Support\Database\EloquentAuditDeleteSupport;
use App\Models\Stock\Articulo_Movimiento_Talle;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App;
use PDF;
use Auth;
use Exception;

class PedidoServiceFerli 
{
	protected $pedidoRepository;
	protected $pedido_combinacionRepository;
	protected $pedido_combinacion_talleRepository;
	protected $pedido_combinacion_estadoRepository;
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

    public function __construct(PedidoRepositoryInterface $pedidorepository,
    							Pedido_CombinacionRepositoryInterface $pedidocombinacionrepository,
    							Pedido_Combinacion_TalleRepositoryInterface $pedidocombinaciontallerepository,
								Pedido_Combinacion_EstadoRepositoryInterface $pedidocombinacionestadorepository,
    							Ordentrabajo_Combinacion_TalleRepositoryInterface $ordentrabajocombinaciontallerepository,
								Ordentrabajo_TareaRepositoryInterface $ordentrabajotarearepository,
								OrdentrabajoRepositoryInterface $ordentrabajorepository,
								OrdentrabajoQueryInterface $ordentrabajoquery,
								PedidoQueryFerli $pedidoquery,
								PrecioServiceFerli $precioservice,
								ClienteQueryInterface $clientequery,
								ImpuestoService $impuestoservice,
								OrdentrabajoService $ordentrabajoservice,
								Articulo_MovimientoService $articulo_movimientoservice
								)
    {
        $this->pedidoRepository = $pedidorepository;
        $this->pedido_combinacionRepository = $pedidocombinacionrepository;
        $this->pedido_combinacion_talleRepository = $pedidocombinaciontallerepository;
		$this->pedido_combinacion_estadoRepository = $pedidocombinacionestadorepository;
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
    }

	public function leePedido($id)
	{
        $pedido = Pedido::with('pedido_combinaciones')->with('clientes')->find($id);

        if ($pedido === null) {
            throw new \Illuminate\Database\Eloquent\ModelNotFoundException('Registro no encontrado');
        }

        return $pedido;
	}

	public function leePedidosPorEstado($cliente_id, $estado)
	{
		ini_set('memory_limit', '512M');
        ini_set('max_execution_time', '2400');

        //$hay_pedidos = $this->pedidoQuery->first();

		//if (!$hay_pedidos)
		//{
		//	$this->pedidoRepository->sincronizarConAnita();
		//	$this->pedido_combinacionRepository->sincronizarConAnita();
		//	$this->pedido_combinacion_talleRepository->sincronizarConAnita();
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
            foreach($pedido->pedido_combinaciones as $item)
            {
                $pares += $item->cantidad;
				$conteo = $this->conteoEstadoLineaCombinacion($item);
				$qPendiente += $conteo['pendiente'];
				$qProduccion += $conteo['produccion'];
				$qFacturado += $conteo['facturado'];
				$qAnulado += $conteo['anulado'];
            }
			$estadoPedido = $this->etiquetaEstadoDesdeConteo($qPendiente, $qProduccion, $qFacturado, $qAnulado);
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

	public function leePedidosPorEstadoSinPaginar($busqueda)
	{
		ini_set('memory_limit', '512M');
        ini_set('max_execution_time', '2400');

		$pedidos = $this->pedidoQuery->allPedidoIndexSinPaginar($busqueda);

		return $pedidos;
	}

	public function leePedidosPorEstadoPaginando($busqueda)
	{
		ini_set('memory_limit', '512M');
        ini_set('max_execution_time', '2400');

		$pedidos = $this->pedidoQuery->allPedidoIndexPaginando($busqueda);

		return $pedidos;
	}

	public function leePedidosProduccion($cliente_id)
	{
        //$hay_pedidos = $this->pedidoQuery->first();

		//if (!$hay_pedidos)
		//{
			//$this->pedidoRepository->sincronizarConAnita();
			//$this->pedido_combinacionRepository->sincronizarConAnita();
			//$this->pedido_combinacion_talleRepository->sincronizarConAnita();
		//}
		return $this->pedidoQuery->allProduccionIndex($cliente_id);
	}

	/* Lee pedidos pendientes para generacion de OT por articulo / combinacion */
	public function leePedidosPendientesOt($request)
	{
		return $this->pedidoQuery->allPendienteOt($request->articulo_id, $request->combinacion_id);
	}

	// Genera datos para reporte general de pedidos
	public function generaDatosRepGeneralPedidos($tipolistado, $estado, $mventa_id,
												$desdefecha, $hastafecha, 
												$desdevendedor_id, $hastavendedor_id,
												$desdecliente_id, $hastacliente_id,
												$desdearticulo_id, $hastaarticulo_id,
												$desdelinea_id, $hastalinea_id,
												$desdefondo_id, $hastafondo_id)
	{
		ini_set('memory_limit', '512M');
		ini_set('max_execution_time', '2400');

		$data = $this->pedidoQuery->findPorRangoFecha($tipolistado, $mventa_id, $desdefecha, $hastafecha,
									$desdevendedor_id, $hastavendedor_id,
									$desdecliente_id, $hastacliente_id,
									$desdearticulo_id, $hastaarticulo_id,
									$desdelinea_id, $hastalinea_id,
									$desdefondo_id, $hastafondo_id);
		// Arma datos para listado
		switch($tipolistado)
		{
			case 'CLIENTE':
			case 'ARTICULO':
			case 'LINEA':
			case 'VENDEDOR':
			case 'FONDO':
				$datas = [];
				$medidasPorTalle = [];
				$anterId = 0;
				foreach($data as $pedido)
				{
					if ($anterId != $pedido['pedido_combinacion_id'])
					{
						if ($anterId != 0)
						{
							$datas[] = ['numeropedido' => $numeropedido, 
								'estadopedido' => $estadopedido,
								'numeroot' => $numeroot,
								'numeropicking' => $numeropicking,
								'fecha' => $fecha,
								'nombrevendedor' => $nombrevendedor,
								'nombrecliente' => $nombrecliente,
								'codigocliente' => $codigocliente,
								'estadocliente' => $estadocliente,
								'nombrearticulo' => $nombrearticulo,
								'sku' => $sku,
								'combinacion' => $combinacion,
								'nombrefondo' => $nombrefondo,
								'cliente_id' => $cliente_id,
								'vendedor_id' => $vendedor_id,
								'linea_id' => $linea_id,
								'nombrelinea' => $nombrelinea,
								'fondo_id' => $fondo_id,
								'colorfondo_id' => $colorfondo_id,
								'nombrecolorfondo' => $nombrecolorfondo,
								'observacion' => $observacion,
								'articulo_id' => $articulo_id,
								'medidas' => array_values($medidasPorTalle)
							];
						}

						$anterId = $pedido['pedido_combinacion_id'];
						$medidasPorTalle = [];

						$numeropedido = $pedido['pedido_id'];
						[$estadopedido, $numeroot] = $this->estadoOtReporteGeneral($pedido);
						$numeropicking = (int) ($pedido['numeropicking'] ?? 0) ?: '';
						$fecha = $pedido['fecha'];
						$nombrevendedor = $pedido['nombrevendedor'];
						$nombrecliente = $pedido['nombrecliente'];
						$codigocliente = $pedido['codigocliente'];
						$estadocliente = $pedido['estadocliente'];
						$nombrearticulo = $pedido['nombrearticulo'];
						$combinacion = $pedido['nombrecombinacion'];
						$nombrefondo = $pedido['nombrefondo'];
						$cliente_id = $pedido['cliente_id'];
						$vendedor_id = $pedido['vendedor_id'];
						$linea_id = $pedido['linea_id'];
						$nombrelinea = $pedido['nombrelinea'];
						$fondo_id = $pedido['fondo_id'];
						$articulo_id = $pedido['articulo_id'];
						$observacion = $pedido['observacion'];
						$sku = $pedido['sku'];
						$colorfondo_id = $pedido['colorfondo_id'];
						$nombrecolorfondo = $pedido['nombrecolorfondo'];
					}
					elseif ($this->reporteSinOt($numeroot)
						&& ! $this->reporteSinOt($pedido['codigoot'] ?? null)
						&& $estadopedido !== 'ANULADO'
						&& $estadopedido !== 'FACTURADA')
					{
						// El primer talle puede no tener vínculo de OT y otro sí.
						[$estadopedido, $numeroot] = $this->estadoOtReporteGeneral($pedido);
					}

					// Una sola cantidad por talle: hay pedidos con filas duplicadas en
					// pedido_combinacion_talle; sumarlas o repetirlas corre columnas en Excel.
					$claveTalle = (string) $pedido['nombretalle'];
					if ($claveTalle !== '' && ! isset($medidasPorTalle[$claveTalle])) {
						$medidasPorTalle[$claveTalle] = [
							'medida' => $pedido['nombretalle'],
							'cantidad' => $pedido['cantidadportalle'],
						];
					}
				}
				if ($anterId != 0)
				{
					$datas[] = ['numeropedido' => $numeropedido, 
								'estadopedido' => $estadopedido,
								'numeroot' => $numeroot,
								'numeropicking' => $numeropicking,
								'fecha' => $fecha,
								'nombrevendedor' => $nombrevendedor,
								'nombrecliente' => $nombrecliente,
								'codigocliente' => $codigocliente,
								'estadocliente' => $estadocliente,
								'nombrearticulo' => $nombrearticulo,
								'sku' => $sku,
								'combinacion' => $combinacion,
								'nombrefondo' => $nombrefondo,
								'cliente_id' => $cliente_id,
								'vendedor_id' => $vendedor_id,
								'linea_id' => $linea_id,
								'nombrelinea' => $nombrelinea,
								'fondo_id' => $fondo_id,
								'colorfondo_id' => $colorfondo_id,
								'observacion' => $observacion,
								'nombrecolorfondo' => $nombrecolorfondo,
								'articulo_id' => $articulo_id,
								'medidas' => array_values($medidasPorTalle)
							];		
				}
				break;
		}
		// Filtra por estado
		$dataFiltrado = [];
		foreach ($datas as $item)
		{
			$cc = false;
			switch($estado)
			{
				case 'PENDIENTES':
					// Sin OT, sin picking y sin facturar. El picking ya sacó el par de stock.
					if ($item['estadopedido'] == 'PENDIENTE' && $this->reporteSinOt($item['numeroot']))
						$cc = true;
					break;
				case 'EN PRODUCCION':
					if ($item['numeroot'] != '' && $item['numeroot'] != '0' && $item['estadopedido'] != 'FACTURADA' &&
						$item['estadopedido'] != 'TERMINADA')
						$cc = true;
					break;
				case 'TERMINADOS':
					if ($item['estadopedido'] == 'TERMINADA')
						$cc = true;
					break;
				case 'FACTURADOS':
					if ($item['estadopedido'] == 'FACTURADA')
						$cc = true;
					break;
				case 'ANULADOS':
					if ($item['estadopedido'] == 'ANULADO')
						$cc = true;
					break;
				default:
					$cc = true;
			}
			if ($cc)
				$dataFiltrado[] = $item;
		}
		return(['data' => $dataFiltrado]);
	}

	/**
	 * Estado de una línea del reporte general.
	 * Hay OT si está en el talle (ordentrabajo_combinacion_talle) o en la línea (pedido_combinacion.ot_id).
	 *
	 * @return array{0: string, 1: mixed}
	 */
	private function estadoOtReporteGeneral($pedido): array
	{
		if (($pedido['estado'] ?? '') == 'A') {
			$estadopedido = 'ANULADO';
		} else {
			$estadopedido = $this->reporteSinOt($pedido['codigoot'] ?? null) ? 'PENDIENTE' : 'EN PRODUCCION';
		}

		if (! $this->reporteSinOt($pedido['codigoot'] ?? null) && $estadopedido != 'ANULADO') {
			$nombretarea = '';
			$this->ordentrabajoService->traeEstadoOt(
				$pedido['ordentrabajo_id'],
				$pedido['pedido_combinacion_id'],
				$nombretarea
			);

			if ($nombretarea != '') {
				$estadopedido = $nombretarea;
			}
		}

		// Circuito picking stock (sin OT): picking_facturado = ya facturado.
		// Picking preparado y sin facturar no es pendiente: el par ya salió de stock.
		// Misma regla que conteoEstadoLineaCombinacion / cabecera estadopedido.
		if ($estadopedido != 'ANULADO'
			&& ($pedido['picking_facturado'] ?? PedidoPickingFerliSupport::NO_MARCADO)
				=== PedidoPickingFerliSupport::FACTURADO) {
			$estadopedido = 'FACTURADA';
		} elseif ($estadopedido === 'PENDIENTE' && $this->lineaReporteConPicking($pedido)) {
			$estadopedido = 'PICKING';
		}

		return [$estadopedido, $pedido['codigoot'] ?? null];
	}

	/**
	 * @param  array<string, mixed>  $pedido
	 */
	private function lineaReporteConPicking($pedido): bool
	{
		return ($pedido['picking'] ?? PedidoPickingFerliSupport::NO_MARCADO)
			=== PedidoPickingFerliSupport::MARCADO;
	}

	private function reporteSinOt($codigo): bool
	{
		if ($codigo === null) {
			return true;
		}

		$codigo = trim((string) $codigo);

		return $codigo === '' || $codigo === '0' || $codigo === '-1';
	}

	public function generaDatosRepPedido($desdeFecha, $hastaFecha, $desdeVendedor_id, $hastaVendedor_id)
	{
		$data = $this->pedidoQuery->findPorPedido($desdeFecha, $hastaFecha,
								$desdeVendedor_id, $hastaVendedor_id);

		return($data);
	}
	// Genera datos para reporte de consumo de materiales

	public function generaDatosRepConsumoMateriales($tipolistado, $estado,
												$tipocapellada, $tipoavio,
												$desdefecha, $hastafecha, 
												$desdecliente_id, $hastacliente_id,
												$desdearticulo_id, $hastaarticulo_id,
												$desdelinea_id, $hastalinea_id,
												$desdecolor_id, $hastacolor_id,
												$desdematerialcapellada_id, $hastamaterialcapellada_id,
												$desdematerialavio_id, $hastamaterialavio_id)
	{
		switch($tipolistado)
		{
		case 'CAPELLADA':
			$data = $this->pedidoQuery->findPorMaterialCapellada($tipolistado, 
								$tipocapellada, 
								$desdefecha, $hastafecha,
								$desdecliente_id, $hastacliente_id,
								$desdearticulo_id, $hastaarticulo_id,
								$desdelinea_id, $hastalinea_id,
								$desdecolor_id, $hastacolor_id,
								$desdematerialcapellada_id, $hastamaterialcapellada_id);
			break;
		case 'AVIO':
			$data = $this->pedidoQuery->findPorMaterialAvio($tipolistado, 
								$tipoavio, 
								$desdefecha, $hastafecha,
								$desdecliente_id, $hastacliente_id,
								$desdearticulo_id, $hastaarticulo_id,
								$desdelinea_id, $hastalinea_id,
								$desdecolor_id, $hastacolor_id,
								$desdematerialavio_id, $hastamaterialavio_id);
			break;
		}
		$datas = [];
		$medidas = [];
		$anterId = 0;
		$anterMaterialId = 0;
		$anterColor = '';
		$anterTipo = 'A';
		foreach($data as $pedido)
		{
			if ($anterId != $pedido['pedido_combinacion_id'] || 
				$anterMaterialId != $pedido['materialcapellada_id'] ||
				ord($anterTipo) != ord($pedido['tipo']) ||
				$anterColor != $pedido['nombrecolor'])
			{
				if ($anterId != 0)
				{
					$datas[] = ['numeropedido' => $numeropedido, 
						'estadopedido' => $estadopedido,
						'numeroot' => $numeroot,
						'fecha' => $fecha,
						'nombrevendedor' => $nombrevendedor,
						'nombrecliente' => $nombrecliente,
						'codigocliente' => $codigocliente,
						'nombrearticulo' => $nombrearticulo,
						'sku' => $sku,
						'combinacion' => $combinacion,
						'nombrefondo' => $nombrefondo,
						'cliente_id' => $cliente_id,
						'vendedor_id' => $vendedor_id,
						'linea_id' => $linea_id,
						'fondo_id' => $fondo_id,
						'articulo_id' => $articulo_id,
						'nombrematerialcapellada' => $nombrematerialcapellada,
						'materialcapellada_id' => $materialcapellada_id,
						'nombrematerialavio' => $nombrematerialavio,
						'materialavio_id' => $materialavio_id,
						'nombrecolor' => $nombrecolor,
						'tipo' => $tipo,
						'medidas' => $medidas
					];
				}

				$anterId = $pedido['pedido_combinacion_id'];
				$anterMaterialId = $pedido['materialcapellada_id'];
				$anterColor = $pedido['nombrecolor'];
				$anterTipo = $pedido['tipo'];

				$medidas = [];

				$numeropedido = $pedido['pedido_id'];
				$estadopedido = $pedido['codigoot'] != '' ? 'EN PRODUCCION' : 'PENDIENTE';

				$factura = $this->ordentrabajoService->otFacturada(0, $pedido['ot_id'], $pedido['pedido_combinacion_id']);

				if ($factura['numerofactura'] != -1 && $factura['numerofactura'] != -2 && $factura['numerofactura'] != -3)
					$estadopedido = "FACTURADA";
				else
				{
					// Busca tareas para definir el estado real
					if ($pedido['codigoot'] != '')
					{
						$this->ordentrabajoService->traeEstadoOt($pedido['ordentrabajo_id'], $pedido['pedido_combinacion_id'], 
																$nombretarea);

						if ($nombretarea != '')
							$estadopedido = $nombretarea;
					}
				}

				$numeroot = $pedido['codigoot'];
				$fecha = $pedido['fecha'];
				$nombrevendedor = $pedido['nombrevendedor'];
				$nombrecliente = $pedido['nombrecliente'];
				$codigocliente = $pedido['codigocliente'];
				$nombrearticulo = $pedido['nombrearticulo'];
				$combinacion = $pedido['nombrecombinacion'];
				$nombrefondo = $pedido['nombrefondo'];
				$cliente_id = $pedido['cliente_id'];
				$vendedor_id = $pedido['vendedor_id'];
				$linea_id = $pedido['linea_id'];
				$fondo_id = $pedido['fondo_id'];
				$articulo_id = $pedido['articulo_id'];
				$sku = $pedido['sku'];
				if ($tipolistado == 'CAPELLADA')
				{
					$nombrematerialcapellada = $pedido['nombrematerialcapellada'];
					$materialcapellada_id = $pedido['materialcapellada_id'];
				}
				else
					$nombrematerialcapellada = $materialcapellada_id = '';

				if ($tipolistado == 'AVIO')
				{ 
					$nombrematerialavio = $pedido['nombrematerialavio'];
					$materialavio_id = $pedido['materialavio_id'];
				}
				else	
					$nombrematerialavio = $materialavio_id = '';

				$nombrecolor = $pedido['nombrecolor'];
				$tipo = $pedido['tipo'];
			}
			$consumo = 0;
			// Calcula el consumo
			calculaConsumo($consumo, $pedido['nombretalle'], $pedido['cantidadportalle'], 
							$pedido['consumo1'], $pedido['consumo2'], 
							$pedido['consumo3'], $pedido['consumo4']);

			
			$medidas[] = ['medida' => $pedido['nombretalle'], 'cantidad' => $pedido['cantidadportalle'], 
							'consumo' => $consumo];
		}
		if ($anterId != 0)
		{
			$datas[] = ['numeropedido' => $numeropedido, 
						'estadopedido' => $estadopedido,
						'numeroot' => $numeroot,
						'fecha' => $fecha,
						'nombrevendedor' => $nombrevendedor,
						'nombrecliente' => $nombrecliente,
						'codigocliente' => $codigocliente,
						'nombrearticulo' => $nombrearticulo,
						'sku' => $sku,
						'combinacion' => $combinacion,
						'nombrefondo' => $nombrefondo,
						'cliente_id' => $cliente_id,
						'vendedor_id' => $vendedor_id,
						'linea_id' => $linea_id,
						'fondo_id' => $fondo_id,
						'articulo_id' => $articulo_id,
						'nombrematerialcapellada' => $nombrematerialcapellada,
						'materialcapellada_id' => $materialcapellada_id,
						'nombrematerialavio' => $nombrematerialavio,
						'materialavio_id' => $materialavio_id,
						'nombrecolor' => $nombrecolor,
						'tipo' => $tipo,
						'medidas' => $medidas
					];		
		}

		// Filtra por estado
		$dataFiltrado = [];
		foreach ($datas as $item)
		{
			$cc = false;
			switch($estado)
			{
				case 'PENDIENTES':
					if ($item['numeroot'] == '' || $item['numeroot'] == '0' || $item['numeroot'] == '-1')
						$cc = true;
					break;
				case 'EN PRODUCCION':
					if ($item['numeroot'] != '' && $item['numeroot'] != '0' && $item['numeroot'] != '-1')
						$cc = true;
					break;
				case 'TERMINADOS':
					if ($item['estadopedido'] == 'TERMINADA')
						$cc = true;
					break;
				case 'FACTURADOS':
					if ($item['estadopedido'] == 'FACTURADA')
						$cc = true;
					break;
				default:
					$cc = true;
			}
			if ($cc)
				$dataFiltrado[] = $item;
		}

		return(['data' => $dataFiltrado]);
	}

	public function listarPedido($id)
	{
	  	ini_set('memory_limit', '512M');

		$data = $this->pedidoQuery->leePedidoporId($id);
		$pedido = $data[0];
		$nombreCliente = preg_replace('/[^\w\-]+/', '_', (string) optional($pedido->clientes)->nombre);
		$nombre_pdf = 'pedido-'.$id.'-'.$nombreCliente;

		$view =  \View::make('exports.ventas.pedido_ferli', compact('pedido'))
			    ->render();
		$path = storage_path('pdf/pedido');
		if (! is_dir($path)) {
			mkdir($path, 0775, true);
		}

        $pdf = App::make('dompdf.wrapper');
        $pdf->loadHTML($view)->save($path.'/'.$nombre_pdf.'.pdf');
        $pdf->download($nombre_pdf.'.pdf');

		return response()->download($path.'/'.$nombre_pdf.'.pdf');
	}

	public function listarPreFactura($id, $items_id, $descuentoLinea = null)
	{
		$data = $this->pedidoQuery->leePedidoporId($id);
		$pedido = $data[0];
		$itemsId = explode(',', (string) $items_id);

		return $this->emitirPreFactura($pedido, $itemsId, PedidoPrefacturaDescuentoSupport::normalizar($descuentoLinea));
	}

	/**
	 * Misma pre-factura del pedido, con las líneas tildadas del picking.
	 * Un solo cliente. Si hay varios pedidos, el encabezado los lista.
	 *
	 * @param  list<int|string>  $ids
	 */
	public function listarPreFacturaPicking(array $ids, $descuentoLinea = null, int $pickingCodigo = 0)
	{
		$ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id) => $id > 0)));
		if ($ids === []) {
			return redirect()->route('picking_pedido')->with('error', 'Seleccione al menos una línea para la pre-factura.');
		}

		$lineas = Pedido_Combinacion::query()
			->with([
				'articulos:id,sku,descripcion,impuesto_id',
				'combinaciones:id,codigo,nombre',
				'modulos:id,nombre',
				'pedido_combinacion_talles',
				'pedidos:id,codigo,cliente_id,leyenda',
			])
			->whereIn('id', $ids)
			->get();

		if ($lineas->count() !== count($ids)) {
			return redirect()->route('picking_pedido')->with('error', 'Hay líneas que ya no están en el pedido.');
		}

		$clienteIds = $lineas->map(fn ($linea) => (int) ($linea->pedidos->cliente_id ?? 0))->unique()->values();
		if ($clienteIds->count() !== 1 || (int) $clienteIds->first() <= 0) {
			return redirect()->route('picking_pedido')->with('error', 'La pre-factura es de un solo cliente. Seleccioná líneas del mismo cliente.');
		}

		$pedidoId = (int) $lineas->first()->pedido_id;
		$data = $this->pedidoQuery->leePedidoporId($pedidoId);
		$pedido = $data[0] ?? null;
		if (! $pedido) {
			$pedido = Pedido::query()
				->with(['clientes:id,codigo,nombre', 'mventas:id,nombre', 'transportes:id,nombre'])
				->find($pedidoId);
		}
		if (! $pedido) {
			return redirect()->route('picking_pedido')->with('error', 'Pedido inexistente.');
		}

		$pedido->setRelation('pedido_combinaciones', $lineas->values());

		$codigos = $lineas
			->map(fn ($linea) => trim((string) ($linea->pedidos->codigo ?? $linea->pedido_id)))
			->filter(static fn ($codigo) => $codigo !== '')
			->unique()
			->values();
		$pedidosEtiqueta = $codigos->count() > 1 ? $codigos->implode(', ') : '';

		if ($pickingCodigo <= 0) {
			$lineas->load('pickingCabecera:id,codigo');
			$codigosPicking = $lineas
				->map(fn ($linea) => (int) ($linea->pickingCabecera->codigo ?? 0))
				->unique()
				->filter(static fn (int $codigo) => $codigo > 0)
				->values();
			if ($codigosPicking->count() === 1) {
				$pickingCodigo = (int) $codigosPicking->first();
			}
		}

		return $this->emitirPreFactura($pedido, $ids, PedidoPrefacturaDescuentoSupport::normalizar($descuentoLinea), $pickingCodigo, $pedidosEtiqueta);
	}

	/**
	 * @param  list<int|string>  $itemsId
	 */
	private function emitirPreFactura($pedido, array $itemsId, $descuentoLinea = null, int $pickingCodigo = 0, string $pedidosEtiqueta = '')
	{
		ini_set('memory_limit', '512M');
		$descuentoLinea = PedidoPrefacturaDescuentoSupport::normalizar($descuentoLinea);

		$id = $pedido->id;
		$nombreCliente = preg_replace('/[^\w\-]+/', '_', (string) optional($pedido->clientes)->nombre);
		$nombre_pdf = ($pickingCodigo > 0 ? 'prefactura-picking-'.$pickingCodigo.'-' : 'pedido-'.$id.'-').$nombreCliente;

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
		foreach($pedido->pedido_combinaciones as $pedidoitem)
		{
			$articulo = Articulo::where('id',$pedidoitem->articulo_id)->first();

			if ($articulo && in_array($pedidoitem->id, $itemsId))
			{
			  	foreach($pedidoitem->pedido_combinacion_talles as $item)
				{
					$talle = Talle::find($item->talle_id);

					$precio = $this->precioService->
                                        asignaPrecio($articulo->id, $pedidoitem->combinacion_id, $talle->id, Carbon::now());
					$precio = PedidoPickingFerliSupport::preferirPrecioTallePedido($precio, $item->precio);

					if ($descuentoLinea > 0)
						$precioArticulo = $precio[0]['precio'] * (1 - ($descuentoLinea / 100));
					else
						$precioArticulo = $precio[0]['precio'];			
					
                    for ($i = 0, $flEncontro = false; $i < count($tblImpuesto); $i++)
                    {
                    	if ($tblImpuesto[$i]['precio'] == $precioArticulo &&
                    		$tblImpuesto[$i]['sku'] == $articulo->sku &&
                    		$tblImpuesto[$i]['combinacion_id'] == $pedidoitem->combinacion_id)
                    	{
                    		$flEncontro = true;
                    		break;
                    	}
                    }
                    if (!$flEncontro)
                   	{
						$tblImpuesto[] = ["sku" => $articulo->sku,
								"descripcion" => $articulo->descripcion,
				  				"combinacion_id" => $pedidoitem->combinacion_id,
				  				"cantidad" => $item->cantidad,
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
		}
		// Arma datos del cliente (empresa = sucursal de facturación del usuario)
		$entregaPrefactura = null;
		if ((int) ($pedido->cliente_entrega_id ?? 0) > 0) {
			$entregaPrefactura = Cliente_Entrega::query()->find((int) $pedido->cliente_entrega_id);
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

		$view =  \View::make('exports.ventas.prefactura', compact(
				'pedido', 'itemsId', 'conceptosTotales', 'tblImpuesto', 'pickingCodigo', 'pedidosEtiqueta'
			))->render();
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
	  	$pedido_combinacion = $this->pedido_combinacionRepository->findOrFail($id);

		// Si el pedido estaba en stock borra el movimiento
		$flBorraStock = false;
		if ($pedido_combinacion->cliente_id == config("consprod.CLIENTE_STOCK"))
			$flBorraStock = true;

		$orden = 0;
		if ($pedido_combinacion)
		{
		  	// Trae numero de item para grabar en Anita
		  	$orden = $pedido_combinacion->numeroitem;

		  	$data = [];
		  	if ($pedido_combinacion->estado == 'A')
			{
			  	$nuevoestado = ' ';
			  	$estado = 'recuperado';
			}
			else
			{
			  	$nuevoestado = 'A';
			  	$estado = 'anulado';
			}
			$data = ['estado' => $nuevoestado];

			DB::beginTransaction();
			try {
				$pedido = $this->pedido_combinacionRepository->updatePorId($data, $id);
			
				if ($pedido)
				{
					// Si tiene cliente actualiza la OT
					if ($cliente_id)
					{
						// Actualiza la OT
						$ot = $this->ordentrabajoQuery->leeOrdenTrabajoPorCodigo($codigoot);

						if ($ot)
						{
							// Crea el vínculo si todavía no existe. Si no, al guardar el pedido
							// los talles quedan con el cliente de la cabecera y el alta no se ve en stock.
							$this->reasignarClienteOtDelRenglon($ot->id, (int) $id, (int) $cliente_id);

							if ($cliente_id == config("consprod.CLIENTE_STOCK"))
							{
								$articulo = Articulo::where('id', $pedido_combinacion->articulo_id)->first();
								
								// Lee la combinacion
								$combinacion = Combinacion::find($pedido_combinacion->combinacion_id);

								// Por ahora queda en deposito 1 al reasignar a cliente stock
								if ($articulo && $combinacion)
									$this->generaMovimientoStock(Carbon::now(), $pedido_combinacion, $ot, 
										$articulo, $combinacion, 0, 1);
							}
							if ($flBorraStock)
								$this->articulo_movimientoService->deletePorPedido_combinacionId($pedido_combinacion->id);
						}
					}
					// Graba estado
					$pedido_combinacion_estado = $this->pedido_combinacion_estadoRepository->create([
						'pedido_combinacion_id' => $pedido_combinacion->id,
						'motivocierrepedido_id' => $motivocierrepedido_id,
						'cliente_id' => $cliente_id,
						'estado' => $nuevoestado,
						'observacion' => $estado
					]);
				}
				DB::commit();
			} catch (\Exception $e) {
				DB::rollback();
				return $e->getMessage();
				$estado = 'error';
			}
			
			return(['retorno'=>$estado]);
		}
		else
			return(['retorno'=>'error']);
	}

	public function guardaPedido($data, $funcion, $id = null)
	{
	  	ini_set('memory_limit', '512M');

		$cliente = $this->clienteQuery->traeClienteporId($data['cliente_id']);

		if (! $cliente) {
			return ['error' => 'Cliente inexistente'];
		}

		// 350 renglones × ~23 campos queda bajo max_input_vars (10000). Por encima PHP descarta campos y el pedido se graba incompleto.
		$cantidadItems = is_array($data['articulos_id'] ?? null) ? count($data['articulos_id']) : 0;
		if ($cantidadItems > 350) {
			return ['error' => 'No puede generar pedidos con más de 350 ítems'];
		}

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

		$data['estado'] = '0';
		$data['tipo'] = 'PED';
		$data['letra'] = $cliente->condicionivas->letra;
		$data['sucursal'] = $data['mventa_id'];
		$data['usuario_id'] = Auth::user()->id;
		$data['descuentointegrado'] = ' ';

		if (!array_key_exists('leyenda',$data))
			$data['leyenda'] = ' ';

		// Hidden vacío o "0" no puede ir al FK fk_pedido_transporte.
		$transporteId = (int) ($data['transporte_id'] ?? 0);
		$data['transporte_id'] = $transporteId > 0 ? $transporteId : null;

		DB::beginTransaction();

		try 
		{
			if ($funcion == 'create')
			{
				$id = $this->pedidoRepository->all()->last()->id;

				$data['codigo'] = $id + 1;
				$data['nro'] = 0;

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
				$data['pedido_id'] = ($funcion == 'update' ? $id : $pedido->id);
				// Borra los registros de movimientos antes de grabar nuevamente
				$ot_stock_id = [];
				$deposito_ids = [];
				if ($funcion == 'update')
				{
					foreach($data['ids'] as $pedido_combinacion_id)
					{
						// Si no tiene referencia verifica si existe igual
						$ped = $this->pedido_combinacionRepository->findPorPedidoCombinacionId($pedido_combinacion_id);
						if (count($ped) > 0)
						{
							if ($ped[0]->ordentrabajo_stock_id != '')
							{
								$ot_stock_id[] = $ped[0]->ordentrabajo_stock_id;
								$deposito_ids[] = $ped[0]->deposito_id;
							}
							else
							{
								$ot_stock_id[] = 0;
								$deposito_ids[] = 0;
							}
						}
						else
						{
							$ot_stock_id[] = 0;
							$deposito_ids[] = 0;
						}
					}
					//$this->pedido_combinacionRepository->deleteporpedido($data['pedido_id']);
					// si es update busca si hay registros borrados
					$pedido_combinacion = $this->pedido_combinacionRepository->findPorPedidoId($id);
					$idsFormulario = array_map('intval', $data['ids'] ?? []);
					foreach($pedido_combinacion as $idPedidoCombinacion)
					{
						if (in_array((int) $idPedidoCombinacion->id, $idsFormulario, true)) {
							continue;
						}
						if ($this->lineaEstaFacturada($idPedidoCombinacion)) {
							DB::rollback();
							return ['error' => 'No se puede borrar la línea '.$idPedidoCombinacion->numeroitem.' del pedido: ya está facturada'];
						}
						$this->eliminarLineaPedidoYDependencias($idPedidoCombinacion);
					}
				}
				$articulos = $data['articulos_id'];
				$combinaciones = $data['combinaciones_id'];
				$modulos = $data['modulos_id'];
				$numeroitems = $data['items'];
				$cantidades = $data['cantidades'];
				$precios = $data['precios'];
				$listaprecios = $data['listasprecios_id'];
				$incluyeimpuestos = $data['incluyeimpuestos'];
				$monedas = $data['monedas_id'];
				$descuentos = $data['descuentos'];
				$loteids = $data['loteids'];
				$medidas = $data['medidas'];
				$observaciones = $data['observaciones'];
				$ids = $data['ids'];
				$ot_ids = $data['ot_ids'];
				$ot_stock_ids = $ot_stock_id;
				for ($i_comb = 0; $i_comb < count($articulos); $i_comb++) 
				{
					if ($articulos[$i_comb] != '') 
					{
						// Lee el articulo
						$articulo = Articulo::select('id','categoria_id','subcategoria_id','linea_id','impuesto_id')->
									where('id',$articulos[$i_comb])->first();
						$categoria_id = $subcategoria_id = $linea_id = NULL;
						$categoria_codigo = ' ';
						if ($articulo)
						{
							$categoria_id = $articulo->categoria_id;
							$subcategoria_id = $articulo->subcategoria_id;
							$linea_id = $articulo->linea_id;

							if ($articulo->impuesto_id == NULL)
							{
								DB::rollback();
								return ['error' => 'El Artículo '.$articulo->sku.' no tiene impuestos cargados'];
							}

							$categoria = Categoria::where('id' , $articulo->categoria_id)->first();
							if ($categoria)
								$categoria_codigo = $categoria->codigo;
						}
						$ordentrabajo = '';
						if ($funcion == 'create' || $ids[$i_comb] < 1 || $ids[$i_comb] == null)
						{
							$ot_ids[$i_comb] = -1;
							$data['nro_orden'] = -1;
							// Guarda item
							$pedido_combinacion = $this->pedido_combinacionRepository->create(
								$data,
								$data['pedido_id'],
								$articulos[$i_comb],
								$combinaciones[$i_comb],
								$numeroitems[$i_comb],
								$modulos[$i_comb],
								str_replace(',','',$cantidades[$i_comb]),
								str_replace(',','',$precios[$i_comb]),
								($listaprecios[$i_comb] == 0 ? 1 : $listaprecios[$i_comb]),
								($incluyeimpuestos[$i_comb] == null || $incluyeimpuestos[$i_comb] == 'NaN' ? 'N' : $incluyeimpuestos[$i_comb]),
								($monedas[$i_comb] == null || $monedas[$i_comb] == 'NaN' ? '1' : $monedas[$i_comb]),
								$descuentos[$i_comb],
								$categoria_id,
								$subcategoria_id,
								$linea_id,
								$ot_ids[$i_comb],
								$observaciones[$i_comb],
								$medidas[$i_comb],
								$loteids[$i_comb] == 0 ? null : $loteids[$i_comb],
								$funcion
								);
							if ($ids[$i_comb] < 1 || $ids[$i_comb] == null)
								$ids[$i_comb] = $pedido_combinacion->id;
						}
						else
						{
							// Lee la OT
							if (!isset($ot_ids[$i_comb]))
								$ot_ids[$i_comb] = 0;

							if ($ot_ids[$i_comb] > 0)
							{
								$ordentrabajo = $this->ordentrabajoQuery->leeOrdenTrabajo($ot_ids[$i_comb]);
								// pasa nro. de orden para anita
								if ($ordentrabajo)
									$data['nro_orden'] = $ordentrabajo->codigo ?? -1;
								else
									$data['nro_orden'] = -1;
							}
							else
								$data['nro_orden'] = -1;

							if (!isset($precios[$i_comb]))
								$precios[$i_comb] = 0;
							if (!isset($cantidades[$i_comb]))
							{
								$cantidades[$i_comb] = 0;

								// Abre medidas de cada item
								$jtalles = json_decode($medidas[$i_comb]);
								if ($jtalles != null)
								{
									foreach ($jtalles as $value)
									{
										if ($value->cantidad > 0)
										{
											$cantidades[$i_comb] += $value->cantidad;
											$precios[$i_comb] = $value->precio;
										}
									}
								}
							}
							if (!isset($numeroitems[$i_comb]))
								$numeroitems[$i_comb] = 0;

							if (!isset($observaciones[$i_comb]))
								$observaciones[$i_comb] = '';

							// Actualiza el item
							$pedido_combinacion = $this->pedido_combinacionRepository->update(
								$data['pedido_id'],
								$articulos[$i_comb],
								$combinaciones[$i_comb],
								$numeroitems[$i_comb],
								$modulos[$i_comb],
								str_replace(',','',$cantidades[$i_comb]),
								str_replace(',','',$precios[$i_comb]),
								($listaprecios[$i_comb] == 0 ? 1 : $listaprecios[$i_comb]),
								($incluyeimpuestos[$i_comb] == null || $incluyeimpuestos[$i_comb] == 'NaN' ? 'N' : $incluyeimpuestos[$i_comb]),
								($monedas[$i_comb] == null || $monedas[$i_comb] == 'NaN' ? '1' : $monedas[$i_comb]),
								$descuentos[$i_comb],
								$categoria_id,
								$subcategoria_id,
								$linea_id,
								$ot_ids[$i_comb],
								$observaciones[$i_comb],
								$loteids[$i_comb] == 0 ? null : $loteids[$i_comb],
								$ids[$i_comb]);

								// si devolvio true lee nuevamente el registro
							if ($pedido_combinacion)
							{
								$pedido_combinacion = $this->pedido_combinacionRepository->find($ids[$i_comb]);
							}
						}
						$clienteot_id = $data['cliente_id'];
						if ($funcion == 'update' && ($ot_ids[$i_comb] ?? 0) > 0)
						{
							// La anulación (STOCK u otro cliente) manda sobre la cabecera.
							// Si no, un guardado posterior vuelve a dejar la OT a nombre del cliente original.
							$clienteReasignado = $this->clienteReasignadoDelRenglon((int) ($ids[$i_comb] ?? 0));
							if ($clienteReasignado > 0) {
								$clienteot_id = $clienteReasignado;
							} else {
								$pedido_combinacion_talle = $this->pedido_combinacion_talleRepository
																->findporpedido_combinacion($ids[$i_comb]);

								if (count($pedido_combinacion_talle) > 0)
								{
									$ordentrabajo_combinacion_talle = $this->ordentrabajo_combinacion_talleRepository
																->findPorPedidoCombinacionTalleId($pedido_combinacion_talle[0]->id);

									if (count($ordentrabajo_combinacion_talle) > 0)
										$clienteot_id = $ordentrabajo_combinacion_talle[0]->cliente_id;
								}
							}
						}

						// OT ya leída en update; en create solo si hace falta
						if (($ot_ids[$i_comb] ?? 0) > 0 && ! is_object($ordentrabajo)) {
							$ordentrabajo = $this->ordentrabajoQuery->leeOrdenTrabajo($ot_ids[$i_comb]);
						}

						$combinacion = Combinacion::find($combinaciones[$i_comb]);

						// Sync talles por talle_id (no borrar/recrear): preserva IDs y OCT
						$jtalles = json_decode($medidas[$i_comb]);
						$medidasSync = [];
						if ($jtalles != null) {
							foreach ($jtalles as $value) {
								$talleId = (int) ($value->talle_id ?? 0);
								if ($talleId <= 0 || isset($medidasSync[$talleId]) || ! ($value->cantidad > 0)) {
									continue;
								}
								$precio = $this->precioService->asignaPrecio(
									$articulos[$i_comb],
									$combinaciones[$i_comb],
									$talleId,
									Carbon::now()
								);
								$precio = PedidoPickingFerliSupport::preferirPrecioTallePedido(
									$precio,
									$value->precio ?? 0
								);
								$medidasSync[$talleId] = [
									'talle_id' => $talleId,
									'cantidad' => $value->cantidad,
									'precio' => $precio[0]['precio'],
								];
							}
						}

						if ($funcion == 'update' && (int) ($ids[$i_comb] ?? 0) > 0) {
							$lineaPicking = Pedido_Combinacion::query()->find((int) $ids[$i_comb]);
							if ($lineaPicking) {
								$nuevaCantPares = 0.0;
								foreach ($medidasSync as $filaMedida) {
									$nuevaCantPares += (float) ($filaMedida['cantidad'] ?? 0);
								}
								$errorPicking = PedidoPickingFerliSupport::errorSiCambiaCantidadConPickingPreparada(
									$lineaPicking,
									$nuevaCantPares,
									$medidasSync
								);
								if ($errorPicking !== null) {
									throw new Exception($errorPicking);
								}
							}
						}

						$contextoOt = null;
						if ($funcion == 'update' && ($ot_ids[$i_comb] ?? 0) > 0 && is_object($ordentrabajo)) {
							if (! isset($ot_stock_ids[$i_comb])) {
								$ot_stock_ids[$i_comb] = 0;
							}
							$contextoOt = [
								'ordentrabajo_id' => $ordentrabajo->id,
								'cliente_id' => $clienteot_id,
								'usuario_id' => $data['usuario_id'],
								'estado' => $data['estado'],
								'ordentrabajo_stock_id' => $ot_stock_ids[$i_comb],
							];
						}

						$syncTalles = $this->pedido_combinacion_talleRepository->sincronizarMedidas(
							(int) $ids[$i_comb],
							array_values($medidasSync),
							$contextoOt
						);
						if (! $syncTalles['grabo'])
						{
							$item = $i_comb + 1;
							throw new Exception('El item '.$item.' no tiene talles');
						}

						$this->alinearPrecioLineaConTalles($pedido_combinacion, $medidasSync);

						// Graba stock si el cliente es el correspondiente
						if (!isset($ot_stock_ids[$i_comb]))
							$ot_stock_ids[$i_comb] = 0;
						if (($ot_stock_ids[$i_comb] > 0 || $clienteot_id == config("consprod.CLIENTE_STOCK")) &&
							is_object($ordentrabajo))
						{
							if ($ot_stock_ids[$i_comb] > 0) {
								OrdentrabajoStockAsociacionSupport::assertCoincideConOtStock(
									(string) $ot_stock_ids[$i_comb],
									(int) $articulo->id,
									(int) $combinacion->id
								);
								$this->generaMovimientoStock($data['fecha'], $pedido_combinacion, 
														$ordentrabajo, $articulo, $combinacion,
														$ot_stock_ids[$i_comb], $deposito_ids[$i_comb]);
							}
							else
								$this->generaMovimientoStock($data['fecha'], $pedido_combinacion, 
														$ordentrabajo, $articulo, $combinacion, 0, 0);
						}
					}
				}
			}
			DB::commit();
		} catch (\Exception $e) 
		{
			DB::rollback();

			return ['error' => $e->getMessage()];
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
			$pedidoCombinacionId = (int) ($data['pedido_combinacion_id'] ?? 0);
			$ordentrabajoId = (int) ($data['ordentrabajo_id'] ?? 0);

			if ($funcion == 'update' && $pedidoCombinacionId > 0 && $ordentrabajoId > 0)
			{
				$ordentrabajo_combinacion_talle = $this->ordentrabajo_combinacion_talleRepository
													   ->findPorOrdenTrabajoId($ordentrabajoId);

				if ($ordentrabajo_combinacion_talle)
					$ordentrabajo_stock_id = $ordentrabajo_combinacion_talle[0]->ordentrabajo_stock_id;
			}

			$jtalles = json_decode($data['data']);
			$medidasSync = [];
			if (is_array($jtalles) || is_object($jtalles)) {
				foreach ($jtalles as $value) {
					$talleId = (int) ($value->talle_id ?? 0);
					$cantidadTalle = (float) ($value->cantidad ?? 0);
					if ($talleId <= 0 || $cantidadTalle <= 0 || isset($medidasSync[$talleId])) {
						continue;
					}
					$medidasSync[$talleId] = [
						'talle_id' => $talleId,
						'cantidad' => $cantidadTalle,
						'precio' => $value->precio ?? 0,
					];
				}
			}

			$clienteLineaId = (int) ($data['cliente_id'] ?? 0);
			$clienteReasignado = $this->clienteReasignadoDelRenglon($pedidoCombinacionId);
			if ($clienteReasignado > 0) {
				$clienteLineaId = $clienteReasignado;
			}

			if ($funcion == 'update' && $pedidoCombinacionId > 0) {
				$lineaPicking = Pedido_Combinacion::query()->find($pedidoCombinacionId);
				if ($lineaPicking) {
					$nuevaCantPares = 0.0;
					foreach ($medidasSync as $filaMedida) {
						$nuevaCantPares += (float) ($filaMedida['cantidad'] ?? 0);
					}
					$errorPicking = PedidoPickingFerliSupport::errorSiCambiaCantidadConPickingPreparada(
						$lineaPicking,
						$nuevaCantPares,
						$medidasSync
					);
					if ($errorPicking !== null) {
						throw new Exception($errorPicking);
					}
				}
			}

			$contextoOt = null;
			if ($funcion == 'update' && $ordentrabajoId > 0) {
				$contextoOt = [
					'ordentrabajo_id' => $ordentrabajoId,
					'cliente_id' => $clienteLineaId,
					'usuario_id' => $data['usuario_id'],
					'estado' => '',
					'ordentrabajo_stock_id' => $ordentrabajo_stock_id,
				];
			}

			$syncTalles = $this->pedido_combinacion_talleRepository->sincronizarMedidas(
				$pedidoCombinacionId,
				array_values($medidasSync),
				$contextoOt
			);
			$totPares = $syncTalles['total_pares'];

			$pedidoCombinacion = $this->pedido_combinacionRepository->find($pedidoCombinacionId);
			$this->alinearPrecioLineaConTalles($pedidoCombinacion, $medidasSync);

			if ($funcion == 'update' && $ordentrabajoId > 0 && (int) $ordentrabajo_stock_id > 0) {
				$errorStock = PedidoPickingFerliSupport::errorSiConsumoOtStockSuperaSaldo(
					$pedidoCombinacionId,
					(string) $ordentrabajo_stock_id,
					(float) $totPares
				);
				if ($errorStock !== null) {
					throw new Exception($errorStock);
				}
			}

			// Stock: rearmar AMT de talles vigentes (los quitados ya se borraron en el sync)
			$esStock = $ordentrabajo_stock_id != 0 || $clienteLineaId == (int) config('consprod.CLIENTE_STOCK');
			if ($funcion == 'update' && $ordentrabajoId > 0 && $esStock) {
				$pctIds = $syncTalles['talles']->pluck('id')->all();
				if ($pctIds !== []) {
					EloquentAuditDeleteSupport::each(
						Articulo_Movimiento_Talle::query()->whereIn('pedido_combinacion_talle_id', $pctIds)
					);
				}
				foreach ($syncTalles['talles'] as $pct) {
					$this->articulo_movimientoService->guardaArticuloMovimientoTalle($pedidoCombinacionId, [
						'pedido_combinacion_talle_id' => $pct->id,
						'talle_id' => $pct->talle_id,
						'cantidad' => $pct->cantidad,
						'precio' => $pct->precio,
					]);
				}
			}

			// Actualiza cantidad de pares en pedido_combinacion
			$this->pedido_combinacionRepository->updatePorId(['cantidad' => $totPares], $pedidoCombinacionId);
			
			// Actualiza cantidad de pares en articulo_movimiento
			if ($esStock)
				$this->articulo_movimientoService->guardaArticuloMovimientoPorPedidoCombinacionId($pedidoCombinacionId, ['cantidad' => $totPares]);
			
			DB::commit();
		} catch (\Throwable $e) 
		{
			DB::rollback();
			\Log::error('guardaPedido Ferli falló', [
				'pedido_id' => $id,
				'mensaje' => $e->getMessage(),
			]);

			return ['error' => $e->getMessage()];
		}
	}

	public function borraPedido($id)
	{
		$pedido = Pedido::query()->with('pedido_combinaciones')->find($id);
		if (! $pedido) {
			return false;
		}

		foreach ($pedido->pedido_combinaciones as $linea) {
			if ($this->lineaEstaFacturada($linea)) {
				return false;
			}
		}

		DB::beginTransaction();
		try {
			foreach ($pedido->pedido_combinaciones as $linea) {
				$this->eliminarLineaPedidoYDependencias($linea);
			}

			if (! $this->pedidoRepository->delete($id)) {
				DB::rollback();
				return false;
			}

			DB::commit();
			return true;
		} catch (\Exception $e) {
			DB::rollback();
			\Log::error('borraPedido Ferli falló', [
				'pedido_id' => $id,
				'mensaje' => $e->getMessage(),
			]);

			return false;
		}
	}

	/**
	 * Línea facturada por OT o por picking stock: no se borra.
	 */
	private function lineaEstaFacturada($linea): bool
	{
		$conteo = $this->conteoEstadoLineaCombinacion($linea);

		return ($conteo['facturado'] ?? 0) > 0;
	}

	/**
	 * Quita stock, OT y talles de una línea antes de borrarla.
	 * Sin esto el FK RESTRICT de articulo_movimiento bloquea el delete.
	 */
	private function eliminarLineaPedidoYDependencias($linea): void
	{
		$pcId = (int) ($linea->id ?? 0);
		if ($pcId <= 0) {
			return;
		}

		$otId = (int) ($linea->ot_id ?? 0);

		// Alta/consumo ligado a la línea (cliente STOCK u otros).
		$this->articulo_movimientoService->deletePorPedido_combinacionId($pcId);

		if ($otId > 0) {
			// Limpia stock por OT + tareas + OCT; si la OT ya no existe, sigue.
			if (! $this->ordentrabajoService->borraOrdenTrabajo($otId)) {
				$this->articulo_movimientoService->deletePorOrdentrabajoId($otId);
			}
		}

		// AMT huérfanos por talle de la línea + talles.
		$this->pedido_combinacion_talleRepository->deleteporpedido_combinacion($pcId);
		$this->pedido_combinacionRepository->delete($pcId);
	}

	// Cierre de pedidos pendientes por fecha 

	public function cierrePedido($data)
	{
		// Trae pedidos por fecha
		$pedidos_combinacion = $this->pedido_combinacionRepository->leePedidosSinOtPorFecha($data['hastafecha']);

		$motivocierrepedido_id = $data['motivocierrepedido_id'];

		foreach($pedidos_combinacion as $pedido)
		{
			// Trae estado
			$estado = $this->pedido_combinacion_estadoRepository->traeEstado($pedido->id);
			if ($estado ? $estado->estado != 'A' : true)
			{
			  	$nuevoestado = 'A';
			  	$estado = 'anulado';
			
				$data = ['estado' => $nuevoestado];

				DB::beginTransaction();
				try {
					$this->pedido_combinacionRepository->updatePorId($data, $pedido->id);
					
					// Graba estado
					$pedido_combinacion_estado = $this->pedido_combinacion_estadoRepository->create([
						'pedido_combinacion_id' => $pedido->id,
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

	/**
	 * Último cliente al que se reasignó el renglón (anulación a STOCK u otro).
	 * La cabecera del pedido no lo pisa: si no, al guardar se pierde el alta.
	 */
	private function clienteReasignadoDelRenglon(int $pedidoCombinacionId): int
	{
		if ($pedidoCombinacionId <= 0) {
			return 0;
		}

		$estado = $this->pedido_combinacion_estadoRepository->traeEstado($pedidoCombinacionId);

		return (int) ($estado->cliente_id ?? 0);
	}

	/**
	 * Deja los talles de esta OT del renglón con el cliente de la anulación.
	 * Si el vínculo no existe todavía, lo crea. No toca los talles de otros clientes de la misma OT.
	 */
	private function reasignarClienteOtDelRenglon(int $ordentrabajoId, int $pedidoCombinacionId, int $clienteId): void
	{
		if ($ordentrabajoId <= 0 || $pedidoCombinacionId <= 0 || $clienteId <= 0) {
			return;
		}

		$talles = $this->pedido_combinacion_talleRepository->findporpedido_combinacion($pedidoCombinacionId);
		$usuarioId = Auth::id();

		foreach ($talles as $talle) {
			$octs = Ordentrabajo_Combinacion_Talle::query()
				->where('ordentrabajo_id', $ordentrabajoId)
				->where('pedido_combinacion_talle_id', $talle->id)
				->get();

			if ($octs->isEmpty()) {
				$this->ordentrabajo_combinacion_talleRepository->create([
					'ordentrabajo_id' => $ordentrabajoId,
					'pedido_combinacion_talle_id' => $talle->id,
					'cliente_id' => $clienteId,
					'estado' => '0',
					'ordentrabajo_stock_id' => 0,
					'usuario_id' => $usuarioId,
				]);
				continue;
			}

			foreach ($octs as $oct) {
				if ((int) $oct->cliente_id === $clienteId) {
					continue;
				}
				$this->ordentrabajo_combinacion_talleRepository->update(
					['cliente_id' => $clienteId],
					$oct->id
				);
			}
		}
	}

	private function generaMovimientoStock($fecha, $pedido_combinacion, $ordentrabajo, $articulo, $combinacion,
											$ordentrabajo_stock_id, $deposito_id)
	{
		// Alta cliente STOCK: lote=0 + ordentrabajo_id (mismo bucket que Excel / Terminada).
		// Consumo desde OT stock: lote = código/id de la OT de origen.
		$esConsumo = $ordentrabajo_stock_id > 0;
		$depositoId = (int) $deposito_id;
		if ($depositoId <= 0) {
			$depositoId = 1;
		}

		if ($esConsumo) {
			$errorStock = PedidoPickingFerliSupport::errorSiConsumoOtStockSuperaSaldo(
				(int) $pedido_combinacion->id,
				(string) $ordentrabajo_stock_id,
				(float) $pedido_combinacion->cantidad,
				$depositoId
			);
			if ($errorStock !== null) {
				throw new Exception($errorStock);
			}
		}

		// Regrabar el pedido no cambia el bucket de un alta que ya existe: si se grabó con
		// el código de OT en lote (convención hasta 24/09/2026), se conserva. Cambiarlo
		// movía el saldo a otro corte y lo dejaba sin netear contra sus consumos.
        $loteAlta = 0;
        if (! $esConsumo && (int) $pedido_combinacion->id > 0) {
            // Solo el alta (cantidad > 0): los renglones negativos del mismo renglón son
            // reversos y pueden traer el lote de otra OT. pedido_combinacion_id = 0 es un
            // pseudo-grupo de movimientos sueltos: no se usa como referencia.
            $loteAlta = (int) (Articulo_Movimiento::query()
                ->where('pedido_combinacion_id', (int) $pedido_combinacion->id)
                ->where('lote', '>', 0)
                ->where('cantidad', '>', 0)
                ->orderBy('id')
                ->value('lote') ?? 0);
        }

		$dataArticuloMovimiento = [
			'fecha' => $fecha,
			'fechajornada' => $fecha,
			'tipotransaccion_id' => $esConsumo
									? config("consprod.TIPOTRANSACCION_CONSUME_OT")
									: config("consprod.TIPOTRANSACCION_ALTA_PRODUCCION"),
			'pedido_combinacion_id' => $pedido_combinacion->id,
			'ordentrabajo_id' => $ordentrabajo ? $ordentrabajo->id : 0,
			'lote' => $esConsumo ? $ordentrabajo_stock_id : $loteAlta,
			'articulo_id' => $articulo->id,
			'combinacion_id' => $combinacion->id,
			'modulo_id' => $pedido_combinacion->modulo_id,
			'concepto' => $esConsumo ? 'Consumo de OT' : 'Alta de produccion',
			'cantidad' => $pedido_combinacion->cantidad,
			'precio' => $pedido_combinacion->precio,
			'costo' => 0,
			'descuento' => $pedido_combinacion->descuento,
			'descuentointegrado' => $pedido_combinacion->descuentointegrado,
			'moneda_id' => $pedido_combinacion->moneda_id,
			'incluyeimpuesto' => $pedido_combinacion->incluyeimpuesto,
			'listaprecio_id' => $pedido_combinacion->listaprecio_id,
			'deposito_id' => $depositoId
		];
		$pedido_combinacion_talle = $this->pedido_combinacion_talleRepository->findporpedido_combinacion($pedido_combinacion->id);

		$this->articulo_movimientoService->deletePorPedido_combinacionId($pedido_combinacion->id);

		$articulo_movimiento = $this->articulo_movimientoService->
								guardaArticuloMovimiento("create", 
								$dataArticuloMovimiento, $pedido_combinacion_talle);
	}

	public function estadoPedido($pedido_id, $funcion = null)
	{
		// Lee el pedido
		$pedido = $this->pedidoQuery->leePedidoporId($pedido_id);

		$qPendiente = 0;
		$qProduccion = 0;
		$qFacturado = 0;
		$qAnulado = 0;
		foreach($pedido[0]->pedido_combinaciones as $item)
		{
			$conteo = $this->conteoEstadoLineaCombinacion($item);
			$qPendiente += $conteo['pendiente'];
			$qProduccion += $conteo['produccion'];
			$qFacturado += $conteo['facturado'];
			$qAnulado += $conteo['anulado'];
		}
		$estadoPedido = $this->etiquetaEstadoDesdeConteo($qPendiente, $qProduccion, $qFacturado, $qAnulado);

		if ($funcion == "update")
			$pedido = $this->pedidoRepository->update(['estadopedido' => $estadoPedido], $pedido_id);		

		return $estadoPedido;
	}

	/**
	 * Clasifica una línea de pedido_combinacion para el estado de cabecera.
	 * Pendiente = no se mandó a fabricar y no se sacó de stock.
	 * Facturado = tarea OT facturada o picking_facturado (circuito stock sin OT).
	 *
	 * @return array{pendiente: int, produccion: int, facturado: int, anulado: int}
	 */
	private function conteoEstadoLineaCombinacion($item): array
	{
		$conteo = ['pendiente' => 0, 'produccion' => 0, 'facturado' => 0, 'anulado' => 0];

		$estadoItem = $this->pedido_combinacion_estadoRepository->traeEstado($item->id);
		if ($estadoItem && $estadoItem->estado == 'A') {
			$conteo['anulado'] = 1;
		}

		$tieneOt = $item->ot_id != 0 && $item->ot_id != null;
		$pickingPreparado = ($item->picking ?? PedidoPickingFerliSupport::NO_MARCADO)
			=== PedidoPickingFerliSupport::MARCADO;
		$facturadoPicking = ($item->picking_facturado ?? PedidoPickingFerliSupport::NO_MARCADO)
			=== PedidoPickingFerliSupport::FACTURADO;
		$facturadoOt = false;
		if ($tieneOt) {
			$factura = $this->ordentrabajoService->buscaTareaOt($item->ot_id, config('consprod.TAREA_FACTURADA'));
			$facturadoOt = $factura > 0;
		}

		if ($facturadoPicking || $facturadoOt) {
			// Entra en producción/facturación cerrada para que qFacturado == qProduccion → "Facturado"
			$conteo['produccion'] = 1;
			$conteo['facturado'] = 1;
		} elseif ($tieneOt || $pickingPreparado) {
			$conteo['produccion'] = 1;
		} else {
			$conteo['pendiente'] = 1;
		}

		return $conteo;
	}

	private function etiquetaEstadoDesdeConteo(int $qPendiente, int $qProduccion, int $qFacturado, int $qAnulado): string
	{
		$estadoPedido = 'Pendiente';
		if ($qPendiente > 0 && $qProduccion > 0) {
			$estadoPedido = 'Pendiente/parcial en produccion';
		}
		if ($qPendiente == 0 && $qProduccion > 0) {
			$estadoPedido = 'En produccion';
		}
		if ($qFacturado == $qProduccion && $qFacturado > 0) {
			$estadoPedido = 'Facturado';
		} elseif ($qFacturado > 0) {
			$estadoPedido .= ' y facturado parcial';
		}
		if ($qAnulado > 0) {
			if ($estadoPedido != 'Pendiente') {
				$estadoPedido .= '/Anulado';
			} else {
				$estadoPedido = 'Anulado';
			}
		}

		return $estadoPedido;
	}

	/**
	 * La cabecera queda con el mismo precio que los talles.
	 * Si no, el picking muestra un importe y la factura usa otro.
	 *
	 * @param  array<int, array{precio:mixed}>  $medidasSync
	 */
	private function alinearPrecioLineaConTalles($pedidoCombinacion, array $medidasSync): void
	{
		if (! $pedidoCombinacion instanceof Pedido_Combinacion) {
			return;
		}

		$precio = PedidoPickingFerliSupport::precioUnicoPositivo(
			array_column($medidasSync, 'precio')
		);
		if ($precio === null) {
			return;
		}

		if (round((float) $pedidoCombinacion->precio, 4) === round($precio, 4)) {
			return;
		}

		$pedidoCombinacion->precio = $precio;
		$pedidoCombinacion->save();
	}
}
