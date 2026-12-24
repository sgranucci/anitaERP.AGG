<?php
namespace App\Services\Configuracion;

use App\Models\Stock\Articulo;
use App\Models\Stock\Formula_Articulo;
use App\Models\Stock\Listaprecio;
use App\Models\Stock\Precio;
use App\Models\Stock\Tipoarticulo;
use App\Models\Configuracion\Impuesto;
use App\Services\Configuracion\IIBBService;
use App\Repositories\Configuracion\CondicionivaRepositoryInterface;
use App\Repositories\Ventas\Cliente_Cm05RepositoryInterface;
use App\Repositories\Ventas\AbastoRepositoryInterface;
use App\Services\Ventas\FacturacionService;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Configuracion\ExclusionPercepcionIvaSupport;
use App\Support\Configuracion\ParametroSistemaSupport;
use App\Support\Configuracion\PercepcionIvaSujetoSupport;
use App\Support\Configuracion\PercepcionNoCategorizadoSupport;
use App\Support\Configuracion\RegimenPercepcionSupport;
use App\Support\Configuracion\Sircip\SircipConceptoSupport;
use App\Support\Ventas\ClienteExclusionPercepcionSupport;
use App\Support\Ventas\AnitaComprobDescuentoSupport;
use App\Support\Ventas\AnitaVengravCodigoTasaSupport;
use App\Support\Ventas\ElBierzoFacturaBPercepcionCabaSupport;
use App\Support\Ventas\FacturaLineaPrecioImpresionSupport;
use App\Support\Ventas\ComprobanteAjustePercepcionSupport;
use App\Support\Ventas\NotaCreditoPercepcionIibbSupport;
use App\Support\Ventas\NotaDebitoReversionNotaCreditoSupport;
use App\Support\Ventas\AbastoBierzoSupport;
use App\Support\Ventas\LogisticaBierzoSupport;
use App\Support\Ventas\VentaImporteDosDecimalesSupport;
use App\Support\Stock\FormulaArticuloFactorCosto;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Carbon\Carbon;
use App;
use Auth;

class ImpuestoService extends FacturacionService
{
	protected $IIBBService;
	protected $condicionivaRepository;
	protected $cliente_cm05Repository;
	protected $abastoRepository;

	/** Cache local del id del tipoarticulo configurado para disparar impuesto interno (p. ej. CIGARRILLO). */
	private ?int $tipoarticuloImpuestoInternoIdCache = null;
	private bool $tipoarticuloImpuestoInternoIdResolved = false;

	/** Cache local de listaprecio_id por empresa (clave = empresa_id, valor = listaprecio_id o null). */
	private array $listaprecioImpuestoInternoPorEmpresa = [];

	/** Registros SIRCIP del último cálculo (viajan en el renglón «Total» hasta que se graba el comprobante). */
	private array $sircipRegistros = [];

	/** Cache local de coeficientes por (articulo_id, listaprecio_id, fecha). */
	private array $coeficienteImpuestoInternoCache = [];

	/** IVA 21 % del maestro, para renglones sin impuesto cargado. */
	private ?Impuesto $impuestoIva21PorDefecto = null;

	private bool $impuestoIva21PorDefectoResuelto = false;

	/** Exento (alícuota 0) para clientes que no llevan IVA. */
	private ?Impuesto $impuestoExentoCache = null;

	private bool $impuestoExentoResuelto = false;

	/** Cache local de fórmulas resueltas (id => Formula_Articulo con hijos). */
	private array $formulaImpuestoInternoCache = [];

    public function __construct(
								IIBBService $IIBBservice,
								Cliente_Cm05RepositoryInterface $cliente_cm05repository,
								CondicionivaRepositoryInterface $condicionivarepository,
								AbastoRepositoryInterface $abastorepository
								)
    {
        $this->IIBBService = $IIBBservice;
		$this->cliente_cm05Repository = $cliente_cm05repository;
		$this->condicionivaRepository = $condicionivarepository;
		$this->abastoRepository = $abastorepository;
    }

	public function calculaImpuestoVenta(&$dataItem, $dataCliente, $fechaFactura = null, $flGrabaComprobanteDividido = null)
	{
		$dataItem = $this->normalizaItemsCalculoImpuesto($dataItem);
		$this->sircipRegistros = [];
		// Neto de bienes de uso / insumos de fórmula: no integra la base SIRCIP.
		$netoSinSircip = 0.;
		$netoSinSircipExento = 0.;
		$sircipCircuito = ! empty($dataCliente['sircip_circuito']);

		if ($fechaFactura === null || $fechaFactura === '') {
			$fechaFactura = Carbon::now()->format('Y-m-d');
		}

		// Inicializa variables
		$totalFinal = 0.;
		$descuentoItem = 0.;
		$descuentoFinal = 0.;
		/** @var array<string, float> tasa IVA => dto cabecera sobre neto (a-comprob tot_dto) */
		$descuentoCabeceraPorTasa = [];
		$totalBruto = 0.;
		$numerodocumento = "";
		$condicioniibb_id = "";
		$provincia = 0;
		$totalNeto = 0.;

		if (!isset($flGrabaComprobanteDividido))
			$flGrabaComprobanteDividido = false;

		// Tasa del coeficiente de división (Villafranca). Vive en FacturacionService;
		// hay que recibirla: ImpuestoService es otra instancia IoC.
		if (array_key_exists('tasa_impuesto_division', $dataCliente)) {
			$this->tasaImpuesto = (float) $dataCliente['tasa_impuesto_division'];
		}

		$omitirPercepciones = ! empty($dataCliente['omitir_percepciones']);
		$ajustePercepcion = ComprobanteAjustePercepcionSupport::activa($dataCliente);
		$aplicarPercNoCategorizado = ! NotaDebitoReversionNotaCreditoSupport::activa($dataCliente)
			&& ! $ajustePercepcion
			&& (! $omitirPercepciones
			|| ! empty($dataCliente['aplicar_percepcion_no_categorizado']));

		// Asigna datos cliente
		$nroInscripcion = $dataCliente['numerodocumento'];
		$retieneIva = $dataCliente['retieneiva'];
		$condicioniibb_id = $dataCliente['condicioniibb_id'];
		$provincia = $dataCliente['provincia'];
		$cliente_id = $dataCliente['id'] ?? null;
		$porcDescuento = 0;

		if (isset($dataCliente['descuentoimportepie']))
			$descuentoImportePie = $dataCliente['descuentoimportepie'];
		else
			$descuentoImportePie = 0;

		// Lee condicion de iva del cliente
		$condicioniva = $this->condicionivaRepository->find($dataCliente['condicioniva_id']);

		$flConIva = true;
		if ($condicioniva)
		{
			if ($condicioniva->coniva == 'N')
				$flConIva = false;
		}

		// Abasto / logística: solo El Bierzo (Anita a-comprob). AGG y resto no entran.
		$tasaAbasto = 0;
		$porcentajeLogistica = 0;
		if (EntornoEmpresaSupport::esElBierzo()) {
			if (isset($dataCliente['abasto_id'])) {
				$abasto = $this->abastoRepository->findPorId($dataCliente['abasto_id']);
				if ($abasto) {
					$tasaAbasto = $abasto->tasa;
				}
			}
			if (isset($dataCliente['porcentajelogistica'])) {
				$porcentajeLogistica = $dataCliente['porcentajelogistica'];
			}
		}

		// Lee el CM05 del cliente
		$cm05 = $this->cliente_cm05Repository->findPorClienteId($cliente_id);

		// Calcula netos por tasa
		$netos = [];
		$netosPiva = [];
		$netosIibb = [];
		$hayItemSinPiva = false;
		$hayItemSinIibb = false;
		$subtotales = [];
		$porcentajeDescuentoImportePie = 0;
		$totalImpuestoInterno = 0.; // Acumula impuesto interno por renglón.

		// Bruto con IVA incluido acumulado por tasa (items donde el precio ya trae el IVA dentro,
		// es decir incluyeimpuesto distinto de 'N' y '2'). Se usa para "cerrar" el IVA con la
		// fórmula bruto - bruto/(1+tasa/100), evitando el centavo de redondeo que aparece cuando
		// se hace round(neto_redondeado * tasa/100, 2) sobre el neto ya redondeado hacia arriba.
		$brutosIncluyenIvaPorTasa = [];
		$tasasMixtas = [];

		// Debe calcular el total de los items y sacar el descuento en porcentaje
		$totalBrutoAuxiliar = 0;
		$tasaDetraccion = 0.;
		
		foreach($dataItem as $item) {
			// No gravado (restitución de un valor, p. ej. nominal de cheque rechazado)
			// no integra la base bruta de percepción.
			if (($item['tratamiento_fiscal'] ?? '') === 'nogravado') {
				continue;
			}
			if (! $this->itemIncluyePercepcionIibb($item)) {
				continue;
			}
			$totalBrutoAuxiliar += ($item['cantidad'] * $item['precio']);
		}

		// Perc. IVA RI (PIVA): solo administración. Gastro / estacionamiento / POS mandan omitir_percepciones.
		$fechaPiva = null;
		if (! empty($fechaFactura)) {
			try {
				$fechaPiva = Carbon::parse($fechaFactura)->toDateString();
			} catch (\Throwable $e) {
				$fechaPiva = is_string($fechaFactura) ? $fechaFactura : null;
			}
		}
		$paramPiva = RegimenPercepcionSupport::parametrosPiva($fechaPiva);
		$tasaPercepcionIva = (float) $paramPiva['tasa'];
		$minimoBasePiva = (float) $paramPiva['minimo_base'];
		$minimoImportePiva = (float) $paramPiva['minimo_importe'];
		$reversionNd = NotaDebitoReversionNotaCreditoSupport::activa($dataCliente);
		$aplicaPercepcionIva = ! $reversionNd
			&& ! $ajustePercepcion
			&& ! $omitirPercepciones
			&& $paramPiva['habilitado']
			&& $retieneIva != 'S'
			&& PercepcionIvaSujetoSupport::correspondePercepcionIva($condicioniva);

		if ($aplicaPercepcionIva) {
			if (ExclusionPercepcionIvaSupport::estaExcluidoEnFecha($nroInscripcion, $fechaFactura ?? null)) {
				$tasaPercepcionIva = 0;
			}
			$tasaExclusionIva = ClienteExclusionPercepcionSupport::tasaIva(
				$cliente_id !== null ? (int) $cliente_id : null,
				$fechaFactura
			);
			if ($tasaExclusionIva !== null) {
				$tasaPercepcionIva = $tasaExclusionIva;
			}
			if ($tasaPercepcionIva <= 0.00001) {
				$aplicaPercepcionIva = false;
			}
		}

		// Percepciones provinciales: tasas para el divisor de precio final (si USA_DETRACCION).
		$percepcionesIIBB = $this->percepcionesIibbParaVenta(
			$totalBrutoAuxiliar,
			$dataCliente,
			$nroInscripcion,
			$condicioniibb_id,
			$provincia,
			$cm05,
			$fechaFactura,
			$cliente_id,
			$omitirPercepciones,
			$flGrabaComprobanteDividido
		);

		$usaDetraccion = FacturaLineaPrecioImpresionSupport::usaDetraccionDesdeCliente($dataCliente);
		if ($usaDetraccion && ! $omitirPercepciones) {
			foreach ($percepcionesIIBB as $percepcion) {
				$tasaDetraccion += (float) ($percepcion['tasa'] ?? 0);
			}
		}

		// PIVA en el divisor solo si va a liquidarse. Si no, infla el neto tipado
		// (incluyeimpuesto=1) y el Total no cierra al precio ingresado.
		if ($aplicaPercepcionIva && $usaDetraccion) {
			$netoEstPiva = $this->estimaNetoParaDetraccionPiva($dataItem, $flConIva, $tasaDetraccion, $flGrabaComprobanteDividido);
			$importeEstPiva = round($netoEstPiva * ($tasaPercepcionIva / 100), 2);
			if (RegimenPercepcionSupport::superaMinimoBase($netoEstPiva, $minimoBasePiva)
				&& RegimenPercepcionSupport::superaMinimoImporte($importeEstPiva, $minimoImportePiva)) {
				$tasaDetraccion += $tasaPercepcionIva;
			}
		}

		if ($descuentoImportePie != 0.)
		{
			// Debe calcular el total de los items y sacar el descuento en porcentaje
			foreach($dataItem as $item)
			{
				// Lee tasa impuesto del item
				if ($flGrabaComprobanteDividido)
					$valorTasaImpuesto = $this->tasaImpuesto;
				else
				{
					$impuesto = $this->impuestoDeItem($item);

					$valorTasaImpuesto = $impuesto->valor;
				}

				// Asume que no tiene impuesto incluido si el cliente no lleva iva
				if (!$flConIva)
				{
					$item['incluyeimpuesto'] = 'N';
					$valorTasaImpuesto = 0;
				}
				// Calcula importe del item
				$importeSinDescuento = $item['cantidad'] * 
					($item['incluyeimpuesto'] == 'N' || $item['incluyeimpuesto'] == '2' ? 
					$item['precio'] : ($item['precio'] / (1.+(($valorTasaImpuesto +  $tasaDetraccion)/100))));

				$totalBruto += $importeSinDescuento;
			}
			$porcentajeDescuentoImportePie = 1 - ($descuentoImportePie / $totalBruto);
		}

		$totalCantidad = 0;
		$off = 0;
		foreach($dataItem as $item)
		{
			$off++;
			if ($item['cantidad'] != 0)
			{
				$neto = Self::calculaNetoItem($item, $flGrabaComprobanteDividido, $flConIva, $tasaDetraccion, $porcentajeDescuentoImportePie);

				// Acumula cantidad
				if ($neto['totalSinDescuento'] != 0)
				{
					$totalCantidad += $item['cantidad'];

					// Calcula importe del item (al centavo, igual que Exento/Gravado).
					$totalItem = VentaImporteDosDecimalesSupport::redondear($neto['totalSinDescuento']);

					// Acumula subtotales
					self::agregaItemTotales("Subtotal", 0, $totalItem, 0, 0, 0, $subtotales);

					// Agrega descuento final
					$descuentoFinal += $neto['totalDescuento'];
					$porcDescuento = $neto['porcentajeDescuento'];

					// Lee tasa impuesto del item
					$impuesto_id = $impuesto_codigo = $impuesto_codigoarca = null;
					$conceptoNeto = null;
					if ($flGrabaComprobanteDividido)
					{
						// Anita procesa_division: tasa_inscripto = coef_tasa (IVA), pero
						// Gravado/Exento sigue el tipo_iva del artículo. Si el artículo es
						// gravado y coef_tasa=0 → "Gravado al 0%" (base de logística).
						$impuestoArticulo = $this->impuestoDeItem($item);
						$tasaDivision = (float) ($this->tasaImpuesto ?? 0);
						$impuesto_id = $impuestoArticulo->id;
						$impuesto_codigoarca = $impuestoArticulo->codigoarca;
						$impuesto_codigo = AnitaVengravCodigoTasaSupport::normalizarCodigoMaestro(
							$impuestoArticulo->codigo,
							$impuesto_codigoarca,
							(float) $impuestoArticulo->valor,
						);
						$impuesto = true;

						if ((float) $impuestoArticulo->valor <= 0) {
							$valorTasaImpuesto = 0;
							$conceptoNeto = 'Exento';
						} else {
							$valorTasaImpuesto = $tasaDivision;
							$conceptoNeto = 'Gravado al '.$valorTasaImpuesto.'%';
						}
					}
					else
					{
						$impuesto = $this->impuestoDeItem($item);

						$valorTasaImpuesto = $impuesto->valor;

						$impuesto_id = $impuesto->id;
						$impuesto_codigoarca = $impuesto->codigoarca;
						$impuesto_codigo = AnitaVengravCodigoTasaSupport::normalizarCodigoMaestro(
							$impuesto->codigo,
							$impuesto_codigoarca,
							(float) $valorTasaImpuesto,
						);
						$conceptoNeto = ($valorTasaImpuesto == 0. ? 'Exento' : 'Gravado al '.$valorTasaImpuesto.'%');
					}

					[$valorTasaImpuesto, $conceptoNeto, $impuesto_id, $impuesto_codigo, $impuesto_codigoarca, $forzarExentoItem]
						= $this->netoSegunCondicionIva(
							$flConIva,
							(string) ($item['tratamiento_fiscal'] ?? ''),
							(float) $valorTasaImpuesto,
							(string) $conceptoNeto,
							$impuesto_id,
							$impuesto_codigo,
							$impuesto_codigoarca,
						);
					if ($forzarExentoItem) {
						$dataItem[$off - 1]['impuesto_id'] = $impuesto_id;
					}

					$totalNeto = VentaImporteDosDecimalesSupport::redondear($neto['totalConDescuento']);
					if ($sircipCircuito
						&& $this->itemIncluyePercepcionIibb($item)
						&& SircipConceptoSupport::articuloExcluido(isset($item['articulo_id']) ? (int) $item['articulo_id'] : null)) {
						if ((float) $valorTasaImpuesto != 0.) {
							$netoSinSircip += (float) $totalNeto;
						} elseif ($conceptoNeto === 'Exento') {
							$netoSinSircipExento += (float) $totalNeto;
						}
					}

					// a-comprob: tot_dto por alícuota (21 % vs 10,5 %) para expresar dto en B.
					$descCabeceraItem = (float) ($neto['totalDescuentoCabecera'] ?? 0);
					if (abs($descCabeceraItem) >= 0.00001) {
						$tasaDtoKey = (string) (float) $valorTasaImpuesto;
						$descuentoCabeceraPorTasa[$tasaDtoKey] = ($descuentoCabeceraPorTasa[$tasaDtoKey] ?? 0.)
							+ $descCabeceraItem;
					}

					// Asigna total neto para calculos posteriores
					$dataItem[$off-1]['totalcondescuento'] = $totalNeto;

					// Acumula impuesto interno del renglón en el total del comprobante.
					if (! empty($neto['impuestoInternoMonto'])) {
						$totalImpuestoInterno += (float) $neto['impuestoInternoMonto'];
						$dataItem[$off-1]['impuesto_interno_monto'] = (float) $neto['impuestoInternoMonto'];
					}

					// Acumula netos por tasa de impuesto
					self::agregaItemTotales($conceptoNeto, $valorTasaImpuesto,
						$totalNeto, $impuesto_id, $impuesto_codigo, $impuesto_codigoarca, $netos);
					if ($this->itemIncluyePercepcionIva($item)) {
						self::agregaItemTotales($conceptoNeto, $valorTasaImpuesto,
							$totalNeto, $impuesto_id, $impuesto_codigo, $impuesto_codigoarca, $netosPiva);
					} else {
						$hayItemSinPiva = true;
					}
					if ($this->itemIncluyePercepcionIibb($item)) {
						self::agregaItemTotales($conceptoNeto, $valorTasaImpuesto,
							$totalNeto, $impuesto_id, $impuesto_codigo, $impuesto_codigoarca, $netosIibb);
					} else {
						$hayItemSinIibb = true;
					}

					// Acumula bruto con IVA incluido por tasa, para cerrar el IVA sin arrastrar redondeos.
					// "Incluye IVA" sigue la misma convención que el resto del servicio: cualquier valor
					// distinto de 'N' o '2' significa que el precio del item ya trae el IVA dentro.
					if ($flConIva && $valorTasaImpuesto > 0)
					{
						$tasaKey = (string) $valorTasaImpuesto;
						$incluyeIva = isset($item['incluyeimpuesto']) && $item['incluyeimpuesto'] != 'N' && $item['incluyeimpuesto'] != '2';
						if ($incluyeIva)
						{
							$brutoConIvaItem = round((float) $neto['totalConDescuento'] * (1. + $valorTasaImpuesto / 100.), 2);
							$brutosIncluyenIvaPorTasa[$tasaKey] = ($brutosIncluyenIvaPorTasa[$tasaKey] ?? 0.) + $brutoConIvaItem;
						}
						else
						{
							// Si hay items SIN IVA incluido en la misma tasa, no aplicamos el cierre por bruto
							// para no romper casos legacy (mezclas raras).
							$tasasMixtas[$tasaKey] = true;
						}
					}
				}
			}
		}

		// Logística El Bierzo (a-comprob.c calcula ~4220):
		// tot_logistica = (tot_grav + _tot_grav_otasa) * clim_logistica / 100
		// Base = gravado 21 % + 10,5 %. No el último renglón ni el exento.
		// IVA con la alícuota del impuesto (21 %), no con el % de logística.
		// El ítem MTXCA "Logistica" se agrega al armar el CAE (no acá: dataItem
		// alimenta stock / venta_emision).
		// AGG y resto: no entra (porcentajelogistica queda 0 fuera de El Bierzo).
		// División Villafranca (flGrabaComprobanteDividido): también aplica.
		// a-comprob procesa_division() → calcula() sobre el gravado ya prorrateado;
		// IIBB/percepciones se omiten en división, la logística no.
		// Con coef_tasa=0 la mercadería queda "Gravado al 0%": base vía
		// gravadoDesdeNetosDivision; IVA de la logística = tasa del coeficiente
		// (0 en Villafranca típica), no el 21 % del impuesto logística.
		if (EntornoEmpresaSupport::esElBierzo() && $porcentajeLogistica) {
			$baseGravadoLogistica = $flGrabaComprobanteDividido
				? LogisticaBierzoSupport::gravadoDesdeNetosDivision($netos)
				: LogisticaBierzoSupport::gravadoDesdeNetos($netos);
			$totalLogistica = LogisticaBierzoSupport::importe(
				$baseGravadoLogistica,
				(float) $porcentajeLogistica,
			);

			$impuesto = Impuesto::findOrFail(config('facturacion.IMPUESTO_LOGISTICA_ID'));

			if ($impuesto && $totalLogistica >= 0.01) {
				$tasaLogistica = $flGrabaComprobanteDividido
					? (float) ($this->tasaImpuesto ?? 0)
					: (float) $impuesto->valor;
				self::agregaItemTotales(
					LogisticaBierzoSupport::CONCEPTO,
					$tasaLogistica,
					$totalLogistica,
					$impuesto->id,
					$impuesto->codigo,
					$impuesto->codigoarca,
					$netos,
				);
			}
		}

		if (($descuentoFinal+$porcentajeDescuentoImportePie) != 0.)
		{
			if ($porcDescuento != 0.)
				$detalle = "Descuento Gral. ".$porcDescuento.'%';
			else
				$detalle = "Descuento";

			// a-comprob.c: letra != A → tot_dto *= (1 + tasa/100) (dto sobre bruto).
			// Circuito admin (mostrador/pedido/remito, todas las empresas). POS: omitir.
			$letraComprobante = $condicioniva ? (string) ($condicioniva->letra ?? 'A') : 'A';
			if (AnitaComprobDescuentoSupport::debeExpresarSobreBruto($dataCliente, $letraComprobante)
				&& $descuentoCabeceraPorTasa !== []) {
				$descuentoExpresado = AnitaComprobDescuentoSupport::expresarParaLetra(
					$letraComprobante,
					$descuentoCabeceraPorTasa
				);
				// Suma descuentos de línea (ya van en neto de renglón; se muestran en el pie si hay).
				$descuentoLineaPie = round($descuentoFinal - array_sum($descuentoCabeceraPorTasa), 2);
				if (abs($descuentoLineaPie) >= 0.01) {
					$descuentoExpresado = round($descuentoExpresado + $descuentoLineaPie, 2);
				}
			} else {
				$descuentoExpresado = round($descuentoFinal, 2);
			}

			$totalNeto -= $descuentoFinal;

			self::agregaItemTotales($detalle, $porcDescuento, -$descuentoExpresado, 0, 0, 0, $subtotales);
		}

		// Agrega impuestos nacionales (IVA consolidado por alícuota: logística + gravado juntos).
		$impuestos = [];
		if ($flConIva)
		{
			$ivaPorTasa = [];
			for ($i = 0; $i < count($netos); $i++)
			{
				if($netos[$i]['tasa'] != 0.)
				{
					$tasaKey = (string) $netos[$i]['tasa'];
					$esLogistica = LogisticaBierzoSupport::esConceptoLogistica($netos[$i]['concepto'] ?? '');

					// Cierre por bruto solo en renglones de mercadería, no en logística.
					if (! $esLogistica
						&& isset($brutosIncluyenIvaPorTasa[$tasaKey])
						&& empty($tasasMixtas[$tasaKey]))
					{
						$brutoTasa = round((float) $brutosIncluyenIvaPorTasa[$tasaKey], 2);
						$importe = round($brutoTasa - $brutoTasa / (1. + $netos[$i]['tasa'] / 100.), 2);
						// Ajusta el "Gravado al X%" para que cierre: neto = bruto - iva.
						$netos[$i]['importe'] = round($brutoTasa - $importe, 2);
					}
					else
					{
						$importe = round($netos[$i]['importe'] * $netos[$i]['tasa'] / 100., 2);
					}

					if (! isset($ivaPorTasa[$tasaKey])) {
						$ivaPorTasa[$tasaKey] = [
							'concepto' => 'Iva '.$netos[$i]['tasa'].'%',
							'baseimponible' => 0.,
							'tasa' => $netos[$i]['tasa'],
							'importe' => 0.,
							'impuesto_id' => $netos[$i]['impuesto_id'],
							'codigo' => $netos[$i]['codigo'],
							'codigoarca' => $netos[$i]['codigoarca'],
						];
					}

					$ivaPorTasa[$tasaKey]['baseimponible'] += (float) $netos[$i]['importe'];
					$ivaPorTasa[$tasaKey]['importe'] += $importe;
					if (! $esLogistica) {
						$ivaPorTasa[$tasaKey]['impuesto_id'] = $netos[$i]['impuesto_id'];
						$ivaPorTasa[$tasaKey]['codigo'] = $netos[$i]['codigo'];
						$ivaPorTasa[$tasaKey]['codigoarca'] = $netos[$i]['codigoarca'];
					}
				}
			}
			foreach ($ivaPorTasa as $filaIva) {
				$filaIva['baseimponible'] = round((float) $filaIva['baseimponible'], 2);
				$filaIva['importe'] = round((float) $filaIva['importe'], 2);
				$impuestos[] = $filaIva;
			}
		}

		// Percepción IVA RG 5329: 3 % gravado 21 %; 1,5 % gravado 10,5 %.
        if ($aplicaPercepcionIva && !$flGrabaComprobanteDividido)
		{
			$liqPiva = RegimenPercepcionSupport::liquidarPivaSobreNetos(
				$hayItemSinPiva ? $netosPiva : $netos,
				(float) $tasaPercepcionIva
			);
			if (RegimenPercepcionSupport::superaMinimoBase((float) $liqPiva['base'], $minimoBasePiva)
				&& RegimenPercepcionSupport::superaMinimoImporte((float) $liqPiva['importe'], $minimoImportePiva)) {
				foreach ($liqPiva['por_tasa'] as $renglonPiva) {
					if (abs((float) $renglonPiva['importe']) < 0.00001) {
						continue;
					}
					$impuestos[] = [
						'concepto' => 'Percepcion IVA '.$renglonPiva['tasa'].'%',
						'baseimponible' => $renglonPiva['base'],
						'tasa' => $renglonPiva['tasa'],
						'importe' => $renglonPiva['importe'],
						'impuesto_id' => $paramPiva['impuesto_id'],
					];
				}
			}
		}

		// Agrega impuestos provinciales
		$netosBaseIibb = $hayItemSinIibb ? $netosIibb : $netos;
		$importeNetoIibb = 0.;
		for ($i = 0; $i < count($netosBaseIibb); $i++)
		{
			if($netosBaseIibb[$i]['tasa'] != 0.) // Solo trae los importes gravados
				$importeNetoIibb += $netosBaseIibb[$i]['importe'];
		}
		$this->sircipRegistros = [];
		$dataClienteIibb = $dataCliente;
		$dataClienteIibb['sircip_neto_excluido'] = round($netoSinSircip, 2);
		// SIRCIP: base opcional con el neto exento (parámetro del módulo; por defecto solo gravado).
		if ($sircipCircuito && ParametroSistemaSupport::boolean(ParametroSistemaSupport::CLAVE_SIRCIP_BASE_INCLUYE_EXENTO, false)) {
			$netoExentoSircip = 0.;
			foreach ($netosBaseIibb as $netoFila) {
				if ((float) $netoFila['tasa'] == 0. && ($netoFila['concepto'] ?? '') === 'Exento') {
					$netoExentoSircip += (float) $netoFila['importe'];
				}
			}
			$dataClienteIibb['sircip_base_neto'] = round($importeNetoIibb + $netoExentoSircip, 2);
			$dataClienteIibb['sircip_neto_excluido'] = round($netoSinSircip + $netoSinSircipExento, 2);
		}
		$percepcionesIIBB = $this->percepcionesIibbParaVenta(
			$importeNetoIibb,
			$dataClienteIibb,
			$nroInscripcion,
			$condicioniibb_id,
			$provincia,
			$cm05,
			$fechaFactura,
			$cliente_id,
			$omitirPercepciones,
			$flGrabaComprobanteDividido
		);

		// Abasto El Bierzo (a-comprob: tot_kilo × tasa, incluye bonificados; no CAJ ni SKU 903).
		if (EntornoEmpresaSupport::esElBierzo() && ! $flGrabaComprobanteDividido && $tasaAbasto > 0) {
			$kilosAbasto = AbastoBierzoSupport::kilosDesdeItems($dataItem);
			$totalAbasto = AbastoBierzoSupport::importe($kilosAbasto, (float) $tasaAbasto);
			if ($totalAbasto >= 0.01) {
				$impuestos[] = [
					'concepto' => 'Total Abasto',
					'baseimponible' => $kilosAbasto,
					'tasa' => $tasaAbasto,
					'importe' => $totalAbasto,
				];
			}
		}

		// El Bierzo: logística antes del gravado y sin tasa en pie (IVA ya consolidado; IIBB ya usó la tasa).
		if (EntornoEmpresaSupport::esElBierzo()) {
			$netos = LogisticaBierzoSupport::prepararNetosParaImpresion($netos);
		}

		// Agrega impuesto interno como concepto del comprobante (sumatoria por renglón).
		$conceptosImpuestoInterno = [];
		if ($totalImpuestoInterno != 0.) {
			$totalImpuestoInternoRound = round($totalImpuestoInterno, 2);
			$conceptosImpuestoInterno[] = [
				"concepto" => "Impuesto Interno",
				"baseimponible" => 0,
				"tasa" => 0,
				"importe" => $totalImpuestoInternoRound,
			];
		}

		$conceptosTotales = array_merge($subtotales, $netos, $impuestos, $conceptosImpuestoInterno, $percepcionesIIBB);

		// Agrega total final
		for ($i = 0, $totalFinal = 0; $i < count($conceptosTotales); $i++)
		{
			if ($conceptosTotales[$i]['concepto'] != "Subtotal" &&
				substr($conceptosTotales[$i]['concepto'], 0, 9) != "Descuento")
				$totalFinal += $conceptosTotales[$i]['importe'];
		}

		if ($descuentoImportePie != 0.)
		{
			$detalle = "Descuento por importe";
			$totalFinal -= $descuentoImportePie;

			self::agregaItemTotales($detalle, 0, -$descuentoImportePie, 0, 0, 0, $conceptosTotales);
		}

		// RG 2126 art. 5 / a-comprob.c: sobre tot_fact (neto + IVA + otros, ya con descuento).
		if (NotaDebitoReversionNotaCreditoSupport::activa($dataCliente)) {
			foreach (NotaDebitoReversionNotaCreditoSupport::filasPercepcionNacional($dataCliente) as $filaNacional) {
				$conceptosTotales[] = $filaNacional;
				$totalFinal += (float) $filaNacional['importe'];
			}
		}
		// NC/ND de solo percepción: inyección literal (no padrón). No afecta FAC/NC/ND normales.
		if ($ajustePercepcion) {
			foreach (ComprobanteAjustePercepcionSupport::filasPercepcionNacional($dataCliente) as $filaNacional) {
				$conceptosTotales[] = $filaNacional;
				$totalFinal += (float) $filaNacional['importe'];
			}
		}

		if ($aplicarPercNoCategorizado && ! $flGrabaComprobanteDividido
			&& PercepcionNoCategorizadoSupport::habilitada()
			&& PercepcionNoCategorizadoSupport::corresponde($condicioniva)) {
			$tasasIvaGravadas = [];
			foreach ($netos as $neto) {
				$tasa = (float) ($neto['tasa'] ?? 0);
				if ($tasa > 0.0001) {
					$tasasIvaGravadas[] = $tasa;
				}
			}
			$percNoCateg = PercepcionNoCategorizadoSupport::calcular($totalFinal, $tasasIvaGravadas);
			if ($percNoCateg['importe'] > 0) {
				$conceptosTotales[] = [
					'concepto' => PercepcionNoCategorizadoSupport::concepto($percNoCateg['tasa']),
					'baseimponible' => $percNoCateg['base'],
					'tasa' => $percNoCateg['tasa'],
					'importe' => $percNoCateg['importe'],
					'impuesto_id' => $percNoCateg['impuesto_id'],
				];
				$totalFinal += $percNoCateg['importe'];
			}
		}

		$totalFinal = round($totalFinal, 2);

		$filaTotal = ["concepto"=>"Total",
								"tasa"=>0,
								"importe"=>$totalFinal,
							];
		if ($this->sircipRegistros !== []) {
			$filaTotal['sircip_registros'] = $this->sircipRegistros;
		}
		$conceptosTotales[] = $filaTotal;

		return $conceptosTotales;
	}

	/**
	 * Solo impuestos nacionales (IVA sobre netos): sin IIBB, sin percepción IVA, sin detracción asociada a percepciones,
	 * sin líneas de logística El Bierzo. Los importes del arreglo deben estar en moneda ya homogénea (p. ej. moneda del primer ítem).
	 *
	 * @param  array<int, array<string, mixed>>  $dataItem  cantidad, precio, preciosindescuento, impuesto_id, incluyeimpuesto, descuentofinal, kilodescuento
	 * @return array{
	 *   subtotal_bruto_sin_iva: float,
	 *   importe_descuento: float,
	 *   neto_sin_iva: float,
	 *   iva_total: float,
	 *   total: float,
	 *   filas_iva: list<array{tasa: float, importe: float}>
	 * }
	 */
	public function calculaImpuestosNacionalesItems(array &$dataItem, bool $flConIva = true): array
	{
		$dataItem = $this->normalizaItemsCalculoImpuesto($dataItem);

		$descuentoFinal = 0.;
		$porcDescuento = 0.;
		$netos = [];
		$subtotales = [];
		$flGrabaComprobanteDividido = false;
		$tasaDetraccion = 0.;
		$porcentajeDescuentoImportePie = 0.;
		$subtotalBruto = 0.;
		$totalImpuestoInterno = 0.;
		// Ver comentario en calculaImpuestoVenta: cierre del IVA por bruto cuando el item trae el IVA dentro.
		$brutosIncluyenIvaPorTasa = [];
		$tasasMixtas = [];

		foreach ($dataItem as $idx => $item) {
			if (($item['cantidad'] ?? 0) == 0) {
				continue;
			}
			$neto = self::calculaNetoItem($item, $flGrabaComprobanteDividido, $flConIva, $tasaDetraccion, $porcentajeDescuentoImportePie);
			if (($neto['totalSinDescuento'] ?? 0) == 0) {
				continue;
			}
			$totalItem = VentaImporteDosDecimalesSupport::redondear($neto['totalSinDescuento']);
			$subtotalBruto += $totalItem;
			self::agregaItemTotales('Subtotal', 0, $totalItem, 0, 0, 0, $subtotales);
			$descuentoFinal += $neto['totalDescuento'];
			$porcDescuento = $neto['porcentajeDescuento'];
			$impuesto = $this->impuestoDeItem($item);
			$valorTasaImpuesto = (float) $impuesto->valor;
			$conceptoNeto = $valorTasaImpuesto == 0. ? 'Exento' : 'Gravado al '.$valorTasaImpuesto.'%';
			$impuestoCodigo = AnitaVengravCodigoTasaSupport::normalizarCodigoMaestro(
				$impuesto->codigo,
				$impuesto->codigoarca,
				$valorTasaImpuesto,
			);
			[$valorTasaImpuesto, $conceptoNeto, $impuestoIdNeto, $impuestoCodigo, $impuestoCodigoarca] = array_slice(
				$this->netoSegunCondicionIva(
					$flConIva,
					(string) ($item['tratamiento_fiscal'] ?? ''),
					$valorTasaImpuesto,
					$conceptoNeto,
					$impuesto->id,
					$impuestoCodigo,
					$impuesto->codigoarca,
				),
				0,
				5,
			);
			$totalNetoLinea = round((float) $neto['totalConDescuento'], 2);
			$dataItem[$idx]['totalcondescuento'] = $totalNetoLinea;
			if (! empty($neto['impuestoInternoMonto'])) {
				$totalImpuestoInterno += (float) $neto['impuestoInternoMonto'];
				$dataItem[$idx]['impuesto_interno_monto'] = (float) $neto['impuestoInternoMonto'];
			}
			self::agregaItemTotales(
				$conceptoNeto,
				$valorTasaImpuesto,
				$totalNetoLinea,
				$impuestoIdNeto,
				$impuestoCodigo,
				$impuestoCodigoarca,
				$netos
			);

			if ($flConIva && $valorTasaImpuesto > 0) {
				$tasaKey = (string) $valorTasaImpuesto;
				$incluyeIva = isset($item['incluyeimpuesto']) && $item['incluyeimpuesto'] != 'N' && $item['incluyeimpuesto'] != '2';
				if ($incluyeIva) {
					$brutoConIvaItem = round((float) $neto['totalConDescuento'] * (1. + $valorTasaImpuesto / 100.), 2);
					$brutosIncluyenIvaPorTasa[$tasaKey] = ($brutosIncluyenIvaPorTasa[$tasaKey] ?? 0.) + $brutoConIvaItem;
				} else {
					$tasasMixtas[$tasaKey] = true;
				}
			}
		}

		if (($descuentoFinal + $porcentajeDescuentoImportePie) != 0.) {
			$detalle = $porcDescuento != 0. ? 'Descuento Gral. '.$porcDescuento.'%' : 'Descuento';
			self::agregaItemTotales($detalle, $porcDescuento, -$descuentoFinal, 0, 0, 0, $subtotales);
		}

		$impuestosArr = [];
		if ($flConIva) {
			for ($i = 0; $i < count($netos); $i++) {
				if ($netos[$i]['tasa'] != 0.) {
					$tasaKey = (string) $netos[$i]['tasa'];
					if (isset($brutosIncluyenIvaPorTasa[$tasaKey]) && empty($tasasMixtas[$tasaKey])) {
						$brutoTasa = round((float) $brutosIncluyenIvaPorTasa[$tasaKey], 2);
						$importe = round($brutoTasa - $brutoTasa / (1. + $netos[$i]['tasa'] / 100.), 2);
						$netos[$i]['importe'] = round($brutoTasa - $importe, 2);
					} else {
						$importe = round($netos[$i]['importe'] * $netos[$i]['tasa'] / 100., 2);
					}
					$impuestosArr[] = [
						'concepto' => 'Iva '.$netos[$i]['tasa'].'%',
						'baseimponible' => $netos[$i]['importe'],
						'tasa' => $netos[$i]['tasa'],
						'importe' => $importe,
						'impuesto_id' => $netos[$i]['impuesto_id'],
						'codigo' => $netos[$i]['codigo'],
						'codigoarca' => $netos[$i]['codigoarca'],
					];
				}
			}
		}

		$conceptosImpuestoInterno = [];
		if ($totalImpuestoInterno != 0.) {
			$conceptosImpuestoInterno[] = [
				'concepto' => 'Impuesto Interno',
				'baseimponible' => 0,
				'tasa' => 0,
				'importe' => round($totalImpuestoInterno, 2),
			];
		}

		$conceptosTotales = array_merge($subtotales, $netos, $impuestosArr, $conceptosImpuestoInterno);
		$totalFinal = 0.;
		for ($i = 0; $i < count($conceptosTotales); $i++) {
			if ($conceptosTotales[$i]['concepto'] != 'Subtotal'
				&& substr((string) $conceptosTotales[$i]['concepto'], 0, 9) != 'Descuento') {
				$totalFinal += $conceptosTotales[$i]['importe'];
			}
		}

		$netoSinIva = 0.;
		for ($i = 0; $i < count($netos); $i++) {
			$netoSinIva += $netos[$i]['importe'];
		}

		$ivaTotal = 0.;
		$filasIva = [];
		foreach ($impuestosArr as $row) {
			$ivaTotal += $row['importe'];
			$filasIva[] = ['tasa' => (float) $row['tasa'], 'importe' => (float) $row['importe']];
		}

		return [
			'subtotal_bruto_sin_iva' => round($subtotalBruto, 4),
			'importe_descuento' => round($descuentoFinal, 4),
			'neto_sin_iva' => round($netoSinIva, 4),
			'iva_total' => round($ivaTotal, 4),
			'impuesto_interno_total' => round($totalImpuestoInterno, 4),
			'total' => round($totalFinal, 4),
			'filas_iva' => $filasIva,
		];
	}

	/**
	 * IIBB de venta. Letra B omite percepciones salvo El Bierzo + CABA 901.
	 *
	 * @param  array<string, mixed>  $dataCliente
	 */
	private function percepcionesIibbParaVenta(
		$baseNeto,
		array $dataCliente,
		$nroInscripcion,
		$condicioniibb_id,
		$provincia,
		$cm05,
		$fechaFactura,
		$cliente_id,
		bool $omitirPercepciones,
		bool $flGrabaComprobanteDividido,
	): array {
		if ($flGrabaComprobanteDividido) {
			return [];
		}

		if ($fechaFactura !== null && $fechaFactura !== '') {
			$dataCliente['fechafactura'] = $fechaFactura;
		}

		if (NotaDebitoReversionNotaCreditoSupport::activa($dataCliente)) {
			return NotaDebitoReversionNotaCreditoSupport::filasIibb($dataCliente);
		}

		if (ComprobanteAjustePercepcionSupport::activa($dataCliente)) {
			return ComprobanteAjustePercepcionSupport::filasIibb($dataCliente);
		}

		$desdeNc = NotaCreditoPercepcionIibbSupport::paraNotaCredito($dataCliente, (float) $baseNeto);
		if ($desdeNc !== null) {
			return $desdeNc;
		}

		$forzarCaba = ElBierzoFacturaBPercepcionCabaSupport::debeForzarDesdeCliente($dataCliente);
		$sircip = $this->evaluaSircip((float) $baseNeto, $dataCliente, $nroInscripcion, $provincia, $fechaFactura);
		if ($sircip === null && $omitirPercepciones && ! $forzarCaba) {
			return [];
		}

		$empresaId = (int) ($dataCliente['empresa_id'] ?? 0);
		$soloDatosReceptor = ! empty($dataCliente['percepcion_iibb_solo_receptor']);
		if ($soloDatosReceptor) {
			$condicioniibb_id = null;
			$cliente_id = null;
			$cm05 = collect();
		}

		// SIRCIP resuelve su jurisdicción por el padrón único: el régimen anterior solo sigue en las demás.
		$filas = ($sircip !== null && $omitirPercepciones && ! $forzarCaba)
			? []
			: $this->IIBBService->calculaPercepcionIIBB(
				$baseNeto,
				$nroInscripcion,
				$condicioniibb_id,
				$provincia,
				$cm05,
				$fechaFactura,
				$cliente_id,
				$forzarCaba,
				$empresaId > 0 ? $empresaId : null,
				$soloDatosReceptor
			);

		if ($sircip !== null) {
			$jurSircip = (int) $sircip['jurisdiccion'];
			$filas = array_values(array_filter(
				$filas,
				static fn (array $fila): bool => (int) ($fila['jurisdiccion'] ?? 0) !== $jurSircip
			));
		}

		// NC: sin Buenos Aires si no es anulación; sin CABA si no cumple AGIP.
		$filas = NotaCreditoPercepcionIibbSupport::aplicarReglaBuenosAires($filas, $dataCliente);

		if ($sircip !== null) {
			$this->sircipRegistros = $sircip['registros'];
			$filas = array_merge($filas, $sircip['filas']);
		}

		return $filas;
	}

	/**
	 * Percepción SIRCIP: solo en los circuitos habilitados (mostrador, pedidos, remitos), cuando la
	 * empresa está habilitada en la jurisdicción de entrega. null = no aplica y sigue el régimen anterior.
	 *
	 * @param  array<string, mixed>  $dataCliente
	 * @return array<string, mixed>|null
	 */
	private function evaluaSircip(float $baseNeto, array $dataCliente, $nroInscripcion, $provincia, $fechaFactura): ?array
	{
		if (empty($dataCliente['sircip_circuito'])) {
			return null;
		}
		$empresaId = (int) ($dataCliente['sircip_empresa_id'] ?? $dataCliente['empresa_id'] ?? 0);
		$provinciaId = is_object($provincia) ? (int) ($provincia->id ?? 0) : (int) $provincia;
		$base = max(0., (float) ($dataCliente['sircip_base_neto'] ?? $baseNeto) - (float) ($dataCliente['sircip_neto_excluido'] ?? 0));
		$fecha = ($fechaFactura !== null && $fechaFactura !== '')
			? Carbon::parse($fechaFactura)->toDateString()
			: Carbon::now()->toDateString();

		$resultado = app(SircipPercepcionService::class)->evaluar($empresaId, $fecha, (string) $nroInscripcion, $provinciaId, $base);
		if (! $resultado['aplica']) {
			if (in_array($resultado['motivo'], ['sin_padron', 'cuit_invalido', 'letra_invalida'], true)) {
				Log::warning('sircip.percepcion.no_evaluable', [
					'motivo' => $resultado['motivo'],
					'empresa_id' => $empresaId,
					'provincia_id' => $provinciaId,
					'cuit' => (string) $nroInscripcion,
					'fecha' => $fecha,
				]);
			}

			return null;
		}

		return $resultado;
	}

	// Busca un valor en array

	public function buscaValor($arrayconcepto, $concepto, $key, $valor)
	{
		$valorRetorno = 0;
		// "Total" / "Subtotal" exactos: strpos("Total Abasto", "Total") inflaba el
		// importeTotal de MTXCA/WSFE (Bierzo) y ARCA rechazaba 115/116.
		$exacto = $key === 'Total' || $key === 'Subtotal';

		foreach ($arrayconcepto as $item) {
			$nombre = (string) ($item[$concepto] ?? '');
			if ($exacto) {
				if ($nombre === $key) {
					$valorRetorno += $item[$valor];
				}

				continue;
			}

			if (strpos($nombre, $key) !== false) {
				$valorRetorno += $item[$valor];
			}
		}

		return $valorRetorno;
	}

	// Agrega item 
	private function agregaItemTotales($concepto, $tasa, $totalItem, $impuesto_id, $codigo, $codigoarca, &$tabla)
	{
		// Acumula subtotales
		$fl_encontro = false;
		for ($i = 0; $i < count($tabla); $i++)
		{
			if ($tabla[$i]['concepto'] == $concepto)
			{
				$fl_encontro = true;
				$tabla[$i]['importe'] += $totalItem;
				break;
			}
		}
		if (!$fl_encontro)
		{
			$tabla[] = ["concepto"=>$concepto,
						"tasa"=>$tasa,
						"importe"=>$totalItem,
						"impuesto_id"=>$impuesto_id,
						"codigo"=>$codigo,
						"codigoarca"=>$codigoarca
						];
		}
	}

	/**
	 * Cliente con condicioniva.coniva = N (exento, exportación): el neto no queda
	 * gravado aunque el artículo tenga alícuota. El libro IVA y Anita toman Exento.
	 * No gravado se conserva.
	 *
	 * @return array{0: float, 1: string, 2: mixed, 3: mixed, 4: mixed, 5: bool}
	 */
	private function netoSegunCondicionIva(
		bool $flConIva,
		string $tratamientoFiscal,
		float $valorTasaImpuesto,
		string $conceptoNeto,
		mixed $impuesto_id,
		mixed $impuesto_codigo,
		mixed $impuesto_codigoarca,
	): array {
		if ($tratamientoFiscal === 'nogravado') {
			return [0.0, 'No Gravado', $impuesto_id, $impuesto_codigo, $impuesto_codigoarca, false];
		}

		if ($flConIva || $valorTasaImpuesto == 0.) {
			return [$valorTasaImpuesto, $conceptoNeto, $impuesto_id, $impuesto_codigo, $impuesto_codigoarca, false];
		}

		$exento = $this->impuestoExento();

		return [
			0.0,
			'Exento',
			$exento->id,
			AnitaVengravCodigoTasaSupport::normalizarCodigoMaestro($exento->codigo, $exento->codigoarca, 0.0),
			$exento->codigoarca,
			true,
		];
	}

	/**
	 * Si el renglón no trae la marca, entra en percepción de IVA.
	 *
	 * @param  array<string, mixed>  $item
	 */
	private function itemIncluyePercepcionIva(array $item): bool
	{
		if (! array_key_exists('incluye_percepcion_iva', $item)) {
			return true;
		}

		$valor = $item['incluye_percepcion_iva'];

		return ! ($valor === false || $valor === 0 || $valor === '0' || $valor === 'N' || $valor === 'n');
	}

	/**
	 * Si el renglón no trae la marca, entra en percepción de IIBB.
	 *
	 * @param  array<string, mixed>  $item
	 */
	private function itemIncluyePercepcionIibb(array $item): bool
	{
		if (! array_key_exists('incluye_percepcion_iibb', $item)) {
			return true;
		}

		$valor = $item['incluye_percepcion_iibb'];

		return ! ($valor === false || $valor === 0 || $valor === '0' || $valor === 'N' || $valor === 'n');
	}

	/**
	 * Impuesto del renglón. Si el maestro no tiene uno (o el id no existe), IVA 21 %.
	 *
	 * @param  array<string, mixed>  $item
	 */
	private function impuestoDeItem(array $item): Impuesto
	{
		$id = (int) ($item['impuesto_id'] ?? 0);
		if ($id > 0) {
			$impuesto = Impuesto::query()->find($id);
			if ($impuesto instanceof Impuesto) {
				return $impuesto;
			}
		}

		return $this->impuestoIva21();
	}

	public function idIva21PorDefecto(): int
	{
		return (int) $this->impuestoIva21()->id;
	}

	private function impuestoIva21(): Impuesto
	{
		if (! $this->impuestoIva21PorDefectoResuelto) {
			$this->impuestoIva21PorDefectoResuelto = true;
			$this->impuestoIva21PorDefecto = Impuesto::query()
				->soloNacionales()
				->where('valor', 21)
				->orderBy('id')
				->first();
		}

		if (! $this->impuestoIva21PorDefecto instanceof Impuesto) {
			throw new \InvalidArgumentException('No hay un impuesto IVA 21 % cargado en el maestro de impuestos.');
		}

		return $this->impuestoIva21PorDefecto;
	}

	private function impuestoExento(): Impuesto
	{
		if (! $this->impuestoExentoResuelto) {
			$this->impuestoExentoResuelto = true;
			$this->impuestoExentoCache = Impuesto::query()
				->soloNacionales()
				->where('valor', 0)
				->where('nombre', 'Exento')
				->orderBy('id')
				->first();
			if (! $this->impuestoExentoCache instanceof Impuesto) {
				$this->impuestoExentoCache = Impuesto::query()
					->soloNacionales()
					->where('valor', 0)
					->orderBy('id')
					->first();
			}
		}

		if (! $this->impuestoExentoCache instanceof Impuesto) {
			throw new \InvalidArgumentException('No hay un impuesto Exento (alícuota 0) cargado en el maestro de impuestos.');
		}

		return $this->impuestoExentoCache;
	}

	/**
	 * Completa claves de ítem de facturación que pueden omitirse en el payload (API, OC, etc.).
	 *
	 * @param  array<int, array<string, mixed>>  $dataItem
	 * @return array<int, array<string, mixed>>
	 */
	private function normalizaItemsCalculoImpuesto(array $dataItem): array
	{
		foreach ($dataItem as $idx => $item) {
			$dataItem[$idx] = $this->normalizaItemCalculoImpuesto($item);
		}

		return $dataItem;
	}

	/**
	 * @param  array<string, mixed>  $item
	 * @return array<string, mixed>
	 */
	private function normalizaItemCalculoImpuesto(array $item): array
	{
		$cantidad = (float) ($item['cantidad'] ?? 0);
		$precio = (float) ($item['precio'] ?? 0);

		return array_merge($item, [
			'cantidad' => $cantidad,
			'precio' => $precio,
			'preciosindescuento' => (float) ($item['preciosindescuento'] ?? $precio),
			'kilodescuento' => (float) ($item['kilodescuento'] ?? $cantidad),
			'incluyeimpuesto' => $item['incluyeimpuesto'] ?? 'N',
			'descuentofinal' => (float) ($item['descuentofinal'] ?? 0),
		]);
	}

	/**
	 * Neto gravado estimado para decidir si la PIVA entra al divisor de precio final.
	 * Usa IVA de cada renglón + tasas IIBB ya acumuladas en $tasaDetraccion (sin PIVA).
	 *
	 * @param  list<array<string, mixed>>  $dataItem
	 */
	private function estimaNetoParaDetraccionPiva(
		array $dataItem,
		bool $flConIva,
		float $tasaDetraccionSinPiva,
		$flGrabaComprobanteDividido
	): float {
		$neto = 0.0;
		foreach ($dataItem as $item) {
			if (($item['tratamiento_fiscal'] ?? '') === 'nogravado') {
				continue;
			}
			if (! $this->itemIncluyePercepcionIva($item)) {
				continue;
			}
			$item = $this->normalizaItemCalculoImpuesto($item);
			if ((float) $item['cantidad'] == 0.0) {
				continue;
			}
			$tasaIva = 0.0;
			if ($flConIva) {
				if ($flGrabaComprobanteDividido) {
					$tasaIva = (float) ($this->tasaImpuesto ?? 0);
				} else {
					$tasaIva = (float) ($this->impuestoDeItem($item)->valor ?? 0);
				}
			}
			$incluye = (string) ($item['incluyeimpuesto'] ?? 'N');
			$brutoLinea = (float) $item['cantidad'] * (float) $item['precio'];
			if ($incluye === 'N' || $incluye === '2' || $tasaIva + $tasaDetraccionSinPiva <= 0.00001) {
				$neto += $brutoLinea;
			} else {
				$neto += $brutoLinea / (1 + (($tasaIva + $tasaDetraccionSinPiva) / 100));
			}
		}

		return round($neto, 2);
	}

	public function calculaNetoItem($item, $flGrabaComprobanteDividido, $flConIva, $tasaDetraccion, $porcentajeDescuentoImportePie)
	{
		$item = $this->normalizaItemCalculoImpuesto($item);

		$importeSinDto = 0.;
		$totalNeto = $totalDescuento = $porcentajeDescuento = 0.;
		$totalDescuentoItem = 0.;
		$totalDescuentoCabecera = 0.;

		// Coeficiente de impuesto interno por unidad del item (0..1). El monto del impuesto
		// interno se descuenta del precio bruto del renglón antes de calcular neto e IVA, para
		// que IVA + neto + impuesto interno = bruto consumidor.
		$coefImpuestoInterno = (float) ($item['impuesto_interno_coeficiente'] ?? 0);
		if ($coefImpuestoInterno < 0) {
			$coefImpuestoInterno = 0;
		}
		$factorImpuestoInterno = max(0., 1. - $coefImpuestoInterno);

		if ($item['cantidad'] != 0)
		{
			// Lee tasa impuesto del item
			if ($flGrabaComprobanteDividido)
			{
				$valorTasaImpuesto = $this->tasaImpuesto ?? 0;

				$impuesto = true;

				$impuesto_id = null;
				$impuesto_codigo = null;
				$impuesto_codigoarca = null;
			}
			else
			{
				$impuesto = $this->impuestoDeItem($item);

				$valorTasaImpuesto = $impuesto->valor;

				$impuesto_id = $impuesto->id;
				$impuesto_codigoarca = $impuesto->codigoarca;
				$impuesto_codigo = AnitaVengravCodigoTasaSupport::normalizarCodigoMaestro(
					$impuesto->codigo,
					$impuesto_codigoarca,
					(float) $valorTasaImpuesto,
				);
			}

			// Asume que no tiene impuesto incluido si el cliente no lleva iva
			if (!$flConIva)
			{
				$item['incluyeimpuesto'] = 'N';
				$valorTasaImpuesto = 0;
			}

			if ($impuesto)
			{
				// Calcula importe del item
				if (config('facturacion.NETEA_DESCUENTO_LINEA'))
				{
					$importeSinDto = $item['cantidad'] *
							($item['incluyeimpuesto'] == 'N' || $item['incluyeimpuesto'] == '2' ?
							$item['precio'] * $factorImpuestoInterno : ($item['precio'] * $factorImpuestoInterno / (1.+(($valorTasaImpuesto+$tasaDetraccion)/100))));

					$totalNeto = $importeSinDto;

					$totalDescuentoItem = 0;
				}
				else
				{
					$importeSinDto = $item['cantidad'] *
							($item['incluyeimpuesto'] == 'N' || $item['incluyeimpuesto'] == '2' ?
							$item['preciosindescuento'] * $factorImpuestoInterno : ($item['preciosindescuento'] * $factorImpuestoInterno / (1.+(($valorTasaImpuesto+$tasaDetraccion)/100))));

					$totalBruto = $importeSinDto;

					// Si es bierzo toma los kilos descontados directamente para el neto gravado
					if (config('app.empresa') == 'EL BIERZO')
						$importeConDto = $item['kilodescuento'] *
								($item['incluyeimpuesto'] == 'N' || $item['incluyeimpuesto'] == '2' ?
								$item['preciosindescuento'] * $factorImpuestoInterno : ($item['preciosindescuento'] * $factorImpuestoInterno / (1.+(($valorTasaImpuesto+$tasaDetraccion)/100))));
					else
						$importeConDto = $item['cantidad'] *
								($item['incluyeimpuesto'] == 'N' || $item['incluyeimpuesto'] == '2' ?
								$item['precio'] * $factorImpuestoInterno : ($item['precio'] * $factorImpuestoInterno / (1.+(($valorTasaImpuesto+$tasaDetraccion)/100))));

					// Asigna total sin descuento porque el item ya viene neteado con el descuento de linea
					$totalNeto = $importeConDto;

					$totalDescuentoItem = $totalBruto - $totalNeto;
				}

				// Agrega descuento final
				if (($item['descuentofinal']+$porcentajeDescuentoImportePie) != 0.)
				{
					$totalDescuentoCabecera = ($totalNeto * ($item['descuentofinal'] +
										$porcentajeDescuentoImportePie) / 100.);

					$totalDescuento = $totalDescuentoCabecera;

					$totalNeto *= (1. - (($item['descuentofinal']+$porcentajeDescuentoImportePie) / 100.));
					$porcentajeDescuento = ($item['descuentofinal']+$porcentajeDescuentoImportePie);
				}

				// Agrega el descuento de linea al descuento de pie
				if ($totalDescuentoItem != 0.)
					$totalDescuento += $totalDescuentoItem;
			}
		}
		// Monto de impuesto interno del renglón (cantidad * precio bruto unitario * coef).
		// Se calcula sobre el precio con IVA incluido cuando aplica, según la convención del item.
		$montoImpuestoInternoItem = 0.;
		if ($coefImpuestoInterno > 0 && $item['cantidad'] != 0) {
			$precioBrutoUnitario = (float) $item['precio'];
			$montoImpuestoInternoItem = round(((float) $item['cantidad']) * $precioBrutoUnitario * $coefImpuestoInterno, 2);
		}

		return [
			'totalSinDescuento' => $importeSinDto,
			'totalConDescuento' => $totalNeto,
			'totalDescuento' => $totalDescuento,
			'totalDescuentoCabecera' => $totalDescuentoCabecera,
			'porcentajeDescuento' => $porcentajeDescuento,
			'impuestoInternoCoeficiente' => $coefImpuestoInterno,
			'impuestoInternoMonto' => $montoImpuestoInternoItem,
		];
	}

	/**
	 * Devuelve el listaprecio_id (interno del ERP) donde se cargan los coeficientes de impuesto
	 * interno para la empresa, o null si no está configurado. El mapa va por código de lista
	 * (facturacion.IMPUESTO_INTERNO_LISTAPRECIO_POR_EMPRESA: empresa_id => código de lista).
	 */
	public function listaprecioImpuestoInternoPorEmpresa(int $empresaId): ?int
	{
		if (array_key_exists($empresaId, $this->listaprecioImpuestoInternoPorEmpresa)) {
			return $this->listaprecioImpuestoInternoPorEmpresa[$empresaId];
		}

		$mapa = (array) config('facturacion.IMPUESTO_INTERNO_LISTAPRECIO_POR_EMPRESA', []);
		$codigo = $mapa[$empresaId] ?? null;
		if ($codigo === null || $codigo === '') {
			return $this->listaprecioImpuestoInternoPorEmpresa[$empresaId] = null;
		}

		$listaprecio = Listaprecio::query()->where('codigo', (string) $codigo)->first(['id']);
		if (! $listaprecio) {
			return $this->listaprecioImpuestoInternoPorEmpresa[$empresaId] = null;
		}

		return $this->listaprecioImpuestoInternoPorEmpresa[$empresaId] = (int) $listaprecio->id;
	}

	/**
	 * Coeficiente vigente para un artículo en la lista de impuesto interno indicada (fecha <= fechaFactura).
	 * Devuelve 0 si no hay precio cargado.
	 */
	public function coeficienteImpuestoInterno(int $articuloId, int $listaprecioId, string $fechaFactura): float
	{
		if ($articuloId <= 0 || $listaprecioId <= 0) {
			return 0.;
		}

		$cacheKey = $articuloId.'|'.$listaprecioId.'|'.$fechaFactura;
		if (array_key_exists($cacheKey, $this->coeficienteImpuestoInternoCache)) {
			return $this->coeficienteImpuestoInternoCache[$cacheKey];
		}

		try {
			$fecha = Carbon::parse($fechaFactura)->toDateString();
		} catch (\Throwable) {
			$fecha = $fechaFactura;
		}

		$precio = Precio::query()
			->where('articulo_id', $articuloId)
			->where('listaprecio_id', $listaprecioId)
			->where('fechavigencia', '<=', $fecha)
			->orderBy('fechavigencia', 'desc')
			->orderBy('id', 'desc')
			->value('precio');

		return $this->coeficienteImpuestoInternoCache[$cacheKey] = (float) ($precio ?? 0);
	}

	/**
	 * Id del tipoarticulo configurado para impuesto interno (default nombre = CIGARRILLO).
	 */
	private function tipoarticuloImpuestoInternoId(): ?int
	{
		if ($this->tipoarticuloImpuestoInternoIdResolved) {
			return $this->tipoarticuloImpuestoInternoIdCache;
		}

		$this->tipoarticuloImpuestoInternoIdResolved = true;

		return $this->tipoarticuloImpuestoInternoIdCache = Tipoarticulo::idControlContableCigarrillos();
	}

	/**
	 * Calcula el coeficiente efectivo de impuesto interno aplicable al precio bruto del ítem
	 * vendido. Expande la fórmula del artículo (si existe), respetando los opcionales elegidos
	 * y los insumos no opcionales. Por cada insumo cuyo `tipoarticulo` coincide con el
	 * configurado (default: CIGARRILLO) suma `cantidadEfectivaPorUnidadItem * coeficienteInsumo`.
	 * Si el propio artículo es de ese tipoarticulo y no se llegó a expandir nada, usa su
	 * propio coeficiente.
	 *
	 * @param  array<string|int, int|null>  $opcionalesSeleccion  (orden => articulo_id)
	 */
	public function coeficienteImpuestoInternoArticulo(
		int $articuloId,
		array $opcionalesSeleccion,
		int $empresaId,
		string $fechaFactura,
	): float {
		if ($articuloId <= 0) {
			return 0.;
		}

		$listaprecioId = $this->listaprecioImpuestoInternoPorEmpresa($empresaId);
		if ($listaprecioId === null) {
			return 0.;
		}

		$tipoCigarrillo = $this->tipoarticuloImpuestoInternoId();
		if ($tipoCigarrillo === null) {
			return 0.;
		}

		$articulo = Articulo::query()->find($articuloId, ['id', 'formula', 'tipoarticulo_id']);
		if (! $articulo) {
			return 0.;
		}

		$total = 0.;

		// Expande fórmula (no-opcionales + opcionales elegidos) y suma coeficientes de cigarrillos.
		if ($articulo->formula) {
			$opcMap = [];
			foreach ($opcionalesSeleccion as $orden => $aid) {
				$opcMap[(string) $orden] = $aid !== null && $aid !== '' ? (int) $aid : null;
			}

			$insumos = [];
			$this->expandirFormulaImpuestoInterno((int) $articulo->formula, 1., $opcMap, $insumos, 0);

			foreach ($insumos as $insumoArticuloId => $cantidadEfectiva) {
				$insumoArticulo = Articulo::query()->find($insumoArticuloId, ['id', 'tipoarticulo_id']);
				if (! $insumoArticulo || (int) $insumoArticulo->tipoarticulo_id !== $tipoCigarrillo) {
					continue;
				}
				$coefInsumo = $this->coeficienteImpuestoInterno((int) $insumoArticulo->id, $listaprecioId, $fechaFactura);
				if ($coefInsumo <= 0) {
					continue;
				}
				$total += $cantidadEfectiva * $coefInsumo;
			}
		}

		// Si el propio artículo es del tipo y no aportó nada vía fórmula, usar su coeficiente.
		if ($total <= 0 && (int) $articulo->tipoarticulo_id === $tipoCigarrillo) {
			$total += $this->coeficienteImpuestoInterno((int) $articulo->id, $listaprecioId, $fechaFactura);
		}

		return $total > 0 ? $total : 0.;
	}

	/**
	 * Expansión similar a GastronomiaFormulaConsumoService::expandFormula pero pensada solo
	 * para totalizar coeficiente de impuesto interno: respeta opcionales por orden y no
	 * persiste movimientos.
	 *
	 * @param  array<string, int|null>  $opcionalesPorOrden
	 * @param  array<int, float>  $aggregados  articulo_id => cantidadEfectivaPorUnidadItem
	 */
	private function expandirFormulaImpuestoInterno(
		int $formulaArticuloId,
		float $multiplier,
		array $opcionalesPorOrden,
		array &$aggregados,
		int $depth,
	): void {
		if ($depth > 25) {
			return; // Protege contra ciclos (consistente con GastronomiaFormulaConsumoService).
		}

		if (! array_key_exists($formulaArticuloId, $this->formulaImpuestoInternoCache)) {
			$this->formulaImpuestoInternoCache[$formulaArticuloId] = Formula_Articulo::query()
				->with(['formula_articulo_hijos' => fn ($q) => $q->orderBy('ordenopcional')->orderBy('id')])
				->find($formulaArticuloId);
		}

		$formula = $this->formulaImpuestoInternoCache[$formulaArticuloId];
		if (! $formula) {
			return;
		}

		$hijos = $formula->formula_articulo_hijos;

		// Insumos no opcionales (siempre presentes).
		foreach ($hijos->where('esopcional', false) as $hijo) {
			$this->procesarHijoImpuestoInterno($hijo, $multiplier, $opcionalesPorOrden, $aggregados, $depth);
		}

		// Opcionales: solo el elegido por cada orden contribuye.
		$opcionales = $hijos->where('esopcional', true)->groupBy(fn ($h) => (string) ($h->ordenopcional ?? '0'));
		foreach ($opcionales as $orden => $grupo) {
			$chosen = $opcionalesPorOrden[(string) $orden] ?? null;
			$decoded = \App\Support\Ventas\GastronomiaFormulaOpcionalSeleccion::decodificar($chosen);
			if ($decoded === null) {
				continue;
			}
			$match = $grupo->first(
				fn ($h) => \App\Support\Ventas\GastronomiaFormulaOpcionalSeleccion::coincideConHijo($h, $decoded)
			);
			if (! $match) {
				continue;
			}
			$this->procesarHijoImpuestoInterno($match, $multiplier, $opcionalesPorOrden, $aggregados, $depth);
		}
	}

	/**
	 * @param  array<string, int|null>  $opcionalesPorOrden
	 * @param  array<int, float>  $aggregados
	 */
	private function procesarHijoImpuestoInterno(
		$hijo,
		float $multiplier,
		array $opcionalesPorOrden,
		array &$aggregados,
		int $depth,
	): void {
		$factorLinea = (float) $hijo->cantidad * FormulaArticuloFactorCosto::efectivo($hijo->factorcosto);
		$mult = $multiplier * $factorLinea;

		if ($hijo->formula_hija_id) {
			$this->expandirFormulaImpuestoInterno((int) $hijo->formula_hija_id, $mult, $opcionalesPorOrden, $aggregados, $depth + 1);

			return;
		}

		if ($hijo->articulo_id) {
			$aid = (int) $hijo->articulo_id;
			$aggregados[$aid] = ($aggregados[$aid] ?? 0) + $mult;
		}
	}
}

