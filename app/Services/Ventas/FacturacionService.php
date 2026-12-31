<?php
namespace App\Services\Ventas;

use Symfony\Component\Process\Process;
use Symfony\Component\Process\Exception\ProcessFailedException;
use App\Queries\Ventas\OrdentrabajoQueryInterface;
use App\Queries\Ventas\ClienteQueryInterface;
use App\Queries\Ventas\Cliente_ComisionQueryInterface;
use App\Queries\Ventas\PedidoQueryInterface;
use App\Queries\Stock\ArticuloQueryInterface;
use App\Repositories\Ventas\Pedido_CombinacionRepositoryInterface;
use App\Repositories\Ventas\Pedido_ArticuloRepositoryInterface;
use App\Repositories\Ventas\Pedido_Combinacion_TalleRepositoryInterface;
use App\Repositories\Ventas\PedidoRepositoryInterface;
use App\Repositories\Ventas\OrdentrabajoRepositoryInterface;
use App\Repositories\Ventas\Ordentrabajo_Combinacion_TalleRepositoryInterface;
use App\Repositories\Ventas\Ordentrabajo_TareaRepositoryInterface;
use App\Repositories\Ventas\PuntoventaRepositoryInterface;
use App\Repositories\Ventas\TipotransaccionRepositoryInterface;
use App\Repositories\Stock\Tipotransaccion_StockRepositoryInterface;
use App\Repositories\Ventas\VentaRepositoryInterface;
use App\Repositories\Ventas\Venta_EmisionRepositoryInterface;
use App\Repositories\Ventas\Venta_ImpuestoRepositoryInterface;
use App\Repositories\Ventas\Venta_ExportacionRepositoryInterface;
use App\Repositories\Ventas\Cliente_CuentacorrienteRepositoryInterface;
use App\Repositories\Ventas\Cliente_Cuentacorriente_AplicacionRepositoryInterface;
use App\Repositories\Ventas\Cliente_EntregaRepositoryInterface;
use App\Repositories\Ventas\TransporteRepositoryInterface;
use App\Repositories\Ventas\IncotermRepositoryInterface;
use App\Repositories\Ventas\FormapagoRepositoryInterface;
use App\Repositories\Ventas\DescuentoventaRepositoryInterface;
use App\Services\Ordenventa\OrdenventaService;
use App\Repositories\Produccion\TareaRepositoryInterface;
use App\Repositories\Configuracion\CondicionivaRepositoryInterface;
use App\Repositories\Configuracion\Provincia_CuentacontableiibbRepositoryInterface;
use App\Repositories\Configuracion\Impuesto_CuentacontableRepositoryInterface;
use App\Repositories\Configuracion\MonedaRepositoryInterface;
use App\Repositories\Configuracion\ImpuestoRepositoryInterface;
use App\Repositories\Configuracion\ProvinciaRepositoryInterface;
use App\Repositories\Configuracion\Actividad_ArcaRepositoryInterface;
use App\Repositories\Contable\CuentacontableRepositoryInterface;
use App\Repositories\Stock\LoteRepositoryInterface;
use App\Repositories\Contable\AsientoRepositoryInterface;
use App\Repositories\Contable\Asiento_MovimientoRepositoryInterface;
use App\Repositories\Contable\TipoasientoRepositoryInterface;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Cliente_Cuentacorriente_Aplicacion;
use App\Models\Ventas\Remito;
use App\Models\Ventas\Tipotransaccion;
use App\Models\Ventas\Venta;
use App\Support\Ventas\Gastronomia\FacturaCortesiaMinimoSupport;
use App\Support\Ventas\ClienteCuentacorrienteGrillaSupport;
use App\Support\Ventas\PuntoventaRemitoSupport;
use App\Support\Ventas\ArcaFacturaQrSupport;
use App\Support\Ventas\ArcaPuntoventaWebserviceSupport;
use App\Support\Ventas\VentaFacturasPorArticuloClienteSupport;
use App\Support\Ventas\QrCodePngSupport;
use App\Models\Configuracion\Impuesto;
use App\Models\Ordenventa\Concepto_Ordenventa;
use App\Support\Ordenventa\ConceptoOrdenventaIvaSupport;
use App\Models\Stock\Articulo;
use App\Models\Stock\Combinacion;
use App\Models\Stock\Categoria;
use App\Models\Stock\Lote;
use App\Models\Stock\Linea;
use App\Support\Configuracion\EmpresaLogoArchivo;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\TransferenciaCrown\CrownFacturaAsientoFechaSupport;
use App\Support\Contable\AsientoBalanceSupport;
use App\Support\Contable\AsientoCentrocostoObligatorioSupport;
use App\Support\Contable\AsientoConfirmacionImputacionFacturaSupport;
use App\Support\Contable\AsientoMontoOriginalSubsistemaSupport;
use App\Support\Contable\AsientoVersionGrabacionSupport;
use App\Support\Contable\CuentaCentrocostoHabilitadoSupport;
use App\Support\Contable\CuentacontableInhabilitadaSupport;
use App\Support\Contable\NotaCreditoIvaCuentaSupport;
use App\Support\Ventas\FacturaAsientoCuentasEdicionSupport;
use App\Models\Contable\Asiento_Movimiento;
use App\Support\Ventas\Ferli\FacturaDespachoFerliSupport;
use App\Support\Ventas\Ferli\FacturaMostradorOtFerliSupport;
use App\Support\Ventas\Ferli\FacturaMostradorPickingFerliSupport;
use App\Support\Ventas\Ferli\FacturaMostradorStockLoteFerliSupport;
use App\Support\Ventas\Ferli\NotaCreditoMotivoFabricaSupport;
use App\Support\Ventas\Ferli\NotaCreditoSinFacturaStockFerliSupport;
use App\Support\Configuracion\PercepcionNoCategorizadoSupport;
use App\Support\Configuracion\RegimenPercepcionSupport;
use setasign\Fpdi\Fpdi;
use App\Support\Ventas\CaiRemitoVigenteSupport;
use App\Support\Ventas\FerliRinNumeracionSupport;
use App\Support\Ventas\PedidoRemitoPdfLineasSupport;
use App\Support\Ventas\RemitoFormularioLeyendaSupport;
use App\Support\Ventas\ReceptorEventualContactoSupport;
use App\Support\Ventas\RemitoValorAseguradoSupport;
use App\Support\Ventas\ClienteDespachoSupport;
use App\Support\Ventas\ClienteArticuloSuspendidoSupport;
use App\Support\Ventas\ClientePoliticaComercialSupport;
use App\Support\Ventas\ClienteEntregaPedidoSupport;
use App\Support\Ventas\PedidoPickingFerliSupport;
use App\Support\Ventas\PedidoEstadoErpSupport;
use App\Support\Ventas\PedidoInterformingFacturacionSupport;
use App\Support\Ventas\PedidoAnitaEsquemaSupport;
use App\Support\Ventas\FacturacionCircuitoAfipSupport;
use App\Support\Ventas\TransporteDepositoSupport;
use App\Support\Ventas\PedidoFacturaAnitaArchivosSupport;
use App\Support\Ventas\ComprobanteImpresionResolverSupport;
use App\Support\Ventas\ComprobanteImpresionSesionUrlSupport;
use App\Support\Ventas\FacturaListadoSupport;
use App\Support\Ventas\PedidoListadoSupport;
use App\Support\Ventas\ElBierzoDivisionFacturaSupport;
use App\Support\Ventas\VillafrancaFacturacionSupport;
use App\Support\Ventas\PedidoFacturaAnitaDeferSupport;
use App\Support\Ventas\PedidoFacturacionExclusivaSupport;
use App\Support\Ventas\PedidoItemCierreFaltaStockSupport;
use App\Support\Ventas\UsuarioPreferenciaFacturacionSupport;
use App\Support\Ventas\ConceptoVentaMostradorSupport;
use App\Support\Ventas\ConceptoVentaPlantillaMotor;
use App\Support\Ventas\ConceptoVentaTagSupport;
use App\Support\Ventas\ContratoVentaEmisionSupport;
use App\Support\Ventas\ContratoVentaSupport;
use App\Models\Ventas\Contrato_Venta;
use App\Support\Ventas\GtinEan13Support;
use App\Support\Ventas\TipoComprobantePreviewSupport;
use App\Support\Ventas\VentaEmisionCajaPiezaSupport;
use App\Support\Stock\UnidadesCajaPiezaSupport;
use App\Support\Ventas\ArcaCaeaAnitaTipoAfipSupport;
use App\Support\Ventas\ArcaWsfeEmisionResiliencia;
use App\Support\Ventas\ArcaReceptorDocumentoSupport;
use App\Support\Ventas\ArcaFceDatosAdicionalesSupport;
use App\Support\Ventas\ArcaFceNcMostradorSupport;
use App\Support\Ventas\ClienteAnitaZonamultSupport;
use App\Support\Ventas\ClienteProvinciaIibbSupport;
use App\Support\Ventas\AnitaComprobDescuentoSupport;
use App\Support\Ventas\AnitaVengravCodigoTasaSupport;
use App\Support\Ventas\ElBierzoFacturaBPercepcionCabaSupport;
use App\Models\Contable\Centrocosto;
use App\Support\Ventas\FacturaAsientoDescuentoPieSupport;
use App\Support\Ventas\LogisticaBierzoSupport;
use App\Support\Ventas\FacturaMostradorAsientoManualSupport;
use App\Support\Ventas\Ferli\FacturaAsientoIvaPrecioFerliSupport;
use App\Support\Ventas\FacturaBTotalesImpresionSupport;
use App\Support\Ventas\FacturaPdfIdentificacionSupport;
use App\Support\Ventas\FacturacionLocal\FacturacionLocalCuentaVentaSupport;
use App\Support\Ventas\FacturacionLocal\FacturacionLocalNotaCreditoAsientoSupport;
use App\Support\Ventas\FacturacionLocal\FacturacionLocalEmisionVinculoSupport;
use App\Support\Ventas\ElBierzoFacturacionCaeaSaltoSupport;
use App\Models\Stock\Talle;
use App\Models\Stock\Material;
use App\Models\Stock\Materialcapellada;
use App\Models\Stock\Materialavio;
use App\Models\Stock\Plvista;
use App\Models\Stock\Plarmado;
use App\Models\Stock\Serigrafia;
use App\Models\Stock\Capeart;
use App\Models\Stock\Avioart;
use App\Models\Stock\Puntera;
use App\Models\Stock\Mventa;
use App\Models\Stock\Depmae;
use App\Models\Stock\Modulo;
use App\Models\Stock\Listaprecio;
use App\Models\Stock\Unidadmedida;
use App\Models\Stock\Contrafuerte;
use App\Models\Stock\Articulo_Caja;
use App\Models\Stock\Caja;
use App\Models\Ventas\Ordentrabajo;
use App\Models\Ventas\Copiaot;
use App\Models\Ventas\Cobrador;
use App\Models\Ventas\Vendedor;
use App\Models\Ventas\Zonavta;
use App\Models\Ventas\Condicionventa;
use App\Models\Ventas\Condicionventacuota;
use App\Models\Configuracion\Empresa;
use App\Models\Seguridad\Usuario;
use App\Models\Configuracion\Localidad;
use App\Models\Configuracion\Moneda;
use App\Services\Stock\PrecioService;
use App\Services\Stock\Articulo_MovimientoService;
use App\Services\Configuracion\ImpuestoService;
use App\Services\Configuracion\CotizacionService;
use App\Services\Ventas\FacturaelectronicaService;
use App\Services\Stock\MovimientoStockService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LynX39\LaraPdfMerger\Facades\PdfMerger;
use Carbon\Carbon;
use App;
use Auth;
use DB;
use App\ApiAnita;
use App\Support\Ventas\CaeaEmisionNumeracionSupport;
use App\Support\Ventas\TipotransaccionCodigoAfipSupport;
use App\Support\Ventas\GastronomiaEmisionProfiler;
use App\Support\Ventas\PedidoFacturacionProfiler;
use App\Support\Contable\PeriodoContableCierreSupport;
use App\Support\Database\DbContencionSupport;
use App\Support\Ventas\KandikoAnitaVentaTipoSupport;
use App\Support\Ventas\VentaNumeracionEmpresaSupport;
use App\Support\Ventas\NotaCreditoClienteAprobacionSupport;
use App\Support\Ventas\NotaCreditoCompletaUnicaSupport;
use App\Support\Configuracion\CotizacionVigenteSupport;
use App\Support\Configuracion\ParametroSistemaSupport;
use App\Support\Ventas\ComprobanteAjustePercepcionSupport;
use App\Support\Ventas\NotaCreditoPercepcionIibbSupport;
use App\Support\Ventas\VentaPercepcionIibbAsientoSupport;
use App\Support\Ventas\NotaDebitoReversionNotaCreditoSupport;
use App\Support\Ventas\VentaNotaCreditoPrecioLiteralSupport;
use App\Support\Ventas\FacturaLineaPrecioImpresionSupport;
use App\Support\Ventas\FacturacionAnitaGrabacionSupport;
use App\Support\Ventas\PedidoFacturaFleteSupport;
use App\Support\Ventas\IvaVentas\IvaVentasDesgloseSupport;
use App\Support\Ventas\VentaImporteDosDecimalesSupport;
use App\Support\Ventas\VentaNumerocomprobanteUnicidadSupport;
use Exception;
use Illuminate\Database\QueryException;
use PDF;

class FacturacionService 
{
	protected $ordentrabajoQuery;
	protected $ordentrabajoRepository;
	protected $ordentrabajo_combinacion_talleRepository;
	protected $ordentrabajo_tareaRepository;
	protected $tareaRepository;
	protected $loteRepository;
	protected $pedido_combinacionRepository;
	protected $pedido_articuloRepository;
	protected $pedido_combinacion_talleRepository;
	protected $pedidoRepository;
	protected $ordenventaService;
	protected $cliente_cuentacorrienteRepository;
	protected $cliente_cuentacorriente_aplicacionRepository;
	protected $cliente_entregaRepository;
	protected $puntoventaRepository;
	protected $tipotransaccionRepository;
	protected $tipotransaccionStockRepository;
	protected $condicionivaRepository;
	protected $transporteRepository;
	protected $incotermRepository;
	protected $formapagoRepository;
	protected $pedidoQuery;
	protected $clienteQuery;
	protected $cliente_comisionQuery;
	protected $articuloQuery;
	protected $precioService;
	protected $impuestoService;
	protected $cotizacionService;
	protected $descuentoventaRepository;
	protected $facturaelectronicaService;
	protected $articulo_movimientoService;
	protected $ventaRepository;
	protected $venta_emisionRepository;
	protected $venta_impuestoRepository;
	protected $venta_exportacionRepository;
	protected $tot_pares1, $tot_pares2, $tot_pares3, $tot_pares4;
	protected $mventa_id;
	protected $cantidadBulto, $puntoventaremito_id;

	/**
	 * CAE ya otorgado por ARCA (recuperación tras rollback). No vuelve a autorizar.
	 *
	 * @var array{cae: string, fechavencimientocae: string}|null
	 */
	private ?array $caeYaAutorizado = null;

	/** @var float Peso neto exportación (Interforming → constata Anita comp_peso_neto). */
	protected $pesoNetoExportacion = 0.0;
	protected $formapago_id, $mercaderiaExportacion, $leyendaExportacion, $incoterm_id, $abreviaturaIncoterm;
	protected $condicionVentaExportacion, $formaPagoExportacion, $monedaExportacion;
	protected $descuentoPie, $descuentoLinea, $descuentoImportePie;
	protected $numeroDespacho;
	protected $cuentacontable_id, $codigoCuentaContable, $nombreTipoTransaccion;
	protected $provincia_cuentacontableiibbRepository;
	protected $impuesto_cuentacontableRepository;
	protected $cuentacontableRepository;
	protected $asientoRepository;
	protected $asiento_movimientoRepository;
	protected $tipoasientoRepository;
	protected $monedaRepository;
	protected $impuestoRepository;
	protected $provinciaRepository;
	protected $actividad_arcaRepository;
	protected $coeficienteCliente;
	protected $coeficienteExtraCliente;
	protected $flDivide;
	protected $flGrabaComprobanteDividido;
	/** @var string|null IFX_SERVER bridge para escritura/borrado del comprobante actual (Crown: cncadmin). */
	protected $anitaIfxServerComprobante = null;
	/** @var list<string> Tablas Anita ya presentes: no reinsertar (regrabación selectiva). */
	protected $anitaOmitirTablas = [];
	protected $tasaImpuesto;
	protected $puntoVentaDivision_id;
	protected $numeroComprobanteDivision;
	/** Reparto 101: reserva FAC A sucursal 1 en Anita Villafranca y emite en PV 00001. */
	protected $usaNumeradorVillafrancaPropio;
	/** @var int Número FAC Villafranca ya reservado (reparto 101) para no volver a numerar. */
	protected $numeroReservadoVillafrancaReparto101;
	protected $numeroRemito;
	protected $movimientoStockService;
	protected $flCalculaDesdeGeneracionFactura;
	/** @var int|null Facturación Bierzo desde remito existente (no gastro/estacionamiento). */
	protected $facturandoDesdeRemitoId;
	/** @var int|null Numeración remito ya emitida (no pedir MAX+1). */
	protected $numeroremitoFijoDesdeRemito;
	/** Segunda pata Villafranca: el remito ya quedó facturado contra la FAC de Bierzo. */
	protected $aceptarLineasRemitoYaFacturadas = false;
	/** @var int FAC de Bierzo recién emitida; la VF de la división la apunta. */
	protected $ventaOrigenIdDivision;

    public function __construct(
								OrdentrabajoQueryInterface $ordentrabajoquery,
								OrdentrabajoRepositoryInterface $ordentrabajorepository,
								Ordentrabajo_Combinacion_TalleRepositoryInterface $ordentrabajocombinaciontallerepository,
								Ordentrabajo_TareaRepositoryInterface $ordentrabajotarearepository,
								TareaRepositoryInterface $tarearepository,
								TipotransaccionRepositoryInterface $tipotransaccionrepository,
								Tipotransaccion_StockRepositoryInterface $tipotransaccionstockrepository,
								CondicionivaRepositoryInterface $condicionivarepository,
								PuntoventaRepositoryInterface $puntoventarepository,
								PedidoQueryInterface $pedidoquery,
								ClienteQueryInterface $clientequery,
								Cliente_ComisionQueryInterface $clientecomisionquery,
								ArticuloQueryInterface $articuloquery,
								ImpuestoService $impuestoservice,
								CotizacionService $cotizacionservice,
								DescuentoventaRepositoryInterface $descuentoventaRepository,
								Pedido_ArticuloRepositoryInterface $pedido_articulorepository,
    							Pedido_CombinacionRepositoryInterface $pedidocombinacionrepository,
    							Pedido_Combinacion_TalleRepositoryInterface $pedidocombinaciontallerepository,
								PedidoRepositoryInterface $pedidoRepository,
								OrdenventaService $ordenventaService,
								PrecioService $precioservice,
								FacturaelectronicaService $facturaelectronicaservice,
								Articulo_MovimientoService $articulo_movimientoservice,
								VentaRepositoryInterface $ventarepository,
								Venta_EmisionRepositoryInterface $venta_emisionrepository,
								Venta_ImpuestoRepositoryInterface $venta_impuestorepository,
								Venta_ExportacionRepositoryInterface $venta_exportacionrepository,
								TransporteRepositoryInterface $transporterepository,
								IncotermRepositoryInterface $incotermrepository,
								FormapagoRepositoryInterface $formapagorepository,
								Cliente_CuentacorrienteRepositoryInterface $cliente_cuentacorrienterepository,
								Cliente_Cuentacorriente_AplicacionRepositoryInterface $cliente_cuentacorriente_aplicacionrepository,
								LoteRepositoryInterface $loterepository,
								Cliente_EntregaRepositoryInterface $cliente_entregarepository,
								Provincia_CuentacontableiibbRepositoryInterface $provincia_cuentacontableiibbRepository,
								Impuesto_CuentacontableRepositoryInterface $impuesto_cuentacontableRepository,
								CuentacontableRepositoryInterface $cuentacontableRepository,
								AsientoRepositoryInterface $asientorepository,
								Asiento_MovimientoRepositoryInterface $asiento_movimientorepository,	
								TipoasientoRepositoryInterface $tipoasientorepository,						
								ImpuestoRepositoryInterface $impuestorepository,
								MonedaRepositoryInterface $monedarepository,
								ProvinciaRepositoryInterface $provinciaRepository,
								MovimientoStockService $movimientoStockservice,
								Actividad_ArcaRepositoryInterface $actividad_arcaRepository
								)
    {
        $this->ordentrabajoQuery = $ordentrabajoquery;
        $this->ordentrabajoRepository = $ordentrabajorepository;
        $this->ordentrabajo_combinacion_talleRepository = $ordentrabajocombinaciontallerepository;
        $this->ordentrabajo_tareaRepository = $ordentrabajotarearepository;
		$this->tareaRepository = $tarearepository;
		$this->tipotransaccionRepository = $tipotransaccionrepository;
		$this->tipotransaccionStockRepository = $tipotransaccionstockrepository;
		$this->condicionivaRepository = $condicionivarepository;
		$this->puntoventaRepository = $puntoventarepository;
        $this->pedidoQuery = $pedidoquery;
        $this->clienteQuery = $clientequery;
        $this->cliente_comisionQuery = $clientecomisionquery;
        $this->articuloQuery = $articuloquery;
		$this->precioService = $precioservice;
		$this->descuentoventaRepository = $descuentoventaRepository;
		$this->pedido_articuloRepository = $pedido_articulorepository;
        $this->pedido_combinacionRepository = $pedidocombinacionrepository;
		$this->pedidoRepository = $pedidoRepository;
		$this->ordenventaService = $ordenventaService;
		$this->impuestoService = $impuestoservice;
		$this->cotizacionService = $cotizacionservice;
		$this->facturaelectronicaService = $facturaelectronicaservice;
		$this->articulo_movimientoService = $articulo_movimientoservice;
        $this->pedido_combinacion_talleRepository = $pedidocombinaciontallerepository;
		$this->ventaRepository = $ventarepository;
		$this->venta_emisionRepository = $venta_emisionrepository;
		$this->venta_impuestoRepository = $venta_impuestorepository;
		$this->venta_exportacionRepository = $venta_exportacionrepository;
		$this->cliente_cuentacorrienteRepository = $cliente_cuentacorrienterepository;
		$this->cliente_cuentacorriente_aplicacionRepository = $cliente_cuentacorriente_aplicacionrepository;
		$this->transporteRepository = $transporterepository;
		$this->incotermRepository = $incotermrepository;
		$this->formapagoRepository = $formapagorepository;
		$this->loteRepository = $loterepository;
		$this->cliente_entregaRepository = $cliente_entregarepository;
		$this->provincia_cuentacontableiibbRepository = $provincia_cuentacontableiibbRepository;
		$this->impuesto_cuentacontableRepository = $impuesto_cuentacontableRepository;
		$this->cuentacontableRepository = $cuentacontableRepository;
		$this->asientoRepository = $asientorepository;
		$this->asiento_movimientoRepository = $asiento_movimientorepository;	
		$this->tipoasientoRepository = $tipoasientorepository;	
		$this->monedaRepository = $monedarepository;	
		$this->impuestoRepository = $impuestorepository;
		$this->provinciaRepository = $provinciaRepository;
		$this->actividad_arcaRepository = $actividad_arcaRepository;
		$this->movimientoStockService = $movimientoStockservice;

		$this->coeficienteCliente = 0;
		$this->coeficienteExtraCliente = 0;
		$this->flDivide = false;
		$this->flGrabaComprobanteDividido = false;
		$this->tasaImpuesto = 0;
		$this->puntoVentaDivision_id = 0;
		$this->numeroComprobanteDivision = 0;
		$this->usaNumeradorVillafrancaPropio = false;
		$this->numeroReservadoVillafrancaReparto101 = 0;
		$this->numeroRemito = 0;
		$this->flCalculaDesdeGeneracionFactura = false;
		$this->facturandoDesdeRemitoId = null;
		$this->numeroremitoFijoDesdeRemito = null;
		$this->aceptarLineasRemitoYaFacturadas = false;
		$this->ventaOrigenIdDivision = 0;
    }

	public function leePaginando($busqueda)
    {
        return $this->ventaRepository->leePaginando($busqueda);
    }

	public function leeSinPaginar($busqueda)
    {
        return $this->ventaRepository->leeSinPaginar($busqueda);
    }

	public function totalesIndexPorReparto($filtros)
	{
		return $this->ventaRepository->totalesIndexPorReparto($filtros);
	}

	public function totalesIndexRango($filtros): object
	{
		return $this->ventaRepository->totalesIndexRango($filtros);
	}

	/**
	 * @param  array<string, mixed>|string|null  $filtros
	 * @return list<int>
	 */
	public function idsIndexPorReparto($filtros, int $transporteId): array
	{
		return $this->ventaRepository->idsIndexPorReparto($filtros, $transporteId);
	}

	private function clienteTieneLugaresEntrega(int $clienteId): bool
	{
		return $this->cliente_entregaRepository->leeClienteEntrega($clienteId)->count() > 0;
	}

	protected function sincronizarLugarEntregaPedido($pedido): void
	{
		if ((int) ($pedido->cliente_entrega_id ?? 0) <= 0) {
			return;
		}

		$cliente_entrega = $this->cliente_entregaRepository->find($pedido->cliente_entrega_id);
		if (! $cliente_entrega) {
			return;
		}

		$etiqueta = ClienteEntregaPedidoSupport::etiquetaEntrega($cliente_entrega);
		if ($etiqueta === '') {
			return;
		}

		// Literal "NULL" u otros placeholders de Anita: reemplazar por la entrega del cliente.
		if (! ClienteEntregaPedidoSupport::nombreEsUsable($pedido->lugarentrega ?? null)) {
			$pedido->lugarentrega = $etiqueta;
		}
	}

	/**
	 * Provincia de entrega para IIBB (salvo CABA/BA, que van por padrón).
	 * Lugar de entrega del documento; si no hay, domicilio del CRUD de cliente.
	 */
	private function provinciaPercepcionDesdePedido($cliente, $pedido): ?int
	{
		$entrega = null;
		if ($pedido && (int) ($pedido->cliente_entrega_id ?? 0) > 0) {
			$entrega = $this->cliente_entregaRepository->find($pedido->cliente_entrega_id);
		}

		return ClienteProvinciaIibbSupport::idParaPercepcionAdmin($cliente, $entrega);
	}

	protected function resolverLugarEntregaPedido($cliente, $documento, array $data, bool $persistir): ?array
	{
		$error = ClienteEntregaPedidoSupport::resolverParaDocumento(
			$documento,
			(int) $cliente->id,
			array_key_exists('cliente_entrega_id', $data) ? ((int) $data['cliente_entrega_id'] ?: null) : null,
			array_key_exists('lugarentrega', $data) ? (string) $data['lugarentrega'] : null
		);
		if ($error !== null) {
			return $error;
		}

		if ($persistir) {
			ClienteEntregaPedidoSupport::persistirDocumento($documento);
		}

		$this->sincronizarLugarEntregaPedido($documento);

		return null;
	}

	// Calcula la factura por pedido

	public function calculaFacturaPorPedido(array $data)
	{
		// Recibe datos para facturar
		$pedido_articulo_ids = $data['pedido_articulo_ids'] ?? [];
		if (! is_array($pedido_articulo_ids)) {
			$pedido_articulo_ids = [];
		}
		if ($pedido_articulo_ids === []) {
			return ['error' => 'No se puede facturar: el pedido no tiene ítems pesados. Cargue la pesada de al menos un ítem.'];
		}

		$cliente_id = $data['cliente_id'];

		$this->descuentoPie = $data['descuentopie'];
		$this->descuentoLinea = 0;
		$this->descuentoImportePie = $data['descuentoimportepie'];
		$this->anularDescuentoPieSiVillafranca();
		$this->incoterm_id = $data['incoterm_id'];
		$fechaFactura = $data['fechafactura'];

		// Trae el cliente
		$cliente = $this->clienteQuery->traeClienteporId($cliente_id);

		if (!$cliente)
			return ['error' => 'Cliente inexistente'];

		if ($errorDespacho = $this->errorClienteDespachoNoFacturable($data, $cliente_id)) {
			return $errorDespacho;
		}
		
		if ($cliente->numerodocumento == null)
			return ['error' => 'No tiene Documento'];
			
		// Saca letra del comprobante
		$condicioniva = $this->condicionivaRepository->find($cliente->condicioniva_id);
		$letra = 'Z';
		if ($condicioniva)
			$letra = $condicioniva->letra;

		if ($errorDoc = $this->errorReceptorDocumentoArcaSiCorresponde($cliente, $data, (string) $letra)) {
			return $errorDoc;
		}

		// Trae el pedido
		$pedido_query = $this->pedidoQuery->leePedidoporId($data['pedido_id']);

		if (!$pedido_query)
			return ['error' => 'Pedido inexistente'];
		else	
			$pedido = $pedido_query[0];

		$errorEntrega = $this->resolverLugarEntregaPedido($cliente, $pedido, $data, false);
		if ($errorEntrega) {
			return $errorEntrega;
		}

		// Lee los items a facturar
		$dataFactura = [];
		$totKilo = 0;
		$esInterforming = EntornoEmpresaSupport::esInterforming();

		for ($offItem = 0; $offItem < count($pedido_articulo_ids); $offItem++)
		{
			$pedido_articulo_id = $pedido_articulo_ids[$offItem];
		
			$pedido_articulo = $this->pedido_articuloRepository->find($pedido_articulo_id);

			if (! $pedido_articulo) {
				continue;
			}

			$itemFacturable = $esInterforming
				? PedidoInterformingFacturacionSupport::esItemFacturable($pedido_articulo)
				: PedidoEstadoErpSupport::esItemPendienteFacturable($pedido_articulo->estado ?? null);

			if ($itemFacturable)
			{
				if ($esInterforming) {
					$cantidadBase = PedidoInterformingFacturacionSupport::cantidadFacturable($pedido_articulo);
					if ($cantidadBase <= 0) {
						continue;
					}
				} else {
					if ((float) $pedido_articulo->pesada <= 0) {
						continue;
					}
					$cantidadBase = (float) $pedido_articulo->pesada;
				}

				// Trae el articulo
				$articulo = $this->articuloQuery->traeArticuloPorId($pedido_articulo->articulo_id);

				if (!$articulo)
					return ['error' => 'Artículo inexistente'];

				if ($mensajeSuspension = ClienteArticuloSuspendidoSupport::mensajeSiSuspendido(
					(int) $cliente_id,
					(int) $articulo->id,
					(string) ($articulo->sku ?? ''),
					(string) ($articulo->descripcion ?? '')
				)) {
					return ['error' => $mensajeSuspension];
				}

				$numeroItem = (int) ($pedido_articulo->numeroitem ?? ($offItem + 1));
				$errorListaprecio = \App\Support\Ventas\ArticuloListaprecioLineaVentasSupport::validarPedidoArticuloPersistido(
					$pedido_articulo->listaprecio_id,
					$numeroItem,
					trim((string) ($articulo->sku ?? '')) !== '' ? (string) $articulo->sku : (string) $articulo->descripcion,
				);
				if ($errorListaprecio !== null) {
					return $errorListaprecio;
				}
				
				$moneda_id = $pedido_articulo->moneda_id;
				if ($esInterforming) {
					$monedaRequest = (int) ($data['moneda_id'] ?? 0);
					if ($monedaRequest > 0) {
						$moneda_id = $monedaRequest;
					} elseif ((int) ($pedido->moneda_id ?? 0) > 0) {
						$moneda_id = (int) $pedido->moneda_id;
					}
				}
				
				// Trae la categoria
				$categoria = Categoria::find($articulo->categoria_id);
				$codigoCategoria = '';
				if ($categoria)
					$codigoCategoria = $categoria->codigo;

				// Lee el descuento 
				$this->descuentoLinea = 0.;
				if ($pedido_articulo->descuentoventa_id > 0)
				{
					$descuentoventa = $this->descuentoventaRepository->find($pedido_articulo->descuentoventa_id);

					if ($descuentoventa)
						$this->descuentoLinea = $descuentoventa->porcentajedescuento;
				}

				$precioUnitario = $pedido_articulo->precio;

				// Si esta calculando factura para la pre-factura y es reparto 101 calcula dividiendo
				if (config('app.empresa') == "EL BIERZO" &&
					!$this->flCalculaDesdeGeneracionFactura &&
					(string) ($pedido->transportes?->tipoexpreso ?? '') === '4')
				{
					$this->flDivide = true;
					$this->flGrabaComprobanteDividido = true;
					$this->coeficienteCliente = 100.;

					// Genera solo remito (tipoexpreso 4)
					$this->coeficienteExtraCliente = config('facturacion.COEFICIENTE_EXTRA_REPARTO_101');

					$this->anularDescuentoPieSiVillafranca();
				}

				if ($this->flDivide)
				{
					// a-comprob.c Round(..., 1) al dividir; no DECIMAL_CANTIDAD (2).
					$coeficienteDivision = $this->coeficienteCliente;

					// Si el articulo no se divide cambia el coeficiente
					if ($articulo->divide == 'NO DIVIDE')
						$coeficienteDivision = 0;

					// Graba en Villafranca
					if ($this->flGrabaComprobanteDividido)
					{
						if ($this->coeficienteExtraCliente != 0)
							$precioUnitario = $pedido_articulo->precio * $this->coeficienteExtraCliente;

						$kilo = VillafrancaFacturacionSupport::redondearCantidadDivision(
							$cantidadBase * $coeficienteDivision / 100.
						);
						$pieza = VillafrancaFacturacionSupport::redondearCantidadDivision(
							$pedido_articulo->pieza * $coeficienteDivision / 100.
						);
						$caja = VillafrancaFacturacionSupport::redondearCantidadDivision(
							$pedido_articulo->caja * $coeficienteDivision / 100.
						);
					}
					else // Deja el resto para grabar en Bierzo
					{
						$coeficiente = ((100. - $coeficienteDivision)/100.);

						$kilo = VillafrancaFacturacionSupport::redondearCantidadDivision(
							$cantidadBase * $coeficiente
						);
						$pieza = VillafrancaFacturacionSupport::redondearCantidadDivision(
							$pedido_articulo->pieza * $coeficiente
						);
						$caja = VillafrancaFacturacionSupport::redondearCantidadDivision(
							$pedido_articulo->caja * $coeficiente
						);
					}
				}
				else
				{
					$kilo = $cantidadBase;
					$pieza = $pedido_articulo->pieza;
					$caja = $pedido_articulo->caja;
				}

				if ($this->descuentoLinea != 0)
					$precioConDescuento = round($precioUnitario * (1. - ($this->descuentoLinea / 100.)), 2);
				else
					$precioConDescuento = $precioUnitario;

				if ($kilo != 0)
				{
					// Calcula los kilos sin descuento y el descuento
					$kiloDescuento = $kilo;
					if (config('app.empresa') == 'EL BIERZO')
					{
						if ($this->descuentoLinea != 0)
						{
							$kiloDescuento = round($kilo * (1. - ($this->descuentoLinea / 100.)), 1);	
						}
					}

					$dataFactura[] = ["cantidad" => $kilo,
						"kilodescuento" => $kiloDescuento,
						"pieza" => $pieza,
						"caja" => $caja,
						"preciosindescuento" => $precioUnitario,
						"precio" => $precioConDescuento,
						"descuento" => $this->descuentoLinea,
						"descuentointegrado" => '',
						"descuentofinal" => $this->descuentoPie,
						"descuentointegradofinal" => '',
						"incluyeimpuesto" => $pedido_articulo->incluyeimpuesto,
						"impuesto_id" => $articulo->impuesto_id,
						"articulo_id" => $articulo->id,
						"sku" => $articulo->sku,
						"descripcion" => $articulo->descripcion,
						"codigounidadmedida" => \App\Support\Ventas\ArcaUnidadMedidaAfipSupport::codigoAfip(
							$articulo->unidadesdemedidas
						),
						'unidadmedida_abreviatura' => (string) ($articulo->unidadesdemedidas->abreviatura ?? ''),
						'categoria' => $codigoCategoria,
						'moneda_id' => $moneda_id,
						'listaprecio_id' => $pedido_articulo->listaprecio_id,
						'despacho' => $this->numeroDespacho,
						'loteimportacion_id' => null,
						'pedido_articulo_id' => $pedido_articulo_id,
						'cuentacontable_id' => $articulo->cuentacontableventa_id,
					];
					$totKilo += $kilo;
				}
			}
		}
		$this->anularDescuentoPieSiVillafranca();
		if ($this->omiteDescuentoPieVillafranca()) {
			foreach ($dataFactura as $i => $item) {
				$dataFactura[$i]['descuentofinal'] = 0;
			}
		}

		$errorFlete = $this->anexarFletePedidoSiCorresponde($dataFactura, $data, (int) $cliente->id, (string) $fechaFactura);
		if ($errorFlete !== null) {
			return $errorFlete;
		}

		// Arma datos del cliente
		$provinciaPercepcion = $this->provinciaPercepcionDesdePedido($cliente, $pedido);
		if (EntornoEmpresaSupport::esElBierzo())
			$datosCliente = [ "condicioniva_id" => $cliente->condicioniva_id,
							"numerodocumento" => $cliente->numerodocumento,
							"retieneiva" => $cliente->retieneiva,
							"condicioniibb_id" => $cliente->condicioniibb_id,
							"provincia" => $provinciaPercepcion,
							"descuentoimportepie" => $this->descuentoImportePie,
							"id" => $cliente->id,
							"abasto_id" => $cliente->abasto_id,
							"porcentajelogistica" => $cliente->porcentajelogistica,
							"tasa_impuesto_division" => (float) ($this->tasaImpuesto ?? 0),
							"empresa_id" => $data['empresa_id'] ?? null,
							];
		else
			$datosCliente = [ "condicioniva_id" => $cliente->condicioniva_id,
							"numerodocumento" => $cliente->numerodocumento,
							"retieneiva" => $cliente->retieneiva,
							"condicioniibb_id" => $cliente->condicioniibb_id,
							"provincia" => $provinciaPercepcion,
							"descuentoimportepie" => $this->descuentoImportePie,
							"id" => $cliente->id,
							"empresa_id" => $data['empresa_id'] ?? null,
							];
		// SIRCIP: circuito de facturación de pedidos.
		$datosCliente = array_merge($datosCliente, $this->datosSircipCircuito($data));
		// Calcula impuestos
		$conceptosTotales = $this->impuestoService->calculaImpuestoVenta($dataFactura, $datosCliente, $fechaFactura, 
																			$this->flGrabaComprobanteDividido);

		// Arma total de comprobante
		$totalComprobante = $this->impuestoService->buscaValor($conceptosTotales, 'concepto', 'Total', 'importe');

		if ($dataFactura === []) {
			if (EntornoEmpresaSupport::esElBierzo() && $this->flDivide && $this->flGrabaComprobanteDividido) {
				return [
					'error' => 'La división no deja ítems en este comprobante.',
					'division_sin_lineas' => true,
				];
			}

			return ['error' => 'No se puede facturar: el pedido no tiene ítems pesados. Cargue la pesada de al menos un ítem.'];
		}

		if ($totalComprobante == 0.) {
			return ['error' => 'El total del comprobante es 0. Revise que los ítems del pedido tengan precio mayor a cero.'];
		}

		return $this->conSugerenciaTipoPreview(
			['datosfactura' => $dataFactura, 'datoscliente' => $datosCliente, 'totalcomprobante' => $totalComprobante,
				'conceptostotales' => $conceptosTotales],
			$cliente,
			(float) $totalComprobante,
			$letra
		);
	}

	public function generaFacturaPorPedido(array $data)
	{
		$profiler = PedidoFacturacionProfiler::iniciarSiConfigurado([
			'pedido_id' => (int) ($data['pedido_id'] ?? 0),
			'puntoventa_id' => (int) ($data['puntoventa_id'] ?? 0),
			'puntoventaremito_id' => (int) ($data['puntoventaremito_id'] ?? 0),
			'tipotransaccion_id' => (int) ($data['tipotransaccion_id'] ?? 0),
			'cliente_id' => (int) ($data['cliente_id'] ?? 0),
		]);

		try {
			if ($error = PuntoventaRemitoSupport::errorSiNoHabilitado($data['puntoventaremito_id'] ?? null)) {
				return ['error' => $error];
			}

			$this->caeYaAutorizado = $this->normalizarCaeYaAutorizado($data['cae_ya_autorizado'] ?? null);
			UsuarioPreferenciaFacturacionSupport::guardar($data);
			PedidoFacturacionProfiler::etapa('preferencias_ok');

			$cliente_id = $data['cliente_id'];
			$tipoTransaccion_id = $data['tipotransaccion_id'];
			$puntoventa_id = $data['puntoventa_id'];
			$this->coeficienteCliente = 0;
			$this->coeficienteExtraCliente = 0;
			$this->flCalculaDesdeGeneracionFactura = true;

			// Trae el cliente
			$cliente = $this->clienteQuery->traeClienteporId($cliente_id);
			if (!$cliente)
				return ['error' => 'Cliente inexistente'];

			if ($errorPolitica = $this->errorPoliticaComercialFactura($cliente, $data)) {
				return $errorPolitica;
			}

			if ($errorDespacho = $this->errorClienteDespachoNoFacturable($data, $cliente_id)) {
				return $errorDespacho;
			}

			// Lee el tipo de transaccion
			$tipotransaccion = $this->tipotransaccionRepository->find($tipoTransaccion_id);
			if ($errorNc = $this->errorNotaCreditoDesdePedidoORemito($tipotransaccion, 'pedido')) {
				return $errorNc;
			}

			// Trae el pedido
			$pedido_query = $this->pedidoQuery->leePedidoporId($data['pedido_id']);

			if (!$pedido_query)
				return ['error' => 'Pedido inexistente'];
			else
				$pedido = $pedido_query[0];

			if ($errorCircuito = $this->errorCircuitoAfipFacturacion($data, $cliente, $tipotransaccion, (string) ($pedido->codigo ?? ''))) {
				return $errorCircuito;
			}

			if (PedidoEstadoErpSupport::esTransferido($pedido->estado ?? null, $pedido->estadopedido ?? null)) {
				return ['error' => 'El pedido ya fue transferido al despacho.'];
			}

			$errorEntrega = $this->resolverLugarEntregaPedido($cliente, $pedido, $data, true);
			if ($errorEntrega) {
				return $errorEntrega;
			}

			PedidoFacturacionProfiler::etapa('preflight_ok');

			return PedidoFacturacionExclusivaSupport::ejecutar((int) $pedido->id, function () use ($data, $cliente, $pedido, $tipotransaccion) {
				PedidoFacturacionProfiler::etapa('lock_ok');
				$retorno = $this->emitirFacturasDePedido($data, $cliente, $pedido, $tipotransaccion);
				PedidoFacturacionProfiler::etapa('emitir_fin');
				$retorno = $this->anexarUrlImpresionSesion($retorno, $data);
				PedidoFacturacionProfiler::etapa('impresion_url_ok');

				return $retorno;
			});
		} finally {
			$this->caeYaAutorizado = null;
			PedidoFacturacionProfiler::finalizar($profiler);
		}
	}

	/**
	 * @return array{cae: string, fechavencimientocae: string}|null
	 */
	private function normalizarCaeYaAutorizado(mixed $cae): ?array
	{
		if (! is_array($cae)) {
			return null;
		}
		$numero = trim((string) ($cae['cae'] ?? ''));
		$vto = trim((string) ($cae['fechavencimientocae'] ?? ''));
		if ($numero === '' || $vto === '') {
			return null;
		}

		return [
			'cae' => $numero,
			'fechavencimientocae' => $vto,
		];
	}

	/**
	 * Emite 1 o 2 facturas del pedido (Bierzo / Villafranca). Debe correr bajo candado exclusivo.
	 *
	 * @param  array<string, mixed>  $data
	 * @return array<int|string, mixed>
	 */
	private function emitirFacturasDePedido(array $data, $cliente, $pedido, $tipotransaccion)
	{
		$retorno = null;

		// División Bierzo/Villafranca (tipoexpreso 3/4). Solo El Bierzo.
		// Pedidos de otros clientes suelen ir sin transporte.
		$tipoExpreso = (string) ($pedido->transportes?->tipoexpreso ?? '');
		$planDivision = ElBierzoDivisionFacturaSupport::plan(
			$cliente,
			$tipoExpreso,
			(string) ($tipotransaccion->codigo ?? '')
		);

		if ($planDivision !== null)
		{
				$this->flDivide = true;
				$this->flGrabaComprobanteDividido = false;
				$this->usaNumeradorVillafrancaPropio = $planDivision['reparto101'];
				$this->coeficienteExtraCliente = $planDivision['extra'];
				$this->coeficienteCliente = $planDivision['porcentaje'];
				$this->tasaImpuesto = $planDivision['tasa'];

				// Si no es toda dividida genera factura por el resto en el Bierzo
				if ($this->coeficienteCliente < 100)
				{
					$this->puntoVentaDivision_id = 0;
					$retorno1 = PedidoFacturaAnitaDeferSupport::tomarYProgramar(
						Self::generaUnaFacturaPorPedido($data, $cliente, $pedido)
					);
					if ($this->resultadoFacturaPedidoConError($retorno1)) {
						return [$retorno1];
					}

					$this->ventaOrigenIdDivision = (int) ($retorno1['venta_id'] ?? 0);

					// Cambia punto de venta de Villa
					$this->puntoVentaDivision_id = config('facturacion.PUNTOVENTA_DIVISION_ID');
					$data['puntoventa_id'] = $this->puntoVentaDivision_id;
				}
				elseif ($this->coeficienteCliente == 100)
				{
					// Cambia punto de venta si es solo Villa al 100%
					$this->puntoVentaDivision_id = config('facturacion.PUNTOVENTA_DIVISION_LOCAL_ID');
					$data['puntoventa_id'] = $this->puntoVentaDivision_id;
					$this->puntoventaremito_id = $data['puntoventaremito_id'];

					// Lee punto de venta del remito
					$puntoventaremito = null;
					if ($this->puntoventaremito_id >= 1)
						$puntoventaremito = $this->puntoventaRepository->find($this->puntoventaremito_id);

					if (VillafrancaFacturacionSupport::esReparto101($pedido)
						&& FacturacionAnitaGrabacionSupport::habilitada()) {
						$refPendmae = $this->reservarReferenciaPendmaeVillafrancaReparto101($cliente);
						if (isset($refPendmae['error'])) {
							return [$refPendmae];
						}
						$data = VillafrancaFacturacionSupport::aplicarReferenciaPendmae($data, $refPendmae);
					}

					// Genera remito
					$retorno1 = Self::generaUnRemito($data, $cliente, $pedido, config('facturacion.TIPO_REMITO'), 
						config('facturacion.LETRA_REMITO'), $puntoventaremito->codigo, $puntoventaremito->empresas->codigo);
					if ($this->resultadoFacturaPedidoConError($retorno1)) {
						return [$retorno1];
					}

					// 101 (huérfana): PV 00001 + numerador sucursal 1. Resto 100%: PV 15.
					if (VillafrancaFacturacionSupport::esReparto101($pedido)) {
						$pv101 = VillafrancaFacturacionSupport::idPuntoVentaReparto101();
						if ($pv101 <= 0) {
							return [[
								'error' => 'Error punto de venta Villafranca',
								'mensaje' => 'No está configurado el punto de venta Villafranca sucursal 1 para el reparto 101.',
							]];
						}
						$this->puntoVentaDivision_id = $pv101;
					} else {
						$this->puntoVentaDivision_id = config('facturacion.PUNTOVENTA_DIVISION_ID');
					}
					$data['puntoventa_id'] = $this->puntoVentaDivision_id;						
				}

				$this->flGrabaComprobanteDividido = true;

				// Graba comprobante dividido (Villafranca / sucursal 15): se emite, pero no se muestra en el OK
				$retorno2 = PedidoFacturaAnitaDeferSupport::tomarYProgramar(
					Self::generaUnaFacturaPorPedido($data, $cliente, $pedido)
				);

				// Solo artículos NO DIVIDE: la factura Bierzo ya lleva todo el pedido.
				// Con 100 % Villafranca no hay factura Bierzo y la pata vacía sigue siendo error.
				if (! empty($retorno2['division_sin_lineas']) && $this->coeficienteCliente < 100) {
					$retorno = [$retorno1];
				} else {
					$retorno2 = $this->ocultarComprobanteDivididoEnMensaje($retorno2);
					$retorno = [$retorno1, $retorno2];
				}
		}

		if ($retorno === null) {
			$this->flGrabaComprobanteDividido = false;
			$this->flDivide = false;
			$this->usaNumeradorVillafrancaPropio = false;
			$this->numeroReservadoVillafrancaReparto101 = 0;
			$this->ventaOrigenIdDivision = 0;

			$retorno = [PedidoFacturaAnitaDeferSupport::tomarYProgramar(
				Self::generaUnaFacturaPorPedido($data, $cliente, $pedido)
			)];
		}

		return $retorno;
	}

	public function generaUnaFacturaPorPedido(array $data, $cliente, $pedido)
	{
		if (empty($data[ElBierzoFacturacionCaeaSaltoSupport::FLAG_INTERNO])) {
			$data[ElBierzoFacturacionCaeaSaltoSupport::FLAG_INTERNO] = true;

			return ElBierzoFacturacionCaeaSaltoSupport::ejecutarConReintento(
				$data,
				fn (array $dataSalto) => $this->generaUnaFacturaPorPedido($dataSalto, $cliente, $pedido)
			);
		}
		unset($data[ElBierzoFacturacionCaeaSaltoSupport::FLAG_INTERNO]);

		PedidoFacturacionProfiler::etapa('emision_una_factura_inicio');

		// Pedido: exige ítems pesados. Remito (Anita / por lo real): manda remito_articulo.kilo.
		$pedido_articulo_ids = $data['pedido_articulo_ids'] ?? [];
		if (! $this->facturandoDesdeRemitoId
			&& (! is_array($pedido_articulo_ids) || $pedido_articulo_ids === [])) {
			return ['error' => 'No se puede facturar: el pedido no tiene ítems pesados. Cargue la pesada de al menos un ítem.'];
		}

		$cliente_id = $data['cliente_id'];
		$puntoventa_id = $data['puntoventa_id'];
		$tipoTransaccion_id = $data['tipotransaccion_id'];
		$fechaFactura = $data['fechafactura'];
		$leyenda = $data['leyendafactura'];
		$actividad_arca_id = $data['actividad_arca_id'];
		$pedido_id = $data['pedido_id'];

		$deposito = $this->depositoIdDesdePayload($data, $cliente, $pedido);

		$this->descuentoPie = $data['descuentopie'];
		$this->descuentoLinea = 0;
		$this->descuentoImportePie = $data['descuentoimportepie'];
		$this->cantidadBulto = $this->normalizarCantidadBulto($data['cantidadbulto'] ?? 0);
		$this->puntoventaremito_id = $data['puntoventaremito_id'];
		$this->asignarDatosExportacionDesdeRequest($data);

		$this->cuentacontable_id = $cliente->cuentacontable_id;
		$this->codigoCuentaContable = $cliente->cuentascontables?->codigo ?? '';

		if (isset($cliente->condicionventa_id))
			$condicionventa_id = $cliente->condicionventa_id;
		else
			$condicionventa_id = null;

		// Lee el tipo de transaccion
		$tipotransaccion = $this->tipotransaccionRepository->find($tipoTransaccion_id);
		if ($errorNc = $this->errorNotaCreditoDesdePedidoORemito(
			$tipotransaccion,
			$this->facturandoDesdeRemitoId ? 'remito' : 'pedido'
		)) {
			return $errorNc;
		}

		// Recalcula la factura (pedido o remito Bierzo)
		PedidoFacturacionProfiler::etapa('calcula_factura_inicio');
		if ($this->facturandoDesdeRemitoId) {
			$calculoFactura = Self::calculaFacturaPorRemito($data);
		} else {
			$calculoFactura = Self::calculaFacturaPorPedido($data);
		}
		PedidoFacturacionProfiler::etapa('calcula_factura_fin');

		if (! is_array($calculoFactura) || isset($calculoFactura['error'])) {
			$errorCalculo = ['error' => $calculoFactura['error'] ?? 'No se pudo calcular la factura del pedido.'];
			if (! empty($calculoFactura['division_sin_lineas'])) {
				$errorCalculo['division_sin_lineas'] = true;
			}

			return $errorCalculo;
		}

		if (empty($calculoFactura['datosfactura'])) {
			return ['error' => 'No hay datos para facturar el pedido.'];
		}

		$dataFactura = $calculoFactura['datosfactura'];
		$conceptosTotales = $calculoFactura['conceptostotales'];
		$datosCliente = $calculoFactura['datoscliente'];
		$totalComprobante = $calculoFactura['totalcomprobante'];
		$moneda_id = $calculoFactura['datosfactura'][0]['moneda_id'];
		$centrocosto_id = null;

		if ($totalComprobante == 0.)
			return ['error' => 'Factura en 0'];

		if (EntornoEmpresaSupport::esInterforming()) {
			$monedaRequest = (int) ($data['moneda_id'] ?? 0);
			if ($monedaRequest > 0) {
				$moneda_id = $monedaRequest;
				foreach ($dataFactura as $i => $linea) {
					$dataFactura[$i]['moneda_id'] = $moneda_id;
				}
			}
		}

		$cotizacion = $this->cotizacionService->calculaCotizacionVenta($fechaFactura, $moneda_id);
		if (EntornoEmpresaSupport::esInterforming()) {
			$cotRequest = (float) ($data['cotizacion'] ?? 0);
			if ($cotRequest > 0) {
				$cotizacion = $cotRequest;
			} else {
				$cotPedido = (float) ($pedido->cotizacion ?? 0);
				if ($cotPedido > 1.0001) {
					$cotizacion = $cotPedido;
				}
			}
		}

		$this->sincronizarLugarEntregaPedido($pedido);
		$provinciaPercepcion = $this->provinciaPercepcionDesdePedido($cliente, $pedido);

		// Saca letra del comprobante
		$condicioniva = $this->condicionivaRepository->find($cliente->condicioniva_id);
		$letra = 'Z';
		if ($condicioniva)
			$letra = $condicioniva->letra;

		$this->aplicarTipotransaccionSegunClienteMonto(
			$data,
			$cliente,
			(float) $totalComprobante,
			(string) $letra,
			$tipoTransaccion_id
		);

		// Calcula vencimientos
		$cuentaCorriente = $this->calculaCondicionVenta($fechaFactura, 
														$totalComprobante, 
														$pedido->condicionventa_id);
		$cuentaCorriente = $this->aplicarVencimientoVillafrancaSiCorresponde($cuentaCorriente, $fechaFactura);

		// Saca letra del comprobante
		$condicioniva = $this->condicionivaRepository->find($cliente->condicioniva_id);
		$letra = 'Z';
		if ($condicioniva)
			$letra = $condicioniva->letra;

		// Lee punto de venta
		$puntoventa = $this->puntoventaRepository->find($puntoventa_id);
		$cuentaCorriente = $this->aplicarVencimientoVillafrancaSiCorresponde($cuentaCorriente, $fechaFactura, $puntoventa);

		// Lee punto de venta del remito
		$puntoventaremito = null;
		if ($this->puntoventaremito_id >= 1)
			$puntoventaremito = $this->puntoventaRepository->find($this->puntoventaremito_id);

		// Interforming factura PED/PEX sin remito borrador (REB/REX): remito opcional.
		$requiereRemitoPv = $puntoventa
			&& $puntoventa->modofacturacion != 'M'
			&& ! EntornoEmpresaSupport::esInterforming();

		if ($puntoventa && ($requiereRemitoPv ? $puntoventaremito : true))
		{
			// Lee empresa
			$empresa = Empresa::find($puntoventa->empresa_id);
			$empresa_id = $puntoventa->empresa_id;

			// Lee el tipo de transaccion
			$tipotransaccion = $this->tipotransaccionRepository->find($tipoTransaccion_id);

			// Pide numero de factura
			$codigoTipoTransaccion = $tipotransaccion->codigo;
			$this->nombreTipoTransaccion = $tipotransaccion->nombre;
			$signo = $tipotransaccion->signo == 'S' ? 1. : -1.;

			$tipoAnita = $this->tipoAnitaSegunCodigoAfip($tipotransaccion, $codigoTipoTransaccion);
			$emiteRemito = $this->tipoEmiteRemito($tipotransaccion);

			// Numera factura con web service si es factura electronica
			$numeroReservadoVillafranca = false;
			if ($this->debeUsarNumeradorVillafrancaPropio()) {
				if ((int) $this->numeroReservadoVillafrancaReparto101 > 0) {
					$numero = (int) $this->numeroReservadoVillafrancaReparto101;
				} else {
					$numero = $this->reservarNumeroVillafrancaReparto101('FAC', $letra);
					if (is_array($numero)) {
						return $numero;
					}
					$this->numeroReservadoVillafrancaReparto101 = (int) $numero;
				}
				$numeroReservadoVillafranca = true;
			} else {
			PedidoFacturacionProfiler::etapa('numeracion_factura_inicio');
			$modoClienteFce = $this->hidratarContextoFceCliente($data, $cliente, $totalComprobante);
			$this->facturaelectronicaService->armaTipoTransaccion($letra, $modoClienteFce, $codigoTipoTransaccion,
																	$puntoventa, $totalComprobante);
			switch($puntoventa->modofacturacion)
			{
				case 'C':
				case 'E':
					$forzado = (int) ($data['numerocomprobante_forzado'] ?? 0);
					if ($forzado > 0 && $this->caeYaAutorizado !== null) {
						$numero = $forzado - 1;
					} elseif ($forzado > 0 && ! $this->numeroFiscalYaOcupadoEnErp($puntoventa, (string) $codigoTipoTransaccion, $forzado)) {
						$numero = $forzado - 1;
					} else {
						$numero = $this->ultimoNumeroComprobanteArca(
							$empresa->nroinscripcion,
							$codigoTipoTransaccion,
							$puntoventa,
							\App\Support\Ventas\ArcaWsfeEmisionResiliencia::opcionesTimeoutSoap($data['opciones_emision'] ?? null),
						);
					}
					break;
			case 'A':
				$numero = $this->ultimoNumeroBaseModoCaea(
					$data,
					$puntoventa,
					$tipotransaccion,
					$tipoTransaccion_id,
					$letra,
				);
				break;
			case 'M':
				$numero = $this->ultimoNumeroBaseModoManual(
					$puntoventa,
					$tipotransaccion,
					$letra,
					$cliente,
					$totalComprobante,
				);
				break;
			}
			if (is_array($numero)) {
				return $numero;
			}
			}
			PedidoFacturacionProfiler::etapa('numeracion_factura_fin');

			if ($numero != -1)
			{
				if (! $numeroReservadoVillafranca) {
					$numero++;
				}

				PedidoFacturacionProfiler::etapa('numeracion_remito_anita_inicio');
				// Remito solo con FAC/FCE. NC/ND no numeran ni persisten remito.
				$numeroremito = 0;
				if ($emiteRemito)
				{
				if ($this->flDivide)
				{
					if (!$this->flGrabaComprobanteDividido)
					{
						// Guarda numero del comprobante
						$this->numeroComprobanteDivision = $numero;

						if ($puntoventaremito && $puntoventa->modofacturacion != 'M')
							$numeroremito = $this->ventaRepository->traeUltimoNumeroRemito('REM','R',$puntoventaremito->codigo);
						else	
							$numeroremito = 0;

						$this->numeroRemito = $numeroremito;					
					}
					else
					{
						// Si hay punto de venta de division (villa) es porque graba al 100% en Villa generando factura y remito
						if ($this->puntoVentaDivision_id != 0)
						{
							// Genera numero de Remito							
							if ($puntoventaremito && $puntoventa->modofacturacion != 'M')
								$numeroremito = $this->ventaRepository->traeUltimoNumeroRemito('REM','R',$puntoventaremito->codigo);
							else	
								$numeroremito = 0;

						}
						else // Mantiene numeros de Bierzo
						{
							$numeroremito = $this->numeroRemito;
							$numero = $this->numeroComprobanteDivision;
						}
					}
				}
				else
				{
					if ($this->numeroremitoFijoDesdeRemito !== null && (int) $this->numeroremitoFijoDesdeRemito > 0) {
						$numeroremito = (int) $this->numeroremitoFijoDesdeRemito;
					} elseif ($puntoventaremito && $puntoventa->modofacturacion != 'M')
						$numeroremito = $this->ventaRepository->traeUltimoNumeroRemito('REM','R',$puntoventaremito->codigo);
					else	
						$numeroremito = 0;
				}
				}

				// Villafranca (comprobante dividido) usa el mismo número que la FAC de Bierzo.
				if ($this->flGrabaComprobanteDividido && (int) $this->numeroComprobanteDivision > 0) {
					$numero = (int) $this->numeroComprobanteDivision;
				}

				PedidoFacturacionProfiler::etapa('numeracion_remito_anita_fin');

				// Ferli: remito con el mismo número que la factura (política L8).
				$numeroremito = $this->aplicarPoliticaNumeroRemitoFerli($emiteRemito, (int) $numero, $numeroremito);

				if ($numeroremito === 'error') {
					return [
						'error' => 'Error numerador remito',
						'mensaje' => FacturacionAnitaGrabacionSupport::mensajeErrorNumeradorRemito(method_exists($this->ventaRepository, 'numeradorAnitaQuedoBloqueado') && $this->ventaRepository->numeradorAnitaQuedoBloqueado()),
					];
				}

				// Procesa Factura electronica
				if ($puntoventa->modofacturacion != 'M' || $this->flGrabaComprobanteDividido)
				{
					// Arma tributos
					$tributos = [];
					$this->facturaelectronicaService->armaTributo($conceptosTotales, $tributos, $totalTributo);

					// Arma impuestos
					$impuestos = [];
					$this->facturaelectronicaService->armaImpuesto($conceptosTotales, $impuestos);

					// Arma comprobantes asociados
					$comprobantesAsociados = [];

					$fechaAsignacion = Carbon::parse($fechaFactura);
					$fechaAsignacion->modify('first day of this month');
					
					// Lee moneda
					$moneda = Moneda::find($moneda_id);
					$codigoMoneda = 'PES';
					if ($moneda) {
						$codigoMoneda = (string) ($moneda->codigo ?: $moneda->abreviatura ?: 'PES');
						if ($this->incoterm_id >= 1) {
							$this->monedaExportacion = $moneda->nombre;
						}
					}
					$codigoMonedaAfip = \App\Support\Contable\LibroIvaDigital\LibroIvaDigitalMapeosSupport::codigoMonedaAfip(
						$codigoMoneda,
						$moneda->nombre ?? null
					);
					$dataCAE = [
							'codigoempresa' => $empresa->codigo,
							'tipodoc' => $cliente->tipodocumentos?->codigoexterno ?? 99,
							'numerodocumento' => $cliente->numerodocumento,
							'condicioniva_id' => $cliente->condicioniva_id,
							'numerocomprobante' => $numero,
							'fechacomprobante' => date('Ymd', strtotime($fechaFactura)),
							'total' => $totalComprobante,
							'nogravado' => $this->impuestoService->buscaValor($conceptosTotales, 'concepto', 'No Gravado', 'importe'),
							'gravado' => \App\Support\Ventas\Gastronomia\GastronomiaAnitaVenGravadoSupport::gravadoDesdeConceptosTotales($conceptosTotales, abs((float) $totalComprobante)),
							'exento' => $this->impuestoService->buscaValor($conceptosTotales, 'concepto', 'Exento', 'importe'),
							'iva' => $this->impuestoService->buscaValor($conceptosTotales, 'concepto', 'Iva ', 'importe'),
							'logistica' => $this->impuestoService->buscaValor($conceptosTotales, 'concepto', 'Total Logistica', 'importe'),
							'tributo' => $totalTributo,
							'fechavencimiento' => date('Ymd', strtotime($cuentaCorriente[0]['fechavencimiento'])),
							'moneda' => $codigoMonedaAfip,
							'cotizacion' => (strtoupper($codigoMonedaAfip) === 'PES' ? 1. : $cotizacion),
							'tributos' => $tributos,
							'impuestos' => $impuestos,
							'comprobantesasociados' => $comprobantesAsociados,
							'fechaasignaciondesde' => date('Ymd', strtotime($fechaAsignacion)),
							'fechaasignacionhasta' => date('Ymd', strtotime($fechaFactura)),
							'pais' => $cliente->paises?->codigo_afip
								?? $cliente->paises?->codigo
								?? '',
							'nombrecliente' => $cliente->nombre,
							'domicilio' => $cliente->domicilio,
							'formapago' => $cliente->condicionventas?->nombre ?? '',
							'formapagoexportacion' => $this->formaPagoExportacion,
							'incoterms' => $this->abreviaturaIncoterm,
							'obs' => trim((string) ($this->leyendaExportacion ?? '')) !== ''
								? (string) $this->leyendaExportacion
								: (string) ($leyenda ?? ''),
							'obs_comerciales' => trim((string) ($this->mercaderiaExportacion ?? '')) !== ''
								? (string) $this->mercaderiaExportacion
								: ' ',
							'items' => $dataFactura
					];
				}
				PedidoFacturacionProfiler::etapa('arma_contabilidad_inicio');
				try {
					$asientoContable = Self::armaContabilidad($dataFactura, $conceptosTotales, $empresa->id, $totalComprobante);
					$this->assertAsientoIvaPrecioFerli($dataFactura, $conceptosTotales, $asientoContable);
				} catch (\Throwable $e) {
					return ['error' => $e->getMessage()];
				}
				PedidoFacturacionProfiler::etapa('arma_contabilidad_fin');

				// Detalle asiento (ERP + ctamov): "FAC 1296 MORA CARLOS ARIEL" — solo factura por pedido Bierzo.
				// No tocar gastronomía/estacionamiento AGG (usan otros flujos / grabaFacturaERP).
				$nombreClienteAsiento = preg_replace('/[^A-Za-z0-9 ]/', '', (string) ($cliente->nombre ?? ''));
				$nombreClienteAsiento = trim(preg_replace('/\s+/', ' ', $nombreClienteAsiento) ?? '');
				$detalleContable = trim($tipoAnita.' '.$numero.' '.$nombreClienteAsiento);

				// Graba la factura
				PedidoFacturacionProfiler::etapa('tx_inicio');
				// Punto de no retorno: tras DB::commit() el comprobante ya existe; una falla posterior
				// no se revierte ni se informa como error (el operador reintenta y duplica).
				$commitRealizado = false;
				DB::beginTransaction();
				try 
				{
					$deferAnitaPedido = PedidoFacturaAnitaDeferSupport::debeDiferir();
					$omitirAnitaAsiento = false;
					$tipoAnita = $this->tipoAnitaSegunCodigoAfip($tipotransaccion, $codigoTipoTransaccion);

					$ventaPedidoId = $pedido_id ?: null;
					$ventaRemitoId = $this->facturandoDesdeRemitoId ?: null;
					// Si la cabecera es Remito, el FK pedido vive en remito.pedido_id
					if ($this->facturandoDesdeRemitoId && isset($pedido->pedido_id)) {
						$ventaPedidoId = $pedido->pedido_id ?: null;
					}

					$venta = ['fecha' => $fechaFactura,
						'fechajornada' => $fechaFactura,
						'empresa_id' => $empresa_id,
						'tipotransaccion_id' => $tipoTransaccion_id,
						'puntoventa_id' => $puntoventa->id,
						'numerocomprobante' => $numero,
						'actividad_arca_id' => $actividad_arca_id,
						'cliente_id' => $cliente->id,
						'condicionventa_id' => $pedido->condicionventa_id,
						'vendedor_id' => $pedido->vendedor_id,
						'transporte_id' => $pedido->transporte_id,
						'total' => $totalComprobante * $signo,
						'moneda_id' => $moneda_id,
						'cotizacion' => $cotizacion,
						'estado' => ' ',
						'usuario_id' => Auth::id(),
						'leyenda' => $leyenda,
						'descuento' => $this->descuentoPie,
						'descuentointegrado' => ' ',
						'lugarentrega' => $pedido->lugarentrega,
						'cliente_entrega_id' => $pedido->cliente_entrega_id,
						'codigo' => $tipoAnita.' '.$letra.'-'.
										str_pad(FerliRinNumeracionSupport::sucursalParaCodigo($tipotransaccion, (string) ($puntoventa->codigo ?? '')), config('facturacion.DIGITOS_SUCURSAL'), "0", STR_PAD_LEFT).'-'.
										str_pad($numero, config('facturacion.DIGITOS_COMPROBANTE'), "0", STR_PAD_LEFT),
						'codigo_afip' => (int) preg_replace('/\D+/', '', (string) $codigoTipoTransaccion) ?: null,
						'nombre' => $cliente->nombre,
						'domicilio' => $cliente->domicilio,
						'localidad_id' => $cliente->localidad_id,
						'provincia_id' => $provinciaPercepcion,
						'pais_id' => $cliente->pais_id,
						'codigopostal' => $cliente->codigopostal,
						'email' => $cliente->email,
						'telefono' => $cliente->telefono,
						'nroinscripcion' => $cliente->numerodocumento ?? $cliente->nroinscripcion ?? null,
						'condicioniva_id' => $cliente->condicioniva_id,
						'puntoventaremito_id' => $emiteRemito ? $this->puntoventaremito_id : null,
            			'numeroremito' => $emiteRemito ? $numeroremito : 0,
						'cantidadbulto' => $this->cantidadBulto,
						'pedido_id' => $ventaPedidoId,
						'remito_id' => $emiteRemito ? $ventaRemitoId : null,
						'venta_origen_id' => VillafrancaFacturacionSupport::ventaOrigenIdParaGrabar(
							(int) $puntoventa->id,
							(int) $this->ventaOrigenIdDivision
						),
					];	

					$this->cederNumeroArcaSiLoOcupaEspejoAnita(
						$puntoventa,
						(string) $codigoTipoTransaccion,
						(int) $numero,
					);

					// Graba venta (reintento si otra emisión concurrente tomó el mismo número CAEA/manual Bierzo)
					$intentoCreateVenta = 0;
					$maxReintentosNumeracion = EntornoEmpresaSupport::esElBierzo() ? 3 : 1;
					while (true) {
						try {
							$vta = $this->ventaRepository->create($venta);
							break;
						} catch (QueryException $e) {
							$modoPv = (string) ($puntoventa->modofacturacion ?? '');
							$puedeRenumerarErp = $modoPv === 'A'
								|| ($modoPv === 'M' && EntornoEmpresaSupport::esElBierzo());
							$esColisionNumero = VentaNumerocomprobanteUnicidadSupport::esViolacionNumerocomprobante($e);
							$esLockWait = EntornoEmpresaSupport::esElBierzo()
								&& DbContencionSupport::esErrorReintentable($e);
							if (
								$intentoCreateVenta >= $maxReintentosNumeracion
								|| ! $puedeRenumerarErp
								|| (! $esColisionNumero && ! $esLockWait)
							) {
								throw $e;
							}

							$numero = $this->siguienteNumerocomprobanteTrasColision(
								$puntoventa,
								$tipotransaccion,
								$letra,
								$cliente,
								$totalComprobante,
								(int) ($venta['numerocomprobante'] ?? 0),
							);

							$venta['numerocomprobante'] = $numero;
							$venta['codigo'] = $tipoAnita.' '.$letra.'-'
								.str_pad(FerliRinNumeracionSupport::sucursalParaCodigo($tipotransaccion, (string) ($puntoventa->codigo ?? '')), config('facturacion.DIGITOS_SUCURSAL'), '0', STR_PAD_LEFT).'-'
								.str_pad((string) $numero, config('facturacion.DIGITOS_COMPROBANTE'), '0', STR_PAD_LEFT);

							if (isset($dataCAE) && is_array($dataCAE)) {
								$dataCAE['numerocomprobante'] = $numero;
							}

							$detalleContable = trim($tipoAnita.' '.$numero.' '.$nombreClienteAsiento);

							if ($this->flDivide && ! $this->flGrabaComprobanteDividido) {
								$this->numeroComprobanteDivision = $numero;
							}

							$intentoCreateVenta++;
							Log::warning('facturacion.pedido.numeracion_duplicada_reintento', [
								'pedido_id' => $pedido_id ?? null,
								'puntoventa_id' => $puntoventa->id,
								'numerocomprobante' => $numero,
								'intento' => $intentoCreateVenta,
								'lock_wait' => $esLockWait && ! $esColisionNumero,
							]);
						}
					}
					PedidoFacturacionProfiler::etapa('graba_venta_ok');

					$referenciaFactura = $vta->codigo;

					// Graba venta de exportacion si existen parametros
					if ($this->formapago_id >= 1)
					{
						$ventaExportacion = [
							'venta_id' => $vta->id,
							'incoterm_id' => $this->incoterm_id,
							'formapago_id' => $this->formapago_id,
							'mercaderia' => $this->mercaderiaExportacion,  
							'leyendaexportacion' => $this->leyendaExportacion,
							'peso_neto' => $this->pesoNetoExportacion > 0 ? $this->pesoNetoExportacion : null,
						];

						$vtaExportacion = $this->venta_exportacionRepository->create($ventaExportacion);
					}

					// Graba impuestos
					foreach($conceptosTotales as $conc)
					{
						// Graba solo los importes distintos a 0
						if ($conc['importe'] != 0)
						{
							if ($conc['impuesto_id'] ?? null)
								$impuesto = $conc['impuesto_id'] == 0 ? null : $conc['impuesto_id'];
							else	
								$impuesto = null;

							$data = [
									'venta_id' => $vta->id,
									'concepto' => $conc['concepto'],
									'baseimponible' => $conc['baseimponible'] ?? 0,
									'tasa' => $conc['tasa'],
									'importe' => $conc['importe'],
									'provincia_id' => $conc['provincia_id'] ?? null,
									'impuesto_id' => $impuesto
							];
							$this->venta_impuestoRepository->create($data);
						}
					} 
					\App\Support\Ventas\VentaSircipSupport::grabar((int) $vta->id, $conceptosTotales);
					// Graba cuenta corriente. El RIN no imputa: solo marca la baja del pedido.
					if ($this->tipoImputaCuentaCorriente($tipotransaccion)) {
					foreach($cuentaCorriente as $cuota)
					{
						$data = [
							'fecha' => $fechaFactura,
							'fechavencimiento' => $cuota['fechavencimiento'],
							'cliente_id' => $cliente->id,
							'total' => $cuota['total'] * $signo,
							'moneda_id' => $moneda_id,
							'cotizacion' => $cotizacion,
							'venta_id' => $vta->id,
							'cobranza_id' => null,
							'empresa_id' => $empresa_id
						];
						$this->cliente_cuentacorrienteRepository->create($data);
					}
					}

					// Graba items
					PedidoFacturacionProfiler::etapa('items_stock_inicio');
					$dataArticuloMovimiento = [];
					foreach ($dataFactura as $item)
					{
						$dataArticuloMovimiento = [
							'fecha' => $fechaFactura,
							'fechajornada' => $fechaFactura,
							'tipotransaccion_id' => $tipoTransaccion_id,
							'venta_id' => $vta->id,
							'pedido_articulo_id' => $item['pedido_articulo_id'],
							'ordentrabajo_id' => null,
							'lote' => 0,
							'articulo_id' => $item['articulo_id'],
							'detalle' => $item['descripcion'], 
							'combinacion_id' => null,
							'codigocombinacion' => null,
							'modulo_id' => null,
							'concepto' => $tipotransaccion->nombre,
							'cantidad' => $item['cantidad'],
							'pieza' => $item['pieza'] ?? 0,
							'caja' => $item['caja'] ?? 0,
							'precio' => $item['preciosindescuento'],
							'impuesto_id' => $item['impuesto_id'],
							'costo' => 0,
							'despacho' => $item['despacho'],
							'loteimportacion_id' => $item['loteimportacion_id'],
							'descuento' => $item['descuento'],
							'descuentointegrado' => $item['descuentointegrado'],
							'deposito_id' => $deposito,
							'moneda_id' => $item['moneda_id'],
							'incluyeimpuesto' => $item['incluyeimpuesto'],
							'listaprecio_id' => $item['listaprecio_id'],
							'talle_id' => null,
						];

						$venta_emision = $this->venta_emisionRepository->create($dataArticuloMovimiento);

						$dataFirmado = \App\Support\Ventas\TipotransaccionOperacionStockSupport::firmarPayloadDesdeTipotransaccion(
							$dataArticuloMovimiento,
							$tipotransaccion
						);
						if ($dataFirmado !== null) {
							$articulo_movimiento = $this->articulo_movimientoService->
											guardaArticuloMovimiento('create',
											$dataFirmado, null);
						}

						if (EntornoEmpresaSupport::esInterforming()) {
							$this->acumularCantidadFacturadaPedidoArticulo(
								(int) ($item['pedido_articulo_id'] ?? 0),
								(float) ($item['cantidad'] ?? 0)
							);
						}
					}
					PedidoFacturacionProfiler::etapa('items_stock_fin');

					// C/E ARCA online: no ctamov hasta CAE. Diferido Bierzo: ctamov post-respuesta.
					$omitirAnitaAsiento = $deferAnitaPedido
						|| FacturacionCircuitoAfipSupport::esModoEmisionArcaOnline($puntoventa->modofacturacion ?? null)
						|| ! $this->replicaFacturacionAdministrativaEnAnita();
					PedidoFacturacionProfiler::etapa($omitirAnitaAsiento ? 'asiento_erp_sin_anita_inicio' : 'asiento_erp_anita_inicio');
					Self::grabaAsientoContable($asientoContable, $empresa_id, $fechaFactura, $vta->id, $detalleContable, $centrocosto_id,
											$moneda_id, $cotizacion, $signo, $cliente->cuentacontable_id,
											substr($venta['codigo'],0,3), $letra, $puntoventa->codigo, $venta['numerocomprobante'],
											$puntoventa->modofacturacion ?? null,
											isset($venta['fechajornada']) ? (string) $venta['fechajornada'] : null,
											$omitirAnitaAsiento);
					PedidoFacturacionProfiler::etapa($omitirAnitaAsiento ? 'asiento_erp_sin_anita_fin' : 'asiento_erp_anita_fin');
					
					PedidoFacturacionProfiler::etapa('remito_erp_inicio');
					// Remito ERP solo FAC/FCE (administración Bierzo; no gastronomía/estacionamiento/NC)
					$esPataVillaDeSplit = EntornoEmpresaSupport::esElBierzo()
						&& $this->flDivide
						&& $this->flGrabaComprobanteDividido
						&& (float) $this->coeficienteCliente < 100;
					if ($emiteRemito && $this->facturandoDesdeRemitoId && ! $esPataVillaDeSplit) {
						app(\App\Services\Ventas\RemitoService::class)->marcarFacturado(
							(int) $this->facturandoDesdeRemitoId,
							(int) $vta->id
						);
					} elseif ($emiteRemito && ! $this->facturandoDesdeRemitoId && ! $esPataVillaDeSplit && (int) $numeroremito > 0 && $puntoventaremito) {
						$remitoService = app(\App\Services\Ventas\RemitoService::class);
						$remitoPendiente = \App\Models\Ventas\Remito::query()
							->where('pedido_id', $pedido_id)
							->where('estadoremito', \App\Support\Ventas\RemitoEstadosSupport::ESTADOREMITO_PENDIENTE)
							->whereNull('venta_id')
							->orderByDesc('id')
							->first();

						if ($remitoPendiente) {
							$remitoService->marcarFacturado((int) $remitoPendiente->id, (int) $vta->id);
						} else {
							$persistRemito = $remitoService->persistirDesdeFactura([
								'venta' => $vta,
								'pedido' => $pedido,
								'puntoventa_id' => $this->puntoventaremito_id,
								'numero' => $numeroremito,
								'items' => $dataFactura,
								'origen' => 'factura',
								'estadoremito' => \App\Support\Ventas\RemitoEstadosSupport::ESTADOREMITO_FACTURADO,
								'estado' => 'F',
								'venta_id' => $vta->id,
								'pedido_id' => $pedido_id,
								'sin_transaction' => true,
							]);
							if (! empty($persistRemito['error'])) {
								throw new Exception('Error grabando remito ERP: '.$persistRemito['error']);
							}
						}
					}
					PedidoFacturacionProfiler::etapa('remito_erp_fin');

					// Marca Pedido como facturado (si aplica)
					$pedidoIdMarcar = $ventaPedidoId ?: $pedido_id;
					if ($pedidoIdMarcar) {
						PedidoItemCierreFaltaStockSupport::cerrarItemsSinPesadaDelPedido((int) $pedidoIdMarcar);
						$this->pedidoRepository->update([
							'estado' => PedidoEstadoErpSupport::FACTURADO,
							'estadopedido' => 'Facturado',
						], $pedidoIdMarcar);
					}

					$anitaPendientePedido = null;
					$vencaePendientePedido = null;
					PedidoFacturacionProfiler::etapa($deferAnitaPedido ? 'anita_venta_diferida' : 'anita_venta_sincrona_inicio');

					if ($puntoventa->modofacturacion != 'M' || $this->flGrabaComprobanteDividido)
					{
						$anitaPedidoId = (int) ($pedidoIdMarcar ?: 0);
						$codigoPuntoventaRemito = $emiteRemito ? ($puntoventaremito->codigo ?? 0) : 0;
						$numeroremito = $emiteRemito ? $numeroremito : 0;
						$replicaAnitaPedido = $this->replicaFacturacionAdministrativaEnAnita();

						if ($replicaAnitaPedido && $deferAnitaPedido) {
							$anitaPendientePedido = [
								'venta_id' => (int) $vta->id,
								'puntoventa_codigo' => $puntoventa->codigo,
								'letra' => $letra,
								'puntoventaremito_codigo' => $codigoPuntoventaRemito,
								'numeroremito' => $numeroremito,
								'venta' => $venta,
								'data_cae' => $dataCAE,
								'conceptos_totales' => $conceptosTotales,
								'cuentacorriente' => $cuentaCorriente,
								'data_factura' => $dataFactura,
								'signo' => $signo,
								'codigo_tipo_transaccion' => $codigoTipoTransaccion,
								'pedido_id' => $anitaPedidoId,
								'referencia_factura' => $referenciaFactura,
								'empresa_codigo' => $empresa->codigo,
								'modo_facturacion_puntoventa' => $puntoventa->modofacturacion ?? null,
								'path_sistema' => PedidoFacturaAnitaArchivosSupport::pathSistemaParaSucursal($puntoventa->codigo),
							];
						} elseif ($replicaAnitaPedido) {
							$anita = $this->grabaAnitaConReintentoPorDuplicado($puntoventa->codigo, $letra, $codigoPuntoventaRemito, $numeroremito,
										$venta, $dataCAE, $conceptosTotales, $cuentaCorriente, $dataFactura, $signo,
										$codigoTipoTransaccion, $anitaPedidoId,
										true, 0, 0, $referenciaFactura, $empresa->codigo,
										null, null, false, false, false, false, $puntoventa->modofacturacion ?? null);

							if (isset($anita['error']))
							{
								if ($anita['error'] == 'Error')
									throw new Exception('Error en grabacion anita. '.$anita['mensaje']);

								if ($anita['error'] == 'Errvend')
									throw new Exception('No tiene vendedor asignado.');
							}
						}

						// ARCA síncrono: numera y valida CAE. vencae a Anita se difiere con la venta.
						PedidoFacturacionProfiler::etapa('arca_caea_inicio');
						Self::solicitaComprobanteARCA($empresa, $codigoTipoTransaccion, substr($venta['codigo'], 0, 3),
							$letra, $puntoventa, $venta['numerocomprobante'], $fechaFactura, $dataCAE, $vta->id,
							$deferAnitaPedido && $replicaAnitaPedido,
							ArcaWsfeEmisionResiliencia::opcionesTimeoutSoap($data['opciones_emision'] ?? null),
							false, false, $replicaAnitaPedido);
						PedidoFacturacionProfiler::etapa('arca_caea_fin');

						if ($omitirAnitaAsiento && ! $deferAnitaPedido && $replicaAnitaPedido) {
							$this->sincronizarCtamovAnitaDeVenta(
								(int) $vta->id,
								substr((string) $venta['codigo'], 0, 3),
								(string) $letra,
								(int) $puntoventa->codigo,
								(int) $venta['numerocomprobante'],
							);
						}

						if ($deferAnitaPedido && $replicaAnitaPedido) {
							$vencaePendientePedido = $this->armarVencaePendienteDesdeCaePendiente([
								'venta_id' => $vta->id,
								'tipo_anita' => substr($venta['codigo'], 0, 3),
								'letra' => $letra,
								'puntoventa' => $puntoventa,
								'numero_comprobante' => $venta['numerocomprobante'],
							]);
						}
					}
					PedidoFacturacionProfiler::etapa('tx_commit');
					DB::commit();
					$commitRealizado = true;

					$ok = $this->respuestaFacturaPedidoOk($venta['codigo'] ?? '');
					$ok['venta_id'] = (int) $vta->id;
					if ((int) ($vta->remito_id ?? 0) > 0) {
						$ok['remito_id'] = (int) $vta->remito_id;
					} elseif ($this->facturandoDesdeRemitoId) {
						$ok['remito_id'] = (int) $this->facturandoDesdeRemitoId;
					}
					if ($pedidoIdMarcar) {
						$ok['pedido_id'] = (int) $pedidoIdMarcar;
					}
					if ($deferAnitaPedido && ($anitaPendientePedido !== null || $vencaePendientePedido !== null)) {
						$ok['anita_pendiente'] = $anitaPendientePedido;
						$ok['vencae_pendiente'] = $vencaePendientePedido;
					}

					return $ok;
				} catch (\Throwable $e) {
					// Ya confirmado: nada que revertir ni borrar en Anita. Se informa éxito con aviso y la
					// réplica diferida se adjunta para que el llamador (programarDesdeResultados) la encole.
					if ($commitRealizado) {
						Log::critical('facturacion.error_post_commit', [
							'contexto' => 'generaUnaFacturaPorPedido',
							'venta_id' => (int) ($vta->id ?? 0),
							'factura' => $venta['codigo'] ?? null,
							'mensaje' => $e->getMessage(),
							'origen' => basename($e->getFile()).':'.$e->getLine(),
						]);

						$ok = isset($ok) && is_array($ok) ? $ok : $this->respuestaFacturaPedidoOk($venta['codigo'] ?? '');
						$ok['venta_id'] = (int) ($vta->id ?? 0);
						if (! empty($deferAnitaPedido) && (($anitaPendientePedido ?? null) !== null || ($vencaePendientePedido ?? null) !== null)) {
							$ok['anita_pendiente'] = $anitaPendientePedido ?? null;
							$ok['vencae_pendiente'] = $vencaePendientePedido ?? null;
						}
						$ok['aviso_caea'] = $this->mensajeAvisoPostCommit((string) ($venta['codigo'] ?? ''));

						return $ok;
					}

					DB::rollback();

					Log::error('facturacion.pedido.emision_rollback', [
						'error' => $e->getMessage(),
						'remito_id' => $this->facturandoDesdeRemitoId,
						'pedido_id' => $pedido_id ?? null,
						'puntoventa_id' => $puntoventa->id ?? null,
						'codigo' => $venta['codigo'] ?? null,
						'numero' => $venta['numerocomprobante'] ?? null,
					]);

					// Con Anita diferida no se escribió Informix (salvo lectura del numerador remito).
					// Sin diferir, el asiento pudo haber dejado ctamov huérfano.
					if (! $deferAnitaPedido && $this->replicaFacturacionAdministrativaEnAnita() && ($venta['codigo'] ?? '') !== '') {
						try {
							self::borraAnita(
								substr((string) $venta['codigo'], 0, 3),
								$letra,
								$puntoventa->codigo,
								$venta['numerocomprobante'],
								$empresa->codigo,
								false,
								$puntoventa->modofacturacion ?? null,
							);
						} catch (\Throwable $cleanupEx) {
							Log::warning('facturacion.pedido.cleanup_anita_post_rollback', [
								'codigo' => $venta['codigo'] ?? null,
								'mensaje' => $cleanupEx->getMessage(),
								'origen' => $e->getMessage(),
							]);
						}
					}

					$msg = $e->getMessage();
					if ($e instanceof QueryException
						&& str_contains($msg, 'venta_codigo_afip_puntoventa_numerocomprobante_unique')) {
						return ['error' => 'Ya existe un comprobante con ese punto de venta, tipo AFIP y número. Reintente.'];
					}

					return $this->errorFacturacionParaOperador($e);
				}
			}

			return ['error' => 'No se pudo numerar el comprobante.'];
		}
		else
			return ['error' => 'Error con punto de venta asignado'];

		return ['error' => 'No se pudo generar la factura del pedido.'];
	}

	/**
	 * OK de factura de pedido. La de Villafranca (división / sucursal 15) se emite
	 * igual, pero el mensaje final solo debe mostrar la de El Bierzo.
	 */
	private function respuestaFacturaPedidoOk(string $codigo): array
	{
		$payload = ['factura' => $codigo];

		return $this->ocultarComprobanteDivididoEnMensaje($payload);
	}

	/**
	 * @param  array<int|string, mixed>  $retorno
	 * @return array<int|string, mixed>
	 */
	protected function anexarUrlImpresionSesion($retorno, ?array $dataOrigen = null)
	{
		if (! is_array($retorno) || $retorno === []) {
			return $retorno;
		}
		// CAE OK en ERP pero réplica Anita fallida: igual hay que imprimir factura/remito.
		$permiteConErrorAnita = ! array_is_list($retorno)
			&& (($retorno['anita_ok'] ?? null) === false)
			&& (int) ($retorno['venta_id'] ?? 0) > 0;
		if (! array_is_list($retorno) && ! empty($retorno['error']) && ! $permiteConErrorAnita) {
			return $retorno;
		}

		$items = array_is_list($retorno) ? $retorno : [$retorno];
		$ventaId = 0;
		$remitoId = 0;
		$pedidoId = 0;
		foreach ($items as $item) {
			if (! is_array($item)) {
				continue;
			}
			$itemConErrorAnita = (($item['anita_ok'] ?? null) === false) && (int) ($item['venta_id'] ?? 0) > 0;
			if (! empty($item['error']) && ! $itemConErrorAnita) {
				continue;
			}
			$itemVentaId = (int) ($item['venta_id'] ?? 0);
			if ($itemVentaId > 0 && empty($item['ocultar_mensaje']) && PedidoFacturaAnitaArchivosSupport::esVentaIdVisible($itemVentaId)) {
				$ventaId = $itemVentaId;
			}
			if ((int) ($item['remito_id'] ?? 0) > 0) {
				$remitoId = (int) $item['remito_id'];
			}
			if ((int) ($item['pedido_id'] ?? 0) > 0) {
				$pedidoId = (int) $item['pedido_id'];
			}
		}

		$retornoIndex = is_array($dataOrigen) ? (string) ($dataOrigen['retorno_index'] ?? '') : '';
		// Sin retorno explícito: pedidos → index de pedidos; resto → index de facturas.
		if ($retornoIndex === '') {
			$retornoIndex = $pedidoId > 0
				? PedidoListadoSupport::pathRetornoIndex()
				: FacturaListadoSupport::pathRetornoIndex();
		}
		if (! ComprobanteImpresionResolverSupport::dispararProcesoImpresionAlFacturar($ventaId, $remitoId, $pedidoId)) {
			return $retorno;
		}
		$autoEnviar = ComprobanteImpresionResolverSupport::enviarAutomaticoAlFacturar($ventaId, $remitoId, $pedidoId);
		$url = ComprobanteImpresionSesionUrlSupport::postFacturacion($ventaId, $remitoId, $pedidoId, $retornoIndex, $autoEnviar);
		if ($url === null) {
			return $retorno;
		}

		foreach ($items as $i => $item) {
			if (! is_array($item) || ! empty($item['ocultar_mensaje'])) {
				continue;
			}
			$itemConErrorAnita = (($item['anita_ok'] ?? null) === false) && (int) ($item['venta_id'] ?? 0) > 0;
			if (! empty($item['error']) && ! $itemConErrorAnita) {
				continue;
			}
			$items[$i]['impresion_url'] = $url;
			break;
		}

		return array_is_list($retorno) ? $items : $items[0];
	}

	private function resultadoFacturaPedidoConError($retorno): bool
	{
		return is_array($retorno) && ! empty($retorno['error']);
	}

	private function acumularCantidadFacturadaPedidoArticulo(int $pedidoArticuloId, float $cantidad): void
	{
		if ($pedidoArticuloId <= 0 || abs($cantidad) < 0.00001) {
			return;
		}
		$item = \App\Models\Ventas\PedidoArticuloInterforming::query()->find($pedidoArticuloId);
		if (! $item) {
			return;
		}
		$item->cantidad_facturada = round((float) ($item->cantidad_facturada ?? 0) + $cantidad, 6);
		$item->save();
	}

	private function omiteDescuentoPieVillafranca(): bool
	{
		return (bool) $this->flGrabaComprobanteDividido && EntornoEmpresaSupport::esElBierzo();
	}

	private function anularDescuentoPieSiVillafranca(): void
	{
		if (! $this->omiteDescuentoPieVillafranca()) {
			return;
		}

		$this->descuentoPie = 0;
		$this->descuentoImportePie = 0;
	}

	/**
	 * El Bierzo: agrega el artículo de flete (SKU configurable) con los kilos del request.
	 *
	 * @param  list<array<string, mixed>>  $dataFactura
	 * @param  array<string, mixed>  $data
	 * @return array{error: string}|null
	 */
	private function anexarFletePedidoSiCorresponde(array &$dataFactura, array $data, int $clienteId, string $fechaFactura): ?array
	{
		$kilos = PedidoFacturaFleteSupport::kilosDesdeRequest($data);
		if ($kilos <= 0 || ! PedidoFacturaFleteSupport::habilitado()) {
			return null;
		}

		$division = null;
		if ($this->flDivide) {
			$division = [
				'activo' => true,
				'coeficiente_division' => (float) $this->coeficienteCliente,
				'graba_dividido' => (bool) $this->flGrabaComprobanteDividido,
				'coeficiente_extra' => (float) $this->coeficienteExtraCliente,
			];
		}

		$resultado = PedidoFacturaFleteSupport::construirLineaFactura(
			$clienteId,
			$kilos,
			(float) $this->descuentoPie,
			$fechaFactura,
			$division
		);
		if (! ($resultado['ok'] ?? false)) {
			return ['error' => (string) ($resultado['error'] ?? 'No se pudo agregar el flete.')];
		}
		if (! empty($resultado['omitida']) || empty($resultado['linea'])) {
			return null;
		}

		$linea = $resultado['linea'];
		if ($this->omiteDescuentoPieVillafranca()) {
			$linea['descuentofinal'] = 0;
		}
		$dataFactura[] = $linea;

		return null;
	}

	private function activarGrabacionAnitaVillafrancaSiNotaCreditoDivision(int $puntoventaId, int $tipotransaccionId): void
	{
		if (! PedidoFacturaAnitaArchivosSupport::esPuntoVentaDivision($puntoventaId) || $tipotransaccionId <= 0) {
			return;
		}

		$tipo = $this->tipotransaccionRepository->find($tipotransaccionId);
		if (! $tipo || ($tipo->signo ?? 'S') === 'S') {
			return;
		}

		$this->flGrabaComprobanteDividido = true;
	}

	private function activarGrabacionAnitaVillafrancaSiSignoDivision(int $puntoventaId, $signo): void
	{
		if ((float) $signo >= 0 || ! PedidoFacturaAnitaArchivosSupport::esPuntoVentaDivision($puntoventaId)) {
			return;
		}

		$this->flGrabaComprobanteDividido = true;
	}

	private function debeReplicarAnitaVillafrancaAunqueModoManual($puntoventa): bool
	{
		if ($this->flGrabaComprobanteDividido) {
			return true;
		}

		return PedidoFacturaAnitaArchivosSupport::esPuntoVentaDivision((int) ($puntoventa->id ?? 0));
	}

	/**
	 * Path Anita de escritura. Manda la sucursal, no el flag de división:
	 * FAC A 8 / A 10 no van a /usr2/villafranca aunque flGrabaComprobanteDividido esté prendido.
	 */
	private function aplicarPathSistemaAnitaComprobante(array &$data, $sucursal): void
	{
		$path = PedidoFacturaAnitaArchivosSupport::pathSistemaParaSucursal($sucursal);
		if ($path !== null) {
			$data['path_sistema'] = $path;
		}
		$ifx = is_string($this->anitaIfxServerComprobante) ? trim($this->anitaIfxServerComprobante) : '';
		if ($ifx === '') {
			return;
		}
		$data['ifx_server'] = $ifx;
		if (! isset($data['path_sistema']) || trim((string) $data['path_sistema']) === '') {
			$bridge = \App\Support\Ventas\GastronomiaCrown\GastronomiaCrownAnitaBridgeSupport::parametrosEscritura();
			if ($bridge !== null) {
				$data['path_sistema'] = $bridge['path_sistema'];
			}
		}
	}

	private function ocultarComprobanteDivididoEnMensaje($retorno)
	{
		if (! is_array($retorno) || ! empty($retorno['error'])) {
			return $retorno;
		}

		if ($this->flGrabaComprobanteDividido) {
			$retorno['ocultar_mensaje'] = true;
		}

		return $retorno;
	}

	/**
	 * IVA y percepciones del cliente sobre el bruto de la orden (precio sin impuesto).
	 * Cada renglón usa el tipo de IVA del concepto: gravado, exento o no gravado.
	 *
	 * @param  list<array<string, mixed>>  $lineas
	 * @return array{iva: float, percepcion: float, bruto: float, total: float}|array{error: string}
	 */
	public function calculaImpuestosBrutoOrdenventa(int $clienteId, int $empresaId, string $fecha, float $bruto, array $lineas = []): array
	{
		$cliente = $this->clienteQuery->traeClienteporId($clienteId);
		if (! $cliente) {
			return ['error' => 'Cliente inexistente'];
		}

		$bruto = round($bruto, 2);
		$dataFactura = $this->itemsCalculoImpuestoOrdenventa($lineas, $bruto);
		if ($dataFactura === []) {
			return ['error' => 'No hay conceptos para calcular impuestos'];
		}

		$datosCliente = [
			'condicioniva_id' => $cliente->condicioniva_id,
			'numerodocumento' => $cliente->numerodocumento,
			'retieneiva' => $cliente->retieneiva,
			'condicioniibb_id' => $cliente->condicioniibb_id,
			'provincia' => ClienteProvinciaIibbSupport::idParaPercepcionAdmin($cliente),
			'descuentoimportepie' => 0,
			'id' => $cliente->id,
			'empresa_id' => $empresaId > 0 ? $empresaId : ($cliente->empresa_id ?? null),
		];

		$conceptos = $this->impuestoService->calculaImpuestoVenta($dataFactura, $datosCliente, $fecha ?: date('Y-m-d'));
		$iva = 0.0;
		$neto = 0.0;
		foreach ($conceptos as $fila) {
			$nombre = (string) ($fila['concepto'] ?? '');
			$importe = (float) ($fila['importe'] ?? 0);
			if (str_starts_with($nombre, 'Iva')) {
				$iva += $importe;
			}
			if ($nombre === 'Exento' || $nombre === 'No Gravado' || str_starts_with($nombre, 'Gravado')) {
				$neto += $importe;
			}
		}
		$total = round((float) $this->impuestoService->buscaValor($conceptos, 'concepto', 'Total', 'importe'), 2);
		$iva = round($iva, 2);
		$percepcion = round($total - $neto - $iva, 2);

		return [
			'iva' => $iva,
			'percepcion' => $percepcion,
			'bruto' => round($neto > 0 ? $neto : $bruto, 2),
			'total' => $total,
		];
	}

	/**
	 * @param  list<array<string, mixed>>  $lineas
	 * @return list<array<string, mixed>>
	 */
	private function itemsCalculoImpuestoOrdenventa(array $lineas, float $bruto): array
	{
		$ids = [];
		foreach ($lineas as $linea) {
			$id = (int) ($linea['concepto_ordenventa_id'] ?? 0);
			if ($id > 0) {
				$ids[$id] = $id;
			}
		}

		$conceptos = $ids === []
			? collect()
			: Concepto_Ordenventa::query()->with('impuesto')->whereIn('id', array_values($ids))->get()->keyBy('id');

		$items = [];
		foreach ($lineas as $linea) {
			$cantidad = (float) str_replace(',', '.', (string) ($linea['cantidad'] ?? 0));
			$precio = (float) str_replace(',', '.', (string) ($linea['monto'] ?? $linea['precio'] ?? 0));
			if ($cantidad == 0.0 || $precio == 0.0) {
				continue;
			}

			$concepto = $conceptos->get((int) ($linea['concepto_ordenventa_id'] ?? 0));
			$iva = ConceptoOrdenventaIvaSupport::desdeConcepto($concepto instanceof Concepto_Ordenventa ? $concepto : null);

			$items[] = [
				'precio' => $precio,
				'preciosindescuento' => $precio,
				'cantidad' => $cantidad,
				'descuento' => 0,
				'descuentointegrado' => '',
				'descuentofinal' => 0,
				'incluyeimpuesto' => 'N',
				'impuesto_id' => $iva['impuesto_id'],
				'tratamiento_fiscal' => $iva['tratamiento_fiscal'],
				'incluye_percepcion_iva' => ConceptoOrdenventaIvaSupport::incluyePercepcionIva(
					$concepto instanceof Concepto_Ordenventa ? $concepto : null
				),
				'incluye_percepcion_iibb' => ConceptoOrdenventaIvaSupport::incluyePercepcionIibb(
					$concepto instanceof Concepto_Ordenventa ? $concepto : null
				),
				'moneda_id' => 1,
			];
		}

		if ($items !== []) {
			return $items;
		}

		// Sin renglones no se usa el total de cabecera: el bruto sale de los conceptos.
		return [];
	}

	// Calcula la factura por orden de venta

	public function calculaFacturaPorOrdenventa(array $data)
	{
		// Recibe datos para facturar
		$ordenventa_id = $data['ordenventa_id'];

		$cliente_id = $data['cliente_id'];
		$fechaFactura = $data['fechafactura'];
		$puntoventa_id = $data['puntoventa_id'];
		$this->descuentoPie = $data['descuentopie'];
		$this->descuentoLinea = $data['descuentolinea'];
		$this->descuentoImportePie = $data['descuentoimportepie'];

		// Lee punto de venta
		$puntoventa = $this->puntoventaRepository->find($puntoventa_id);

		$empresa_id = null;
		if ($puntoventa)
			$empresa_id = $puntoventa->empresa_id;

		// Trae el cliente
		$cliente = $this->clienteQuery->traeClienteporId($cliente_id);

		if (!$cliente)
			return ['error' => 'Cliente inexistente'];
		
		if ($cliente->numerodocumento == null)
			return ['error' => 'No tiene Documento'];
			
		// Saca letra del comprobante
		$condicioniva = $this->condicionivaRepository->find($cliente->condicioniva_id);
		$letra = 'Z';
		if ($condicioniva)
			$letra = $condicioniva->letra;

		if ($errorDoc = $this->errorReceptorDocumentoArcaSiCorresponde($cliente, $data, (string) $letra)) {
			return $errorDoc;
		}

		// Trae la orden de venta
		$ordenventa = $this->ordenventaService->leeOrdenVenta($ordenventa_id);

		if (!$ordenventa)
			return ['error' => 'Orden de venta inexistente'];

		// Lee los items a facturar
		$dataFactura = [];

		// Lee la primer cuota si es que tiene
		$precioUnitario = $ordenventa->monto;
		$ordenventa_cuota_id = 0;
		$cantidadCuota = 0;
		$numeroCuota = 0;
		if (isset($ordenventa->ordenventa_cuotas))
		{
			foreach ($ordenventa->ordenventa_cuotas as $cuota)
			{
				$cantidadCuota++;
				if ($cuota->venta_id == null &&
					$ordenventa_cuota_id == 0)
				{
					$precioUnitario = $cuota->montofactura;
					$ordenventa_cuota_id = $cuota->id;
					$numeroCuota = $cantidadCuota;
				}
			}
		}

		// Calcula coeficiente de cuota
		$coeficienteCuota = 1;
		if ($ordenventa->monto != 0)
			$coeficienteCuota = $precioUnitario / $ordenventa->monto;

		$moneda_id = $ordenventa->moneda_id;
		$impuesto_id = ConceptoOrdenventaIvaSupport::impuestoIdPorDefecto();
		// El concepto es el bruto de la OV. El IVA y las percepciones van aparte.
		$incluyeimpuesto = 'N';

		foreach($ordenventa->ordenventa_conceptos as $concepto)
		{
			// Saca la cuenta contable del concepto
			$cuentacontable_id = null;
			foreach ($concepto->concepto_ordenventas->concepto_cuentacontable_ordenventas as $cuenta)
			{
				if ($empresa_id == $cuenta->empresa_id) {
					$cuentacontable_id = $this->resolverCuentaContableIdParaEmpresa(
						(int) $cuenta->cuentacontable_id,
						(int) $empresa_id
					);
				}
			}

			$ivaConcepto = ConceptoOrdenventaIvaSupport::desdeConcepto($concepto->concepto_ordenventas);

			$dataFactura[] = [
				"precio" => $concepto->monto * $coeficienteCuota,
				"preciosindescuento" => $concepto->monto * $coeficienteCuota,
				"cantidad" => $concepto->cantidad,
				"descuento" => $this->descuentoLinea,
				"descuentointegrado" => '',
				"descuentofinal" => $this->descuentoPie,
				"descuentointegradofinal" => '',
				"incluyeimpuesto" => $incluyeimpuesto,
				"impuesto_id" => $ivaConcepto['impuesto_id'],
				"tratamiento_fiscal" => $ivaConcepto['tratamiento_fiscal'],
				"incluye_percepcion_iva" => ConceptoOrdenventaIvaSupport::incluyePercepcionIva($concepto->concepto_ordenventas),
				"incluye_percepcion_iibb" => ConceptoOrdenventaIvaSupport::incluyePercepcionIibb($concepto->concepto_ordenventas),
				'moneda_id' => $moneda_id,
				'ordenventa_id' => $ordenventa_id,
				'concepto_ordenventa_id' => $concepto->concepto_ordenventa_id,
				'detalleconcepto' => $concepto->concepto_ordenventas->nombre,
				'detalle' => $concepto->detalle,
				'cuentacontable_id' => $cuentacontable_id
			];
		}

		// Arma datos del cliente
		$datosCliente = [ "condicioniva_id" => $cliente->condicioniva_id,
						  "numerodocumento" => $cliente->numerodocumento,
						  "retieneiva" => $cliente->retieneiva,
						  "condicioniibb_id" => $cliente->condicioniibb_id,
						  "provincia" => ClienteProvinciaIibbSupport::idParaPercepcionAdmin($cliente),
						  "descuentoimportepie" => $this->descuentoImportePie,
						  "id" => $cliente->id,
						  "empresa_id" => $empresa_id,
						];

		// Calcula el neto y después deja el IVA y las percepciones cargados en la orden,
		// para que el total del comprobante coincida con el de la OV.
		$conceptosTotales = $this->impuestoService->calculaImpuestoVenta($dataFactura, $datosCliente, $fechaFactura);
		$conceptosTotales = \App\Support\Ventas\OrdenventaFacturaImportesSupport::aplicar(
			$conceptosTotales,
			round((float) ($ordenventa->iva ?? 0) * $coeficienteCuota, 2),
			round((float) ($ordenventa->percepcion ?? 0) * $coeficienteCuota, 2),
			isset($datosCliente['provincia']) ? (int) $datosCliente['provincia'] : null,
			(int) $impuesto_id
		);

		// Arma total de comprobante
		$totalComprobante = $this->impuestoService->buscaValor($conceptosTotales, 'concepto', 'Total', 'importe');

		return ['datosfactura' => $dataFactura, 'datoscliente' => $datosCliente, 'totalcomprobante' => $totalComprobante,
				'conceptostotales' => $conceptosTotales, 'ordenventa_cuota_id' => $ordenventa_cuota_id, 'cantidadcuota' => $cantidadCuota,
				'numerocuota' => $numeroCuota];
	}

	// Factura orden de venta

	public function generaFacturaPorOrdenventa(array $data)
	{
		UsuarioPreferenciaFacturacionSupport::guardar($data);

		// Recalcula factura
		$calculoFactura = Self::calculaFacturaPorOrdenventa($data);

		if (isset($calculoFactura['error'])) {
			return ['error' => $calculoFactura['error']];
		}

		// Recibe datos para facturar
		$numeroOrdenventa = $data['numeroordenventa'];
		$codigoCentrocosto = $data['codigocentrocosto'];
		$centrocosto_id = $data['centrocosto_id'];
		$ordenventa_id = $data['ordenventa_id'];
		$cliente_id = $data['cliente_id'];
		$puntoventa_id = $data['puntoventa_id'];
		$tipoTransaccion_id = $data['tipotransaccion_id'];
		$fechaFactura = $data['fechafactura'];
		$leyenda = $data['leyendafactura'];
		$actividad_arca_id = $data['actividad_arca_id'];

		$clienteOrdenventa = $this->clienteQuery->traeClienteporId($cliente_id);
		$tipotransaccionOrdenventa = $this->tipotransaccionRepository->find($tipoTransaccion_id);
		if ($errorPolitica = $this->errorPoliticaComercialFactura($clienteOrdenventa, $data, $tipotransaccionOrdenventa)) {
			return $errorPolitica;
		}

		$dataFactura = $calculoFactura['datosfactura'];
		$conceptosTotales = $calculoFactura['conceptostotales'];
		$datosCliente = $calculoFactura['datoscliente'];
		$totalComprobante = $calculoFactura['totalcomprobante'];

		$this->descuentoPie = $data['descuentopie'];
		$this->descuentoLinea = $data['descuentolinea'];
		$this->descuentoImportePie = $data['descuentoimportepie'];
		$this->asignarDatosExportacionDesdeRequest($data);

		$moneda_id = $calculoFactura['datosfactura'][0]['moneda_id'];

		if (isset($data['cotizacion']))
			$cotizacion = $data['cotizacion'];
		else
		{
			$cot = $this->cotizacionService->leeCotizacionDiaria($fechaFactura, $moneda_id);

			$cotizacion = 0;
			if ($cot)
				$cotizacion = $cot['cotizacionventa'];
		}

		if ($cotizacion == 0)
			$cotizacion = 1.;

		// Trae el cliente 
		$cliente = $this->clienteQuery->traeClienteporId($cliente_id);
		if (!$cliente)
			return ['error' => 'Cliente inexistente'];
		
		$this->cuentacontable_id = $cliente->cuentacontable_id;
		$this->codigoCuentaContable = $cliente->cuentascontables?->codigo ?? '';

		if (isset($cliente->condicionventa_id))
			$condicionventa_id = $cliente->condicionventa_id;
		else
			$condicionventa_id = null;

		// Saca letra del comprobante
		$condicioniva = $this->condicionivaRepository->find($cliente->condicioniva_id);
		$letra = 'Z';
		if ($condicioniva)
			$letra = $condicioniva->letra;

		// Calcula vencimientos
		$cuentacorriente = $this->calculaCondicionVenta($fechaFactura, 
														$totalComprobante, 
														$condicionventa_id);

		// Lee punto de venta
		$puntoventa = $this->puntoventaRepository->find($puntoventa_id);
		$cuentacorriente = $this->aplicarVencimientoVillafrancaSiCorresponde($cuentacorriente, $fechaFactura, $puntoventa);

		if ($puntoventa)
		{
			// Lee empresa
			$empresa = Empresa::find($puntoventa->empresa_id);

			// Lee el tipo de transaccion
			$tipotransaccion = $this->tipotransaccionRepository->find($tipoTransaccion_id);

			// Pide numero de factura
			$codigoTipoTransaccion = $tipotransaccion->codigo;
			$this->nombreTipoTransaccion = $tipotransaccion->nombre;
			$signo = $tipotransaccion->signo == 'S' ? 1. : -1.;

			$tipoAnita = $this->tipoAnitaSegunCodigoAfip($tipotransaccion, $codigoTipoTransaccion);

			$modoClienteFce = $this->hidratarContextoFceCliente($data, $cliente, $totalComprobante);
			$this->facturaelectronicaService->armaTipoTransaccion($letra, $modoClienteFce, $codigoTipoTransaccion,
																	$puntoventa, $totalComprobante);
			$tipoAnita = $this->tipoAnitaSegunCodigoAfip($tipotransaccion, $codigoTipoTransaccion);

			switch($puntoventa->modofacturacion)
			{
				case 'C':
				case 'E':
					$numero = $this->ultimoNumeroComprobanteArca(
						$empresa->nroinscripcion,
						$codigoTipoTransaccion,
						$puntoventa,
					);
					if (is_array($numero)) {
						return ElBierzoFacturacionCaeaSaltoSupport::sinErrorTecnico($numero);
					}
					break;
				case 'A':
					$numero = $this->ultimoNumeroBaseModoCaea(
						$data,
						$puntoventa,
						$tipotransaccion,
						$tipoTransaccion_id,
						$letra,
					);
					if (is_array($numero)) {
						return $numero;
					}
					
					break;
				case 'M':
					$numero = $this->ultimoNumeroBaseModoManual(
						$puntoventa,
						$tipotransaccion,
						$letra,
						$cliente,
						$totalComprobante,
					);
					break;
			}			
			if ($numero != -1)
			{
				// Arma asiento
				$asientoContable = Self::armaContabilidad($dataFactura, $conceptosTotales, $empresa->id, $totalComprobante);
				$this->assertAsientoIvaPrecioFerli($dataFactura, $conceptosTotales, $asientoContable);
				$numero++;

				// Arma detalle
				$detalleContable = $tipoAnita." ".$letra." ".$puntoventa->codigo." ".$numero." OV: ".$numeroOrdenventa;

				// Procesa Factura electronica
				if ($puntoventa->modofacturacion != 'M')
				{
					// Arma tributos
					$tributos = [];
					$this->facturaelectronicaService->armaTributo($conceptosTotales, $tributos, $totalTributo);

					// Arma impuestos
					$impuestos = [];
					$this->facturaelectronicaService->armaImpuesto($conceptosTotales, $impuestos);

					// Arma comprobantes asociados
					$comprobantesAsociados = [];

					$fechaAsignacion = Carbon::parse($fechaFactura);
					$fechaAsignacion->modify('first day of this month');
					
					// Lee moneda
					$moneda = Moneda::find($moneda_id);
					$codigomoneda = 'PES';
					if ($moneda)
						$codigoMoneda = $moneda->abreviatura;

					$dataCAE = [
							'codigoempresa' => $empresa->codigo,
							'tipodoc' => $cliente->tipodocumentos?->codigoexterno ?? 99,
							'numerodocumento' => $cliente->numerodocumento,
							'condicioniva_id' => $cliente->condicioniva_id,
							'numerocomprobante' => $numero,
							'fechacomprobante' => date('Ymd', strtotime($fechaFactura)),
							'total' => $totalComprobante,
							'nogravado' => $this->impuestoService->buscaValor($conceptosTotales, 'concepto', 'No Gravado', 'importe'),
							'gravado' => \App\Support\Ventas\Gastronomia\GastronomiaAnitaVenGravadoSupport::gravadoDesdeConceptosTotales($conceptosTotales, abs((float) $totalComprobante)),
							'exento' => $this->impuestoService->buscaValor($conceptosTotales, 'concepto', 'Exento', 'importe'),
							'iva' => $this->impuestoService->buscaValor($conceptosTotales, 'concepto', 'Iva ', 'importe'),
							'logistica' => $this->impuestoService->buscaValor($conceptosTotales, 'concepto', 'Total Logistica', 'importe'),
							'tributo' => $totalTributo,
							'fechavencimiento' => date('Ymd', strtotime($cuentacorriente[0]['fechavencimiento'])),
							'moneda' => $codigoMoneda,
							'cotizacion' => ($codigoMoneda == 'PES' ? 1. : $cotizacion),
							'tributos' => $tributos,
							'impuestos' => $impuestos,
							'comprobantesasociados' => $comprobantesAsociados,
							'fechaasignaciondesde' => date('Ymd', strtotime($fechaAsignacion)),
							'fechaasignacionhasta' => date('Ymd', strtotime($fechaFactura)),
							'pais' => $cliente->paises?->codigo_afip
								?? $cliente->paises?->codigo
								?? '',
							'nombrecliente' => $cliente->nombre,
							'domicilio' => $cliente->domicilio,
							'formapago' => $cliente->condicionventas->nombre ?? 'CONTADO',
							'formapagoexportacion' => $this->formaPagoExportacion,
							'incoterms' => $this->abreviaturaIncoterm,
							'nroinscripcion' => $cliente->numerodocumento ?? $cliente->nroinscripcion ?? null,
							'numeroordenventa' => $numeroOrdenventa,
							'items' => $dataFactura
					];
					if ($errorIncoterm = $this->errorIncotermsWsfexSiCorresponde($puntoventa, $tipotransaccion)) {
						return $errorIncoterm;
					}
				}

				// Graba la factura
				DB::beginTransaction();
				try 
				{
					$tipoAnita = $this->tipoAnitaSegunCodigoAfip($tipotransaccion, $codigoTipoTransaccion);
					$venta = ['fecha' => $fechaFactura,
						'fechajornada' => $fechaFactura,
						'empresa_id' => $puntoventa->empresa_id,
						'tipotransaccion_id' => $tipoTransaccion_id,
						'puntoventa_id' => $puntoventa->id,
						'numerocomprobante' => $numero,
						'actividad_arca_id' => $actividad_arca_id,
						'cliente_id' => $cliente->id,
						'condicionventa_id' => $cliente->condicionventa_id,
						'vendedor_id' => $cliente->vendedor_id,
						'transporte_id' => TransporteDepositoSupport::transporteIdDesdeFactura($data, $cliente) ?: null,
						'total' => $totalComprobante * $signo,
						'moneda_id' => $moneda_id,
						'cotizacion' => $cotizacion,
						'estado' => ' ',
						'usuario_id' => Auth::id(),
						'leyenda' => $leyenda,
						'descuento' => $this->descuentoPie,
						'descuentointegrado' => ' ',
						'lugarentrega' => $cliente->lugarentrega,
						'cliente_entrega_id' => null,
						'codigo' => $tipoAnita.' '.$letra.'-'.
										str_pad(FerliRinNumeracionSupport::sucursalParaCodigo($tipotransaccion, (string) ($puntoventa->codigo ?? '')), config('facturacion.DIGITOS_SUCURSAL'), "0", STR_PAD_LEFT).'-'.
										str_pad($numero, config('facturacion.DIGITOS_COMPROBANTE'), "0", STR_PAD_LEFT),
						'nombre' => $cliente->nombre,
						'domicilio' => $cliente->domicilio,
						'localidad_id' => $cliente->localidad_id,
						'provincia_id' => $cliente->provincia_id,
						'pais_id' => $cliente->pais_id,
						'codigopostal' => $cliente->codigopostal,
						'email' => $cliente->email,
						'telefono' => $cliente->telefono,
						'numerodocumento' => $cliente->numerodocumento,
						'condicioniva_id' => $cliente->condicioniva_id,
						'puntoventaremito_id' => null,
            			'numeroremito' => 0,
						'cantidadbulto' => 1,
						'ordenventa_id' => $ordenventa_id,
					];	

					// Graba venta
					$vta = $this->ventaRepository->create($venta);

					// Graba venta de exportacion si existen parametros
					if ($this->formapago_id >= 1)
					{
						$ventaExportacion = [
							'venta_id' => $vta->id,
							'incoterm_id' => $this->incoterm_id,
							'formapago_id' => $this->formapago_id,
							'mercaderia' => $this->mercaderiaExportacion,  
							'leyendaexportacion' => $this->leyendaExportacion,
							'peso_neto' => $this->pesoNetoExportacion > 0 ? $this->pesoNetoExportacion : null,
						];

						$vtaExportacion = $this->venta_exportacionRepository->create($ventaExportacion);
					}

					// Graba impuestos
					foreach($conceptosTotales as $conc)
					{
						// Graba solo los importes distintos a 0
						if ($conc['importe'] != 0)
						{
							if ($conc['impuesto_id'] ?? null)
								$impuesto = $conc['impuesto_id'] == 0 ? null : $conc['impuesto_id'];
							else	
								$impuesto = null;

							$data = [
									'venta_id' => $vta->id,
									'concepto' => $conc['concepto'],
									'baseimponible' => $conc['baseimponible'] ?? 0,
									'tasa' => $conc['tasa'],
									'importe' => $conc['importe'],
									'provincia_id' => $conc['provincia_id'] ?? null,
									'impuesto_id' => $impuesto
							];
							$this->venta_impuestoRepository->create($data);
						}
					} 
					\App\Support\Ventas\VentaSircipSupport::grabar((int) $vta->id, $conceptosTotales);
					// Graba cuenta corriente. El RIN no imputa: solo marca la baja del pedido.
					if ($this->tipoImputaCuentaCorriente($tipotransaccionOrdenventa)) {
					foreach($cuentacorriente as $cuota)
					{
						$data = [
							'fecha' => $fechaFactura,
							'fechavencimiento' => $cuota['fechavencimiento'],
							'cliente_id' => $cliente->id,
							'total' => $cuota['total'] * $signo,
							'moneda_id' => $moneda_id,
							'cotizacion' => $cotizacion,
							'venta_id' => $vta->id,
							'cobranza_id' => null,
							'empresa_id' => $puntoventa->empresa_id
						];
						$this->cliente_cuentacorrienteRepository->create($data);
					}
					}
					// Arma tabla de emision del comprobante
					$numeroItem = 0;
					foreach($dataFactura as $itemEmision)
					{
						$detalleEmision = trim((string) ($itemEmision['detalle'] ?? ''));
						if ($detalleEmision === '') {
							$detalleEmision = trim((string) ($itemEmision['detalleconcepto'] ?? ''));
						}
						$dataEmision = [
							'venta_id' => $vta->id,
							'numeroitem' => ++$numeroItem, 
							'lotestock' => 0,
							'detalle' => $detalleEmision,
							'cantidad' => abs($itemEmision['cantidad']), 
							'precio' => $itemEmision['precio'], 
							'impuesto_id' => $itemEmision['impuesto_id'],
							'incluyeimpuesto' => $itemEmision['incluyeimpuesto'], 
							'moneda_id' => $itemEmision['moneda_id'], 
							'descuento' => $itemEmision['descuento'], 
							'descuentointegrado' => $itemEmision['descuentointegrado']
						];
						$dataEmision = $this->anexarConceptoEnEmision($dataEmision, $itemEmision);
						$venta_emision = $this->venta_emisionRepository->create($dataEmision);
						ContratoVentaEmisionSupport::persistirTrasCrearEmision($venta_emision, $itemEmision, (int) $vta->id);
					}
					// Agrega referencia a la OV
					$dataEmision = [
						'venta_id' => $vta->id,
						'numeroitem' => ++$numeroItem, 
						'detalle' => 'CC '.$codigoCentrocosto.' OV '.$numeroOrdenventa,
						'cantidad' => 0, 
						'precio' => 0
					];
					$venta_emision = $this->venta_emisionRepository->create($dataEmision);			
					// Graba contabilidad
					Self::grabaAsientoContable($asientoContable, $puntoventa->empresa_id, $fechaFactura, $vta->id, 
											$detalleContable, $centrocosto_id,
											$moneda_id, $cotizacion, $signo, $cliente->cuentacontable_id,
											substr($venta['codigo'],0,3), $letra, $puntoventa->codigo, $venta['numerocomprobante'],
											$puntoventa->modofacturacion ?? null,
											isset($venta['fechajornada']) ? (string) $venta['fechajornada'] : null,
											! $this->replicaFacturacionAdministrativaEnAnita());

					// Marca Orden de venta como facturada
					$ordenventa_cuota_id = 0;
					$ordenventa = $this->ordenventaService->marcaOrdenVentaFacturada($ordenventa_id, 
						substr($venta['codigo'],0,3), $letra, $puntoventa->codigo, $venta['numerocomprobante'], $vta->id,
						$ordenventa_cuota_id);

					if ($puntoventa->modofacturacion != 'M')
					{
						if ($this->replicaFacturacionAdministrativaEnAnita()) {
							// Graba anita factura por orden de venta
							$anita = $this->grabaAnitaConReintentoPorDuplicado($puntoventa->codigo, $letra, 0, 0,
										$venta, $dataCAE, $conceptosTotales, $cuentacorriente, $dataFactura, $signo,
										$codigoTipoTransaccion, null,
										true, $numeroOrdenventa, $codigoCentrocosto, '', $empresa->codigo,
										null, null, false, false, false, false, $puntoventa->modofacturacion ?? null);

							if (isset($anita['error']))
							{
								if ($anita['error'] == 'Error')
									throw new Exception('Error en grabacion anita. '.$anita['mensaje']);

								if ($anita['error'] == 'Errvend')
									throw new Exception('No tiene vendedor asignado.');
							}
						}

						// Solicita generacion comprobante ARCA
						Self::solicitaComprobanteARCA($empresa, $codigoTipoTransaccion, substr($venta['codigo'], 0, 3), 
							$letra, $puntoventa, $venta['numerocomprobante'], $fechaFactura, $dataCAE, $vta->id,
							false, [], false, false, $this->replicaFacturacionAdministrativaEnAnita());
					}
					DB::commit();
					
					return ['factura' => substr($venta['codigo'],0,3).' '.$letra.' '.$puntoventa->codigo.'-'.$venta['numerocomprobante'], 'error' => ''];
				} catch (\Exception $e) {
					DB::rollback();

					// Borra factura de anita
					if (($venta['codigo'] ?? '') && $this->replicaFacturacionAdministrativaEnAnita())
						self::borraAnita(substr($venta['codigo'], 0, 3), $letra, 
											$puntoventa->codigo, $venta['numerocomprobante'], $empresa->codigo);

					return ElBierzoFacturacionCaeaSaltoSupport::sinErrorTecnico(
						$this->errorFacturacionParaOperador($e)
					);
				}
			}
		}
		else {
			return ['error' => 'Error con punto de venta asignado. Verifique punto de venta y, si aplica, el de remito.'];
		}
	}

	/**
	 * Completa combinación / despacho / talle para Anita (solo Ferli).
	 * La NC del mostrador no los manda en el POST; se reponen desde venta_emision de la FAC.
	 *
	 * @param  list<array<string, mixed>>  $dataFactura
	 * @param  array<string, mixed>  $requestData
	 * @return list<array<string, mixed>>
	 */
	protected function enriquecerDataFacturaParaAnita(array $dataFactura, array $requestData): array
	{
		if (! EntornoEmpresaSupport::esFerli()) {
			return $dataFactura;
		}

		return \App\Support\Ventas\Ferli\FacturaLineaCombinacionFerliSupport::enriquecerDesdeEmisionOrigen(
			$dataFactura,
			$requestData
		);
	}

	/**
	 * venta_emision.lotestock es entero: guarda el lote/OT numérico del renglón de mostrador.
	 *
	 * @param  array<string, mixed>  $itemEmision
	 */
	protected static function lotestockEmisionDesdeLinea(array $itemEmision): int
	{
		$lote = trim((string) ($itemEmision['lote_stock'] ?? $itemEmision['lotestock'] ?? ''));
		if ($lote === '' || $lote === '0' || ! ctype_digit($lote)) {
			return 0;
		}

		return (int) $lote;
	}

	/**
	 * Incoterm / forma de pago / mercadería / leyenda de exportación (FAE/FAF y PV export WSFEX).
	 * Usado por pedido, OT y facturación mostrador.
	 *
	 * @param  array<string, mixed>  $data
	 */
	protected function asignarDatosExportacionDesdeRequest(array $data): void
	{
		$this->pesoNetoExportacion = (float) ($data['peso_neto'] ?? 0);
		$this->formapago_id = (int) ($data['formapago_id'] ?? 0);
		$this->incoterm_id = (int) ($data['incoterm_id'] ?? 0);
		// Form viejo tipaba name="marcaderia"; aceptar ambos.
		$mercaderia = $data['mercaderia'] ?? ($data['marcaderia'] ?? '');
		$this->mercaderiaExportacion = is_string($mercaderia) ? $mercaderia : (string) $mercaderia;
		$this->leyendaExportacion = (string) ($data['leyendaexportacion'] ?? '');
		$this->numeroDespacho = '';
		$this->condicionVentaExportacion = '';
		$this->formaPagoExportacion = '';
		$this->monedaExportacion = '';
		$this->abreviaturaIncoterm = '';

		if ($this->incoterm_id >= 1) {
			$incoterm = $this->incotermRepository->find($this->incoterm_id);
			if ($incoterm) {
				$this->condicionVentaExportacion = $incoterm->nombre;
				$this->abreviaturaIncoterm = \App\Support\Ventas\ArcaWsfexIncotermsSupport::normalizar(
					(string) ($incoterm->abreviatura ?? '')
				);
			}
			$formapago = $this->formapagoRepository->find($this->formapago_id);
			if ($formapago) {
				$this->formaPagoExportacion = $formapago->nombre;
			}
		}
	}

	/**
	 * En Ferli/mostrador el template viejo mandaba descuentos[] dos veces por renglón
	 * (hidden vacío + input visible). Eso desplazaba el % y el total salía sin dto de línea.
	 *
	 * @param  array<string, mixed>  $data
	 * @return array<string, mixed>
	 */
	protected function normalizaDescuentosLineaGrillaMostrador(array $data): array
	{
		if (facturaUsaLayoutItemsPedido()) {
			return $data;
		}

		$articulos = $data['articulo_ids'] ?? null;
		$descuentos = $data['descuentos'] ?? null;
		if (! is_array($articulos) || ! is_array($descuentos)) {
			return $data;
		}

		$nItems = count($articulos);
		$nDto = count($descuentos);
		if ($nItems <= 0 || $nDto === $nItems || $nDto !== (2 * $nItems)) {
			return $data;
		}

		$reales = [];
		for ($i = 0; $i < $nItems; $i++) {
			$hidden = $descuentos[$i * 2] ?? '';
			$visible = $descuentos[($i * 2) + 1] ?? '';
			$reales[$i] = (trim((string) $visible) !== '') ? $visible : $hidden;
		}
		$data['descuentos'] = $reales;

		return $data;
	}

	/**
	 * Convierte kilos y descuentoventa_ids (grilla estilo pedido en factura directa) al formato de calculaFacturaGeneral.
	 */
	protected function normalizaItemsFacturaGeneralDesdePedido(array $data): array
	{
		if (! facturaUsaLayoutItemsPedido()) {
			return $data;
		}

		$kilos = $data['kilos'] ?? null;
		if (! is_array($kilos)) {
			return $data;
		}

		// El select queda disabled al aplicar el descuento (igual que el pedido) y no viaja en el POST.
		if (isset($data['descuentoventaanterior_ids']) && is_array($data['descuentoventaanterior_ids'])) {
			$descuentoventaIds = $data['descuentoventaanterior_ids'];
		} else {
			$descuentoventaIds = $data['descuentoventa_ids'] ?? [];
		}
		$descuentosPct = $data['descuentos'] ?? [];
		$dtoCabeceraLinea = (float) str_replace(',', '.', (string) ($data['descuentolinea'] ?? 0));
		$cantidades = [];
		$descuentosLinea = [];

		foreach ($kilos as $i => $kilo) {
			$cantidades[] = $kilo;

			$descPct = 0.;
			$tieneDescuentoPropio = false;
			if (! empty($descuentoventaIds[$i])) {
				$descuentoventa = $this->descuentoventaRepository->find((int) $descuentoventaIds[$i]);
				if ($descuentoventa) {
					$descPct = (float) $descuentoventa->porcentajedescuento;
					$tieneDescuentoPropio = true;
				}
			} elseif (isset($descuentosPct[$i]) && $descuentosPct[$i] !== '' && $descuentosPct[$i] !== null) {
				$parsed = (float) str_replace(',', '', (string) $descuentosPct[$i]);
				// La grilla pedido manda descuentos[] = 0 oculto; eso no es un dto de línea.
				if (abs($parsed) > 0.00001) {
					$descPct = $parsed;
					$tieneDescuentoPropio = true;
				}
			}
			if (! $tieneDescuentoPropio) {
				$descPct = $dtoCabeceraLinea;
			}
			$descuentosLinea[$i] = $descPct;
		}

		$data['cantidades'] = $cantidades;
		$data['_descuentos_linea_item'] = $descuentosLinea;

		return $data;
	}

	/**
	 * El formulario de nota de crédito arma el combo de punto de venta en el navegador.
	 * Si el de la factura original no entra en el circuito, el campo no se envía.
	 *
	 * @param  array<string, mixed>  $data
	 * @return array{error: string}|null
	 */
	private function errorSiFaltaPuntoventa(array $data): ?array
	{
		if ($this->esEmisionPos($data)) {
			return null;
		}
		if ((int) ($data['puntoventa_id'] ?? 0) > 0) {
			return null;
		}

		$ventaId = (int) ($data['venta_id'] ?? 0);
		$tipoId = (int) ($data['tipotransaccion_id'] ?? 0);
		if ($ventaId > 0 && VentaNotaCreditoPrecioLiteralSupport::esNotaCreditoTipotransaccionId($tipoId)) {
			return ['error' => 'No bajó el punto de venta de la factura original. Elegí un punto de venta antes de generar la nota de crédito.'];
		}

		return null;
	}

	/**
	 * NC: si el combo no mandó el PV (opción deshabilitada por circuito), usa el de la factura origen.
	 *
	 * @param  array<string, mixed>  $data
	 * @return array<string, mixed>
	 */
	private function completarPuntoventaDesdeFacturaOrigen(array $data): array
	{
		$ventaId = (int) ($data['venta_id'] ?? 0);
		$tipoId = (int) ($data['tipotransaccion_id'] ?? 0);
		if ($ventaId <= 0 || ! VentaNotaCreditoPrecioLiteralSupport::esNotaCreditoTipotransaccionId($tipoId)) {
			return $data;
		}

		$pvOrigen = (int) (Venta::query()->whereKey($ventaId)->value('puntoventa_id') ?? 0);
		if ($pvOrigen <= 0) {
			return $data;
		}

		$pvActualId = (int) ($data['puntoventa_id'] ?? 0);
		if ($pvActualId > 0 && $pvActualId !== $pvOrigen) {
			$pvActual = $this->puntoventaRepository->find($pvActualId);
			$pvOrigenObj = $this->puntoventaRepository->find($pvOrigen);
			// Si el usuario eligió otro PV de la misma empresa, se respeta su elección.
			if ($pvActual && $pvOrigenObj && (int) $pvActual->empresa_id === (int) $pvOrigenObj->empresa_id) {
				return $data;
			}
		}

		$data['puntoventa_id'] = $pvOrigen;

		return $data;
	}

	/**
	 * NC: el tipo de cambio es el de la factura que anula, no el vigente del día de la NC.
	 *
	 * @param  array<string, mixed>  $data
	 * @return array<string, mixed>
	 */
	private function completarCotizacionDesdeFacturaOrigen(array $data): array
	{
		$ventaId = (int) ($data['venta_id'] ?? 0);
		$tipoId = (int) ($data['tipotransaccion_id'] ?? 0);
		if ($ventaId <= 0 || ! VentaNotaCreditoPrecioLiteralSupport::esNotaCreditoTipotransaccionId($tipoId)) {
			return $data;
		}

		$origen = Venta::query()->whereKey($ventaId)->first(['moneda_id', 'cotizacion']);
		if ($origen === null) {
			return $data;
		}

		$monedaOrigen = (int) ($origen->moneda_id ?? 0);
		$monedaNc = (int) ($data['moneda_id'] ?? 0);
		if ($monedaNc > 0 && $monedaOrigen > 0 && $monedaNc !== $monedaOrigen) {
			return $data;
		}

		$cotOrigen = (float) ($origen->cotizacion ?? 0);
		if ($monedaOrigen <= CotizacionVigenteSupport::MONEDA_LOCAL_ID) {
			if ($cotOrigen > 0) {
				$data['cotizacion'] = $cotOrigen;
			}

			return $data;
		}

		if ($cotOrigen > CotizacionVigenteSupport::COTIZACION_MINIMA_EXTRANJERA) {
			$data['cotizacion'] = $cotOrigen;
		}

		return $data;
	}

	// Calcula factura general

	/**
	 * Marca de circuito SIRCIP para ImpuestoService: empresa del comprobante (payload, origen o punto de venta).
	 *
	 * @return array{sircip_circuito: bool, sircip_empresa_id: int}
	 */
	private function datosSircipCircuito(array $data, int $empresaOrigenId = 0): array
	{
		$empresaId = (int) ($data['empresa_id'] ?? 0);
		if ($empresaId <= 0) {
			$empresaId = $empresaOrigenId;
		}
		if ($empresaId <= 0 && ! empty($data['puntoventa_id'])) {
			$pv = $this->puntoventaRepository->find((int) $data['puntoventa_id']);
			$empresaId = (int) ($pv->empresa_id ?? 0);
		}

		return ['sircip_circuito' => true, 'sircip_empresa_id' => $empresaId];
	}

	public function calculaFacturaGeneral($data)
	{
		if ($this->esEmisionPos($data)) {
			unset($data[NotaDebitoReversionNotaCreditoSupport::FLAG]);
			unset($data[ComprobanteAjustePercepcionSupport::FLAG]);
		}

		$data = $this->normalizaItemsFacturaGeneralDesdePedido($data);
		$data = $this->normalizaDescuentosLineaGrillaMostrador($data);
		VentaNotaCreditoPrecioLiteralSupport::aplicarPreciosFacturaOrigen($data);
		VentaNotaCreditoPrecioLiteralSupport::aplicarImpuestosFacturaOrigen($data);
		VentaNotaCreditoPrecioLiteralSupport::aplicarDescuentosFacturaOrigen($data);
		\App\Support\Ventas\FacturacionLocal\FacturacionLocalNcPrecioSupport::normalizarPayloadNc($data);
		$data = $this->completarPuntoventaDesdeFacturaOrigen($data);
		$data = $this->completarCotizacionDesdeFacturaOrigen($data);

		if (empty($data['_sin_guardar_preferencia']) && ! $this->esTramoDivisionVillafranca($data)) {
			UsuarioPreferenciaFacturacionSupport::guardar($data);
		}

		// Recibe datos para facturar
		$cliente_id = $data['cliente_id'];
		if ($errorPv = $this->errorSiFaltaPuntoventa($data)) {
			return $errorPv;
		}
		$puntoventa_id = $data['puntoventa_id'];
		$moneda_id = $data['moneda_id'];
		$this->descuentoPie = (float) str_replace(',', '.', (string) ($data['descuentopie'] ?? 0));
		$this->descuentoLinea = 0;
		$this->descuentoImportePie = (float) str_replace(',', '.', (string) ($data['descuentoimportepie'] ?? 0));
		$this->anularDescuentoPieSiVillafranca();
		$fechaFactura = $data['fechafactura'];
		$this->activarGrabacionAnitaVillafrancaSiNotaCreditoDivision(
			(int) $puntoventa_id,
			(int) ($data['tipotransaccion_id'] ?? 0)
		);

		// Trae el cliente
		$cliente = $this->clienteQuery->traeClienteporId($cliente_id);

		if (!$cliente)
			return ['error' => 'Cliente inexistente'];

		FacturaMostradorOtFerliSupport::reiniciarSeguimiento();
		FacturaMostradorPickingFerliSupport::reiniciarSeguimiento();

		if ($errorDespacho = $this->errorClienteDespachoNoFacturable($data, $cliente_id)) {
			return $errorDespacho;
		}
		
		if (! isset($data['arca_receptor']) && $cliente->numerodocumento == null)
			return ['error' => 'No tiene Documento'];
			
		// Saca letra del comprobante
		$condicioniva = $this->condicionivaRepository->find($cliente->condicioniva_id);
		$letra = 'Z';
		if ($condicioniva)
			$letra = $condicioniva->letra;

		if ($errorDoc = $this->errorReceptorDocumentoArcaSiCorresponde($cliente, $data, (string) $letra)) {
			return $errorDoc;
		}

		// Letra B: no IIBB ni perc. IVA 3 % (RG 5329). La perc. RG 2126 de no categorizado sí va.
		// El Bierzo: CABA 901 se cobra igual en letra B (padrón o tasa de descarte).
		$omitirPercepcionesYaPedido = ! empty($data['omitir_percepciones']);
		if (strtoupper((string) $letra) === 'B') {
			$data['omitir_percepciones'] = true;
			if (PercepcionNoCategorizadoSupport::aplicarAunqueSeOmitanOtras($omitirPercepcionesYaPedido, $condicioniva)) {
				$data['aplicar_percepcion_no_categorizado'] = true;
			}
			if (ElBierzoFacturaBPercepcionCabaSupport::correspondePorLetra($letra)) {
				$data[ElBierzoFacturaBPercepcionCabaSupport::FLAG] = true;
			}
		}

		// Lee punto de venta
		$puntoventa = $this->puntoventaRepository->find($puntoventa_id);

		$empresa_id = $puntoventa->empresa_id;

		$tipotransaccionCalculo = null;
		$tipoTransaccionCalculoId = (int) ($data['tipotransaccion_id'] ?? 0);
		if ($tipoTransaccionCalculoId > 0) {
			try {
				$tipotransaccionCalculo = $this->tipotransaccionRepository->find($tipoTransaccionCalculoId);
			} catch (\Throwable $e) {
				$tipotransaccionCalculo = null;
			}
		}
		if (! $this->esEmisionPos($data)) {
			$mensajeRin = FacturacionCircuitoAfipSupport::mensajeErrorSiInvalido(
				$puntoventa,
				$tipotransaccionCalculo,
				null,
				null,
			);
			if ($mensajeRin !== null && FacturacionCircuitoAfipSupport::esTipoRin($tipotransaccionCalculo)) {
				return ['error' => $mensajeRin];
			}
		}
		$conceptoVentaIdsInput = $data['concepto_venta_ids'] ?? [];
		if (! is_array($conceptoVentaIdsInput)) {
			$conceptoVentaIdsInput = [];
		}
		$contratoVentaIdsInput = $data['contrato_venta_ids'] ?? [];
		if (! is_array($contratoVentaIdsInput)) {
			$contratoVentaIdsInput = [];
		}
		$conceptoTagJsonInput = $data['concepto_tag_json'] ?? [];
		if (! is_array($conceptoTagJsonInput)) {
			$conceptoTagJsonInput = [];
		}
		$conceptoPeriodoDesdeInput = $data['concepto_periodo_desde'] ?? [];
		if (! is_array($conceptoPeriodoDesdeInput)) {
			$conceptoPeriodoDesdeInput = [];
		}
		$conceptoPeriodoHastaInput = $data['concepto_periodo_hasta'] ?? [];
		if (! is_array($conceptoPeriodoHastaInput)) {
			$conceptoPeriodoHastaInput = [];
		}
		$conceptoVentaCabeceraId = (int) ($data['concepto_venta_id'] ?? 0);
		$esPosMostrador = $this->esEmisionPos($data);
		// NCP/NCL de descuento en cobranza manda omitir_movimiento_stock (no devuelve
		// mercadería) y eso prende esEmisionPos. Sigue siendo NC de mostrador: el
		// importe del descuento es precio final y Ferli no debe pisarlo con la lista.
		$esNcpCobranza = ! empty($data[NotaCreditoPercepcionIibbSupport::FLAG_NCP]);
		// omitir_movimiento_stock prende esEmisionPos. La NCP de cobranza igual
		// factura el concepto del tipo: sin GTIN, WSMTXCA rechaza el ítem ([500]/[503]).
		$resolverConceptoSinArticulo = ! $esPosMostrador || $esNcpCobranza;
		$esNcMostrador = (int) ($data['venta_id'] ?? 0) > 0
			&& $tipotransaccionCalculo
			&& $tipotransaccionCalculo->esNotaCredito()
			&& (! $esPosMostrador || $esNcpCobranza);
		// ND que revierte NC: mismos renglones/OT de la NC; no rearmar como factura nueva.
		$omitirResolucionOtMostrador = $esNcMostrador
			|| (
				! $esPosMostrador
				&& NotaDebitoReversionNotaCreditoSupport::payloadEsReversion($data)
				&& $tipotransaccionCalculo
				&& $tipotransaccionCalculo->esNotaDebito()
			);

		// Lee los items a facturar
		$dataFactura = [];
		$totCantidad = 0;
		// Solo si el tilde de concepto fijó incluyeimpuesto=1 (precio = total final).
		$detraerPercepcionesConceptoPrecioFinal = false;

		$articulos = $data['articulo_ids'] ?? [];
		if (! is_array($articulos)) {
			$articulos = [$articulos];
		}
		$codigosArticulo = $data['codigoarticulos'] ?? [];
		$omiteArticuloSuspendido = $esPosMostrador
			|| $esNcMostrador
			|| ($tipotransaccionCalculo && $tipotransaccionCalculo->esNotaCredito())
			|| NotaDebitoReversionNotaCreditoSupport::payloadEsReversion($data)
			|| ComprobanteAjustePercepcionSupport::payloadEsAjuste($data);
		if (! $omiteArticuloSuspendido) {
			$errorSuspendido = ClienteArticuloSuspendidoSupport::validarLineas(
				(int) ($data['cliente_id'] ?? 0),
				$articulos,
				is_array($codigosArticulo) ? $codigosArticulo : []
			);
			if ($errorSuspendido !== null) {
				return $errorSuspendido;
			}
		}
		$descripciones = $data['descripcionarticulos'] ?? [];
		if (! is_array($descripciones)) {
			$descripciones = [$descripciones];
		}
		$cantidades = $data['cantidades'] ?? [];
		if (! is_array($cantidades)) {
			$cantidades = [$cantidades];
		}
		$precios = $data['precios'] ?? [];
		if (! is_array($precios)) {
			$precios = [$precios];
		}
		$cajasInput = $data['cajas'] ?? [];
		$piezasInput = $data['piezas'] ?? [];
		$listaprecioGlobalId = isset($data['listaprecio_id']) ? (int) $data['listaprecio_id'] : null;
		$listaspreciosIds = $data['listasprecios_id'] ?? null;
		$incluyeimpuestosInput = $data['incluyeimpuestos'] ?? null;
		$impuestosIdsInput = $data['impuesto_ids'] ?? null;
		$tratamientosFiscalesInput = $data['tratamientos_fiscales'] ?? null;
		$cuentasLineaInput = $data['cuentacontable_ids_linea'] ?? null;
		$leyendasLineaInput = $data['leyendas_linea'] ?? [];
		if (! is_array($leyendasLineaInput)) {
			$leyendasLineaInput = [];
		}
		$combinacionIdsInput = $data['combinacion_ids'] ?? [];
		if (! is_array($combinacionIdsInput)) {
			$combinacionIdsInput = [];
		}
		$talleIdsInput = $data['talle_ids'] ?? [];
		if (! is_array($talleIdsInput)) {
			$talleIdsInput = [];
		}
		$moduloIdsInput = $data['modulo_ids'] ?? [];
		if (! is_array($moduloIdsInput)) {
			$moduloIdsInput = [];
		}
		$lotesStockInput = $data['lotes_stock'] ?? [];
		if (! is_array($lotesStockInput)) {
			$lotesStockInput = [];
		}
		$depositosLineaInput = $data['depositos_linea'] ?? [];
		if (! is_array($depositosLineaInput)) {
			$depositosLineaInput = [];
		}
		$curvasStockInput = $data['curvas_stock'] ?? [];
		if (! is_array($curvasStockInput)) {
			$curvasStockInput = [];
		}
		$colorIdsInput = $data['color_ids'] ?? [];
		if (! is_array($colorIdsInput)) {
			$colorIdsInput = [];
		}
		$incluyePorLista = [];

		// Selección de opcionales por índice de item (orden_opcional => articulo_id).
		// Habilita el cálculo de impuesto interno cuando el insumo elegido es del tipo configurado.
		$opcionalesPorItem = $data['opcionales_por_item'] ?? [];

		// Renglones a los que NO debe escribírseles stkmov en Anita (p. ej. opcionales
		// gastronomía $0: aparecen en compaux como detalle visual, pero el stock real
		// se descuenta vía formula expansion en el depósito de insumos).
		$omitirStkmovAnitaPorItem = $data['omitir_stkmov_anita_por_item'] ?? [];
		$omitirStockPorItem = $data['omitir_stock_por_item'] ?? [];

		for ($offItem = 0; $offItem < count($cantidades); $offItem++)
		{
			// Una NC parcial manda solo los renglones tildados. Sin precio no hay importe;
			// la descripción puede faltar y el artículo igual se toma del maestro.
			if ($esNcMostrador && ! array_key_exists($offItem, $precios)) {
				continue;
			}
			$articuloIdLinea = (int) ($articulos[$offItem] ?? 0);
			$conceptoIdInputLinea = (int) ($conceptoVentaIdsInput[$offItem] ?? 0);
			$skuLinea = trim((string) ($codigosArticulo[$offItem] ?? ''));
			if ($articuloIdLinea <= 0 && $conceptoIdInputLinea <= 0 && $skuLinea !== '') {
				$articuloPorSku = $this->articuloQuery->traeArticuloPorSku($skuLinea);
				$articuloIdLinea = (int) ($articuloPorSku->id ?? 0);
			}

			// El alta deja un renglón vacío para cargar. No es un ítem: no exige concepto.
			$cantidadLineaPreview = (float) str_replace(',', '', (string) ($cantidades[$offItem] ?? 0));
			$precioLineaPreview = (float) str_replace(',', '', (string) ($precios[$offItem] ?? 0));
			$cajaLineaPreview = (float) str_replace(',', '', (string) ($cajasInput[$offItem] ?? 0));
			$piezaLineaPreview = (float) str_replace(',', '', (string) ($piezasInput[$offItem] ?? 0));
			$descripcionLineaPreview = trim((string) ($descripciones[$offItem] ?? ''));
			if ($articuloIdLinea <= 0 && $conceptoIdInputLinea <= 0 && $skuLinea === ''
				&& $cantidadLineaPreview == 0.0 && $precioLineaPreview == 0.0
				&& $cajaLineaPreview == 0.0 && $piezaLineaPreview == 0.0
				&& $descripcionLineaPreview === '') {
				continue;
			}

			// Trae el articulo
			if ($articuloIdLinea > 0)
			{
				$articulo = $this->articuloQuery->traeArticuloPorId($articuloIdLinea);

				if (!$articulo)
					return ['error' => 'Artículo inexistente'];

				// Trae la categoria
				$categoria = Categoria::find($articulo->categoria_id);
				$codigoCategoria = '';
				if ($categoria)
					$codigoCategoria = $categoria->codigo;

				$sku = $articulo->sku;
				$articulo_id = $articulo->id;
				$descripcion = $articulo->descripcion;
				$codigoUnidadMedida = $articulo->unidadesdemedidas?->codigo ?? 1;
				$impuesto_id = $articulo->impuesto_id;
				$cuentaContable_id = $articulo->cuentacontableventa_id;
				$conceptoVentaIdLinea = null;
				$codigoMtxLinea = '';
				$unidadesMtxLinea = 1;
				$centrocostoConceptoId = null;
				$precioCatalogo = 0.0;
				$contratoVentaIdLinea = null;
				$tagValoresLinea = [];
				$periodoDesdeLinea = '';
				$periodoHastaLinea = '';
			}
			else
			{
				$articulo_id = null;
				$codigoCategoria = '';
				$descripcion = $descripciones[$offItem] ?? '';
				$codigoUnidadMedida = 1;
				$sku = '';
				$impuesto_id = (int) config('gastronomia.impuesto_exento_id', 1);

				$cuentaVenta = config('facturacion.CUENTACONTABLE_VENTA');

				$cuentacontable = $this->cuentacontableRepository->findPorCodigo($empresa_id, $cuentaVenta);

				$cuentaContable_id = null;
				if ($cuentacontable)
					$cuentaContable_id = $cuentacontable->id;

				$conceptoVentaIdLinea = null;
				$codigoMtxLinea = '';
				$unidadesMtxLinea = 1;
				$centrocostoConceptoId = null;
				$precioCatalogo = 0.0;
				$contratoVentaIdLinea = null;
				$tagValoresLinea = [];
				$periodoDesdeLinea = '';
				$periodoHastaLinea = '';

				if ($resolverConceptoSinArticulo) {
					$conceptoIdLinea = (int) ($conceptoVentaIdsInput[$offItem] ?? 0);
					if ($conceptoIdLinea <= 0) {
						$conceptoIdLinea = $conceptoVentaCabeceraId;
					}
					if ($conceptoIdLinea <= 0
						&& $tipotransaccionCalculo
						&& $tipotransaccionCalculo->usaConceptoVentaEnFacturador()) {
						$conceptoIdLinea = (int) ($tipotransaccionCalculo->concepto_venta_id ?? 0);
					}
					$resueltoConcepto = ConceptoVentaMostradorSupport::resolverLinea(
						$conceptoIdLinea,
						(int) $empresa_id,
						(int) ($tipotransaccionCalculo->id ?? 0) ?: null,
						is_string($fechaFactura) ? substr($fechaFactura, 0, 10) : null,
					);
					if ($resueltoConcepto === null
						&& ConceptoVentaMostradorSupport::obligatorioSinArticulo($puntoventa->webservice ?? null)) {
						return ['error' => ConceptoVentaMostradorSupport::mensajeObligatorioSinArticulo()];
					}
					if ($resueltoConcepto !== null) {
						$conceptoVentaIdLinea = $resueltoConcepto['concepto_venta_id'];
						if (trim((string) $descripcion) === '' && $resueltoConcepto['descripcion'] !== '') {
							$descripcion = $resueltoConcepto['descripcion'];
						}
						$codigoUnidadMedida = $resueltoConcepto['unidadmedida_codigo'];
						$impuestoFormLinea = 0;
						if (is_array($impuestosIdsInput) && isset($impuestosIdsInput[$offItem]) && (string) $impuestosIdsInput[$offItem] !== '') {
							$impuestoFormLinea = (int) $impuestosIdsInput[$offItem];
						}
						if ($impuestoFormLinea > 0) {
							$impuesto_id = $impuestoFormLinea;
						} elseif ($resueltoConcepto['impuesto_id']) {
							$impuesto_id = $resueltoConcepto['impuesto_id'];
						} else {
							return ['error' => 'Indicá la alícuota de IVA del renglón (Exento, 10,5% o 21%).'];
						}
						if ($resueltoConcepto['cuentacontable_id']) {
							$cuentaContable_id = $resueltoConcepto['cuentacontable_id'];
						}
						if (is_array($cuentasLineaInput) && (int) ($cuentasLineaInput[$offItem] ?? 0) > 0) {
							$cuentaContable_id = (int) $cuentasLineaInput[$offItem];
						}
						$codigoMtxLinea = $resueltoConcepto['codigo_gtin'];
						$unidadesMtxLinea = $resueltoConcepto['unidades_mtx'];
						$sku = $resueltoConcepto['codigo'];
						$centrocostoConceptoId = $resueltoConcepto['centrocosto_id'] ?? null;
						$precioCatalogo = (float) ($resueltoConcepto['precio'] ?? 0);
						if (ConceptoVentaMostradorSupport::obligatorioSinArticulo($puntoventa->webservice ?? null)
							&& ! GtinEan13Support::esAceptable($codigoMtxLinea)) {
							return ['error' => ConceptoVentaMostradorSupport::mensajeGtinInvalido($resueltoConcepto)];
						}

						$contratoVentaIdLinea = (int) ($contratoVentaIdsInput[$offItem] ?? 0);
						$tagValoresLinea = [];
						$rawTagJson = $conceptoTagJsonInput[$offItem] ?? '';
						if (is_string($rawTagJson) && $rawTagJson !== '') {
							$decodedTags = json_decode($rawTagJson, true);
							if (is_array($decodedTags)) {
								foreach ($decodedTags as $tk => $tv) {
									$tagValoresLinea[ConceptoVentaPlantillaMotor::normalizarClave((string) $tk)] = trim((string) $tv);
								}
							}
						}
						$periodoDesdeLinea = substr(trim((string) ($conceptoPeriodoDesdeInput[$offItem] ?? '')), 0, 10);
						$periodoHastaLinea = substr(trim((string) ($conceptoPeriodoHastaInput[$offItem] ?? '')), 0, 10);

						$contratoModel = null;
						if ($contratoVentaIdLinea > 0) {
							$contratoModel = Contrato_Venta::query()
								->with(['datos', 'cliente', 'empresa', 'conceptoVenta.tags'])
								->find($contratoVentaIdLinea);
							if ($contratoModel) {
								foreach (ContratoVentaSupport::datosFijosComoValores($contratoModel) as $ck => $cv) {
									if (! isset($tagValoresLinea[$ck]) || $tagValoresLinea[$ck] === '') {
										$tagValoresLinea[$ck] = $cv;
									}
								}
								if ($periodoDesdeLinea === '' || $periodoHastaLinea === '') {
									$per = ContratoVentaSupport::periodoParaFecha(
										is_string($fechaFactura) ? substr($fechaFactura, 0, 10) : date('Y-m-d'),
										(string) $contratoModel->periodicidad
									);
									$periodoDesdeLinea = $per['desde'];
									$periodoHastaLinea = $per['hasta'];
									if (! isset($tagValoresLinea['periodo']) || $tagValoresLinea['periodo'] === '') {
										$tagValoresLinea['periodo'] = ContratoVentaSupport::valorPeriodoTag($per);
									}
								}
								if ($contratoModel->precio !== null && (float) $contratoModel->precio > 0) {
									$precioCatalogo = (float) $contratoModel->precio;
								}
							}
						}

						$sistemaVals = ConceptoVentaPlantillaMotor::valoresSistema([
							'cliente_nombre' => $cliente->nombre ?? '',
							'cliente_documento' => $cliente->numerodocumento ?? '',
							'fecha_factura' => is_string($fechaFactura) ? substr($fechaFactura, 0, 10) : date('Y-m-d'),
							'empresa_nombre' => (string) ($puntoventa->empresas->nombre
								?? \App\Models\Configuracion\Empresa::query()->whereKey($empresa_id)->value('nombre')
								?? ''),
							'codigo_concepto' => $resueltoConcepto['codigo'] ?? '',
							'nombre_concepto' => $resueltoConcepto['descripcion'] ?? '',
						]);
						foreach ($sistemaVals as $sk => $sv) {
							if ($sv !== '' && (! isset($tagValoresLinea[$sk]) || $tagValoresLinea[$sk] === '')) {
								$tagValoresLinea[$sk] = $sv;
							}
						}

						$conceptoFull = \App\Models\Ventas\Concepto_Venta::query()
							->with(['tags'])
							->find($conceptoVentaIdLinea);
						$plantillaConcepto = trim((string) ($conceptoFull->descripcion ?? $resueltoConcepto['descripcion'] ?? ''));
						$metasTags = ConceptoVentaTagSupport::metasDesdeTagsApi(
							ConceptoVentaTagSupport::tagsDesdeConcepto($conceptoFull)
						);
						// Si el detalle aún tiene tags/condicionales, renderizar con valores.
						if (ConceptoVentaPlantillaMotor::tieneTagsSinResolver((string) $descripcion)
							|| ConceptoVentaPlantillaMotor::extraerClaves($plantillaConcepto) !== []) {
							$basePlantilla = ConceptoVentaPlantillaMotor::tieneTagsSinResolver((string) $descripcion)
								? (string) $descripcion
								: $plantillaConcepto;
							$resueltoTxt = ConceptoVentaPlantillaMotor::resolver($basePlantilla, $tagValoresLinea, $metasTags);
							$descripcion = $resueltoTxt['texto'];
							$tagValoresLinea = $resueltoTxt['valores'];
						}

						if (ConceptoVentaTagSupport::tieneTagsSinResolver((string) $descripcion)) {
							return ['error' => ConceptoVentaTagSupport::mensajeTagsPendientes((string) $descripcion)];
						}
					}
				}

				if ($resolverConceptoSinArticulo && abs($precioLineaPreview) > 0.00001 && $conceptoVentaIdLinea === null) {
					$impuestoFormTexto = 0;
					if (is_array($impuestosIdsInput) && isset($impuestosIdsInput[$offItem]) && (string) $impuestosIdsInput[$offItem] !== '') {
						$impuestoFormTexto = (int) $impuestosIdsInput[$offItem];
					}
					if ($impuestoFormTexto <= 0) {
						return ['error' => 'Indicá la alícuota de IVA del renglón '.($offItem + 1).' (Exento, 10,5% o 21%).'];
					}
					$impuesto_id = $impuestoFormTexto;
				}
			}

			$listaprecio_id = 0;
			if (is_array($listaspreciosIds) && isset($listaspreciosIds[$offItem]) && (string) $listaspreciosIds[$offItem] !== '') {
				$listaprecio_id = (int) $listaspreciosIds[$offItem];
			} elseif ($listaprecioGlobalId) {
				$listaprecio_id = $listaprecioGlobalId;
			}
			$listaprecioDesdeFormulario = \App\Support\Ventas\ArticuloListaprecioLineaVentasSupport::listaprecioIdValido($listaprecio_id);
			$listaResueltaPorFallback = false;

			if ($articulo_id && ! $listaprecioDesdeFormulario) {
				$listaprecio_id = \App\Support\Ventas\ArticuloListaprecioLineaVentasSupport::resolverFallback(
					(int) $articulo_id,
					(int) $cliente_id,
					$fechaFactura,
				);
				$listaResueltaPorFallback = \App\Support\Ventas\ArticuloListaprecioLineaVentasSupport::listaprecioIdValido($listaprecio_id);
			}

			// NC / ND de reversión: el precio e incluyeimpuesto ya vienen del origen.
			// venta_emision no guarda listaprecio_id; artículos de descuento (NCP) a menudo
			// no tienen fila en precio — no cortar la anulación por eso.
			if ($articulo_id
				&& ! \App\Support\Ventas\ArticuloListaprecioLineaVentasSupport::listaprecioIdValido($listaprecio_id)
				&& $omitirResolucionOtMostrador
			) {
				$listaprecio_id = \App\Support\Ventas\ArticuloListaprecioLineaVentasSupport::resolverListaCabecera(
					(int) $cliente_id,
				);
			}

			if ($articulo_id && ! \App\Support\Ventas\ArticuloListaprecioLineaVentasSupport::listaprecioIdValido($listaprecio_id)) {
				$etiqueta = $sku ?? (string) ($articulos[$offItem] ?? $offItem + 1);

				return [
					'error' => \App\Support\Ventas\ArticuloListaprecioLineaVentasSupport::mensajeError($offItem + 1, $etiqueta),
				];
			}

			if (is_array($impuestosIdsInput) && isset($impuestosIdsInput[$offItem]) && (string) $impuestosIdsInput[$offItem] !== '') {
				$impuesto_id = (int) $impuestosIdsInput[$offItem];
			}

			// Sin impuesto en el maestro (típico insumo opcional de fórmula): IVA 21 %.
			// findOrFail(null) cortaba el POS con "No query results for model [Impuesto]".
			if ((int) $impuesto_id <= 0) {
				$impuesto_id = $this->impuestoService->idIva21PorDefecto();
			}

			$pickingCombId = 0;
			$pedidoCombId = 0;
			$otIdLinea = 0;
			if (is_array($data['picking_pedido_combinacion_ids'] ?? null)) {
				$pickingCombId = (int) ($data['picking_pedido_combinacion_ids'][$offItem] ?? 0);
			}
			if (is_array($data['pedido_combinacion_ids'] ?? null)) {
				$pedidoCombId = (int) ($data['pedido_combinacion_ids'][$offItem] ?? 0);
			}
			if (is_array($data['ordentrabajo_ids'] ?? null)) {
				$otIdLinea = (int) ($data['ordentrabajo_ids'][$offItem] ?? 0);
			}
			// Ferli: un lote de stock que es una OT no viene de pedido; es artículo cargado a mano.
			$lineaDesdePedidoOt = $pickingCombId > 0 || $pedidoCombId > 0
				|| ($otIdLinea > 0 && ! FacturaMostradorStockLoteFerliSupport::renglonPosteadoEsStockLibre($data, $offItem));
			$lineaSinArticulo = (int) ($articulo_id ?? 0) <= 0;

			$incluyeDesdeForm = null;
			if (is_array($incluyeimpuestosInput) && isset($incluyeimpuestosInput[$offItem]) && (string) $incluyeimpuestosInput[$offItem] !== '') {
				$incluyeDesdeForm = $incluyeimpuestosInput[$offItem];
			}
			if (! array_key_exists($listaprecio_id, $incluyePorLista)) {
				$incluyePorLista[$listaprecio_id] = \App\Support\Ventas\ListaprecioIncluyeImpuestoSupport::flagParaLista(
					(int) $listaprecio_id > 0 ? (int) $listaprecio_id : null
				);
			}
			// Si la lista salió por fallback (el form no traía lista) o no vino flag,
			// manda la lista: evita ÷1.21 cuando el hidden quedó en 1 por default viejo.
			// NC/origen y picking/OT conservan el flag del form.
			if ($incluyeDesdeForm !== null
				&& ! $listaResueltaPorFallback
				&& ($esNcMostrador || $omitirResolucionOtMostrador || $lineaDesdePedidoOt
					|| ! \App\Support\Configuracion\EntornoEmpresaSupport::esFerli())
			) {
				$incluyeImpuesto = $incluyeDesdeForm;
			} else {
				$incluyeImpuesto = $incluyePorLista[$listaprecio_id];
			}

			// Tilde «Precio neto»: concepto/texto libre, o artículo cargado a mano
			// (no picking / OT / pedido). No pisa el flag del origen.
			if (! $esNcMostrador && array_key_exists('concepto_precio_neto', $data)) {
				$precioNetoTilde = filter_var($data['concepto_precio_neto'], FILTER_VALIDATE_BOOLEAN);
				if ($lineaSinArticulo) {
					$incluyeImpuesto = $precioNetoTilde ? 'N' : '1';
					if ($incluyeImpuesto === '1') {
						$detraerPercepcionesConceptoPrecioFinal = true;
					}
				} elseif (! $lineaDesdePedidoOt && $precioNetoTilde) {
					// Artículo a mano + tilde ON → neto (no pisa picking/OT/pedido).
					$incluyeImpuesto = 'N';
				}
			}

			// Lee el descuento por línea (grilla pedido) o descuento global
			$descuentosLineaItem = $data['_descuentos_linea_item'] ?? null;
			if (is_array($descuentosLineaItem) && array_key_exists($offItem, $descuentosLineaItem)) {
				$this->descuentoLinea = (float) $descuentosLineaItem[$offItem];
			} else {
				$dtoCabeceraLinea = (float) str_replace(',', '.', (string) ($data['descuentolinea'] ?? 0));
				$descuentosPct = $data['descuentos'] ?? [];
				$rawDtoLinea = is_array($descuentosPct) ? ($descuentosPct[$offItem] ?? null) : null;
				$dtoLinea = ($rawDtoLinea !== null && trim((string) $rawDtoLinea) !== '')
					? (float) str_replace(',', '', (string) $rawDtoLinea)
					: 0.;
				$this->descuentoLinea = abs($dtoLinea) > 0.00001 ? $dtoLinea : $dtoCabeceraLinea;
			}

			$precioUnitario = $precios[$offItem];
			$cantidad = $cantidades[$offItem];
			if ((float) str_replace(',', '', (string) $precioUnitario) == 0.0 && $precioCatalogo > 0) {
				$precioUnitario = $precioCatalogo;
			}

			if ($this->descuentoLinea != 0) {
				$precioConDescuento = $precioUnitario * (1. - ($this->descuentoLinea / 100.));
				// Mismo redondeo que al facturar un pedido (El Bierzo).
				if (strtoupper((string) config('app.empresa')) === 'EL BIERZO') {
					$precioConDescuento = round((float) $precioConDescuento, 2);
				}
			} else {
				$precioConDescuento = $precioUnitario;
			}

			// Calcula coeficiente de impuesto interno aplicable al renglón (cigarrillos):
			// expande fórmula respetando los opcionales elegidos y suma los coeficientes de
			// los insumos con tipoarticulo configurado (default: CIGARRILLO).
			$impuestoInternoCoeficiente = 0.;
			if ($articulo_id) {
				$opcionalesItem = is_array($opcionalesPorItem) && isset($opcionalesPorItem[$offItem]) && is_array($opcionalesPorItem[$offItem])
					? $opcionalesPorItem[$offItem]
					: [];
				$impuestoInternoCoeficiente = $this->impuestoService->coeficienteImpuestoInternoArticulo(
					(int) $articulo_id,
					$opcionalesItem,
					(int) $empresa_id,
					(string) $fechaFactura,
				);
			}

			$omitirStkmovAnita = is_array($omitirStkmovAnitaPorItem)
				&& ! empty($omitirStkmovAnitaPorItem[$offItem]);
			$omitirStockLinea = is_array($omitirStockPorItem)
				&& ! empty($omitirStockPorItem[$offItem]);

			$piezaLinea = (float) str_replace(',', '', (string) ($piezasInput[$offItem] ?? 0));
			$cajaLinea = (float) str_replace(',', '', (string) ($cajasInput[$offItem] ?? 0));
			$cantidadLinea = (float) str_replace(',', '', (string) $cantidad);
			if (facturaUsaLayoutItemsPedido() && $articulo_id && $cantidadLinea != 0.0
				&& $piezaLinea == 0.0 && $cajaLinea == 0.0) {
				$pesoLinea = (float) ($articulo->peso ?? 0);
				$unidadesEnvase = (float) ($articulo->unidadesxenvase ?? 0);
				if ($pesoLinea != 0.0) {
					$piezaLinea = $cantidadLinea / $pesoLinea;
					$cajaLinea = $unidadesEnvase != 0.0 ? $piezaLinea / $unidadesEnvase : 0.0;
				}
			}

			$leyendaLinea = $articulo_id
				? trim((string) ($leyendasLineaInput[$offItem] ?? ''))
				: '';
			$detalleLinea = $descripcion;
			if ($leyendaLinea !== '') {
				$detalleLinea = $leyendaLinea;
			}

			// El Bierzo factura el neto con kilos ya descontados (igual que el pedido).
			// Sin esta clave, ImpuestoService toma la cantidad plena y el % no mueve el total.
			$kiloDescuento = $cantidadLinea;
			if (strtoupper((string) config('app.empresa')) === 'EL BIERZO' && (float) $this->descuentoLinea != 0.0) {
				// a-comprob / factura de pedido: un decimal en el kilo bonificado, no DECIMAL_KILO.
				$kiloDescuento = round($cantidadLinea * (1. - ($this->descuentoLinea / 100.)), 1);
			}

			$combinacionIdLinea = (int) ($combinacionIdsInput[$offItem] ?? 0);
			$talleIdLinea = (int) ($talleIdsInput[$offItem] ?? 0);
			$colorIdLinea = (int) ($colorIdsInput[$offItem] ?? 0);
			$moduloIdDesdeRequest = (int) ($moduloIdsInput[$offItem] ?? 0);
			$loteStockLinea = trim((string) ($lotesStockInput[$offItem] ?? ''));
			$curvaStockLinea = EntornoEmpresaSupport::esFerli()
				? trim((string) ($curvasStockInput[$offItem] ?? ''))
				: '';
			$depositoLinea = (int) ($depositosLineaInput[$offItem] ?? 0);
			$otLineaMostrador = FacturaMostradorPickingFerliSupport::lineaSiCorresponde(
				$data,
				$offItem,
				(int) $cliente->id,
				(string) $fechaFactura,
				$esPosMostrador,
				$omitirResolucionOtMostrador
			);
			if (is_array($otLineaMostrador) && isset($otLineaMostrador['error'])) {
				return $otLineaMostrador;
			}
			if ($otLineaMostrador === null) {
				$otLineaMostrador = FacturaMostradorOtFerliSupport::lineaSiCorresponde(
					$data,
					$offItem,
					(int) $cliente->id,
					(string) $fechaFactura,
					$esPosMostrador,
					$omitirResolucionOtMostrador
				);
				if (is_array($otLineaMostrador) && isset($otLineaMostrador['error'])) {
					return $otLineaMostrador;
				}
			}
			$moduloIdLinea = null;
			$codigoCombinacionLinea = null;
			$medidaLinea = '';
			$ordentrabajoIdLinea = null;
			$pedidoCombinacionIdLinea = null;
			$despachoLinea = '';
			$loteImportacionIdLinea = null;
			if (is_array($otLineaMostrador)) {
				$cantidadLinea = (float) $otLineaMostrador['cantidad'];
				$kiloDescuento = $cantidadLinea;
				$precioUnitario = (float) $otLineaMostrador['precio'];
				$precioConDescuento = $this->descuentoLinea != 0
					? $precioUnitario * (1. - ($this->descuentoLinea / 100.))
					: $precioUnitario;
				$articulo_id = $otLineaMostrador['articulo_id'];
				$sku = $otLineaMostrador['sku'];
				$descripcion = $otLineaMostrador['descripcion'];
				if ($leyendaLinea === '') {
					$detalleLinea = $descripcion;
				}
				$combinacionIdLinea = (int) $otLineaMostrador['combinacion_id'];
				if ((int) $otLineaMostrador['listaprecio_id'] > 0) {
					$listaprecio_id = (int) $otLineaMostrador['listaprecio_id'];
				}
				$incluyeImpuesto = $otLineaMostrador['incluyeimpuesto'];
				$omitirStockLinea = true;
				$moduloIdLinea = (int) ($otLineaMostrador['modulo_id'] ?? 0) ?: null;
				$codigoCombinacionLinea = (string) ($otLineaMostrador['codigocombinacion'] ?? '');
				$ordentrabajoIdLinea = (int) $otLineaMostrador['ordentrabajo_id'];
				$pedidoCombinacionIdLinea = (int) $otLineaMostrador['pedido_combinacion_id'];
				$despachoLinea = trim((string) ($otLineaMostrador['despacho'] ?? ''));
				$loteImpMostrador = (int) ($otLineaMostrador['loteimportacion_id'] ?? 0);
				$loteImportacionIdLinea = $loteImpMostrador > 0 ? $loteImpMostrador : null;
			} elseif ($omitirResolucionOtMostrador) {
				// NC / ND de reversión: conservar OT/pedido del origen sin revalidar como FAC.
				$otFromForm = (int) ($data['ordentrabajo_ids'][$offItem] ?? 0);
				$pcFromForm = (int) ($data['pedido_combinacion_ids'][$offItem] ?? 0);
				$ordentrabajoIdLinea = $otFromForm > 0 ? $otFromForm : null;
				$pedidoCombinacionIdLinea = $pcFromForm > 0 ? $pcFromForm : null;
				if ($moduloIdLinea === null && $moduloIdDesdeRequest > 0) {
					$moduloIdLinea = $moduloIdDesdeRequest;
				}
			} elseif ($moduloIdLinea === null && $moduloIdDesdeRequest > 0) {
				$moduloIdLinea = $moduloIdDesdeRequest;
			} elseif ($moduloIdLinea === null
				&& EntornoEmpresaSupport::esFerli()
				&& $combinacionIdLinea > 0
				&& $talleIdLinea > 0
				&& (int) ($data['venta_id'] ?? 0) <= 0
				&& $tipotransaccionCalculo
				&& $tipotransaccionCalculo->esNotaCredito()
			) {
				$moduloIdLinea = NotaCreditoSinFacturaStockFerliSupport::MODULO_ABIERTO_ID;
			}
			if (($codigoCombinacionLinea === null || $codigoCombinacionLinea === '') && $combinacionIdLinea > 0) {
				$codigoCombinacionLinea = (string) (Combinacion::query()->whereKey($combinacionIdLinea)->value('codigo') ?? '');
			}
			if ($talleIdLinea > 0) {
				$medidaLinea = (string) (Talle::query()->whereKey($talleIdLinea)->value('nombre') ?? '');
			}
			$origenMostradorLinea = is_array($otLineaMostrador) ? ($otLineaMostrador['origen_mostrador'] ?? null) : null;
			if ($origenMostradorLinea === null
				&& EntornoEmpresaSupport::esFerli()
				&& ! $esPosMostrador
				&& ! $omitirResolucionOtMostrador
				&& FacturaMostradorStockLoteFerliSupport::esLineaStockLibre([
					'articulo_id' => $articulo_id,
					'pedido_combinacion_id' => $pedidoCombinacionIdLinea,
					'combinacion_id' => $combinacionIdLinea,
					'talle_id' => $talleIdLinea,
					'lote_stock' => $loteStockLinea,
					'curva_stock' => $curvaStockLinea,
					'origen_mostrador' => null,
				])
			) {
				$origenMostradorLinea = FacturaMostradorStockLoteFerliSupport::ORIGEN;
				if ($moduloIdLinea === null || (int) $moduloIdLinea <= 0) {
					$moduloIdLinea = $moduloIdDesdeRequest > 0
						? $moduloIdDesdeRequest
						: FacturaMostradorStockLoteFerliSupport::MODULO_ABIERTO_ID;
				}
				if ($ordentrabajoIdLinea === null) {
					$otStockLibre = (int) ($data['ordentrabajo_ids'][$offItem] ?? 0);
					$ordentrabajoIdLinea = $otStockLibre > 0 ? $otStockLibre : null;
				}
			}

			if (EntornoEmpresaSupport::esElBierzo() && $this->flDivide && ! $esPosMostrador && ! $esNcMostrador) {
				$divideArticulo = ($articulo_id && isset($articulo)) ? (string) ($articulo->divide ?? '') : null;
				$partidaDivision = ElBierzoDivisionFacturaSupport::partirLinea(
					$cantidadLinea,
					$piezaLinea,
					$cajaLinea,
					(float) str_replace(',', '', (string) $precioUnitario),
					$divideArticulo,
					(float) $this->coeficienteCliente,
					(float) $this->coeficienteExtraCliente,
					(bool) $this->flGrabaComprobanteDividido
				);
				if ($partidaDivision['omitir']) {
					continue;
				}
				$cantidadLinea = $partidaDivision['cantidad'];
				$piezaLinea = $partidaDivision['pieza'];
				$cajaLinea = $partidaDivision['caja'];
				$precioUnitario = $partidaDivision['precio'];
				$precioConDescuento = $this->descuentoLinea != 0
					? round($precioUnitario * (1. - ($this->descuentoLinea / 100.)), 2)
					: $precioUnitario;
				$kiloDescuento = $cantidadLinea;
				if ((float) $this->descuentoLinea != 0.0) {
					$kiloDescuento = round($cantidadLinea * (1. - ($this->descuentoLinea / 100.)), 1);
				}
			}

			$tratamientoFiscal = '';
			if (is_array($tratamientosFiscalesInput) && isset($tratamientosFiscalesInput[$offItem])) {
				$tratamiento = strtolower(trim((string) $tratamientosFiscalesInput[$offItem]));
				if ($tratamiento === 'nogravado') {
					$tratamientoFiscal = 'nogravado';
				}
			}

			$dataFactura[] = ["cantidad" => $cantidadLinea,
				"kilodescuento" => $kiloDescuento,
				"pieza" => $piezaLinea,
				"caja" => $cajaLinea,
				"preciosindescuento" => (float) str_replace(",","",$precioUnitario),
				"precio" => (float) str_replace(",","",$precioConDescuento),
				"descuento" => $this->descuentoLinea,
				"descuentointegrado" => '',
				"descuentofinal" => $this->descuentoPie,
				"descuentointegradofinal" => '',
				"incluyeimpuesto" => $incluyeImpuesto,
				"tratamiento_fiscal" => $tratamientoFiscal,
				"impuesto_id" => $impuesto_id,
				"articulo_id" => $articulo_id,
				"sku" => $sku,
				"descripcion" => $descripcion,
				"detalle" => $detalleLinea,
				"leyenda_linea" => $leyendaLinea,
				"codigounidadmedida" => $codigoUnidadMedida,
				'categoria' => $codigoCategoria,
				'moneda_id' => $moneda_id,
				'listaprecio_id' => $listaprecio_id,
				'cuentacontable_id' => $cuentaContable_id,
				'impuesto_interno_coeficiente' => $impuestoInternoCoeficiente,
				'omitir_stkmov_anita' => $omitirStkmovAnita,
				'omitir_stock_linea' => $omitirStockLinea,
				'concepto_venta_id' => $conceptoVentaIdLinea,
				'contrato_venta_id' => $contratoVentaIdLinea,
				'tag_valores' => $tagValoresLinea,
				'periodo_desde' => $periodoDesdeLinea,
				'periodo_hasta' => $periodoHastaLinea,
				'codigo_mtx' => $codigoMtxLinea,
				'unidades_mtx' => $unidadesMtxLinea,
				'centrocosto_id' => $centrocostoConceptoId,
				'combinacion_id' => $combinacionIdLinea > 0 ? $combinacionIdLinea : null,
				'talle_id' => $talleIdLinea > 0 ? $talleIdLinea : null,
				'color_id' => $colorIdLinea > 0 ? $colorIdLinea : null,
				'modulo_id' => $moduloIdLinea,
				'codigocombinacion' => $codigoCombinacionLinea,
				'medida' => $medidaLinea,
				'ordentrabajo_id' => $ordentrabajoIdLinea,
				'pedido_combinacion_id' => $pedidoCombinacionIdLinea,
				'despacho' => $despachoLinea,
				'loteimportacion_id' => $loteImportacionIdLinea,
				'lote_stock' => $loteStockLinea,
				'curva_stock' => $curvaStockLinea,
				'deposito_id' => EntornoEmpresaSupport::esFerli() && $depositoLinea > 0 ? $depositoLinea : null,
				'origen_mostrador' => $origenMostradorLinea,
			];
			$totCantidad += $cantidadLinea;
		}
		if ($dataFactura === [] && EntornoEmpresaSupport::esElBierzo() && $this->flDivide) {
			return [
				'error' => 'La división no deja ítems en este comprobante.',
				'division_sin_lineas' => true,
			];
		}
		if ($errorPickingMostrador = FacturaMostradorPickingFerliSupport::errorSiFaltanGrupos()) {
			return $errorPickingMostrador;
		}
		if ($errorOtMostrador = FacturaMostradorOtFerliSupport::errorSiFaltanGrupos()) {
			return $errorOtMostrador;
		}
		if ($errorNcSinFactura = NotaCreditoSinFacturaStockFerliSupport::validarLineas($dataFactura, $data)) {
			return $errorNcSinFactura;
		}
		if ($errorStockLote = FacturaMostradorStockLoteFerliSupport::validarLineas(
			$dataFactura,
			$data,
			$esPosMostrador,
			$omitirResolucionOtMostrador
		)) {
			return $errorStockLote;
		}
		$dataFactura = FacturaMostradorStockLoteFerliSupport::aplicarDetalleAgrupado($dataFactura);
		// Arma datos del cliente
		$provinciaDatosCliente = $this->esEmisionPos($data)
			? ($cliente->provincia_id ? (int) $cliente->provincia_id : null)
			: ClienteProvinciaIibbSupport::idParaPercepcionAdmin($cliente);

		if (EntornoEmpresaSupport::esElBierzo())
			$datosCliente = [ "condicioniva_id" => $cliente->condicioniva_id,
							"numerodocumento" => $cliente->numerodocumento,
							"retieneiva" => $cliente->retieneiva,
							"condicioniibb_id" => $cliente->condicioniibb_id,
							"provincia" => $provinciaDatosCliente,
							"descuentoimportepie" => $this->descuentoImportePie,
							"id" => $cliente->id,
							"abasto_id" => $cliente->abasto_id,
							"porcentajelogistica" => $cliente->porcentajelogistica,
							"tasa_impuesto_division" => (float) ($this->tasaImpuesto ?? 0),
							"empresa_id" => $data['empresa_id'] ?? null,
							];
		else
			$datosCliente = [ "condicioniva_id" => $cliente->condicioniva_id,
							"numerodocumento" => $cliente->numerodocumento,
							"retieneiva" => $cliente->retieneiva,
							"condicioniibb_id" => $cliente->condicioniibb_id,
							"provincia" => $provinciaDatosCliente,
							"descuentoimportepie" => $this->descuentoImportePie,
							"id" => $cliente->id,
							"empresa_id" => $data['empresa_id'] ?? null,
							];
		if (! empty($data['omitir_percepciones'])) {
			$datosCliente['omitir_percepciones'] = true;
			$datosCliente['condicioniibb_id'] = (int) config('gastronomia.consumidor_final_condicioniibb_id', 4);
			$datosCliente['retieneiva'] = 'N';
			$datosCliente['provincia'] = null;
			if (! empty($data['venta_receptor']['numerodocumento'])) {
				$datosCliente['numerodocumento'] = $data['venta_receptor']['numerodocumento'];
			}
			if (! empty($data['aplicar_percepcion_no_categorizado'])) {
				$datosCliente['aplicar_percepcion_no_categorizado'] = true;
			}
		}
		if (! empty($data[ElBierzoFacturaBPercepcionCabaSupport::FLAG])) {
			$datosCliente[ElBierzoFacturaBPercepcionCabaSupport::FLAG] = true;
			// Restaura IIBB real: el overwrite a "No Retiene" dejaría CABA sin tasa.
			$datosCliente['condicioniibb_id'] = $cliente->condicioniibb_id;
			$datosCliente['provincia'] = $this->esEmisionPos($data)
				? ($cliente->provincia_id ? (int) $cliente->provincia_id : null)
				: ClienteProvinciaIibbSupport::idParaPercepcionAdmin($cliente);
		}
		$provinciaPedido = (int) ($data['provincia_id'] ?? 0);
		if ($provinciaPedido > 0 && empty($datosCliente['omitir_percepciones'])) {
			$datosCliente['provincia'] = $provinciaPedido;
		}
		// Factura A eventual (locales / Tiendanube): CUIT, padrón y provincia son los
		// del receptor cargado en la pantalla. La ficha del cliente shell no aporta
		// documento, condición IIBB, CM05 ni exclusiones.
		if (empty($datosCliente['omitir_percepciones'])) {
			$docReceptor = preg_replace('/\D/', '', (string) ($data['venta_receptor']['numerodocumento'] ?? '')) ?? '';
			if (strlen($docReceptor) === 11) {
				$docCliente = preg_replace('/\D/', '', (string) ($datosCliente['numerodocumento'] ?? '')) ?? '';
				$datosCliente['numerodocumento'] = $docReceptor;
				if ($docCliente !== $docReceptor) {
					$datosCliente['id'] = null;
					$datosCliente['condicioniibb_id'] = null;
					$datosCliente['percepcion_iibb_solo_receptor'] = true;
				}
			}
		}
		if ($detraerPercepcionesConceptoPrecioFinal) {
			$datosCliente[FacturaLineaPrecioImpresionSupport::FLAG_DETRAER_PERCEPCIONES_PRECIO_FINAL] = true;
		}
		// Facturación local entra como POS, pero su NC sale contra una factura A/B
		// con percepción: hereda la del origen (AGIP: parcial sin 901), no recalcula.
		NotaCreditoPercepcionIibbSupport::anexarOrigenSiCorresponde(
			$datosCliente,
			$data,
			! $this->esEmisionPos($data)
				|| ! empty($data['opciones_emision']['origen_facturacion_local'])
		);
		if (! $this->esEmisionPos($data) && NotaDebitoReversionNotaCreditoSupport::payloadEsReversion($data)) {
			$errorReversion = NotaDebitoReversionNotaCreditoSupport::errorAlEmitir(
				(int) ($data['venta_id'] ?? 0),
				(int) ($data['tipotransaccion_id'] ?? 0),
				$data
			);
			if ($errorReversion !== null) {
				return ['error' => $errorReversion];
			}
			NotaDebitoReversionNotaCreditoSupport::anexarEnDatosCliente(
				$datosCliente,
				(int) ($data['venta_id'] ?? 0)
			);
		}
		// NC/ND solo percepción: flag aislado; no altera FAC/NC/ND normales.
		if (! $this->esEmisionPos($data) && ComprobanteAjustePercepcionSupport::payloadEsAjuste($data)) {
			ComprobanteAjustePercepcionSupport::anexarEnDatosCliente($datosCliente, $data);
		}
		// POS gastro/estacionamiento/locales: dto pie queda en neto (no a-comprob sobre bruto).
		if ($this->esEmisionPos($data)) {
			$datosCliente[AnitaComprobDescuentoSupport::FLAG_OMITIR_CIRCUITO_POS] = true;
		}
		// SIRCIP: solo la facturación de mostrador (la marca el controlador de facturación).
		if (! empty($data['sircip_circuito']) && ! $this->esEmisionPos($data)) {
			$datosCliente = array_merge($datosCliente, $this->datosSircipCircuito($data));
		}
		// Calcula impuestos
		$conceptosTotales = $this->impuestoService->calculaImpuestoVenta($dataFactura, $datosCliente, $fechaFactura, 
																			$this->flGrabaComprobanteDividido);

		// Arma total de comprobante
		$totalComprobante = $this->impuestoService->buscaValor($conceptosTotales, 'concepto', 'Total', 'importe');

		$calculoCortesia = FacturaCortesiaMinimoSupport::aplicarSiCorresponde($data, [
			'datosfactura' => $dataFactura,
			'datoscliente' => $datosCliente,
			'totalcomprobante' => $totalComprobante,
			'conceptostotales' => $conceptosTotales,
		]);
		$totalComprobante = $calculoCortesia['totalcomprobante'];
		$conceptosTotales = $calculoCortesia['conceptostotales'];

		return $this->conSugerenciaTipoPreview(
			['datosfactura' => $dataFactura, 'datoscliente' => $datosCliente, 'totalcomprobante' => $totalComprobante,
				'conceptostotales' => $conceptosTotales],
			$cliente,
			(float) $totalComprobante,
			$letra
		);
	}

	// Genera factura general

	public function generaComprobanteGeneral(array $data)
	{
		if (empty($data[ElBierzoFacturacionCaeaSaltoSupport::FLAG_INTERNO])) {
			$data[ElBierzoFacturacionCaeaSaltoSupport::FLAG_INTERNO] = true;

			return ElBierzoFacturacionCaeaSaltoSupport::ejecutarConReintento(
				$data,
				fn (array $dataSalto) => $this->generaComprobanteGeneral($dataSalto)
			);
		}
		unset($data[ElBierzoFacturacionCaeaSaltoSupport::FLAG_INTERNO]);

		if ($this->esEmisionPos($data)) {
			unset($data[NotaDebitoReversionNotaCreditoSupport::FLAG]);
			unset($data[ComprobanteAjustePercepcionSupport::FLAG]);
		}

		$data = $this->normalizaItemsFacturaGeneralDesdePedido($data);
		$data = $this->completarPuntoventaDesdeFacturaOrigen($data);
		$data = $this->completarCotizacionDesdeFacturaOrigen($data);

		if (! $this->esTramoDivisionVillafranca($data)) {
			UsuarioPreferenciaFacturacionSupport::guardar($data);
		}

		$this->activarGrabacionAnitaVillafrancaSiNotaCreditoDivision(
			(int) ($data['puntoventa_id'] ?? 0),
			(int) ($data['tipotransaccion_id'] ?? 0)
		);

		if (empty($data['_division_bierzo_en_curso']) && EntornoEmpresaSupport::esElBierzo() && ! $this->esEmisionPos($data)) {
			$planMostrador = $this->planDivisionMostrador($data);
			if ($planMostrador !== null) {
				return $this->emitirMostradorConDivision($data, $planMostrador);
			}
		}

		// Recalcula factura
		$calculoFactura = Self::calculaFacturaGeneral($data);

		if (isset($calculoFactura['error'])) {
			$errorCalculo = ['error' => $calculoFactura['error']];
			if (! empty($calculoFactura['division_sin_lineas'])) {
				$errorCalculo['division_sin_lineas'] = true;
			}

			return $errorCalculo;
		}

		$puntoventa_id = $data['puntoventa_id'];
		$tipoTransaccion_id = $data['tipotransaccion_id'];
		$fechaFactura = $data['fechafactura'] ?? ($data['fecha'] ?? null);
		$leyenda = $data['leyendafactura'] ?? '';
		$actividad_arca_id = $data['actividad_arca_id'] ?? null;

		$dataFactura = $calculoFactura['datosfactura'];
		$dataFactura = $this->enriquecerDataFacturaParaAnita($dataFactura, $data);
		// NC/ND solo percepción (ajuste dedicado o reversión de esa NC): MTXCA exige arrayItems
		// aunque el renglón técnico vaya a $0 y el total esté en OtrosTributos.
		$permitirItemCeroMtxca = ComprobanteAjustePercepcionSupport::payloadEsAjuste($data)
			|| NotaDebitoReversionNotaCreditoSupport::payloadEsReversion($data);
		if ($permitirItemCeroMtxca) {
			foreach ($dataFactura as $idxAjuste => $lineaAjuste) {
				if (! is_array($lineaAjuste)) {
					continue;
				}
				$precioLinea = abs((float) ($lineaAjuste['precio'] ?? 0));
				if (! ComprobanteAjustePercepcionSupport::payloadEsAjuste($data) && $precioLinea >= 0.00001) {
					continue;
				}
				$dataFactura[$idxAjuste]['ajuste_percepcion_permitir_cero'] = true;
			}
		}
		$conceptosTotales = $calculoFactura['conceptostotales'];
		$datosCliente = $calculoFactura['datoscliente'];
		$totalComprobante = $calculoFactura['totalcomprobante'];

		if (isset($data['venta_id']))
			$venta_id = $data['venta_id'];
		else	
			$venta_id = 0;

		$cliente_id = $data['cliente_id'];
		$this->descuentoPie = $data['descuentopie'] ?? 0;
		$this->descuentoLinea = $data['descuentolinea'] ?? 0;
		$this->descuentoImportePie = $data['descuentoimportepie'] ?? 0;
		$this->anularDescuentoPieSiVillafranca();
		$this->asignarDatosExportacionDesdeRequest($data);

		if (isset($data['fecha']))
			$fechaFactura = $data['fecha'];
		else
			$fechaFactura = $data['fechafactura'];

		$tipotransaccion = $this->tipotransaccionRepository->find($tipoTransaccion_id);

		$clientePolitica = $this->clienteQuery->traeClienteporId($cliente_id);
		if ($errorPolitica = $this->errorPoliticaComercialFactura($clientePolitica, $data, $tipotransaccion)) {
			return $errorPolitica;
		}

		if ($errorCircuito = $this->errorCircuitoAfipFacturacion($data, $clientePolitica, $tipotransaccion, null)) {
			return $errorCircuito;
		}

		// POS gastronomía/estacionamiento: no exige Incoterms (misma exclusión que el circuito AFIP).
		if (! $this->esEmisionPos($data)) {
			$puntoventaCircuito = $this->puntoventaRepository->find($data['puntoventa_id'] ?? 0);
			if ($errorIncoterm = $this->errorIncotermsWsfexSiCorresponde($puntoventaCircuito, $tipotransaccion)) {
				return $errorIncoterm;
			}
		}

		if ($tipotransaccion->esNotaCredito() && ! $this->esEmisionPos($data)
			&& ! $this->esOrigenHuecoArca($data)
			&& empty($data[NotaCreditoPercepcionIibbSupport::FLAG_NCP])
		) {
			if ($errorNcCliente = NotaCreditoClienteAprobacionSupport::errorSiNoAutoriza($clientePolitica)) {
				return $errorNcCliente;
			}
		}

		$codigoTipoTransaccion = $tipotransaccion->codigo;
		$this->nombreTipoTransaccion = $tipotransaccion->nombre;
		$signo = $tipotransaccion->signo == 'S' ? 1. : -1.;

		$tipoAnita = $this->tipoAnitaSegunCodigoAfip($tipotransaccion, $codigoTipoTransaccion);

		// Verifica si es nota de credito o factura (operacion C; no solo signo R).
		$factura = null;
		$ordenventa_id = null;
		$referenciaFactura = null;
		if ($tipotransaccion->esNotaCredito() && $venta_id > 0)
		{
			$factura = Self::leeFactura($venta_id);

			if ($factura)
			{
				// Lee el numero de orden de venta para anular 
				if ($factura->ordenventa_id)
					$ordenventa_id = $factura->ordenventa_id;

				$referenciaFactura = $factura->codigo;
			}
		}

		// Arma total de comprobante
		$totalComprobante = $this->impuestoService->buscaValor($conceptosTotales, 'concepto', 'Total', 'importe');

		// Recibe datos para facturar
		$codigoCentrocosto = 0;
		$puntoventa_id = $data['puntoventa_id'];
		$leyenda = $data['leyendafactura'] ?? '';
		$moneda_id = $data['moneda_id'];

		// Solo facturación mostrador (no POS gastronomía/estacionamiento AGG).
		// NCG/NCE en AGG pueden tener signo S; manda operacion=C.
		// NCE/NDE: FCE asociada obligatoria. NC/ND FE: asociación optativa (vacío → período).
		$esReversionNd = NotaDebitoReversionNotaCreditoSupport::payloadEsReversion($data)
			&& $tipotransaccion->esNotaDebito()
			&& ! $this->esEmisionPos($data);
		if ($esReversionNd && (int) $venta_id > 0) {
			$factura = Self::leeFactura($venta_id);
			if ($factura) {
				$referenciaFactura = $factura->codigo;
			}
			$opRev = is_array($data['opciones_emision'] ?? null) ? $data['opciones_emision'] : [];
			$opRev[NotaDebitoReversionNotaCreditoSupport::FLAG] = true;
			$data['opciones_emision'] = $opRev;
		}
		$esMostradorNcFce = ($tipotransaccion->esNotaCredito() || $esReversionNd) && ! $this->esEmisionPos($data);
		$forzarNcNdFce = false;
		$fceAnulacionSn = null;
		$comprobantesAsociadosMostrador = null;
		if ($esMostradorNcFce) {
			$refCodigo = trim((string) ($data['fce_comprobante_referenciado'] ?? ''));
			// En el resto del formulario 0 es «ninguno» (transporte, condición). No es un comprobante.
			if ($refCodigo !== '' && preg_match('/^0+$/', $refCodigo)) {
				$refCodigo = '';
				$data['fce_comprobante_referenciado'] = '';
			}
			$asocParsed = $refCodigo !== ''
				? ArcaFceNcMostradorSupport::parsearCodigoComprobante($refCodigo)
				: null;
			$codigoTipoSeleccionado = ArcaFceNcMostradorSupport::codigoAfipDesdeTipo($tipotransaccion);
			$exigeFce = ArcaFceNcMostradorSupport::exigeAsociacionFce($codigoTipoSeleccionado);

			if ($refCodigo === '') {
				if ($exigeFce) {
					return ['error' => 'La NCE/NDE requiere un comprobante FCE asociado (obs. ARCA 212).'];
				}
				// NC/ND FE sin asociación: no informar CbteAsoc; MTXCA usa periodoComprobantesAsociados.
				$comprobantesAsociadosMostrador = [];
			} elseif ($asocParsed === null) {
				$recibido = mb_substr($refCodigo, 0, 40);
				return ['error' => 'Comprobante referenciado inválido ("'.$recibido.'"). Ej.: FAE E-00004-00000724, FCE A-00008-00001234 o FAC A-00008-00001234.'];
			} elseif (ArcaFceNcMostradorSupport::esTipoFacturaFce((int) $asocParsed['tipo'])) {
				$referenciaFactura = $refCodigo;
				$comprobantesAsociadosMostrador = [$asocParsed];
				$forzarNcNdFce = true;
				$fceAnulacionSn = ArcaFceNcMostradorSupport::normalizarAnulacion($data['fce_anulacion'] ?? null);
				if ($fceAnulacionSn === null) {
					return ['error' => 'Indique anulación S/N (opcional ARCA 22).'];
				}
				$leyenda = ArcaFceNcMostradorSupport::anexarMarcaAnulacionLeyenda((string) $leyenda, $fceAnulacionSn);
			} elseif ($exigeFce) {
				return ['error' => 'La NCE/NDE requiere asociar una FCE (no FAC ni otro FE).'];
			} else {
				// FAC u otro FE sobre NC 003/…: asociado puntual sin forzar NCE.
				$referenciaFactura = $refCodigo;
				$comprobantesAsociadosMostrador = [$asocParsed];
			}
		}

		if ($tipotransaccion->esNotaCredito() && ! $this->esEmisionPos($data)) {
			$origenNcId = (int) $venta_id;
			if ($origenNcId <= 0) {
				$origenNcId = NotaCreditoCompletaUnicaSupport::idFacturaPorCodigo(
					trim((string) ($data['fce_comprobante_referenciado'] ?? ''))
				);
			}
			if ($origenNcId > 0) {
				$errorNcCompleta = NotaCreditoCompletaUnicaSupport::errorSiSegundaCompleta(
					$origenNcId,
					(float) $totalComprobante,
					$fceAnulacionSn
				);
				if ($errorNcCompleta !== null) {
					return ['error' => $errorNcCompleta];
				}
			}
		}

		if (isset($data['cotizacion']))
			$cotizacion = $data['cotizacion'];
		else
		{
			$cot = $this->cotizacionService->leeCotizacionDiaria($fechaFactura, $moneda_id);

			$cotizacion = 0;
			if ($cot)
				$cotizacion = $cot['cotizacionventa'];
		}

		if ($cotizacion == 0)
			$cotizacion = 1.;

		// Trae el cliente 
		$cliente = $this->clienteQuery->traeClienteporId($cliente_id);
		if (!$cliente)
			return ['error' => 'Cliente inexistente'];

		if ($errorDespacho = $this->errorClienteDespachoNoFacturable($data, $cliente_id)) {
			return $errorDespacho;
		}

        $clienteGraba = clone $cliente;
        if (! empty($data['venta_receptor']) && is_array($data['venta_receptor'])) {
			$vr = $data['venta_receptor'];
			if (isset($vr['nombre'])) {
				$clienteGraba->nombre = $vr['nombre'];
			}
			if (isset($vr['numerodocumento'])) {
				$clienteGraba->numerodocumento = $vr['numerodocumento'];
			}
			if (array_key_exists('domicilio', $vr)) {
				$clienteGraba->domicilio = $vr['domicilio'];
			}
			if (! empty($vr['email'])) {
				$clienteGraba->email = trim((string) $vr['email']);
			}
			if (! empty($vr['telefono'])) {
				$clienteGraba->telefono = trim((string) $vr['telefono']);
			}
			if (! empty($vr['codigopostal'])) {
				$clienteGraba->codigopostal = trim((string) $vr['codigopostal']);
			}
			if (! empty($vr['localidad_id'])) {
				$clienteGraba->localidad_id = (int) $vr['localidad_id'];
			}
			if (! empty($vr['provincia_id'])) {
				$clienteGraba->provincia_id = (int) $vr['provincia_id'];
			}
			// El maestro es un shell (Factura A eventual). No copiar su mail, teléfono ni expreso.
			if (ReceptorEventualContactoSupport::identidadDistintaDelMaestro(
				(string) ($clienteGraba->nombre ?? ''),
				(string) ($clienteGraba->numerodocumento ?? ''),
				(string) ($cliente->nombre ?? ''),
				(string) ($cliente->numerodocumento ?? ''),
			)) {
				if (trim((string) ($vr['email'] ?? '')) === '') {
					$clienteGraba->email = '';
				}
				if (trim((string) ($vr['telefono'] ?? '')) === '') {
					$clienteGraba->telefono = '';
				}
				if ((int) ($vr['transporte_id'] ?? 0) <= 0) {
					$clienteGraba->transporte_id = null;
				}
			}
		}
		$provinciaPedido = (int) ($data['provincia_id'] ?? 0);
		if ($provinciaPedido > 0) {
			$clienteGraba->provincia_id = $provinciaPedido;
		}
		
		$this->cuentacontable_id = $cliente->cuentacontable_id;
		$this->codigoCuentaContable = $cliente->cuentascontables?->codigo ?? '';

		if (isset($cliente->condicionventa_id))
			$condicionventa_id = $cliente->condicionventa_id;
		else
			$condicionventa_id = null;

		// NDR cheque rechazado (u otros): condición de venta forzada en el payload.
		$condicionventaOverride = (int) ($data['condicionventa_id'] ?? 0);
		if ($condicionventaOverride > 0) {
			$condicionOverride = Condicionventa::with('condicionventacuotas')->find($condicionventaOverride);
			if ($condicionOverride) {
				$condicionventa_id = $condicionOverride->id;
				$cliente->condicionventa_id = $condicionOverride->id;
				$cliente->setRelation('condicionventas', $condicionOverride);
				$clienteGraba->condicionventa_id = $condicionOverride->id;
				$clienteGraba->setRelation('condicionventas', $condicionOverride);
			}
		}

		// Saca letra del comprobante. Si se está recuperando un comprobante ya
		// autorizado, manda la letra de ARCA y no la condición del cliente local.
		$condicioniva = $this->condicionivaRepository->find($cliente->condicioniva_id);
		$letra = 'Z';
		if ($condicioniva)
			$letra = $condicioniva->letra;
		$letraForzada = strtoupper(trim((string) ($data['letra_forzada'] ?? '')));
		if (preg_match('/^[ABCEM]$/', $letraForzada) === 1) {
			$letra = $letraForzada;
		}
		// Factura A eventual: el cliente es el de contado. La condición de IVA del
		// comprobante es responsable inscripto, sin tocar el maestro.
		if ($letra === 'A' && strtoupper((string) ($condicioniva->letra ?? '')) !== 'A') {
			$condicionRiId = (int) \App\Models\Configuracion\Condicioniva::query()
				->where('letra', 'A')
				->orderBy('id')
				->value('id');
			if ($condicionRiId > 0) {
				$clienteGraba->condicioniva_id = $condicionRiId;
			}
		}

		$this->aplicarTipotransaccionSegunClienteMonto(
			$data,
			$cliente,
			(float) $totalComprobante,
			(string) $letra,
			$tipoTransaccion_id
		);

		// Calcula vencimientos
		$cuentacorriente = $this->calculaCondicionVenta($fechaFactura, 
														$totalComprobante, 
														$condicionventa_id);

		// Lee punto de venta
		$puntoventa = $this->puntoventaRepository->find($puntoventa_id);
		// POS Local: si el PV tiene webservice, no puede numerar/solicitar CAE en modo Manual.
		if ($puntoventa && ! empty($data['forzar_modofacturacion'])) {
			$modoForzado = strtoupper(trim((string) $data['forzar_modofacturacion']));
			if (in_array($modoForzado, ['C', 'E', 'A', 'M'], true)) {
				$puntoventa->modofacturacion = $modoForzado;
			}
		}
		$cuentacorriente = $this->aplicarVencimientoVillafrancaSiCorresponde($cuentacorriente, $fechaFactura, $puntoventa);

		if ($puntoventa)
		{
			// Lee empresa
			$empresa = Empresa::find($puntoventa->empresa_id);

			// Lee el tipo de transaccion
			$tipotransaccion = $this->tipotransaccionRepository->find($tipoTransaccion_id);

			// Pide numero de factura
			$codigoTipoTransaccion = $tipotransaccion->codigo;
			$this->nombreTipoTransaccion = $tipotransaccion->nombre;
			$signo = $tipotransaccion->signo == 'S' ? 1. : -1.;

			$tipoAnita = $this->tipoAnitaSegunCodigoAfip($tipotransaccion, $codigoTipoTransaccion);

			$modoClienteFce = $this->hidratarContextoFceCliente($data, $cliente, $totalComprobante);
			$this->facturaelectronicaService->armaTipoTransaccion($letra, $modoClienteFce, $codigoTipoTransaccion,
																	$puntoventa, $totalComprobante, $forzarNcNdFce);
			$tipoAnita = $this->tipoAnitaSegunCodigoAfip($tipotransaccion, $codigoTipoTransaccion);

			$reservaCaeaErr = $this->aplicarReservaNumeracionCaeaEnData($data, $puntoventa, $tipotransaccion, $letra);
			if ($reservaCaeaErr !== null) {
				return $reservaCaeaErr;
			}
			$this->propagarOmitirNumeraAnitaFinEnOpcionesEmision($data);

			$numeroReservadoVillafranca = false;
			if (EntornoEmpresaSupport::esElBierzo() && $this->debeUsarNumeradorVillafrancaPropio()) {
				if ((int) $this->numeroReservadoVillafrancaReparto101 > 0) {
					$numero = (int) $this->numeroReservadoVillafrancaReparto101;
				} else {
					$reservadoVillafranca = $this->reservarNumeroVillafrancaReparto101('FAC', $letra);
					if (is_array($reservadoVillafranca)) {
						return $reservadoVillafranca;
					}
					$numero = (int) $reservadoVillafranca;
					$this->numeroReservadoVillafrancaReparto101 = $numero;
				}
				$numeroReservadoVillafranca = true;
			} else {
			$numeroForzado = (int) ($data['numerocomprobante_forzado'] ?? 0);
			$opcionesEmisionNumeracion = is_array($data['opciones_emision'] ?? null) ? $data['opciones_emision'] : [];
			switch($puntoventa->modofacturacion)
			{
				case 'C':
				case 'E':
					if ($numeroForzado > 0 && ! $this->numeroFiscalYaOcupadoEnErp($puntoventa, (string) $codigoTipoTransaccion, $numeroForzado)) {
						$numero = $numeroForzado - 1;
					} else {
						PedidoFacturacionProfiler::etapa('arca_ultimo_numero_inicio');
						$numero = $this->ultimoNumeroComprobanteArca(
							$empresa->nroinscripcion,
							$codigoTipoTransaccion,
							$puntoventa,
							$opcionesEmisionNumeracion,
						);
						PedidoFacturacionProfiler::etapa('arca_ultimo_numero_fin');
						if (is_array($numero)) {
							return $numero;
						}
					}
					break;
				case 'A':
					if ($numeroForzado > 0) {
						$numero = $numeroForzado - 1;
					} else {
						$numero = VentaNumeracionEmpresaSupport::maxNumerocomprobanteErpDesdeTipotransaccion(
							$puntoventa_id,
							$tipotransaccion->codigo,
							$letra,
							(int) ($puntoventa->empresa_id ?? 0) ?: null,
							$cliente->modoFacturacion ?? null,
							$totalComprobante,
						);
					}
					break;
				case 'M':
					if ($numeroForzado > 0) {
						$numero = $numeroForzado - 1;
					} else {
						$numero = $this->ultimoNumeroBaseModoManual(
							$puntoventa,
							$tipotransaccion,
							$letra,
							$cliente,
							$totalComprobante,
						);
					}
					break;
			}
			}
			$centrocosto_id = null;
			if ($numero != -1)
			{
				// NCP de cobranza: el neto va a la cuenta de Configuración general, no a ventas ni al asiento de la factura.
				$esNcpCobranza = ! empty($data[NotaCreditoPercepcionIibbSupport::FLAG_NCP]);
				if (! $esNcpCobranza) {
					$dataFactura = FacturacionLocalCuentaVentaSupport::aplicarSiCorresponde(
						$dataFactura,
						(int) $empresa->id,
						(int) ($puntoventa->id ?? 0),
					);
				}
				if ($esNcpCobranza) {
					$cuentaNcpId = ParametroSistemaSupport::ncpProntoPagoCuentaIdParaEmpresa((int) $empresa->id);
					if ($cuentaNcpId <= 0) {
						return ['error' => 'Falta la cuenta del neto de la nota de crédito por descuento de cobranza. Cargala en Configuración → Configuración general.'];
					}
					foreach ($dataFactura as $idxNcp => $itemNcp) {
						$dataFactura[$idxNcp]['cuentacontable_id'] = $cuentaNcpId;
					}
					$asientoContable = Self::armaContabilidad($dataFactura, $conceptosTotales, $empresa->id, $totalComprobante);
					$this->assertAsientoIvaPrecioFerli($dataFactura, $conceptosTotales, $asientoContable);
				}
				// NC/ND solo percepción: nunca invertir el asiento completo de la factura.
				elseif (ComprobanteAjustePercepcionSupport::payloadEsAjuste($data)
					&& ($tipotransaccion->esNotaCredito() || $tipotransaccion->esNotaDebito()))
				{
					$asientoContable = $this->asientoContableMostrador(
						$data,
						$dataFactura,
						$conceptosTotales,
						(int) $empresa->id,
						(float) $totalComprobante
					);
					$this->assertAsientoIvaPrecioFerli($dataFactura, $conceptosTotales, $asientoContable);
				}
				// NC con factura. Anulación completa: el asiento de la factura al revés.
				// Parcial de local: mismas cuentas del haber de la factura, contrapartida L-notas de crédito.
				elseif (($tipotransaccion->esNotaCredito() || $esReversionNd) && isset($factura))
				{
					$factura->loadMissing(['asientos.asiento_movimientos']);
					$asientoFactura = $factura->asientos;
					$asientoContable = [];
					if ($asientoFactura) {
						// Cada pierna trae su centro de costo. No usar el de la última
						// línea: suele ser la cuenta del cliente, que no maneja CC.
						$asientoContable = $this->asientoInvertidoDesdeFactura(
							$asientoFactura,
							(float) $totalComprobante,
							(int) $empresa->id
						);
					}
					$esLocal = is_array($data['opciones_emision'] ?? null)
						&& ! empty($data['opciones_emision']['origen_facturacion_local']);
					if ($asientoContable === [] && $esLocal) {
						$cuentaNcLocalId = FacturacionLocalCuentaVentaSupport::cuentaNotasCreditoId((int) $empresa->id);
						if ($cuentaNcLocalId <= 0) {
							return ['error' => 'Falta la cuenta de L-notas de crédito en Cuentas automáticas (Facturación local).'];
						}
						if ($asientoFactura) {
							$factura->loadMissing('venta_impuestos');
							$asientoContable = FacturacionLocalNotaCreditoAsientoSupport::parcialDesdeFactura(
								$asientoFactura->asiento_movimientos ?? [],
								(float) $totalComprobante,
								(int) $empresa->id,
								$cuentaNcLocalId,
								$conceptosTotales,
								$factura->venta_impuestos ?? [],
							);
						}
						$data['opciones_emision']['asiento_medios_pago'] = [];
						$data['opciones_emision'][FacturacionLocalCuentaVentaSupport::FLAG_CONTRAPARTIDA_CUENTA] = $cuentaNcLocalId;
					}
					if ($asientoContable === []) {
						$asientoContable = $this->asientoContableMostrador(
							$data,
							$dataFactura,
							$conceptosTotales,
							(int) $empresa->id,
							(float) $totalComprobante
						);
						$this->assertAsientoIvaPrecioFerli($dataFactura, $conceptosTotales, $asientoContable);
					}
				}
				else {
					$asientoContable = $this->asientoContableMostrador(
						$data,
						$dataFactura,
						$conceptosTotales,
						(int) $empresa->id,
						(float) $totalComprobante
					);
					$this->assertAsientoIvaPrecioFerli($dataFactura, $conceptosTotales, $asientoContable);
				}

				if (empty($numeroReservadoVillafranca)) {
					$numero++;
					if (EntornoEmpresaSupport::esElBierzo() && $this->flDivide && ! $this->flGrabaComprobanteDividido) {
						$this->numeroComprobanteDivision = (int) $numero;
					}
					if (EntornoEmpresaSupport::esElBierzo()
						&& $this->flGrabaComprobanteDividido
						&& (int) $this->numeroComprobanteDivision > 0
						&& ! $this->debeUsarNumeradorVillafrancaPropio()
					) {
						$numero = (int) $this->numeroComprobanteDivision;
					}
				}

				// Arma detalle
				$detalleContable = $tipoAnita." ".$letra." ".$puntoventa->codigo." ".$numero;
				$detalleContableOverride = trim((string) (
					is_array($data['opciones_emision'] ?? null)
						? ($data['opciones_emision']['detalle_contable'] ?? '')
						: ''
				));
				if ($detalleContableOverride !== '') {
					// Mayor Anita / asiento: texto estándar (ej. Rech.#nro int.banco).
					$detalleContable = mb_strlen($detalleContableOverride) > 60
						? mb_substr($detalleContableOverride, 0, 60)
						: $detalleContableOverride;
				}

				// Procesa Factura electronica (o NC Villafranca: Anita usa el mismo payload).
				// La NDR de cheque rechazado sale de un PV manual y igual arma el
				// payload fiscal para poder grabar venta y climov en Anita.
				$forzarSincronizacionAnita = is_array($data['opciones_emision'] ?? null)
					&& ! empty($data['opciones_emision']['forzar_sincronizacion_anita']);
				if ($puntoventa->modofacturacion != 'M' || $this->flGrabaComprobanteDividido || $forzarSincronizacionAnita)
				{
					// Arma tributos
					$tributos = [];
					$totalTributo = 0;
					$this->facturaelectronicaService->armaTributo($conceptosTotales, $tributos, $totalTributo);

					// Arma impuestos
					$impuestos = [];
					$this->facturaelectronicaService->armaImpuesto($conceptosTotales, $impuestos);

					// NC mostrador: [] = sin asociación → período ARCA; lista = CbteAsoc.
					// null = otros flujos (usar factura origen si hay).
					if (is_array($comprobantesAsociadosMostrador)) {
						$comprobantesAsociados = $comprobantesAsociadosMostrador === []
							? []
							: ArcaFceNcMostradorSupport::asociadosParaArca(
								$comprobantesAsociadosMostrador,
								(int) $codigoTipoTransaccion,
								$empresa,
								$factura
							);
					} else {
						$comprobantesAsociados = $this->armaComprobantesAsociadosDesdeFactura(
							$factura,
							$empresa,
							(int) $codigoTipoTransaccion
						);
					}

					[$fechaAsignacionDesdeYmd, $fechaAsignacionHastaYmd] = $this->resolverFechasAsignacionPeriodoAsoc(
						$data,
						$fechaFactura,
					);
					
					// Lee moneda
					$moneda = Moneda::find($moneda_id);
					$codigoMoneda = 'PES';
					if ($moneda) {
						$codigoMoneda = $moneda->abreviatura ?: 'PES';
					}

					$arcaTipodoc = $cliente->tipodocumentos?->codigoexterno ?? 99;
					$arcaNumerodoc = $cliente->numerodocumento;
					$arcaNombre = $cliente->nombre;
					$arcaDomicilio = $cliente->domicilio;
					if (! empty($data['arca_receptor']) && is_array($data['arca_receptor'])) {
						$ar = $data['arca_receptor'];
						if (isset($ar['tipodoc'])) {
							$arcaTipodoc = $ar['tipodoc'];
						}
						if (isset($ar['numerodocumento'])) {
							$arcaNumerodoc = $ar['numerodocumento'];
						}
						if (isset($ar['nombre'])) {
							$arcaNombre = $ar['nombre'];
						}
						if (array_key_exists('domicilio', $ar)) {
							$arcaDomicilio = $ar['domicilio'];
						}
					}

					$dataCAE = [
							'codigoempresa' => $empresa->codigo,
							'tipodoc' => $arcaTipodoc,
							'numerodocumento' => $arcaNumerodoc,
							'condicioniva_id' => $clienteGraba->condicioniva_id,
							'numerocomprobante' => $numero,
							'fechacomprobante' => date('Ymd', strtotime($fechaFactura)),
							'total' => $totalComprobante,
							'nogravado' => $this->impuestoService->buscaValor($conceptosTotales, 'concepto', 'No Gravado', 'importe'),
							'gravado' => \App\Support\Ventas\Gastronomia\GastronomiaAnitaVenGravadoSupport::gravadoDesdeConceptosTotales($conceptosTotales, abs((float) $totalComprobante)),
							'exento' => $this->impuestoService->buscaValor($conceptosTotales, 'concepto', 'Exento', 'importe'),
							'iva' => $this->impuestoService->buscaValor($conceptosTotales, 'concepto', 'Iva ', 'importe'),
							'logistica' => $this->impuestoService->buscaValor($conceptosTotales, 'concepto', 'Total Logistica', 'importe'),
							'tributo' => $totalTributo,
							'fechavencimiento' => date('Ymd', strtotime($cuentacorriente[0]['fechavencimiento'])),
							'moneda' => $codigoMoneda,
							'cotizacion' => ($codigoMoneda == 'PES' ? 1. : $cotizacion),
							'tributos' => $tributos,
							'impuestos' => $impuestos,
							'comprobantesasociados' => $comprobantesAsociados,
							'fechaasignaciondesde' => $fechaAsignacionDesdeYmd,
							'fechaasignacionhasta' => $fechaAsignacionHastaYmd,
							'pais' => $cliente->paises?->codigo_afip
								?? $cliente->paises?->codigo
								?? '',
							'nombrecliente' => $arcaNombre,
							'domicilio' => $arcaDomicilio,
							'formapago' => $cliente->condicionventas->nombre ?? 'CONTADO',
							'formapagoexportacion' => $this->formaPagoExportacion,
							'incoterms' => $this->abreviaturaIncoterm,
							'nroinscripcion' => $cliente->numerodocumento ?? $cliente->nroinscripcion ?? null,
							'numeroordenventa' => '',
							'items' => $dataFactura
					];
					if ($errorIncoterm = $this->errorIncotermsWsfexSiCorresponde($puntoventa, $tipotransaccion)) {
						Log::warning('facturacion.export.incoterm_faltante', [
							'origen' => 'mostrador',
							'incoterm_id' => $this->incoterm_id,
							'abreviatura' => $this->abreviaturaIncoterm,
							'puntoventa' => $puntoventa->codigo ?? null,
							'tipo' => $tipotransaccion->abreviatura ?? null,
						]);

						return $errorIncoterm;
					}
					// NCE/NDE: opcional 22 (obs. 329) y sin período (obs. 159).
					if (ArcaFceNcMostradorSupport::esTipoNcNdFce((int) $codigoTipoTransaccion)) {
						if ($fceAnulacionSn === null) {
							$fceAnulacionSn = ArcaFceNcMostradorSupport::normalizarAnulacion($data['fce_anulacion'] ?? null);
						}
						if ($fceAnulacionSn === null) {
							return ['error' => 'Indique anulación S/N (opcional ARCA 22).'];
						}
						$dataCAE['opcionales'] = [
							ArcaFceDatosAdicionalesSupport::opcionalAnulacion($fceAnulacionSn),
						];
						$dataCAE['fechaasignaciondesde'] = null;
						$dataCAE['fechaasignacionhasta'] = null;
					} elseif ($fceAnulacionSn !== null) {
						$dataCAE['opcionales'] = [
							ArcaFceDatosAdicionalesSupport::opcionalAnulacion($fceAnulacionSn),
						];
					}
				} else {
					// Modo manual: no hay payload ARCA. Sin esto $dataCAE queda indefinida al grabar.
					$dataCAE = [];
				}
				$opcionesEmision = $data['opciones_emision'] ?? [];
				if (! is_array($opcionesEmision)) {
					$opcionesEmision = [];
				}
				if ($fceAnulacionSn !== null) {
					$opcionesEmision['fce_anulacion'] = $fceAnulacionSn;
				}
				// POS gastronomía / estacionamiento / canje: no resolver depósito ni reparto.
				// Facturación local sí trae el depósito del local en el payload: hay que conservarlo.
				if (! $this->esEmisionPos($data, $opcionesEmision)) {
					if (empty($opcionesEmision['deposito_id'])) {
						$opcionesEmision['deposito_id'] = $this->depositoIdDesdePayload($data, $clienteGraba);
					}
					if (empty($opcionesEmision['transporte_id'])) {
						$opcionesEmision['transporte_id'] = TransporteDepositoSupport::transporteIdDesdeFactura($data, $clienteGraba);
					}
					$opcionesEmision['cantidadbulto'] = $this->normalizarCantidadBulto($data['cantidadbulto'] ?? 0);
					// Remito solo en el mostrador admin. Tiendanube / MeLi no eligen PV de remito.
					if (empty($opcionesEmision['origen_tiendanube'])
						&& empty($opcionesEmision['origen_mercadolibre'])) {
						$opcionesEmision['puntoventaremito_id'] = (int) ($data['puntoventaremito_id'] ?? 0);
					}
				} elseif (! empty($opcionesEmision['origen_facturacion_local']) && empty($opcionesEmision['deposito_id'])) {
					$depositoLocal = (int) ($data['deposito_id'] ?? 0);
					if ($depositoLocal > 0) {
						$opcionesEmision['deposito_id'] = $depositoLocal;
					}
				}
				$motivoFabrica = NotaCreditoMotivoFabricaSupport::aplicarAOpciones(
					$data,
					$opcionesEmision,
					$tipotransaccion->esNotaCredito()
				);
				if (! empty($motivoFabrica['error'])) {
					return ['error' => $motivoFabrica['error']];
				}
				$opcionesEmision = $motivoFabrica['opciones'];
				$graba = Self::grabaFacturaERP($empresa, $codigoTipoTransaccion, $tipotransaccion, $fechaFactura,  
									$clienteGraba, $totalComprobante, $moneda_id, $cotizacion, $leyenda,  
									$letra, $puntoventa, $numero, $ordenventa_id, $conceptosTotales, $cuentacorriente,
									$dataFactura, $asientoContable, $detalleContable, $signo, $centrocosto_id, $codigoCentrocosto,
									$dataCAE, $venta_id, $referenciaFactura, $actividad_arca_id, $opcionesEmision);
			}
			else
				$graba = ['error' => 'No pudo numerar comprobate'];
		}
		else
			$graba = ['error' => 'No pudo leer punto de venta'];

		return $this->anexarUrlImpresionSesion($graba, $data);
	}

	// Factura por item de OT

	public function generaFacturaPorItemOt(array $data)
	{
		if ($error = PuntoventaRemitoSupport::errorSiNoHabilitado($data['puntoventaremito_id'] ?? null)) {
			return ['error' => $error];
		}

		$this->prepararSesionFacturaOt($data);

		// Recibe datos para facturar
		if (! isset($data['pedido_combinacion_id']) || ! is_array($data['pedido_combinacion_id']) || $data['pedido_combinacion_id'] === []) {
			return ['error' => 'Seleccione al menos una línea de pedido para facturar.'];
		}
		$pedidos_combinacion_id = $data['pedido_combinacion_id'];
		$ordenestrabajo_id = $data['ordentrabajo_id'];

		$puntoventa_id = $data['puntoventa_id'];
		$tipoTransaccion_id = $data['tipotransaccion_id'];
		$fechaFactura = $data['fechafactura'];
		$leyenda = $data['leyendafactura'];

		$actividad_arca_id = null;
		if (isset($data['actividad_arca_id']))
			$actividad_arca_id = $data['actividad_arca_id'];

		$deposito = $this->depositoIdDesdePayload($data);

		$this->descuentoPie = $data['descuentopie'];
		$this->descuentoLinea = $data['descuentolinea'];
		$this->descuentoImportePie = $data['descuentoimportepie'];
		$this->cantidadBulto = $this->normalizarCantidadBulto($data['cantidadbulto'] ?? 0);
		$this->puntoventaremito_id = $data['puntoventaremito_id'];
		$this->asignarDatosExportacionDesdeRequest($data);

		// Lee los items a facturar. Un solo cliente para toda la sesión.
		$dataFactura = [];
		$totPares = 0;
		$cliente = null;
		for ($offOt = 0; $offOt < count($ordenestrabajo_id); $offOt++)
		{
			$ordentrabajo_id = $ordenestrabajo_id[$offOt];
			$pedido_combinacion_id = $pedidos_combinacion_id[$offOt];
		
			// Lee ot
			$ot = $this->ordentrabajoQuery->leeOrdenTrabajo($ordentrabajo_id);

			// OCT duplicados (mismo PCT) — p.ej. import L8 con otro id — no deben sumar 2×.
			$pctYaContados = [];

			$countItem = 0;
			foreach ($ot->ordentrabajo_combinacion_talles as $item)
			{
				// OCT con PCT inexistente o huérfano (p.ej. import L8 con ids colisionados).
				if (! $item->pedido_combinacion_talles || ! $item->pedido_combinacion_talles->pedidos_combinacion) {
					continue;
				}

				// Selecciona items a facturar
				if ($pedido_combinacion_id == $item->pedido_combinacion_talles->pedidos_combinacion->id)
				{
					$pctId = (int) ($item->pedido_combinacion_talles->id ?? 0);
					if ($pctId > 0) {
						if (isset($pctYaContados[$pctId])) {
							continue;
						}
						$pctYaContados[$pctId] = true;
					}

					if ($countItem == 0)
					{
						$countItem++;

						// Trea el articulo
						$articulo = $this->articuloQuery->traeArticuloPorId($item->pedido_combinacion_talles->pedido_combinaciones->articulo_id);

						if (!$articulo)
							return ['error' => 'Artículo inexistente'];

						$combinacion_id = $item->pedido_combinacion_talles->pedido_combinaciones->combinacion_id;
						$moneda_id = $item->pedido_combinacion_talles->pedido_combinaciones->moneda_id;
						$this->mventa_id = $articulo->mventa_id;
						
						// Trae la combinacion
						$combinacion = Combinacion::find($combinacion_id);
						// Trae la categoria
						$categoria = Categoria::find($articulo->categoria_id);
						$codigoCategoria = '';
						if ($categoria)
							$codigoCategoria = $categoria->codigo;

						if ($cliente === null) {
							$cliente = $this->resolverClienteFacturaSesion($data, $item->cliente_id);
							if (is_array($cliente)) {
								return $cliente;
							}
						}

						$this->cuentacontable_id = $cliente->cuentacontable_id;
						$this->codigoCuentaContable = $cliente->cuentascontables?->codigo ?? '';

						// Saca letra del comprobante
						$condicioniva = $this->condicionivaRepository->find($cliente->condicioniva_id);
						$letra = 'Z';
						if ($condicioniva)
							$letra = $condicioniva->letra;

						// Trae el pedido
						$pedido_query = $this->leePedidoFacturaOt($item->pedido_combinacion_talles->pedidos_combinacion->pedido_id);

						if (!$pedido_query)
							return ['error' => 'Pedido inexistente'];
						else	
							$pedido = $pedido_query[0];

						$errorEntrega = $this->aplicarLugarEntregaFacturaOt($cliente, $pedido, true, $data);
						if ($errorEntrega) {
							return $errorEntrega;
						}
						// Trae el lote
						$lotestock_id = $item->ordentrabajo_stock_id;

						// Trae el id del lote de importacion
						$loteimportacion_id = $this->articulo_movimientoService->buscaLoteImportacion($lotestock_id);

						$this->numeroDespacho = '';
						if ($loteimportacion_id > 0 && $loteimportacion_id != null)
						{
							$lote = $this->loteRepository->find($loteimportacion_id);

							if ($lote)
								$this->numeroDespacho = $lote->numerodespacho;
						}
					}

					// lee el talle 
					$talle = Talle::find($item->pedido_combinacion_talles->talle_id);

					if ($talle)
					{
						$precio = $this->asignaPrecioLineaItemOt($articulo, $combinacion_id, $talle, $fechaFactura);
						$precio = PedidoPickingFerliSupport::preferirPrecioTallePedido(
							$precio,
							$item->pedido_combinacion_talles->precio ?? 0
						);

						if ($precio[0]['precio'] == 0)
						{
							$msg = "Articulo ".$articulo->sku.' '.$articulo->descripcion.' Linea '.$articulo->linea_id
									.' Talle '.$talle->nombre.' NO TIENE PRECIO';
							return ['error' => $msg];
						}
						if ($this->descuentoLinea != 0)
							$precioUnitario = $precio[0]['precio'] * (1. - ($this->descuentoLinea / 100.));
						else
							$precioUnitario = $precio[0]['precio'];

						for ($i = 0, $flEncontro = false; $i < count($dataFactura); $i++)
						{
							if ($dataFactura[$i]['precio'] == $precioUnitario &&
								$dataFactura[$i]['sku'] == $articulo->sku &&
								$dataFactura[$i]['combinacion_id'] == $combinacion_id)
							{
								$flEncontro = true;
								break;
							}
						}
						if (!$flEncontro)
						{
							$dataFactura[] = ["cantidad" => $item->pedido_combinacion_talles->cantidad,
								"precio" => $precioUnitario,
								"descuento" => $this->descuentoLinea,
								"descuentointegrado" => '',
								"descuentofinal" => $this->descuentoPie,
								"descuentointegradofinal" => '',
								"incluyeimpuesto" => $precio[0]['incluyeimpuesto'],
								"impuesto_id" => $articulo->impuesto_id,
								"articulo_id" => $articulo->id,
								"sku" => $articulo->sku,
								"descripcion" => $articulo->descripcion,
								"codigounidadmedida" => $articulo->unidadesdemedidas->codigo ?? 1,
								'categoria' => $codigoCategoria,
								"combinacion_id" => $combinacion_id,
								'codigocombinacion' => $combinacion->codigo,
								'modulo_id' => $item->pedido_combinacion_talles->pedidos_combinacion->modulo_id,
								'moneda_id' => $item->pedido_combinacion_talles->pedidos_combinacion->moneda_id,
								'listaprecio_id' => $item->pedido_combinacion_talles->pedidos_combinacion->listaprecio_id,
								'despacho' => $this->numeroDespacho,
								'loteimportacion_id' => $loteimportacion_id,
								'ordentrabajo_id' => $ordentrabajo_id,
								'pedido_combinacion_id' => $pedido_combinacion_id,
								'cuentacontable_id' => $articulo->cuentacontableventa_id,
							];
												
							for ($i = 0, $flEncontro = false; $i < count($dataFactura); $i++)
							{
								if ($dataFactura[$i]['precio'] == $precioUnitario &&
									$dataFactura[$i]['sku'] == $articulo->sku &&
									$dataFactura[$i]['combinacion_id'] == $combinacion_id)
								{
									$flEncontro = true;
									break;
								}
							}
							if ($flEncontro)
							{
								$dataFactura[$i]['medidas'][] = [
										'id' => $item->pedido_combinacion_talles->id,
										'talle' => $talle->id,
										'medida' => $talle->nombre,
										'cantidad' => $item->pedido_combinacion_talles->cantidad,
										'precio' => $precioUnitario,
										'pedido' => $pedido['codigo'],
										'descuento' => $this->descuentoLinea,
										'pedido_combinacion_id' => $pedido_combinacion_id,
										'ordentrabajo_id' => $ordentrabajo_id,
								];
							}
						}
						else
						{
							$dataFactura[$i]['cantidad'] += $item->pedido_combinacion_talles->cantidad;

							$dataFactura[$i]['medidas'][] = [
											'id' => $item->pedido_combinacion_talles->id,
											'talle' => $talle->id,
											'medida' => $talle->nombre,
											'cantidad' => $item->pedido_combinacion_talles->cantidad,
											'precio' => $precioUnitario,
											'pedido' => $pedido['codigo'],
											'descuento' => $this->descuentoLinea,
											'pedido_combinacion_id' => $pedido_combinacion_id,
											'ordentrabajo_id' => $ordentrabajo_id,
									];
						}
						
						$totPares += $item->pedido_combinacion_talles->cantidad;
					}
				}
			}
		}
		$this->sincronizarLugarEntregaFacturaOt($pedido);

		$hookConsumoOt = null;
		if (PedidoPickingFerliSupport::habilitado()) {
			$hookConsumoOt = function ($vta) use ($pedidos_combinacion_id, $ordenestrabajo_id, $fechaFactura, $deposito) {
				PedidoPickingFerliSupport::grabarConsumoStockOtAlFacturar(
					array_values(array_map('intval', (array) $pedidos_combinacion_id)),
					array_values(array_map('intval', (array) $ordenestrabajo_id)),
					(string) $fechaFactura,
					(int) $vta->id,
					(int) $deposito
				);
			};
		}

		return ElBierzoFacturacionCaeaSaltoSupport::sinErrorTecnico($this->emitirFacturaOtDesdeDataFactura(
			$data,
			$dataFactura,
			$cliente,
			$pedido,
			$moneda_id,
			$fechaFactura,
			$leyenda,
			$actividad_arca_id,
			$deposito,
			$puntoventa_id,
			$tipoTransaccion_id,
			$pedidos_combinacion_id,
			$ordenestrabajo_id,
			$hookConsumoOt
		));
	}

	/**
	 * Emite factura desde $dataFactura ya armado (OT o picking).
	 * Hook $despuesGrabarVenta corre dentro de la transacción tras marcar OT.
	 *
	 * @param  callable|null  $despuesGrabarVenta  fn($vta, array $dataFactura): void
	 */
	protected function emitirFacturaOtDesdeDataFactura(
		array $data,
		array $dataFactura,
		$cliente,
		$pedido,
		$moneda_id,
		$fechaFactura,
		$leyenda,
		$actividad_arca_id,
		$deposito,
		$puntoventa_id,
		$tipoTransaccion_id,
		array $pedidos_combinacion_id,
		array $ordenestrabajo_id,
		?callable $despuesGrabarVenta = null
	)
	{
		$provinciaPercepcion = $this->provinciaPercepcionDesdePedido($cliente, $pedido);

		$condicioniva = $this->condicionivaRepository->find($cliente->condicioniva_id);
		$letra = 'Z';
		if ($condicioniva) {
			$letra = $condicioniva->letra;
		}

		// Lee punto de venta (empresa jurídica = sucursal elegida)
		$puntoventa = $this->puntoventaRepository->find($puntoventa_id);

		// Arma datos del cliente
		$datosCliente = [ "condicioniva_id" => $cliente->condicioniva_id,
						  "numerodocumento" => $cliente->numerodocumento,
						  "retieneiva" => $cliente->retieneiva,
						  "condicioniibb_id" => $cliente->condicioniibb_id,
						  "provincia" => $provinciaPercepcion,
						  "descuentoimportepie" => $this->descuentoImportePie,
						  "id" => $cliente->id,
						  "empresa_id" => $puntoventa->empresa_id ?? null,
						];

		// Calcula impuestos
		$conceptosTotales = $this->impuestoService->calculaImpuestoVenta($dataFactura, $datosCliente, $fechaFactura);

		// Arma total de comprobante
		$totalComprobante = $this->impuestoService->buscaValor($conceptosTotales, 'concepto', 'Total', 'importe');

		// Calcula vencimientos
		$cuentacorriente = $this->calculaCondicionVenta($fechaFactura, 
														$totalComprobante, 
														$pedido->condicionventa_id);
		$cuentacorriente = $this->aplicarVencimientosFacturaOt($cuentacorriente, $fechaFactura, $puntoventa);
		// Lee punto de venta del remito (solo obligatorio si el tipo emite remito y el PV no es manual)
		$puntoventaremito = null;
		if ($this->puntoventaremito_id >= 1) {
			$puntoventaremito = $this->puntoventaRepository->find($this->puntoventaremito_id);
		}

		if (! $puntoventa) {
			return ['error' => 'Debe elegir un punto de venta válido.'];
		}

		$tipotransaccion = $this->tipotransaccionRepository->find($tipoTransaccion_id);
		if (! $tipotransaccion) {
			return ['error' => 'Tipo de transacción inexistente'];
		}

		if ($errorCircuito = $this->errorCircuitoAfipFacturacion(
			$data,
			$cliente,
			$tipotransaccion,
			(string) ($pedido->codigo ?? '')
		)) {
			return $errorCircuito;
		}

		// Preferencia/producción puede haber corregido el PV (ej. Remitos R → 00010).
		if ((int) ($data['puntoventa_id'] ?? 0) !== (int) ($puntoventa->id ?? 0)) {
			$puntoventa = $this->puntoventaRepository->find($data['puntoventa_id'] ?? 0);
			if (! $puntoventa) {
				return ['error' => 'Debe elegir un punto de venta válido.'];
			}
			$puntoventa_id = (int) $puntoventa->id;
		}

		if ($errorIncoterm = $this->errorIncotermsWsfexSiCorresponde($puntoventa, $tipotransaccion)) {
			return $errorIncoterm;
		}

		$requierePvRemito = (string) ($puntoventa->modofacturacion ?? '') !== 'M'
			&& $this->tipoEmiteRemito($tipotransaccion);
		if ($requierePvRemito && ! $puntoventaremito) {
			return ['error' => 'Debe elegir el punto de venta de remito para este punto de venta (CAEA/electrónico).'];
		}

		// Lee empresa
		$empresa = Empresa::find($puntoventa->empresa_id);

		// Pide numero de factura
		$codigoTipoTransaccion = $tipotransaccion->codigo;
		$this->nombreTipoTransaccion = $tipotransaccion->nombre;
		$signo = $tipotransaccion->signo == 'S' ? 1. : -1.;
		$emiteRemito = $this->tipoEmiteRemito($tipotransaccion);
		$numeraFerliRinErp = FerliRinNumeracionSupport::aplica($tipotransaccion);
		// Numera factura con web service si es factura electronica
		// Ferli RIN: siempre ERP (sistema_numerador), sin ARCA.
		if (! $numeraFerliRinErp && $puntoventa->modofacturacion != 'M')
		{
			$modoClienteFce = $this->hidratarContextoFceCliente($data, $cliente, $totalComprobante);
			$this->facturaelectronicaService->armaTipoTransaccion($letra, $modoClienteFce, $codigoTipoTransaccion,
																	$puntoventa, $totalComprobante);

			$numero = $this->ultimoNumeroComprobanteArca(
				$empresa->nroinscripcion,
				$codigoTipoTransaccion,
				$puntoventa,
			);

			if (is_array($numero)) {
				return $numero;
			}

			//$numero = 74405;
		}
		else // Numera manualmente / Ferli RIN ERP
		{
			$numero = $this->ultimoNumeroBaseModoManual(
				$puntoventa,
				$tipotransaccion,
				$letra,
				$cliente,
				$totalComprobante,
			);
		}

		if ($numero == -1) {
			return ['error' => 'No se pudo obtener el número de comprobante para el punto de venta.'];
		}

		$numero++;

		// Remito solo con FAC/FCE
		if ($emiteRemito && $puntoventaremito && ! $numeraFerliRinErp && $puntoventa->modofacturacion != 'M')
			$numeroremito = $this->ventaRepository->traeUltimoNumeroRemito('REM','R',$puntoventaremito->codigo);
		else	
			$numeroremito = 0;

				// Ferli: remito con el mismo número que la factura (política L8).
				$numeroremito = $this->aplicarPoliticaNumeroRemitoFerli($emiteRemito, $numero, $numeroremito);

				//$numeroremito = 74406;

				// Procesa Factura electronica
				if (! $numeraFerliRinErp && $puntoventa->modofacturacion != 'M')
				{
					// Arma tributos
					$tributos = [];
					$this->facturaelectronicaService->armaTributo($conceptosTotales, $tributos, $totalTributo);

					// Arma impuestos
					$impuestos = [];
					$this->facturaelectronicaService->armaImpuesto($conceptosTotales, $impuestos);

					// Arma comprobantes asociados
					$comprobantesAsociados = [];

					[$fechaAsignacionDesdeYmd, $fechaAsignacionHastaYmd] = $this->resolverFechasAsignacionPeriodoAsoc(
						$data,
						$fechaFactura,
					);
					
					// Lee moneda
					$codigoMoneda = 'PES';
					$moneda = Moneda::find($moneda_id);
					if ($moneda)
					{
						$codigoMoneda = $moneda->codigo;

						if ($this->incoterm_id >= 1)
							$this->monedaExportacion = $moneda->nombre;
					}

					$cotizacion = 1.;
					if ($codigoMoneda !== 'PES') {
						$cot = $this->cotizacionService->leeCotizacionDiaria($fechaFactura, $moneda_id);
						$cotizacion = (float) ($cot['cotizacionventa'] ?? 0);
						if ($cotizacion <= 0) {
							$cotizacion = 1.;
						}
					}

					$dataCAE = [
							'codigoempresa' => $empresa->codigo,
							'tipodoc' => $cliente->tipodocumentos?->codigoexterno ?? 80,
							'numerodocumento' => $cliente->numerodocumento,
							'nroinscripcion' => $cliente->numerodocumento ?? $cliente->nroinscripcion ?? null,
							'condicioniva_id' => $cliente->condicioniva_id,
							'numerocomprobante' => $numero,
							'fechacomprobante' => date('Ymd', strtotime($fechaFactura)),
							'total' => $totalComprobante,
							'nogravado' => $this->impuestoService->buscaValor($conceptosTotales, 'concepto', 'No Gravado', 'importe'),
							'gravado' => \App\Support\Ventas\Gastronomia\GastronomiaAnitaVenGravadoSupport::gravadoDesdeConceptosTotales($conceptosTotales, abs((float) $totalComprobante)),
							'exento' => $this->impuestoService->buscaValor($conceptosTotales, 'concepto', 'Exento', 'importe'),
							'iva' => $this->impuestoService->buscaValor($conceptosTotales, 'concepto', 'Iva ', 'importe'),
							'logistica' => $this->impuestoService->buscaValor($conceptosTotales, 'concepto', 'Total Logistica', 'importe'),
							'tributo' => $totalTributo,
							'fechavencimiento' => date('Ymd', strtotime($cuentacorriente[0]['fechavencimiento'])),
							'moneda' => $codigoMoneda,
							'cotizacion' => ($codigoMoneda === 'PES' ? 1. : $cotizacion),
							'tributos' => $tributos,
							'impuestos' => $impuestos,
							'comprobantesasociados' => $comprobantesAsociados,
							'fechaasignaciondesde' => $fechaAsignacionDesdeYmd,
							'fechaasignacionhasta' => $fechaAsignacionHastaYmd,
							'pais' => $cliente->paises?->codigo_afip
								?? $cliente->paises?->codigo
								?? '',
							'nombrecliente' => $cliente->nombre,
							'domicilio' => $cliente->domicilio,
							'formapago' => $cliente->condicionventas?->nombre ?? '',
							'formapagoexportacion' => $this->formaPagoExportacion,
							'incoterms' => $this->abreviaturaIncoterm,
							'items' => $dataFactura
					];

					if ($errorIncoterm = $this->errorIncotermsWsfexSiCorresponde($puntoventa, $tipotransaccion)) {
						Log::warning('facturacion.export.incoterm_faltante', [
							'incoterm_id' => $this->incoterm_id,
							'abreviatura' => $this->abreviaturaIncoterm,
							'puntoventa' => $puntoventa->codigo ?? null,
							'tipo' => $tipotransaccion->abreviatura ?? null,
						]);

						return $errorIncoterm;
					}
				}
				else {
					$cotizacion = 1.;
					$impuestos = [];
					$dataCAE = [];
				}

				// Marca / mventa para clicomi Anita (Ferli) antes de CAE/TX.
				$this->asegurarMventaIdParaAnitaOt($dataFactura, $pedido);

				// AlicIVA debe resolverse antes de pedir CAE (AFIP [10019]).
				if (! $numeraFerliRinErp && $puntoventa->modofacturacion != 'M') {
					$this->assertImpuestosAlicIvaParaArca($impuestos);
				}

				$centrocosto_id = null;
				$tipoAnita = $this->tipoAnitaSegunCodigoAfip($tipotransaccion, $codigoTipoTransaccion);
				$asientoContable = Self::armaContabilidad($dataFactura, $conceptosTotales, $empresa->id, $totalComprobante);
				$this->assertAsientoIvaPrecioFerli($dataFactura, $conceptosTotales, $asientoContable);
				$detalleContable = $tipoAnita.' '.$letra.' '.$puntoventa->codigo.' '.$numero;

				// Graba la factura
				DB::beginTransaction();
				$vta = null;
				$venta = [];
				try 
				{
					$tipoAnita = $this->tipoAnitaSegunCodigoAfip($tipotransaccion, $codigoTipoTransaccion);

					// 0 no es NULL: MySQL rechaza FK fk_venta_transporte (no hay transporte.id=0).
					$transporteIdOt = (int) ($this->transporteIdFacturaOt($data, $pedido) ?? 0);
					if ($transporteIdOt <= 0) {
						$transporteIdOt = (int) ($cliente->transporte_id ?? 0);
					}

					$venta = ['fecha' => $fechaFactura,
						'fechajornada' => $fechaFactura,
						'empresa_id' => $puntoventa->empresa_id,
						'tipotransaccion_id' => $tipoTransaccion_id,
						'puntoventa_id' => $puntoventa->id,
						'numerocomprobante' => $numero,
						'actividad_arca_id' => $actividad_arca_id,
						'cliente_id' => $cliente->id,
						'condicionventa_id' => $pedido->condicionventa_id,
						'vendedor_id' => $pedido->vendedor_id,
						'transporte_id' => $transporteIdOt > 0 ? $transporteIdOt : null,
						'total' => $totalComprobante * $signo,
						'moneda_id' => $moneda_id,
						'cotizacion' => $cotizacion,
						'estado' => ' ',
						'usuario_id' => Auth::id(),
						'leyenda' => $leyenda,
						'descuento' => $this->descuentoPie,
						'descuentointegrado' => ' ',
						'lugarentrega' => $pedido->lugarentrega,
						'cliente_entrega_id' => $pedido->cliente_entrega_id,
						'codigo' => $tipoAnita.' '.$letra.'-'.
										str_pad(FerliRinNumeracionSupport::sucursalParaCodigo($tipotransaccion, (string) ($puntoventa->codigo ?? '')), config('facturacion.DIGITOS_SUCURSAL'), "0", STR_PAD_LEFT).'-'.
										str_pad($numero, config('facturacion.DIGITOS_COMPROBANTE'), "0", STR_PAD_LEFT),
						'nombre' => $cliente->nombre,
						'domicilio' => $cliente->domicilio,
						'localidad_id' => $cliente->localidad_id,
						'provincia_id' => $provinciaPercepcion,
						'pais_id' => $cliente->pais_id,
						'codigopostal' => $cliente->codigopostal,
						'email' => $cliente->email,
						'telefono' => $cliente->telefono,
						'numerodocumento' => $cliente->numerodocumento,
						'condicioniva_id' => $cliente->condicioniva_id,
						'puntoventaremito_id' => $emiteRemito ? $this->puntoventaremito_id : null,
            			'numeroremito' => $emiteRemito ? $numeroremito : 0,
						'cantidadbulto' => $this->cantidadBulto
					];	

					// Graba venta
					$vta = $this->ventaRepository->create($venta);

					// Graba venta de exportacion si existen parametros
					if ($this->formapago_id >= 1)
					{
						$ventaExportacion = [
							'venta_id' => $vta->id,
							'incoterm_id' => $this->incoterm_id,
							'formapago_id' => $this->formapago_id,
							'mercaderia' => $this->mercaderiaExportacion,  
							'leyendaexportacion' => $this->leyendaExportacion,
							'peso_neto' => $this->pesoNetoExportacion > 0 ? $this->pesoNetoExportacion : null,
						];

						$vtaExportacion = $this->venta_exportacionRepository->create($ventaExportacion);
					}

					// Graba impuestos
					foreach($conceptosTotales as $conc)
					{
						// Graba solo los importes distintos a 0
						if ($conc['importe'] != 0)
						{
							if ($conc['impuesto_id'] ?? null)
								$impuesto = $conc['impuesto_id'] == 0 ? null : $conc['impuesto_id'];
							else	
								$impuesto = null;

							$data = [
									'venta_id' => $vta->id,
									'concepto' => $conc['concepto'],
									'baseimponible' => $conc['baseimponible'] ?? 0,
									'tasa' => $conc['tasa'],
									'importe' => $conc['importe'],
									'provincia_id' => $conc['provincia_id'] ?? null,
									'impuesto_id' => $impuesto
							];
							$this->venta_impuestoRepository->create($data);
						}
					} 
					\App\Support\Ventas\VentaSircipSupport::grabar((int) $vta->id, $conceptosTotales);
					// Graba cuenta corriente. El RIN no imputa: solo marca la baja del pedido.
					if ($this->tipoImputaCuentaCorriente($tipotransaccion)) {
					foreach($cuentacorriente as $cuota)
					{
						$data = [
							'fecha' => $fechaFactura,
							'fechavencimiento' => $cuota['fechavencimiento'],
							'cliente_id' => $cliente->id,
							'total' => $cuota['total'] * $signo,
							'moneda_id' => $moneda_id,
							'cotizacion' => $cotizacion,
							'venta_id' => $vta->id,
							'cobranza_id' => null,
							'empresa_id' => $puntoventa->empresa_id
						];
						$this->cliente_cuentacorrienteRepository->create($data);
					}
					}

					// Graba items
					$dataArticuloMovimiento = [];
					foreach ($dataFactura as $item)
					{
						$ordentrabajoEmisionId = (int) ($item['ordentrabajo_id'] ?? 0);
						$ordentrabajoEmisionId = $ordentrabajoEmisionId > 0 ? $ordentrabajoEmisionId : null;

						$dataArticuloMovimiento = [
							'fecha' => $fechaFactura,
							'fechajornada' => $fechaFactura,
							'tipotransaccion_id' => $tipoTransaccion_id,
							'venta_id' => $vta->id,
							'pedido_combinacion_id' => $item['pedido_combinacion_id'],
							'ordentrabajo_id' => $ordentrabajoEmisionId,
							'lote' => 0,
							'articulo_id' => $item['articulo_id'],
							'combinacion_id' => $item['combinacion_id'],
							'codigocombinacion' => $item['codigocombinacion'],
							'modulo_id' => $item['modulo_id'],
							'concepto' => $tipotransaccion->nombre,
							'cantidad' => $item['cantidad'],
							'precio' => $item['precio'],
							'costo' => 0,
							'despacho' => $item['despacho'],
							'loteimportacion_id' => $item['loteimportacion_id'],
							'descuento' => $item['descuento'] ?? 0,
							'descuentointegrado' => $item['descuentointegrado'] ?? '',
							'moneda_id' => $item['moneda_id'],
							'incluyeimpuesto' => $item['incluyeimpuesto'],
							'listaprecio_id' => $item['listaprecio_id'],
						];

						$dataTalle = [];
						foreach($item['medidas'] as $medida)
						{
							$dataTalle[] = [
								'id' => $medida['id'],
								'talle_id' => $medida['talle'],
								'medida' => $medida['medida'], // Nombre del talle
								'cantidad' => $medida['cantidad']*($tipotransaccion->signo == 'S' ? 1 : -1),
								'precio' => $medida['precio'],
								'articulo' => $item['sku'],
								'categoria' => $item['categoria'],
								'impuesto_id' => $item['impuesto_id'],
								'incluyeimpuesto' => $item['incluyeimpuesto'],
								'pedido' => $medida['pedido'],
								'codigocombinacion' => $item['codigocombinacion'],
								'pedido_combinacion_id' => (int) ($medida['pedido_combinacion_id'] ?? 0) ?: $item['pedido_combinacion_id'],
								'ordentrabajo_id' => (int) ($medida['ordentrabajo_id'] ?? 0) ?: $ordentrabajoEmisionId,
							];
						}

						// Arma tabla de emision del comprobante
						// El renglón agrupa OT del mismo artículo/precio; cada talle conserva su línea de pedido y su OT.
						$numeroItem = 0;
						foreach($dataTalle as $itemEmision)
						{
							$dataEmision = [
								'venta_id' => $vta->id,
								'numeroitem' => ++$numeroItem, 
								'pedido_combinacion_id' => $itemEmision['pedido_combinacion_id'], 
								'ordentrabajo_id' => $itemEmision['ordentrabajo_id'], 
								'lotestock' => 0,
								'articulo_id' => $item['articulo_id'],
								'combinacion_id' => $item['combinacion_id'],
								'detalle' => $item['descripcion'], 
								'modulo_id' => $item['modulo_id'], 
								'talle_id' => $itemEmision['talle_id'], 
								'cantidad' => abs($itemEmision['cantidad']), 
								'precio' => $itemEmision['precio'], 
								'impuesto_id' => $itemEmision['impuesto_id'],
								'incluyeimpuesto' => $itemEmision['incluyeimpuesto'], 
								'moneda_id' => $item['moneda_id'], 
								'descuento' => $item['descuento'] ?? 0, 
								'descuentointegrado' => $item['descuentointegrado'] ?? '', 
								'deposito_id' => $deposito, 
								'loteimportacion_id' => ($item['loteimportacion_id'] == 0 ? null : $item['loteimportacion_id'])
							];
							$venta_emision = $this->venta_emisionRepository->create($dataEmision);
						}
						//$articulo_movimiento = $this->articulo_movimientoService->
										//guardaArticuloMovimiento('create',
										//$dataArticuloMovimiento, $dataTalle);
					}
					// Graba contabilidad (ERP; ctamov Anita diferido en C/E ARCA online hasta CAE post-commit)
					$omitirAnitaAsiento = FacturacionCircuitoAfipSupport::esModoEmisionArcaOnline($puntoventa->modofacturacion ?? null)
						|| ! $this->replicaFacturacionAdministrativaEnAnita();
					Self::grabaAsientoContable(
						$asientoContable,
						$puntoventa->empresa_id,
						$fechaFactura,
						$vta->id,
						$detalleContable,
						$centrocosto_id,
						$moneda_id,
						$cotizacion,
						$signo,
						$cliente->cuentacontable_id,
						substr($venta['codigo'], 0, 3),
						$letra,
						$puntoventa->codigo,
						$venta['numerocomprobante'],
						$puntoventa->modofacturacion ?? null,
						isset($venta['fechajornada']) ? (string) $venta['fechajornada'] : null,
						$omitirAnitaAsiento
					);

					// Marca OT como facturada (omitir ot_id=0 en picking sin OT)
					for ($i = 0; $i < count($ordenestrabajo_id); $i++)
					{
						$ordentrabajo_id = (int) $ordenestrabajo_id[$i];
						$pedido_combinacion_id = $pedidos_combinacion_id[$i];
						if ($ordentrabajo_id <= 0) {
							continue;
						}

						$data['ordentrabajo_id'] = $ordentrabajo_id;
						$data['tarea_id'] = config("consprod.TAREA_FACTURADA"); 
						$data['desdefecha'] = Carbon::now();
						$data['hastafecha'] = Carbon::now();
						$data['empleado_id'] = null;
						$data['pedido_combinacion_id'] = $pedido_combinacion_id;
						$data['estado'] = config("consprod.TAREA_ESTADO_FACTURADA");
						$data['costo'] = 0;
						$data['usuario_id'] = Auth::id();
						$data['venta_id'] = $vta->id;

						$ordentrabajo = $this->ordentrabajo_tareaRepository->create($data);
					}

					if ($despuesGrabarVenta) {
						$despuesGrabarVenta($vta, $dataFactura);
					}

					// ARCA dentro de la TX (necesita venta_id). Diferir vencae Anita: la venta Informix
					// se graba post-commit; si vencae va antes queda huérfano / falla el CAE.
					if (! $numeraFerliRinErp && $puntoventa->modofacturacion != 'M')
					{
						Self::solicitaComprobanteARCA($empresa, $codigoTipoTransaccion, substr($venta['codigo'], 0, 3),
							$letra, $puntoventa, $venta['numerocomprobante'], $fechaFactura, $dataCAE, $vta->id,
							true, ArcaWsfeEmisionResiliencia::opcionesTimeoutSoap($data['opciones_emision'] ?? null),
							false, false, $this->replicaFacturacionAdministrativaEnAnita());
					}

					// Remito físico ERP (Ferli OT / Bierzo FAC): misma regla que facturación por pedido.
					if ($emiteRemito && (int) $numeroremito > 0 && $puntoventaremito) {
						$persistRemito = app(\App\Services\Ventas\RemitoService::class)->persistirDesdeFactura([
							'venta' => $vta,
							'pedido' => $pedido,
							'puntoventa_id' => $this->puntoventaremito_id,
							'numero' => $numeroremito,
							'items' => $dataFactura,
							'origen' => 'factura',
							'estadoremito' => \App\Support\Ventas\RemitoEstadosSupport::ESTADOREMITO_FACTURADO,
							'estado' => 'F',
							'venta_id' => $vta->id,
							'pedido_id' => $pedido->id ?? null,
							'sin_transaction' => true,
						]);
						if (! empty($persistRemito['error'])) {
							throw new Exception('Error grabando remito ERP: '.$persistRemito['error']);
						}
					}

					DB::commit();
				} catch (\Exception $e) {
					DB::rollback();

					Log::error('facturacion.ot.emision_fallo', [
						'msg' => $e->getMessage(),
						'factura' => $venta['codigo'] ?? null,
						'numero' => $venta['numerocomprobante'] ?? null,
						'puntoventa' => $puntoventa->codigo ?? null,
					]);

					// Si quedó algo en Anita de un intento previo (p.ej. reintento del mismo número), limpiar.
					if (($venta['codigo'] ?? '') && $this->replicaFacturacionAdministrativaEnAnita()) {
						try {
							self::borraAnita(
								substr($venta['codigo'], 0, 3),
								$letra,
								$puntoventa->codigo,
								$venta['numerocomprobante'],
								$empresa->codigo ?? 1,
								false,
								$puntoventa->modofacturacion ?? null
							);
						} catch (\Throwable $cleanup) {
							Log::warning('facturacion.borra_anita_cleanup.fallo', [
								'msg_original' => $e->getMessage(),
								'msg_cleanup' => $cleanup->getMessage(),
							]);
						}
					}

					return $this->errorFacturacionParaOperador($e);
				}

				// Post-commit: ERP ya tiene CAE/venta. Fallos Anita no deben parecer "no hay factura"
				// ni disparar rollback/borraAnita como si la emisión hubiera fallado.
				if ((! $numeraFerliRinErp && $puntoventa->modofacturacion != 'M') && $vta && $this->replicaFacturacionAdministrativaEnAnita()) {
					try {
						$this->asegurarMventaIdParaAnitaOt($dataFactura, $pedido);

						$anita = $this->grabaAnitaConReintentoPorDuplicado(
							$puntoventa->codigo,
							$letra,
							$emiteRemito ? $puntoventaremito->codigo : 0,
							$emiteRemito ? $numeroremito : 0,
							$venta,
							$dataCAE,
							$conceptosTotales,
							$cuentacorriente,
							$dataFactura,
							$signo,
							$codigoTipoTransaccion,
							$pedido->id ?? null,
							true,
							0,
							0,
							'',
							$empresa->codigo,
							null,
							null,
							false,
							false,
							false,
							false,
							$puntoventa->modofacturacion ?? null
						);
						$anita = $this->normalizarResultadoGrabaAnita($anita);

						if (isset($anita['error'])) {
							$msgAnita = $anita['mensaje'] ?? $anita['error'];
							if ($anita['error'] == 'Errvend') {
								$msgAnita = 'No tiene vendedor asignado.';
							}

							Log::error('facturacion.ot.anita_post_commit.fallo', [
								'venta_id' => $vta->id,
								'factura' => $numero,
								'msg' => $msgAnita,
							]);

							return $this->anexarUrlImpresionSesion([
								'error' => 'Factura '.$numero.' grabada en ERP (CAE OK), pero falló la réplica Anita: '.$msgAnita
									.'. No reintente facturar el mismo ítem: use re-réplica Anita.',
								'factura' => $numero,
								'venta_id' => (int) $vta->id,
								'remito_id' => (int) ($vta->fresh()->remito_id ?? 0),
								'anita_ok' => false,
							], $dataFactura);
						}

						$vtaCae = $vta->fresh();
						if ($vtaCae && ! empty($vtaCae->cae) && ! empty($vtaCae->fechavencimientocae)) {
							$vencae = Self::grabaVenCae(
								substr($venta['codigo'], 0, 3),
								$letra,
								$puntoventa->codigo,
								$venta['numerocomprobante'],
								$vtaCae->cae,
								date('Ymd', strtotime((string) $vtaCae->fechavencimientocae))
							);
							if ($vencae === 'Error') {
								Log::error('facturacion.ot.vencae_post_commit.fallo', [
									'venta_id' => $vta->id,
									'factura' => $numero,
								]);

								return [
									'error' => 'Factura '.$numero.' grabada en ERP/Anita, pero falló vencae (CAE) en Anita.',
									'factura' => $numero,
									'venta_id' => (int) $vta->id,
									'remito_id' => (int) ($vta->fresh()->remito_id ?? 0),
									'anita_ok' => true,
									'vencae_ok' => false,
								];
							}
						}

						// Modo C/E ARCA online: asiento ERP sin ctamov; sincronizar tras CAE + Anita venta.
						if (FacturacionCircuitoAfipSupport::esModoEmisionArcaOnline($puntoventa->modofacturacion ?? null)) {
							try {
								$this->sincronizarCtamovAnitaDeVenta(
									(int) $vta->id,
									substr((string) $venta['codigo'], 0, 3),
									(string) $letra,
									(int) $puntoventa->codigo,
									(int) $venta['numerocomprobante'],
								);
							} catch (\Throwable $eCtamov) {
								Log::error('facturacion.ot.ctamov_post_commit.fallo', [
									'venta_id' => $vta->id,
									'factura' => $numero,
									'msg' => $eCtamov->getMessage(),
								]);

								return [
									'error' => 'Factura '.$numero.' grabada en ERP/Anita, pero falló ctamov: '.$eCtamov->getMessage()
										.'. No reintente facturar: use sincronización de asiento/ctamov.',
									'factura' => $numero,
									'venta_id' => (int) $vta->id,
									'remito_id' => (int) ($vta->fresh()->remito_id ?? 0),
									'anita_ok' => true,
									'ctamov_ok' => false,
								];
							}
						}
					} catch (\Throwable $e) {
						Log::error('facturacion.ot.anita_post_commit.excepcion', [
							'venta_id' => $vta->id,
							'factura' => $numero,
							'msg' => $e->getMessage(),
						]);

						return $this->anexarUrlImpresionSesion([
							'error' => 'Factura '.$numero.' grabada en ERP (CAE OK), pero falló la réplica Anita: '.$e->getMessage()
								.'. No reintente facturar el mismo ítem: use re-réplica Anita.',
							'factura' => $numero,
							'venta_id' => (int) $vta->id,
							'remito_id' => (int) ($vta->fresh()->remito_id ?? 0),
							'anita_ok' => false,
						], $dataFactura);
					}
				}

				return $this->anexarUrlImpresionSesion([
					'factura' => $numero,
					'error' => '',
					'venta_id' => (int) $vta->id,
					'remito_id' => (int) ($vta->fresh()->remito_id ?? 0),
					'pedido_id' => (int) ($pedido->id ?? 0),
					'anita_ok' => true,
				], $data);
	}


	protected function asignaPrecioLineaItemOt($articulo, $combinacion_id, $talle, $fechaFactura)
	{
		return $this->precioService->asignaPrecio($articulo->id, $talle->id, $fechaFactura);
	}

	protected function aplicarVencimientosFacturaOt(array $cuentacorriente, $fechaFactura, $puntoventa): array
	{
		return $this->aplicarVencimientoVillafrancaSiCorresponde($cuentacorriente, $fechaFactura, $puntoventa);
	}

	protected function prepararSesionFacturaOt(array $data): void
	{
		UsuarioPreferenciaFacturacionSupport::guardar($data);
	}

	protected function leePedidoFacturaOt($id)
	{
		return $this->pedidoQuery->leePedidoporId($id);
	}

	protected function aplicarLugarEntregaFacturaOt($cliente, $pedido, bool $persistirEntrega = true, array $data = [])
	{
		$mismoCliente = (int) $cliente->id === (int) $pedido->cliente_id;
		if (! $mismoCliente) {
			$pedido->cliente_entrega_id = null;
			$pedido->lugarentrega = null;
			$this->descuentoPie = $cliente->descuento;
		}

		return $this->resolverLugarEntregaPedido($cliente, $pedido, $data, $persistirEntrega && $mismoCliente);
	}

	protected function sincronizarLugarEntregaFacturaOt($pedido): void
	{
		$this->sincronizarLugarEntregaPedido($pedido);
	}

	protected function transporteIdFacturaOt(array $data, $pedido)
	{
		$transporteId = (int) ($pedido->transporte_id ?? 0);

		return $transporteId > 0 ? $transporteId : null;
	}

	public function grabaFacturaERP($empresa, $codigoTipoTransaccion, $tipotransaccion, $fechaFactura,  
									$cliente, $totalComprobante, $moneda_id, $cotizacion, $leyenda,  
									$letra, $puntoventa, $numero, $ordenventa_id, $conceptosTotales, $cuentacorriente,
									$dataFactura, $asientoContable, $detalleContable, $signo, $centrocosto_id, $codigoCentrocosto,
									$dataCAE, $venta_id, $referenciaFactura, $actividad_arca_id, $opcionesEmision = null)
	{
		$depositoIdEmision = (int) (is_array($opcionesEmision) ? ($opcionesEmision['deposito_id'] ?? 0) : 0);
		$puntoventaIdEmision = (int) ($puntoventa->id ?? 0);
		$transporteIdEmision = (int) (is_array($opcionesEmision) ? ($opcionesEmision['transporte_id'] ?? 0) : 0);
		if ($transporteIdEmision <= 0) {
			$transporteIdEmision = (int) ($cliente->transporte_id ?? 0);
		}

		$forzarOperacionStock = null;
		if (is_array($opcionesEmision)) {
			$forzar = strtoupper(trim((string) ($opcionesEmision['forzar_operacion_stock'] ?? '')));
			if (in_array($forzar, [
				\App\Support\Ventas\TipotransaccionOperacionStockSupport::SALIDA,
				\App\Support\Ventas\TipotransaccionOperacionStockSupport::ENTRADA,
			], true)) {
				$forzarOperacionStock = $forzar;
			}
		}
		$omitirStockExplicito = is_array($opcionesEmision) && (
			! empty($opcionesEmision['omitir_movimiento_stock'])
			|| ! empty($opcionesEmision[NotaDebitoReversionNotaCreditoSupport::FLAG])
		);
		// Local (POS, Tiendanube, Facturante, Mercado Libre): el PV del local mueve stock
		// aunque el tipo FAC esté en sin operación. Un omitir explícito sigue ganando.
		if ($forzarOperacionStock === null && ! $omitirStockExplicito && is_object($tipotransaccion)) {
			$forzarOperacionStock = FacturacionLocalEmisionVinculoSupport::operacionStockForzada(
				$puntoventaIdEmision,
				$tipotransaccion
			);
		}
		if ($depositoIdEmision <= 0 && $forzarOperacionStock !== null && ! $omitirStockExplicito) {
			$depositoLocal = FacturacionLocalEmisionVinculoSupport::depositoIdPorPuntoventa($puntoventaIdEmision);
			if ($depositoLocal > 0) {
				$depositoIdEmision = $depositoLocal;
			}
		}
		$omitirMovimientoStock = $omitirStockExplicito
			|| (
				$forzarOperacionStock === null
				&& ! \App\Support\Ventas\TipotransaccionOperacionStockSupport::afectaStock(
					$tipotransaccion->operacionstock ?? \App\Support\Ventas\TipotransaccionOperacionStockSupport::SIN_OPERACION
				)
			);
		$omitirContabilidad = is_array($opcionesEmision) && ! empty($opcionesEmision['omitir_contabilidad']);
		$omitirCuentaCorriente = is_array($opcionesEmision) && ! empty($opcionesEmision['omitir_cuenta_corriente']);
		$omitirSolicitudArcaCae = is_array($opcionesEmision) && ! empty($opcionesEmision['omitir_solicitud_arca_cae']);
		$omitirSincronizacionAnita = is_array($opcionesEmision) && ! empty($opcionesEmision['omitir_sincronizacion_anita']);
		if (! $omitirSincronizacionAnita && ! $this->replicaFacturacionAdministrativaEnAnita()) {
			$omitirSincronizacionAnita = true;
		}
		$omitirStkmovAnita = is_array($opcionesEmision) && ! empty($opcionesEmision['omitir_stkmov_anita']);
		$omitirNumeraAnitaFin = is_array($opcionesEmision) && ! empty($opcionesEmision['omitir_numera_anita_fin']);
		$this->activarGrabacionAnitaVillafrancaSiSignoDivision((int) ($puntoventa->id ?? 0), $signo);
		// CAE/WSFEX (C/E ARCA online): el número lo asigna ARCA; Anita no debe avanzar compemis.
		// CAEA AGG: el ERP ya numeró. El Bierzo CAEA: el número ya se reservó en el numerador Anita.
		if (
			! $omitirNumeraAnitaFin
			&& FacturacionCircuitoAfipSupport::esModoEmisionArcaOnline($puntoventa->modofacturacion ?? null)
		) {
			$omitirNumeraAnitaFin = true;
		}
		if (
			! $omitirNumeraAnitaFin
			&& ($puntoventa->modofacturacion ?? '') === 'A'
			&& ! EntornoEmpresaSupport::esElBierzo()
		) {
			$omitirNumeraAnitaFin = true;
		}
		$transaccionExterna = DB::transactionLevel() > 0;

		$remitoMostrador = $this->resolverRemitoMostrador(
			$tipotransaccion,
			$puntoventa,
			(int) $numero,
			is_array($opcionesEmision) ? $opcionesEmision : []
		);
		if (! empty($remitoMostrador['error'])) {
			return ['error' => $remitoMostrador['error']];
		}
		$emiteRemitoMostrador = ! empty($remitoMostrador['emite']);
		$codigoPuntoventaRemito = $emiteRemitoMostrador ? (int) ($remitoMostrador['puntoventa']->codigo ?? 0) : 0;
		$numeroRemitoGrabado = $emiteRemitoMostrador ? (int) $remitoMostrador['numero'] : 0;

		$numeroOrdenventa = 0;

		// Graba la factura (participa en transacción externa si ya hay una abierta, ej. gastronomía).
		if (! $transaccionExterna) {
			DB::beginTransaction();
		}
		$venta = [];
		$replicacionAnitaIntentada = false;
		// Punto de no retorno: tras DB::commit() el comprobante ya existe (ERP y ARCA). Cualquier falla
		// posterior no puede revertirse ni devolverse como error (el operador reintenta y duplica).
		$commitRealizado = false;
		$anitaDiferidaProgramada = false;

		try 
		{
			$tipoAnita = $this->tipoAnitaSegunCodigoAfip($tipotransaccion, $codigoTipoTransaccion);

			// Prioridad: opciones_emision (gastronomía/proceso cierre) → no pisar con fechafactura CAEA.
			$fechaJornada = $fechaFactura;
			if (is_array($opcionesEmision) && ! empty($opcionesEmision['fechajornada'])) {
				$fechaJornada = (string) $opcionesEmision['fechajornada'];
			}

			$venta = ['fecha' => $fechaFactura,
				'fechajornada' => $fechaJornada,
				'empresa_id' => $puntoventa->empresa_id,
				'tipotransaccion_id' => $tipotransaccion->id,
				'puntoventa_id' => $puntoventa->id,
				'numerocomprobante' => $numero,
				'actividad_arca_id' => $actividad_arca_id,
				'cliente_id' => $cliente->id,
				'condicionventa_id' => $cliente->condicionventa_id,
				'vendedor_id' => $cliente->vendedor_id,
				'transporte_id' => $transporteIdEmision > 0 ? $transporteIdEmision : null,
				'total' => $totalComprobante * $signo,
				'moneda_id' => $moneda_id,
				'cotizacion' => $cotizacion,
				'estado' => ' ',
				'usuario_id' => Auth::id(),
				'leyenda' => $leyenda,
				'descuento' => $this->descuentoPie,
				'descuentointegrado' => ' ',
				'lugarentrega' => $cliente->lugarentrega,
				'cliente_entrega_id' => null,
				'codigo' => $tipoAnita.' '.$letra.'-'.
								str_pad(FerliRinNumeracionSupport::sucursalParaCodigo($tipotransaccion, (string) ($puntoventa->codigo ?? '')), config('facturacion.DIGITOS_SUCURSAL'), "0", STR_PAD_LEFT).'-'.
								str_pad($numero, config('facturacion.DIGITOS_COMPROBANTE'), "0", STR_PAD_LEFT),
				'nombre' => $cliente->nombre,
				'domicilio' => $cliente->domicilio,
				'localidad_id' => $cliente->localidad_id,
				'provincia_id' => $cliente->provincia_id,
				'pais_id' => $cliente->pais_id,
				'codigopostal' => $cliente->codigopostal,
				'email' => $cliente->email,
				'telefono' => $cliente->telefono,
				'nroinscripcion' => $cliente->numerodocumento ?? $cliente->nroinscripcion ?? null,
				'condicioniva_id' => $cliente->condicioniva_id,
				'puntoventaremito_id' => $emiteRemitoMostrador ? (int) $remitoMostrador['puntoventa']->id : null,
				'numeroremito' => $numeroRemitoGrabado,
				'cantidadbulto' => (int) ($remitoMostrador['cantidadbulto'] ?? 1),
				'ordenventa_id' => $ordenventa_id,
				'venta_origen_id' => $this->ventaOrigenIdAlGrabar(
					$puntoventa,
					(int) $venta_id,
					$tipotransaccion,
					is_array($opcionesEmision) ? $opcionesEmision : null,
				),
			];
			if (\Illuminate\Support\Facades\Schema::hasColumn('venta', 'motivo_devolucion_id')) {
				$motivoVentaId = (is_array($opcionesEmision)
					&& (int) ($opcionesEmision['motivo_devolucion_id'] ?? 0) > 0)
					? (int) $opcionesEmision['motivo_devolucion_id']
					: null;
				$venta['motivo_devolucion_id'] = $motivoVentaId;
			}

			$this->cederNumeroArcaSiLoOcupaEspejoAnita(
				$puntoventa,
				(string) $codigoTipoTransaccion,
				(int) $numero,
			);

			// Graba venta
			$intentoCreateVenta = 0;
			$maxReintentosNumeracion = EntornoEmpresaSupport::esElBierzo() ? 3 : 1;
			while (true) {
				try {
					$vta = $this->ventaRepository->create($venta);
					break;
				} catch (QueryException $e) {
					$modoPv = (string) ($puntoventa->modofacturacion ?? '');
					$puedeRenumerarErp = $modoPv === 'A'
						|| ($modoPv === 'M' && EntornoEmpresaSupport::esElBierzo());
					$esColisionNumero = VentaNumerocomprobanteUnicidadSupport::esViolacionNumerocomprobante($e);
					$esLockWait = EntornoEmpresaSupport::esElBierzo()
						&& DbContencionSupport::esErrorReintentable($e);
					if (
						$intentoCreateVenta >= $maxReintentosNumeracion
						|| ! $puedeRenumerarErp
						|| (! $esColisionNumero && ! $esLockWait)
					) {
						throw $e;
					}

					$numero = $this->siguienteNumerocomprobanteTrasColision(
						$puntoventa,
						$tipotransaccion,
						$letra,
						$cliente,
						$totalComprobante,
						(int) ($venta['numerocomprobante'] ?? 0),
					);

					$venta['numerocomprobante'] = $numero;
					$venta['codigo'] = $tipoAnita.' '.$letra.'-'
						.str_pad(FerliRinNumeracionSupport::sucursalParaCodigo($tipotransaccion, (string) ($puntoventa->codigo ?? '')), config('facturacion.DIGITOS_SUCURSAL'), '0', STR_PAD_LEFT).'-'
						.str_pad((string) $numero, config('facturacion.DIGITOS_COMPROBANTE'), '0', STR_PAD_LEFT);

					if (is_array($dataCAE)) {
						$dataCAE['numerocomprobante'] = $numero;
					}

					$intentoCreateVenta++;
					Log::warning('facturacion.grabaFacturaERP.numeracion_duplicada_reintento', [
						'puntoventa_id' => $puntoventa->id,
						'numerocomprobante' => $numero,
						'intento' => $intentoCreateVenta,
						'lock_wait' => $esLockWait && ! $esColisionNumero,
					]);
				}
			}

			// Graba venta de exportacion si existen parametros
			if ($this->formapago_id >= 1)
			{
				$ventaExportacion = [
					'venta_id' => $vta->id,
					'incoterm_id' => $this->incoterm_id,
					'formapago_id' => $this->formapago_id,
					'mercaderia' => $this->mercaderiaExportacion,  
					'leyendaexportacion' => $this->leyendaExportacion,
					'peso_neto' => $this->pesoNetoExportacion > 0 ? $this->pesoNetoExportacion : null,
				];

				$vtaExportacion = $this->venta_exportacionRepository->create($ventaExportacion);
			}

			// Graba impuestos
			foreach($conceptosTotales as $conc)
			{
				// Graba solo los importes distintos a 0
				if ($conc['importe'] != 0)
				{
					if ($conc['impuesto_id'] ?? null)
						$impuesto = $conc['impuesto_id'] == 0 ? null : $conc['impuesto_id'];
					else	
						$impuesto = null;

					$data = [
							'venta_id' => $vta->id,
							'concepto' => $conc['concepto'],
							'baseimponible' => $conc['baseimponible'] ?? 0,
							'tasa' => $conc['tasa'],
							'importe' => $conc['importe'],
							'provincia_id' => $conc['provincia_id'] ?? null,
							'impuesto_id' => $impuesto
					];
					$this->venta_impuestoRepository->create($data);
				}
			} 
			\App\Support\Ventas\VentaSircipSupport::grabar((int) $vta->id, $conceptosTotales);
			// Graba cuenta corriente. El RIN no imputa: solo marca la baja del pedido.
			if (! $omitirCuentaCorriente && $this->tipoImputaCuentaCorriente($tipotransaccion)) {
			foreach($cuentacorriente as $cuota)
			{
				// La NC/ND siempre graba su propia cuenta corriente en el ERP. Si la factura de origen
				// tiene fila de CC, se aplica contra ella (abajo). Si no la tiene (p. ej. factura importada
				// de Anita sin CC, o cobrada por caja), la fila de la nota queda sin aplicación.
				$ccOrigen = null;
				if ($venta_id > 0) {
					$ccOrigen = $this->cliente_cuentacorrienteRepository->findPorVenta($venta_id)->first();
					if (! $ccOrigen) {
						Log::info('facturacion.nc_sin_cc_origen', [
							'venta_nc_id' => (int) $vta->id,
							'venta_origen_id' => (int) $venta_id,
						]);
					}
				}

				$data = [
					'fecha' => $fechaFactura,
					'fechavencimiento' => $cuota['fechavencimiento'],
					'cliente_id' => $cliente->id,
					'total' => $cuota['total'] * $signo,
					'moneda_id' => $moneda_id,
					'cotizacion' => $cotizacion,
					'venta_id' => $vta->id,
					'cobranza_id' => null,
					'empresa_id' => $puntoventa->empresa_id
				];
				$cliente_cuentacorriente = $this->cliente_cuentacorrienteRepository->create($data);

				// Graba aplicacion del comprobante que esta generando.
				// Vale para el mostrador de cualquier instalación (Ferli, Bierzo,
				// Interforming, AGG, Crown): un crédito no puede pasar el saldo
				// que todavía tiene la factura. Si ya está cobrada, la nota queda
				// abierta y entra en la deuda.
				if ($venta_id > 0 && $ccOrigen)
				{
					$importeCuota = round(abs((float) $cuota['total']), 2);
					$importeAplicar = $importeCuota;
					if ($signo < 0) {
						$aplicadoOrigen = (float) Cliente_Cuentacorriente_Aplicacion::query()
							->where('cliente_cuentacorriente_id', $ccOrigen->id)
							->sum('total');
						$importeAplicar = ClienteCuentacorrienteGrillaSupport::montoAplicableSobreDeuda(
							(float) $ccOrigen->total,
							$aplicadoOrigen,
							$importeCuota
						);
						if ($importeAplicar + 0.01 < $importeCuota) {
							Log::warning('facturacion.nc_aplicacion_tope_saldo_origen', [
								'venta_id' => (int) $vta->id,
								'venta_origen_id' => (int) $venta_id,
								'cc_origen_id' => (int) $ccOrigen->id,
								'importe_nota' => $importeCuota,
								'importe_aplicado' => $importeAplicar,
							]);
						}
					}

					// ND/DIM/NER contra NC: deshacer apps NCP→FAC que la ND anula en ficha.
					// Antes de grabar ND↔NC: el tope de aplicación rechaza consumir una NC
					// que todavía está aplicada a facturas.
					if ($signo > 0 && $importeAplicar >= 0.01) {
						$ventaOrigenCc = $this->ventaRepository->find($venta_id);
						$tipoOrigenCc = $ventaOrigenCc?->tipotransacciones;
						if ($tipoOrigenCc && $tipoOrigenCc->esNotaCredito()) {
							$borradas = NotaDebitoReversionNotaCreditoSupport::desaplicarNcDeFacturas(
								(int) $ccOrigen->id,
								(int) $cliente_cuentacorriente->id
							);
							if ($borradas > 0) {
								Log::info('facturacion.nd_reversion_desaplica_nc_fac', [
									'venta_nd_id' => (int) $vta->id,
									'venta_nc_id' => (int) $venta_id,
									'cc_nc_id' => (int) $ccOrigen->id,
									'cc_nd_id' => (int) $cliente_cuentacorriente->id,
									'apps_borradas' => $borradas,
								]);
							}
						}
					}

					if ($importeAplicar >= 0.01) {
						$data = [
							'fecha' => $fechaFactura,
							'cliente_cuentacorriente_id' => $cliente_cuentacorriente->id,
							'total' => $importeAplicar * $signo * -1,
							'moneda_id' => $moneda_id,
							'cotizacion' => $cotizacion,
							'ventaaplicado_id' => $venta_id,
							'comprobanteaplicado' => $referenciaFactura,
							'cobranza_id' => null,
							'empresa_id' => $puntoventa->empresa_id,
							'cliente_cuentacorriente_aplicado_id' => $ccOrigen->id // Apunta a factura que aplica
						];

						$cliente_cuentacorriente_aplicacion = $this->cliente_cuentacorriente_aplicacionRepository->create($data);

						// Graba aplicacion del comprobante al que aplica (factura)
						$data = [
							'fecha' => $fechaFactura,
							'cliente_cuentacorriente_id' => $ccOrigen->id,
							'total' => $importeAplicar * $signo,
							'moneda_id' => $moneda_id,
							'cotizacion' => $cotizacion,
							'ventaaplicado_id' => $vta->id,
							'comprobanteaplicado' => $vta->codigo,
							'cobranza_id' => null,
							'empresa_id' => $puntoventa->empresa_id,
							'cliente_cuentacorriente_aplicado_id' => $cliente_cuentacorriente->id // Apunta a nota de credito que aplica
						];
						$cliente_cuentacorriente_aplicacion = $this->cliente_cuentacorriente_aplicacionRepository->create($data);
					}
				}
			}
			}
			// Arma tabla de emision del comprobante
			$numeroItem = 0;
			$dataArticuloMovimiento = [];
			// NETEA_DESCUENTO_LINEA=true (Ferli): el % ya va en el precio del renglón.
			// false (Bierzo/AGG): se guarda precio de lista; la bonificación baja kilos.
			$neteaDescuentoLinea = (bool) config('facturacion.NETEA_DESCUENTO_LINEA');
			foreach($dataFactura as $itemEmision)
			{
				$precioPersistir = $neteaDescuentoLinea
					? (float) ($itemEmision['precio'] ?? 0)
					: (float) ($itemEmision['preciosindescuento'] ?? $itemEmision['precio'] ?? 0);
				$omitirStockLinea = ! empty($itemEmision['omitir_stock_linea']);
				if (! $omitirMovimientoStock && ! $omitirStockLinea && isset($itemEmision['articulo_id']))
				{
					$dataArticuloMovimiento = [
						'fecha' => $fechaFactura,
						'fechajornada' => $fechaFactura,
						'tipotransaccion_id' => $tipotransaccion->id,
						'venta_id' => $vta->id,
						'pedido_combinacion_id' => $itemEmision['pedido_combinacion_id'] ?? null,
						'ordentrabajo_id' => $itemEmision['ordentrabajo_id'] ?? null,
						'lote' => 0,
						'articulo_id' => $itemEmision['articulo_id'],
						'combinacion_id' => $itemEmision['combinacion_id'] ?? null,
						'codigocombinacion' => $itemEmision['codigocombinacion'] ?? null,
						'modulo_id' => $itemEmision['modulo_id'] ?? null,
						'talle_id' => $itemEmision['talle_id'] ?? null,
						'color_id' => $itemEmision['color_id'] ?? null,
						'concepto' => $tipotransaccion->nombre,
						'cantidad' => $itemEmision['cantidad'],
						'precio' => $precioPersistir,
						'costo' => 0,
						'despacho' => $itemEmision['despacho'] ?? null,
						'loteimportacion_id' => $itemEmision['loteimportacion_id'] ?? null,
						'descuento' => $itemEmision['descuento'],
						'descuentointegrado' => $itemEmision['descuentointegrado'],
						'moneda_id' => $itemEmision['moneda_id'],
						'incluyeimpuesto' => $itemEmision['incluyeimpuesto'],
						'listaprecio_id' => $itemEmision['listaprecio_id'],
					];
					// Caja/pieza: solo El Bierzo (pedido/remito/mostrador). Gastronomía y estacionamiento no.
					if (EntornoEmpresaSupport::esElBierzo()
						&& UnidadesCajaPiezaSupport::articuloMovimientoTieneColumnas()) {
						$unidades = UnidadesCajaPiezaSupport::extraerDeLinea($itemEmision);
						$dataArticuloMovimiento['caja'] = $unidades['caja'];
						$dataArticuloMovimiento['pieza'] = $unidades['pieza'];
					}
					if ($depositoIdEmision > 0) {
						$dataArticuloMovimiento['deposito_id'] = $depositoIdEmision;
					}
				}

				$dataEmision = VentaEmisionCajaPiezaSupport::filtrarPayload([
					'venta_id' => $vta->id,
					'numeroitem' => ++$numeroItem, 
					'lotestock' => EntornoEmpresaSupport::esFerli()
						? self::lotestockEmisionDesdeLinea($itemEmision)
						: 0,
					'detalle' => $itemEmision['detalle'] ?? $itemEmision['descripcion'],
					'cantidad' => abs($itemEmision['cantidad']),
					'pieza' => $itemEmision['pieza'] ?? 0,
					'caja' => $itemEmision['caja'] ?? 0,
					'precio' => $precioPersistir,
					'impuesto_id' => $itemEmision['impuesto_id'],
					'incluyeimpuesto' => $itemEmision['incluyeimpuesto'], 
					'moneda_id' => $itemEmision['moneda_id'], 
					'descuento' => $itemEmision['descuento'], 
					'descuentointegrado' => $itemEmision['descuentointegrado'],
				]);
				if ($depositoIdEmision > 0) {
					$dataEmision['deposito_id'] = $depositoIdEmision;
				}
				if (EntornoEmpresaSupport::esFerli()) {
					$depositoLineaEmision = (int) ($itemEmision['deposito_id'] ?? 0);
					if ($depositoLineaEmision > 0) {
						$dataEmision['deposito_id'] = $depositoLineaEmision;
					}
				}
				if (! empty($itemEmision['articulo_id'])) {
					$dataEmision['articulo_id'] = $itemEmision['articulo_id'];
				}
				foreach ([
					'combinacion_id',
					'talle_id',
					'color_id',
					'pedido_combinacion_id',
					'ordentrabajo_id',
					'modulo_id',
					'loteimportacion_id',
				] as $campoOt) {
					if (! empty($itemEmision[$campoOt])) {
						$dataEmision[$campoOt] = $itemEmision[$campoOt];
					}
				}
				$dataEmision = $this->anexarConceptoEnEmision($dataEmision, $itemEmision);
				$venta_emision = $this->venta_emisionRepository->create($dataEmision);
				ContratoVentaEmisionSupport::persistirTrasCrearEmision($venta_emision, $itemEmision, (int) $vta->id);

				if (! $omitirMovimientoStock && empty($itemEmision['omitir_stock_linea']) && isset($itemEmision['articulo_id']) && $dataArticuloMovimiento !== [])
				{
					// Ferli: con combinación el saldo por talle lee articulo_movimiento_talle.
					$dataTalle = [];
					$talleIdEmision = (int) ($itemEmision['talle_id'] ?? 0);
					if (EntornoEmpresaSupport::esFerli() && $talleIdEmision > 0) {
						$dataTalle[] = [
							'id' => null,
							'talle_id' => $talleIdEmision,
							'cantidad' => abs((float) $itemEmision['cantidad']),
							'precio' => $precioPersistir,
						];
					}
					$dataFirmado = \App\Support\Ventas\TipotransaccionOperacionStockSupport::firmarPayloadMovimiento(
						$dataArticuloMovimiento,
						$forzarOperacionStock ?? $tipotransaccion->operacionstock
					);
					$articulo_movimiento = $this->articulo_movimientoService->
								guardaArticuloMovimiento('create',
								$dataFirmado, $dataTalle);
				}
			}
			$esReversionNd = is_array($opcionesEmision)
				&& ! empty($opcionesEmision[NotaDebitoReversionNotaCreditoSupport::FLAG]);
			if (EntornoEmpresaSupport::esFerli() && ! $tipotransaccion->esNotaCredito() && ! $esReversionNd) {
				FacturaMostradorOtFerliSupport::marcarFacturadasYConsumirStock(
					$dataFactura,
					(int) $vta->id,
					(string) $fechaFactura,
					(int) $depositoIdEmision
				);
				FacturaMostradorPickingFerliSupport::marcarFacturadasYConsumirStock(
					$dataFactura,
					(int) $vta->id,
					(string) $fechaFactura
				);
				FacturaMostradorStockLoteFerliSupport::consumirAlFacturar(
					$dataFactura,
					(int) $vta->id,
					(string) $fechaFactura,
					(int) $depositoIdEmision
				);
			}
			if ($emiteRemitoMostrador) {
				$persistRemito = app(\App\Services\Ventas\RemitoService::class)->persistirDesdeFactura([
					'venta' => $vta,
					'pedido' => null,
					'puntoventa_id' => (int) $remitoMostrador['puntoventa']->id,
					'numero' => $numeroRemitoGrabado,
					'items' => $dataFactura,
					'origen' => 'factura',
					'estadoremito' => \App\Support\Ventas\RemitoEstadosSupport::ESTADOREMITO_FACTURADO,
					'estado' => 'F',
					'venta_id' => $vta->id,
					'pedido_id' => null,
					'sin_transaction' => true,
				]);
				if (! empty($persistRemito['error'])) {
					throw new \Exception('Error grabando remito ERP: '.$persistRemito['error']);
				}
			}
			// Graba contabilidad
			if (! $omitirContabilidad) {
			$omitirAnitaAsientoMostrador = $omitirSincronizacionAnita
				|| (! $transaccionExterna && PedidoFacturaAnitaDeferSupport::debeDiferir());
			Self::grabaAsientoContable($asientoContable, $puntoventa->empresa_id, $fechaFactura, $vta->id, 
									$detalleContable, $centrocosto_id,
									$moneda_id, $cotizacion, $signo, $cliente->cuentacontable_id,
									substr($venta['codigo'],0,3), $letra, $puntoventa->codigo, $venta['numerocomprobante'],
									$puntoventa->modofacturacion ?? null,
									isset($venta['fechajornada']) ? (string) $venta['fechajornada'] : null,
									$omitirAnitaAsientoMostrador,
									is_array($opcionesEmision) ? $opcionesEmision : null);
			}

			$ret = [
				'factura' => substr($venta['codigo'], 0, 3).' '.$letra.' '.$puntoventa->codigo.'-'.$venta['numerocomprobante'],
				'error' => '',
				'venta_id' => $vta->id,
				'remito_id' => $emiteRemitoMostrador ? (int) ($vta->fresh()->remito_id ?? 0) : 0,
			];

			$forzarSincronizacionAnita = is_array($opcionesEmision)
				&& ! empty($opcionesEmision['forzar_sincronizacion_anita']);
			if ($puntoventa->modofacturacion != 'M' || $this->flGrabaComprobanteDividido || $forzarSincronizacionAnita)
			{
				$deferAnitaMostrador = ! $transaccionExterna
					&& PedidoFacturaAnitaDeferSupport::debeDiferir();
				$deferAnitaTrasCommit = false;
				$modoMinimoAnita = is_array($opcionesEmision)
					&& ! empty($opcionesEmision['anita_modo_minimo']);

				if (! $omitirSincronizacionAnita) {
					$deferAnitaTrasCommit = $transaccionExterna
						&& $modoMinimoAnita
						&& $this->anitaTrasCommitAlFacturarHabilitado($opcionesEmision);
					$deferAnitaAhora = $deferAnitaTrasCommit || $deferAnitaMostrador;

					if ($deferAnitaAhora) {
						$ret['anita_pendiente'] = [
							'venta_id' => (int) $vta->id,
							'puntoventa_codigo' => $puntoventa->codigo,
							'letra' => $letra,
							'puntoventaremito_codigo' => $codigoPuntoventaRemito,
							'numeroremito' => $numeroRemitoGrabado,
							'venta' => $venta,
							'data_cae' => $dataCAE,
							'conceptos_totales' => $conceptosTotales,
							'cuentacorriente' => $cuentacorriente,
							'data_factura' => $dataFactura,
							'signo' => $signo,
							'codigo_tipo_transaccion' => $codigoTipoTransaccion,
							'pedido_id' => 0,
							'numero_orden_venta' => $numeroOrdenventa,
							'codigo_centrocosto' => $codigoCentrocosto,
							'referencia_factura' => $referenciaFactura,
							'empresa_codigo' => $empresa->codigo,
							'modo_minimo_anita' => $modoMinimoAnita,
							'omitir_cuenta_corriente_anita' => $omitirCuentaCorriente,
							'omitir_stkmov_anita' => $omitirStkmovAnita,
							'omitir_numera_anita_fin' => $omitirNumeraAnitaFin,
							'modo_facturacion_puntoventa' => $puntoventa->modofacturacion ?? null,
							'path_sistema' => PedidoFacturaAnitaArchivosSupport::pathSistemaParaSucursal($puntoventa->codigo),
							'ifx_server' => (\App\Support\Ventas\GastronomiaCrown\GastronomiaCrownAnitaBridgeSupport::parametrosEscritura()['ifx_server'] ?? null),
						];
					} else {
						$replicacionAnitaIntentada = true;
						PedidoFacturacionProfiler::etapa('anita_graba_inicio');
						$ifxCrown = $modoMinimoAnita
							? (\App\Support\Ventas\GastronomiaCrown\GastronomiaCrownAnitaBridgeSupport::parametrosEscritura()['ifx_server'] ?? null)
							: null;
						// Graba anita
						$anita = $this->grabaAnitaConReintentoPorDuplicado($puntoventa->codigo, $letra, $codigoPuntoventaRemito, $numeroRemitoGrabado,
									$venta, $dataCAE, $conceptosTotales, $cuentacorriente, $dataFactura, $signo,
									$codigoTipoTransaccion, null,
									true, $numeroOrdenventa, $codigoCentrocosto, $referenciaFactura,
									$empresa->codigo, null, $ifxCrown, $modoMinimoAnita, $omitirCuentaCorriente,
									$omitirStkmovAnita, $omitirNumeraAnitaFin, $puntoventa->modofacturacion ?? null);
						if ($modoMinimoAnita && ! (is_array($anita) && isset($anita['error']))) {
							\App\Support\Ventas\GastronomiaCrown\GastronomiaAnitaResvtaCrownSupport::grabarTrasVenta(
								(int) $vta->id,
								[
									'puntoventa_codigo' => $puntoventa->codigo,
									'codigo_centrocosto' => $codigoCentrocosto,
									'path_sistema' => PedidoFacturaAnitaArchivosSupport::pathSistemaParaSucursal($puntoventa->codigo),
									'ifx_server' => $ifxCrown,
								],
							);
						}

						PedidoFacturacionProfiler::etapa('anita_graba_fin');

						if (isset($anita['error']))
						{
							if ($anita['error'] === 'Errvend') {
								throw new Exception('Error en grabación Anita: el cliente no tiene vendedor asignado.');
							}

							$detalle = trim((string) ($anita['mensaje'] ?? $anita['error'] ?? 'Error desconocido'));
							throw new Exception('Error en grabación Anita: '.$detalle);
						}
					}
				}

				if ($puntoventa->modofacturacion != 'M') {
					if ($omitirSolicitudArcaCae) {
						$ret['cae_pendiente'] = [
							'empresa' => $empresa,
							'codigo_tipo_transaccion' => $codigoTipoTransaccion,
							'tipo_anita' => substr($venta['codigo'], 0, 3),
							'letra' => $letra,
							'puntoventa' => $puntoventa,
							'numero_comprobante' => $numero,
							'fecha_factura' => $fechaFactura,
							'data_cae' => $dataCAE,
							'venta_id' => $vta->id,
							'opciones_emision_arca' => is_array($opcionesEmision) ? $opcionesEmision : [],
						];
					} else {
						$deferVencaeAnita = ! $omitirSincronizacionAnita
							&& ($deferAnitaTrasCommit || $deferAnitaMostrador);
						// Solicita CAE/CAEA en ARCA (último paso del flujo estándar).
						Self::solicitaComprobanteARCA($empresa, $codigoTipoTransaccion, substr($venta['codigo'], 0, 3),
							$letra, $puntoventa, $venta['numerocomprobante'], $fechaFactura, $dataCAE, $vta->id,
							$deferVencaeAnita,
							ArcaWsfeEmisionResiliencia::opcionesTimeoutSoap(is_array($opcionesEmision) ? $opcionesEmision : null),
							false, ! empty($data['omitir_envio_mail_automatico']),
							$this->replicaFacturacionAdministrativaEnAnita() && ! $omitirSincronizacionAnita);
						if ($deferVencaeAnita) {
							$vencaePendiente = $this->armarVencaePendienteDesdeCaePendiente([
								'venta_id' => $vta->id,
								'tipo_anita' => substr($venta['codigo'], 0, 3),
								'letra' => $letra,
								'puntoventa' => $puntoventa,
								'numero_comprobante' => $venta['numerocomprobante'],
							]);
							if ($vencaePendiente !== null) {
								$ret['vencae_pendiente'] = $vencaePendiente;
							}
						}
					}
				}
			}

			// Si tiene orden de venta y es nota de credito anula marca en OV
			if ($ordenventa_id > 0 && $signo == -1)
			{
				// Marca Orden de venta como facturada
				$ordenventa = $this->ordenventaService->anulaMarcaOrdenVentaFacturada($ordenventa_id, 
					substr($venta['codigo'],0,3), $letra, $puntoventa->codigo, $venta['numerocomprobante'], $vta->id);
			}

			// Ferli: la nota devuelve los pares que acredita, hasta lo que la factura había sacado de stock.
			if (EntornoEmpresaSupport::esFerli() && $tipotransaccion->esNotaCredito()) {
				$opcionesNc = is_array($opcionesEmision) ? $opcionesEmision : [];
				\App\Support\Ventas\Ferli\NotaCreditoReabrePedidoOtFerliSupport::alGrabarNc(
					(int) $venta_id,
					abs((float) $totalComprobante),
					$tipotransaccion,
					$opcionesNc,
					(int) $vta->id,
					(string) $fechaFactura
				);
				// ALTAP "Devolución NC" solo si la emisión NO movió stock (NCD suele ser
				// operacionstock=O). En PV de local ya se fuerza ENTRADA → NCD "Credito";
				// volver a grabar ALTAP duplicaba el par (informe x color).
				if (empty($opcionesNc['omitir_movimiento_stock']) && $omitirMovimientoStock) {
					NotaCreditoSinFacturaStockFerliSupport::alGrabarNcSinOrigen(
						(int) $vta->id,
						$dataFactura,
						(string) $fechaFactura,
						$depositoIdEmision,
						(int) $venta_id
					);
				}
				if ((int) $venta_id > 0 && empty($opcionesNc['omitir_movimiento_stock'])) {
					FacturaMostradorStockLoteFerliSupport::devolverSiCorresponde(
						(int) $venta_id,
						(int) $vta->id,
						(string) $fechaFactura
					);
				}
			}

			// Ferli: ND que cancela NC → saca del stock lo que la NC había reingresado.
			$esReversionNdStock = is_array($opcionesEmision)
				&& ! empty($opcionesEmision[NotaDebitoReversionNotaCreditoSupport::FLAG])
				&& $tipotransaccion->esNotaDebito();
			if (EntornoEmpresaSupport::esFerli() && $esReversionNdStock && (int) $venta_id > 0) {
				\App\Support\Ventas\Ferli\NotaCreditoReabrePedidoOtFerliSupport::alGrabarNdReversion(
					(int) $venta_id,
					(int) $vta->id,
					(string) $fechaFactura
				);
			}

			// Tiendanube: NC total sobre FAC del staging → libera cantidades para refacturar
			if ($tipotransaccion->esNotaCredito() && (int) $venta_id > 0) {
				$opcionesNcTn = is_array($opcionesEmision) ? $opcionesEmision : [];
				\App\Support\Ventas\Tiendanube\NotaCreditoReabreTiendanubePedidoSupport::alGrabarNc(
					(int) $venta_id,
					abs((float) $totalComprobante),
					$tipotransaccion,
					$opcionesNcTn,
					(int) $vta->id
				);
			}

			// Facturación Local: NC de mostrador sobre FAC del POS Local → devolución de cobranza.
			// No-op si la FAC no es Local (AGG / El Bierzo / gastronomía / estacionamiento intactos).
			if ($tipotransaccion->esNotaCredito() && (int) $venta_id > 0) {
				app(\App\Services\Ventas\FacturacionLocal\FacturacionLocalCobranzaService::class)
					->revertirCobranzaFacSiMostradorNc(
						(int) $venta_id,
						$vta,
						is_array($opcionesEmision) ? $opcionesEmision : null
					);
			}

			if (! $transaccionExterna) {
				DB::commit();
				$commitRealizado = true;
			}

			// El Bierzo: NC de mostrador apaga «Emite NC». La NCP/NCL de descuento en cobranza no.
			if ($tipotransaccion->esNotaCredito() && ! $this->esEmisionPos($data)
				&& ! $this->esOrigenHuecoArca($data)
				&& empty($data[NotaCreditoPercepcionIibbSupport::FLAG_NCP])
			) {
				try {
					NotaCreditoClienteAprobacionSupport::revocarTrasEmitirSiCorresponde((int) $cliente->id);
				} catch (\Throwable $e) {
					Log::warning('facturacion.nc.revocar_emite_nc_cliente', [
						'cliente_id' => (int) $cliente->id,
						'venta_id' => (int) ($ret['venta_id'] ?? ($vta->id ?? 0)),
						'mensaje' => $e->getMessage(),
					]);
				}
			}

			if (! $transaccionExterna && PedidoFacturaAnitaDeferSupport::debeDiferir()
				&& (! empty($ret['anita_pendiente']) || ! empty($ret['vencae_pendiente']))) {
				PedidoFacturaAnitaDeferSupport::programar(
					(int) ($ret['venta_id'] ?? 0),
					is_array($ret['anita_pendiente'] ?? null) ? $ret['anita_pendiente'] : null,
					is_array($ret['vencae_pendiente'] ?? null) ? $ret['vencae_pendiente'] : null,
					'mostrador',
				);
				$anitaDiferidaProgramada = true;
				unset($ret['anita_pendiente'], $ret['vencae_pendiente']);
			}

			return $ret;
		} catch (\Exception $e) {
			// Ya confirmado: no hay nada que revertir ni borrar en Anita. Se informa éxito con aviso.
			if ($commitRealizado) {
				return $this->respuestaTrasErrorPostCommit(
					$e,
					isset($ret) && is_array($ret) ? $ret : [],
					$anitaDiferidaProgramada,
					'grabaFacturaERP'
				);
			}

			$omitirContabilidadAnita = $omitirContabilidad
				|| (is_array($opcionesEmision) && ! empty($opcionesEmision['anita_modo_minimo']));
			$this->revertirVentaEnAnitaSiGrabada(
				$venta,
				$letra,
				$puntoventa,
				$empresa,
				$omitirSincronizacionAnita,
				$replicacionAnitaIntentada,
				$omitirContabilidadAnita,
			);

			if (! $transaccionExterna) {
				DB::rollback();

				return $this->errorFacturacionParaOperador($e);
			}

			throw $e;
		}
	}

	/**
	 * La transacción ya se confirmó (el comprobante existe en el ERP y en ARCA) y falló un paso posterior.
	 * No se revierte ni se borra en Anita: se devuelve éxito con aviso para que el operador no reintente
	 * y duplique el comprobante. Si la réplica diferida a Anita no llegó a encolarse, se intenta acá.
	 *
	 * @param  array<string, mixed>  $ret  Respuesta de éxito armada antes del commit.
	 * @return array<string, mixed>
	 */
	private function respuestaTrasErrorPostCommit(\Throwable $e, array $ret, bool $anitaProgramada, string $contexto): array
	{
		Log::critical('facturacion.error_post_commit', [
			'contexto' => $contexto,
			'venta_id' => (int) ($ret['venta_id'] ?? 0),
			'factura' => $ret['factura'] ?? null,
			'mensaje' => $e->getMessage(),
			'origen' => basename($e->getFile()).':'.$e->getLine(),
		]);

		$anitaPendiente = is_array($ret['anita_pendiente'] ?? null) ? $ret['anita_pendiente'] : null;
		$vencaePendiente = is_array($ret['vencae_pendiente'] ?? null) ? $ret['vencae_pendiente'] : null;
		$replicaEncolada = true;
		if (! $anitaProgramada && ($anitaPendiente !== null || $vencaePendiente !== null)) {
			try {
				PedidoFacturaAnitaDeferSupport::programar(
					(int) ($ret['venta_id'] ?? 0),
					$anitaPendiente,
					$vencaePendiente,
					'mostrador',
				);
			} catch (\Throwable $ex) {
				$replicaEncolada = false;
				Log::critical('facturacion.error_post_commit.anita_no_encolada', [
					'contexto' => $contexto,
					'venta_id' => (int) ($ret['venta_id'] ?? 0),
					'factura' => $ret['factura'] ?? null,
					'mensaje' => $ex->getMessage(),
				]);
			}
		}
		unset($ret['anita_pendiente'], $ret['vencae_pendiente']);

		$ret['error'] = '';
		$ret['aviso_caea'] = $this->mensajeAvisoPostCommit(isset($ret['factura']) ? (string) $ret['factura'] : null, $replicaEncolada);

		return $ret;
	}

	private function mensajeAvisoPostCommit(?string $factura, bool $replicaAnitaEncolada = true): string
	{
		$texto = 'El comprobante'.($factura ? ' '.$factura : '').' quedó emitido, pero un paso posterior falló y se registró para sistemas. No lo emita de nuevo.';
		if (! $replicaAnitaEncolada) {
			$texto .= ' Falta replicarlo en Anita: avise a sistemas.';
		}

		return $texto;
	}

	/**
	 * Elimina en Informix (Anita) un comprobante ya replicado, p. ej. si falla un paso posterior en gastronomía.
	 *
	 * @param  array<string, mixed>|null  $ventaArray  Datos de venta armados en grabaFacturaERP.
	 */
	public function revertirVentaEnAnitaSiGrabada(
		?array $ventaArray,
		string $letra,
		$puntoventa,
		$empresa,
		bool $omitirSincronizacionAnita = false,
		bool $replicacionAnitaIntentada = false,
		bool $omitirContabilidadAnita = false,
	): void {
		if ($omitirSincronizacionAnita || ! $replicacionAnitaIntentada || ! is_array($ventaArray)) {
			return;
		}

		if (! $puntoventa) {
			return;
		}
		if (PedidoFacturaAnitaArchivosSupport::esPuntoVentaDivision((int) ($puntoventa->id ?? 0))) {
			$this->flGrabaComprobanteDividido = true;
		}
		if (($puntoventa->modofacturacion ?? '') === 'M' && ! $this->debeReplicarAnitaVillafrancaAunqueModoManual($puntoventa)) {
			return;
		}

		$codigo = trim((string) ($ventaArray['codigo'] ?? ''));
		if ($codigo === '') {
			return;
		}

		self::borraAnita(
			substr($codigo, 0, 3),
			$letra,
			$puntoventa->codigo,
			$ventaArray['numerocomprobante'],
			$empresa->codigo,
			$omitirContabilidadAnita,
			$puntoventa->modofacturacion ?? null,
		);
	}

	/**
	 * Elimina en Anita el comprobante asociado a una venta del ERP (rollback tras emisión gastronomía).
	 */
	public function borraAnitaDesdeVenta(\App\Models\Ventas\Venta $venta, bool $omitirContabilidadAnita = true): void
	{
		$codigo = trim((string) ($venta->codigo ?? ''));
		if ($codigo === '') {
			return;
		}

		$puntoventa = $this->puntoventaRepository->find($venta->puntoventa_id);
		if (! $puntoventa) {
			return;
		}
		if (PedidoFacturaAnitaArchivosSupport::esPuntoVentaDivision((int) $puntoventa->id)) {
			$this->flGrabaComprobanteDividido = true;
		}
		if (($puntoventa->modofacturacion ?? '') === 'M' && ! $this->debeReplicarAnitaVillafrancaAunqueModoManual($puntoventa)) {
			return;
		}

		$empresa = Empresa::query()->find($puntoventa->empresa_id);
		if (! $empresa) {
			return;
		}

		$letra = 'Z';
		if ($venta->condicioniva_id) {
			$condicioniva = $this->condicionivaRepository->find($venta->condicioniva_id);
			if ($condicioniva) {
				$letra = (string) $condicioniva->letra;
			}
		}

		$prevIfx = $this->anitaIfxServerComprobante;
		if (\App\Support\Configuracion\EntornoEmpresaSupport::esCrown()) {
			$bridge = \App\Support\Ventas\GastronomiaCrown\GastronomiaCrownAnitaBridgeSupport::parametrosEscrituraDesdeVenta($venta);
			if ($bridge !== null) {
				$this->anitaIfxServerComprobante = $bridge['ifx_server'];
			}
		}
		try {
			self::borraAnita(
				substr($codigo, 0, 3),
				$letra,
				$puntoventa->codigo,
				$venta->numerocomprobante,
				$empresa->codigo,
				$omitirContabilidadAnita,
				$puntoventa->modofacturacion ?? null,
			);
		} finally {
			$this->anitaIfxServerComprobante = $prevIfx;
		}
	}

	/**
	 * Replica en Informix un comprobante gastronomía ya grabado en el ERP (backfill / reparación).
	 *
	 * @param  array<string, mixed>  $ventaArray
	 * @param  array<string, mixed>  $dataCAE
	 * @param  list<array<string, mixed>>  $conceptosTotales
	 * @param  list<array<string, mixed>>  $dataFactura
	 * @return array{error: string, mensaje?: string}|string
	 */
	public function replicarVentaGastronomiaEnAnita(
		array $ventaArray,
		array $dataCAE,
		array $conceptosTotales,
		array $dataFactura,
		$puntoventa,
		$empresa,
		string $letra,
		string $codigoTipoTransaccion,
		float $signo,
		float $descuentoPie = 0.,
		bool $modoMinimoAnita = true,
		bool $sinCuentaCorrienteAnita = true,
		bool $omitirStkmovAnita = false,
	) {
		if (! $this->replicaVentaAdministrativaEnAnita()) {
			return [];
		}

		$this->descuentoPie = $descuentoPie;

		$fechaVencimiento = $ventaArray['fecha'] ?? date('Y-m-d');
		$cuentacorriente = [[
			'fechavencimiento' => $fechaVencimiento,
			'total' => abs((float) ($ventaArray['total'] ?? 0)),
		]];

		$ifxCrown = $modoMinimoAnita
			? (\App\Support\Ventas\GastronomiaCrown\GastronomiaCrownAnitaBridgeSupport::parametrosEscritura()['ifx_server'] ?? null)
			: null;

		return $this->grabaAnitaConReintentoPorDuplicado(
			$puntoventa->codigo,
			$letra,
			0,
			0,
			$ventaArray,
			$dataCAE,
			$conceptosTotales,
			$cuentacorriente,
			$dataFactura,
			$signo,
			$codigoTipoTransaccion,
			null,
			true,
			0,
			0,
			'',
			$empresa->codigo,
			null,
			$ifxCrown,
			$modoMinimoAnita,
			$sinCuentaCorrienteAnita,
			$omitirStkmovAnita,
			false,
			$puntoventa->modofacturacion ?? null,
		);
	}

	/**
	 * Valores en orden de columnas Informix para LOAD FROM (modo mínimo gastronomía / AGG).
	 * Misma semántica que grabaAnita() para venta + vengrav + vencae.
	 *
	 * @param  array<string, mixed>  $venta
	 * @param  array<string, mixed>  $dataCAE
	 * @param  list<array<string, mixed>>  $conceptostotales
	 * @return array{
	 *   venta: list<int|float|string>,
	 *   vengrav: list<list<int|float|string>>,
	 *   vencae: ?list<int|float|string>
	 * }
	 */
	public function construirFilasUnlGastronomiaModoMinimo(
		$puntoventaCodigo,
		string $letra,
		array $venta,
		array $dataCAE,
		array $conceptostotales,
		string $codigoTipoTransaccion,
		string $empresaCodigo,
		?string $modoFacturacionPuntoventa = null,
		bool $sinCuentaCorrienteAnita = true,
		?string $cae = null,
		?string $fechavencimientocae = null,
	): array {
		\App\Support\Ventas\Gastronomia\GastronomiaAnitaVenGravadoSupport::aplicarCortesiaMinimaEnPayloadAnita($venta, $dataCAE);

		$cliente = $this->clienteQuery->traeClienteporId($venta['cliente_id']);
		$codigoCliente = '';
		$zonavta_id = $provincia_id = $subzonavta_id = 0;
		$codigopostal = '';
		$numerodocumento = '';
		$nombre = '';
		$domicilio = '';
		if ($cliente) {
			$codigoCliente = $cliente->codigo;
			$zonavta_id = $cliente->zonavta_id;
			$provincia_id = $cliente->provincia_id;
			$subzonavta_id = $cliente->subzonavta_id;
			$codigopostal = $cliente->codigopostal;
			$numerodocumento = $cliente->numerodocumento;
			$nombre = $cliente->nombre;
			$domicilio = $cliente->domicilio;
		} else {
			if (isset($venta['nombrecliente'])) {
				$nombre = $venta['nombrecliente'];
			}
			if (isset($venta['documentocliente'])) {
				$domicilio = $numerodocumento = $venta['documentocliente'];
			}
		}

		$totalIngBruto2 = $totalIngBruto1 = $totalPercepcionIva = 0;
		$totalDescuento = $porcentajeDescuento = 0;
		$totalImpuestoInterno = 0;
		$totalPercNoCateg = PercepcionNoCategorizadoSupport::importeDesdeConceptos($conceptostotales);
		foreach ($conceptostotales as $concepto) {
			if (array_key_exists('jurisdiccion', $concepto) && $concepto['jurisdiccion'] != null) {
				if ($concepto['jurisdiccion'] == '902') {
					$totalIngBruto1 += $concepto['importe'];
				} else {
					$totalIngBruto2 += $concepto['importe'];
				}
			}
			if (strpos($concepto['concepto'], 'Percepcion IVA') !== false) {
				$totalPercepcionIva += $concepto['importe'];
			}
			if (strpos($concepto['concepto'], 'Descuento Gral') !== false) {
				$totalDescuento += $concepto['importe'];
				$porcentajeDescuento = $concepto['tasa'];
			}
			if (strpos($concepto['concepto'], 'Impuesto Interno') !== false) {
				$totalImpuestoInterno += $concepto['importe'];
			}
		}
		$this->alinearIvaCabeceraAnitaDesdeConceptos($dataCAE, $conceptostotales, $venta);

		$vendedor = $this->codigoVendedorAnitaParaGraba($venta, $cliente);
		$cobrador = $this->codigoCobradorAnitaParaGraba($cliente);
		$codigoZonavta = Zonavta::codigoAnitaDesdeId($zonavta_id ? (int) $zonavta_id : null);
		$codigoSubzona = (int) ($subzonavta_id ?: 0);
		// POS gastronomía: domicilio. Este método es solo modo mínimo gastro.
		$codigoZonamult = ClienteAnitaZonamultSupport::codigoDesdeProvinciaId(
			$provincia_id ? (int) $provincia_id : null
		);
		$empresa = $dataCAE['codigoempresa'];
		$tipoErpVenta = substr((string) ($venta['codigo'] ?? ''), 0, 3);
		$tipoVentaAnita = KandikoAnitaVentaTipoSupport::tipoVentaAnitaBridge(
			$tipoErpVenta,
			(string) $puntoventaCodigo,
			$empresa,
			$modoFacturacionPuntoventa,
		);
		$exento = $dataCAE['exento'] + $dataCAE['nogravado'];

		$nombreLocalidad = isset($cliente->localidades->nombre) ? $cliente->localidades->nombre : '';
		$nombreProvincia = isset($cliente->provincias->nombre) ? $cliente->provincias->nombre : '';

		$condicionventa = $venta['condicionventa_id'] != '' ? $venta['condicionventa_id'] : 0;

		$condicionivaId = null;
		if (! empty($venta['condicioniva_id'])) {
			$condicionivaId = (int) $venta['condicioniva_id'];
		} elseif ($cliente && isset($cliente->condicioniva_id)) {
			$condicionivaId = (int) $cliente->condicioniva_id;
		}
		$venCondIvaCli = $this->codigoCondicionIvaAnitaDesdeErpId($condicionivaId, $letra);
		$venCtaCte = $sinCuentaCorrienteAnita ? 'N' : 'S';

		$filaVenta = [
			str_pad($codigoCliente, 6, '0', STR_PAD_LEFT),
			$tipoVentaAnita,
			$letra,
			$puntoventaCodigo,
			$venta['numerocomprobante'],
			date('Ymd', strtotime($venta['fecha'])),
			date('Ymd', strtotime($venta['fechajornada'])),
			$exento,
			$dataCAE['gravado'],
			0,
			0,
			$totalImpuestoInterno,
			0,
			$totalIngBruto2,
			0,
			$totalPercNoCateg,
			$dataCAE['iva'],
			$totalPercepcionIva,
			abs($venta['total']),
			abs($totalDescuento),
			$porcentajeDescuento,
			0,
			$venta['moneda_id'],
			$venta['cotizacion'],
			0,
			0,
			0,
			$codigoZonavta,
			$codigoSubzona,
			$codigoZonamult,
			$vendedor,
			$cobrador,
			$condicionventa,
			0,
			$nombre,
			$domicilio,
			$nombreLocalidad,
			$nombreProvincia,
			$codigopostal,
			$numerodocumento,
			$venCondIvaCli,
			$venCtaCte,
			$this->nombreUsuarioAnitaParaGraba($venta),
			'ERP',
			date_format(Carbon::now(), 'Ymd'),
			' ',
			0,
			0,
			0,
			$totalIngBruto1,
			0,
		];

		if (config('app.empresa') == 'AGG') {
			$filaVenta[] = $empresaCodigo;
		}

		$filasVengrav = [];
		foreach ($conceptostotales as $concepto) {
			if (! IvaVentasDesgloseSupport::esConceptoIvaLiquidado((string) ($concepto['concepto'] ?? ''))) {
				continue;
			}
			$filasVengrav[] = [
				$tipoVentaAnita,
				$letra,
				$puntoventaCodigo,
				$venta['numerocomprobante'],
				AnitaVengravCodigoTasaSupport::resolver(
					$concepto['codigo'] ?? null,
					$concepto['codigoarca'] ?? null,
					(float) ($concepto['tasa'] ?? 0),
				),
				$concepto['baseimponible'],
				$concepto['importe'],
				0,
				$concepto['tasa'],
			];
		}

		$filaVencae = null;
		$caeTrim = trim((string) ($cae ?? ''));
		if ($caeTrim !== '' && $fechavencimientocae !== null && trim((string) $fechavencimientocae) !== '') {
			$filaVencae = [
				$tipoVentaAnita,
				$letra,
				$puntoventaCodigo,
				$venta['numerocomprobante'],
				$caeTrim,
				date('Ymd', strtotime((string) $fechavencimientocae)),
			];
		}

		return [
			'venta' => $filaVenta,
			'vengrav' => $filasVengrav,
			'vencae' => $filaVencae,
		];
	}

	/**
	 * Escritura Anita con validación de respuesta; devuelve array de error o null si OK.
	 *
	 * @return array{error: string, mensaje: string}|null
	 */
	private function apiCallAnitaEscritura(ApiAnita $apiAnita, array $payload, string $contexto): ?array
	{
		try {
			$apiAnita->apiCallEscritura($payload, $contexto, 'facturacion.anita_bridge.fallo');

			return null;
		} catch (\RuntimeException $e) {
			return ['error' => 'Error', 'mensaje' => $e->getMessage()];
		}
	}

	/**
	 * Código ven_cond_iva_cli / clim_cond_iva en Informix (mismo criterio que ClienteRepository::setCamposAnita).
	 */
	private function codigoCondicionIvaAnitaDesdeErpId(?int $condicionivaId, string $letra = ''): string
	{
		switch ((string) ($condicionivaId ?? '')) {
			case '1':
				return '0';
			case '3':
				return '3';
			case '2':
			case '5':
				return '4';
			case '4':
				return '5';
			case '6':
				return '6';
			case '7':
				return '8';
			default:
				return $letra === 'A' ? '0' : '3';
		}
	}

	/**
	 * ven_usuario / usuarioalta en Anita: sesión HTTP o usuario_id de la venta (cola, CLI).
	 */
	private function nombreUsuarioAnita(?int $usuarioId = null): string
	{
		$usuario = Auth::user();
		if ($usuario !== null) {
			$nombre = trim((string) ($usuario->nombre ?? ''));
			if ($nombre !== '') {
				return $nombre;
			}
		}

		if ($usuarioId !== null && $usuarioId > 0) {
			$nombre = trim((string) (Usuario::query()->whereKey($usuarioId)->value('nombre') ?? ''));
			if ($nombre !== '') {
				return $nombre;
			}
		}

		return 'ERP';
	}

	/**
	 * @param  array<string, mixed>  $venta
	 */
	private function nombreUsuarioAnitaParaGraba(array $venta): string
	{
		$usuarioId = isset($venta['usuario_id']) ? (int) $venta['usuario_id'] : null;

		return $this->nombreUsuarioAnita($usuarioId > 0 ? $usuarioId : null);
	}

	// Graba factura en Anita
	/**
	 * Réplica en Anita de una venta ya grabada en el ERP (admin / PV manual incluido).
	 * No borra la venta del ERP. Si Anita ya tiene la cabecera, devuelve ok con ya_en_anita.
	 *
	 * @return array{ok:bool, codigo:string, monto:float, cobrado:float, ya_en_anita?:bool, error:?string}
	 */
	public function replicarVentaErpEnAnita(int $ventaId): array
	{
		$venta = Venta::query()->with(['puntoventas', 'tipotransacciones', 'condicionivas'])->find($ventaId);
		if ($venta === null) {
			return ['ok' => false, 'codigo' => '', 'monto' => 0.0, 'cobrado' => 0.0, 'error' => 'No está la venta '.$ventaId.'.'];
		}

		$codigo = trim((string) $venta->codigo);
		$tipoPrefijo = strtoupper(substr($codigo, 0, 3));
		if ($codigo === '' || ! preg_match('/^[A-Z]{3}\b/', $codigo)) {
			return ['ok' => false, 'codigo' => $codigo, 'monto' => 0.0, 'cobrado' => 0.0, 'error' => 'Código de comprobante inválido.'];
		}

		$letra = '';
		if (preg_match('/\s+([A-Z])(?:[\s\-]|$)/', $codigo, $m)) {
			$letra = $m[1];
		} elseif ($venta->condicionivas && trim((string) ($venta->condicionivas->letra ?? '')) !== '') {
			$letra = (string) $venta->condicionivas->letra;
		}
		$puntoventa = $venta->puntoventas;
		$sucursal = $puntoventa ? (string) $puntoventa->codigo : '';
		$numero = (int) $venta->numerocomprobante;
		$monto = round(abs((float) $venta->total), 2);
		if ($letra === '' || $sucursal === '' || $numero <= 0 || $monto < 0.01) {
			return ['ok' => false, 'codigo' => $codigo, 'monto' => $monto, 'cobrado' => 0.0, 'error' => 'Falta letra, sucursal o importe.'];
		}

		$tipo = $venta->tipotransacciones
			?: DB::table('tipotransaccion')->where('id', (int) $venta->tipotransaccion_id)->first();
		$cliente = DB::table('cliente')->where('id', (int) $venta->cliente_id)->first();
		$empresaCodigo = (string) DB::table('puntoventa as pv')
			->join('empresa as e', 'e.id', '=', 'pv.empresa_id')
			->where('pv.id', (int) $venta->puntoventa_id)
			->value('e.codigo');
		if ($tipo === null || $cliente === null || $empresaCodigo === '') {
			return ['ok' => false, 'codigo' => $codigo, 'monto' => $monto, 'cobrado' => 0.0, 'error' => 'Falta tipo, cliente o empresa.'];
		}

		$conceptostotales = [];
		foreach (DB::table('venta_impuesto')->where('venta_id', $ventaId)->orderBy('id')->get() as $imp) {
			$concepto = [
				'concepto' => (string) $imp->concepto,
				'baseimponible' => (float) $imp->baseimponible,
				'tasa' => (float) $imp->tasa,
				'importe' => (float) $imp->importe,
				'impuesto_id' => $imp->impuesto_id,
			];
			// Percepción IIBB: sin provincia y jurisdicción, Anita no graba venibr ni ven_perc_ing_bruto
			// y la réplica sale sin error pero incompleta (incidente NCD 3867/3869, 26/11/2026).
			$provinciaIdLinea = (int) ($imp->provincia_id ?? 0);
			if ($provinciaIdLinea > 0) {
				$concepto['provincia_id'] = $provinciaIdLinea;
				$concepto['jurisdiccion'] = (int) (DB::table('provincia')->where('id', $provinciaIdLinea)->value('jurisdiccion') ?? 0);
			}
			$conceptostotales[] = $concepto;
		}

		$lineas = [];
		foreach (DB::table('venta_emision')->where('venta_id', $ventaId)->orderBy('numeroitem')->get() as $item) {
			$detalle = str_replace(["'", '\\'], ' ', (string) $item->detalle);
			$linea = [
				'cantidad' => (float) $item->cantidad,
				'precio' => (float) $item->precio,
				'descuento' => (float) $item->descuento,
				'impuesto_id' => (int) $item->impuesto_id,
				'incluyeimpuesto' => (string) ($item->incluyeimpuesto ?: 'N'),
				'detalle' => $detalle,
				'descripcion' => $detalle,
				'omitir_stkmov_anita' => true,
			];
			$articuloId = (int) ($item->articulo_id ?? 0);
			if ($articuloId > 0) {
				$sku = (string) (DB::table('articulo')->where('id', $articuloId)->value('sku') ?? '');
				$linea['articulo_id'] = $articuloId;
				$linea['sku'] = $sku !== '' ? $sku : 'texto';
				$linea['categoria'] = '';
			}
			$lineas[] = $linea;
		}

		$vencimiento = (string) (DB::table('cliente_cuentacorriente')
			->where('venta_id', $ventaId)
			->where('total', '>', 0)
			->orderBy('id')
			->value('fechavencimiento') ?: $venta->fecha);
		$cuentacorriente = [[
			'fechavencimiento' => $vencimiento,
			'total' => $monto,
		]];

		$cobrado = round((float) DB::table('cliente_cuentacorriente_aplicacion as a')
			->join('cliente_cuentacorriente as cc', 'cc.id', '=', 'a.cliente_cuentacorriente_id')
			->where('cc.venta_id', $ventaId)
			->where('cc.total', '>', 0)
			->where('a.total', '<', 0)
			->sum(DB::raw('ABS(a.total)')), 2);
		if ($cobrado > $monto) {
			$cobrado = $monto;
		}

		$fecha = $venta->fecha instanceof \DateTimeInterface
			? $venta->fecha->format('Y-m-d')
			: (string) $venta->fecha;
		$fechajornada = $venta->fechajornada instanceof \DateTimeInterface
			? $venta->fechajornada->format('Y-m-d')
			: (string) ($venta->fechajornada ?: $fecha);
		$payloadVenta = [
			'fecha' => $fecha,
			'fechajornada' => $fechajornada,
			'cliente_id' => (int) $venta->cliente_id,
			'numerocomprobante' => $numero,
			'codigo' => $codigo,
			'total' => $monto,
			'moneda_id' => (int) $venta->moneda_id,
			'cotizacion' => ((float) $venta->cotizacion) > 0 ? (float) $venta->cotizacion : 1,
			'leyenda' => str_replace(["'", '\\'], ' ', (string) $venta->leyenda),
			'descuento' => (float) $venta->descuento,
			'descuentointegrado' => (string) ($venta->descuentointegrado ?: ' '),
			'usuario_id' => (int) $venta->usuario_id,
			'vendedor_id' => (int) ($venta->vendedor_id ?? 0),
			'condicioniva_id' => (int) $venta->condicioniva_id,
			'nombre' => (string) $venta->nombre,
			'nroinscripcion' => (string) $venta->nroinscripcion,
			'domicilio' => (string) $venta->domicilio,
			'condicionventa_id' => (int) ($venta->condicionventa_id ?? 0),
			'transporte_id' => $venta->transporte_id,
			'cae' => $venta->cae,
			'fechavencimientocae' => $venta->fechavencimientocae,
		];
		$dataCAE = [
			'codigoempresa' => $empresaCodigo,
			'gravado' => \App\Support\Ventas\Gastronomia\GastronomiaAnitaVenGravadoSupport::gravadoDesdeConceptosTotales($conceptostotales, $monto),
			'iva' => (float) $this->impuestoService->buscaValor($conceptostotales, 'concepto', 'Iva ', 'importe'),
			'exento' => (float) $this->impuestoService->buscaValor($conceptostotales, 'concepto', 'Exento', 'importe'),
			'nogravado' => (float) $this->impuestoService->buscaValor($conceptostotales, 'concepto', 'No Gravado', 'importe'),
			'items' => $lineas,
		];
		if (trim((string) ($venta->cae ?? '')) !== '') {
			$dataCAE['cae'] = (string) $venta->cae;
			$dataCAE['fechavencimientocae'] = (string) ($venta->fechavencimientocae ?? '');
		}

		$signoTipo = strtoupper((string) (is_object($tipo) ? ($tipo->signo ?? 'S') : 'S'));
		$signo = $signoTipo === 'R' ? -1. : 1.;
		$modoPv = (string) ($puntoventa->modofacturacion ?? 'M');
		$codigoTipo = (string) (is_object($tipo) ? ($tipo->codigo ?? $tipoPrefijo) : $tipoPrefijo);
		// Admin Crown: IFX default del .env (acncadmin). No heredar CIP/cncadmin de jornada gastro.
		$ifxServer = trim((string) config('anita.ifx_server', 'acncadmin'));
		if ($ifxServer === '') {
			$ifxServer = 'acncadmin';
		}

		$grabar = function () use (
			$sucursal, $letra, $payloadVenta, $dataCAE, $conceptostotales, $cuentacorriente, $lineas,
			$signo, $codigoTipo, $modoPv, $ifxServer
		) {
			return $this->grabaAnita(
				$sucursal,
				$letra,
				0,
				0,
				$payloadVenta,
				$dataCAE,
				$conceptostotales,
				$cuentacorriente,
				$lineas,
				$signo,
				$codigoTipo,
				0,
				false,
				0,
				0,
				'',
				null,
				$ifxServer,
				false,
				false,
				true,
				true,
				$modoPv
			);
		};

		$anita = $grabar();
		if (is_array($anita) && isset($anita['error'])) {
			$msg = (string) ($anita['mensaje'] ?? $anita['error']);
			if ($this->esErrorDuplicadoComprobanteEnAnita($msg)) {
				// Huérfana parcial (p. ej. venta sin climov): limpiar en acncadmin y regrabar.
				$prevIfx = $this->anitaIfxServerComprobante;
				$this->anitaIfxServerComprobante = $ifxServer;
				try {
					$this->borraAnita($tipoPrefijo, $letra, $sucursal, $numero, $empresaCodigo, true, $modoPv);
				} finally {
					$this->anitaIfxServerComprobante = $prevIfx;
				}
				$anita = $grabar();
				if (is_array($anita) && isset($anita['error'])) {
					$msg2 = (string) ($anita['mensaje'] ?? $anita['error']);
					if ($this->esErrorDuplicadoComprobanteEnAnita($msg2)) {
						return [
							'ok' => true,
							'codigo' => $codigo,
							'monto' => $monto,
							'cobrado' => $cobrado,
							'ya_en_anita' => true,
							'error' => null,
						];
					}

					return [
						'ok' => false,
						'codigo' => $codigo,
						'monto' => $monto,
						'cobrado' => $cobrado,
						'error' => $msg2,
					];
				}
			} else {
				$prevIfx = $this->anitaIfxServerComprobante;
				$this->anitaIfxServerComprobante = $ifxServer;
				try {
					$this->borraAnita($tipoPrefijo, $letra, $sucursal, $numero, $empresaCodigo, true, $modoPv);
				} finally {
					$this->anitaIfxServerComprobante = $prevIfx;
				}

				return [
					'ok' => false,
					'codigo' => $codigo,
					'monto' => $monto,
					'cobrado' => $cobrado,
					'error' => $msg,
				];
			}
		}

		if ($cobrado > 0.009) {
			$estado = $cobrado >= $monto - 0.02 ? 'C' : 'I';
			$clienteAnita = str_pad(ltrim((string) $cliente->codigo, '0'), 6, '0', STR_PAD_LEFT);
			$api = new ApiAnita();
			$payloadClimov = [
				'acc' => 'update',
				'tabla' => 'climov',
				'sistema' => 'ventas',
				'valores' => "cliv_t_cobrado = '".$cobrado."', cliv_estado = '".$estado."'",
				'whereArmado' => " WHERE cliv_tipo = '".$tipoPrefijo."' AND cliv_letra = '".$letra."'"
					.' AND cliv_sucursal = '.(int) $sucursal
					.' AND cliv_nro = '.$numero
					." AND cliv_cliente = '".$clienteAnita."' ",
				'ifx_server' => $ifxServer,
				'path_sistema' => (string) config('anita.bdd_path', '/usr2/casino'),
			];
			$api->apiCallEscritura($payloadClimov, 'climov cobrado '.$tipoPrefijo.' '.$numero);
		}

		return ['ok' => true, 'codigo' => $codigo, 'monto' => $monto, 'cobrado' => $cobrado, 'error' => null];
	}

	/**
	 * Réplica de una NDR ya emitida en un punto de venta manual.
	 * Graba venta y climov. El cobrado queda en lo que el ERP ya aplicó,
	 * para que la deuda de Anita coincida con la cuenta corriente.
	 *
	 * @return array{ok:bool, codigo:string, monto:float, cobrado:float, error:?string}
	 */
	public function replicarNotaDebitoManualEnAnita(int $ventaId): array
	{
		$venta = Venta::query()->find($ventaId);
		if ($venta === null) {
			return ['ok' => false, 'codigo' => '', 'monto' => 0.0, 'cobrado' => 0.0, 'error' => 'No está la venta '.$ventaId.'.'];
		}

		$codigo = (string) $venta->codigo;
		if (! str_starts_with($codigo, 'NDR ')) {
			return ['ok' => false, 'codigo' => $codigo, 'monto' => 0.0, 'cobrado' => 0.0, 'error' => 'No es una nota de débito NDR.'];
		}

		return $this->replicarVentaErpEnAnita($ventaId);
	}

	public function grabaAnita($puntoventa, $letra, $puntoventaremito, $numeroremito, $venta, 
								$dataCAE, $conceptostotales, $cuentacorriente, $datatalle, $signo, 
								$codigoTipoTransaccion, $pedido_id,
								$flGrabaStock, $numeroOrdenventa, $codigoCentrocosto, $referenciaFactura, 
								$servidor = null, $ifx_server = null, bool $modoMinimoAnita = false,
								bool $sinCuentaCorrienteAnita = false, bool $omitirStkmovAnita = false,
								bool $omitirNumeraAnitaFin = false, ?string $modoFacturacionPuntoventa = null)
	{
		$prevIfx = $this->anitaIfxServerComprobante;
		$ifxTrim = is_string($ifx_server) ? trim($ifx_server) : '';
		if ($ifxTrim !== '') {
			$this->anitaIfxServerComprobante = $ifxTrim;
		} elseif ($modoMinimoAnita && \App\Support\Configuracion\EntornoEmpresaSupport::esCrown()) {
			$bridge = \App\Support\Ventas\GastronomiaCrown\GastronomiaCrownAnitaBridgeSupport::parametrosEscritura();
			if ($bridge !== null) {
				$this->anitaIfxServerComprobante = $bridge['ifx_server'];
			}
		}

		try {
			return $this->grabaAnitaBody(
				$puntoventa, $letra, $puntoventaremito, $numeroremito, $venta,
				$dataCAE, $conceptostotales, $cuentacorriente, $datatalle, $signo,
				$codigoTipoTransaccion, $pedido_id,
				$flGrabaStock, $numeroOrdenventa, $codigoCentrocosto, $referenciaFactura,
				$servidor, $ifx_server, $modoMinimoAnita,
				$sinCuentaCorrienteAnita, $omitirStkmovAnita,
				$omitirNumeraAnitaFin, $modoFacturacionPuntoventa
			);
		} finally {
			$this->anitaIfxServerComprobante = $prevIfx;
		}
	}

	/**
	 * ven_impuesto1 / comp_iva: siempre desde conceptos de IVA liquidado.
	 * Un data_cae.iva contaminado (p. ej. stripos «Iva» + «Percepcion IVA») no debe ir a Anita.
	 *
	 * @param  array<string, mixed>  $dataCAE
	 * @param  list<array<string, mixed>>  $conceptostotales
	 * @param  array<string, mixed>  $venta
	 */
	private function alinearIvaCabeceraAnitaDesdeConceptos(array &$dataCAE, array $conceptostotales, array $venta): void
	{
		$ivaLiquidado = IvaVentasDesgloseSupport::importeIvaLiquidadoDesdeConceptos($conceptostotales);
		$ivaPayload = round((float) ($dataCAE['iva'] ?? 0), 2);
		if (abs($ivaPayload - $ivaLiquidado) >= 0.02) {
			Log::warning('facturacion.anita.iva_cabecera_corregido', [
				'codigo' => (string) ($venta['codigo'] ?? ''),
				'numero' => $venta['numerocomprobante'] ?? null,
				'iva_payload' => $ivaPayload,
				'iva_conceptos' => $ivaLiquidado,
			]);
		}
		$dataCAE['iva'] = $ivaLiquidado;
	}

	private function grabaAnitaBody($puntoventa, $letra, $puntoventaremito, $numeroremito, $venta, 
								$dataCAE, $conceptostotales, $cuentacorriente, $datatalle, $signo, 
								$codigoTipoTransaccion, $pedido_id,
								$flGrabaStock, $numeroOrdenventa, $codigoCentrocosto, $referenciaFactura, 
								$servidor = null, $ifx_server = null, bool $modoMinimoAnita = false,
								bool $sinCuentaCorrienteAnita = false, bool $omitirStkmovAnita = false,
								bool $omitirNumeraAnitaFin = false, ?string $modoFacturacionPuntoventa = null)
	{
		if ($modoMinimoAnita) {
			\App\Support\Ventas\Gastronomia\GastronomiaAnitaVenGravadoSupport::aplicarCortesiaMinimaEnPayloadAnita($venta, $dataCAE);
		}

		if ($numeroOrdenventa > 0)
			$detalle = $dataCAE['items'][0]['detalle'];

		// Lee el cliente
		$cliente = $this->clienteQuery->traeClienteporId($venta['cliente_id']);
		$codigoCliente = '';
		$zonavta_id = $provincia_id = $subzonavta_id = 0;
		$codigopostal = '';
		$numerodocumento = '';
		$nombre = "";
		$domicilio = "";
		if ($cliente)
		{
			$codigoCliente = $cliente->codigo;
			$zonavta_id = $cliente->zonavta_id;
			$provincia_id = $cliente->provincia_id;
			$subzonavta_id = $cliente->subzonavta_id;
			$codigopostal = $cliente->codigopostal;
			$numerodocumento = $cliente->numerodocumento;
			$nombre = $cliente->nombre;
			$domicilio = $cliente->domicilio;
		}
		else
		{
			if (isset($venta['nombrecliente']))
				$nombre = $venta['nombrecliente'];
		
			if (isset($venta['documentocliente']))
				$domicilio = $numerodocumento = $venta['documentocliente'];
		}

		// Calcula totales para venta
		$totalIngBruto2 = $totalIngBruto1 = $totalPercepcionIva = 0;
		$totalDescuento = $porcentajeDescuento = 0;
		$totalAbasto = $totalLogistica = 0;
		$totalImpuestoInterno = 0;
		$totalPercNoCateg = PercepcionNoCategorizadoSupport::importeDesdeConceptos($conceptostotales);
		foreach ($conceptostotales as $concepto)
		{
			if (array_key_exists('jurisdiccion', $concepto) && $concepto['jurisdiccion'] != null)
			{
				if ($concepto['jurisdiccion'] == '902')
					$totalIngBruto1 += $concepto['importe'];
				else
					$totalIngBruto2 += $concepto['importe'];
			}
			if (strpos($concepto['concepto'], 'Percepcion IVA') !== false)
				$totalPercepcionIva += $concepto['importe'];

			if (strpos($concepto['concepto'], 'Descuento Gral') !== false)
			{
				$totalDescuento += $concepto['importe'];
				$porcentajeDescuento = $concepto['tasa'];
			}

			if (strpos($concepto['concepto'], 'Abasto') !== false)
				$totalAbasto = $concepto['importe'];

			if (strpos($concepto['concepto'], 'Logistica') !== false)
				$totalLogistica = $concepto['importe'];

			// Impuesto interno (régimen transparencia fiscal): viaja a Anita en ven_imp_interno.
			if (strpos($concepto['concepto'], 'Impuesto Interno') !== false)
				$totalImpuestoInterno += $concepto['importe'];
		}
		$this->alinearIvaCabeceraAnitaDesdeConceptos($dataCAE, $conceptostotales, $venta);
		// Lee comisiones
		$vendedor = $this->codigoVendedorAnitaParaGraba($venta, $cliente);
		$cobrador = $this->codigoCobradorAnitaParaGraba($cliente);
		$codigoZonavta = Zonavta::codigoAnitaDesdeId($zonavta_id ? (int) $zonavta_id : null);
		$codigoSubzona = (int) ($subzonavta_id ?: 0);
		$entregaAnita = null;
		if (! $modoMinimoAnita && (int) ($venta['cliente_entrega_id'] ?? 0) > 0) {
			$entregaAnita = $this->cliente_entregaRepository->find($venta['cliente_entrega_id']);
		}
		$codigoZonamult = ClienteProvinciaIibbSupport::codigoZonamultParaAnita(
			$cliente,
			$modoMinimoAnita,
			$entregaAnita
		);
		if (config('app.empresa') == 'Calzados Ferli')
		{
			if ($codigoCliente != '')
			{
				$this->resolverMventaIdParaClicomi($venta, $pedido_id);
				// Consumidor final (código 0): no hay clicomi por marca. El fallback es el circuito normal.
				$esConsumidorFinal = ltrim(trim((string) $codigoCliente), '0') === '';
				$marcaClicomi = (int) ($this->mventa_id ?? 0);
				if ($esConsumidorFinal || $marcaClicomi <= 0) {
					$vendedorClicomi = $this->codigoVendedorAnitaParaGraba($venta, $cliente);
					if (! $esConsumidorFinal) {
						Log::warning('facturacion.ferli.vendedor_clicomi_fallback', [
							'cliente' => $codigoCliente,
							'mventa_id' => $this->mventa_id,
							'vendedor_fallback' => $vendedorClicomi,
						]);
					}
				} else {
					$vendedorClicomi = Self::leeVendedor(str_pad($codigoCliente, 6, "0", STR_PAD_LEFT), $marcaClicomi);

					if ($vendedorClicomi == 0) {
						$vendedorClicomi = $this->codigoVendedorAnitaParaGraba($venta, $cliente);
						Log::warning('facturacion.ferli.vendedor_clicomi_fallback', [
							'cliente' => $codigoCliente,
							'mventa_id' => $this->mventa_id,
							'vendedor_fallback' => $vendedorClicomi,
						]);
					}
				}

				if ($vendedorClicomi == 0) {
					return ['error' => 'Errvend', 'mensaje' => 'No tiene vendedor asignado (clicomi/marca) en Anita.'];
				}

				$vendedor = $vendedorClicomi;
			}
		}

		// Graba venta
        $apiAnita = new ApiAnita();

		$empresa = $dataCAE['codigoempresa'];
		$tipoErpVenta = substr((string) ($venta['codigo'] ?? ''), 0, 3);
		$tipoVentaAnita = KandikoAnitaVentaTipoSupport::tipoVentaAnitaBridge(
			$tipoErpVenta,
			(string) $puntoventa,
			$empresa,
			$modoFacturacionPuntoventa,
		);
		$exento = $dataCAE['exento'] + $dataCAE['nogravado'];

		if (!isset($cliente->localidades->nombre))
			$nombreLocalidad = '';
		else
			$nombreLocalidad = $cliente->localidades->nombre;	

		if (!isset($cliente->provincias->nombre))
			$nombreProvincia = '';
		else
			$nombreProvincia = $cliente->provincias->nombre;	

		if ($venta['condicionventa_id'] != '')
			$condicionventa = $venta['condicionventa_id'];
		else
			$condicionventa = 0;

		// Lee el transporte
		$codigoTransporte = 0;
		if ($venta['transporte_id'] != null)
		{
			$transporte = $this->transporteRepository->find($venta['transporte_id']);

			if ($transporte)
				$codigoTransporte = $transporte->codigo;
		}
			
		$codigoAbasto = 0;
		if (isset($cliente->abastos->codigo))
			$codigoAbasto = $cliente->abastos->codigo;

		$condicionivaId = null;
		if (! empty($venta['condicioniva_id'])) {
			$condicionivaId = (int) $venta['condicioniva_id'];
		} elseif ($cliente && isset($cliente->condicioniva_id)) {
			$condicionivaId = (int) $cliente->condicioniva_id;
		}
		$venCondIvaCli = $this->codigoCondicionIvaAnitaDesdeErpId($condicionivaId, $letra);
		// Receptor eventual: Anita no hereda el cliente cáscara. Queda en contado,
		// con el nombre y el CUIT de la factura, y sin movimiento de deuda.
		$receptorEventual = ReceptorEventualContactoSupport::identidadDistintaDelMaestro(
			(string) ($venta['nombre'] ?? ''),
			(string) ($venta['nroinscripcion'] ?? ''),
			(string) ($nombre ?? ''),
			(string) ($numerodocumento ?? ''),
		);
		if ($receptorEventual) {
			$codigoCliente = '0';
			if (trim((string) ($venta['nombre'] ?? '')) !== '') {
				$nombre = (string) $venta['nombre'];
			}
			$docVenta = trim((string) ($venta['nroinscripcion'] ?? ''));
			if ($docVenta !== '') {
				$numerodocumento = $docVenta;
			}
			if (trim((string) ($venta['domicilio'] ?? '')) !== '') {
				$domicilio = (string) $venta['domicilio'];
			}
		}
		$omiteClimovAnita = $sinCuentaCorrienteAnita || $receptorEventual;
		$venCtaCte = $omiteClimovAnita ? 'N' : 'S';

		// Comilla simple en nombre/domicilio (ej. D'AQUINO) corta el INSERT Informix (-201).
		$nombreAnita = PedidoAnitaEsquemaSupport::sqlTexto($nombre);
		$domicilioAnita = PedidoAnitaEsquemaSupport::sqlTexto($domicilio);
		$nombreLocalidadAnita = PedidoAnitaEsquemaSupport::sqlTexto($nombreLocalidad);
		$nombreProvinciaAnita = PedidoAnitaEsquemaSupport::sqlTexto($nombreProvincia);
		$codigopostalAnita = PedidoAnitaEsquemaSupport::sqlTexto((string) $codigopostal);
		$numerodocumentoAnita = PedidoAnitaEsquemaSupport::sqlTexto((string) $numerodocumento);

		if (EntornoEmpresaSupport::esElBierzo())
			$data = array( 	'tabla' => 'venta', 
						'acc' => 'insert',
            			'campos' => ' 
							ven_cliente, ven_tipo, ven_letra, ven_sucursal, ven_nro, ven_fecha, ven_fecha_vto,        
							ven_exento, ven_gravado, ven_gravado_ot, ven_tasa_iva_ot, ven_imp_interno,      
							ven_no_inscripto, ven_sellado, ven_porc_sellado, ven_perc_no_categ, ven_impuesto1,   
							ven_percepcion_iva, ven_monto, ven_monto_desc, ven_porc_desc, ven_monto_anul,    
							ven_cod_mon, ven_cotizacion, ven_fecha_cobro, ven_t_ult_cobro, ven_t_cobrado,     
							ven_zonavta, ven_subzona, ven_zonamult, ven_vendedor, ven_cobrador, ven_cond_venta,       
							ven_comision_ven, ven_nombre_cliente, ven_direccion_cli, ven_localidad_cli,    
							ven_provincia_cli, ven_cod_postal_cli, ven_cuit_cli, ven_cond_iva_cli,     
							ven_cta_cte, ven_usuario, ven_terminal, ven_fe_ult_act, ven_fl_imprimio,      
							ven_cedio_a, ven_fecha_cesion, ven_nro_cesion, ven_perc_ing_bruto, 
							ven_cod_entrega, ven_cod_abasto, ven_tot_abasto, ven_corte_fresco, ven_transporte, ven_logistica, 
							ven_empresa, ven_tasa_ibr1, ven_tasa_ibr2, ven_tipo_comp',
            			'valores' => " 
							'".str_pad($codigoCliente, 6, "0", STR_PAD_LEFT)."', 
							'".$tipoVentaAnita."',
							'".$letra."', '".$puntoventa."', '".$venta['numerocomprobante']."',
							'".date('Ymd', strtotime($venta['fecha']))."',
							'".date('Ymd', strtotime($venta['fechajornada']))."',
							'".$exento."',
							'".$dataCAE['gravado']."',
							'".'0'."',
							'".'0'."',
							'".$totalImpuestoInterno."',
							'".'0'."',
							'".$totalIngBruto2."',
							'".'0'."',
							'".$totalPercNoCateg."',
							'".$dataCAE['iva']."',
							'".$totalPercepcionIva."',
							'".abs($venta['total'])."',
							'".abs($totalDescuento)."',
							'".$porcentajeDescuento."',
							'".'0'."',
							'".$venta['moneda_id']."',
							'".$venta['cotizacion']."',
							'".'0'."',
							'".'0'."',
							'".'0'."',
							'".$codigoZonavta."',
							'".$codigoSubzona."',
							'".$codigoZonamult."',
							'".$vendedor."',
							'".$cobrador."',
							'".$condicionventa."',
							'".'0'."',
							'".$nombreAnita."',
							'".$domicilioAnita."',
							'".$nombreLocalidadAnita."',
							'".$nombreProvinciaAnita."',
							'".$codigopostalAnita."',
							'".$numerodocumentoAnita."',
							'".$venCondIvaCli."',
							'".$venCtaCte."',
							'".$this->nombreUsuarioAnitaParaGraba($venta)."',
							'".'ERP'."',
							'".date_format(Carbon::now(), 'Ymd')."',
							'".' '."',
							'".'0'."',
							'".'0'."',
							'".'0'."',
							'".$totalIngBruto1."',
							'".'0'."',
							'".$codigoAbasto."',
							'".$totalAbasto."',
							'".'0'."',
							'".$codigoTransporte."',
							'".$totalLogistica."',
							'".$empresa."',
							'".'0'."',
							'".'0'."',
							'".substr($codigoTipoTransaccion,-2)."'"
					);
		else
			$data = array( 	'tabla' => 'venta', 
						'acc' => 'insert',
            			'campos' => ' 
							ven_cliente, ven_tipo, ven_letra, ven_sucursal, ven_nro, ven_fecha, ven_fecha_vto,        
							ven_exento, ven_gravado, ven_gravado_ot, ven_tasa_iva_ot, ven_imp_interno,      
							ven_no_inscripto, ven_sellado, ven_porc_sellado, ven_flete, ven_impuesto1,   
							ven_percepcion_iva, ven_monto, ven_monto_desc, ven_porc_desc, ven_monto_anul,    
							ven_cod_mon, ven_cotizacion, ven_fecha_cobro, ven_t_ult_cobro, ven_t_cobrado,     
							ven_zonavta, ven_subzona, ven_zonamult, ven_vendedor, ven_cobrador, ven_cond_venta,       
							ven_comision_ven, ven_nombre_cliente, ven_direccion_cli, ven_localidad_cli,    
							ven_provincia_cli, ven_cod_postal_cli, ven_cuit_cli, ven_cond_iva_cli,     
							ven_cta_cte, ven_usuario, ven_terminal, ven_fe_ult_act, ven_fl_imprimio,      
							ven_cedio_a, ven_fecha_cesion, ven_nro_cesion, ven_perc_ing_bruto, 
							ven_cod_entrega'.(config('app.empresa') == 'AGG' ? ', ven_empresa' : ''),
            			'valores' => " 
							'".str_pad($codigoCliente, 6, "0", STR_PAD_LEFT)."', 
							'".$tipoVentaAnita."',
							'".$letra."',
							'".$puntoventa."',
							'".$venta['numerocomprobante']."',
							'".date('Ymd', strtotime($venta['fecha']))."',
							'".date('Ymd', strtotime($venta['fechajornada']))."',
							'".$exento."',
							'".$dataCAE['gravado']."',
							'".'0'."',
							'".'0'."',
							'".$totalImpuestoInterno."',
							'".'0'."',
							'".$totalIngBruto2."',
							'".'0'."',
							'".'0'."',
							'".$dataCAE['iva']."',
							'".$totalPercepcionIva."',
							'".abs($venta['total'])."',
							'".abs($totalDescuento)."',
							'".$porcentajeDescuento."',
							'".'0'."',
							'".$venta['moneda_id']."',
							'".$venta['cotizacion']."',
							'".'0'."',
							'".'0'."',
							'".'0'."',
							'".$codigoZonavta."',
							'".$codigoSubzona."',
							'".$codigoZonamult."',
							'".$vendedor."',
							'".$cobrador."',
							'".$condicionventa."',
							'".'0'."',
							'".$nombreAnita."',
							'".$domicilioAnita."',
							'".$nombreLocalidadAnita."',
							'".$nombreProvinciaAnita."',
							'".$codigopostalAnita."',
							'".$numerodocumentoAnita."',
							'".$venCondIvaCli."',
							'".$venCtaCte."',
							'".$this->nombreUsuarioAnitaParaGraba($venta)."',
							'".'ERP'."',
							'".date_format(Carbon::now(), 'Ymd')."',
							'".' '."',
							'".'0'."',
							'".'0'."',
							'".'0'."',
							'".$totalIngBruto1."',
							'".'0'."'".(config('app.empresa') == 'AGG' ? ", '".$empresa."'":"")
					);

		$this->aplicarPathSistemaAnitaComprobante($data, $puntoventa);

		if (! $this->debeOmitirTablaAnita('venta')) {
			$errVta = $this->apiCallAnitaEscritura($apiAnita, $data, 'venta insert');
			if ($errVta !== null) {
				return $errVta;
			}
		}

		// vengrav: gastronomía modo mínimo y facturación Ventas completa
		foreach ($conceptostotales as $concepto) {
			if ($this->debeOmitirTablaAnita('vengrav')) {
				break;
			}
			if (! IvaVentasDesgloseSupport::esConceptoIvaLiquidado((string) ($concepto['concepto'] ?? ''))) {
				continue;
			}

			$apiAnitaVengrav = new ApiAnita();
			$sobreTasa = 0;
			$codigoTasaAnita = AnitaVengravCodigoTasaSupport::resolver(
				$concepto['codigo'] ?? null,
				$concepto['codigoarca'] ?? null,
				(float) ($concepto['tasa'] ?? 0),
			);
			$dataVengrav = [
				'tabla' => 'vengrav',
				'acc' => 'insert',
				'campos' => '
									veng_tipo, veng_letra, veng_sucursal, veng_nro,
									veng_codigo_tasa, veng_gravado, veng_impuesto, veng_sobretasa, veng_tasa ',
				'valores' => "
									'".substr($venta['codigo'], 0, 3)."',
									'".$letra."',
									'".$puntoventa."',
									'".$venta['numerocomprobante']."',
									'".$codigoTasaAnita."',
									'".$concepto['baseimponible']."',
									'".$concepto['importe']."',
									'".$sobreTasa."',
									'".$concepto['tasa']."'
								",
			];
			$this->aplicarPathSistemaAnitaComprobante($dataVengrav, $puntoventa);

			$errVengrav = $this->apiCallAnitaEscritura($apiAnitaVengrav, $dataVengrav, 'vengrav insert');
			if ($errVengrav !== null) {
				return $errVengrav;
			}
		}

		if (! $modoMinimoAnita) {
		// Graba venibr. veni_provincia = zonamult Anita (ibrxprov), no jurisdicción AFIP.
		// SIRCIP puede dejar dos renglones de la misma provincia (alícuota del padrón + sobretasa):
		// Anita lleva una fila por provincia, se consolidan sumando importe y alícuota.
		$conceptosVenibr = [];
		foreach ($conceptostotales as $concepto) {
			if (\App\Support\Configuracion\Sircip\SircipConceptoSupport::esConcepto((string) ($concepto['concepto'] ?? ''))
				&& (int) ($concepto['jurisdiccion'] ?? 0) > 0) {
				$claveSircip = 'sircip-'.(int) $concepto['jurisdiccion'];
				if (isset($conceptosVenibr[$claveSircip])) {
					$conceptosVenibr[$claveSircip]['tasa'] = (float) $conceptosVenibr[$claveSircip]['tasa'] + (float) $concepto['tasa'];
					$conceptosVenibr[$claveSircip]['importe'] = round((float) $conceptosVenibr[$claveSircip]['importe'] + (float) $concepto['importe'], 2);

					continue;
				}
				$conceptosVenibr[$claveSircip] = $concepto;

				continue;
			}
			$conceptosVenibr[] = $concepto;
		}
		foreach ($conceptosVenibr as $concepto)
		{
			if ($this->debeOmitirTablaAnita('venibr')) {
				break;
			}
			if (array_key_exists('jurisdiccion', $concepto))
			{
				if ($concepto['jurisdiccion'] > 0)
				{
					$provinciaAnita = ClienteAnitaZonamultSupport::codigoVenibrDesdeConcepto($concepto);
					if ($provinciaAnita <= 0) {
						throw new Exception(
							'No se pudo resolver el código Anita (zonamult) para la percepción IIBB'
							.' jurisdicción '.(string) $concepto['jurisdiccion']
							.' (provincia_id '.(string) ($concepto['provincia_id'] ?? '').').'
							.' Revisar zonamult / cliente_anita.zonamult_por_jurisdiccion.'
						);
					}

					// Graba venibr
					$apiAnita = new ApiAnita();

					$data = array( 	'tabla' => 'venibr', 
									'acc' => 'insert',
									'campos' => ' 
										veni_tipo, veni_letra, veni_sucursal, veni_nro, veni_provincia,
										veni_codigo_perc, veni_porcentaje, veni_importe ',
									'valores' => "
										'".substr($venta['codigo'], 0, 3)."',
										'".$letra."',
										'".$puntoventa."',
										'".$venta['numerocomprobante']."',
										'".$provinciaAnita."',
										'".'I'."',
										'".$concepto['tasa']."',
										'".$concepto['importe']."'
									"
							);

					$this->aplicarPathSistemaAnitaComprobante($data, $puntoventa);

					$errVenibr = $this->apiCallAnitaEscritura($apiAnita, $data, 'venibr insert');
					if ($errVenibr !== null) {
						return $errVenibr;
					}
				}
			}
		}
		
		// Graba climov. Contado y factura eventual no abren cuenta corriente.
		// Idempotente: regrabaciones / defer Bierzo no deben triplicar la misma cuota (incidente FAC A-10-7511).
		$nroCuota = 0;
		if ($omiteClimovAnita) {
			$cuentacorriente = [];
		}
		$fechaVencimiento = 0;
		$tipoClimov = substr((string) ($venta['codigo'] ?? ''), 0, 3);
		$numeroClimov = $venta['numerocomprobante'] ?? null;
		$graboClimov = false;
		$cuotasClimovExistentes = [];
		if ($cuentacorriente !== [] && $numeroClimov !== null && ! $this->debeOmitirTablaAnita('climov')) {
			// Una sola lectura: en una factura nueva lo normal es vacío; la purga posterior cubre un vacío falso.
			foreach ($this->listarClimovAnitaComprobante($tipoClimov, $letra, $puntoventa, $numeroClimov, 1) as $fila) {
				$cuotasClimovExistentes[(int) ($fila->cliv_nro_cuota ?? 0)] = true;
			}
		}
		foreach($cuentacorriente as $cuota)
		{
			$nroCuota++;
			$fechaVencimiento = $cuota['fechavencimiento'];
			if ($this->debeOmitirTablaAnita('climov')) {
				continue;
			}
			$apiAnita = new ApiAnita();

			if ($referenciaFactura != '')
			{
				$partes = explode(" ", $referenciaFactura);
				$tipoReferencia = $partes[0];

				$resto = explode("-", $partes[1]);
				$letraReferencia = $resto[0];
				$puntoVentaReferencia = $resto[1];
				$numeroReferencia = $resto[2];
			}
			else
			{
				$tipoReferencia = '';
				$letraReferencia = '';
				$puntoVentaReferencia = 0;
				$numeroReferencia = 0;
				if ($numeroOrdenventa > 0)
				{
					$tipoReferencia = 'OV';
					$letraReferencia = ' ';
					$puntoVentaReferencia = $codigoCentrocosto;
					$numeroReferencia = $numeroOrdenventa;
				}
			}
			$fechaVencimiento = $cuota['fechavencimiento'];

			if (isset($cuotasClimovExistentes[$nroCuota])) {
				Log::info('facturacion.anita_bridge.climov_ya_existe_omitido', [
					'tipo' => $tipoClimov,
					'letra' => $letra,
					'sucursal' => $puntoventa,
					'nro' => $numeroClimov,
					'cuota' => $nroCuota,
				]);
				$graboClimov = true;
				continue;
			}

			$data = array( 	'tabla' => 'climov', 
							'acc' => 'insert',
							'campos' => ' 
								cliv_cliente, cliv_tipo, cliv_letra, cliv_sucursal, cliv_nro, cliv_ref_tipo,
								cliv_ref_letra, cliv_ref_sucursal, cliv_ref_nro, cliv_fecha, cliv_fecha_vto,
								cliv_monto, cliv_cod_mon, cliv_cotizacion, cliv_nro_cuota, cliv_t_cobrado,
								cliv_fecha_cobro, cliv_cedio_a, cliv_estado '.(config('app.empresa') == 'AGG' ? ', cliv_empresa' : ''),
							'valores' => "
								'".str_pad($codigoCliente, 6, "0", STR_PAD_LEFT)."', 
								'".substr($venta['codigo'], 0, 3)."',
								'".$letra."',
								'".$puntoventa."',
								'".$venta['numerocomprobante']."',
								'".$tipoReferencia."', 
								'".$letraReferencia."', 
								'".$puntoVentaReferencia."', 
								'".$numeroReferencia."',
								'".date('Ymd', strtotime($venta['fecha']))."',
								'".date('Ymd', strtotime($cuota['fechavencimiento']))."',
								'".$cuota['total']."',
								'".$venta['moneda_id']."',
								'".$venta['cotizacion']."',
								'".$nroCuota."',
								'".'0'."',
								'".'0'."',
								'".'0'."',
								'".'I'."'".(config('app.empresa') == 'AGG' ? ", '".$empresa."'" : "")
					);
			$this->aplicarPathSistemaAnitaComprobante($data, $puntoventa);

			$errClimov = $this->apiCallAnitaEscritura($apiAnita, $data, 'climov insert');
			if ($errClimov !== null) {
				return $errClimov;
			}
			$graboClimov = true;
		}
		if ($graboClimov && $numeroClimov !== null && ! $this->debeOmitirTablaAnita('climov')) {
			$this->purgarClimovAnitaDuplicadosCuota($tipoClimov, $letra, $puntoventa, $numeroClimov);
		}
	
		$leyenda = str_replace(
			["'", '\\'],
			[' ', ''],
			RemitoFormularioLeyendaSupport::paraCompLeyenda((string) ($venta['leyenda'] ?? ''))
		);

		// Lugar de entrega a Anita: conservar espacios y puntuación habitual de domicilio.
		// Solo se limpian caracteres problemáticos para el SQL Informix (comillas / backslash).
		$lugarEntrega = trim((string) ($venta['lugarentrega'] ?? ''));
		if (! \App\Support\Ventas\ClienteEntregaPedidoSupport::nombreEsUsable($lugarEntrega)) {
			$lugarEntrega = '';
		} else {
			$lugarEntrega = str_replace(["'", '\\'], [' ', ''], $lugarEntrega);
			$lugarEntrega = preg_replace('/\s+/', ' ', $lugarEntrega) ?? $lugarEntrega;
		}

		// Graba comprob
		$exento = $dataCAE['exento']+$dataCAE['nogravado'];
		$apiAnita = new ApiAnita();
		$esInterformingComprob = EntornoEmpresaSupport::esInterforming();
		$leyenda5Anita = '';
		$incotermAnita = '';
		if ($esInterformingComprob) {
			// Preferir leyenda de exportación (FAE); si viene vacía, caer a la leyenda general.
			$leyendaExport = trim((string) ($this->leyendaExportacion ?? ''));
			$leyenda5Anita = $leyendaExport !== '' ? $leyendaExport : trim((string) ($leyenda ?? ''));
			$incotermAnita = (string) ($this->abreviaturaIncoterm ?? '');
		}
		$pesoNetoAnita = (float) ($venta['peso_neto'] ?? $this->pesoNetoExportacion ?? 0);
		$data = array( 	'tabla' => 'comprob', 
						'acc' => 'insert',
						'campos' => ' 
							comp_cliente, comp_tipo, comp_letra, comp_sucursal, comp_nro_fact, comp_pedido,
							comp_remito, comp_fecha, comp_fevto, comp_cond_vta, comp_entrega, comp_dto,
							comp_transporte, comp_o_compra, comp_leyenda, comp_total, comp_iva,
							comp_no_insc, comp_exento, comp_gravado, comp_dto_integrado'.
							(config('app.empresa') == 'Calzados Ferli' ? ', comp_cond_vta_exp, comp_fpago_exp, 
							comp_merc_exp, comp_moneda_exp, comp_sucursal_rem' : '').
							(config('app.empresa') == 'AGG' ? ', comp_empresa' : '').
							(config('app.empresa') == 'EL BIERZO' ? 
							', comp_estado, comp_cod_remito, comp_cod_aut_cre, comp_fecha_vto' : '').
							($esInterformingComprob ? ', comp_leyenda5, comp_incoterm, comp_bultos, comp_peso_neto' : ''),
						'valores' => "
							'".str_pad($codigoCliente, 6, "0", STR_PAD_LEFT)."', 
							'".substr($venta['codigo'], 0, 3)."',
							'".$letra."',
							'".$puntoventa."',
							'".$venta['numerocomprobante']."',
							'".$this->compPedidoAnitaParaGraba($venta, $pedido_id, $numeroOrdenventa)."',
							'".$numeroremito."',
							'".date('Ymd', strtotime($venta['fecha']))."',
							'".(config('app.empresa') == 'EL BIERZO' ? $codigoTransporte : '0')."',
							'".(config('app.empresa') == 'EL BIERZO' ? $this->cantidadBultoParaAnita($venta) : $condicionventa)."',
							'".$lugarEntrega."',
							'".$porcentajeDescuento."',
							'".$codigoTransporte."',
							'".(config('app.empresa') == 'EL BIERZO' ? $puntoventaremito : '0')."',
							'".$leyenda."',
							'".$venta['total']."',
							'".$dataCAE['iva']."',
							'".'0'."',
							'".$exento."',
							'".$dataCAE['gravado']."',
							'".$venta['descuentointegrado']."'".
							(config('app.empresa') == 'Calzados Ferli' ? 
							",'".$this->condicionVentaExportacion."',
							'".$this->formaPagoExportacion."',
							'".$this->mercaderiaExportacion."',
							'".$this->monedaExportacion."',
							'".$puntoventaremito."'" : "").
							(config('app.empresa') == 'AGG' ? ", '".$empresa."'" : "").
							(config('app.empresa') == 'EL BIERZO' ? 
							", '".' '."',
							'".' '."',
							'".' '."',
							'".date('Ymd', strtotime($fechaVencimiento))."'" : "").
							($esInterformingComprob ?
							", '".PedidoAnitaEsquemaSupport::sqlTexto($leyenda5Anita, 60)."',
							'".PedidoAnitaEsquemaSupport::sqlTexto($incotermAnita, 10)."',
							'".$this->cantidadBultoParaAnita($venta)."',
							'".$pesoNetoAnita."'" : "")." "
					);
		$this->aplicarPathSistemaAnitaComprobante($data, $puntoventa);

		if (! $this->debeOmitirTablaAnita('comprob')) {
			$errComprob = $this->apiCallAnitaEscritura($apiAnita, $data, 'comprob insert');
			if ($errComprob !== null) {
				return $errComprob;
			}
		}
		}

		// Agrupa por medida / partida para anita
		$flGrabaStock = false;
		if ($numeroOrdenventa == 0)
		{
			$dataItem = [];
			foreach($datatalle as $item)
			{
				if (isset($item['preciosindescuento']))
					$precio = $item['preciosindescuento'];
				else
					$precio = $item['precio'];

				if (isset($item['sku']) && isset($item['medidas']))
				{
					$flGrabaStock = true;

					foreach ($item['medidas'] as $medida)
					{
						$partida = 1;
						if ($medida['medida'] >= config('consprod.DESDE_INTERVALO1') &&
							$medida['medida'] <= config('consprod.HASTA_INTERVALO1'))
							$partida = 1;
						if ($medida['medida'] >= config('consprod.DESDE_INTERVALO2') &&
							$medida['medida'] <= config('consprod.HASTA_INTERVALO2'))
							$partida = 2;
						if ($medida['medida'] >= config('consprod.DESDE_INTERVALO3') &&
							$medida['medida'] <= config('consprod.HASTA_INTERVALO3'))
							$partida = 3;
						if ($medida['medida'] >= config('consprod.DESDE_INTERVALO4') &&
							$medida['medida'] <= config('consprod.HASTA_INTERVALO4'))
							$partida = 4;
						
						for ($ii = 0, $flEncontro = false; $ii < count($dataItem); $ii++)
						{
							if ($dataItem[$ii]['partida'] == $partida &&
								$dataItem[$ii]['sku'] == $item['sku'] &&
								$dataItem[$ii]['codigocombinacion'] == $item['codigocombinacion'])
							{
								$flEncontro = true;
								break;
							}
						}
						
						if ($flEncontro)
							$dataItem[$ii]['cantidad'] += $medida['cantidad'];
						else
						{
							$dataItem[] = [
								'partida' => $partida,
								'cantidad' => $medida['cantidad'],
								'precio' => $medida['precio'],
								'descuento' => $medida['descuento'] ?? $item['descuento'] ?? 0,
								'impuesto_id' => $item['impuesto_id'],
								'incluyeimpuesto' => $item['incluyeimpuesto'],
								'pedido' => $medida['pedido'],
								'sku' => $item['sku'],
								'descripcion' => $item['descripcion'],
								'categoria' => $item['categoria'],
								'codigocombinacion' => $item['codigocombinacion'] ?? '',
								'despacho' => $item['despacho'] ?? '',
								'medida' => $medida['medida']
							];
						}
					}
				}
				else
				{
					if (isset($item['articulo_id']))
					{
						$flGrabaStock = true;
						$dataItem[] = [
							'partida' => 0,
							'cantidad' => $item['cantidad'],
							'pieza' => $item['pieza'] ?? 0,
							'caja' => $item['caja'] ?? 0,
							'precio' => $precio,
							'descuento' => $item['descuento'] ?? 0,
							'impuesto_id' => $item['impuesto_id'],
							'incluyeimpuesto' => $item['incluyeimpuesto'],
							// Sin pedido (gastronomía u otros flujos sin OV): se manda 0 para que stkv_pedido no quede null.
							'pedido' => $pedido_id ?? 0,
							'sku' => $item['sku'],
							'descripcion' => trim($item['descripcion'].(! empty($item['leyenda_linea']) ? ' '.$item['leyenda_linea'] : '')),
							'categoria' => $item['categoria'] ?? '',
							'medida' => $item['medida'] ?? '',
							'despacho' => $item['despacho'] ?? '',
							'codigocombinacion' => $item['codigocombinacion'] ?? '',
							// Banderín para omitir stkmov en Anita (p. ej. opcionales gastronomía $0:
							// se muestran en compaux pero el stock se descuenta vía formula → depo de insumos).
							'omitir_stkmov_anita' => (bool) ($item['omitir_stkmov_anita'] ?? false),
						];
					}
					else
						$dataItem[] = [
							'partida' => 0,
							'cantidad' => $item['cantidad'],
							'pieza' => 0,
							'caja' => 0,
							'precio' => $precio,
							'descuento' => $item['descuento'] ?? 0,
							'impuesto_id' => $item['impuesto_id'],
							'incluyeimpuesto' => $item['incluyeimpuesto'],
							'pedido' => 0,
							'sku' => 'texto',
							'descripcion' => $item['detalle'] ?? $item['descripcion'],
							'omitir_stkmov_anita' => (bool) ($item['omitir_stkmov_anita'] ?? false),
						];
				}
			}
		}
		else
		{
			$flGrabaStock = false;

			// Separar detalle de OV en lineas de 30 caracteres
			$partes = explode("\n", wordwrap($detalle, 30, " "));
			$flPrimerItem = true;
			foreach($partes as $parte)
			{
				$parteFiltrada = str_replace(["\r", "\n"], "", $parte);

				if ($flPrimerItem)
				{
					$precio = $dataCAE['gravado']+$exento;

					$dataItem[] = [
						'partida' => 0,
						'cantidad' => 1,
						'precio' => $precio,
						'descuento' => 0,
						'impuesto_id' => $datatalle[0]['impuesto_id'],
						'incluyeimpuesto' => $datatalle[0]['incluyeimpuesto'],
						'pedido' => 0,
						'sku' => 'texto',
						'descripcion' => $parteFiltrada
					];
					$flPrimerItem = false;
				}
				else
					$dataItem[] = [
						'partida' => 0,
						'cantidad' => 0,
						'precio' => 0,
						'descuento' => 0,
						'impuesto_id' => 0,
						'incluyeimpuesto' => ' ',
						'pedido' => 0,
						'sku' => 'texto',
						'descripcion' => $parteFiltrada
					];
			}
			$dataItem[] = [
				'partida' => 0,
				'cantidad' => 0,
				'precio' => 0,
				'descuento' => 0,
				'impuesto_id' => 0,
				'incluyeimpuesto' => ' ',
				'pedido' => 0,
				'sku' => 'texto',
				'descripcion' => 'CC '.$codigoCentrocosto.' OV '.$numeroOrdenventa
			];			
		}
		// Graba compaux
		$orden = 0;
		foreach($dataItem as $medida)
		{
			// El control de réplica ignora renglones de artículo en cero; grabarlos deja Anita con un renglón de más.
			if (PedidoFacturaAnitaArchivosSupport::lineaArticuloSinCantidad($medida)) {
				continue;
			}

			$orden++;

			$apiAnita = new ApiAnita();
			
			$tipo_iva = '0';
			if ($medida['impuesto_id'] > 0)
				$tipo_iva = $medida['impuesto_id'];

			$data = array( 	'tabla' => 'compaux', 
							'acc' => 'insert',
							'campos' => ' 
								compa_cliente, compa_tipo, compa_letra, compa_sucursal, compa_nro_fact, 
								compa_orden, compa_articulo, compa_cantidad, compa_precio, compa_desc, compa_dto,
								compa_deposito, compa_tipo_iva, compa_referencia, compa_fecha, compa_incl_imp '.
								(config('app.empresa') == 'Calzados Ferli' ? ', compa_despacho' : '').
								(config('app.empresa') == 'EL BIERZO' ? ', compa_pieza' : ''),
							'valores' => "
								'".str_pad($codigoCliente, 6, "0", STR_PAD_LEFT)."', 
								'".substr($venta['codigo'], 0, 3)."',
								'".$letra."',
								'".$puntoventa."',
								'".$venta['numerocomprobante']."',
								'".$orden."',
								'".($medida['sku'] == 'texto' ? 'texto' : str_pad($medida['sku'], 13, "0", STR_PAD_LEFT))."', 
								'".$medida['cantidad']."', 
								'".$medida['precio']."', 
								'".$medida['descripcion']."', 
								'".($medida['descuento'] ?? 0)."',
								'".'1'."',
								'".$medida['impuesto_id']."', 
								'".'0'."',
								'".date('Ymd', strtotime($venta['fecha']))."',
								'".($medida['incluyeimpuesto'] == '2' ? 'N' : 'S')."' ".
								(config('app.empresa') == 'Calzados Ferli' ? ", '".($medida['despacho'] ?? '')."'" : "").
								(config('app.empresa') == 'EL BIERZO' ? ", '".($medida['pieza'] ?? 0)."'" : "")
					);
			$this->aplicarPathSistemaAnitaComprobante($data, $puntoventa);

			if (! $modoMinimoAnita && ! $this->debeOmitirTablaAnita('compaux')) {
			$errCompaux = $this->apiCallAnitaEscritura($apiAnita, $data, 'compaux insert');
			if ($errCompaux !== null) {
				return $errCompaux;
			}
			}
				
			// Graba stkmov
			$apiAnita = new ApiAnita();

			if ($this->flDivide && $this->flGrabaComprobanteDividido)
				$tasa = $this->tasaImpuesto;
			else
			{
				// Lee tasa impuesto del item
				$impuesto = Impuesto::find($medida['impuesto_id']);

				$tasa = 1;
				if ($impuesto)
					$tasa = $impuesto->valor;
			}

			// Si el precio tiene iva incluido lo netea
			if ($medida['incluyeimpuesto'] == '1')
				$precio = $medida['precio'] / (1 + ($tasa/100));
			else	
				$precio = $medida['precio'];

			if (isset($medida['deposito']))
				$deposito = $medida['deposito'];
			else	
				$deposito = 1;

			if ($ifx_server == 'IFX_SERVER_LOCAL')
				$deposito = 10;

			// Omitir stkmov para renglones marcados (p. ej. opcionales gastronomía $0:
			// se preservan en compaux como detalle visible, pero el stock se descuenta
			// vía formula expansion en deposito de insumos por separado).
			if ($flGrabaStock && ! $omitirStkmovAnita && empty($medida['omitir_stkmov_anita']) && ! $this->debeOmitirTablaAnita('stkmov'))
			{
				$data = array( 	'tabla' => 'stkmov', 
							'acc' => 'insert',
							'campos' => ' 
								stkv_articulo, stkv_agrupacion, stkv_fecha, 
								stkv_tipo, stkv_letra, stkv_sucursal, stkv_nro, 
								stkv_ref_tipo, stkv_ref_sucursal, stkv_ref_nro,
								stkv_deposito, stkv_cantidad, stkv_precio, stkv_cod_mon,
								stkv_cod_impuesto, stkv_descuento, stkv_dto_gral, stkv_comision,
								stkv_nro_orden, stkv_cli_pro, stkv_vendedor, stkv_zona_vta,
								stkv_zona_mult, stkv_subzona, stkv_comprador, stkv_partida, stkv_pedido,
								stkv_usuario, stkv_terminal, stkv_fe_ult_act, stkv_cod_entrega,
								stkv_cod_umd, stkv_unidad_xenv, stkv_cod_umd_alter'.
								(config('app.empresa') == 'Calzados Ferli' ? ', stkv_cant_unidad, stkv_color' : '').
								(config('app.empresa') == 'EL BIERZO' ? ', stkv_expreso, stkv_cant_unidad' : '').
								(config('app.empresa') == 'AGG' ? ', stkv_cant_unidad, stkv_empresa' : ''),
							'valores' => "
								'".str_pad($medida['sku'], 13, "0", STR_PAD_LEFT)."',
								'".str_pad($medida['categoria'], 4, "0", STR_PAD_LEFT)."',
								'".date('Ymd', strtotime($venta['fecha']))."',
								'".substr($venta['codigo'], 0, 3)."',
								'".$letra."',
								'".$puntoventa."',
								'".$venta['numerocomprobante']."',
								'".' '."',
								'".'0'."',
								'".'0'."',
								'".$deposito."',
								'".$medida['cantidad']."',
								'".$precio."',
								'".$venta['moneda_id']."',
								'".$medida['impuesto_id']."', 
								'".($medida['descuento'] ?? 0)."',
								'".($this->descuentoPie == null ? 0 : $this->descuentoPie)."',
								'".'0'."',
								'".$orden."',
								'".str_pad($codigoCliente, 6, "0", STR_PAD_LEFT)."', 
								'".$vendedor."',
								'".$codigoZonavta."',
								'".$codigoZonamult."',
								'".$codigoSubzona."',
								'".'0'."',
								'".($ifx_server == 'IFX_SERVER_LOCAL' ? $medida['medida'] : $medida['partida'])."',
								'".substr((string) ($medida['pedido'] ?? '0'),-8)."',
								'".$this->nombreUsuarioAnitaParaGraba($venta)."',
								'".'ERP'."',
								'".date_format(Carbon::now(), 'Ymd')."',
								'".'0'."',
								'".'0'."',
								'".(config('app.empresa') == 'EL BIERZO' ? $medida['caja'] : '0')."',
								'".'0'."'".
								(config('app.empresa') == 'Calzados Ferli' ? 
								",'".'0'."',
								'".($medida['codigocombinacion'] ?? '')."'" :
								""
								).
								(config('app.empresa') == 'EL BIERZO' ? 
								",'".$codigoTransporte."',
								'".($medida['pieza'] ?? 0)."'" :
								""
								).
								(config('app.empresa') == 'AGG' ? 
								",'".$medida['cantidad']."',
								'".$empresa."'" :
								""
								)
					);

				if ($servidor != null)
				{
					$data['servidor'] = $servidor;
					$data['ifx_server'] = $ifx_server;
				}

				$this->aplicarPathSistemaAnitaComprobante($data, $puntoventa);

				$errStkmov = $this->apiCallAnitaEscritura($apiAnita, $data, 'stkmov insert');
				if ($errStkmov !== null) {
					return $errStkmov;
				}				

				if (config('app.empresa') == 'Calzados Ferli')
				{
					// Graba stkvmed
					$data = array( 	'tabla' => 'stkvmed', 
								'acc' => 'insert',
								'campos' => ' 
									stkvm_articulo, stkvm_agrupacion, stkvm_fecha, 
									stkvm_tipo, stkvm_letra, stkvm_sucursal, stkvm_nro, 
									stkvm_nro_orden, stkvm_deposito, stkvm_cli_pro, stkvm_vendedor,
									stkvm_zona_vta, stkvm_zona_mult, stkvm_subzona_vta, stkvm_comprador,
									stkvm_partida, stkvm_medida, stkvm_marca, stkvm_linea, stkvm_cantidad,
									stkvm_color
									',
								'valores' => "
									'".str_pad($medida['sku'], 13, "0", STR_PAD_LEFT)."',
									'".str_pad($medida['categoria'], 4, "0", STR_PAD_LEFT)."',
									'".date('Ymd', strtotime($venta['fecha']))."',
									'".substr($venta['codigo'], 0, 3)."',
									'".$letra."',
									'".$puntoventa."',
									'".$venta['numerocomprobante']."',
									'".$orden."',
									'".$deposito."',
									'".str_pad($codigoCliente, 6, "0", STR_PAD_LEFT)."',
									'".$vendedor."',
									'".$codigoZonavta."',
									'".$codigoZonamult."',
									'".$codigoSubzona."',
									'".'0'."',
									'".($ifx_server == 'IFX_SERVER_LOCAL' ? $medida['medida'] : $medida['partida'])."',
									'".$medida['medida']."',
									'".'0'."',
									'".'0'."',
									'".$medida['cantidad']."',
									'".($medida['codigocombinacion'] ?? '')."'
									"
					);
					if ($servidor != null)
					{
						$data['servidor'] = $servidor;
						$data['ifx_server'] = $ifx_server;
					}

					$this->aplicarPathSistemaAnitaComprobante($data, $puntoventa);

					$errStkvmed = $this->apiCallAnitaEscritura($apiAnita, $data, 'stkvmed insert');
					if ($errStkvmed !== null) {
						return $errStkvmed;
					}				
				}
			}
		}
		// Graba leyenda de exportacion
		if (! $modoMinimoAnita && config('app.empresa') == 'Calzados Ferli')
		{
			if ($this->leyendaExportacion != '')
			{
				// Graba compaux
				$orden = 0;
				$leyendas = explode("\n", $this->leyendaExportacion);
				foreach($leyendas as $renglon)
				{
					$orden++;

					$apiAnita = new ApiAnita();
					
					$data = array( 	'tabla' => 'compley', 
									'acc' => 'insert',
									'campos' => ' 
										compl_tipo, compl_letra, compl_sucursal, compl_nro, 
										compl_orden, compl_leyenda ',
									'valores' => "
										'".substr($venta['codigo'], 0, 3)."',
										'".$letra."',
										'".$puntoventa."',
										'".$venta['numerocomprobante']."',
										'".$orden."',
										'".$renglon."'
										"
							);
					
					$this->aplicarPathSistemaAnitaComprobante($data, $puntoventa);

					$errCompley = $this->apiCallAnitaEscritura($apiAnita, $data, 'compley insert');
					if ($errCompley !== null) {
						return $errCompley;
					}			
				}
			}
		}

		// Omitido: numeración CAEA en ERP, reserva POS, o PV electrónico (C/E) con numeración ARCA/CAE.
		if (
			! $omitirNumeraAnitaFin
			&& in_array((string) ($modoFacturacionPuntoventa ?? ''), ['A', 'C', 'E'], true)
		) {
			$omitirNumeraAnitaFin = true;
		}
		// Villafranca: Reparto 101 ya reservó FAC A 1; dividido copia el número de Bierzo.
		if (! $omitirNumeraAnitaFin && $this->flGrabaComprobanteDividido) {
			$omitirNumeraAnitaFin = true;
		}
		if (! $omitirNumeraAnitaFin && ! $this->debeOmitirTablaAnita('venta')) {
			$resultadoNumera = $this->ventaRepository->numeraAnita(
				substr($venta['codigo'], 0, 3),
				$letra,
				$puntoventa,
				PedidoFacturaAnitaArchivosSupport::pathSistemaParaSucursal($puntoventa),
			);
			// El número ya se eligió ANTES de grabar (ERP + MAX/numerador). Esto solo
			// avanza compemis. Si no hay fila (NCD Villafranca suc. 15), AGG dejaba 0 y seguía.
			if (is_string($resultadoNumera) && stripos($resultadoNumera, 'Error') === 0) {
				return ['error' => 'Error numerador comprobante', 'mensaje' => 'No pudo numerar comprobante: '.$resultadoNumera];
			}
			if (! is_int($resultadoNumera) || $resultadoNumera <= 0) {
				Log::warning('facturacion.anita.numerador_ausente_post_grabacion', [
					'tipo' => substr((string) ($venta['codigo'] ?? ''), 0, 3),
					'letra' => $letra,
					'sucursal' => $puntoventa,
					'numero' => $venta['numerocomprobante'] ?? null,
					'resultado' => $resultadoNumera,
				]);
			}
		}

		// Numera el remito. El Bierzo ya lo reservó en traeUltimoNumeroRemito (síncrono);
		// no volver a avanzar acá: con réplica diferida eso corría tarde y duplicaba nros.
		// Ferli no avanza numerador REM: el remito usa el mismo nro que la factura.
		if (
			isset($puntoventaremito)
			&& ! $this->flGrabaComprobanteDividido
			&& ! EntornoEmpresaSupport::esFerli()
			&& ! EntornoEmpresaSupport::esElBierzo()
		) {
			$resultadoNumeradorRemito = $this->ventaRepository->numeraAnita('REM', 'R', $puntoventaremito);
			if ($resultadoNumeradorRemito == 'Error') {
				if ($omitirNumeraAnitaFin) {
					Log::warning('facturacion.anita.remito_numerador_omitido_post_venta', [
						'codigo' => $venta['codigo'] ?? null,
						'puntoventaremito' => $puntoventaremito,
						'numeroremito' => $numeroremito,
						'resultado' => $resultadoNumeradorRemito,
					]);
				} else {
					return ['error' => 'Error numerador remito', 'mensaje' => 'No pudo numerar remito'];
				}
			}
		}

		return ['Success'];
	}

	/**
	 * PeriodoAsoc ARCA: por defecto 1º del mes → fecha factura.
	 * Permite override explícito (lote saneamiento: FchDesde=FchHasta=Ymd jornada).
	 *
	 * @param  array<string, mixed>  $data
	 * @return array{0:string,1:string}  Ymd, Ymd
	 */
	private function resolverFechasAsignacionPeriodoAsoc(array $data, string $fechaFactura): array
	{
		$desde = $data['fechaasignaciondesde'] ?? null;
		$hasta = $data['fechaasignacionhasta'] ?? null;

		$norm = static function ($v): ?string {
			if ($v === null || $v === '') {
				return null;
			}
			$s = trim((string) $v);
			if (preg_match('/^\d{8}$/', $s)) {
				return $s;
			}
			if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
				return str_replace('-', '', $s);
			}

			return null;
		};

		$desdeYmd = $norm($desde);
		$hastaYmd = $norm($hasta);
		if ($desdeYmd !== null && $hastaYmd !== null) {
			return [$desdeYmd, $hastaYmd];
		}

		$fechaAsignacion = Carbon::parse($fechaFactura);
		$fechaAsignacion->modify('first day of this month');

		return [
			date('Ymd', strtotime($fechaAsignacion)),
			date('Ymd', strtotime($fechaFactura)),
		];
	}

	private function debeUsarNumeradorVillafrancaPropio(): bool
	{
		if (! FacturacionAnitaGrabacionSupport::habilitada()) {
			return false;
		}

		return (bool) $this->usaNumeradorVillafrancaPropio && (bool) $this->flGrabaComprobanteDividido;
	}

	/**
	 * NC de mostrador: la factura acreditada. Villafranca división conserva el origen Bierzo.
	 * POS (gastronomía, estacionamiento, canje, facturación local) no usa este origen.
	 *
	 * @param  array<string, mixed>|null  $opcionesEmision
	 */
	private function ventaOrigenIdAlGrabar($puntoventa, int $ventaAplicadaId, $tipotransaccion, ?array $opcionesEmision = null): ?int
	{
		$desdeDivision = $this->ventaOrigenIdParaNcDividida($puntoventa, $ventaAplicadaId);
		if ($desdeDivision) {
			return $desdeDivision;
		}
		$reversionNd = is_array($opcionesEmision)
			&& ! empty($opcionesEmision[NotaDebitoReversionNotaCreditoSupport::FLAG]);
		// ND de reversión de NC (descuento cobranza) manda omitir_movimiento_stock:
		// eso hace esEmisionPos=true, pero igual hay que guardar venta_origen_id.
		if ($reversionNd
			&& $tipotransaccion
			&& $tipotransaccion->esNotaDebito()
			&& $ventaAplicadaId > 0) {
			return $ventaAplicadaId;
		}
		if ($tipotransaccion
			&& $ventaAplicadaId > 0
			&& ! $this->esEmisionPos([], $opcionesEmision)
			&& $tipotransaccion->esNotaCredito()) {
			return $ventaAplicadaId;
		}

		return null;
	}

	private function ventaOrigenIdParaNcDividida($puntoventa, int $ventaAplicadaId): ?int
	{
		$puntoventaId = (int) ($puntoventa->id ?? 0);
		$desdeDivision = VillafrancaFacturacionSupport::ventaOrigenIdParaGrabar(
			$puntoventaId,
			(int) $this->ventaOrigenIdDivision
		);
		if ($desdeDivision) {
			return $desdeDivision;
		}
		if ($ventaAplicadaId <= 0 || ! PedidoFacturaAnitaArchivosSupport::esPuntoVentaDivision($puntoventaId)) {
			return null;
		}

		return VillafrancaFacturacionSupport::heredarOrigenIdDesdeVenta(
			Venta::query()->find($ventaAplicadaId)
		);
	}

	/**
	 * Reserva FAC Villafranca (reparto 101) y arma penm_ref_* del remito en pendmae.
	 * Sucursal de referencia = PV de emisión (00001), igual al numerador Anita.
	 *
	 * @return array{tipo: string, letra: string, sucursal: int, nro: int}|array{error: string, mensaje?: string}
	 */
	private function reservarReferenciaPendmaeVillafrancaReparto101($cliente): array
	{
		$letra = 'A';
		$condicioniva = $this->condicionivaRepository->find($cliente->condicioniva_id ?? 0);
		if ($condicioniva && trim((string) ($condicioniva->letra ?? '')) !== '') {
			$letra = strtoupper(substr(trim((string) $condicioniva->letra), 0, 1));
		}

		$numero = $this->reservarNumeroVillafrancaReparto101('FAC', $letra);
		if (is_array($numero)) {
			return $numero;
		}

		$this->numeroReservadoVillafrancaReparto101 = (int) $numero;

		$puntoventaEmision = $this->puntoventaRepository->find(
			VillafrancaFacturacionSupport::idPuntoVentaReparto101()
		);
		$sucursalEmision = (int) ($puntoventaEmision->codigo ?? 0);
		if ($sucursalEmision <= 0) {
			return [
				'error' => 'Error punto de venta Villafranca',
				'mensaje' => 'No se pudo resolver la sucursal de emisión de Villafranca para pendmae.',
			];
		}

		return VillafrancaFacturacionSupport::referenciaPendmaeDesdeFactura(
			'FAC',
			$letra,
			$sucursalEmision,
			(int) $numero
		);
	}

	/**
	 * Reserva el siguiente número en compemis FAC + letra sucursal 1 de Villafranca.
	 *
	 * @return int|array{error:string,mensaje:string}
	 */
	private function reservarNumeroVillafrancaReparto101(string $tipo, string $letra)
	{
		$tipoAnita = strtoupper(trim($tipo)) !== '' ? strtoupper(trim($tipo)) : 'FAC';
		$letraAnita = strtoupper(trim($letra)) !== '' ? strtoupper(trim($letra)) : 'A';
		$sucursal = VillafrancaFacturacionSupport::sucursalNumeradorPropio();
		$path = VillafrancaFacturacionSupport::pathSistema();

		$numero = $this->ventaRepository->numeraAnita($tipoAnita, $letraAnita, $sucursal, $path);
		if (! is_int($numero) || $numero <= 0) {
			$detalle = is_string($numero) ? $numero : 'sin número';

			return [
				'error' => 'Error numerador Villafranca',
				'mensaje' => 'No se pudo reservar '.$tipoAnita.' '.$letraAnita
					.' sucursal '.$sucursal.' en Anita Villafranca: '.$detalle,
			];
		}

		return $numero;
	}

	/**
	 * @param  list<array{fechavencimiento:mixed,total:mixed}>  $cuotas
	 * @return list<array{fechavencimiento:mixed,total:mixed}>
	 */
	private function aplicarVencimientoVillafrancaSiCorresponde(array $cuotas, $fechaFactura, $puntoventa = null): array
	{
		if (! VillafrancaFacturacionSupport::debeForzarVencimientoFechaFactura(
			(bool) $this->flGrabaComprobanteDividido,
			$puntoventa
		)) {
			return $cuotas;
		}

		return VillafrancaFacturacionSupport::aplicarVencimientoFechaFactura($cuotas, $fechaFactura);
	}

	private function calculaCondicionVenta($fecha, $total, $condicionventa_id) : array
	{
		$condicionventa = Condicionventa::with('condicionventacuotas')->where('id', $condicionventa_id)->first();

		$cuotas = [];
		if ($condicionventa_id)
		{
			foreach($condicionventa->condicionventacuotas as $cuota)
			{
				switch($cuota->tipoplazo)
				{
				case 'D':
					$fechaVencimiento = date('Y-m-d', strtotime($fecha."+ ".$cuota->plazo." days"));
					break;
				case 'F':
					$fechaVencimiento = $cuota->fechavencimiento;
				case 'O':
				}
				$totalCuota = $total * $cuota->porcentaje / 100. * (1. + ($cuota->interes / 100));

				$cuotas[] = [
							'fechavencimiento' => $fechaVencimiento,
							'total' => $totalCuota
				];
			}
		}
		else
		{
			$cuotas[] = [
						'fechavencimiento' => $fecha,
						'total' => $total
			];			
		}
		return $cuotas;
	}

	/**
	 * ven_vendedor / stkv_vendedor: código Anita del vendedor de la factura (o del cliente).
	 * No usar el id ERP ni el default 1 (Casa) cuando hay vendedor asignado.
	 */
	private function codigoVendedorAnitaParaGraba(array $venta, $cliente): int
	{
		$vendedorId = (int) ($venta['vendedor_id'] ?? 0);
		if ($vendedorId <= 0 && $cliente) {
			$vendedorId = (int) ($cliente->vendedor_id ?? 0);
		}

		$codigo = Vendedor::codigoAnitaDesdeId($vendedorId);

		return $codigo > 0 ? $codigo : 1;
	}

	/**
	 * ven_cobrador: código Anita del cobrador del cliente. 0 si no tiene (no inventar Casa).
	 */
	private function codigoCobradorAnitaParaGraba($cliente): int
	{
		if (! $cliente) {
			return 0;
		}

		return Cobrador::codigoAnitaDesdeId((int) ($cliente->cobrador_id ?? 0));
	}

	private function leeVendedor($cliente, $marca)
	{
		$apiAnita = new ApiAnita();
        $data = array( 
            'acc' => 'list', 
			'tabla' => 'clicomi',
            'campos' => '
                clico_cliente,
                clico_marca,
				clico_vendedor
            ' , 
            'whereArmado' => " WHERE clico_cliente='".$cliente."' and clico_marca = '".$marca."' " 
        );
        $fila = ApiAnita::primeraFilaLista($apiAnita->apiCall($data));

		if ($fila !== null && isset($fila->clico_vendedor)) {
			return $fila->clico_vendedor;
		}

		return 0;
	}

	private function esErrorDuplicadoComprobanteEnAnita(?string $mensaje): bool
	{
		if ($mensaje === null || $mensaje === '') {
			return false;
		}

		$m = mb_strtolower($mensaje);

		return str_contains($m, 'ya existe')
			|| str_contains($m, 'duplicad')
			|| str_contains($m, 'unique')
			|| str_contains($m, 'duplicate');
	}

	/**
	 * @param  array{error: string, mensaje?: string}|string  $resultado
	 */
	private function esResultadoGrabaAnitaDuplicado($resultado): bool
	{
		if (! is_array($resultado) || ! isset($resultado['error'])) {
			return false;
		}

		return $this->esErrorDuplicadoComprobanteEnAnita(
			(string) ($resultado['mensaje'] ?? $resultado['error'] ?? ''),
		);
	}

	/**
	 * Tras fallo de grabaAnita: liberar solo si el comprobante quedó en Informix sin cerrar el flujo (huérfano).
	 *
	 * @param  array{error: string, mensaje?: string}|string  $resultadoGrabaAnita
	 */
	private function debeLiberarComprobanteHuerfanoEnAnita(
		$resultadoGrabaAnita,
		array $venta,
		string $letra,
		$puntoventa,
		$empresaCodigo = null,
		?string $modoFacturacionPuntoventa = null,
	): bool {
		if (! is_array($resultadoGrabaAnita) || ! isset($resultadoGrabaAnita['error'])) {
			return false;
		}

		if ($resultadoGrabaAnita['error'] === 'Errvend') {
			return false;
		}

		$tipo = substr((string) ($venta['codigo'] ?? ''), 0, 3);
		$numero = $venta['numerocomprobante'] ?? null;
		if ($tipo === '' || $numero === null) {
			return false;
		}

		if ($this->esResultadoGrabaAnitaDuplicado($resultadoGrabaAnita)) {
			return true;
		}

		if ((int) self::buscaVentaAnita($tipo, $letra, $puntoventa, $numero, $empresaCodigo, $modoFacturacionPuntoventa) === (int) $numero) {
			return true;
		}

		// climov puede quedar sin cabecera venta legible (UNLOAD/permisos) tras fallo a mitad
		return $this->existeClimovAnita($tipo, $letra, $puntoventa, $numero);
	}

	/**
	 * ¿Hay movimiento de CC Anita (climov) para el comprobante?
	 */
	private function existeClimovAnita($tipo, $letra, $puntoventa, $numero): bool
	{
		return $this->listarClimovAnitaComprobante($tipo, $letra, $puntoventa, $numero) !== [];
	}

	/**
	 * Lectura climov del comprobante con reintentos (el bridge a veces responde vacío en falso).
	 *
	 * @return list<object>
	 */
	private function listarClimovAnitaComprobante($tipo, $letra, $puntoventa, $numero, int $intentos = 5): array
	{
		$mejor = [];
		for ($i = 1; $i <= $intentos; $i++) {
			try {
				$apiAnita = new ApiAnita();
				$data = [
					'acc' => 'list',
					'tabla' => 'climov',
					'sistema' => 'ventas',
					'campos' => 'rowid,cliv_cliente,cliv_nro,cliv_nro_cuota,cliv_monto',
					'whereArmado' => " WHERE cliv_tipo = '".$tipo."' AND
						cliv_letra = '".$letra."' AND
						cliv_sucursal = '".$puntoventa."' AND
						cliv_nro = '".$numero."' ",
				];
				$this->aplicarPathSistemaAnitaComprobante($data, $puntoventa);
				$filas = ApiAnita::decodificarListaFilas($apiAnita->apiCall($data));
				if (count($filas) > count($mejor)) {
					$mejor = $filas;
				}
				if ($filas !== [] || $i === $intentos) {
					return $mejor !== [] ? $mejor : $filas;
				}
			} catch (\Throwable $e) {
				Log::warning('facturacion.anita_bridge.listar_climov.fallo', [
					'tipo' => $tipo,
					'letra' => $letra,
					'sucursal' => $puntoventa,
					'nro' => $numero,
					'intento' => $i,
					'msg' => $e->getMessage(),
				]);
				if ($i === $intentos) {
					return $mejor;
				}
			}
			usleep(150000);
		}

		return $mejor;
	}

	/**
	 * Deja una sola fila climov por cliente + cuota + monto (borra las copias exactas por rowid).
	 * Evita deuda inflada tras reintentos / defer que reinsertan la misma cuota.
	 */
	private function purgarClimovAnitaDuplicadosCuota($tipo, $letra, $puntoventa, $numero): void
	{
		$filas = $this->listarClimovAnitaComprobante($tipo, $letra, $puntoventa, $numero);
		$porCuota = [];
		foreach ($filas as $fila) {
			$rowid = (int) ($fila->rowid ?? 0);
			if ($rowid <= 0) {
				continue;
			}
			$clave = trim((string) ($fila->cliv_cliente ?? ''))
				.'|'.(int) ($fila->cliv_nro_cuota ?? 1)
				.'|'.number_format((float) ($fila->cliv_monto ?? 0), 2, '.', '');
			$porCuota[$clave][] = $rowid;
		}

		$borrados = 0;
		foreach ($porCuota as $cuota => $rowids) {
			sort($rowids);
			array_shift($rowids);
			foreach ($rowids as $rowid) {
				$apiAnita = new ApiAnita();
				$data = [
					'acc' => 'delete',
					'sistema' => 'ventas',
					'tabla' => 'climov',
					'whereArmado' => " WHERE cliv_tipo = '".$tipo."' AND
						cliv_letra = '".$letra."' AND
						cliv_sucursal = '".$puntoventa."' AND
						cliv_nro = '".$numero."' AND
						rowid = ".$rowid,
				];
				$this->aplicarPathSistemaAnitaComprobante($data, $puntoventa);
				try {
					$apiAnita->apiCallEscritura($data, 'climov delete dup cuota '.$cuota.' rowid '.$rowid, 'facturacion.anita_bridge.fallo', true);
					$borrados++;
				} catch (\Throwable $e) {
					Log::warning('facturacion.anita_bridge.climov_purge_fallo', [
						'tipo' => $tipo,
						'letra' => $letra,
						'sucursal' => $puntoventa,
						'nro' => $numero,
						'cuota' => $cuota,
						'rowid' => $rowid,
						'msg' => $e->getMessage(),
					]);
				}
			}
		}

		if ($borrados > 0) {
			Log::warning('facturacion.anita_bridge.climov_duplicados_purgados', [
				'tipo' => $tipo,
				'letra' => $letra,
				'sucursal' => $puntoventa,
				'nro' => $numero,
				'borrados' => $borrados,
			]);
		}
	}

	/**
	 * En AGG ninguna factura (administración, gastronomía, estacionamiento, facturación local) va a Anita.
	 * El Bierzo y el resto de instalaciones no cambian.
	 */
	private function replicaVentaAdministrativaEnAnita(): bool
	{
		return ! EntornoEmpresaSupport::esAgg();
	}

	/**
	 * Pedido, remito, mostrador y división Villafranca. En El Bierzo el flag
	 * BIERZO_FACTURACION_GRABA_ANITA puede apagar el bridge sin tocar gastronomía.
	 */
	private function replicaFacturacionAdministrativaEnAnita(): bool
	{
		if (! $this->replicaVentaAdministrativaEnAnita()) {
			return false;
		}
		if (FacturacionAnitaGrabacionSupport::habilitada()) {
			return true;
		}

		FacturacionAnitaGrabacionSupport::logSiApagada();

		return false;
	}

	/**
	 * Graba en Anita; si el número ya existe (huérfano tras rollback), lo borra y reintenta una vez.
	 * Si el reintento también falla dejando parciales, vuelve a borrar para no dejar climov/venta huérfanos.
	 * No consulta Anita antes de grabar (evita latencia en cada factura).
	 *
	 * @return array{error: string, mensaje?: string}|string
	 */
	private function grabaAnitaConReintentoPorDuplicado(
		$puntoventa,
		string $letra,
		$puntoventaremito,
		$numeroremito,
		array $venta,
		$dataCAE,
		$conceptostotales,
		$cuentacorriente,
		$datatalle,
		$signo,
		$codigoTipoTransaccion,
		$pedido_id,
		$flGrabaStock,
		$numeroOrdenventa,
		$codigoCentrocosto,
		$referenciaFactura,
		$empresaCodigo,
		$servidor = null,
		$ifx_server = null,
		bool $modoMinimoAnita = false,
		bool $sinCuentaCorrienteAnita = false,
		bool $omitirStkmovAnita = false,
		bool $omitirNumeraAnitaFin = false,
		?string $modoFacturacionPuntoventa = null,
	) {
		$anita = self::grabaAnita(
			$puntoventa,
			$letra,
			$puntoventaremito,
			$numeroremito,
			$venta,
			$dataCAE,
			$conceptostotales,
			$cuentacorriente,
			$datatalle,
			$signo,
			$codigoTipoTransaccion,
			$pedido_id,
			$flGrabaStock,
			$numeroOrdenventa,
			$codigoCentrocosto,
			$referenciaFactura,
			$servidor,
			$ifx_server,
			$modoMinimoAnita,
			$sinCuentaCorrienteAnita,
			$omitirStkmovAnita,
			$omitirNumeraAnitaFin,
			$modoFacturacionPuntoventa,
		);

		if (! $this->debeLiberarComprobanteHuerfanoEnAnita($anita, $venta, $letra, $puntoventa, $empresaCodigo, $modoFacturacionPuntoventa)) {
			return $this->normalizarResultadoGrabaAnita($anita);
		}

		$tipo = substr((string) ($venta['codigo'] ?? ''), 0, 3);
		$numero = $venta['numerocomprobante'];

		self::borraAnita($tipo, $letra, $puntoventa, $numero, $empresaCodigo, $modoMinimoAnita, $modoFacturacionPuntoventa);

		$anitaRetry = self::grabaAnita(
			$puntoventa,
			$letra,
			$puntoventaremito,
			$numeroremito,
			$venta,
			$dataCAE,
			$conceptostotales,
			$cuentacorriente,
			$datatalle,
			$signo,
			$codigoTipoTransaccion,
			$pedido_id,
			$flGrabaStock,
			$numeroOrdenventa,
			$codigoCentrocosto,
			$referenciaFactura,
			$servidor,
			$ifx_server,
			$modoMinimoAnita,
			$sinCuentaCorrienteAnita,
			$omitirStkmovAnita,
			$omitirNumeraAnitaFin,
			$modoFacturacionPuntoventa,
		);

		// Si el reintento también dejó parciales, limpiar para integridad ERP↔Anita
		if ($this->debeLiberarComprobanteHuerfanoEnAnita($anitaRetry, $venta, $letra, $puntoventa, $empresaCodigo, $modoFacturacionPuntoventa)) {
			self::borraAnita($tipo, $letra, $puntoventa, $numero, $empresaCodigo, $modoMinimoAnita, $modoFacturacionPuntoventa);
			Log::warning('facturacion.anita_bridge.reintento_fallo_limpieza', [
				'tipo' => $tipo,
				'letra' => $letra,
				'sucursal' => $puntoventa,
				'nro' => $numero,
				'msg' => is_array($anitaRetry) ? ($anitaRetry['mensaje'] ?? $anitaRetry['error'] ?? '') : '',
			]);
		}

		return $this->normalizarResultadoGrabaAnita($anitaRetry);
	}

	/**
	 * Ferli: el remito lleva el mismo número que la factura (política L8).
	 * Si el remito viene fijo desde un remito preexistente, no lo pisa.
	 *
	 * @param  int|string  $numeroremitoActual
	 * @return int|string
	 */
	protected function aplicarPoliticaNumeroRemitoFerli(bool $emiteRemito, int $numeroFactura, $numeroremitoActual)
	{
		if (! $emiteRemito || ! EntornoEmpresaSupport::esFerli()) {
			return $numeroremitoActual;
		}

		if ($this->numeroremitoFijoDesdeRemito !== null && (int) $this->numeroremitoFijoDesdeRemito > 0) {
			return (int) $this->numeroremitoFijoDesdeRemito;
		}

		return $numeroFactura > 0 ? $numeroFactura : $numeroremitoActual;
	}

	/**
	 * Valor de comprob.comp_pedido en Anita.
	 * Ferli (L8): ese campo es la cantidad de bultos del remito, no el nro de pedido.
	 * Otros: pedido ERP / orden de venta.
	 */
	private function compPedidoAnitaParaGraba(array $venta, $pedido_id, $numeroOrdenventa): int
	{
		if (EntornoEmpresaSupport::esFerli()) {
			return $this->cantidadBultoParaAnita($venta);
		}

		if (isset($pedido_id) && (int) $pedido_id > 0) {
			return (int) $pedido_id;
		}

		return (int) $numeroOrdenventa;
	}

	/**
	 * Convierte retornos legacy de grabaAnita (ej. string Errvend) a array con error.
	 */
	private function normalizarResultadoGrabaAnita($anita): array
	{
		if ($anita === 'Errvend') {
			return [
				'error' => 'Errvend',
				'mensaje' => 'No tiene vendedor asignado (clicomi/marca) en Anita.',
			];
		}

		if (! is_array($anita)) {
			if ($anita === 'Success' || $anita === true || $anita === null) {
				return [0 => 'Success'];
			}

			return [
				'error' => (string) $anita,
				'mensaje' => (string) $anita,
			];
		}

		return $anita;
	}

	/**
	 * mventa_id para leeVendedor/clicomi en Ferli (marca del artículo o del pedido).
	 */
	protected function asegurarMventaIdParaAnitaOt(array $dataFactura, $pedido): void
	{
		if (! empty($this->mventa_id)) {
			return;
		}

		$articuloId = (int) ($dataFactura[0]['articulo_id'] ?? 0);
		if ($articuloId > 0) {
			$marca = Articulo::query()->whereKey($articuloId)->value('mventa_id');
			if (! empty($marca)) {
				$this->mventa_id = $marca;

				return;
			}
		}

		if ($pedido && ! empty($pedido->mventa_id)) {
			$this->mventa_id = $pedido->mventa_id;
		}
	}

	/**
	 * Marca para clicomi al grabar Anita: pedido, o el artículo de la factura ya emitida.
	 *
	 * @param  array<string, mixed>  $venta
	 */
	private function resolverMventaIdParaClicomi(array $venta, $pedidoId): void
	{
		if (! empty($this->mventa_id)) {
			return;
		}

		$pedidoId = (int) $pedidoId;
		if ($pedidoId > 0) {
			$marcaPedido = DB::table('pedido')->where('id', $pedidoId)->value('mventa_id');
			if (! empty($marcaPedido)) {
				$this->mventa_id = $marcaPedido;

				return;
			}
		}

		$ventaId = (int) ($venta['id'] ?? 0);
		if ($ventaId <= 0) {
			return;
		}

		$articuloId = (int) DB::table('venta_emision')
			->where('venta_id', $ventaId)
			->where('articulo_id', '>', 0)
			->orderBy('id')
			->value('articulo_id');
		if ($articuloId <= 0) {
			return;
		}

		$marca = Articulo::query()->whereKey($articuloId)->value('mventa_id');
		if (! empty($marca)) {
			$this->mventa_id = $marca;
		}
	}

	/**
	 * Ferli: el asiento no puede superar el total de la venta.
	 * Local, mostrador, pedido y picking pasan por armaContabilidad.
	 *
	 * @param  list<array<string, mixed>>  $dataFactura
	 * @param  list<array<string, mixed>>  $conceptosTotales
	 * @param  list<array<string, mixed>>  $asientoContable
	 */
	private function assertAsientoIvaPrecioFerli(array $dataFactura, array $conceptosTotales, array $asientoContable): void
	{
		if (! EntornoEmpresaSupport::esFerli()) {
			return;
		}

		// Asiento ya con cliente (debe y haber): el control mira un solo lado,
		// ventas + IVA, que es el que no puede pasar el total.
		if ($this->asientoContableTieneMontosCruzados($asientoContable)) {
			$positivos = 0.0;
			$negativos = 0.0;
			foreach ($asientoContable as $lin) {
				$monto = (float) ($lin['monto'] ?? 0);
				if ($monto > 0) {
					$positivos += $monto;
				} elseif ($monto < 0) {
					$negativos += abs($monto);
				}
			}
			$ladoPositivo = $positivos >= $negativos;
			$unLado = [];
			foreach ($asientoContable as $lin) {
				$monto = (float) ($lin['monto'] ?? 0);
				if ($ladoPositivo && $monto > 0) {
					$unLado[] = $lin;
				} elseif (! $ladoPositivo && $monto < 0) {
					$copia = $lin;
					$copia['monto'] = abs($monto);
					$unLado[] = $copia;
				}
			}
			$asientoContable = $unLado;
		}

		FacturaAsientoIvaPrecioFerliSupport::assertCierra($dataFactura, $conceptosTotales, $asientoContable);
	}

	/**
	 * Falla antes de CAE si algún IVA no tiene Id AlicIVA válido (AFIP [10019]).
	 *
	 * @param  list<array<string, mixed>>  $impuestos
	 */
	protected function assertImpuestosAlicIvaParaArca(array $impuestos): void
	{
		foreach ($impuestos as $imp) {
			$id = (int) ($imp['id'] ?? 0);
			if ($id <= 0 || ! \App\Support\Ventas\ArcaMtxcaComprobanteTotalesSupport::esCondicionGravada($id)) {
				throw new Exception(
					'Impuesto sin Id AlicIVA ARCA válido (AFIP [10019]). '
					.'Revise impuesto.codigoarca / tasa. '
					.'id='.$id
					.' codigo='.($imp['codigo'] ?? '')
					.' alicuota='.($imp['alicuota'] ?? '')
				);
			}
		}
	}

	// Busca si existe la factura
	private function buscaVentaAnita($tipo, $letra, $puntoventa, $numero, $empresaCodigo = null, ?string $modoFacturacionPuntoventa = null)
	{
		$tipoVenta = KandikoAnitaVentaTipoSupport::tipoVentaAnitaBridge(
			(string) $tipo,
			(string) $puntoventa,
			$empresaCodigo,
			$modoFacturacionPuntoventa,
		);

		$apiAnita = new ApiAnita();
        $data = array( 'acc' => 'list', 
						'tabla' => 'venta', 
						'campos' => '
							ven_nro
						' ,
						'whereArmado' => " WHERE ven_tipo = '".$tipoVenta."' AND
												ven_letra = '".$letra."' AND
												ven_sucursal = '".$puntoventa."' AND
												ven_nro = '".$numero."'
						" );
		$this->aplicarPathSistemaAnitaComprobante($data, $puntoventa);							
		$raw = $apiAnita->apiCallEscritura($data);
		$err = ApiAnita::extraerMensajeError($raw);
		if ($err !== null) {
			throw new Exception('Error en grabación Anita (consulta comprobante): '.$err);
		}

		// Sin filas = comprobante no existe aún en Informix (caso esperado antes de grabar).
		$fila = ApiAnita::primeraFilaLista((string) $raw);
		if ($fila !== null && isset($fila->ven_nro)) {
			return $fila->ven_nro;
		}

		return 0;
	}

	/**
	 * Reserva numeración CAEA en ERP (con lock) si el PV es mod A y aún no hay número forzado.
	 *
	 * @param  array<string, mixed>  $data
	 * @return array{error:string}|null
	 */
	private function aplicarReservaNumeracionCaeaEnData(array &$data, object $puntoventa, object $tipotransaccion, string $letra): ?array
	{
		if (($puntoventa->modofacturacion ?? '') !== 'A') {
			return null;
		}

		if (! empty($data['numerocomprobante_forzado'])) {
			return null;
		}

		$error = CaeaEmisionNumeracionSupport::aplicarReservaNumeracionAlPayload(
			$data,
			$puntoventa,
			$tipotransaccion,
			$letra,
		);

		if ($error !== null) {
			return ['error' => $error];
		}

		return null;
	}

	/**
	 * @param  array<string, mixed>  $data
	 */
	private function propagarOmitirNumeraAnitaFinEnOpcionesEmision(array &$data): void
	{
		if (empty($data['_omitir_numera_anita_fin'])) {
			return;
		}

		if (! is_array($data['opciones_emision'] ?? null)) {
			$data['opciones_emision'] = [];
		}

		$data['opciones_emision']['omitir_numera_anita_fin'] = true;
		unset($data['_omitir_numera_anita_fin']);
	}

	/**
	 * @param  array<string, mixed>  $data
	 * @return int|array{error:string}
	 */
	/**
	 * @param  array<string, mixed>  $payload
	 * @return array<string, mixed>
	 */
	private function conSugerenciaTipoPreview(array $payload, object $cliente, float $totalComprobante, string $letra): array
	{
		return array_merge(
			$payload,
			TipoComprobantePreviewSupport::desdeCliente($cliente, $totalComprobante, $letra)
		);
	}

	/**
	 * Rearma FAC/FCE según cliente receptor MiPyME y monto. No toca NC/ND.
	 *
	 * @param  array<string, mixed>  $data
	 */
	private function aplicarTipotransaccionSegunClienteMonto(
		array &$data,
		object $cliente,
		float $totalComprobante,
		string $letra,
		int|string|null &$tipoTransaccionId
	): void {
		$actual = (int) ($tipoTransaccionId ?: ($data['tipotransaccion_id'] ?? 0));
		$resuelto = TipoComprobantePreviewSupport::resolverTipotransaccionId(
			$actual,
			$cliente,
			$totalComprobante,
			$letra
		);
		if ($resuelto <= 0) {
			return;
		}

		$data['tipotransaccion_id'] = $resuelto;
		$tipoTransaccionId = $resuelto;
	}

	/**
	 * Guarda de circuito AFIP (export vs local) para fact admin / pedido / remito.
	 * POS gastronomía, estacionamiento y facturación local pasan por generaComprobanteGeneral
	 * pero no aplican esta matriz (WSFE local / CF).
	 *
	 * @return array{error: string}|null
	 */
	private function errorCircuitoAfipFacturacion(
		array &$data,
		?object $cliente,
		?object $tipotransaccion,
		?string $codigoDocumento = null,
	): ?array {
		if ($this->esEmisionPos($data)) {
			return null;
		}
		// Pata Villafranca: PV manual fijado por el plan de división; la pata Bierzo ya pasó la guarda.
		if ($this->esTramoDivisionVillafranca($data)) {
			return null;
		}
		// NC de una factura Villafranca: va al PV manual de esa factura. La preferencia la mandaría a 00010 (CAE).
		if ($this->esNotaCreditoSobrePataVillafranca($data, $tipotransaccion)) {
			return null;
		}

		// RIN usa PV manual. La preferencia de factura reescribe ese PV a uno CAE.
		if (! FacturacionCircuitoAfipSupport::esTipoRin($tipotransaccion)) {
			$this->asegurarPuntoventaFacturaPreferencia($data);
		}

		$puntoventa = $this->puntoventaRepository->find($data['puntoventa_id'] ?? 0);
		$letra = FacturacionCircuitoAfipSupport::letraClienteDesdeModelo($cliente);
		if ($letra === '' && $cliente && ! empty($cliente->condicioniva_id)) {
			$cond = $this->condicionivaRepository->find($cliente->condicioniva_id);
			$letra = strtoupper(trim((string) ($cond->letra ?? '')));
		}

		$mensaje = FacturacionCircuitoAfipSupport::mensajeErrorSiInvalido(
			$puntoventa,
			$tipotransaccion,
			$letra !== '' ? $letra : null,
			$codigoDocumento,
			(int) ($data['incoterm_id'] ?? $this->incoterm_id ?? 0),
		);

		return $mensaje !== null ? ['error' => $mensaje] : null;
	}

	/**
	 * Clarisa/producción: fuerza PV 00010. Resto: si mandaron remito/manual sin WS, usa el default apto.
	 */
	private function asegurarPuntoventaFacturaPreferencia(array &$data): void
	{
		if ($this->esTramoDivisionVillafranca($data)) {
			return;
		}

		$pvId = (int) ($data['puntoventa_id'] ?? 0);
		if (PedidoFacturaAnitaArchivosSupport::esPuntoVentaDivision($pvId)) {
			return;
		}

		// NC referenciada a una factura: su PV ya se copió de la factura origen; no pisarlo con la preferencia.
		if ((int) ($data['venta_id'] ?? 0) > 0
			&& VentaNotaCreditoPrecioLiteralSupport::esNotaCreditoTipotransaccionId((int) ($data['tipotransaccion_id'] ?? 0))) {
			return;
		}

		$login = (string) (auth()->user()->usuario ?? '');
		$normalizado = UsuarioPreferenciaFacturacionSupport::normalizarPuntoventaFacturaId(
			$pvId > 0 ? $pvId : null,
			$login
		);
		if ($normalizado && (int) $normalizado !== $pvId) {
			$data['puntoventa_id'] = (int) $normalizado;
		}
	}

	/**
	 * Pata Villafranca (PV división 00015 / reparto 101, modo manual): su PV lo fija el plan,
	 * no la preferencia del usuario. Normalizarlo la manda al PV de prueba y pisa la preferencia.
	 */
	private function esNotaCreditoSobrePataVillafranca(array $data, ?object $tipotransaccion): bool
	{
		$pvId = (int) ($data['puntoventa_id'] ?? 0);
		if ($pvId <= 0 || ! $tipotransaccion || ! $tipotransaccion->esNotaCredito()) {
			return false;
		}

		return PedidoFacturaAnitaArchivosSupport::esPuntoVentaDivision($pvId);
	}

	private function esTramoDivisionVillafranca(array $data): bool
	{
		$pvDivision = (int) ($this->puntoVentaDivision_id ?? 0);

		return $pvDivision > 0 && (int) ($data['puntoventa_id'] ?? 0) === $pvDivision;
	}

	/**
	 * WSFEX [1640]: Incoterms obligatorio y del catálogo AFIP en FAC/FAE/FAF export.
	 *
	 * @return array{error: string}|null
	 */
	protected function errorIncotermsWsfexSiCorresponde(?object $puntoventa, ?object $tipotransaccion): ?array
	{
		if (! FacturacionCircuitoAfipSupport::esPuntoventaExportacion($puntoventa)) {
			return null;
		}

		$abrev = strtoupper(trim((string) ($tipotransaccion->abreviatura ?? '')));
		if (in_array($abrev, ['NCE', 'NDE', 'NCD'], true)) {
			return null;
		}

		$mensaje = \App\Support\Ventas\ArcaWsfexIncotermsSupport::mensajeSiFaltaEnExportacion(
			true,
			(string) ($this->abreviaturaIncoterm ?? ''),
			true,
		);

		return $mensaje !== null ? ['error' => $mensaje] : null;
	}

	/**
	 * CAE/WSFEX (modos C/E ARCA online): el número lo fija ARCA. Si ese número lo ocupa un espejo
	 * Anita de consulta sin CAE, lo suelta dentro de la transacción de emisión.
	 */
	/**
	 * El preview del POS puede llegar atrasado: ese número ya está en el ERP.
	 * Pedir el mismo a ARCA autoriza un CAE que después no se puede grabar.
	 */
	private function numeroFiscalYaOcupadoEnErp(object $puntoventa, string $codigoTipoTransaccion, int $numero): bool
	{
		$puntoventaId = (int) ($puntoventa->id ?? 0);
		$codigoAfip = (int) preg_replace('/\D+/', '', $codigoTipoTransaccion);
		if ($puntoventaId <= 0 || $codigoAfip <= 0 || $numero <= 0) {
			return false;
		}
		if (! Schema::hasColumn('venta', 'codigo_afip')) {
			return false;
		}

		$ocupado = Venta::query()
			->where('puntoventa_id', $puntoventaId)
			->where('codigo_afip', $codigoAfip)
			->where('numerocomprobante', $numero)
			->exists();
		if ($ocupado) {
			Log::info('facturacion.numeracion.preview_ocupado', [
				'puntoventa_id' => $puntoventaId,
				'codigo_afip' => $codigoAfip,
				'numerocomprobante' => $numero,
			]);
		}

		return $ocupado;
	}

	private function cederNumeroArcaSiLoOcupaEspejoAnita(object $puntoventa, string $codigoTipoTransaccion, int $numero): void
	{
		$modo = (string) ($puntoventa->modofacturacion ?? '');
		if (! FacturacionCircuitoAfipSupport::esModoEmisionArcaOnline($modo) || $numero <= 0) {
			return;
		}

		$codigoAfip = (int) preg_replace('/\D+/', '', $codigoTipoTransaccion);
		VentaNumerocomprobanteUnicidadSupport::cederNumeroFiscalSiEspejoAnitaSinCae(
			(int) ($puntoventa->id ?? 0),
			$codigoAfip,
			$numero,
		);
	}

	/**
	 * Tras colisión / lock wait al INSERT de venta: pide el siguiente número.
	 * El Bierzo (CAEA): reserva atómica en venta_serie_numerador.
	 * Resto: max ERP + 1 (sin cambiar el comportamiento AGG).
	 */
	private function siguienteNumerocomprobanteTrasColision(
		object $puntoventa,
		object $tipotransaccion,
		string $letra,
		?object $cliente,
		$totalComprobante,
		int $numeroColisionado = 0,
	): int {
		$empresaId = (int) ($puntoventa->empresa_id ?? 0) ?: null;
		$modoCliente = is_object($cliente) ? ($cliente->modoFacturacion ?? $cliente->modofacturacion ?? null) : null;
		$totalAbs = abs((float) $totalComprobante);

		if (EntornoEmpresaSupport::esElBierzo()) {
			$tipo = $tipotransaccion instanceof Tipotransaccion
				? $tipotransaccion
				: Tipotransaccion::query()->find((int) ($tipotransaccion->id ?? 0));
			if ($tipo instanceof Tipotransaccion) {
				$numero = CaeaEmisionNumeracionSupport::reservarSiguienteNumeroErp(
					(int) ($puntoventa->id ?? 0),
					$tipo,
					$letra,
					$empresaId,
					$modoCliente,
					$totalAbs,
				);
				if ($numero > 0) {
					return max($numero, $numeroColisionado + 1);
				}
			}
		}

		return max(
			VentaNumeracionEmpresaSupport::maxNumerocomprobanteErpDesdeTipotransaccion(
				(int) ($puntoventa->id ?? 0),
				$tipotransaccion->codigo ?? 0,
				$letra,
				$empresaId,
				$modoCliente,
				$totalAbs,
			) + 1,
			$numeroColisionado + 1,
		);
	}

	/**
	 * Deja en $data el modo FCE del cliente y el total, para numeración CAEA y ARCA.
	 */
	private function hidratarContextoFceCliente(array &$data, object $cliente, $totalComprobante): ?string
	{
		$modo = trim((string) ($cliente->modofacturacion ?? $cliente->modoFacturacion ?? ''));
		$data['modofacturacion_cliente'] = $modo !== '' ? $modo : null;
		$data['total_comprobante'] = (float) $totalComprobante;

		return $data['modofacturacion_cliente'];
	}

	private function tipoAnitaSegunCodigoAfip(object $tipotransaccion, $codigoTipoTransaccion): string
	{
		$codigo = (int) preg_replace('/\D+/', '', (string) $codigoTipoTransaccion);
		$abrev = strtoupper(trim((string) ($tipotransaccion->abreviatura ?? 'FAC')));

		if ($codigo >= 200) {
			return substr($abrev !== '' ? $abrev : 'F', 0, 1).'CE';
		}

		if ($codigo === 21 && $abrev === 'NCD') {
			return 'NCX';
		}

		return $abrev !== '' ? $abrev : 'FAC';
	}

	private function ultimoNumeroBaseModoCaea(
		array &$data,
		object $puntoventa,
		object $tipotransaccion,
		int $tipoTransaccionId,
		string $letra,
	) {
		$reservaErr = $this->aplicarReservaNumeracionCaeaEnData($data, $puntoventa, $tipotransaccion, $letra);
		if ($reservaErr !== null) {
			return $reservaErr;
		}

		$numeroForzado = (int) ($data['numerocomprobante_forzado'] ?? 0);
		if ($numeroForzado > 0) {
			return $numeroForzado - 1;
		}

		$ultimoErp = VentaNumeracionEmpresaSupport::maxNumerocomprobanteErpDesdeTipotransaccion(
			(int) ($puntoventa->id ?? 0),
			$tipotransaccion->codigo ?? 0,
			$letra,
			(int) ($puntoventa->empresa_id ?? 0) ?: null,
			$data['modofacturacion_cliente'] ?? null,
			isset($data['total_comprobante']) ? (float) $data['total_comprobante'] : null,
		);

		$codigoAfip = TipotransaccionCodigoAfipSupport::codigoAfipParaEmision(
			$tipotransaccion->codigo ?? 0,
			$letra,
			$data['modofacturacion_cliente'] ?? null,
			isset($data['total_comprobante']) ? (float) $data['total_comprobante'] : null,
		);

		return CaeaEmisionNumeracionSupport::aplicarPisoCaea(
			(int) ($puntoventa->id ?? 0),
			$ultimoErp,
			$codigoAfip,
		);
	}

	/**
	 * PV modo M. El Bierzo: max(ERP ARCA+letra+PV, Anita tipo+letra+sucursal); el caller suma 1.
	 * Ferli RIN: reserva en sistema_numerador (ERP) y devuelve base para el ++ del caller.
	 * AGG y resto: último comprobante del tipotransaccion_id en el PV (sin cambiar).
	 */
	private function ultimoNumeroBaseModoManual(
		object $puntoventa,
		object $tipotransaccion,
		string $letra,
		?object $cliente = null,
		$totalComprobante = null,
	): int {
		if (FerliRinNumeracionSupport::aplica($tipotransaccion)) {
			return FerliRinNumeracionSupport::reservarBaseParaIncremento(
				(int) ($puntoventa->empresa_id ?? 0)
			);
		}

		if (! EntornoEmpresaSupport::esElBierzo()) {
			$venta = $this->ventaRepository->traeUltimoComprobanteVenta(
				(int) ($tipotransaccion->id ?? 0),
				(int) ($puntoventa->id ?? 0),
				(int) ($puntoventa->empresa_id ?? 0) ?: null,
			);

			return $venta ? (int) $venta->numerocomprobante : 0;
		}

		$ultimoErp = VentaNumeracionEmpresaSupport::maxNumerocomprobanteErpDesdeTipotransaccion(
			(int) ($puntoventa->id ?? 0),
			$tipotransaccion->codigo ?? 0,
			$letra,
			(int) ($puntoventa->empresa_id ?? 0) ?: null,
			is_object($cliente) ? ($cliente->modoFacturacion ?? null) : null,
			$totalComprobante !== null ? (float) $totalComprobante : null,
		);

		$tipoAnita = ((string) ($tipotransaccion->codigo ?? '')) >= '200'
			? substr((string) ($tipotransaccion->abreviatura ?? ''), 0, 1).'CE'
			: (string) ($tipotransaccion->abreviatura ?? 'FAC');
		$path = PedidoFacturaAnitaArchivosSupport::esPuntoVentaDivision((int) ($puntoventa->id ?? 0))
			? PedidoFacturaAnitaArchivosSupport::PATH_VILLAFRANCA
			: null;

		$ultimoAnita = $this->ventaRepository->maxNumeroComprobanteAnitaBridge(
			$tipoAnita,
			$letra,
			(string) ($puntoventa->codigo ?? ''),
			$path,
		);

		return max($ultimoErp, $ultimoAnita);
	}

	/**
	 * Último número CAEA en ERP (sin consultar Anita).
	 */
	public function ultimoNumerocomprobanteAnitaCaea(object $puntoventa, object $tipotransaccion, string $letraComprobante): int
	{
		if (($puntoventa->modofacturacion ?? '') !== 'A') {
			return 0;
		}

		return VentaNumeracionEmpresaSupport::maxNumerocomprobanteErpDesdeTipotransaccion(
			(int) ($puntoventa->id ?? 0),
			$tipotransaccion->codigo ?? 0,
			$letraComprobante,
			(int) ($puntoventa->empresa_id ?? 0) ?: null,
		);
	}

	// Busca el ultimo numero de comprobante (Anita venta, acotado por tipo bridge de la empresa).
	private function buscaUltimoNumeroComprobante($tipo, $letra, $puntoventa, ?string $empresaCodigo = null, ?string $modoFacturacion = null)
	{
		$sucursal = is_object($puntoventa) ? (string) ($puntoventa->codigo ?? '') : (string) $puntoventa;
		$modo = $modoFacturacion ?? (is_object($puntoventa) ? ($puntoventa->modofacturacion ?? null) : null);

		if ($empresaCodigo === null && is_object($puntoventa) && ! empty($puntoventa->empresa_id)) {
			$empresaCodigo = Empresa::query()->whereKey((int) $puntoventa->empresa_id)->value('codigo');
		}

		$tipoVenta = KandikoAnitaVentaTipoSupport::tipoVentaAnitaBridge(
			(string) $tipo,
			$sucursal,
			$empresaCodigo,
			$modo,
		);

		$apiAnita = new ApiAnita();
        $data = array( 'acc' => 'list', 
						'tabla' => 'venta', 
						'campos' => '
							max(ven_nro) as ultimonumero
						' ,
						'whereArmado' => " WHERE ven_tipo = '".$tipoVenta."' AND
												ven_letra = '".$letra."' AND
												ven_sucursal = '".$sucursal."'
						" );
		$this->aplicarPathSistemaAnitaComprobante($data, $puntoventa);							
		$filaUltimo = ApiAnita::primeraFilaLista($apiAnita->apiCall($data));

		if ($filaUltimo !== null && isset($filaUltimo->ultimonumero)) {
			return $filaUltimo->ultimonumero;
		}

		return 0;
	}

	/**
	 * @param  array<string, mixed>|null  $opcionesEmision
	 */
	private function anitaTrasCommitAlFacturarHabilitado(?array $opcionesEmision): bool
	{
		$configKey = (is_array($opcionesEmision) && ! empty($opcionesEmision['origen_estacionamiento']))
			? 'estacionamiento.anita_tras_commit_al_facturar'
			: 'gastronomia.anita_tras_commit_al_facturar';

		return filter_var(config($configKey, true), FILTER_VALIDATE_BOOLEAN);
	}

	/**
	 * Replica en Informix una venta gastronomía diferida (post-commit de emitir-factura).
	 *
	 * @param  array<string, mixed>  $anitaPendiente
	 */
	/**
	 * Replica en Informix una factura de pedido diferida (El Bierzo, post-respuesta).
	 *
	 * @param  array<string, mixed>  $anitaPendiente
	 */
	/**
	 * @param  list<string>  $omitirTablas
	 */
	public function ejecutarAnitaPendientePedidoBierzo(array $anitaPendiente, array $omitirTablas = []): void
	{
		if (! FacturacionAnitaGrabacionSupport::habilitada()) {
			FacturacionAnitaGrabacionSupport::logSiApagada();

			return;
		}

		$venta = $anitaPendiente['venta'] ?? null;
		if (! is_array($venta)) {
			throw new \InvalidArgumentException('anita_pendiente de pedido sin datos de venta.');
		}

		$this->cantidadBulto = $this->cantidadBultoParaAnita($venta);

		$path = PedidoFacturaAnitaArchivosSupport::pathSistema($anitaPendiente);
		$this->prepararGrabacionPedidoAnitaDiferida($path, $omitirTablas);

		try {
			$anita = $this->grabaAnita(
				$anitaPendiente['puntoventa_codigo'] ?? 0,
				(string) ($anitaPendiente['letra'] ?? ''),
				$anitaPendiente['puntoventaremito_codigo'] ?? 0,
				$anitaPendiente['numeroremito'] ?? 0,
				$venta,
				$anitaPendiente['data_cae'] ?? [],
				$anitaPendiente['conceptos_totales'] ?? [],
				$anitaPendiente['cuentacorriente'] ?? [],
				$anitaPendiente['data_factura'] ?? [],
				$anitaPendiente['signo'] ?? 1.,
				$anitaPendiente['codigo_tipo_transaccion'] ?? '',
				(int) ($anitaPendiente['pedido_id'] ?? 0),
				true,
				(int) ($anitaPendiente['numero_orden_venta'] ?? 0),
				(int) ($anitaPendiente['codigo_centrocosto'] ?? 0),
				(string) ($anitaPendiente['referencia_factura'] ?? ''),
				null,
				null,
				! empty($anitaPendiente['modo_minimo_anita']),
				! empty($anitaPendiente['omitir_cuenta_corriente_anita']),
				! empty($anitaPendiente['omitir_stkmov_anita']),
				array_key_exists('omitir_numera_anita_fin', $anitaPendiente)
					? ! empty($anitaPendiente['omitir_numera_anita_fin'])
					: true,
				$anitaPendiente['modo_facturacion_puntoventa'] ?? null,
			);
		} finally {
			$this->anitaOmitirTablas = [];
		}

		if (is_array($anita) && isset($anita['error'])) {
			if ($this->esResultadoGrabaAnitaDuplicado($anita)) {
				return;
			}
			if ($anita['error'] === 'Errvend') {
				throw new \RuntimeException('Error en grabación Anita: el cliente no tiene vendedor asignado.');
			}

			$detalle = trim((string) ($anita['mensaje'] ?? $anita['error'] ?? 'Error desconocido'));

			throw new \RuntimeException('Error en grabación Anita: '.$detalle);
		}
	}

	/**
	 * @param  list<string>  $omitirTablas
	 */
	public function prepararGrabacionPedidoAnitaDiferida(?string $pathSistema, array $omitirTablas = []): void
	{
		$this->flGrabaComprobanteDividido = $pathSistema === PedidoFacturaAnitaArchivosSupport::PATH_VILLAFRANCA;
		$this->anitaOmitirTablas = $omitirTablas;
	}

	public function resetearGrabacionPedidoAnitaDiferida(): void
	{
		$this->anitaOmitirTablas = [];
		$this->flGrabaComprobanteDividido = false;
	}

	private function debeOmitirTablaAnita(string $tabla): bool
	{
		return in_array($tabla, $this->anitaOmitirTablas, true);
	}

	public function ejecutarAnitaPendienteGastronomia(array $anitaPendiente): void
	{
		if (! $this->replicaVentaAdministrativaEnAnita()) {
			return;
		}

		$venta = $anitaPendiente['venta'] ?? null;
		if (! is_array($venta)) {
			throw new \InvalidArgumentException('anita_pendiente sin datos de venta.');
		}

		$dataCae = $anitaPendiente['data_cae'] ?? [];
		if (! is_array($dataCae)) {
			$dataCae = [];
		}
		if (! empty($anitaPendiente['modo_minimo_anita'])) {
			\App\Support\Ventas\Gastronomia\GastronomiaAnitaVenGravadoSupport::aplicarCortesiaMinimaEnPayloadAnita(
				$venta,
				$dataCae,
				\App\Support\Ventas\Gastronomia\GastronomiaAnitaVenGravadoSupport::esCortesiaMinima((float) ($venta['total'] ?? 0))
					|| abs((float) ($venta['total'] ?? 0)) <= 0.001,
			);
			$anitaPendiente['venta'] = $venta;
			$anitaPendiente['data_cae'] = $dataCae;
		}

		PedidoFacturacionProfiler::etapa('anita_graba_inicio');
		$ifxPendiente = trim((string) ($anitaPendiente['ifx_server'] ?? ''));
		if ($ifxPendiente === '' && ! empty($anitaPendiente['modo_minimo_anita'])) {
			$ifxPendiente = (string) (\App\Support\Ventas\GastronomiaCrown\GastronomiaCrownAnitaBridgeSupport::parametrosEscritura()['ifx_server'] ?? '');
		}
		$anita = $this->grabaAnitaConReintentoPorDuplicado(
			$anitaPendiente['puntoventa_codigo'] ?? 0,
			(string) ($anitaPendiente['letra'] ?? ''),
			0,
			0,
			$venta,
			$anitaPendiente['data_cae'] ?? [],
			$anitaPendiente['conceptos_totales'] ?? [],
			$anitaPendiente['cuentacorriente'] ?? [],
			$anitaPendiente['data_factura'] ?? [],
			$anitaPendiente['signo'] ?? 1.,
			$anitaPendiente['codigo_tipo_transaccion'] ?? '',
			null,
			true,
			(int) ($anitaPendiente['numero_orden_venta'] ?? 0),
			(int) ($anitaPendiente['codigo_centrocosto'] ?? 0),
			(string) ($anitaPendiente['referencia_factura'] ?? ''),
			$anitaPendiente['empresa_codigo'] ?? '',
			null,
			$ifxPendiente !== '' ? $ifxPendiente : null,
			! empty($anitaPendiente['modo_minimo_anita']),
			! empty($anitaPendiente['omitir_cuenta_corriente_anita']),
			! empty($anitaPendiente['omitir_stkmov_anita']),
			! empty($anitaPendiente['omitir_numera_anita_fin']),
			$anitaPendiente['modo_facturacion_puntoventa'] ?? null,
		);
		PedidoFacturacionProfiler::etapa('anita_graba_fin');

		if (is_array($anita) && isset($anita['error'])) {
			if ($anita['error'] === 'Errvend') {
				throw new \RuntimeException('Error en grabación Anita: el cliente no tiene vendedor asignado.');
			}

			$detalle = trim((string) ($anita['mensaje'] ?? $anita['error'] ?? 'Error desconocido'));

			throw new \RuntimeException('Error en grabación Anita: '.$detalle);
		}

		// Crown: resumen POS en resvta (a-comandera), además de venta/vengrav/vencae.
		if (! empty($anitaPendiente['modo_minimo_anita'])) {
			$ventaIdResvta = (int) ($anitaPendiente['venta_id'] ?? $venta['id'] ?? 0);
			if ($ventaIdResvta > 0) {
				\App\Support\Ventas\GastronomiaCrown\GastronomiaAnitaResvtaCrownSupport::grabarTrasVenta(
					$ventaIdResvta,
					$anitaPendiente,
				);
			}
		}
	}

	/**
	 * Borra factura en Anita (ventas +, opcionalmente, contab).
	 * Detalle (stkmov, vengrav, …) antes que cabecera (venta). Cada DELETE es best-effort:
	 * un fallo en una tabla no impide borrar el resto (evita huérfanos tras error 239).
	 *
	 * @param  bool  $omitirContabilidadAnita  true en gastronomía modo mínimo: no toca subdiario/ctamov
	 *                                         ni tablas que el modo mínimo nunca inserta
	 *                                         (comprob, compaux, venibr, climov; ver config gastronomia.anita_modo_minimo).
	 */
	public function borraAnita($tipo, $letra, $puntoventa, $numero, $empresa, bool $omitirContabilidadAnita = false, ?string $modoFacturacionPuntoventa = null)
	{
		$tipo = (string) $tipo;
		$letra = (string) $letra;
		$puntoventa = (string) $puntoventa;
		$numero = (string) $numero;
		// Modo mínimo = venta + vengrav + vencae (+ resvta Crown). No borrar lo que no se grabó:
		// en IFX gastronomía Crown `venibr` ni siquiera existe (error 206 → spam digest).
		$modoMinimo = $omitirContabilidadAnita;

		if (config('app.empresa') == 'Calzados Ferli') {
			$this->borraAnitaDeleteSeguro('stkvmed', 'stkvmed delete', 'ventas', "
				WHERE stkvm_tipo = '".$tipo."' AND
					stkvm_letra = '".$letra."' AND
					stkvm_sucursal = '".$puntoventa."' AND
					stkvm_nro = '".$numero."'
			", $puntoventa);
		}

		// stkmov: modo mínimo omite platos, pero insumos de fórmula pueden haberse grabado.
		$this->borraAnitaDeleteSeguro('stkmov', 'stkmov delete', 'ventas', "
			WHERE stkv_tipo = '".$tipo."' AND
				stkv_letra = '".$letra."' AND
				stkv_sucursal = '".$puntoventa."' AND
				stkv_nro = '".$numero."'
		", $puntoventa);

		if (config('app.empresa') == 'Calzados Ferli') {
			$this->borraAnitaDeleteSeguro('compley', 'compley delete', 'ventas', "
				WHERE compl_tipo = '".$tipo."' AND
					compl_letra = '".$letra."' AND
					compl_sucursal = '".$puntoventa."' AND
					compl_nro = '".$numero."'
			", $puntoventa);
		}

		if (! $modoMinimo) {
			$this->borraAnitaDeleteSeguro('compaux', 'compaux delete', 'ventas', "
				WHERE compa_tipo = '".$tipo."' AND
					compa_letra = '".$letra."' AND
					compa_sucursal = '".$puntoventa."' AND
					compa_nro_fact = '".$numero."'
			", $puntoventa);

			$this->borraAnitaDeleteSeguro('comprob', 'comprob delete', 'ventas', "
				WHERE comp_tipo = '".$tipo."' AND
					comp_letra = '".$letra."' AND
					comp_sucursal = '".$puntoventa."' AND
					comp_nro_fact = '".$numero."'
			", $puntoventa);

			$this->borraAnitaDeleteSeguro('climov', 'climov delete', 'ventas', "
				WHERE cliv_tipo = '".$tipo."' AND
					cliv_letra = '".$letra."' AND
					cliv_sucursal = '".$puntoventa."' AND
					cliv_nro = '".$numero."'
			", $puntoventa);

			$this->borraAnitaDeleteSeguro('venibr', 'venibr delete', 'ventas', "
				WHERE veni_tipo = '".$tipo."' AND
					veni_letra = '".$letra."' AND
					veni_sucursal = '".$puntoventa."' AND
					veni_nro = '".$numero."'
			", $puntoventa);
		}

		$this->borraAnitaDeleteSeguro('vengrav', 'vengrav delete', 'ventas', "
			WHERE veng_tipo = '".$tipo."' AND
				veng_letra = '".$letra."' AND
				veng_sucursal = '".$puntoventa."' AND
				veng_nro = '".$numero."'
		", $puntoventa);

		$this->borraAnitaDeleteSeguro('vencae', 'vencae delete', 'ventas', "
			WHERE venc_tipo = '".$tipo."' AND
				venc_letra = '".$letra."' AND
				venc_sucursal = '".$puntoventa."' AND
				venc_nro = '".$numero."'
		", $puntoventa);

		if ($modoMinimo || \App\Support\Configuracion\EntornoEmpresaSupport::esCrown()) {
			$this->borraAnitaDeleteSeguro('resvta', 'resvta delete', 'ventas', "
				WHERE resv_tipo = '".$tipo."' AND
					resv_letra = '".$letra."' AND
					resv_sucursal = '".$puntoventa."' AND
					resv_nro = '".$numero."'
			", $puntoventa);
		}

		$tipoVentaAnita = KandikoAnitaVentaTipoSupport::tipoVentaAnitaBridge($tipo, $puntoventa, $empresa, $modoFacturacionPuntoventa);

		$this->borraAnitaDeleteSeguro('venta', 'venta delete', 'ventas', "
			WHERE ven_tipo = '".$tipoVentaAnita."' AND
				ven_letra = '".$letra."' AND
				ven_sucursal = '".$puntoventa."' AND
				ven_nro = '".$numero."'
		", $puntoventa);

		if (! $modoMinimo) {
			$this->borraAnitaDeleteSeguro('subdiario', 'subdiario delete', 'contab', "
				WHERE subd_sistema='V' AND subd_tipo = '".$tipo."' AND
					subd_letra = '".$letra."' AND
					subd_sucursal = '".$puntoventa."' AND
					subd_nro = '".$numero."'
			", $puntoventa);

			$this->borraAnitaDeleteSeguro('ctamov', 'ctamov delete', 'contab', "
				WHERE ctav_empresa='".$empresa."' AND ctav_tipo = '".$tipo."' AND
					ctav_letra = '".$letra."' AND
					ctav_sucursal = '".$puntoventa."' AND
					ctav_nro = '".$numero."'
			", $puntoventa);
		}
	}

	/**
	 * DELETE en Informix por comprobante; registra warning y continúa si falla (p. ej. tabla vacía o 239).
	 * Tabla inexistente (206): un solo warning por tabla/proceso (no satura el digest).
	 */
	private function borraAnitaDeleteSeguro(
		string $tabla,
		string $contexto,
		string $sistema,
		string $whereArmado,
		string $sucursal = '',
	): void {
		$apiAnita = new ApiAnita();
		$data = [
			'acc' => 'delete',
			'sistema' => $sistema,
			'tabla' => $tabla,
			'whereArmado' => $whereArmado,
		];

		$this->aplicarPathSistemaAnitaComprobante($data, $sucursal);

		try {
			// Log vacío: este método decide el nivel (tabla 206 una sola vez; resto warning).
			$apiAnita->apiCallEscritura($data, $contexto, '');
		} catch (\Throwable $e) {
			$msg = $e->getMessage();
			if ($this->esErrorAnitaTablaInexistente($msg)) {
				static $tablasInexistentesAvisadas = [];
				$key = $sistema.'|'.$tabla;
				if (! isset($tablasInexistentesAvisadas[$key])) {
					$tablasInexistentesAvisadas[$key] = true;
					Log::warning('facturacion.anita_bridge.borra_tabla_inexistente', [
						'contexto' => $contexto,
						'tabla' => $tabla,
						'sistema' => $sistema,
						'msg' => $msg,
					]);
				}

				return;
			}
			Log::warning('facturacion.anita_bridge.borra_omitido', [
				'contexto' => $contexto,
				'tabla' => $tabla,
				'msg' => $msg,
			]);
		}
	}

	private function esErrorAnitaTablaInexistente(string $mensaje): bool
	{
		return str_contains($mensaje, 'is not in the database')
			|| str_contains($mensaje, '206: The specified table');
	}

	public function grabaVenCae($tipo, $letra, $puntoventa, $numerocomprobante, $cae, $fechavencimientocae)
	{
		// Graba cae en anita
		$apiAnita = new ApiAnita();

		if (config('app.empresa') == 'AGG')
			$data = array( 	'tabla' => 'vencae', 	
						'acc' => 'insert',
						'campos' => ' 
							venc_tipo, venc_letra, venc_sucursal, venc_nro, venc_nro_cae, venc_fecha_vto',
						'valores' => "
							'".$tipo."',
							'".$letra."',
							'".$puntoventa."',
							'".$numerocomprobante."',
							'".$cae."',
							'".$fechavencimientocae."'
						"
				);
		else
			$data = array( 	'tabla' => 'vencae', 	
						'acc' => 'insert',
						'campos' => ' 
							venc_tipo, venc_letra, venc_sucursal, venc_nro, venc_nro_cae, venc_fecha_vto,
							venc_nro_id, venc_nro_sec ',
						'valores' => "
							'".$tipo."',
							'".$letra."',
							'".$puntoventa."',
							'".$numerocomprobante."',
							'".$cae."',
							'".$fechavencimientocae."',
							'".'1'."',
							'".'1'."'
						"
				);
		$this->aplicarPathSistemaAnitaComprobante($data, $puntoventa);							
		$errVencae = $this->apiCallAnitaEscritura($apiAnita, $data, 'vencae insert');
		if ($errVencae !== null) {
			if ($this->esErrorDuplicadoComprobanteEnAnita((string) ($errVencae['mensaje'] ?? ''))) {
				return 'Success';
			}

			return 'Error';
		}

		return 'Success';
	}

	public function leeFactura($id)
	{
		// Lee venta
		return $this->ventaRepository->find($id);

		// Lee items
	}

	/**
	 * Comprobantes asociados ARCA desde una venta origen (NC/ND).
	 *
	 * @return list<array{tipo: int, ptovta: int, nro: int, cuit?: string, cbtefch?: string}>
	 */
	private function armaComprobantesAsociadosDesdeFactura($factura, $empresa = null, int $codigoTipoNcNd = 0): array
	{
		if (! $factura) {
			return [];
		}
		$asoc = ArcaFceNcMostradorSupport::parsearCodigoComprobante(trim((string) ($factura->codigo ?? '')));
		if ($asoc === null) {
			return [];
		}

		return ArcaFceNcMostradorSupport::asociadosParaArca(
			[$asoc],
			$codigoTipoNcNd,
			$empresa,
			$factura
		);
	}

	public function leeNumeroOperacionSubdiario()
	{
		// Lee numero de operacion
		$apiAnita = new ApiAnita();
		$data = array( 
			'acc' => 'list', 
			'tabla' => 'numerador', 
			'campos' => '
				num_ult_numero
			' , 
			'whereArmado' => " WHERE num_clave='500' " 
		);
		$this->aplicarPathSistemaAnitaComprobante($data, $puntoventa);					
		$fila = ApiAnita::primeraFilaLista($apiAnita->apiCall($data));
		if ($fila === null || ! isset($fila->num_ult_numero)) {
			throw new Exception('No pudo leer numerador de operación en Anita');
		}

		$numeroOperacion = (int) $fila->num_ult_numero + 1;

		// Actualiza numero
		$apiAnita = new ApiAnita();
		$data = array( 'acc' => 'update', 
					'tabla' => 'numerador', 
					'valores' => 
						" num_ult_numero = '".$numeroOperacion."' ", 
					'whereArmado' => " WHERE num_clave = '500' " );
		$this->aplicarPathSistemaAnitaComprobante($data, $puntoventa);								
		$errNumerador = $this->apiCallAnitaEscritura($apiAnita, $data, 'numerador update');
		if ($errNumerador !== null) {
			throw new Exception($errNumerador['mensaje']);
		}

		return $numeroOperacion;
	}

	/**
	 * Invierte el asiento de la factura origen para una NC del mismo importe.
	 * Si la NC es parcial (el total no cierra con el debe de la factura), devuelve
	 * vacío: el caller arma el asiento desde los renglones de la NC.
	 * Si las piernas tienen el mismo absoluto (caso típico 2 cuentas), usa el total
	 * del comprobante al centavo: round(suma cruda) puede dar .39 y el total .38.
	 *
	 * @return list<array{empresa_id:int, cuentacontable_id:mixed, monto:float, centrocosto_id:?int}>
	 */
	private function asientoInvertidoDesdeFactura($asientoFactura, float $totalComprobante, int $empresaId): array
	{
		$movimientos = $asientoFactura->asiento_movimientos ?? collect();
		if ($movimientos->isEmpty()) {
			return [];
		}

		$totalAbs = VentaImporteDosDecimalesSupport::redondear(abs($totalComprobante));
		$totalOrigen = 0.0;
		$absMontos = [];
		foreach ($movimientos as $movimiento) {
			$montoFac = (float) $movimiento->monto;
			$abs = abs($montoFac);
			if ($abs <= 0.009) {
				continue;
			}
			$absMontos[] = $abs;
			if ($montoFac > 0) {
				$totalOrigen += $montoFac;
			}
		}
		$totalOrigen = VentaImporteDosDecimalesSupport::redondear($totalOrigen);
		// NC parcial: el asiento de la factura es de otro importe. Devolver vacío
		// para que el caller arme el asiento desde los renglones de la NC.
		if ($totalOrigen > 0.02 && abs($totalOrigen - $totalAbs) > 0.05) {
			return [];
		}

		$mismoAbsoluto = $absMontos !== []
			&& (max($absMontos) - min($absMontos)) < 0.02;

		$asientoContable = [];
		$empresaAsiento = (int) ($asientoFactura->empresa_id ?? $empresaId);
		foreach ($movimientos as $movimiento) {
			$montoFac = (float) $movimiento->monto;
			if (abs($montoFac) < 0.009) {
				continue;
			}
			$signoFac = $montoFac >= 0 ? 1. : -1.;
			$montoNc = $mismoAbsoluto
				? (-1 * $signoFac * $totalAbs)
				: VentaImporteDosDecimalesSupport::redondear($montoFac * -1);

			$ccLinea = (int) ($movimiento->centrocosto_id ?? 0);
			$asientoContable[] = [
				'empresa_id' => $empresaAsiento,
				'cuentacontable_id' => $movimiento->cuentacontable_id,
				'centrocosto_id' => $ccLinea > 0 ? $ccLinea : null,
				'monto' => $montoNc,
			];
		}

		return $asientoContable;
	}

	/**
	 * Id de cuenta contable en el plan de $empresaId (mismo código Anita).
	 * Si la cuenta ya es de esa empresa, devuelve el mismo id; si no hay equivalente, 0.
	 */
	private function resolverCuentaContableIdParaEmpresa(int $cuentacontableId, int $empresaId): int
	{
		if ($cuentacontableId <= 0 || $empresaId <= 0) {
			return 0;
		}

		$cuenta = $this->cuentacontableRepository->findPorId($cuentacontableId);
		if (! $cuenta) {
			return 0;
		}

		if ((int) $cuenta->empresa_id === $empresaId) {
			return (int) $cuenta->id;
		}

		$enEmpresa = $this->cuentacontableRepository->findPorCodigo($empresaId, $cuenta->codigo);

		return $enEmpresa ? (int) $enEmpresa->id : 0;
	}

	/**
	 * Solapa de asiento para factura de concepto o texto. La de artículos sigue el armado automático.
	 *
	 * @param  array<string, mixed>  $data
	 * @param  list<array<string, mixed>>  $dataFactura
	 * @param  list<array<string, mixed>>  $conceptosTotales
	 * @return list<array<string, mixed>>
	 */
	private function asientoContableMostrador(array $data, array $dataFactura, array $conceptosTotales, int $empresaId, float $total): array
	{
		$manual = ! $this->esEmisionPos($data)
			&& (int) ($data['venta_id'] ?? 0) <= 0
			&& FacturaMostradorAsientoManualSupport::lleva($dataFactura);
		$activo = (string) ($data['asiento_mostrador_activo'] ?? '0') === '1';

		if ($manual && $activo) {
			$publicado = FacturaMostradorAsientoManualSupport::desdeFormulario($data);
			if (isset($publicado['error'])) {
				throw new Exception($publicado['error']);
			}
			if ($publicado['lineas'] !== []) {
				$lineas = [];
				foreach ($publicado['lineas'] as $lin) {
					$id = $this->resolverCuentaContableIdParaEmpresa((int) $lin['cuentacontable_id'], $empresaId);
					if ($id <= 0) {
						throw new Exception('La cuenta del asiento no corresponde a la empresa de la factura. Revisá la solapa Asiento contable.');
					}
					$lin['cuentacontable_id'] = $id;
					$lineas[] = $lin;
				}

				return $lineas;
			}
		}

		$asiento = self::armaContabilidad($dataFactura, $conceptosTotales, $empresaId, $total, $manual);
		if ($manual) {
			foreach ($asiento as $lin) {
				if (abs((float) ($lin['monto'] ?? 0)) >= 0.01 && (int) ($lin['cuentacontable_id'] ?? 0) <= 0) {
					throw new Exception(FacturaMostradorAsientoManualSupport::MENSAJE_NETO_PENDIENTE);
				}
			}
		}

		return $asiento;
	}

	/**
	 * Líneas de la solapa: cliente, netos (pendientes si no hay cuenta) e impuestos asumidos.
	 *
	 * @param  array<string, mixed>  $calculo
	 * @param  array<string, mixed>  $request
	 * @return array{mostrar: bool, lineas: list<array<string, mixed>>, aviso?: string}|null
	 */
	public function previewAsientoMostrador(array $calculo, array $request): ?array
	{
		$dataFactura = $calculo['datosfactura'] ?? null;
		if (! is_array($dataFactura)) {
			return null;
		}
		if ($this->esEmisionPos($request) || (int) ($request['venta_id'] ?? 0) > 0) {
			return ['mostrar' => false, 'lineas' => []];
		}
		if (! FacturaMostradorAsientoManualSupport::lleva($dataFactura)) {
			return ['mostrar' => false, 'lineas' => []];
		}

		try {
			$puntoventa = $this->puntoventaRepository->find((int) ($request['puntoventa_id'] ?? 0));
			$empresaId = (int) ($puntoventa->empresa_id ?? 0);
			if ($empresaId <= 0) {
				return ['mostrar' => true, 'lineas' => [], 'aviso' => 'Elegí el punto de venta para armar el asiento.'];
			}
			$conceptos = is_array($calculo['conceptostotales'] ?? null) ? $calculo['conceptostotales'] : [];
			$asiento = self::armaContabilidad(
				$dataFactura,
				$conceptos,
				$empresaId,
				(float) ($calculo['totalcomprobante'] ?? 0),
				true
			);
			$cliente = $this->clienteQuery->traeClienteporId((int) ($request['cliente_id'] ?? 0));
			$tipo = null;
			$tipoId = (int) ($request['tipotransaccion_id'] ?? 0);
			if ($tipoId > 0) {
				try {
					$tipo = $this->tipotransaccionRepository->find($tipoId);
				} catch (\Throwable $e) {
					$tipo = null;
				}
			}

			return $this->lineasPreviewAsientoMostrador(
				$asiento,
				$cliente,
				$empresaId,
				$tipo && $tipo->esNotaCredito(),
				(int) ($request['moneda_id'] ?? 0)
			);
		} catch (\Throwable $e) {
			return ['mostrar' => true, 'lineas' => [], 'aviso' => $e->getMessage()];
		}
	}

	/**
	 * @param  list<array<string, mixed>>  $asiento
	 * @return array{mostrar: bool, lineas: list<array<string, mixed>>, aviso?: string}
	 */
	private function lineasPreviewAsientoMostrador(array $asiento, mixed $cliente, int $empresaId, bool $esNc, int $monedaId): array
	{
		$otras = [];
		$suma = 0.0;
		$iNeto = 0;
		$iConcepto = 0;
		foreach ($asiento as $lin) {
			$monto = round(abs((float) ($lin['monto'] ?? 0)), 2);
			if ($monto < 0.009) {
				continue;
			}
			$suma += $monto;
			$origen = (string) ($lin['origen'] ?? 'concepto');
			$clave = $origen === 'neto' ? 'neto:'.$iNeto++ : 'con:'.$iConcepto++;
			$cuentaId = (int) ($lin['cuentacontable_id'] ?? 0);
			$otras[] = [
				'clave' => $clave,
				'cuentacontable_id' => $cuentaId,
				'centrocosto_id' => (int) ($lin['centrocosto_id'] ?? 0),
				'debe' => $esNc ? $monto : 0.0,
				'haber' => $esNc ? 0.0 : $monto,
				'editable' => $cuentaId <= 0,
				'observacion' => trim((string) ($lin['observacion'] ?? '')) ?: 'Neto',
			];
		}

		$suma = round($suma, 2);
		$lineas = [];
		if ($suma >= 0.009) {
			$cuentaCliente = $this->cuentaDeudoresFactura($cliente, $empresaId);
			$clienteId = $cuentaCliente ? (int) $cuentaCliente->id : 0;
			$lineas[] = [
				'clave' => 'cliente',
				'cuentacontable_id' => $clienteId,
				'centrocosto_id' => 0,
				'debe' => $esNc ? 0.0 : $suma,
				'haber' => $esNc ? $suma : 0.0,
				'editable' => $clienteId <= 0,
				'observacion' => 'Clientes',
			];
		}
		foreach ($otras as $lin) {
			$lineas[] = $lin;
		}

		$ids = [];
		$ccIds = [];
		foreach ($lineas as $lin) {
			if ((int) $lin['cuentacontable_id'] > 0) {
				$ids[] = (int) $lin['cuentacontable_id'];
			}
			if ((int) $lin['centrocosto_id'] > 0) {
				$ccIds[] = (int) $lin['centrocosto_id'];
			}
		}
		$cuentas = [];
		foreach (array_unique($ids) as $id) {
			$cuenta = $this->cuentacontableRepository->findPorId($id);
			if ($cuenta) {
				$cuentas[$id] = $cuenta;
			}
		}
		$centros = $ccIds === []
			? collect()
			: Centrocosto::query()->whereIn('id', array_unique($ccIds))->get(['id', 'codigo', 'nombre'])->keyBy('id');

		$aviso = null;
		foreach ($lineas as &$lin) {
			$cuenta = $cuentas[(int) $lin['cuentacontable_id']] ?? null;
			$lin['codigo'] = $cuenta ? (string) $cuenta->codigo : '';
			$lin['nombre'] = $cuenta ? (string) $cuenta->nombre : '';
			$lin['moneda_id'] = $monedaId > 0 ? $monedaId : (int) ($cuenta->moneda_id ?? 1);
			$cc = $centros->get((int) $lin['centrocosto_id']);
			$lin['centrocosto_etiqueta'] = $cc
				? trim((string) $cc->codigo.' - '.(string) $cc->nombre)
				: '';
			if ((int) $lin['cuentacontable_id'] <= 0) {
				$aviso = FacturaMostradorAsientoManualSupport::MENSAJE_NETO_PENDIENTE;
			}
		}
		unset($lin);

		$out = ['mostrar' => true, 'lineas' => $lineas];
		if ($aviso !== null) {
			$out['aviso'] = $aviso;
		}

		return $out;
	}

	/**
	 * Impuesto o percepción sin cuenta, en la solapa del mostrador: el renglón queda para completarlo.
	 *
	 * @return array<string, mixed>
	 */
	private function lineaConceptoPendienteMostrador(int $empresaId, float $monto, string $observacion): array
	{
		$observacion = trim($observacion);

		return [
			'empresa_id' => $empresaId,
			'cuentacontable_id' => 0,
			'monto' => $monto,
			'origen' => 'concepto',
			'pendiente' => true,
			'observacion' => $observacion !== '' ? $observacion : 'Impuesto',
		];
	}

	private function cuentaDeudoresFactura(mixed $cliente, int $empresaId): ?object
	{
		$id = (int) ($cliente->cuentacontable_id ?? 0);
		if ($id > 0) {
			$resuelto = $this->resolverCuentaContableIdParaEmpresa($id, $empresaId);
			if ($resuelto > 0) {
				$cuenta = $this->cuentacontableRepository->findPorId($resuelto);
				if ($cuenta) {
					return $cuenta;
				}
			}
		}

		return $this->cuentacontableRepository->findPorCodigo($empresaId, config('cliente.DEUDORES_POR_VENTAS')) ?: null;
	}

	/**
	 * Línea con importe y sin cuenta de venta (ni fallback de config).
	 * Si se omite en silencio, el asiento llega a Anita con menos de dos piernas
	 * y el CAE ya fue pedido.
	 *
	 * @param  array<string, mixed>  $item
	 */
	private function mensajeLineaSinCuentaVenta(array $item): string
	{
		$sku = trim((string) ($item['sku'] ?? ''));
		$desc = trim((string) ($item['descripcion'] ?? ''));
		$quien = trim(($sku !== '' ? $sku.' ' : '').$desc);

		return 'No se puede armar el asiento: el artículo'
			.($quien !== '' ? ' '.$quien : '')
			.' no tiene cuenta contable de venta. Cárguela en el artículo y vuelva a facturar.';
	}

	public function armaContabilidad($dataFactura, $conceptostotales, $empresa_id, $total, bool $netosSinArticuloPendientes = false)
	{
		$asientoContable = [];

		// Saca el subtotal (neto fiscal Gravado/Exento). No cambia con la cuenta de venta.
		$subTotal = 0;
		foreach ($conceptostotales as $conc)
		{
			if (str_contains($conc['concepto'], 'Exento') ||
				str_contains($conc['concepto'], 'Gravado'))
				$subTotal = $conc['importe'];
		}

		// Fallback de cuenta solo si el renglón no trae concepto/artículo.
		$cuentaVenta = config('facturacion.CUENTACONTABLE_VENTA');
		if (strtoupper(config('app.empresa')) == 'AGG')
		{
			$tieneCuentaLinea = false;
			foreach ($dataFactura as $it) {
				if ((int) ($it['cuentacontable_id'] ?? 0) > 0) {
					$tieneCuentaLinea = true;
					break;
				}
			}
			if (! $tieneCuentaLinea)
				$cuentaVenta = config('ordenventa.CUENTAVENTA');
		}

		if (config('facturacion.USA_DETRACCION') == 'S')
		{
			// Misma lógica de importe ($subTotal). La cuenta sale del renglón (concepto),
			// no del hardcode CUENTACONTABLE_VENTA. USA_DETRACCION no elige cuenta.
			$cuentaId = 0;
			foreach ($dataFactura as $item) {
				$rawId = (int) ($item['cuentacontable_id'] ?? 0);
				if ($rawId <= 0) {
					continue;
				}
				$cuentaId = $this->resolverCuentaContableIdParaEmpresa($rawId, (int) $empresa_id);
				if ($cuentaId > 0) {
					break;
				}
			}
			if ($cuentaId <= 0) {
				$cuentacontable = $this->cuentacontableRepository->findPorCodigo($empresa_id, $cuentaVenta);
				$cuentaId = $cuentacontable ? (int) $cuentacontable->id : 0;
			}

			if ($cuentaId <= 0 && abs((float) $subTotal) >= 0.01) {
				if ($netosSinArticuloPendientes && FacturaMostradorAsientoManualSupport::lleva($dataFactura)) {
					$asientoContable[] = [
						'empresa_id' => $empresa_id,
						'cuentacontable_id' => 0,
						'monto' => $subTotal,
						'origen' => 'neto',
						'pendiente' => true,
						'observacion' => 'Neto',
					];
				} else {
					throw new Exception('No se puede armar el asiento: no hay cuenta contable de venta para imputar el neto.');
				}
			}

			if ($cuentaId > 0)
			{
				for ($i = 0, $flEncontro = false; $i < count($asientoContable); $i++)
				{
					if ($asientoContable[$i]['cuentacontable_id'] == $cuentaId)
					{
						$flEncontro = true;
						break;
					}
				}
				if (!$flEncontro)
					$asientoContable[] = [
										'empresa_id' => $empresa_id,
										'cuentacontable_id' => $cuentaId,
										'monto' => $subTotal,
										'origen' => 'neto',
										'observacion' => 'Neto',
									];
				else
					$asientoContable[$i]['monto'] += $subTotal;
			}
		}
		else
		{
			foreach ($dataFactura as $item)
			{
				$monto = VentaImporteDosDecimalesSupport::redondear($item['cantidad'] * $item['precio']);
				$obsLinea = trim((string) ($item['detalle'] ?? ''));
				if ($obsLinea === '') {
					$obsLinea = trim((string) ($item['descripcion'] ?? ''));
				}
				if ($obsLinea === '') {
					$obsLinea = 'Neto';
				}

				if ($monto != 0)
				{
					$cuentaId = (int) ($item['cuentacontable_id'] ?? 0);
					if ($cuentaId > 0) {
						$cuentaId = $this->resolverCuentaContableIdParaEmpresa($cuentaId, (int) $empresa_id);
					}

					if ($cuentaId > 0)
					{
						$ccItem = (int) ($item['centrocosto_id'] ?? 0);
						for ($i = 0, $flEncontro = false; $i < count($asientoContable); $i++)
						{
							$ccAsiento = (int) ($asientoContable[$i]['centrocosto_id'] ?? 0);
							if ($asientoContable[$i]['cuentacontable_id'] == $cuentaId
								&& $ccAsiento === $ccItem)
							{
								$flEncontro = true;
								break;
							}
						}
						if (!$flEncontro)
							$asientoContable[] = [
												'empresa_id' => $empresa_id,
												'cuentacontable_id' => $cuentaId,
												'centrocosto_id' => $ccItem > 0 ? $ccItem : null,
												'monto' => $monto,
												'origen' => 'neto',
												'observacion' => $obsLinea,
											];
						else
							$asientoContable[$i]['monto'] += $monto;
					}
					else
					{
						$cuentacontable = $this->cuentacontableRepository->findPorCodigo($empresa_id, $cuentaVenta);

						if ($cuentacontable)
						{
							for ($i = 0, $flEncontro = false; $i < count($asientoContable); $i++)
							{
								if ($asientoContable[$i]['cuentacontable_id'] == $cuentacontable->id)
								{
									$flEncontro = true;
									break;
								}
							}
							if (!$flEncontro)
								$asientoContable[] = [
													'empresa_id' => $empresa_id,
													'cuentacontable_id' => $cuentacontable->id,
													'monto' => $monto,
													'origen' => 'neto',
													'observacion' => $obsLinea,
												];
							else
								$asientoContable[$i]['monto'] += $monto;
						}
						elseif ($netosSinArticuloPendientes && (int) ($item['articulo_id'] ?? 0) <= 0)
						{
							$ccItem = (int) ($item['centrocosto_id'] ?? 0);
							$asientoContable[] = [
								'empresa_id' => $empresa_id,
								'cuentacontable_id' => 0,
								'centrocosto_id' => $ccItem > 0 ? $ccItem : null,
								'monto' => $monto,
								'origen' => 'neto',
								'pendiente' => true,
								'observacion' => $obsLinea,
							];
						}
						else
						{
							throw new Exception($this->mensajeLineaSinCuentaVenta($item));
						}
					}
				}
			}
		}

		// Cantidad × precio puede traer IVA o no (incluyeimpuesto). Ventas del asiento = neto fiscal.
		// IVA y percepciones se agregan abajo desde los conceptos. Mostrador, pedido, picking y local.
		$asientoContable = FacturaAsientoDescuentoPieSupport::netearLineasVenta(
			$asientoContable,
			$conceptostotales
		);

		// Barre por cada concepto para grabar asiento contable
		foreach ($conceptostotales as $conc)
		{
			// Graba solo los importes distintos a 0
			if ($conc['importe'] != 0 && $conc['concepto'] !== 'Subtotal')
			{
				$total = $conc['importe'];
				$cuenta = '';

				// Ingresos brutos / SIRCIP: sin cuenta en provincia_cuentacontableiibb no se puede omitir
				// (rompe deuda vs mayor: climov lleva el total y el asiento/ctamov quedan cortos).
				$conceptoTxt = (string) ($conc['concepto'] ?? '');
				$esPercepcionIibb = (strpos($conceptoTxt, 'Perc.') !== false
						|| \App\Support\Configuracion\Sircip\SircipConceptoSupport::esConcepto($conceptoTxt))
					&& array_key_exists('provincia_id', $conc)
					&& ! PercepcionNoCategorizadoSupport::esConcepto($conceptoTxt)
					&& ! RegimenPercepcionSupport::esConceptoPiva($conceptoTxt);
				if ($esPercepcionIibb)
				{
					$provinciaIibbId = (int) ($conc['provincia_id'] ?? 0);
					$cuentacontable = $this->provincia_cuentacontableiibbRepository->leePorProvincia($provinciaIibbId, $empresa_id);

					if (isset($cuentacontable[0])) {
						$cuenta = $cuentacontable[0]->cuentacontable_id;
					} else {
						$nombreProv = $provinciaIibbId > 0
							? (string) (DB::table('provincia')->where('id', $provinciaIibbId)->value('nombre') ?? ('id '.$provinciaIibbId))
							: '(sin provincia)';
						if ($netosSinArticuloPendientes) {
							$asientoContable[] = $this->lineaConceptoPendienteMostrador($empresa_id, $total, $conceptoTxt);
							continue;
						}
						throw new Exception(
							'Falta la cuenta contable de percepción IIBB para '.$nombreProv
							.' (empresa '.$empresa_id.', concepto «'.$conceptoTxt.'»).'
							.' Configurarla en Configuración → Provincias → cuentas IIBB'
							.' (ej. 211283000 Percepc.IIBB San Luis).'
						);
					}
				}
				
				// RG 2126: no usar el bloque IVA (el concepto no dice "IVA").
				if (PercepcionNoCategorizadoSupport::esConcepto((string) $conc['concepto'])) {
					$cuenta = (int) (RegimenPercepcionSupport::cuentaContableId(
						RegimenPercepcionSupport::CODIGO_PNC,
						(int) $empresa_id
					) ?? 0);
					if (! $cuenta) {
						$codigoCuenta = RegimenPercepcionSupport::codigoCuentaFallback(RegimenPercepcionSupport::CODIGO_PNC);
						if ($codigoCuenta !== '') {
							$cuentacontable = $this->cuentacontableRepository->findPorCodigo($empresa_id, $codigoCuenta);
							$cuenta = $cuentacontable ? $cuentacontable->id : 0;
						}
					}
					if (! $cuenta) {
						if ($netosSinArticuloPendientes) {
							$asientoContable[] = $this->lineaConceptoPendienteMostrador($empresa_id, $total, (string) ($conc['concepto'] ?? 'PNC'));
							continue;
						}
						throw new Exception('Falta la cuenta contable del régimen PNC (percepción no categorizado) para esta empresa.');
					}
				}

				// Perc. IVA RI (PIVA / RG 5329): grilla del régimen, config como fallback.
				if (RegimenPercepcionSupport::esConceptoPiva((string) $conc['concepto'])) {
					$cuenta = (int) (RegimenPercepcionSupport::cuentaContableId(
						RegimenPercepcionSupport::CODIGO_PIVA,
						(int) $empresa_id
					) ?? 0);
					if (! $cuenta) {
						$codigoCuenta = RegimenPercepcionSupport::codigoCuentaFallback(RegimenPercepcionSupport::CODIGO_PIVA);
						if ($codigoCuenta !== '') {
							$cuentacontable = $this->cuentacontableRepository->findPorCodigo($empresa_id, $codigoCuenta);
							$cuenta = $cuentacontable ? $cuentacontable->id : 0;
						}
					}
					if (! $cuenta) {
						if ($netosSinArticuloPendientes) {
							$asientoContable[] = $this->lineaConceptoPendienteMostrador($empresa_id, $total, (string) ($conc['concepto'] ?? 'PIVA'));
							continue;
						}
						throw new Exception('Falta la cuenta contable del régimen PIVA (percepción IVA RG 5329) para esta empresa.');
					}
				}
				
				// Iva: grilla del impuesto, si no la cuenta automática de IVA débito fiscal.
				if (strpos($conc['concepto'], 'Iva') !== false)
				{
					$cuentacontable = $this->impuesto_cuentacontableRepository->leePorImpuesto($conc['impuesto_id'] ?? 0, $empresa_id);

					if (isset($cuentacontable[0]))
						$cuenta = $cuentacontable[0]->cuentacontable_id;
					else
						$cuenta = NotaCreditoIvaCuentaSupport::cuentaDebitoFiscalVentaId((int) $empresa_id);

					if (! $cuenta) {
						if ($netosSinArticuloPendientes) {
							$asientoContable[] = $this->lineaConceptoPendienteMostrador($empresa_id, $total, (string) ($conc['concepto'] ?? 'IVA'));
							continue;
						}
						throw new Exception('Error en cuenta contable de impuesto '.($conc['impuesto_id'] ?? ''));
					}
				}

				// Agrega total de logistica y de abasto (El Bierzo).
				if (strtoupper(config('app.empresa')) == 'EL BIERZO')
				{
					if (strpos($conc['concepto'], 'Logistica') !== false)
					{
						if (LogisticaBierzoSupport::omitirLineaAsientoSeparada($asientoContable, $conceptostotales)) {
							continue;
						}

						$cuenta = config('facturacion.CUENTACONTABLE_LOGISTICA');	

						$cuentacontable = $this->cuentacontableRepository->findPorCodigo($empresa_id, $cuenta);

						$cuenta = 0;
						if ($cuentacontable)
							$cuenta = $cuentacontable->id;
					}

					if (str_contains((string) $conc['concepto'], 'Abasto'))
					{
						$codigoAbasto = (string) config('facturacion.CUENTACONTABLE_ABASTO', '302080000');
						$cuentacontable = $this->cuentacontableRepository->findPorCodigo($empresa_id, $codigoAbasto);
						if (! $cuentacontable) {
							if ($netosSinArticuloPendientes) {
								$asientoContable[] = $this->lineaConceptoPendienteMostrador($empresa_id, $total, (string) ($conc['concepto'] ?? 'Abasto'));
								continue;
							}
							throw new Exception('Falta la cuenta contable de abasto ('.$codigoAbasto.') para esta empresa.');
						}
						$cuenta = $cuentacontable->id;
					}
				}

				if ($cuenta != '')
					$asientoContable[] = ['empresa_id' => $empresa_id,
									'cuentacontable_id' => $cuenta,
									'monto' => $total,
									'origen' => 'concepto',
									'observacion' => (string) ($conc['concepto'] ?? ''),
								];
			}
		}
		return $asientoContable;
	}

	/**
	 * El Bierzo: cliente DESPACHO no factura (ventas / pedido / remito). POS gastronomía no aplica.
	 *
	 * @return array{error: string}|null
	 */
	private function errorClienteDespachoNoFacturable(array $data, mixed $clienteId): ?array
	{
		if ($this->esEmisionPos($data)) {
			return null;
		}

		return ClienteDespachoSupport::errorNoFacturable((int) $clienteId);
	}

	/**
	 * Cliente de esta sesión de factura (OT o picking Ferli).
	 * Si el preview envió cliente_id, la factura sale a esa razón social.
	 * El pedido conserva su cliente.
	 *
	 * @param  mixed  $clienteIdDocumento
	 * @return \App\Models\Ventas\Cliente|array{error: string}
	 */
	protected function resolverClienteFacturaSesion(array $data, $clienteIdDocumento)
	{
		$elegido = (int) ($data['cliente_id'] ?? 0);
		$id = $elegido > 0 ? $elegido : (int) $clienteIdDocumento;
		$cliente = $id > 0 ? $this->clienteQuery->traeClienteporId($id) : null;
		if (! $cliente) {
			return ['error' => 'Cliente inexistente'];
		}
		if ($errorPolitica = $this->errorPoliticaComercialFactura($cliente, $data)) {
			return $errorPolitica;
		}
		if ($errorDespacho = $this->errorClienteDespachoNoFacturable($data, $cliente->id)) {
			return $errorDespacho;
		}
		if ($cliente->numerodocumento == null || $cliente->numerodocumento === '') {
			return ['error' => 'No tiene CUIT'];
		}

		return $cliente;
	}

	/**
	 * @return array{error: string}|null
	 */
	protected function errorPoliticaComercialFactura($cliente, array $data = [], $tipotransaccion = null): ?array
	{
		if ($this->esEmisionPos($data) || $this->esOrigenHuecoArca($data)) {
			return null;
		}

		return ClientePoliticaComercialSupport::errorSiNoPermiteFactura($cliente, $tipotransaccion);
	}

	private function tipoEmiteRemito($tipotransaccion): bool
	{
		return $tipotransaccion instanceof Tipotransaccion
			&& $tipotransaccion->correspondeRemito();
	}

	/**
	 * Remito del mostrador admin de Ferli (pedido / factura). FAC/FCE y punto de venta de remito.
	 * El número del remito es el de la factura.
	 * Tiendanube y los locales no emiten remito.
	 *
	 * @param  array<string, mixed>  $opcionesEmision
	 * @return array{emite: bool, puntoventa: mixed, numero: int, cantidadbulto: int, error?: string}
	 */
	private function resolverRemitoMostrador($tipotransaccion, $puntoventa, int $numeroFactura, array $opcionesEmision): array
	{
		$bultos = array_key_exists('cantidadbulto', $opcionesEmision)
			? $this->normalizarCantidadBulto($opcionesEmision['cantidadbulto'])
			: 1;
		$sinRemito = [
			'emite' => false,
			'puntoventa' => null,
			'numero' => 0,
			'cantidadbulto' => $bultos > 0 ? $bultos : 1,
		];

		if ($this->esEmisionPos([], $opcionesEmision)
			|| ! empty($opcionesEmision['origen_tiendanube'])
			|| ! empty($opcionesEmision['origen_mercadolibre'])
			|| ! empty($opcionesEmision['origen_facturacion_local'])
			|| ! EntornoEmpresaSupport::esFerli()
		) {
			return $sinRemito;
		}
		if (! $this->tipoEmiteRemito($tipotransaccion) || FerliRinNumeracionSupport::aplica($tipotransaccion)) {
			return $sinRemito;
		}
		if (! array_key_exists('puntoventaremito_id', $opcionesEmision)) {
			return $sinRemito;
		}

		$pvRemitoId = (int) ($opcionesEmision['puntoventaremito_id'] ?? 0);
		$puntoventaremito = $pvRemitoId > 0 ? $this->puntoventaRepository->find($pvRemitoId) : null;
		if (! $puntoventaremito) {
			return ['error' => 'Debe elegir el punto de venta de remito.'];
		}

		$numeroremito = $this->aplicarPoliticaNumeroRemitoFerli(true, $numeroFactura, 0);
		if ((int) $numeroremito <= 0) {
			return ['error' => 'No se pudo numerar el remito.'];
		}

		return [
			'emite' => true,
			'puntoventa' => $puntoventaremito,
			'numero' => (int) $numeroremito,
			'cantidadbulto' => $bultos,
		];
	}

	/**
	 * Pedido y remito solo emiten factura (operación V). La NC se genera desde el comprobante de venta.
	 *
	 * @return array{error: string}|null
	 */
	private function errorNotaCreditoDesdePedidoORemito($tipotransaccion, string $origen): ?array
	{
		if (! $tipotransaccion) {
			return ['error' => 'Tipo de transacción inexistente'];
		}

		if (! $tipotransaccion->esNotaCredito()) {
			return null;
		}

		$desde = $origen === 'remito' ? 'un remito' : 'un pedido';

		return ['error' => 'No se puede generar una nota de crédito desde '.$desde.'. Use un tipo de factura.'];
	}

	/**
	 * Persiste el concepto en la línea de venta_emision (mismo patrón que ordenventa_concepto).
	 *
	 * @param  array<string, mixed>  $dataEmision
	 * @param  array<string, mixed>  $itemEmision
	 * @return array<string, mixed>
	 */
	private function anexarConceptoEnEmision(array $dataEmision, array $itemEmision): array
	{
		if (! empty($itemEmision['concepto_venta_id'])) {
			$dataEmision['concepto_venta_id'] = (int) $itemEmision['concepto_venta_id'];
		}
		if (! empty($itemEmision['contrato_venta_id'])) {
			$dataEmision['contrato_venta_id'] = (int) $itemEmision['contrato_venta_id'];
		}
		if (! empty($itemEmision['concepto_ordenventa_id'])) {
			$dataEmision['concepto_ordenventa_id'] = (int) $itemEmision['concepto_ordenventa_id'];
		}

		return $dataEmision;
	}

	/**
	 * POS gastronomía, estacionamiento, canje o facturación local: no usa depósito ni transporte de reparto.
	 *
	 * @param  array<string, mixed>  $data
	 * @param  array<string, mixed>|null  $opcionesEmision
	 */
	private function esEmisionPos(array $data, ?array $opcionesEmision = null): bool
	{
		$op = is_array($opcionesEmision)
			? $opcionesEmision
			: (is_array($data['opciones_emision'] ?? null) ? $data['opciones_emision'] : []);

		return ! empty($op['omitir_movimiento_stock'])
			|| ! empty($op['emision_pos_arca'])
			|| ! empty($op['origen_estacionamiento'])
			|| ! empty($op['origen_facturacion_local']);
	}

	/**
	 * Recuperación de un hueco ARCA (comprobante ya autorizado) y su NC de anulación:
	 * no es una venta nueva del operador, no pasa por política comercial ni por «Emite NC».
	 */
	private function esOrigenHuecoArca(array $data): bool
	{
		return is_array($data['opciones_emision'] ?? null)
			&& ! empty($data['opciones_emision']['origen_hueco_arca']);
	}

	/**
	 * Depósito de stock: formulario, si no el del reparto (factura o pedido), si no default de ventas.
	 * Emisión POS: solo el depósito explícito del payload (0 = no resolver por reparto).
	 */
	protected function depositoIdDesdePayload(array $data, mixed $cliente = null, mixed $pedido = null): int
	{
		$id = (int) ($data['deposito_id'] ?? $data['deposito'] ?? 0);
		if ($id > 0) {
			return $id;
		}
		if ($this->esEmisionPos($data)) {
			return 0;
		}

		$empresaId = (int) ($data['empresa_id'] ?? 0);
		if ($empresaId <= 0) {
			$pvId = (int) ($data['puntoventa_id'] ?? 0);
			if ($pvId > 0) {
				$empresaId = (int) ($this->puntoventaRepository->find($pvId)->empresa_id ?? 0);
			}
		}

		$transporteId = (int) (is_object($pedido) ? ($pedido->transporte_id ?? 0) : 0);
		if ($transporteId <= 0) {
			$transporteId = TransporteDepositoSupport::transporteIdDesdeFactura($data, $cliente);
		}

		return TransporteDepositoSupport::depositoId($transporteId, $empresaId);
	}

	/**
	 * Asiento ya completo (NC que copia el de la FAC con monto invertido):
	 * hay Debe y Haber en el mismo payload. No aplicar signo del comprobante
	 * ni agregar contrapartida de deudores.
	 */
	private function asientoContableTieneMontosCruzados(array $asientocontable): bool
	{
		$hayPositivo = false;
		$hayNegativo = false;
		foreach ($asientocontable as $imputacion) {
			$monto = (float) ($imputacion['monto'] ?? 0);
			if ($monto > 0.009) {
				$hayPositivo = true;
			} elseif ($monto < -0.009) {
				$hayNegativo = true;
			}
			if ($hayPositivo && $hayNegativo) {
				return true;
			}
		}

		return false;
	}

	/**
	 * El remito interno no es deuda ni crédito: solo registra la baja del pedido y su causa.
	 */
	private function tipoImputaCuentaCorriente($tipotransaccion): bool
	{
		$abr = strtoupper(trim((string) (is_object($tipotransaccion) ? ($tipotransaccion->abreviatura ?? '') : '')));

		return $abr !== 'RIN';
	}

	/**
	 * El tipo de comprobante puede no imputar (remito interno RIN).
	 * Si la marca no existe todavía, se sigue generando el asiento.
	 */
	private function tipoTransaccionParaAsiento(int $ventaId, string $tipoAbreviatura): ?Tipotransaccion
	{
		if ($ventaId > 0) {
			$tipoId = (int) Venta::query()->whereKey($ventaId)->value('tipotransaccion_id');
			if ($tipoId > 0) {
				$tipo = Tipotransaccion::query()->find($tipoId);
				if ($tipo instanceof Tipotransaccion) {
					return $tipo;
				}
			}
		}

		$abreviatura = strtoupper(substr(trim($tipoAbreviatura), 0, 5));
		if ($abreviatura === '') {
			return null;
		}

		$tipo = Tipotransaccion::query()->where('abreviatura', $abreviatura)->first();

		return $tipo instanceof Tipotransaccion ? $tipo : null;
	}

	private function tipoGeneraAsientoContable($ventaId, $tipoAbreviatura): bool
	{
		if (! \Illuminate\Support\Facades\Schema::hasColumn('tipotransaccion', 'genera_asiento')) {
			return true;
		}

		$tipo = null;
		$ventaId = (int) $ventaId;
		if ($ventaId > 0) {
			$tipoId = (int) Venta::query()->whereKey($ventaId)->value('tipotransaccion_id');
			if ($tipoId > 0) {
				$tipo = Tipotransaccion::query()->find($tipoId);
			}
		}

		if ($tipo === null) {
			$abreviatura = strtoupper(substr(trim((string) $tipoAbreviatura), 0, 5));
			if ($abreviatura !== '') {
				$tipo = Tipotransaccion::query()->where('abreviatura', $abreviatura)->first();
			}
		}

		if ($tipo === null || ! array_key_exists('genera_asiento', $tipo->getAttributes())) {
			return true;
		}

		return (bool) $tipo->genera_asiento;
	}

	/**
	 * Código de cliente para anita_emisor del asiento (mayor plano / Anita).
	 * Se guarda como en el maestro; el mayor normaliza ceros a la izquierda.
	 */
	private function codigoClienteAnitaParaAsiento(int $ventaId): string
	{
		if ($ventaId <= 0) {
			return '';
		}

		$codigo = Venta::query()
			->whereKey($ventaId)
			->join('cliente', 'cliente.id', '=', 'venta.cliente_id')
			->value('cliente.codigo');

		return trim((string) ($codigo ?? ''));
	}

	private function grabaAsientoContable($asientocontable, $empresa_id, $fecha, $venta_id, $observacion, $centrocosto_id,
											$moneda_id, $cotizacion, $signo, $contrapartida_id, $tipo, $letra, $sucursal, $nro,
											?string $modoFacturacionPv = null, ?string $fechaJornada = null, bool $omitirAnita = false,
											?array $opcionesEmision = null)
	{
		if (! $this->tipoGeneraAsientoContable($venta_id, $tipo)) {
			return null;
		}

		$tipoNc = $this->tipoTransaccionParaAsiento((int) $venta_id, (string) $tipo);
		if (is_array($asientocontable) && NotaCreditoIvaCuentaSupport::esNotaCreditoVenta($tipoNc)) {
			$asientocontable = NotaCreditoIvaCuentaSupport::remapearAsientoVenta($asientocontable, (int) $empresa_id);
		}

		$opcionesCierre = ['modofacturacion_pv' => $modoFacturacionPv];
		if ($fechaJornada !== null && trim($fechaJornada) !== '') {
			$opcionesCierre['fechajornada'] = $fechaJornada;
		}

		// Crown POS (gastronomía/estacionamiento): asiento por jornada; admin/ARCA: fecha física.
		$fechaAsiento = CrownFacturaAsientoFechaSupport::resolver(
			(string) $fecha,
			$fechaJornada,
			CrownFacturaAsientoFechaSupport::usarJornadaEnEmisionPos(
				is_array($opcionesEmision) ? $opcionesEmision : null
			),
		);

		PeriodoContableCierreSupport::assertOperacionPermitida(
			(int) $empresa_id,
			(string) $fecha,
			PeriodoContableCierreSupport::ALCANCE_FACTURACION,
			null,
			$opcionesCierre
		);

		// Busca tipo de asiento de ventas
		$tipoasiento = $this->tipoasientoRepository->findPorAbreviatura('VTA');

		if ($tipoasiento)
			$data['tipoasiento_id'] = $tipoasiento->id;
		else
			throw new Exception('Error en grabacion, no existe tipo de asiento de ventas');

		$data['empresa_id'] = $empresa_id;
		$data['fecha'] = $fechaAsiento;
		$data['venta_id'] = $venta_id;
		$data['observacion'] = $observacion;

		$data['tipo'] = $tipo;
		$data['letra'] = $letra;
		$data['sucursal'] = $sucursal;
		$data['nro'] = $nro;
		// Mayor plano (fuente ERP): sin anita_sistema/emisor la columna Emisor queda vacía
		// aunque la venta tenga cliente (PV ARCA / facturas nativas).
		$data['sistema_ctav'] = 'V';
		$codigoClienteAsiento = $this->codigoClienteAnitaParaAsiento((int) $venta_id);
		if ($codigoClienteAsiento !== '') {
			$data['anita_emisor'] = $codigoClienteAsiento;
		}
		$data['modofacturacion_pv'] = $modoFacturacionPv;
		$data['alcance_cierre_contable'] = PeriodoContableCierreSupport::ALCANCE_FACTURACION;
		if ($fechaJornada !== null && trim($fechaJornada) !== '') {
			$data['fechajornada'] = $fechaJornada;
		}
		if ($omitirAnita) {
			// CAE pendiente: no escribir ctamov hasta autorizar (rollback MySQL no limpia Informix).
			$data['omitir_anita'] = true;
		}

		// Arma tablas para grabar en anita
		$centrocosto_ids = [];
		$cuentacontable_ids = [];
		$debes = [];
		$haberes = [];
		$cuentacontable_ids = [];
		$observaciones = [];
		$moneda_ids = [];
		$cotizaciones = [];
		$totalMonto = 0;
		$asientoYaInvertido = $this->asientoContableTieneMontosCruzados($asientocontable);
		// NCE puede quedar con signo Suma. La nota de crédito igual acredita deudores
		// (ventas e IVA al Debe). NCD/NCG ya llegan con signo Resta. Un asiento que
		// trae Debe y Haber juntos no se vuelve a dar vuelta.
		if (! $asientoYaInvertido && $signo > 0 && $tipoNc instanceof Tipotransaccion && $tipoNc->esNotaCredito()) {
			$signo = -1.;
		}
		foreach ($asientocontable as $imputacion)
		{
			$monto = (float) ($imputacion['monto'] ?? 0);
			if (abs($monto) < 0.009) {
				continue;
			}

			$cuentacontable_ids[] = $imputacion['cuentacontable_id'];

			if ($asientoYaInvertido) {
				if ($monto > 0) {
					$debes[] = $monto;
					$haberes[] = '';
				} else {
					$debes[] = '';
					$haberes[] = abs($monto);
				}
			} elseif ($signo < 0) {
				$debes[] = $monto;
				$haberes[] = '';
				$totalMonto += $monto;
			} elseif ($signo > 0) {
				$debes[] = '';
				$haberes[] = $monto;
				$totalMonto -= $monto;
			}
			
			$ccImputacion = (int) ($imputacion['centrocosto_id'] ?? 0);
			$centrocosto_ids[] = $ccImputacion > 0 ? $ccImputacion : $centrocosto_id;
			$observaciones[] = $observacion;
			$moneda_ids[] = $moneda_id;
			$cotizaciones[] = $cotizacion;
		}
		// Contrapartida: medios de pago (POS Local) o deudores / cuenta del cliente.
		if (abs($totalMonto) > 0.009)
		{
			$contrapartidasMedio = [];
			if (is_array($opcionesEmision)
				&& ! empty($opcionesEmision['asiento_medios_pago'])
				&& is_array($opcionesEmision['asiento_medios_pago'])
			) {
				try {
					$contrapartidasMedio = \App\Support\Ventas\FacturacionLocal\FacturacionLocalAsientoMedioSupport::contrapartidasDesdeMedios(
						$opcionesEmision['asiento_medios_pago'],
						abs($totalMonto),
						(int) $empresa_id
					);
				} catch (\InvalidArgumentException $e) {
					throw new Exception($e->getMessage(), 0, $e);
				}
			} elseif (is_array($opcionesEmision)
				&& ! empty($opcionesEmision['asiento_contrapartidas_medio'])
				&& is_array($opcionesEmision['asiento_contrapartidas_medio'])
			) {
				$contrapartidasMedio = $opcionesEmision['asiento_contrapartidas_medio'];
			}

			if ($contrapartidasMedio !== []) {
				$sumaMedios = 0.;
				foreach ($contrapartidasMedio as $medioCta) {
					$ctaId = (int) ($medioCta['cuentacontable_id'] ?? 0);
					$montoMedio = round(abs((float) ($medioCta['monto'] ?? 0)), 2);
					if ($ctaId <= 0 || $montoMedio < 0.009) {
						continue;
					}
					$cuentacontable_ids[] = $ctaId;
					if ($totalMonto < 0) {
						// FAC: Debe medio / Haber ventas
						$debes[] = $montoMedio;
						$haberes[] = '';
					} else {
						// NC sin asiento invertido: Haber medio
						$debes[] = '';
						$haberes[] = $montoMedio;
					}
					$centrocosto_ids[] = $centrocosto_id;
					$observaciones[] = $observacion;
					$moneda_ids[] = $moneda_id;
					$cotizaciones[] = $cotizacion;
					$sumaMedios += $montoMedio;
				}
				$diff = round(abs($totalMonto) - $sumaMedios, 2);
				if (abs($diff) > 0.05) {
					throw new Exception(
						'Las contrapartidas de medios de pago ('.$sumaMedios.') no cierran con el asiento ('.abs($totalMonto).').'
					);
				}
			} else {
			$contrapartidaForzada = is_array($opcionesEmision)
				? (int) ($opcionesEmision[FacturacionLocalCuentaVentaSupport::FLAG_CONTRAPARTIDA_CUENTA] ?? 0)
				: 0;
			if ($contrapartidaForzada > 0) {
				$contrapartida_id = $contrapartidaForzada;
			}
			$cuentacontablereal = null;
			$contrapartidaId = (int) $contrapartida_id;
			if ($contrapartidaId > 0) {
				$cuentacontable = $this->cuentacontableRepository->findPorId($contrapartidaId);
				if ($cuentacontable) {
					$cuentacontablereal = $this->cuentacontableRepository->findPorCodigo(
						$cuentacontable->empresa_id,
						$cuentacontable->codigo
					);
				}
			}
			if (! $cuentacontablereal) {
				$cuentacontablereal = $this->cuentacontableRepository->findPorCodigo(
					$empresa_id,
					config('cliente.DEUDORES_POR_VENTAS')
				);
			}
			if (! $cuentacontablereal) {
				throw new Exception('No existe la cuenta de deudores por ventas para imputar la factura.');
			}

			$cuentacontable_ids[] = $cuentacontablereal->id;

			if ($totalMonto < 0)
			{
				$debes[] = abs($totalMonto);
				$haberes[] = '';
			}
			else
			{
				$debes[] = '';
				$haberes[] = abs($totalMonto);
			}

			$centrocosto_ids[] = $centrocosto_id;
			$observaciones[] = $observacion;
			$moneda_ids[] = $moneda_id;
			$cotizaciones[] = $cotizacion;
			}
		}

		// Carga en arrays de funcion de grabacion de Anita
		$data['cuentacontable_ids'] = $cuentacontable_ids;
		$data['debes'] = $debes;
		$data['haberes'] = $haberes;
		$data['centrocosto_ids'] = $centrocosto_ids;
		$data['observaciones'] = $observaciones;
		$data['moneda_ids'] = $moneda_ids;
		$data['cotizaciones'] = $cotizaciones;

		$data['path_sistema'] = PedidoFacturaAnitaArchivosSupport::pathSistemaParaSucursal($sucursal);

		$data['modofacturacion_pv'] = $modoFacturacionPv;

		// Esta factura graba línea por línea (no pasa por el guardado de la grilla).
		AsientoBalanceSupport::assertNetoEnPesosDesdePayload($data, 'asiento de la factura');

		$asiento = $this->asientoRepository->create($data);

		$asiento_movimiento = null;

		// Graba los movimientos del asiento en ERP
		for ($i = 0; $i < count($data['cuentacontable_ids']); $i++)
		{
			$debeLin = $data['debes'][$i] ?? '';
			$haberLin = $data['haberes'][$i] ?? '';
			$tieneDebe = is_numeric($debeLin) && abs((float) $debeLin) > 0.009;
			$tieneHaber = is_numeric($haberLin) && abs((float) $haberLin) > 0.009;
			if (! $tieneDebe && ! $tieneHaber) {
				continue;
			}

			$asientoContable = [];
			$asientoContable['asiento_id'] = $asiento->id;
			$asientoContable['cuentacontable_id'] = $data['cuentacontable_ids'][$i];
			$asientoContable['moneda_id'] = $data['moneda_ids'][$i];
			$asientoContable['centrocosto_id'] = $data['centrocosto_ids'][$i];

			if ($tieneHaber) {
				$asientoContable['monto'] = -abs((float) $haberLin);
			}
			if ($tieneDebe) {
				$asientoContable['monto'] = (float) $debeLin;
			}

			$asientoContable['cotizacion'] = $data['cotizaciones'][$i];
			$asientoContable['observacion'] = $data['observaciones'][$i];

			$asiento_movimiento = $this->asiento_movimientoRepository->createunique($asientoContable);
		}
		return $asiento_movimiento;
	}

	/**
	 * Backfill / regeneración: graba asiento ERP desde payload ya armado (sin emitir comprobante).
	 * Por defecto no escribe ctamov Anita (omitirAnita=true).
	 *
	 * @param  list<array{empresa_id:int, cuentacontable_id:mixed, monto:float, centrocosto_id?:int|null}>  $asientoContable
	 */
	public function grabarAsientoContableDesdePayload(
		array $asientoContable,
		int $empresaId,
		string $fecha,
		int $ventaId,
		string $observacion,
		?int $centrocostoId,
		int $monedaId,
		float $cotizacion,
		float $signo,
		?int $contrapartidaId,
		string $tipo,
		string $letra,
		string $sucursal,
		int $nro,
		?string $modoFacturacionPv = null,
		?string $fechaJornada = null,
		bool $omitirAnita = true,
	): void {
		$this->grabaAsientoContable(
			$asientoContable,
			$empresaId,
			$fecha,
			$ventaId,
			$observacion,
			$centrocostoId,
			$monedaId,
			$cotizacion,
			$signo,
			$contrapartidaId,
			$tipo,
			$letra,
			$sucursal,
			$nro,
			$modoFacturacionPv,
			$fechaJornada,
			$omitirAnita
		);
	}

	/**
	 * Replica ctamov del asiento ERP (pedido / mostrador diferido).
	 *
	 * @param  array<string, mixed>  $anitaPendiente
	 */
	public function sincronizarCtamovAnitaPendientePedido(int $ventaId, array $anitaPendiente): void
	{
		$venta = is_array($anitaPendiente['venta'] ?? null) ? $anitaPendiente['venta'] : [];
		$codigo = (string) ($venta['codigo'] ?? '');
		$tipo = substr($codigo, 0, 3);
		$letra = (string) ($anitaPendiente['letra'] ?? '');
		$sucursal = (int) ($anitaPendiente['puntoventa_codigo'] ?? 0);
		$nro = (int) ($venta['numerocomprobante'] ?? 0);
		if ($tipo === '' || $nro <= 0) {
			throw new Exception('ctamov diferido: faltan tipo o número de comprobante.');
		}

		$prevDivision = $this->flGrabaComprobanteDividido;
		$path = PedidoFacturaAnitaArchivosSupport::pathSistema($anitaPendiente);
		$this->flGrabaComprobanteDividido = $path === PedidoFacturaAnitaArchivosSupport::PATH_VILLAFRANCA;

		try {
			PedidoFacturacionProfiler::etapa('defer_ctamov_inicio');
			$this->sincronizarCtamovAnitaDeVenta($ventaId, $tipo, $letra, $sucursal, $nro);
			PedidoFacturacionProfiler::etapa('defer_ctamov_fin');
		} finally {
			$this->flGrabaComprobanteDividido = $prevDivision;
		}
	}

	/**
	 * Tras CAE OK: escribe ctamov en Anita para el asiento ERP de la venta
	 * (creado con omitir_anita mientras ARCA no había autorizado).
	 */
	public function sincronizarCtamovAnitaDeVenta(
		int $ventaId,
		string $tipo,
		string $letra,
		int $sucursal,
		int $nro,
	): void {
		if ($ventaId <= 0) {
			return;
		}

		// La cobranza mostrador también lleva venta_id y queda después del asiento de la factura.
		// Hay que grabar todos: si se toma solo el último, la factura no llega a ctamov.
		$asientos = \App\Models\Contable\Asiento::query()
			->where('venta_id', $ventaId)
			->orderBy('id')
			->get();

		if ($asientos->isEmpty()) {
			throw new Exception('No se encontró asiento ERP de la venta '.$ventaId.' para sincronizar Anita.');
		}

		$path = PedidoFacturaAnitaArchivosSupport::pathSistemaParaSucursal($sucursal);
		$grabados = 0;
		foreach ($asientos as $asiento) {
			$origen = strtolower(trim((string) ($asiento->anita_origen ?? '')));
			if ($origen === 'subdiario' || $origen === 'subhist') {
				continue;
			}

			$payload = $this->asientoRepository->armarPayloadAnitaDesdeModelo($asiento);
			$payload['tipo'] = $tipo;
			$payload['letra'] = $letra;
			$payload['sucursal'] = $sucursal;
			$payload['nro'] = $nro;
			$payload['path_sistema'] = $path;

			$this->asientoRepository->sincronizarCtamovAnita($payload);
			$grabados++;
		}

		if ($grabados === 0) {
			throw new Exception('La venta '.$ventaId.' no tiene asiento ERP para grabar en ctamov.');
		}
	}

	// Lista factura de ventas
	public function listaUnaFactura($id)
	{
		$ruta = $this->generarPdfFacturaArchivo($id);

		return response()->download($ruta);
	}

	/**
	 * PDF en el navegador (inline), sin pasar por la sesión de impresión.
	 */
	public function listaUnaFacturaInline($id)
	{
		$ruta = $this->generarPdfFacturaArchivo($id);
		$nombre = 'factura-'.preg_replace('/[^\w\-]+/', '_', (string) $id).'.pdf';

		return response()->file($ruta, [
			'Content-Type' => 'application/pdf',
			'Content-Disposition' => 'inline; filename="'.$nombre.'"',
			'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
			'Pragma' => 'no-cache',
		]);
	}

	public function generarPdfFacturaArchivo($id, string $copiaLeyenda = 'ORIGINAL', bool $facturaPdfOmitirHojaRemito = false, bool $facturaPdfSoloHojaRemito = false): string
	{
		$ctx = $this->prepararContextoPdfFactura((int) $id);

		return $this->renderPdfFacturaDesdeContexto($ctx, $copiaLeyenda, $facturaPdfOmitirHojaRemito, $facturaPdfSoloHojaRemito);
	}

	/**
	 * Remito ERP sin FAC Bierzo visible (reparto 101): misma hoja remito de formulariofactura.
	 * Usa el PV/empresa del remito (numeración REM R Bierzo), no la FAC Villafranca.
	 */
	public function generarPdfRemitoDesdeRemitoArchivo(int $remitoId, string $copiaLeyenda = 'ORIGINAL'): string
	{
		$ctx = $this->prepararContextoPdfDesdeRemito($remitoId);

		return $this->renderPdfFacturaDesdeContexto($ctx, $copiaLeyenda, false, true);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function prepararContextoPdfDesdeRemito(int $remitoId): array
	{
		ini_set('memory_limit', '512M');

		$remito = Remito::query()
			->with([
				'puntoventas.empresas.localidad',
				'puntoventas.empresas.provincia',
				'puntoventas.localidades',
				'puntoventas.provincias',
				'transportes.localidades',
				'transportes.condicionivas',
				'condicionesdeventa',
				'remito_articulos.articulos.unidadesdemedidas',
				'remito_articulos.descuentoventa_ids',
				'remito_articulos.unidadesdemedidas',
			])
			->find($remitoId);
		if (! $remito) {
			throw new \RuntimeException('Remito no encontrado');
		}

		$cliente = Cliente::withTrashed()
			->with([
				'tipodocumentos',
				'condicioniibbs',
				'condicionventas',
				'localidades',
				'provincias',
				'paises',
				'condicionivas',
			])
			->find($remito->cliente_id);
		if ($cliente === null) {
			$cliente = new Cliente([
				'nombre' => '',
				'domicilio' => '',
			]);
			$cliente->exists = false;
		}

		$articulos = collect($remito->remito_articulos ?? [])->filter(static function ($item) {
			return (string) ($item->estado ?? '') !== 'A';
		})->values();

		$lineasPdf = PedidoRemitoPdfLineasSupport::armar($articulos);
		$tblItem = [];
		$totalCaja = 0.0;
		foreach ($lineasPdf['filas'] as $fila) {
			$caja = (float) ($fila['caja'] ?? 0);
			$totalCaja += $caja;
			$precio = (float) ($fila['precio'] ?? 0);
			$tblItem[] = [
				'sku' => $fila['sku'] ?? '',
				'detalle' => $fila['descripcion'] ?? '',
				'leyenda' => '',
				'despacho' => '',
				'color' => '',
				'cantidad' => (float) ($fila['pesada'] ?? 0),
				'kilodescuento' => (float) ($fila['bonificacion'] ?? 0),
				'caja' => $caja,
				'pieza' => (float) ($fila['pieza'] ?? 0),
				'precio' => $precio,
				'preciosindescuento' => $precio,
				'descuento' => 0.0,
				'descuentointegrado' => 0.0,
				'incluyeimpuesto' => '',
				'moneda_id' => 1,
				'impuesto_id' => null,
				'id' => null,
				'articulo_id' => $fila['articulo_id'] ?? null,
				'combinacion_id' => null,
				'talle_id' => null,
				'medida' => '',
				'talle_codigo' => null,
				'talle_nombre' => null,
			];
		}

		$venta = new Venta;
		$venta->exists = false;
		$venta->forceFill([
			'id' => 0,
			'codigo' => '',
			'fecha' => $remito->fecha,
			'cliente_id' => $remito->cliente_id,
			'condicionventa_id' => $remito->condicionventa_id,
			'vendedor_id' => $remito->vendedor_id,
			'transporte_id' => $remito->transporte_id,
			'lugarentrega' => $remito->lugarentrega,
			'leyenda' => $remito->leyenda,
			'descuento' => $remito->descuento,
			'puntoventa_id' => $remito->puntoventa_id,
			'puntoventaremito_id' => $remito->puntoventa_id,
			'numeroremito' => (int) ($remito->numero ?? 0),
			'remito_id' => (int) $remito->id,
			'cantidadbulto' => $totalCaja,
			'nombre' => null,
			'domicilio' => null,
			'telefono' => null,
			'nroinscripcion' => null,
		]);
		$venta->setRelation('clientes', $cliente);
		$venta->setRelation('puntoventas', $remito->puntoventas);
		$venta->setRelation('puntoventaremito', $remito->puntoventas);
		$venta->setRelation('remitos', $remito);
		$venta->setRelation('transportes', $remito->transportes);
		$venta->setRelation('condicionventas', $remito->condicionesdeventa ?? $cliente->condicionventas);
		$venta->setRelation('condicionivas', $cliente->condicionivas);
		$venta->setRelation('localidades', $cliente->localidades);
		$venta->setRelation('provincias', $cliente->provincias);
		$venta->setRelation('paises', $cliente->paises);
		$venta->setRelation('gastronomiaEmision', null);
		$venta->setRelation('estacionamientoEmision', null);
		$venta->setRelation('facturacionLocalEmision', null);
		$venta->setRelation('venta_emisiones', collect());
		$venta->setRelation('venta_impuestos', collect());
		$venta->setRelation('tipotransacciones', null);
		$venta->setRelation('monedas', null);

		$pathDir = storage_path('pdf/remito');
		if (! is_dir($pathDir)) {
			mkdir($pathDir, 0775, true);
		}

		$logo = EmpresaLogoArchivo::dataUriDesdeNombre($remito->puntoventas->empresas->nombre ?? null);
		$nombreCliente = preg_replace(
			'/[^\w\-]+/',
			'_',
			(string) ($cliente->nombre ?? '')
		);

		return [
			'venta' => $venta,
			'conceptosTotales' => [],
			'lineasTotalesLetraB' => [],
			'tblItem' => $tblItem,
			'caiRemito' => CaiRemitoVigenteSupport::paraRemito($remito),
			'letra' => 'R',
			'codigoTipoTransaccion' => '91',
			'codigoTipoTransaccionPad' => '091',
			'nombreTipoComprobanteImpresion' => 'REMITO',
			'qrDataUri' => '',
			'logoEmpresaDataUri' => $logo['uri'] ?? null,
			'pathDir' => $pathDir,
			'nombreBase' => 'REM-'.($remito->codigo ?: $remito->id).'-'.$nombreCliente,
			'cliente' => $cliente,
			'esRemitoZ' => \App\Support\Ventas\RemitoZSupport::esRemito($remito),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function prepararContextoPdfFactura(int $id): array
	{
		ini_set('memory_limit', '512M');

		$venta = $this->ventaRepository->find($id);
		VentaPercepcionIibbAsientoSupport::completarPie($venta);
		$venta->loadMissing([
			'gastronomiaEmision',
			'facturacionLocalEmision.localVenta',
			'facturacionLocalEmisionComoNc.localVenta',
			'venta_emisiones.articulos.unidadesdemedidas',
			'venta_emisiones.conceptoVenta',
			'venta_emisiones.combinaciones.coloresfondos',
			'venta_emisiones.combinaciones.coloresforros',
			'venta_emisiones.talles',
			'condicionventas',
			'condicionivas',
			'transportes.localidades',
			'transportes.condicionivas',
			'remitos.puntoventas',
			'remitos.remito_articulos.articulos.unidadesdemedidas',
			'puntoventaremito',
			'puntoventas.empresas.localidad',
			'puntoventas.empresas.provincia',
			'puntoventas.localidades',
			'puntoventas.provincias',
			'localidades',
			'provincias',
			'paises',
			'monedas',
			'tipotransacciones',
			'venta_exportaciones.incoterms',
			'venta_exportaciones.formapagos',
			'pedidos.condicionesdeventa',
		]);

		// SoftDeletes + deleted_at '0000-00-00' ocultan el cliente; para reimpresión hay que traerlo igual.
		// Si el maestro no existe (FK huérfana), armar stub con el snapshot grabado en la venta.
		$cliente = Cliente::withTrashed()
			->with([
				'tipodocumentos',
				'condicioniibbs',
				'condicionventas',
				'localidades',
				'provincias',
				'paises',
				'condicionivas',
			])
			->find($venta->cliente_id);
		if ($cliente === null) {
			$cliente = new Cliente([
				'nombre' => $venta->nombre,
				'domicilio' => $venta->domicilio,
				'telefono' => $venta->telefono,
				'email' => $venta->email,
				'codigopostal' => $venta->codigopostal,
				'nroinscripcion' => $venta->nroinscripcion,
				'numerodocumento' => $venta->nroinscripcion,
				'condicioniva_id' => $venta->condicioniva_id,
				'condicionventa_id' => $venta->condicionventa_id,
			]);
			$cliente->exists = false;
			$cliente->setRelation('condicionivas', $venta->condicionivas);
			$cliente->setRelation('condicionventas', $venta->condicionventas);
			$cliente->setRelation('tipodocumentos', null);
			$cliente->setRelation('condicioniibbs', null);
			$cliente->setRelation('localidades', null);
			$cliente->setRelation('provincias', null);
			$cliente->setRelation('paises', null);
		}
		$venta->setRelation('clientes', $cliente);

		$identificacionPdf = FacturaPdfIdentificacionSupport::desdeVenta($venta);
		$letra = $identificacionPdf['letra'];
		$codigoTipoTransaccion = $identificacionPdf['codigo_afip'];
		$nombreTipoComprobanteImpresion = $identificacionPdf['nombre'];
		$codigoTipoTransaccionPad = $identificacionPdf['codigo_afip_pad'];
		$tblItem = [];
		$flConDescuento = false;
		// Ferli: el despacho de importación vive en el lote (lote.numerodespacho).
		// L8 lo grababa en Anita como compa_despacho; el PDF lo imprime bajo el color.
		$despachoPorLote = [];
		$despachoPorEmision = [];
		if (EntornoEmpresaSupport::esFerli()) {
			$loteIds = [];
			foreach ($venta->venta_emisiones as $ventaItemLote) {
				$loteId = (int) ($ventaItemLote->loteimportacion_id ?? 0);
				if ($loteId > 0) {
					$loteIds[$loteId] = $loteId;
				}
			}
			if ($loteIds !== []) {
				$despachoPorLote = Lote::query()
					->whereIn('id', array_values($loteIds))
					->pluck('numerodespacho', 'id')
					->all();
			}
			$sinLoteDespacho = [];
			foreach ($venta->venta_emisiones as $ventaItemLote) {
				if ((int) ($ventaItemLote->loteimportacion_id ?? 0) > 0) {
					continue;
				}
				$pcIdDespacho = (int) ($ventaItemLote->pedido_combinacion_id ?? 0);
				if ($pcIdDespacho <= 0) {
					continue;
				}
				$sinLoteDespacho[(int) $ventaItemLote->id] = [
					'pc' => $pcIdDespacho,
					'ot' => (int) ($ventaItemLote->ordentrabajo_id ?? 0),
				];
			}
			$despachoPorEmision = FacturaDespachoFerliSupport::porEmisiones($sinLoteDespacho);
		}
		$netearPrecioImpreso = strtoupper((string) $letra) === 'A';
		$tasaDetraccionImpresion = $netearPrecioImpreso
			? FacturaLineaPrecioImpresionSupport::tasaDetraccion(
				$venta->venta_impuestos,
				FacturaLineaPrecioImpresionSupport::usaDetraccionDesdeEmisiones($venta->venta_emisiones)
			)
			: 0.0;
		$tasasIvaImpresion = [];
		foreach ($venta->venta_emisiones as $ventaItem) {
			$descuentoLinea = $ventaItem->descuento;
			$precioSinDescuento = $ventaItem->precio;
			$precio = $ventaItem->precio;
			if ($ventaItem->descuentointegrado) {
				foreach (explode('+', $ventaItem->descuentointegrado) as $descuento) {
					$precio *= (1 - ($descuento / 100));
				}
			}
			// El Bierzo: bonificación de renglón baja kilos; el precio guardado es de lista.
			// Reaplicar el % acá + bajar kilos = doble descuento en la impresión.
			if (EntornoEmpresaSupport::esElBierzo()) {
				$precioArticulo = $precio;
			} else {
				$precioArticulo = $descuentoLinea > 0 ? $precio * (1 - ($descuentoLinea / 100)) : $precio;
			}
			if ($netearPrecioImpreso) {
				$impuestoImpresionId = (int) $ventaItem->impuesto_id;
				if (! array_key_exists($impuestoImpresionId, $tasasIvaImpresion)) {
					$tasasIvaImpresion[$impuestoImpresionId] = (float) (Impuesto::find($impuestoImpresionId)->valor ?? 0);
				}
				$netoImpreso = FacturaLineaPrecioImpresionSupport::netear(
					(float) $precioArticulo,
					(float) $precioSinDescuento,
					$ventaItem->incluyeimpuesto,
					$tasasIvaImpresion[$impuestoImpresionId],
					$tasaDetraccionImpresion
				);
				$precioArticulo = $netoImpreso['precio'];
				$precioSinDescuento = $netoImpreso['preciosindescuento'];
			} elseif (strtoupper((string) $letra) === 'B') {
				$impuestoImpresionId = (int) $ventaItem->impuesto_id;
				if (! array_key_exists($impuestoImpresionId, $tasasIvaImpresion)) {
					$tasasIvaImpresion[$impuestoImpresionId] = (float) (Impuesto::find($impuestoImpresionId)->valor ?? 0);
				}
				$precioArticulo = FacturaLineaPrecioImpresionSupport::conIva(
					(float) $precioArticulo,
					$ventaItem->incluyeimpuesto,
					$tasasIvaImpresion[$impuestoImpresionId]
				);
				$precioSinDescuento = FacturaLineaPrecioImpresionSupport::conIva(
					(float) $precioSinDescuento,
					$ventaItem->incluyeimpuesto,
					$tasasIvaImpresion[$impuestoImpresionId]
				);
			}
			$articuloItem = $ventaItem->articulos;
			$conceptoItem = $ventaItem->conceptoVenta;
			$leyendaItem = '';
			$esExportacionIf = \App\Support\Ventas\InterformingFacturaExportacionPdfSupport::corresponde($venta);
			if ($articuloItem) {
				$sku = $articuloItem->sku;
				if ($esExportacionIf) {
					$detalle = \App\Support\Ventas\InterformingFacturaExportacionPdfSupport::detalleLineaExportacion(
						$articuloItem,
						(string) ($ventaItem->detalle ?? '')
					);
					$leyendaItem = '';
				} else {
					$detalle = $articuloItem->descripcion;
					$detalleEmision = trim((string) ($ventaItem->detalle ?? ''));
					if ($detalleEmision !== '' && $detalleEmision !== trim((string) $detalle)) {
						$leyendaItem = $detalleEmision;
					}
				}
			} else {
				$sku = $conceptoItem->codigo ?? '';
				$detalle = trim((string) ($ventaItem->detalle ?? ''));
				if ($detalle === '' && $conceptoItem) {
					$detalle = trim((string) ($conceptoItem->descripcion ?: $conceptoItem->nombre));
				}
			}
			$kiloDescuento = 0;
			$cantidad = $ventaItem->cantidad;
			// Regalo / sin cargo (precio 0): kilos enteros en columna Bonificación.
			// Solo artículos de mercadería. Un concepto técnico a $0 (ajuste de percepción,
			// nota solo-tributos, etc.) no es regalo: no vaciar Cantidad ni inventar Bonificación.
			if (EntornoEmpresaSupport::esElBierzo()
				&& $articuloItem
				&& (float) ($ventaItem->precio ?? 0) <= 0.00001
				&& (float) $ventaItem->cantidad > 0.00001) {
				$kiloDescuento = (float) $ventaItem->cantidad;
				$cantidad = 0.0;
				$flConDescuento = true;
			} elseif (EntornoEmpresaSupport::esElBierzo() && $ventaItem->descuento != 0) {
				$cantidad = round($ventaItem->cantidad * (1. - ($ventaItem->descuento / 100.)), 1);
				$kiloDescuento = $ventaItem->cantidad - $cantidad;
				$flConDescuento = true;
			}
			// Ferli: en "DESCRIPCION COLOR" va el nombre de la combinación (ej. C.NEGRO),
			// no el color de fondo técnico (ej. CEMENTO-NEGRO).
			$colorLinea = trim((string) (
				$ventaItem->combinaciones?->nombre
				?? ''
			));
			$talle = $ventaItem->talles;
			$medidaLabel = '';
			if ($talle) {
				$medidaLabel = trim((string) ($talle->codigo !== null && $talle->codigo !== ''
					? $talle->codigo
					: ($talle->nombre ?? '')));
			}
			$loteImportacionId = (int) ($ventaItem->loteimportacion_id ?? 0);
			$despachoItem = $loteImportacionId > 0
				? trim((string) ($despachoPorLote[$loteImportacionId] ?? ''))
				: trim((string) ($despachoPorEmision[(int) $ventaItem->id] ?? ''));
			$tblItem[] = [
				'sku' => $sku,
				'detalle' => $detalle,
				'leyenda' => $leyendaItem,
				'despacho' => $despachoItem,
				'color' => $colorLinea,
				'cantidad' => $cantidad,
				'kilodescuento' => $kiloDescuento,
				'caja' => $ventaItem->caja,
				'pieza' => $ventaItem->pieza,
				'precio' => $precioArticulo,
				'preciosindescuento' => $precioSinDescuento,
				'descuento' => $ventaItem->descuento,
				'descuentointegrado' => $ventaItem->descuentointegrado,
				'incluyeimpuesto' => $ventaItem->incluyeimpuesto,
				'moneda_id' => $ventaItem->moneda_id,
				'impuesto_id' => $ventaItem->impuesto_id,
				'id' => $ventaItem->id,
				'articulo_id' => $ventaItem->articulo_id,
				'combinacion_id' => $ventaItem->combinacion_id,
				'talle_id' => $ventaItem->talle_id,
				'medida' => $medidaLabel,
				'talle_codigo' => $talle?->codigo,
				'talle_nombre' => $talle?->nombre,
			];
		}

		$conceptosTotales = \App\Support\Ventas\GastronomiaVentaDisplaySupport::aplicarEtiquetaDescuentoEnConceptosTotales(
			$venta,
			$venta->venta_impuestos,
		);
		if (EntornoEmpresaSupport::esElBierzo()) {
			$conceptosTotales = array_values(array_filter(
				$conceptosTotales,
				static function ($fila) {
					$concepto = (string) ($fila['concepto'] ?? '');
					if ($concepto === 'Subtotal' || $concepto === 'Total') {
						return true;
					}
					if (str_starts_with($concepto, 'Descuento') && (float) ($fila['importe'] ?? 0) == 0.0) {
						return false;
					}

					return true;
				}
			));
			// Subtotal = suma de Total ítem (ya neto de bonificación). Descuento Gral. = solo pie.
			$conceptosTotales = \App\Support\Ventas\ElBierzoFacturaPieImpresionSupport::ajustarConceptosParaImpresion(
				$conceptosTotales,
				$tblItem,
				(float) ($venta->descuento ?? 0)
			);
			// Logística antes del gravado, sin tasa, IVA fusionado, Gravado = mercadería + logística.
			$conceptosTotales = \App\Support\Ventas\LogisticaBierzoSupport::prepararConceptosTotalesParaImpresion(
				$conceptosTotales
			);
		}

		$qrPng = QrCodePngSupport::png(ArcaFacturaQrSupport::urlParaVenta($venta), 500);
		$logo = EmpresaLogoArchivo::dataUriDesdeNombre($venta->puntoventas->empresas->nombre ?? null);
		$nombreCliente = preg_replace(
			'/[^\w\-]+/',
			'_',
			(string) ($venta->clientes?->nombre ?? $venta->nombre ?? '')
		);
		$pathDir = storage_path('pdf/ventas');
		if (! is_dir($pathDir)) {
			mkdir($pathDir, 0775, true);
		}

		$lineasTotalesLetraB = $letra === 'B'
			? FacturaBTotalesImpresionSupport::lineas($conceptosTotales)
			: [];

		$facturaPdfChequeRechazado = null;
		$chequeNd = \App\Models\Caja\Cheque::query()
			->with(['bancos', 'proveedores'])
			->where('venta_nd_id', (int) $venta->id)
			->first();
		if ($chequeNd) {
			$destinatarioNd = \App\Support\Caja\ChequeRechazoDescripcionSupport::destinatarioImpresion($chequeNd);
			$facturaPdfChequeRechazado = [
				'es' => true,
				'detalle_mayor' => \App\Support\Caja\ChequeRechazoDescripcionSupport::detalleMayor($chequeNd),
				'destinatario_etiqueta' => $destinatarioNd['etiqueta'] ?? null,
				'destinatario_valor' => $destinatarioNd['valor'] ?? null,
				'etiqueta_total_items' => 'TOTAL',
			];
		}

		return [
			'venta' => $venta,
			'conceptosTotales' => $conceptosTotales,
			'lineasTotalesLetraB' => $lineasTotalesLetraB,
			'tblItem' => $tblItem,
			'caiRemito' => CaiRemitoVigenteSupport::paraVenta($venta),
			'letra' => $letra,
			'codigoTipoTransaccion' => $codigoTipoTransaccion,
			'codigoTipoTransaccionPad' => $codigoTipoTransaccionPad,
			'nombreTipoComprobanteImpresion' => $nombreTipoComprobanteImpresion,
			'qrDataUri' => $qrPng !== '' ? 'data:image/png;base64,'.base64_encode($qrPng) : '',
			'logoEmpresaDataUri' => $logo['uri'] ?? null,
			'pathDir' => $pathDir,
			'nombreBase' => $venta->codigo.'-'.$nombreCliente,
			'cliente' => $cliente,
			'facturaPdfChequeRechazado' => $facturaPdfChequeRechazado,
		];
	}

	public function renderPdfFacturaDesdeContexto(
		array $ctx,
		string $copiaLeyenda = 'ORIGINAL',
		bool $facturaPdfOmitirHojaRemito = false,
		bool $facturaPdfSoloHojaRemito = false
	): string {
		$html = $this->htmlFacturaDesdeContexto($ctx, $copiaLeyenda, $facturaPdfOmitirHojaRemito, $facturaPdfSoloHojaRemito, false);

		return $this->guardarHtmlDompdf($html, $this->rutaArchivoFactura($ctx, $copiaLeyenda, $facturaPdfSoloHojaRemito));
	}

	/**
	 * Un solo DomPDF para todas las copias de factura/remito. Si cada trabajo cabe en la misma cantidad de páginas, las separa.
	 *
	 * @param  array<int, array{leyenda: string, omitir_remito: bool, solo_remito: bool}>  $trabajos
	 * @return array<int, string>
	 */
	public function renderPdfFacturaLote(array $ctx, array $trabajos): array
	{
		if ($trabajos === []) {
			return [];
		}

		$grupos = [];
		foreach ($trabajos as $idx => $t) {
			$clave = ((int) ! empty($t['omitir_remito'])).'-'.((int) ! empty($t['solo_remito']));
			$grupos[$clave][$idx] = $t;
		}

		$rutas = [];
		foreach ($grupos as $grupo) {
			foreach ($this->renderPdfFacturaLoteHomogeneo($ctx, $grupo) as $idx => $ruta) {
				$rutas[$idx] = $ruta;
			}
		}

		return $rutas;
	}

	/**
	 * Un solo DomPDF para copias del mismo tipo (misma cantidad de páginas).
	 *
	 * @param  array<int, array{leyenda: string, omitir_remito: bool, solo_remito: bool}>  $trabajos
	 * @return array<int, string>
	 */
	private function renderPdfFacturaLoteHomogeneo(array $ctx, array $trabajos): array
	{
		if ($trabajos === []) {
			return [];
		}
		if (count($trabajos) === 1) {
			$t = reset($trabajos);
			$idx = key($trabajos);

			return [$idx => $this->renderPdfFacturaDesdeContexto($ctx, $t['leyenda'], $t['omitir_remito'], $t['solo_remito'])];
		}

		$fragmentos = [];
		$primero = true;
		foreach ($trabajos as $t) {
			$fragmentos[] = $this->htmlFacturaDesdeContexto(
				$ctx,
				$t['leyenda'],
				$t['omitir_remito'],
				$t['solo_remito'],
				true,
				! $primero
			);
			$primero = false;
		}
		$html = view('exports.ventas.formulariofactura_envelope', ['cuerpo' => implode('', $fragmentos)])->render();
		$combinado = $ctx['pathDir'].'/lote-'.$this->nombreArchivoSeguro($ctx['nombreBase']).'-'.uniqid('', true).'.pdf';
		$this->guardarHtmlDompdf($html, $combinado);

		$paginas = $this->contarPaginasPdf($combinado);
		$cantidad = count($trabajos);
		$rutas = [];
		if ($paginas > 0 && $paginas % $cantidad === 0) {
			$porTrabajo = intdiv($paginas, $cantidad);
			$desde = 1;
			foreach ($trabajos as $idx => $t) {
				$destino = $this->rutaArchivoFactura($ctx, $t['leyenda'], $t['solo_remito']);
				$this->extraerPaginasPdf($combinado, $desde, $desde + $porTrabajo - 1, $destino);
				$rutas[$idx] = $destino;
				$desde += $porTrabajo;
			}
			@unlink($combinado);

			return $rutas;
		}

		@unlink($combinado);
		foreach ($trabajos as $idx => $t) {
			$rutas[$idx] = $this->renderPdfFacturaDesdeContexto($ctx, $t['leyenda'], $t['omitir_remito'], $t['solo_remito']);
		}

		return $rutas;
	}

	private function htmlFacturaDesdeContexto(
		array $ctx,
		string $copiaLeyenda,
		bool $omitirRemito,
		bool $soloRemito,
		bool $sinEnvelope,
		bool $saltoAntes = false
	): string {
		if ($soloRemito) {
			$omitirRemito = false;
		}

		$esRemitoZ = (bool) ($ctx['esRemitoZ'] ?? false);
		if (! $esRemitoZ && isset($ctx['venta']->remitos)) {
			$esRemitoZ = \App\Support\Ventas\RemitoZSupport::esRemito($ctx['venta']->remitos);
		}

		return view('exports.ventas.formulariofactura', [
			'venta' => $ctx['venta'],
			'conceptosTotales' => $ctx['conceptosTotales'],
			'lineasTotalesLetraB' => $ctx['lineasTotalesLetraB'] ?? [],
			'tblItem' => $ctx['tblItem'],
			'caiRemito' => $ctx['caiRemito'] ?? null,
			'output_file' => '',
			'qrDataUri' => $ctx['qrDataUri'],
			'logoEmpresaDataUri' => $ctx['logoEmpresaDataUri'],
			'letra' => $ctx['letra'],
			'codigoTipoTransaccion' => $ctx['codigoTipoTransaccion'],
			'codigoTipoTransaccionPad' => $ctx['codigoTipoTransaccionPad'] ?? str_pad((string) $ctx['codigoTipoTransaccion'], 3, '0', STR_PAD_LEFT),
			'nombreTipoComprobanteImpresion' => $ctx['nombreTipoComprobanteImpresion'] ?? null,
			'copiaLeyenda' => $copiaLeyenda,
			'facturaPdfOmitirHojaRemito' => $omitirRemito,
			'facturaPdfSoloHojaRemito' => $soloRemito,
			'facturaPdfSinEnvelope' => $sinEnvelope,
			'facturaPdfSaltoAntes' => $saltoAntes,
			'facturaPdfChequeRechazado' => $ctx['facturaPdfChequeRechazado'] ?? null,
			'esRemitoZ' => $esRemitoZ,
		])->render();
	}

	private function rutaArchivoFactura(array $ctx, string $copiaLeyenda, bool $soloRemito): string
	{
		$leyendaArchivo = preg_replace('/[^\w\-]+/', '_', $copiaLeyenda) ?: 'ORIGINAL';
		$prefijo = $soloRemito ? 'REMITO-' : '';

		return $ctx['pathDir'].'/venta-'.$this->nombreArchivoSeguro($ctx['nombreBase']).'-'.$prefijo.$leyendaArchivo.'.pdf';
	}

	private function nombreArchivoSeguro(string $nombre): string
	{
		return preg_replace('/[^\w.\-]+/', '_', $nombre) ?: 'comprobante';
	}

	private function guardarHtmlDompdf(string $html, string $destino): string
	{
		$dir = dirname($destino);
		if (! is_dir($dir)) {
			mkdir($dir, 0775, true);
		}
		$this->asegurarDestinoPdfEscribible($destino);
		$pdf = App::make('dompdf.wrapper');
		$pdf->setOptions([
			'isRemoteEnabled' => false,
			'isHtml5ParserEnabled' => true,
		]);
		$pdf->setPaper('a4', 'portrait');
		$pdf->loadHTML($html)->save($destino);

		return $destino;
	}

	/**
	 * Si un PDF previo quedó de root/artisan (664), Apache (nobody) no puede sobrescribirlo.
	 * En directorios 777 sin sticky se puede unlink y recrear.
	 */
	private function asegurarDestinoPdfEscribible(string $destino): void
	{
		if (! is_file($destino)) {
			return;
		}
		if (is_writable($destino)) {
			return;
		}
		if (! @unlink($destino)) {
			throw new \RuntimeException(
				'No se puede sobrescribir el PDF (permiso denegado): '.$destino
				.'. Ejecutá: sudo chown -R nobody:nogroup '.dirname($destino)
			);
		}
	}

	private function contarPaginasPdf(string $ruta): int
	{
		$fpdi = new Fpdi;
		return $fpdi->setSourceFile($ruta);
	}

	private function extraerPaginasPdf(string $origen, int $desde, int $hasta, string $destino): void
	{
		$this->asegurarDestinoPdfEscribible($destino);
		$fpdi = new Fpdi;
		$fpdi->setSourceFile($origen);
		for ($i = $desde; $i <= $hasta; $i++) {
			$template = $fpdi->importPage($i);
			$size = $fpdi->getTemplateSize($template);
			$ancho = (float) ($size['width'] ?? $size['w'] ?? 0);
			$alto = (float) ($size['height'] ?? $size['h'] ?? 0);
			$fpdi->AddPage($ancho > $alto ? 'L' : 'P', [$ancho, $alto]);
			$fpdi->useTemplate($template);
		}
		$fpdi->Output($destino, 'F');
	}

	public function editaUnaFactura($id, $flGeneraNotaDeCredito = null, int $articuloNcFiltro = 0, bool $flGeneraNotaDeDebito = false)
	{
	   	$data = Self::leeFactura($id);
		if ($data) {
			$data->loadMissing([
				'venta_emisiones.combinaciones.coloresfondos:id,nombre,codigo',
				'venta_emisiones.combinaciones.coloresforros:id,nombre,codigo',
			]);
		}
		VentaPercepcionIibbAsientoSupport::completarPie($data);

		if (isset($flGeneraNotaDeCredito)) {
			$data->fecha = Carbon::now();
			\App\Support\Ventas\FacturacionLocal\FacturacionLocalNcPrecioSupport::normalizarEmisionesVistaParaNc($data);
		}
		$tipoNd = null;
		if ($flGeneraNotaDeDebito) {
			$data->fecha = Carbon::now();
			$tipoNd = NotaDebitoReversionNotaCreditoSupport::tipoNotaDebitoPara($data);
			$prefijoNd = 'Reversión total de '.trim((string) ($data->codigo ?? '')).'.';
			$leyendaNc = trim((string) ($data->leyenda ?? ''));
			if ($leyendaNc === '' || ! str_contains($leyendaNc, $prefijoNd)) {
				$data->leyenda = $leyendaNc === '' ? $prefijoNd : $prefijoNd."\n".$leyendaNc;
			}
		}

		$this->armarTablasVista($deposito_query, $cliente_query,
                            $condicionventa_query, $vendedor_query, $transporte_query,
                            $formapago_query, $incoterm_query,
                            $mventa_query, $modulo_query, 
                            $listaprecio_query, 
                            $tipotransaccion_query, $puntoventa_query, $lote_query, $moneda_query,
							$actividad_arca_query, $flGeneraNotaDeCredito);

		$prefsFacturacion = UsuarioPreferenciaFacturacionSupport::leer();
		$tipotransacciondefault_id = $prefsFacturacion['tipotransaccion_id'];
        $puntoventadefault_id = $prefsFacturacion['puntoventa_id'];
        $puntoventaremitodefault_id = $prefsFacturacion['puntoventaremito_id'];
		if ((isset($flGeneraNotaDeCredito) || $flGeneraNotaDeDebito) && (int) ($data->puntoventa_id ?? 0) > 0) {
			$puntoventadefault_id = (int) $data->puntoventa_id;
		}
		if (isset($flGeneraNotaDeCredito) && ! $flGeneraNotaDeDebito) {
			$esOrigenExportacion = (int) ($data->codigo_afip ?? 0) === 19
				|| ArcaPuntoventaWebserviceSupport::esWsfex((string) ($data->puntoventas?->webservice ?? ''));
			if ($esOrigenExportacion && $tipotransaccion_query) {
				$tipoNcx = $tipotransaccion_query->first(static function ($tt) {
					return strtoupper(trim((string) ($tt->abreviatura ?? ''))) === 'NCX';
				});
				if ($tipoNcx !== null) {
					$tipotransacciondefault_id = (int) $tipoNcx->id;
				}
			}
		}
		if ($flGeneraNotaDeDebito && $tipoNd !== null) {
			$tipotransacciondefault_id = (int) $tipoNd->id;
		}

        $urlOrigen = request()->headers->get('referer');
        $consultaFacturasDia = request()->query('origen') === 'gastronomia_facturas_dia';

		$layoutItemsPedido = facturaUsaLayoutItemsPedido();
		$descuentoventa_query = collect();
		$unidadmedida_query = [];
		$impuesto_query = Impuesto::soloNacionales()->orderBy('valor')->orderBy('nombre')->get();
		if ($layoutItemsPedido) {
			$descuentoventa_query = $this->descuentoventaRepository->all();
			$unidadmedida_query = Unidadmedida::all()->toArray();
			array_splice($unidadmedida_query, 1, 1);
		}

		$ncOrigenEsFce = false;
		$fceComprobanteReferenciado = old('fce_comprobante_referenciado', '');
		$fceAnulacion = old('fce_anulacion', '');
		$ncPendientesPorEmision = [];
		$articuloNcFiltro = $articuloNcFiltro > 0 ? $articuloNcFiltro : (int) request()->query('articulo_id', 0);
		$articuloNcCodigo = '';
		$articuloNcDescripcion = '';
		if (isset($flGeneraNotaDeCredito)) {
			$ncPendientesPorEmision = app(VentaFacturasPorArticuloClienteSupport::class)
				->pendientesPorEmision((int) $data->id);
			if ($articuloNcFiltro > 0) {
				foreach ($data->venta_emisiones ?? [] as $emNc) {
					if ((int) ($emNc->articulo_id ?? 0) === $articuloNcFiltro) {
						$articuloNcCodigo = (string) ($emNc->articulos?->sku ?? '');
						$articuloNcDescripcion = (string) ($emNc->articulos?->descripcion ?? '');
						break;
					}
				}
				if ($fceAnulacion === '') {
					$fceAnulacion = 'N';
				}
			}
		}
		if (isset($flGeneraNotaDeCredito) && ArcaFceNcMostradorSupport::facturaEsFce($data)) {
			$ncOrigenEsFce = true;
			if ($fceComprobanteReferenciado === '') {
				$fceComprobanteReferenciado = trim((string) ($data->codigo ?? ''));
			}
		}
		if ($flGeneraNotaDeDebito && $fceComprobanteReferenciado === '') {
			$fceComprobanteReferenciado = trim((string) ($data->codigo ?? ''));
		}

		$prefsFacturacionEditar = UsuarioPreferenciaFacturacionSupport::leer();
		$conceptoPrecioNeto = (bool) ($prefsFacturacionEditar['concepto_precio_neto'] ?? false);
		$kilosFinalesBonificacion = (bool) ($prefsFacturacionEditar['kilos_finales_bonificacion'] ?? true);
		if (empty($flGeneraNotaDeCredito) && ! $flGeneraNotaDeDebito) {
			foreach ($data->venta_emisiones ?? [] as $emPref) {
				if (! empty($emPref->articulo_id) || empty($emPref->concepto_venta_id)) {
					continue;
				}
				$incPref = strtoupper(trim((string) ($emPref->incluyeimpuesto ?? '')));
				$conceptoPrecioNeto = ($incPref === 'N' || $incPref === '2');
				break;
			}
		}

		$asientoCuentasEstado = FacturaAsientoCuentasEdicionSupport::estadoParaVista($data);
		$esNcNd = ! empty($flGeneraNotaDeCredito) || $flGeneraNotaDeDebito;
		// NC/ND: la solapa queda editable para armar el nuevo comprobante.
		// Edición de factura: solo si el período contable lo permite.
		$asientoCuentasEditables = $esNcNd
			? true
			: ! empty($asientoCuentasEstado['puede_editar']);
		$asientoCuentasMensaje = $esNcNd ? null : ($asientoCuentasEstado['mensaje'] ?? null);
		$asientoCuentasUrl = null;
		if (! $esNcNd && ! empty($asientoCuentasEstado['asiento']?->id) && can('editar-asiento', false)) {
			$asientoCuentasUrl = route('editar_asiento', ['id' => (int) $asientoCuentasEstado['asiento']->id]);
		}
		$asientoCuentasPuedeGuardar = ! $esNcNd && ! empty($asientoCuentasEstado['puede_editar']);
		$puedeModificarPrecioNc = ! empty($flGeneraNotaDeCredito)
			&& \App\Support\Ventas\NotaCreditoPrecioEditableSupport::puedeModificarPrecio();
		$permisoModificarPrecioFactura = \App\Support\Ventas\FacturaPrecioEditableSupport::puedeModificarPrecio();
		$puedeModificarPrecioFactura = empty($flGeneraNotaDeCredito)
			&& empty($flGeneraNotaDeDebito)
			&& empty($layoutItemsPedido)
			&& $permisoModificarPrecioFactura;

        return view('ventas.factura.editar', compact('data', 
			'mventa_query', 'modulo_query', 
			'listaprecio_query', 
			'tipotransaccion_query', 'tipotransacciondefault_id', 'puntoventa_query', 'puntoventadefault_id',
            'puntoventaremitodefault_id',
            'deposito_query', 'lote_query', 'cliente_query','vendedor_query', 'condicionventa_query',
            'transporte_query', 'formapago_query', 'incoterm_query', 'flGeneraNotaDeCredito', 'moneda_query',
			'actividad_arca_query', 'urlOrigen', 'consultaFacturasDia',
			'layoutItemsPedido', 'descuentoventa_query', 'unidadmedida_query', 'impuesto_query',
			'ncOrigenEsFce', 'fceComprobanteReferenciado', 'fceAnulacion',
			'ncPendientesPorEmision', 'articuloNcFiltro', 'articuloNcCodigo', 'articuloNcDescripcion',
			'flGeneraNotaDeDebito', 'tipoNd', 'conceptoPrecioNeto', 'kilosFinalesBonificacion',
			'asientoCuentasEditables', 'asientoCuentasMensaje', 'asientoCuentasUrl',
			'asientoCuentasPuedeGuardar', 'asientoCuentasEstado', 'puedeModificarPrecioNc',
			'permisoModificarPrecioFactura', 'puedeModificarPrecioFactura')); 
	}

	/**
	 * Actualiza solo las cuentas del asiento de la factura (período contable abierto).
	 *
	 * @param  array<string, mixed>  $request
	 * @return array{mensaje?: string, errores?: string}
	 */
	public function actualizarAsientoCuentasFactura(int $ventaId, array $request): array
	{
		can('actualizar-asiento');

		$venta = $this->ventaRepository->find($ventaId);
		if (! $venta) {
			return ['errores' => 'No se encontró la factura.'];
		}

		$estado = FacturaAsientoCuentasEdicionSupport::estadoParaVista($venta);
		if (empty($estado['puede_editar']) || empty($estado['asiento'])) {
			return ['errores' => $estado['mensaje'] ?? 'No se pueden modificar las cuentas del asiento.'];
		}

		$asiento = $estado['asiento'];
		$payload = FacturaAsientoCuentasEdicionSupport::payloadDesdeFormularioExterno($asiento, $request);

		try {
			AsientoVersionGrabacionSupport::assertVigente(
				(int) $asiento->id,
				$request[AsientoVersionGrabacionSupport::CAMPO] ?? ''
			);
			FacturaAsientoCuentasEdicionSupport::assertBalance($payload);
			AsientoCentrocostoObligatorioSupport::assertDesdePayload($payload);
			CuentaCentrocostoHabilitadoSupport::assertPayload($payload, 'No se puede guardar el asiento.');
			$idsPrevios = Asiento_Movimiento::query()
				->where('asiento_id', $asiento->id)
				->pluck('cuentacontable_id')
				->all();
			CuentacontableInhabilitadaSupport::assertImputacionNueva(
				is_array($payload['cuentacontable_ids'] ?? null) ? $payload['cuentacontable_ids'] : [],
				$idsPrevios
			);
			AsientoMontoOriginalSubsistemaSupport::assertConservaMonto($asiento, $payload);
		} catch (\InvalidArgumentException $e) {
			return ['errores' => $e->getMessage()];
		}

		if (empty($request[AsientoConfirmacionImputacionFacturaSupport::CAMPO])) {
			$cambioImputacion = AsientoConfirmacionImputacionFacturaSupport::evaluar($asiento, $payload);
			if ($cambioImputacion !== null) {
				return [
					'requiere_confirmacion_imputacion' => true,
					'motivos' => $cambioImputacion['motivos'],
					'antes' => $cambioImputacion['antes'],
					'despues' => $cambioImputacion['despues'],
				];
			}
		}

		$payload['omitir_anita'] = true;

		DB::beginTransaction();
		try {
			\App\Models\Contable\Asiento::query()->whereKey($asiento->id)->lockForUpdate()->first();
			AsientoVersionGrabacionSupport::assertVigente(
				(int) $asiento->id,
				$request[AsientoVersionGrabacionSupport::CAMPO] ?? ''
			);
			$ok = $this->asientoRepository->update($payload, $asiento->id);
			if ($ok === 'Error') {
				throw new Exception('Error en grabación Anita del asiento.');
			}
			$this->asiento_movimientoRepository->update($payload, $asiento->id);

			$fresh = $this->asientoRepository->find($asiento->id);
			$this->asientoRepository->sincronizarCtamovAnita(
				$this->asientoRepository->armarPayloadAnitaDesdeModelo($fresh)
			);

			DB::commit();
		} catch (\Throwable $e) {
			DB::rollBack();

			return ['errores' => $e->getMessage()];
		}

		return ['mensaje' => 'Asiento contable actualizado con éxito'];
	}

	/*
	 * Arma tablas de select para enviar a vista
	 */
	public function armarTablasVista(&$deposito_query, &$cliente_query,
                &$condicionventa_query, &$vendedor_query, &$transporte_query,
                &$formapago_query, &$incoterm_query,
                &$mventa_query, &$modulo_query, &$listaprecio_query, 
                &$tipotransaccion_query, &$puntoventa_query, &$lote_query, &$moneda_query,
				&$actividad_arca_query,
				$flGeneraNotaDeCredito = null)
    {
        $mventa_query = Mventa::all();

		if ($flGeneraNotaDeCredito)
        	$tipotransaccion_query = $this->tipotransaccionRepository->all(['C'], ['A']);
		else
			$tipotransaccion_query = $this->tipotransaccionRepository->all(['V', 'C'], ['A']);

        if (method_exists($tipotransaccion_query, 'load')) {
            try {
                $tipotransaccion_query->load('conceptoVenta:id,codigo,nombre,descripcion,impuesto_id');
            } catch (\Throwable $e) {
            }
        }

        $puntoventa_query = $this->puntoventaRepository->all();
        $deposito_query = Depmae::query()->paraUsuarioAutorizado()->orderBy('nombre')->get();
        $cliente_query = $this->clienteQuery->allQueryCargaPedido(['id','nombre','codigo']);
        $vendedor_query = Vendedor::all();
		$vendedor_query->prepend((object) ['id'=>'0','nombre'=>'Primero']);
		$vendedor_query->push((object) ['id'=>'99999999','nombre'=>'Ultimo']);
        $condicionventa_query = Condicionventa::all();
		$vendedor_query = Vendedor::orderBy('nombre','ASC')->get();
		$transporte_query = $this->transporteRepository->all();
        $formapago_query = $this->formapagoRepository->all();
		$incoterm_query = $this->incotermRepository->all();
		$moneda_query = $this->monedaRepository->all();
		$actividad_arca_query = $this->actividad_arcaRepository->all();
    
        $modulo_query = Modulo::all();
        $listaprecio_query = Listaprecio::all();
        $lote_query = $this->loteRepository->all();
    }

	/**
	 * Completa la solicitud de CAE/CAEA pendiente (gastronomía u otros flujos con omitir_solicitud_arca_cae).
	 *
	 * @param  array<string, mixed>  $caePendiente
	 * @return array<string, mixed>|null  Datos para grabar vencae en Anita post-respuesta (gastronomía).
	 */
	public function completarSolicitudCaePendiente(
		array $caePendiente,
		bool $deferVencaeAnita = false,
		?array $caeRecuperadoArca = null,
		bool $omitirVencaeAnita = false,
	): ?array
	{
		if ($caeRecuperadoArca !== null) {
			return $this->aplicarCaeRecuperadoArca($caePendiente, $caeRecuperadoArca, $deferVencaeAnita, $omitirVencaeAnita);
		}

		$opcionesArca = is_array($caePendiente['opciones_emision_arca'] ?? null)
			? $caePendiente['opciones_emision_arca']
			: [];

		$this->solicitaComprobanteARCA(
			$caePendiente['empresa'],
			$caePendiente['codigo_tipo_transaccion'],
			$caePendiente['tipo_anita'],
			$caePendiente['letra'],
			$caePendiente['puntoventa'],
			$caePendiente['numero_comprobante'],
			$caePendiente['fecha_factura'],
			$caePendiente['data_cae'],
			$caePendiente['venta_id'],
			$deferVencaeAnita,
			$opcionesArca,
			$omitirVencaeAnita,
		);

		if ($omitirVencaeAnita || ! $deferVencaeAnita) {
			return null;
		}

		return $this->armarVencaePendienteDesdeCaePendiente($caePendiente);
	}

	/**
	 * Graba CAE en tabla vencae de Informix (Anita) para emisión gastronomía diferida.
	 *
	 * @param  array<string, mixed>  $vencaePendiente
	 */
	public function ejecutarVencaePendienteGastronomia(array $vencaePendiente): void
	{
		if (! $this->replicaVentaAdministrativaEnAnita()) {
			return;
		}

		PedidoFacturacionProfiler::etapa('anita_vencae_inicio');

		$resultado = $this->grabaVenCae(
			(string) ($vencaePendiente['tipo_anita'] ?? ''),
			(string) ($vencaePendiente['letra'] ?? ''),
			$vencaePendiente['puntoventa_codigo'] ?? 0,
			$vencaePendiente['numero_comprobante'] ?? 0,
			(string) ($vencaePendiente['cae'] ?? ''),
			(string) ($vencaePendiente['fechavencimientocae'] ?? ''),
		);

		PedidoFacturacionProfiler::etapa('anita_vencae_fin');

		if ($resultado === 'Error') {
			throw new \RuntimeException('No pudo grabar CAE en Anita (vencae).');
		}
	}

	/**
	 * @param  array<string, mixed>  $caePendiente
	 * @return array<string, mixed>|null
	 */
	private function armarVencaePendienteDesdeCaePendiente(array $caePendiente): ?array
	{
		$puntoventa = $caePendiente['puntoventa'] ?? null;
		if ($puntoventa !== null && (string) ($puntoventa->modofacturacion ?? '') === 'M') {
			return null;
		}

		$ventaId = (int) ($caePendiente['venta_id'] ?? 0);
		if ($ventaId <= 0) {
			return null;
		}

		$venta = $this->ventaRepository->find($ventaId);
		if ($venta === null || trim((string) ($venta->cae ?? '')) === '') {
			return null;
		}

		$fechaVto = $venta->fechavencimientocae ?? null;
		if ($fechaVto === null || $fechaVto === '') {
			return null;
		}

		return [
			'tipo_anita' => (string) ($caePendiente['tipo_anita'] ?? ''),
			'letra' => (string) ($caePendiente['letra'] ?? ''),
			'puntoventa_codigo' => $puntoventa !== null ? $puntoventa->codigo : 0,
			'numero_comprobante' => $caePendiente['numero_comprobante'] ?? 0,
			'cae' => (string) $venta->cae,
			'fechavencimientocae' => date('Ymd', strtotime((string) $fechaVto)),
		];
	}

	// Solicita CAE o CAEA
	private function solicitaComprobanteARCA(
		$empresa,
		$codigoTipoTransaccion,
		$tipoAnita,
		$letra,
		$puntoventa,
		$numeroComprobante,
		$fechaFactura,
		$dataCAE,
		$venta_id,
		bool $deferVencaeAnita = false,
		array $opcionesEmisionArca = [],
		bool $omitirVencaeAnita = false,
		bool $omitirEnvioMailAutomatico = false,
		?bool $grabarVencaeAnita = null,
	) {
		// Villafranca (división 00015 y reparto 101 00001) y todo PV manual no piden CAE.
		// Los circuitos dividido y 101 pasan por acá con la pata Villafranca y esperan seguir sin error.
		$modoFacturacionPv = strtoupper(trim((string) ($puntoventa->modofacturacion ?? '')));
		if (PedidoFacturaAnitaArchivosSupport::esPuntoVentaDivision((int) ($puntoventa->id ?? 0))
			|| $modoFacturacionPv === 'M'
		) {
			return 'Success';
		}
		if (in_array($modoFacturacionPv, ['C', 'E'], true) && trim((string) ($puntoventa->webservice ?? '')) === '') {
			throw new Exception(
				'El punto de venta '.($puntoventa->codigo ?? $puntoventa->id ?? '?')
				.' no tiene webservice configurado: no puede solicitar CAE en ARCA.'
			);
		}

		$replicaVencaeAnita = $grabarVencaeAnita ?? $this->replicaVentaAdministrativaEnAnita();
		if (strtoupper((string) $letra) !== 'E' && isset($dataCAE['tipodoc'])) {
			$errorDoc = ArcaReceptorDocumentoSupport::errorSiInvalido(
				(int) $dataCAE['tipodoc'],
				$dataCAE['numerodocumento'] ?? '',
				isset($dataCAE['nombrecliente']) ? (string) $dataCAE['nombrecliente'] : null,
			);
			if ($errorDoc !== null) {
				throw new \Exception($errorDoc);
			}
		}
		// Solicita CAE o CAEA
		$flGrabaCae = false;
		switch($puntoventa->modofacturacion)
		{
			case 'C':
			case 'E':
				if ($this->caeYaAutorizado !== null) {
					$consulta = $this->facturaelectronicaService->consultaCompEnviado(
						$empresa->nroinscripcion,
						$codigoTipoTransaccion,
						$puntoventa,
						(int) $numeroComprobante,
					);
					$caeArca = is_array($consulta) ? trim((string) ($consulta['cae'] ?? '')) : '';
					if ($caeArca === '' || $caeArca !== $this->caeYaAutorizado['cae']) {
						throw new Exception(
							'ARCA no confirma el CAE '.$this->caeYaAutorizado['cae']
							.' para el comprobante '.$numeroComprobante.'.'
						);
					}
					$cae = [
						'cae' => $caeArca,
						'fechavencimientocae' => (string) ($consulta['fechavencimientocae'] ?? ''),
					];
					$flGrabaCae = true;
					break;
				}
				try {
					PedidoFacturacionProfiler::etapa('arca_solicita_cae_inicio');
					$cae = $this->facturaelectronicaService->solicitaCAE(
						$empresa->nroinscripcion,
						$codigoTipoTransaccion,
						$puntoventa,
						$dataCAE,
						$opcionesEmisionArca,
					);
					PedidoFacturacionProfiler::etapa('arca_solicita_cae_fin');
				} catch (\Throwable $e) {
					PedidoFacturacionProfiler::etapa('arca_solicita_cae_fin');
					$cae = ['Error' => $e->getMessage()];
				}
				$flGrabaCae = true;

				//$cae = ['cae' => '74040779002259', 'fechavencimientocae' => '20240201'];

				if (isset($cae['Error'])) {
					$msgError = (string) $cae['Error'];
					$wsPv = (string) ($puntoventa->webservice ?? '');
					if (\App\Support\Ventas\ArcaWsfeEmisionResiliencia::esFallaComunicacionSinRespuestaClara($msgError, $wsPv)) {
						$caeRecuperado = $this->recuperarCaeTrasFallaComunicacion(
							$empresa,
							$codigoTipoTransaccion,
							$puntoventa,
							(int) $numeroComprobante,
							$dataCAE,
							\App\Support\Ventas\ArcaWsfeEmisionResiliencia::opcionesTimeoutSoap($opcionesEmisionArca),
						);
						if ($caeRecuperado !== null) {
							Log::warning('facturacion.arca.cae_verificacion_recuperada', [
								'numero' => $numeroComprobante,
								'puntoventa' => $puntoventa->codigo ?? null,
								'cae' => $caeRecuperado['cae'] ?? null,
								'msg' => $msgError,
							]);
							$cae = $caeRecuperado;
						} else {
							Log::error('facturacion.arca.cae_rechazado', [
								'numero' => $numeroComprobante,
								'puntoventa' => $puntoventa->codigo ?? null,
								'tipo' => $tipoAnita,
								'letra' => $letra,
								'msg' => $msgError,
							]);
							throw new Exception(
								'No hubo respuesta de ARCA al solicitar el CAE del comprobante '.$numeroComprobante
								.'. Se consultó el último número autorizado y ARCA no confirma ese comprobante. Detalle: '.$msgError
							);
						}
					} elseif ($this->esErrorNumeroYaAutorizadoArca($msgError)) {
						// Deadlock/rollback después del CAE, o reenvío del mismo número: ARCA ya lo tiene.
						// Reusar ese CAE si es el mismo comprobante. Si no lo tiene, el rechazo sigue y no salta a CAEA.
						$caeRecuperado = $this->recuperarCaeSiNumeroYaAutorizado(
							$empresa,
							$codigoTipoTransaccion,
							$puntoventa,
							(int) $numeroComprobante,
							$dataCAE,
							\App\Support\Ventas\ArcaWsfeEmisionResiliencia::opcionesTimeoutSoap($opcionesEmisionArca),
						);
						if ($caeRecuperado !== null) {
							Log::warning('facturacion.arca.cae_reutilizado_tras_10016', [
								'numero' => $numeroComprobante,
								'puntoventa' => $puntoventa->codigo ?? null,
								'cae' => $caeRecuperado['cae'] ?? null,
								'msg' => $msgError,
							]);
							$cae = $caeRecuperado;
						} else {
							Log::error('facturacion.arca.cae_rechazado', [
								'numero' => $numeroComprobante,
								'puntoventa' => $puntoventa->codigo ?? null,
								'tipo' => $tipoAnita,
								'letra' => $letra,
								'msg' => $msgError,
							]);
							throw new Exception(
								ArcaReceptorDocumentoSupport::esMensajeOperador($msgError)
									? $msgError
									: 'No pudo asignar CAE. '.$msgError
							);
						}
					} else {
						Log::error('facturacion.arca.cae_rechazado', [
							'numero' => $numeroComprobante,
							'puntoventa' => $puntoventa->codigo ?? null,
							'tipo' => $tipoAnita,
							'letra' => $letra,
							'msg' => $msgError,
						]);
						throw new Exception(
							ArcaReceptorDocumentoSupport::esMensajeOperador($msgError)
								? $msgError
								: 'No pudo asignar CAE. '.$msgError
						);
					}
				}

				if (($cae['fechavencimientocae'] ?? 0) == 0) {
					Log::error('facturacion.arca.cae_sin_vencimiento', [
						'numero' => $numeroComprobante,
						'puntoventa' => $puntoventa->codigo ?? null,
						'cae' => $cae,
					]);
					throw new Exception('No pudo asignar CAE');
				}
				// Si la transacción cae después de este punto, el reintento usa este mismo número.
				\App\Support\Ventas\EmisionContencionSupport::registrarCaeOtorgado(
					(int) $numeroComprobante,
					(string) ($cae['cae'] ?? ''),
				);
				break;
			case 'A':
				if ($empresa->nroinscripcion)
				{
					// PV CAEA: numeración local (Anita) al emitir; CAEA vigente en arca_caea.
					// No se informa comprobante en ARCA en línea (informe quincenal aparte).
					PedidoFacturacionProfiler::etapa('busca_caea_local_inicio');
					$cae = $this->facturaelectronicaService->buscaCAEA($empresa->nroinscripcion, $fechaFactura);
					PedidoFacturacionProfiler::etapa('busca_caea_local_fin');

					if (isset($cae['Error'])) {
						throw new Exception('No pudo asignar CAEA, no esta pedido para la quincena');
					}
				}
				else
					throw new Exception('No pudo asignar CAEA, no tiene CUIT cargado');
				$flGrabaCae = true;
				break;
		}
		if ($flGrabaCae)
			$this->ventaRepository->update([
										'cae' => $cae['cae'], 
										'fechavencimientocae' => $cae['fechavencimientocae']
										],
										$venta_id);

		if ($flGrabaCae && (int) $venta_id > 0) {
			$ventaIdMail = (int) $venta_id;
			$omitirMailCliente = (bool) $omitirEnvioMailAutomatico;
			\Illuminate\Support\Facades\DB::afterCommit(static function () use ($ventaIdMail, $omitirMailCliente) {
				if (! $omitirMailCliente) {
					try {
						app(\App\Services\Ventas\FacturaMailEnvioService::class)
							->enviarAutomaticoSiCorresponde($ventaIdMail);
					} catch (\Throwable $e) {
						\Illuminate\Support\Facades\Log::warning('factura.mail.auto_post_cae', [
							'venta_id' => $ventaIdMail,
							'error' => $e->getMessage(),
						]);
					}
				}
				try {
					app(\App\Services\Ventas\FceEmisionAvisoService::class)
						->despacharSiCorresponde($ventaIdMail);
				} catch (\Throwable $e) {
					\Illuminate\Support\Facades\Log::warning('factura.fce_aviso_post_cae', [
						'venta_id' => $ventaIdMail,
						'error' => $e->getMessage(),
					]);
				}
			});
		}

		if ($puntoventa->modofacturacion != 'M' && ! $deferVencaeAnita && ! $omitirVencaeAnita && $replicaVencaeAnita)
		{
			PedidoFacturacionProfiler::etapa('anita_vencae_inicio');
			// Graba cae en Anita
			$vencae = Self::grabaVenCae($tipoAnita, $letra, $puntoventa->codigo,
						$numeroComprobante, $cae['cae'],
						date('Ymd', strtotime($cae['fechavencimientocae'])));

			if ($vencae === 'Error') {
				throw new Exception('No pudo grabar CAE en Anita (vencae).');
			}
			PedidoFacturacionProfiler::etapa('anita_vencae_fin');
		}

		return 'Success';
	}

	/**
	 * Aplica CAE ya autorizado en ARCA (recuperación tras rollback ERP) sin volver a solicitar FECAESolicitar.
	 *
	 * @param  array<string, mixed>  $caePendiente
	 * @param  array{cae:string,fechavencimientocae:string}  $caeRecuperadoArca
	 * @return array<string, mixed>|null
	 */
	private function aplicarCaeRecuperadoArca(
		array $caePendiente,
		array $caeRecuperadoArca,
		bool $deferVencaeAnita,
		bool $omitirVencaeAnita = false,
	): ?array
	{
		$ventaId = (int) ($caePendiente['venta_id'] ?? 0);
		if ($ventaId <= 0) {
			throw new Exception('Recuperación CAE: venta_id inválido.');
		}

		$cae = trim((string) ($caeRecuperadoArca['cae'] ?? ''));
		$fechaVto = $this->normalizarFechaVencimientoCae((string) ($caeRecuperadoArca['fechavencimientocae'] ?? ''));
		if ($cae === '' || $fechaVto === '') {
			throw new Exception('Recuperación CAE: faltan cae o fechavencimientocae.');
		}

		$puntoventa = $caePendiente['puntoventa'] ?? null;
		$tipoAnita = (string) ($caePendiente['tipo_anita'] ?? '');
		$letra = (string) ($caePendiente['letra'] ?? 'B');
		$numeroComprobante = (int) ($caePendiente['numero_comprobante'] ?? 0);

		$this->ventaRepository->update([
			'cae' => $cae,
			'fechavencimientocae' => $fechaVto,
		], $ventaId);

		if ($puntoventa !== null && ($puntoventa->modofacturacion ?? '') !== 'M' && ! $deferVencaeAnita && ! $omitirVencaeAnita && $this->replicaVentaAdministrativaEnAnita()) {
			PedidoFacturacionProfiler::etapa('anita_vencae_inicio');
			$vencae = Self::grabaVenCae(
				$tipoAnita,
				$letra,
				$puntoventa->codigo,
				$numeroComprobante,
				$cae,
				date('Ymd', strtotime($fechaVto)),
			);
			PedidoFacturacionProfiler::etapa('anita_vencae_fin');

			if ($vencae === 'Error') {
				throw new Exception('No pudo grabar CAE en Anita (vencae) en recuperación ARCA.');
			}
		}

		if ($deferVencaeAnita && ! $omitirVencaeAnita && $this->replicaVentaAdministrativaEnAnita()) {
			return $this->armarVencaePendienteDesdeCaePendiente($caePendiente);
		}

		return null;
	}

	private function normalizarFechaVencimientoCae(string $raw): string
	{
		$raw = trim($raw);
		if ($raw === '') {
			return '';
		}

		if (preg_match('/^\d{8}$/', $raw)) {
			$dt = \DateTime::createFromFormat('Ymd', $raw);

			return $dt ? $dt->format('Y-m-d') : '';
		}

		if (preg_match('/^\d{4}-\d{2}-\d{2}/', $raw)) {
			return substr($raw, 0, 10);
		}

		return $raw;
	}

	/**
	 * Último número en ARCA. Si el servicio no responde, devuelve un error para el operador.
	 *
	 * @return array{error: string}|int|string
	 */
	private function ultimoNumeroComprobanteArca($nroinscripcion, $codigoTipoTransaccion, $puntoventa, array $opciones = [])
	{
		try {
			return $this->facturaelectronicaService->traeUltimoNumeroComprobante(
				$nroinscripcion,
				$codigoTipoTransaccion,
				$puntoventa,
				$opciones,
			);
		} catch (\Throwable $e) {
			Log::warning('facturacion.arca_sin_respuesta', [
				'msg' => $e->getMessage(),
				'puntoventa' => is_object($puntoventa) ? ($puntoventa->codigo ?? null) : null,
			]);

			return $this->errorFacturacionParaOperador($e, 'No se pudo numerar el comprobante. '.$e->getMessage());
		}
	}

	/**
	 * El aviso al operador no puede tapar el texto de ARCA: el salto a CAEA
	 * clasifica `error_tecnico`. `error` sigue siendo lo que ve la pantalla.
	 *
	 * @return array{error: string, error_tecnico?: string}
	 */
	private function errorFacturacionParaOperador(\Throwable $e, ?string $siNoEsTransporte = null): array
	{
		$tecnico = trim($e->getMessage());
		$aviso = ArcaWsfeEmisionResiliencia::mensajeOperadorSiTransporte($tecnico);
		if ($aviso !== null) {
			return [
				'error' => $aviso,
				'error_tecnico' => $tecnico,
			];
		}

		$original = $siNoEsTransporte ?? $e->getMessage();

		return ['error' => ArcaReceptorDocumentoSupport::mensajeParaOperador($original)];
	}

	/**
	 * @param  array<string, mixed>  $data
	 * @return array{error: string}|null
	 */
	private function errorReceptorDocumentoArcaSiCorresponde($cliente, array $data, string $letra): ?array
	{
		if (strtoupper($letra) === 'E') {
			return null;
		}

		$tipo = (int) ($cliente->tipodocumentos?->codigoexterno ?? 99);
		$nro = (string) ($cliente->numerodocumento ?? '');
		$nombre = trim((string) ($cliente->nombre ?? ''));
		$codigo = trim((string) ($cliente->codigo ?? ''));

		if (! empty($data['arca_receptor']) && is_array($data['arca_receptor'])) {
			$ar = $data['arca_receptor'];
			if (isset($ar['tipodoc'])) {
				$tipo = (int) $ar['tipodoc'];
			}
			if (isset($ar['numerodocumento'])) {
				$nro = (string) $ar['numerodocumento'];
			}
			if (! empty($ar['nombre'])) {
				$nombre = (string) $ar['nombre'];
			}
		}

		$etiqueta = trim($codigo !== '' ? $codigo.' — '.$nombre : $nombre);
		$error = ArcaReceptorDocumentoSupport::errorSiInvalido(
			$tipo,
			$nro,
			$etiqueta !== '' ? $etiqueta : null,
		);

		return $error !== null ? ['error' => $error] : null;
	}

	/**
	 * Tras falla de comunicación al pedir CAE: consulta último comprobante autorizado y, si coincide, recupera CAE.
	 *
	 * @return array{cae:string,fechavencimientocae:string}|null
	 */
	private function recuperarCaeTrasFallaComunicacion($empresa, $codigoTipoTransaccion, $puntoventa, int $numeroComprobante, array $dataCAE, array $opcionesTimeout = []): ?array
	{
		if (! FacturacionCircuitoAfipSupport::esModoEmisionArcaOnline($puntoventa->modofacturacion ?? null)) {
			return null;
		}

		// ARCA ya no contestó el CAE: la verificación espera menos para saltar antes a CAEA.
		$opcionesTimeout = \App\Support\Ventas\ArcaWsfeEmisionResiliencia::opcionesTimeoutVerificacion(
			$opcionesTimeout,
			$puntoventa->webservice ?? null,
		);
		$socketTimeoutPrevio = ini_get('default_socket_timeout');

		try {
			$ultimo = $this->facturaelectronicaService->traeUltimoNumeroComprobante(
				$empresa->nroinscripcion,
				$codigoTipoTransaccion,
				$puntoventa,
				$opcionesTimeout,
			);

			if ($ultimo === -1 || (int) $ultimo < $numeroComprobante) {
				return null;
			}

			$consulta = $this->facturaelectronicaService->consultaCompEnviado(
				$empresa->nroinscripcion,
				$codigoTipoTransaccion,
				$puntoventa,
				$numeroComprobante,
				$opcionesTimeout,
			);
		} catch (\Throwable $e) {
			return null;
		} finally {
			// El cliente SOAP cambia este ini para todo el proceso; no dejar el valor corto.
			ini_set('default_socket_timeout', (string) $socketTimeoutPrevio);
		}

		if (! is_array($consulta) || empty($consulta['cae'])) {
			return null;
		}

		// Otro proceso pudo haber usado el número. WSFEX no informa importe ni receptor: ahí no se puede comparar.
		if (array_key_exists('imp_total', $consulta)) {
			$motivo = \App\Support\Ventas\ArcaCaeRecuperadoSupport::motivoNoCoincide($dataCAE, $consulta);
			if ($motivo !== null) {
				Log::warning('facturacion.arca.cae_verificacion_no_coincide', [
					'numero' => $numeroComprobante,
					'puntoventa' => $puntoventa->codigo ?? null,
					'motivo' => $motivo,
					'total_local' => $dataCAE['total'] ?? null,
					'total_arca' => $consulta['imp_total'] ?? null,
				]);

				return null;
			}
		}

		return [
			'cae' => (string) $consulta['cae'],
			'fechavencimientocae' => (string) ($consulta['fechavencimientocae'] ?? ''),
		];
	}

	private function esErrorNumeroYaAutorizadoArca(string $mensaje): bool
	{
		$m = strtolower($mensaje);

		if (str_contains($m, '10016')
			|| str_contains($m, 'proximo a autorizar')
			|| str_contains($m, 'próximo a autorizar')) {
			return true;
		}

		// MTXCA no usa 10016: el número fuera de secuencia es el 102 y la fecha anterior a la última, el 104.
		// Si el reenvío trae ese rechazo, el número pudo haber quedado autorizado en el intento anterior.
		return preg_match('/\[\s*(?:102|104)\s*\]/', $m) === 1
			|| str_contains($m, 'mayor en 1 al último informado')
			|| str_contains($m, 'mayor en 1 al ultimo informado')
			|| str_contains($m, 'fecha de emisión debe ser mayor o igual')
			|| str_contains($m, 'fecha de emision debe ser mayor o igual');
	}

	/**
	 * Si ARCA ya autorizó este número (p. ej. CAE otorgado y rollback local), reusa el CAE
	 * cuando importe, fecha y receptor coinciden con el comprobante que se está grabando.
	 *
	 * @param  array<string, mixed>  $dataCAE
	 * @return array{cae:string,fechavencimientocae:string}|null
	 */
	private function recuperarCaeSiNumeroYaAutorizado(
		$empresa,
		$codigoTipoTransaccion,
		$puntoventa,
		int $numeroComprobante,
		array $dataCAE,
		array $opcionesTimeout = [],
	): ?array {
		$consulta = $this->facturaelectronicaService->consultaCompEnviado(
			$empresa->nroinscripcion,
			$codigoTipoTransaccion,
			$puntoventa,
			$numeroComprobante,
			$opcionesTimeout,
		);

		if (! is_array($consulta) || empty($consulta['cae'])) {
			return null;
		}

		$motivo = \App\Support\Ventas\ArcaCaeRecuperadoSupport::motivoNoCoincide($dataCAE, $consulta);
		if ($motivo !== null) {
			Log::warning('facturacion.arca.cae_10016_no_coincide', [
				'numero' => $numeroComprobante,
				'puntoventa' => $puntoventa->codigo ?? null,
				'motivo' => $motivo,
				'total_local' => $dataCAE['total'] ?? null,
				'total_arca' => $consulta['imp_total'] ?? null,
			]);

			return null;
		}

		return [
			'cae' => (string) $consulta['cae'],
			'fechavencimientocae' => (string) ($consulta['fechavencimientocae'] ?? ''),
		];
	}

	// Genera un Remito
	private function generaUnRemito($data, $cliente, $pedido, $tipoRemito, $letraRemito, $puntoVentaRemito, $codigoEmpresa)
	{
		PedidoFacturacionProfiler::etapa('remito_previo_inicio');
		$anteriorFlDivide = $this->flDivide;
		$this->flDivide = false;

		// Recalcula la factura
		$calculoFactura = Self::calculaFacturaPorPedido($data);
		PedidoFacturacionProfiler::etapa('remito_previo_calculo_fin');

		$this->flDivide = $anteriorFlDivide;
		$dataFactura = $calculoFactura['datosfactura'];

		$totalComprobante = $calculoFactura['totalcomprobante'];

		if ($totalComprobante == 0.)
			return ['error' => 'Factura en 0'];

		$data['tipotransaccion_stock_id'] = $this->tipotransaccionStockRepository
			->findIdPorAbreviatura(config('facturacion.TIPO_REMITO'));
		$data['lote'] = '';

		$numeroRemito = $this->ventaRepository->traeUltimoNumeroRemito(config('facturacion.TIPO_REMITO'),
						config('facturacion.LETRA_REMITO'), $puntoVentaRemito);
		if ($numeroRemito === 'error') {
			return [
				'error' => FacturacionAnitaGrabacionSupport::mensajeErrorNumeradorRemito(method_exists($this->ventaRepository, 'numeradorAnitaQuedoBloqueado') && $this->ventaRepository->numeradorAnitaQuedoBloqueado()),
			];
		}

		$articulos_id = [];
		$skus = [];
		$numeroitems = [];
		$cantidades = [];
		$piezas = [];
		$cajas = [];
		$precios = [];
		$listaprecios_id = [];
		$incluyeimpuestos = [];
		$monedas_id = [];
		$descuentos = [];

		// Graba items
		$dataArticuloMovimiento = [];
		$totalCaja = $totalKilo = $totalPieza = 0;
		$totalNeto = 0.;
		$numeroItem = 0;

		foreach ($dataFactura as $item)
		{
			$numeroItem++;

			$articulos_id[] = $item['articulo_id'];
			$skus[] = $item['sku'];
			$numeroitems[] = $numeroItem;
			$cantidades[] = $item['cantidad'];
			$piezas[] = $item['pieza'];
			$cajas[] = $item['caja'];

	        // Si el precio tiene iva incluido lo netea
			if ($item['incluyeimpuesto'] == '1')
			{
				$tasa = (float) (Impuesto::find($item['impuesto_id'])->valor ?? 0);
				$precio = $item['preciosindescuento'] / (1 + ($tasa / 100));
			}
			else	
				$precio = $item['preciosindescuento'];

			$precios[] = $precio;
			$listaprecios_id[] = $item['listaprecio_id'];
			$incluyeimpuestos[] = $item['incluyeimpuesto'];
			$monedas_id[] = $item['moneda_id'];
			$descuentos[] = $item['descuento'];

			$totalCaja += $item['caja'];
			$totalPieza += $item['pieza'];
			$totalKilo += $item['cantidad'];

			$totalNeto += ($item['cantidad'] * $item['preciosindescuento']);
		}
		// Carga variables para grabacion de movimiento de stock
		$data['articulos_id'] = $articulos_id;
		$data['skus'] = $skus;
		$data['combinaciones_id'] = null;
		$data['modulos_id'] = null;
		$data['items'] = $numeroitems;
		$data['cantidades'] = $cantidades;
		$data['piezas'] = $piezas;
		$data['cajas'] = $cajas;
		$data['precios'] = $precios;
		$data['listasprecios_id'] = $listaprecios_id;
		$data['incluyeimpuestos'] = $incluyeimpuestos;
		$data['monedas_id'] = $monedas_id;
		$data['descuentos'] = $descuentos;
		$data['loteids'] = null;
		$data['medidas'] = [];
		$data['fecha'] = $data['fechafactura'];
		$data['fechaentrega'] = $data['fechafactura'];
		$empresaIdRemito = (int) Empresa::query()->where('codigo', $codigoEmpresa)->value('id');
		$data['deposito_id'] = TransporteDepositoSupport::depositoId((int) ($pedido->transporte_id ?? 0), $empresaIdRemito);
		$data['loteimportacion_id'] = null;
		$data['codigo'] = $tipoRemito.' '.$letraRemito.' '.$puntoVentaRemito.'-'.$numeroRemito;
		$data['letra'] = $letraRemito;
		$data['puntoventa'] = $puntoVentaRemito;
		$data['numerocomprobante'] = $numeroRemito;
		$data['item'] = 0;
		$data['tipofactura'] = 'PED';
		$data['letrafactura'] = 'X';
		$data['sucursalfactura'] = '1';
		$data['numerofactura'] = $pedido->codigo;
		$data['codigocliente'] = $cliente->codigo;
		$data['codigotransporte'] = $pedido->transportes?->codigo ?? '';
		$data['codigovendedor'] = $pedido->vendedores?->codigo ?? '';
		$data['codigozona'] = $pedido->zonavtas?->codigo ?? '';
		$data['codigoprovincia'] = $cliente->provincias?->codigo ?? '';
		$data['codigosubzona'] = $cliente->subzonavtas->id ?? '0';
		$data['condicionventa_id'] = $cliente->condicionventa_id ?? 0;
		$data['vendedor_id'] = $pedido->vendedor_id;
		$data['lugarentrega'] = $pedido->lugarentrega;
		$data['transporte_id'] = $pedido->transporte_id;
		$data['codigocombinacion'] = '';
		$data['pedido'] = $pedido->codigo;
		$data['partida'] = 0;
		$data['empresa'] = $codigoEmpresa;
		$data['codigoabasto'] = $cliente->abastos->codigo ?? 0;
		$data['totalseguro'] = RemitoValorAseguradoSupport::desdeNeto($totalNeto);
		$data['totalneto'] = $totalNeto;
		$data['totalcaja'] = $totalCaja;
		$data['totalkilo'] = $totalKilo;
		$data['totalpieza'] = $totalPieza;
		$data['subzona'] = $cliente->subzona_id;
		$data['oblea'] = '';
		$data['cantidadmodificada'] = $totalKilo;
		$data['usuarioalta'] = $this->nombreUsuarioAnita();
		$data['omitir_stkmov_anita'] = true;
		$data['omitir_validacion_saldo'] = true;

		PedidoFacturacionProfiler::etapa('remito_previo_anita_inicio');
		$this->movimientoStockService->guardaMovimientoStock($data, 'create');
		PedidoFacturacionProfiler::etapa('remito_previo_anita_fin');

		// Este flujo (reparto 101) crea el REM físico antes de la factura dividida.
		// El número ya quedó reservado en Anita vía traeUltimoNumeroRemito (no re-avanzar).

		// Remito ERP solo (flujo pedido Bierzo / reparto 101). No gastronomía ni estacionamiento.
		$leyendaRemito = trim((string) ($data['leyendafactura'] ?? $data['leyenda'] ?? ''));
		if ($leyendaRemito === '') {
			$leyendaRemito = trim((string) ($pedido->leyenda ?? ''));
		}
		$persistRemito = app(\App\Services\Ventas\RemitoService::class)->persistirDesdeFactura([
			'venta' => (object) [
				'id' => null,
				'fecha' => $data['fechafactura'] ?? date('Y-m-d'),
				'cliente_id' => $cliente->id,
				'condicionventa_id' => $pedido->condicionventa_id,
				'vendedor_id' => $pedido->vendedor_id,
				'transporte_id' => $pedido->transporte_id,
				'cliente_entrega_id' => $pedido->cliente_entrega_id,
				'lugarentrega' => $pedido->lugarentrega,
				'leyenda' => $leyendaRemito !== '' ? $leyendaRemito : ' ',
				'descuento' => $pedido->descuento,
				'moneda_id' => $monedas_id[0] ?? 1,
			],
			'pedido' => $pedido,
			'puntoventa_id' => $this->puntoventaremito_id,
			'numero' => $numeroRemito,
			'items' => $dataFactura,
			'origen' => 'pedido',
			'estadoremito' => 'Pendiente',
			'estado' => 'P',
			'venta_id' => null,
			'pedido_id' => $pedido->id,
			'leyenda' => $leyendaRemito !== '' ? $leyendaRemito : ' ',
			'sin_transaction' => true,
		]);
		if (! empty($persistRemito['error'])) {
			return ['error' => 'Error grabando remito ERP: '.$persistRemito['error']];
		}

		PedidoFacturacionProfiler::etapa('remito_previo_erp_fin');

		return [
			'factura' => $data['codigo'],
			'remito_id' => $persistRemito['id'] ?? null,
			'pedido_id' => (int) ($pedido->id ?? 0),
		];
	}

	/**
	 * Facturación desde remito Bierzo (cantidad = remito_articulo.kilo).
	 * Aislado de gastronomía y estacionamiento.
	 * Facturable: sin venta_id y estadoremito no Facturado/Suspendido/Anulado.
	 */
	public function calculaFacturaPorRemito(array $data)
	{
		$cliente_id = $data['cliente_id'];
		$fechaFactura = $data['fechafactura'];
		$this->descuentoPie = $data['descuentopie'] ?? 0;
		$this->descuentoLinea = $data['descuentolinea'] ?? 0;
		$this->descuentoImportePie = $data['descuentoimportepie'] ?? 0;
		$this->anularDescuentoPieSiVillafranca();
		$this->numeroDespacho = '';

		$cliente = $this->clienteQuery->traeClienteporId($cliente_id);
		if (! $cliente) {
			return ['error' => 'Cliente inexistente'];
		}
		if ($errorDespacho = $this->errorClienteDespachoNoFacturable($data, $cliente_id)) {
			return $errorDespacho;
		}
		if ($cliente->numerodocumento == null) {
			return ['error' => 'No tiene Documento'];
		}

		$letraRemitoDoc = (string) (optional($cliente->condicionivas)->letra ?? 'A');
		if ($errorDoc = $this->errorReceptorDocumentoArcaSiCorresponde($cliente, $data, $letraRemitoDoc)) {
			return $errorDoc;
		}

		$remito = app(\App\Services\Ventas\RemitoService::class)->leeRemito($data['remito_id'] ?? 0);
		if (! $remito) {
			return ['error' => 'Remito inexistente'];
		}

		if (! $this->aceptarLineasRemitoYaFacturadas) {
			$motivo = \App\Support\Ventas\RemitoEstadosSupport::motivoNoFacturable($remito);
			if ($motivo !== null) {
				return ['error' => $motivo];
			}
		}

		if (EntornoEmpresaSupport::esElBierzo() && VillafrancaFacturacionSupport::esReparto101($remito)) {
			$this->flGrabaComprobanteDividido = true;
			if ((float) $this->coeficienteExtraCliente <= 0) {
				$this->coeficienteExtraCliente = VillafrancaFacturacionSupport::coeficienteReparto101();
			}
		}

		$remitoArticuloRepo = app(\App\Repositories\Ventas\Remito_ArticuloRepositoryInterface::class);
		$remito_articulo_ids = $data['remito_articulo_ids'] ?? [];
		if ($remito_articulo_ids === []) {
			$remito_articulo_ids = $remitoArticuloRepo->findPorRemitoId($remito->id)->pluck('id')->all();
		}

		$articulosRemitoAFacturar = [];
		foreach ($remito_articulo_ids as $remitoArticuloIdSuspension) {
			$lineaSuspension = $remitoArticuloRepo->find($remitoArticuloIdSuspension);
			if (! $lineaSuspension || (int) $lineaSuspension->remito_id !== (int) $remito->id) {
				continue;
			}
			if (! $this->aceptarLineasRemitoYaFacturadas
				&& ! \App\Support\Ventas\RemitoEstadosSupport::lineaPendienteDeFacturar($lineaSuspension)) {
				continue;
			}
			$articulosRemitoAFacturar[] = (int) $lineaSuspension->articulo_id;
		}
		if ($errorSuspendido = ClienteArticuloSuspendidoSupport::validarLineas(
			(int) $cliente_id,
			$articulosRemitoAFacturar
		)) {
			return $errorSuspendido;
		}

		$dataFactura = [];
		$totKilo = 0;

		foreach ($remito_articulo_ids as $remito_articulo_id) {
			$linea = $remitoArticuloRepo->find($remito_articulo_id);
			if (! $linea || (int) $linea->remito_id !== (int) $remito->id) {
				continue;
			}
			if (! $this->aceptarLineasRemitoYaFacturadas
				&& ! \App\Support\Ventas\RemitoEstadosSupport::lineaPendienteDeFacturar($linea)) {
				continue;
			}

			$articulo = $this->articuloQuery->traeArticuloPorId($linea->articulo_id);
			if (! $articulo) {
				return ['error' => 'Artículo inexistente en remito'];
			}
			if ((float) $linea->kilo == 0.0) {
				return ['error' => 'Artículo '.$articulo->sku.' sin kilos'];
			}

			$this->descuentoLinea = 0.;
			if ($linea->descuentoventa_id > 0) {
				$descuentoventa = $this->descuentoventaRepository->find($linea->descuentoventa_id);
				if ($descuentoventa) {
					$this->descuentoLinea = $descuentoventa->porcentajedescuento;
				}
			}

			$precioUnitario = (float) $linea->precio;
			$kilo = (float) $linea->kilo;
			$pieza = (float) $linea->pieza;
			$caja = (float) $linea->caja;
			if (EntornoEmpresaSupport::esElBierzo() && $this->flDivide) {
				$partidaDivision = ElBierzoDivisionFacturaSupport::partirLinea(
					$kilo,
					$pieza,
					$caja,
					$precioUnitario,
					(string) ($articulo->divide ?? ''),
					(float) $this->coeficienteCliente,
					(float) $this->coeficienteExtraCliente,
					(bool) $this->flGrabaComprobanteDividido
				);
				if ($partidaDivision['omitir']) {
					continue;
				}
				$kilo = $partidaDivision['cantidad'];
				$pieza = $partidaDivision['pieza'];
				$caja = $partidaDivision['caja'];
				$precioUnitario = $partidaDivision['precio'];
			} elseif (EntornoEmpresaSupport::esElBierzo()
				&& VillafrancaFacturacionSupport::esReparto101($remito)
				&& (float) $this->coeficienteExtraCliente > 0) {
				$precioUnitario = $linea->precio * $this->coeficienteExtraCliente;
			}

			if ($this->descuentoLinea != 0) {
				$precioConDescuento = round($precioUnitario * (1. - ($this->descuentoLinea / 100.)), 2);
			} else {
				$precioConDescuento = $precioUnitario;
			}

			$kiloDescuento = $kilo;
			if (config('app.empresa') == 'EL BIERZO' && $this->descuentoLinea != 0) {
				$kiloDescuento = round($kilo * (1. - ($this->descuentoLinea / 100.)), 1);
			}

			$codigoCategoria = '';
			$categoria = Categoria::find($articulo->categoria_id);
			if ($categoria) {
				$codigoCategoria = $categoria->codigo;
			}

			$dataFactura[] = [
				'cantidad' => $kilo,
				'kilodescuento' => $kiloDescuento,
				'pieza' => $pieza,
				'caja' => $caja,
				'preciosindescuento' => $precioUnitario,
				'precio' => $precioConDescuento,
				'descuento' => $this->descuentoLinea,
				'descuentointegrado' => '',
				'descuentofinal' => $this->descuentoPie,
				'descuentointegradofinal' => '',
				'incluyeimpuesto' => $linea->incluyeimpuesto,
				'impuesto_id' => $articulo->impuesto_id,
				'articulo_id' => $articulo->id,
				'sku' => $articulo->sku,
				'descripcion' => $articulo->descripcion,
				'codigounidadmedida' => $articulo->unidadesdemedidas->codigo ?? 1,
				'categoria' => $codigoCategoria,
				'moneda_id' => $linea->moneda_id,
				'listaprecio_id' => $linea->listaprecio_id,
				'despacho' => $this->numeroDespacho,
				'loteimportacion_id' => null,
				'pedido_articulo_id' => $linea->pedido_articulo_id,
				'remito_articulo_id' => $linea->id,
				'cuentacontable_id' => $articulo->cuentacontableventa_id,
			];
			$totKilo += $kilo;
		}

		$provinciaPercepcion = $this->provinciaPercepcionDesdePedido($cliente, $remito);
		$datosCliente = [
			'condicioniva_id' => $cliente->condicioniva_id,
			'numerodocumento' => $cliente->numerodocumento,
			'retieneiva' => $cliente->retieneiva,
			'condicioniibb_id' => $cliente->condicioniibb_id,
			'provincia' => $provinciaPercepcion,
			'descuentoimportepie' => $this->descuentoImportePie,
			'id' => $cliente->id,
			'abasto_id' => $cliente->abasto_id,
			'porcentajelogistica' => $cliente->porcentajelogistica,
			'tasa_impuesto_division' => (float) ($this->tasaImpuesto ?? 0),
			'empresa_id' => $data['empresa_id'] ?? $remito->empresa_id ?? null,
		];
		// SIRCIP: circuito de facturación de remitos.
		$datosCliente = array_merge($datosCliente, $this->datosSircipCircuito($data, (int) ($remito->empresa_id ?? 0)));

		$conceptosTotales = $this->impuestoService->calculaImpuestoVenta(
			$dataFactura,
			$datosCliente,
			$fechaFactura,
			(bool) $this->flGrabaComprobanteDividido
		);
		$totalComprobante = $this->impuestoService->buscaValor($conceptosTotales, 'concepto', 'Total', 'importe');

		if ($dataFactura === []) {
			return [
				'error' => 'No hay ítems pendientes para facturar del remito.',
				'division_sin_lineas' => EntornoEmpresaSupport::esElBierzo() && (bool) $this->flDivide,
			];
		}
		if ($totalComprobante == 0.) {
			return ['error' => 'El total del comprobante es 0. Revise precios del remito.'];
		}

		$letraRemito = (string) (optional($cliente->condicionivas)->letra ?? 'A');

		return $this->conSugerenciaTipoPreview(
			[
				'datosfactura' => $dataFactura,
				'datoscliente' => $datosCliente,
				'totalcomprobante' => $totalComprobante,
				'conceptostotales' => $conceptosTotales,
			],
			$cliente,
			(float) $totalComprobante,
			$letraRemito
		);
	}

	/**
	 * Emite factura desde cualquier remito Bierzo sin factura asociada
	 * (manual, F5, desde pedido). Usa el número de remito ya grabado.
	 * No gastronomía / estacionamiento.
	 */
	public function generaFacturaPorRemito(array $data)
	{
		$profiler = PedidoFacturacionProfiler::iniciarSiConfigurado([
			'remito_id' => (int) ($data['remito_id'] ?? 0),
			'pedido_id' => (int) ($data['pedido_id'] ?? 0),
			'puntoventa_id' => (int) ($data['puntoventa_id'] ?? 0),
			'puntoventaremito_id' => (int) ($data['puntoventaremito_id'] ?? 0),
			'tipotransaccion_id' => (int) ($data['tipotransaccion_id'] ?? 0),
			'cliente_id' => (int) ($data['cliente_id'] ?? 0),
		]);

		try {
			return $this->generaFacturaPorRemitoInterno($data);
		} finally {
			PedidoFacturacionProfiler::finalizar($profiler);
		}
	}

	/**
	 * @param  array<string, mixed>  $data
	 * @return array<int|string, mixed>
	 */
	private function generaFacturaPorRemitoInterno(array $data)
	{
		UsuarioPreferenciaFacturacionSupport::guardar($data);

		$remito = app(\App\Services\Ventas\RemitoService::class)->leeRemito($data['remito_id'] ?? 0);
		if (! $remito) {
			return ['error' => 'Remito inexistente'];
		}

		$motivo = \App\Support\Ventas\RemitoEstadosSupport::motivoNoFacturable($remito);
		if ($motivo !== null) {
			return ['error' => $motivo];
		}

		$cliente_id = $data['cliente_id'] ?? $remito->cliente_id;
		$cliente = $this->clienteQuery->traeClienteporId($cliente_id);
		if (! $cliente) {
			return ['error' => 'Cliente inexistente'];
		}
		if ($errorPolitica = $this->errorPoliticaComercialFactura($cliente, $data)) {
			return $errorPolitica;
		}
		if ($errorDespacho = $this->errorClienteDespachoNoFacturable($data, $cliente_id)) {
			return $errorDespacho;
		}

		$errorEntrega = $this->resolverLugarEntregaPedido($cliente, $remito, $data, true);
		if ($errorEntrega) {
			return $errorEntrega;
		}

		$this->coeficienteCliente = 0;
		$this->coeficienteExtraCliente = 0;
		$this->flCalculaDesdeGeneracionFactura = true;
		$this->flDivide = false;
		$this->flGrabaComprobanteDividido = false;
		$this->usaNumeradorVillafrancaPropio = false;
		$this->numeroReservadoVillafrancaReparto101 = 0;
		$this->ventaOrigenIdDivision = 0;
		$this->puntoVentaDivision_id = 0;
		$this->facturandoDesdeRemitoId = (int) $remito->id;
		$this->numeroremitoFijoDesdeRemito = (int) $remito->numero;
		$this->aceptarLineasRemitoYaFacturadas = false;

		$data['cliente_id'] = $cliente_id;
		$data['remito_id'] = $remito->id;
		$data['pedido_id'] = $remito->pedido_id ?: 0;
		// Remito por lo real / importado de Anita: no hay pesada de pedido.
		$data['pedido_articulo_ids'] = is_array($data['pedido_articulo_ids'] ?? null)
			? $data['pedido_articulo_ids']
			: [];
		if (empty($data['puntoventaremito_id']) && $remito->puntoventa_id) {
			$data['puntoventaremito_id'] = $remito->puntoventa_id;
		}
		$this->puntoventaremito_id = (int) ($data['puntoventaremito_id'] ?? $remito->puntoventa_id ?? 0);

		$tipoRemito = $this->tipotransaccionRepository->find($data['tipotransaccion_id'] ?? 0);
		$codigoDocRemito = (string) ($remito->codigo ?? '');
		if ($codigoDocRemito === '' && ! empty($remito->pedido_id)) {
			$codigoDocRemito = (string) ($remito->pedidos->codigo ?? $remito->pedido->codigo ?? '');
		}
		if ($errorCircuito = $this->errorCircuitoAfipFacturacion($data, $cliente, $tipoRemito, $codigoDocRemito)) {
			$this->cerrarFacturacionDesdeRemito();

			return $errorCircuito;
		}

		$planRemito = EntornoEmpresaSupport::esElBierzo()
			? ElBierzoDivisionFacturaSupport::plan(
				$cliente,
				(string) ($remito->transportes?->tipoexpreso ?? ''),
				(string) ($tipoRemito->codigo ?? '')
			)
			: null;

		$emitir = function () use ($data, $cliente, $remito, $planRemito) {
			try {
				return $this->emitirFacturasDeRemito($data, $cliente, $remito, $planRemito);
			} finally {
				$this->cerrarFacturacionDesdeRemito();
			}
		};

		$pedidoId = (int) ($remito->pedido_id ?: 0);
		if ($pedidoId > 0) {
			return $this->anexarUrlImpresionSesion(
				PedidoFacturacionExclusivaSupport::ejecutar($pedidoId, $emitir)
			);
		}

		return $this->anexarUrlImpresionSesion($emitir());
	}

	/**
	 * Divide el remito solo en El Bierzo. El plan nulo deja una sola factura.
	 *
	 * @param  array<string, mixed>  $data
	 * @param  array{reparto101: bool, porcentaje: float, extra: float, tasa: float}|null  $plan
	 * @return array<int|string, mixed>
	 */
	private function emitirFacturasDeRemito(array $data, $cliente, $remito, ?array $plan): array
	{
		$emitirUna = function (array $dataEmitir) use ($cliente, $remito) {
			return PedidoFacturaAnitaDeferSupport::tomarYProgramar(
				$this->generaUnaFacturaPorPedido($dataEmitir, $cliente, $remito),
				'remito',
			);
		};

		if ($plan === null || ! EntornoEmpresaSupport::esElBierzo()) {
			return [$emitirUna($data)];
		}

		if ($plan['porcentaje'] < 100) {
			$this->aplicarPlanDivision($plan, false);
			$this->puntoVentaDivision_id = 0;
			$ret1 = $emitirUna($data);
			if ($this->resultadoFacturaPedidoConError($ret1)) {
				return [$ret1];
			}

			$this->ventaOrigenIdDivision = (int) ($ret1['venta_id'] ?? 0);
			$this->aplicarPlanDivision($plan, true);
			$this->puntoVentaDivision_id = (int) config('facturacion.PUNTOVENTA_DIVISION_ID');
			$dataVilla = $data;
			$dataVilla['puntoventa_id'] = $this->puntoVentaDivision_id;
			$this->aceptarLineasRemitoYaFacturadas = true;
			$ret2 = $emitirUna($dataVilla);
			if (! empty($ret2['division_sin_lineas'])) {
				return [$ret1];
			}

			return [$ret1, $this->ocultarComprobanteDivididoEnMensaje($ret2)];
		}

		$this->aplicarPlanDivision($plan, true);
		if ($plan['reparto101']) {
			$pv = VillafrancaFacturacionSupport::idPuntoVentaReparto101();
			if ($pv <= 0) {
				return [[
					'error' => 'Error punto de venta Villafranca',
					'mensaje' => 'No está configurado el punto de venta Villafranca sucursal 1 para el reparto 101.',
				]];
			}
		} else {
			$pv = (int) config('facturacion.PUNTOVENTA_DIVISION_ID');
		}
		$this->puntoVentaDivision_id = $pv;
		$data['puntoventa_id'] = $pv;

		return [$emitirUna($data)];
	}

	/**
	 * Mostrador de El Bierzo: mismas dos patas que el pedido. Fuera de El Bierzo no se llama.
	 *
	 * @param  array<string, mixed>  $data
	 * @return array{reparto101: bool, porcentaje: float, extra: float, tasa: float}|null
	 */
	private function planDivisionMostrador(array $data): ?array
	{
		if (! EntornoEmpresaSupport::esElBierzo() || $this->esEmisionPos($data)) {
			return null;
		}
		if ((int) ($data['venta_id'] ?? 0) > 0) {
			return null;
		}

		$cliente = $this->clienteQuery->traeClienteporId($data['cliente_id'] ?? 0);
		$tipo = null;
		try {
			$tipo = $this->tipotransaccionRepository->find($data['tipotransaccion_id'] ?? 0);
		} catch (\Throwable $e) {
			$tipo = null;
		}
		if (! $cliente || ! $tipo) {
			return null;
		}

		$transporteId = TransporteDepositoSupport::transporteIdDesdeFactura($data, $cliente);
		if ($transporteId <= 0) {
			return null;
		}

		try {
			$transporte = $this->transporteRepository->find($transporteId);
		} catch (\Throwable $e) {
			return null;
		}

		return ElBierzoDivisionFacturaSupport::plan(
			$cliente,
			(string) ($transporte->tipoexpreso ?? ''),
			(string) ($tipo->codigo ?? '')
		);
	}

	/**
	 * @param  array<string, mixed>  $data
	 * @param  array{reparto101: bool, porcentaje: float, extra: float, tasa: float}  $plan
	 * @return array<string, mixed>
	 */
	private function emitirMostradorConDivision(array $data, array $plan): array
	{
		if (! EntornoEmpresaSupport::esElBierzo()) {
			$data['_division_bierzo_en_curso'] = 1;

			return $this->generaComprobanteGeneral($data);
		}

		$this->flDivide = true;
		$this->coeficienteCliente = (float) $plan['porcentaje'];
		$this->coeficienteExtraCliente = (float) $plan['extra'];
		$this->tasaImpuesto = (float) $plan['tasa'];
		$this->usaNumeradorVillafrancaPropio = (bool) $plan['reparto101'];
		$this->numeroComprobanteDivision = 0;
		$this->numeroReservadoVillafrancaReparto101 = 0;
		$this->ventaOrigenIdDivision = 0;
		$this->puntoVentaDivision_id = 0;

		try {
			if ($plan['porcentaje'] < 100) {
				$this->flGrabaComprobanteDividido = false;
				$dataBierzo = $data;
				$dataBierzo['_division_bierzo_en_curso'] = 1;
				$ret1 = $this->generaComprobanteGeneral($dataBierzo);
				if ($this->resultadoFacturaPedidoConError($ret1)) {
					return $ret1;
				}

				$this->ventaOrigenIdDivision = (int) ($ret1['venta_id'] ?? 0);
				$this->flGrabaComprobanteDividido = true;
				$this->puntoVentaDivision_id = (int) config('facturacion.PUNTOVENTA_DIVISION_ID');
				$dataVilla = $data;
				$dataVilla['_division_bierzo_en_curso'] = 1;
				$dataVilla['puntoventa_id'] = $this->puntoVentaDivision_id;
				$ret2 = $this->generaComprobanteGeneral($dataVilla);
				if (! empty($ret2['division_sin_lineas'])) {
					return $ret1;
				}
				if ($this->resultadoFacturaPedidoConError($ret2)) {
					return $ret2;
				}

				return $ret1;
			}

			$this->flGrabaComprobanteDividido = true;
			if ($plan['reparto101']) {
				$pv = VillafrancaFacturacionSupport::idPuntoVentaReparto101();
				if ($pv <= 0) {
					return [
						'error' => 'No está configurado el punto de venta Villafranca sucursal 1 para el reparto 101.',
					];
				}
			} else {
				$pv = (int) config('facturacion.PUNTOVENTA_DIVISION_ID');
			}
			$this->puntoVentaDivision_id = $pv;
			$dataVilla = $data;
			$dataVilla['_division_bierzo_en_curso'] = 1;
			$dataVilla['puntoventa_id'] = $pv;

			return $this->generaComprobanteGeneral($dataVilla);
		} finally {
			$this->flDivide = false;
			$this->flGrabaComprobanteDividido = false;
			$this->usaNumeradorVillafrancaPropio = false;
			$this->ventaOrigenIdDivision = 0;
		}
	}

	/**
	 * Mostrador El Bierzo: una pata de la división (Bierzo o Villafranca) de una factura cuya
	 * pata Bierzo ya existe. Bierzo solo se calcula (control); Villafranca toma el número de
	 * la factura origen. $soloCalcular = true no graba nada.
	 *
	 * @param  array<string, mixed>  $data  payload de mostrador reconstruido de la factura origen
	 * @return array<string, mixed>
	 */
	public function pataDivisionMostradorDesdeFactura(Venta $origen, array $data, bool $villafranca, bool $soloCalcular): array
	{
		if (! EntornoEmpresaSupport::esElBierzo()) {
			return ['error' => 'Solo El Bierzo.'];
		}
		if (! $villafranca && ! $soloCalcular) {
			return ['error' => 'La pata Bierzo ya está emitida: solo se calcula como control.'];
		}

		$plan = $this->planDivisionMostrador($data);
		if ($plan === null) {
			return ['error' => 'Según cliente, reparto y tipo, esta factura no divide.'];
		}
		if ($plan['reparto101'] || (float) $plan['porcentaje'] >= 100) {
			return ['error' => 'Solo se completa la división parcial (no 100 % Villafranca ni reparto 101).'];
		}

		// venta_emision guarda la parte Bierzo: se vuelve a la cantidad cargada en pantalla.
		$divides = Articulo::query()
			->whereIn('id', array_filter(array_map('intval', $data['articulo_ids'] ?? [])))
			->pluck('divide', 'id');
		foreach (array_keys($data['articulo_ids'] ?? []) as $off) {
			$coefLinea = ElBierzoDivisionFacturaSupport::coeficienteLinea(
				isset($divides[(int) $data['articulo_ids'][$off]]) ? (string) $divides[(int) $data['articulo_ids'][$off]] : null,
				(float) $plan['porcentaje']
			);
			$parteBierzo = (100. - $coefLinea) / 100.;
			foreach (['cantidades', 'piezas', 'cajas'] as $clave) {
				if (isset($data[$clave][$off]) && $parteBierzo > 0) {
					$data[$clave][$off] = round((float) $data[$clave][$off] / $parteBierzo, 4);
				}
			}
		}

		$this->flDivide = true;
		$this->coeficienteCliente = (float) $plan['porcentaje'];
		$this->coeficienteExtraCliente = (float) $plan['extra'];
		$this->tasaImpuesto = (float) $plan['tasa'];
		$this->usaNumeradorVillafrancaPropio = false;
		$this->numeroReservadoVillafrancaReparto101 = 0;
		$this->numeroComprobanteDivision = $villafranca ? (int) $origen->numerocomprobante : 0;
		$this->ventaOrigenIdDivision = $villafranca ? (int) $origen->id : 0;
		$this->flGrabaComprobanteDividido = $villafranca;
		$this->puntoVentaDivision_id = $villafranca ? (int) config('facturacion.PUNTOVENTA_DIVISION_ID') : 0;

		$data['_division_bierzo_en_curso'] = 1;
		if ($villafranca) {
			$data['puntoventa_id'] = $this->puntoVentaDivision_id;
		}

		try {
			$resultado = $soloCalcular
				? $this->calculaFacturaGeneral($data)
				: $this->generaComprobanteGeneral($data);

			return is_array($resultado) ? $resultado + ['plan' => $plan] : ['error' => 'Respuesta inesperada', 'resultado' => $resultado];
		} finally {
			$this->flDivide = false;
			$this->flGrabaComprobanteDividido = false;
			$this->usaNumeradorVillafrancaPropio = false;
			$this->ventaOrigenIdDivision = 0;
			$this->numeroComprobanteDivision = 0;
			$this->puntoVentaDivision_id = 0;
			$this->coeficienteCliente = 0;
			$this->coeficienteExtraCliente = 0;
		}
	}

	/**
	 * Reparto 101: emite la FAC Villafranca de un pedido cuyo REM Bierzo ya quedó grabado y
	 * cuyo número ya se reservó en Anita (pendmae del REM lo referencia). Repite solo la
	 * segunda pata de emitirFacturasDePedido, sin reservar otro número ni generar otro REM.
	 * $soloCalcular = true no graba nada.
	 *
	 * @param  array<string, mixed>  $data  mismo payload que facturar por pedido
	 * @return array<int|string, mixed>
	 */
	public function facturaVillafrancaReparto101ConNumeroReservado(array $data, int $numeroReservado, bool $soloCalcular): array
	{
		if (! EntornoEmpresaSupport::esElBierzo()) {
			return ['error' => 'Solo El Bierzo.'];
		}
		if ($numeroReservado <= 0) {
			return ['error' => 'Falta el número de FAC Villafranca reservado.'];
		}

		$cliente = $this->clienteQuery->traeClienteporId($data['cliente_id'] ?? 0);
		if (! $cliente) {
			return ['error' => 'Cliente inexistente'];
		}
		$tipotransaccion = $this->tipotransaccionRepository->find($data['tipotransaccion_id'] ?? 0);
		if (! $tipotransaccion) {
			return ['error' => 'Tipo de transacción inexistente'];
		}
		$pedidoQuery = $this->pedidoQuery->leePedidoporId($data['pedido_id'] ?? 0);
		if (! $pedidoQuery) {
			return ['error' => 'Pedido inexistente'];
		}
		$pedido = $pedidoQuery[0];
		if (PedidoEstadoErpSupport::esTransferido($pedido->estado ?? null, $pedido->estadopedido ?? null)) {
			return ['error' => 'El pedido ya fue transferido al despacho.'];
		}

		$plan = ElBierzoDivisionFacturaSupport::plan(
			$cliente,
			(string) ($pedido->transportes?->tipoexpreso ?? ''),
			(string) ($tipotransaccion->codigo ?? '')
		);
		if ($plan === null || ! $plan['reparto101']) {
			return ['error' => 'El pedido no es reparto 101.'];
		}
		$pv101 = VillafrancaFacturacionSupport::idPuntoVentaReparto101();
		if ($pv101 <= 0) {
			return ['error' => 'No está configurado el punto de venta Villafranca sucursal 1 para el reparto 101.'];
		}

		if ($errorPolitica = $this->errorPoliticaComercialFactura($cliente, $data)) {
			return $errorPolitica;
		}
		if ($errorEntrega = $this->resolverLugarEntregaPedido($cliente, $pedido, $data, ! $soloCalcular)) {
			return $errorEntrega;
		}

		$this->flCalculaDesdeGeneracionFactura = true;
		$this->flDivide = true;
		$this->flGrabaComprobanteDividido = true;
		$this->usaNumeradorVillafrancaPropio = true;
		$this->coeficienteExtraCliente = (float) $plan['extra'];
		$this->coeficienteCliente = (float) $plan['porcentaje'];
		$this->tasaImpuesto = (float) $plan['tasa'];
		$this->numeroReservadoVillafrancaReparto101 = $numeroReservado;
		$this->ventaOrigenIdDivision = 0;
		$this->puntoVentaDivision_id = $pv101;
		$data['puntoventa_id'] = $pv101;

		try {
			if ($soloCalcular) {
				$resultado = $this->calculaFacturaPorPedido($data);

				return is_array($resultado) ? $resultado + ['plan' => $plan] : ['error' => 'Respuesta inesperada'];
			}

			return PedidoFacturacionExclusivaSupport::ejecutar((int) $pedido->id, function () use ($data, $cliente, $pedido) {
				return [PedidoFacturaAnitaDeferSupport::tomarYProgramar(
					$this->generaUnaFacturaPorPedido($data, $cliente, $pedido)
				)];
			});
		} finally {
			$this->flDivide = false;
			$this->flGrabaComprobanteDividido = false;
			$this->usaNumeradorVillafrancaPropio = false;
			$this->numeroReservadoVillafrancaReparto101 = 0;
			$this->puntoVentaDivision_id = 0;
			$this->coeficienteCliente = 0;
			$this->coeficienteExtraCliente = 0;
		}
	}

	/**
	 * @param  array{reparto101: bool, porcentaje: float, extra: float, tasa: float}  $plan
	 */
	private function aplicarPlanDivision(array $plan, bool $ladoVillafranca): void
	{
		$this->flDivide = true;
		$this->flGrabaComprobanteDividido = $ladoVillafranca;
		$this->coeficienteCliente = (float) $plan['porcentaje'];
		$this->coeficienteExtraCliente = (float) $plan['extra'];
		$this->tasaImpuesto = (float) $plan['tasa'];
		$this->usaNumeradorVillafrancaPropio = (bool) $plan['reparto101'];
	}

	private function cerrarFacturacionDesdeRemito(): void
	{
		$this->facturandoDesdeRemitoId = null;
		$this->numeroremitoFijoDesdeRemito = null;
		$this->aceptarLineasRemitoYaFacturadas = false;
	}

	/**
	 * Bultos a Anita (El Bierzo: comprob.comp_cond_vta).
	 * En réplica diferida $this->cantidadBulto está vacío: manda venta.cantidadbulto.
	 *
	 * @param  array<string, mixed>  $venta
	 */
	private function cantidadBultoParaAnita(array $venta): int
	{
		if (array_key_exists('cantidadbulto', $venta) && $venta['cantidadbulto'] !== null && $venta['cantidadbulto'] !== '') {
			return $this->normalizarCantidadBulto($venta['cantidadbulto']);
		}

		return $this->normalizarCantidadBulto($this->cantidadBulto ?? 0);
	}

	protected function normalizarCantidadBulto(mixed $valor): int
	{
		if ($valor === null || $valor === '') {
			return 0;
		}

		return max(0, (int) $valor);
	}
}


