<?php
namespace App\Services\Caja;

use Symfony\Component\Process\Process;
use Symfony\Component\Process\Exception\ProcessFailedException;
use App\Repositories\Configuracion\SeteosalidaRepositoryInterface;
use App\Repositories\Caja\Caja_MovimientoRepositoryInterface;
use App\Repositories\Caja\Caja_Movimiento_CuentacajaRepositoryInterface;
use App\Repositories\Caja\Caja_Movimiento_EstadoRepositoryInterface;
use App\Repositories\Caja\Caja_Movimiento_ArchivoRepositoryInterface;
use App\Repositories\Caja\CobranzaRepositoryInterface;
use App\Repositories\Caja\Cobranza_ComprobanteRepositoryInterface;
use App\Repositories\Caja\Cobranza_RetencionRepositoryInterface;
use App\Repositories\Caja\Cobranza_EstadoRepositoryInterface;
use App\Repositories\Caja\Cobranza_ArchivoRepositoryInterface;
use App\Repositories\Caja\ChequeRepositoryInterface;
use App\Repositories\Caja\Tipotransaccion_CajaRepositoryInterface;
use App\Repositories\Caja\ConceptogastoRepositoryInterface;
use App\Repositories\Ventas\ClienteRepositoryInterface;
use App\Repositories\Ventas\Cliente_CuentacorrienteRepositoryInterface;
use App\Repositories\Ventas\Cliente_Cuentacorriente_AplicacionRepositoryInterface;
use App\Repositories\Contable\TipoasientoRepositoryInterface;
use App\Repositories\Caja\CuentacajaRepositoryInterface;
use App\Repositories\Caja\MediopagoRepositoryInterface;
use App\Repositories\Contable\CuentacontableRepositoryInterface;
use App\Repositories\Contable\CentrocostoRepositoryInterface;
use App\Repositories\Contable\AsientoRepositoryInterface;
use App\Repositories\Contable\Asiento_MovimientoRepositoryInterface;
use App\Repositories\Configuracion\Retencion_CobranzaRepositoryInterface;
use App\Repositories\Configuracion\MonedaRepositoryInterface;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Models\Caja\Banco;
use App\Models\Caja\Tipotransaccion_Caja;
use App\Support\Caja\CobranzaGrabacionConfigSupport;
use App\Support\Caja\CobranzaNumeracionTransaccion;
use App\Support\Caja\CobranzaTiposObligatoriosSupport;
use App\Support\Caja\CobranzaPromedioPagoSupport;
use App\Support\Caja\CobranzaRepartoPreferenciasUsuario;
use App\Support\Caja\IngresoEgresoAnitaNumeracionSupport;
use App\Support\Caja\IngresoEgresoAnitaTesmovSupport;
use App\Support\Caja\ChequePropioInstrumentoSupport;
use App\Support\Caja\AnitaSync\CobranzaAnitaCheBanEsquemaSupport;
use App\Models\Ventas\Transporte;
use App\Support\Contable\PeriodoContableCierreSupport;
use App\Support\Contable\CuentacontableEmpresaHomologacionSupport;
use App\Support\Contable\CuentaAutomaticaClaves;
use App\Support\Contable\CuentaAutomaticaResolver;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Models\Contable\Cuentacontable;
use App\Services\Caja\CobranzaDescuentoNotaCreditoService;
use App\Services\Ordenventa\OrdenventaService;
use App\Models\Configuracion\Empresa;
use App\Models\Configuracion\Localidad;
use App\Models\Configuracion\Moneda;
use App\Models\Caja\Cobranza;
use App\Models\Caja\Caja_Movimiento;
use App\Models\Caja\Caja_Movimiento_Estado;
use App\Models\Caja\Cobranza_Estado;
use App\Models\Ventas\Venta;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Cliente_Cuentacorriente;
use App\Services\Ventas\ClienteRetenidoAfipAvisoService;
use App\Support\Ventas\ArcaPadronClienteOperacionValidacionSupport;
use App\Support\Ventas\ClientePoliticaComercialSupport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use LynX39\LaraPdfMerger\Facades\PdfMerger;
use Carbon\Carbon;
use App;
use Auth;
use DB;
use Exception;
use PDF;
use App\ApiAnita;
use App\Jobs\Caja\ReplicarAnitaCobranzaJob;
use App\Jobs\Caja\ReplicarAnitaCobranzaMostradorJob;
use App\Support\Ventas\PedidoFacturaAnitaDeferSupport;

class CobranzaService 
{
	private $caja_movimientoRepository;
    private $caja_movimiento_cuentacajaRepository;
    private $caja_movimiento_estadoRepository;
    private $caja_movimiento_archivoRepository;
	private $cobranzaRepository;
	private $cobranza_comprobanteRepository;
	private $cobranza_retencionRepository;
	private $cobranza_estadoRepository;
	private $cobranza_archivoRepository;
	private $chequeRepository;
	private $tipoasientoRepository;
	private $cuentacontableRepository;
    private $centrocostoRepository;
	private $asientoRepository;
	private $asiento_movimientoRepository;
	private $cuentacajaRepository;
	private $tipotransaccion_cajaRepository;
	private $conceptogastoRepository;
	private $retencion_cobranzaRepository;
	private $clienteRepository;
	private $cliente_cuentacorrienteRepository;
	private $cliente_cuentacorriente_aplicacionRepository;
	private $monedaRepository;
	private $empresaRepository;
	private $ordenventaService;

    public function __construct(Caja_MovimientoRepositoryInterface $caja_movimientorepository,
                                Caja_Movimiento_CuentacajaRepositoryInterface $caja_movimiento_cuentacajarepository,
                                Caja_Movimiento_EstadoRepositoryInterface $caja_movimiento_estadorepository,
                                Caja_Movimiento_ArchivoRepositoryInterface $caja_movimiento_archivorepository,
								CobranzaRepositoryInterface $cobranzaRepository,
								Cobranza_ComprobanteRepositoryInterface $cobranza_comprobanteRepository,
								Cobranza_RetencionRepositoryInterface $cobranza_retencionRepository,
								Cobranza_EstadoRepositoryInterface $cobranza_estadoRepository,
								Cobranza_ArchivoRepositoryInterface $cobranza_archivoRepository,
								ChequeRepositoryInterface $chequeRepository,
								ConceptogastoRepositoryInterface $conceptogastorepository,
								TipoasientoRepositoryInterface $tipoasientorepository,
								CuentacajaRepositoryInterface $cuentacajarepository,
								MediopagoRepositoryInterface $mediopagorepository,
								CuentacontableRepositoryInterface $cuentacontablerepository,
                                CentroCostoRepositoryInterface $centrocostorepository,
								AsientoRepositoryInterface $asientorepository,
								Asiento_MovimientoRepositoryInterface $asiento_movimientorepository,
								SeteosalidaRepositoryInterface $seteosalidarepository,
								TipoTransaccion_CajaRepositoryInterface $tipotransaccion_cajarepository,
								Retencion_CobranzaRepositoryInterface $retencion_cobranzaRepository,
								ClienteRepositoryInterface $clienterepository,
								Cliente_CuentacorrienteRepositoryInterface $cliente_cuentacorrienterepository,
								Cliente_Cuentacorriente_AplicacionRepositoryInterface $cliente_cuentacorriente_aplicacionrepository,
								MonedaRepositoryInterface $monedaRepository,
								EmpresaRepositoryInterface $empresarepository,
								OrdenventaService $ordenventaService,
								)
    {
		$this->caja_movimientoRepository = $caja_movimientorepository;
        $this->caja_movimiento_cuentacajaRepository = $caja_movimiento_cuentacajarepository;
        $this->caja_movimiento_estadoRepository = $caja_movimiento_estadorepository;
        $this->caja_movimiento_archivoRepository = $caja_movimiento_archivorepository;
		$this->cobranzaRepository = $cobranzaRepository;
		$this->cobranza_comprobanteRepository = $cobranza_comprobanteRepository;
		$this->cobranza_retencionRepository = $cobranza_retencionRepository;
		$this->cobranza_estadoRepository = $cobranza_estadoRepository;
		$this->cobranza_archivoRepository = $cobranza_archivoRepository;
		$this->chequeRepository = $chequeRepository;
		$this->conceptogastoRepository = $conceptogastorepository;
		$this->tipoasientoRepository = $tipoasientorepository;
		$this->asientoRepository= $asientorepository;
		$this->asiento_movimientoRepository= $asiento_movimientorepository;
		$this->seteoSalidaRepository = $seteosalidarepository;
		$this->cuentacajaRepository = $cuentacajarepository;
		$this->cuentacontableRepository = $cuentacontablerepository;
        $this->centrocostoRepository = $centrocostorepository;
		$this->tipotransaccion_cajaRepository = $tipotransaccion_cajarepository;
		$this->retencion_cobranzaRepository = $retencion_cobranzaRepository;
		$this->clienteRepository = $clienterepository;
		$this->cliente_cuentacorrienteRepository = $cliente_cuentacorrienterepository;
		$this->cliente_cuentacorriente_aplicacionRepository = $cliente_cuentacorriente_aplicacionrepository;
		$this->mediopagoRepository = $mediopagorepository;
		$this->monedaRepository = $monedaRepository;
		$this->empresaRepository = $empresarepository;
		$this->ordenventaService = $ordenventaService;
    }

	public function guardaCobranza($request, $origen = null)
	{
		try {
			CobranzaTiposObligatoriosSupport::assertDisponibles();
			session(['empresa_id' => $request->empresa_id]);
			$data = $request->all();
			$this->aplicarRepartoBierzoEnData($data);

			PeriodoContableCierreSupport::assertOperacionPermitida(
				(int) ($data['empresa_id'] ?? 0),
				(string) ($data['fecha'] ?? date('Y-m-d')),
				PeriodoContableCierreSupport::ALCANCE_COBRANZA
			);
			$this->assertPadronClienteCobranza($data);

			// Crea estado según la empresa (Configuración → Caja → Configuración de cobranzas).
			$data['fechas'][] = Carbon::now();
			if (CobranzaGrabacionConfigSupport::esConPrecarga((int) ($data['empresa_id'] ?? 0)))
			{
				$data['estados'][] = Cobranza_Estado::$enumEstado[1]['nombre'];
				$data['observacionestados'][] = "Alta de Pre Carga";
				$data['estado'] = Cobranza_Estado::$enumEstado[1]['nombre'];
			}
			else
			{
				$data['estados'][] = Cobranza_Estado::$enumEstado[0]['nombre'];
				$data['observacionestados'][] = "Alta de Cobranza";
				$data['estado'] = Cobranza_Estado::$enumEstado[0]['nombre'];
			}
			$data['usuario_ids'][] = Auth::user()->id;
			$this->aplicarTipoCobranzaSegunComprobantes($data);

			return CobranzaNumeracionTransaccion::conExclusividad(
				(int) $data['empresa_id'],
				(int) $data['tipotransaccion_caja_id'],
				function () use ($data, $request, $origen) {
					$data['numerotransaccion'] = CobranzaNumeracionTransaccion::calcularSiguienteNumeroSecuencialBd(
						(int) $data['empresa_id'],
						(int) $data['tipotransaccion_caja_id'],
					);
					$data['usuario_id'] = Auth::user()->id;

					if (! isset($data['detalle']) || trim((string) $data['detalle']) === '') {
						$abrev = IngresoEgresoAnitaNumeracionSupport::abreviaturaTipo((int) $data['tipotransaccion_caja_id']);
						$prefijo = $abrev === 'COA' ? 'COA' : 'Cobranza';
						$data['detalle'] = $prefijo.' Nro. '.$data['numerotransaccion'];
					}

					if (isset($data['ordenventa_id']) && $data['ordenventa_id'] > 0) {
						$ordenventa = $this->ordenventaService->leeOrdenVenta($data['ordenventa_id']);

						if ($ordenventa) {
							$data['detalle'] .= ' Orden de Venta Nro. '.$ordenventa->numeroordenventa;
						}
					}

					$this->completarDetalleCobranza($data);

					if ($origen) {
						$this->procesarDescuentosAntesDeGrabar($data);

						$cobranza = $this->cobranzaRepository->create($data);

						if (! $cobranza) {
							throw new Exception('Error en grabacion');
						}

						Self::agrega($data, $cobranza, $request);
						$this->persistirDescuentosCobranza($cobranza->id, $data);
						$avisosCae = $this->completarCaesDescuentosTrasCommit($data);
						$avisoPolitica = $this->aplicarPoliticaTrasCobranzaConfirmada($data);

						return $this->respuestaExitoGrabacionCobranza($cobranza, $request, $avisoPolitica, $avisosCae);
					} else {
						$diferirAnita = false;
						$payloadAnita = null;
						DB::beginTransaction();
						try {
							$this->procesarDescuentosAntesDeGrabar($data);

							$cobranza = $this->cobranzaRepository->create($data);

							if ($cobranza == 'Error') {
								throw new Exception('Error en grabacion');
							}

							if ($cobranza) {
								Self::agrega($data, $cobranza, $request);
								$this->persistirDescuentosCobranza($cobranza->id, $data);
							}

							if ($cobranza) {
								$data['cobranza_id'] = $cobranza->id;
							}

							$diferirAnita = $this->debeDiferirAnitaCobranza();
							$payloadAnita = $diferirAnita ? $this->payloadAnitaMostradorEncolable($data) : null;
							if ($diferirAnita && $payloadAnita === null) {
								$diferirAnita = false;
							}

							if (! $diferirAnita) {
								$anita = self::grabaAnita(
									$data['fecha'],
									$this->tipoPagoAnitaDesdeData($data),
									'X',
									0,
									$data['numerotransaccion'],
									$data['totalfinalcobranza'],
									$data['cotizacion_cobranza'],
									$data['detalle'],
									$data['empresa_id'],
									$data,
								);

								if (isset($anita['error'])) {
									throw new Exception('Error en grabacion anita. '.$anita['mensaje']);
								}
							}

							if (($data['ordenventa_id'] ?? 0) > 0) {
								$this->ordenventaService->marcaOrdenVentaCobrada($data['ordenventa_id']);
							}

							DB::commit();
						} catch (\Exception $e) {
							DB::rollback();

							return ['errores' => $e->getMessage()];
						}

						$avisosCae = $this->completarCaesDescuentosTrasCommit($data);

						if ($diferirAnita && is_array($payloadAnita)) {
							$this->encolarAnitaCobranza((int) $cobranza->id, $payloadAnita);
						}

						$avisoPolitica = $this->aplicarPoliticaTrasCobranzaConfirmada($data);

						return $this->respuestaExitoGrabacionCobranza($cobranza, $request, $avisoPolitica, $avisosCae);
					}
				},
			);
		} catch (\Throwable $e) {
			Log::error('cobranza.guarda.fallo', [
				'message' => $e->getMessage(),
				'file' => $e->getFile(),
				'line' => $e->getLine(),
				'empresa_id' => $request->empresa_id ?? null,
				'tipotransaccion_caja_id' => $request->tipotransaccion_caja_id ?? null,
			]);

			return ['errores' => $e->getMessage()];
		}
	}

	private function agrega($data, $cobranza, $request)
	{
		$data['cobranza_id'] = $cobranza->id;

		$cobranza_comprobante = $this->cobranza_comprobanteRepository->create($data, $cobranza->id);
		
		$cobranza_retencion = $this->cobranza_retencionRepository->create($data, $cobranza->id);
		$cobranza_estado = $this->cobranza_estadoRepository->create($data, $cobranza->id);
		$cobranza_archivo = $this->cobranza_archivoRepository->create($request, $cobranza->id);

		$caja_movimiento = $this->caja_movimientoRepository->create($data);
		$caja_movimiento_cuentacaja = $this->caja_movimiento_cuentacajaRepository->create($data, $caja_movimiento->id);

   		// Crea estado
		$data['fechas'] = []; $data['estados'] = []; $data['observacionestados'] = [];

	   	$data['fechas'][] = Carbon::now();
	   	$data['estados'][] = Caja_Movimiento_Estado::$enumEstado[0]['valor'];
	   	$data['observacionestados'][] = "Alta de Movimiento de Caja";

		$caja_movimiento_estado = $this->caja_movimiento_estadoRepository->create($data, $caja_movimiento->id);

		// Graba cheques
		$cheque = $this->chequeRepository->guardarChequeCobranza($data, 'create', $cobranza->id);

		// Graba asiento contable
		if (isset($data['cuentacontable_ids']) && $data['estado'] != Cobranza_Estado::$enumEstado[1]['nombre'])
		{
			// Busca tipo de asiento de tesoreria
			$tipoasiento = $this->tipoasientoRepository->findPorAbreviatura('TES');

			if ($tipoasiento)
				$data['tipoasiento_id'] = $tipoasiento->id;
			else
				throw new Exception('Error en grabacion, no existe tipo de asiento de tesoreria');

			// Arma el asiento contable
			$data = $this->asignarIdsAsientoDesdeFormulario($data);
			$data['cobranza_id'] = $cobranza->id;

			$data['observacion'] = $data['detalle'];

			if (! is_array($data['observaciones'] ?? null)) {
				$data['observaciones'] = [];
			}
			for ($i = 0; $i < count($data['observaciones']); $i++)
			{
				if ($data['observaciones'][$i] == null)
					$data['observaciones'][$i] = $data['detalle'];
			}

			$asiento = $this->asientoRepository->create($data);

			if ($asiento == 'Error')
				throw new Exception('Error en grabacion anita.');

			if ($asiento)
				$asiento_movimiento = $this->asiento_movimientoRepository->create($data, $asiento->id);
		}

		app(CobranzaPagoDeMasCoaService::class)->sincronizar($data, (int) $cobranza->id);
	}

	/**
	 * Sin comprobantes aplicados la cobranza es COA. Si se aplican facturas, es COB.
	 *
	 * @param  array<string, mixed>  $data
	 */
	private function aplicarTipoCobranzaSegunComprobantes(array &$data, $existente = null): void
	{
		if (! empty($data['venta_id'])) {
			return;
		}

		$coaId = $this->tipoCajaIdPorAbreviatura('COA');
		$cobId = $this->tipoCajaIdPorAbreviatura('COB');
		$sinComprobantes = $this->cobranzaSinComprobantesAplicados($data);

		if ($sinComprobantes) {
			if ($coaId <= 0) {
				throw new Exception('No hay tipo de transacción de caja COA. No se puede grabar un cobro anticipado.');
			}
			$data['tipotransaccion_caja_id'] = $coaId;
			$this->renombrarDetalleCobranza($data, 'Cobranza', 'COA');

			return;
		}

		$actual = (int) ($data['tipotransaccion_caja_id'] ?? 0);
		if ($cobId <= 0) {
			return;
		}
		if ($coaId > 0 && $actual === $coaId) {
			$data['tipotransaccion_caja_id'] = $cobId;
			$this->renombrarDetalleCobranza($data, 'COA', 'Cobranza');

			return;
		}

		if ($actual === $cobId) {
			return;
		}
		// El formulario de edición no reenvía venta_id: se mira el grabado.
		if ((int) ($existente->venta_id ?? 0) > 0) {
			return;
		}
		// Una cobranza histórica conserva su tipo: pasarla a COB con el mismo número
		// puede chocar con la serie COB. Para eso está caja:corregir-cobranzas-tipo-cob.
		if ($actual > 0 && $actual === (int) ($existente->tipotransaccion_caja_id ?? 0)) {
			return;
		}
		if (CobranzaTiposObligatoriosSupport::respetaConComprobantes(
			IngresoEgresoAnitaNumeracionSupport::abreviaturaTipo($actual)
		)) {
			return;
		}

		$data['tipotransaccion_caja_id'] = $cobId;
	}

	/**
	 * @param  array<string, mixed>  $data
	 */
	private function cobranzaSinComprobantesAplicados(array $data): bool
	{
		$ids = $data['idcuentacorrientes'] ?? [];
		$montos = $data['montoaplicadocomprobantes'] ?? [];
		if (! is_array($ids)) {
			return true;
		}

		foreach ($ids as $i => $ccId) {
			if ((int) $ccId > 0 && abs((float) ($montos[$i] ?? 0)) > 0.01) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @param  array<string, mixed>  $data
	 */
	private function renombrarDetalleCobranza(array &$data, string $desde, string $hacia): void
	{
		$numero = trim((string) ($data['numerotransaccion'] ?? ''));
		$detalle = trim((string) ($data['detalle'] ?? ''));
		if ($numero === '' || $detalle === '') {
			return;
		}
		$desdeMarca = $desde.' Nro. '.$numero;
		$haciaMarca = $hacia.' Nro. '.$numero;
		$reemplazado = preg_replace(
			'/'.preg_quote($desdeMarca, '/').'(?!\d)/',
			$haciaMarca,
			$detalle,
			1
		);
		if (is_string($reemplazado) && $reemplazado !== $detalle) {
			$data['detalle'] = $reemplazado;
		}
	}

	/**
	 * El detalle automático («Cobranza Nro.» / «COA Nro.») lleva el cliente adelante
	 * para que caja, asiento y Anita graben el mismo texto.
	 *
	 * @param  array<string, mixed>  $data
	 */
	private function completarDetalleCobranza(array &$data): void
	{
		$detalle = trim((string) ($data['detalle'] ?? ''));
		if ($detalle === '') {
			$numero = trim((string) ($data['numerotransaccion'] ?? ''));
			if ($numero !== '') {
				$abrev = IngresoEgresoAnitaNumeracionSupport::abreviaturaTipo((int) ($data['tipotransaccion_caja_id'] ?? 0));
				$prefijo = $abrev === 'COA' ? 'COA' : 'Cobranza';
				$detalle = $prefijo.' Nro. '.$numero;
			}
		}

		$nombre = $this->nombreClienteCobranza($data);
		if ($nombre !== '' && ! $this->detalleIncluyeCliente($detalle, $nombre)) {
			$detalle = $detalle === '' ? $nombre : ($nombre.' - '.$detalle);
		}

		if ($detalle !== '') {
			$data['detalle'] = mb_substr($detalle, 0, 255);
		}
	}

	/**
	 * @param  array<string, mixed>  $data
	 */
	private function nombreClienteCobranza(array $data): string
	{
		$nombre = trim((string) ($data['nombrecliente'] ?? ''));
		if ($nombre !== '') {
			return $nombre;
		}

		$clienteId = (int) ($data['cliente_id'] ?? 0);
		if ($clienteId <= 0) {
			return '';
		}

		$cliente = $this->clienteRepository->find($clienteId);

		return trim((string) ($cliente->nombre ?? ''));
	}

	private function detalleIncluyeCliente(string $detalle, string $nombre): bool
	{
		if ($nombre === '' || $detalle === '') {
			return false;
		}

		return mb_stripos($detalle, $nombre) !== false;
	}

	private function tipoCajaIdPorAbreviatura(string $abreviatura): int
	{
		return (int) (Tipotransaccion_Caja::query()
			->whereRaw('UPPER(TRIM(abreviatura)) = ?', [strtoupper(trim($abreviatura))])
			->value('id') ?? 0);
	}

	/**
	 * Tipo de recibo en Anita (pag_tipo / aplv_tipo_cob).
	 * COA = cobro anticipado; COB = cobranza; COC si el tipo de caja lo declara.
	 */
	public function tipoPagoAnitaDesdeData(array $data): string
	{
		return self::tipoPagoAnitaDesdeTipoCajaId((int) ($data['tipotransaccion_caja_id'] ?? 0));
	}

	public static function tipoPagoAnitaDesdeTipoCajaId(int $tipotransaccionCajaId): string
	{
		$abrev = strtoupper(trim(IngresoEgresoAnitaNumeracionSupport::abreviaturaTipo($tipotransaccionCajaId)));

		return match ($abrev) {
			'COA' => 'COA',
			'COC' => 'COC',
			default => 'COB',
		};
	}

    public function actualizaCobranza($request, $id, $origen = null)
    {
        session(['empresa_id' => $request->empresa_id]);
		$data = $request->all();
		$this->aplicarRepartoBierzoEnData($data);

		try {
			CobranzaTiposObligatoriosSupport::assertDisponibles();
			$existente = $this->cobranzaRepository->find($id);
			$clienteGrabado = (int) ($existente->cliente_id ?? 0);
			$clienteRequest = (int) ($data['cliente_id'] ?? 0);
			if ($clienteGrabado > 0 && $clienteRequest > 0 && $clienteRequest !== $clienteGrabado) {
				return ['errores' => 'No se puede cambiar el cliente de una cobranza ya grabada. Revierta o anule y cargue una nueva.'];
			}
			// Candado: el cliente de una cobranza grabada no se mueve (CC / Anita quedarían inconsistentes).
			if ($clienteGrabado > 0) {
				$data['cliente_id'] = $clienteGrabado;
			}

			PeriodoContableCierreSupport::assertOperacionPermitida(
				(int) ($data['empresa_id'] ?? 0),
				(string) ($data['fecha'] ?? date('Y-m-d')),
				PeriodoContableCierreSupport::ALCANCE_COBRANZA
			);
			$this->assertPadronClienteCobranza($data);

			// Crea estado
			$data['fechas'][] = Carbon::now();
			$data['estados'][] = $data['estado'];
			$data['observacionestados'][] = "Actualización de Cobranza";
			$data['usuario_ids'][] = Auth::user()->id;
			$this->aplicarTipoCobranzaSegunComprobantes($data, $existente);

			if ($origen) {
				Self::actualiza($data, $id, $request);
			} else {
				DB::beginTransaction();
				try {
					Self::actualiza($data, $id, $request);

					if (($data['ordenventa_id'] ?? 0) > 0) {
						$this->ordenventaService->marcaOrdenVentaCobrada($data['ordenventa_id']);
					}

					DB::commit();
				} catch (\Exception $e) {
					DB::rollback();
					Log::error('cobranza.actualiza.fallo', [
						'message' => $e->getMessage(),
						'file' => $e->getFile(),
						'line' => $e->getLine(),
						'cobranza_id' => $id,
						'estado' => $data['estado'] ?? null,
					]);

					return ['errores' => $e->getMessage()];
				}
			}

			$ok = ['mensaje' => 'ok'];
			$avisosCae = $this->completarCaesDescuentosTrasCommit($data);
			if ($avisosCae !== []) {
				$ok['avisos_cae'] = $avisosCae;
			}
			$avisoPolitica = $this->aplicarPoliticaTrasCobranzaConfirmada($data);
			if ($avisoPolitica) {
				$ok['aviso_politica'] = $avisoPolitica;
			}

			return $ok;
		} catch (\Throwable $e) {
			Log::error('cobranza.actualiza.fallo', [
				'message' => $e->getMessage(),
				'file' => $e->getFile(),
				'line' => $e->getLine(),
				'cobranza_id' => $id,
				'estado' => $data['estado'] ?? null,
			]);

			return ['errores' => $e->getMessage()];
		}
    }

	private function actualiza($data, $id, $request)
	{
		$this->completarDetalleCobranza($data);
		$this->procesarDescuentosAntesDeGrabar($data);

		// Graba cobranza 
		$cobranza = $this->cobranzaRepository->update($data, $id);

		$cobranza_comprobante = $this->cobranza_comprobanteRepository->update($data, $id);
		$cobranza_retencion = $this->cobranza_retencionRepository->update($data, $id);
		$cobranza_estado = $this->cobranza_estadoRepository->update($data, $id);
		$cobranza_archivo = $this->cobranza_archivoRepository->update($request, $id);

		// Graba movimiento de caja
		$caja_movimiento_id = $data['caja_movimiento_id'];

		$data['cobranza_id'] = $id;

		$caja_movimiento = $this->caja_movimientoRepository->update($data, $caja_movimiento_id);

		if ($caja_movimiento === 'Error')
			throw new Exception('Error en grabacion anita.');

		// Graba movimientos de cuentas de caja
		$this->caja_movimiento_cuentacajaRepository->update($data, $caja_movimiento_id);

		// Graba movimientos de estados del movimiento de caja
		$this->caja_movimiento_estadoRepository->update($data, $caja_movimiento_id);

		// Graba cheques 
		$cheque = $this->chequeRepository->guardarChequeCobranza($data, 'update', $id);

		// Graba asiento
		if (isset($data['cuentacontable_ids']) && $data['estado'] != Cobranza_Estado::$enumEstado[1]['nombre'])
		{
			// Busca el asiento correspondiente a la cobranza
			$asiento = $this->asientoRepository->leeAsientoPorClave($id, 'cobranza_id');
			$asientoLista = is_countable($asiento) ? $asiento : [];

			if (count($asientoLista) > 0)
			{
				$asiento_id = $asientoLista[0]->id;
				$data['tipoasiento_id'] = $asientoLista[0]->tipoasiento_id;
				$data['numeroasiento'] = $asientoLista[0]->numeroasiento;
			}

			// Arma el asiento contable
			$data = $this->asignarIdsAsientoDesdeFormulario($data);
			$data['cobranza_id'] = $id;
			$data['observacion'] = $data['detalle'];

			for ($i = 0; $i < count($data['observaciones']); $i++)
			{
				if ($data['observaciones'][$i] == null)
					$data['observaciones'][$i] = $data['detalle'];
			}

			if (count($asientoLista) > 0)
			{
				// Busca tipo de asiento de tesoreria
				$tipoasiento = $this->tipoasientoRepository->findPorAbreviatura('TES');

				if ($tipoasiento)
					$data['tipoasiento_id'] = $tipoasiento->id;

				$data['tipo'] = $this->tipoPagoAnitaDesdeData($data);
				$data['letra'] = 'X';
				$data['sucursal'] = 0;
				$data['nro'] = $data['numerotransaccion'];

				$asiento = $this->asientoRepository->update($data, $asiento_id);

				if ($asiento === 'Error')
					throw new Exception('Error en grabacion anita.');

				// Graba movimientos del asiento
				$this->asiento_movimientoRepository->update($data, $asiento_id);
			}
			else
			{
				// Busca tipo de asiento de tesoreria
				$tipoasiento = $this->tipoasientoRepository->findPorAbreviatura('TES');

				if ($tipoasiento)
					$data['tipoasiento_id'] = $tipoasiento->id;
				else
					throw new Exception('Error en grabacion, no existe tipo de asiento de tesoreria');

				$data['tipo'] = $this->tipoPagoAnitaDesdeData($data);
				$data['letra'] = 'X';
				$data['sucursal'] = 0;
				$data['nro'] = $data['numerotransaccion'];

				// El asiento es con fecha de hoy
				$data['fecha'] = Carbon::now()->format("Y-m-d");

				$asiento = $this->asientoRepository->create($data);

				if ($asiento == 'Error')
					throw new Exception('Error en grabacion anita.');

				if ($asiento)
					$asiento_movimiento = $this->asiento_movimientoRepository->create($data, $asiento->id);
			}
		}
		app(CobranzaPagoDeMasCoaService::class)->sincronizar($data, (int) $id);

		$this->persistirDescuentosCobranza($id, $data);
	}

	/**
	 * Anita controla_cliente_afip en cobro: bloquea y avisa al vendedor si el padrón no cuadra.
	 *
	 * @param  array<string, mixed>  $data
	 */
	private function assertPadronClienteCobranza(array $data): void
	{
		$clienteId = (int) ($data['cliente_id'] ?? 0);
		if ($clienteId <= 0) {
			return;
		}

		$cliente = Cliente::query()->find($clienteId);
		if (! $cliente) {
			return;
		}

		$resultado = ArcaPadronClienteOperacionValidacionSupport::evaluarOperacion($cliente);
		if ($resultado['ok'] ?? false) {
			return;
		}

		$motivo = (string) ($resultado['error'] ?? 'Problemas en ARCA: el cliente no cumple la validación del padrón.');
		app(ClienteRetenidoAfipAvisoService::class)->despachar($clienteId, [
			'motivo' => $motivo,
		]);

		throw new Exception($motivo);
	}

	/**
	 * @param  array<string, mixed>  $data
	 */
	private function procesarDescuentosAntesDeGrabar(array &$data): void
	{
		/** @var CobranzaDescuentoNotaCreditoService $descuentoService */
		$descuentoService = app(CobranzaDescuentoNotaCreditoService::class);
		$descuentos = $descuentoService->parseDescuentosDesdeRequest($data);

		if ($descuentos === []) {
			$data['_cobranza_descuentos'] = [];
			$data['_cobranza_descuentos_emitidos'] = [];

			return;
		}

		if (! can('generar-nota-de-credito', false)) {
			throw new Exception('No tiene permiso para generar notas de crédito por descuento en cobranza.');
		}

		$data['_cobranza_descuentos'] = $descuentos;
		$data['_cobranza_descuentos_emitidos'] = [];

		if (CobranzaDescuentoNotaCreditoService::debeEmitirNotasCredito((string) ($data['estado'] ?? ''))) {
			$data['_cobranza_descuentos_emitidos'] = $descuentoService->emitirDescuentosPendientes($data, $descuentos);
		}
	}


	/**
	 * @param  array<string, mixed>  $data
	 */
	private function persistirDescuentosCobranza(int $cobranzaId, array $data): void
	{
		$descuentos = $data['_cobranza_descuentos'] ?? [];
		if ($descuentos === []) {
			return;
		}

		/** @var CobranzaDescuentoNotaCreditoService $descuentoService */
		$descuentoService = app(CobranzaDescuentoNotaCreditoService::class);
		$emitidos = $data['_cobranza_descuentos_emitidos'] ?? [];
		$descuentoService->persistirDescuentos($cobranzaId, $descuentos, $emitidos);
	}

	/**
	 * CAE de NCP/NCL de descuento: solo después de confirmar la cobranza.
	 *
	 * @param  array<string, mixed>  $data
	 * @return list<string>
	 */
	private function completarCaesDescuentosTrasCommit(array $data): array
	{
		$emitidos = $data['_cobranza_descuentos_emitidos'] ?? [];
		if (! is_array($emitidos) || $emitidos === []) {
			return [];
		}

		/** @var CobranzaDescuentoNotaCreditoService $descuentoService */
		$descuentoService = app(CobranzaDescuentoNotaCreditoService::class);

		return $descuentoService->completarCaesTrasCommit($emitidos);
	}

	public function generaAsientoContable(array $data)
	{
		$datosCaja = $this->decodeListaAsiento($data['datoscaja'] ?? []);
		$datosContables = $this->decodeListaAsiento($data['datoscontables'] ?? []);
		$datosCheque = $this->decodeListaAsiento($data['datoscheques'] ?? []);
		$datosRetencion = $this->decodeListaAsiento($data['datosretenciones'] ?? []);
		$datosComprobantes = $this->decodeListaAsiento($data['datoscomprobantes'] ?? []);
		$tipotransaccion_caja_id = is_numeric($data['tipotransaccion_caja_id'] ?? null)
			? (int) $data['tipotransaccion_caja_id']
			: (int) json_decode($data['tipotransaccion_caja_id'] ?? '0');
		$empresa_id = is_numeric($data['empresa_id'] ?? null)
			? (int) $data['empresa_id']
			: (int) json_decode($data['empresa_id'] ?? '0');

		$tipotransaccion_caja = $this->tipotransaccion_cajaRepository->find($tipotransaccion_caja_id);
		$signo = 1;
		if ($tipotransaccion_caja)
		{
			if ($tipotransaccion_caja->signo == 'I')
				$signo = 1;
			else
				$signo = -1;
		}

		// Arma cuentas contables de cada imputacion de caja
		$asiento = [];
		if (count($datosContables) > 0)
		{
			foreach($datosContables as $imputacionContable)
			{
				$cuentacontable = $this->cuentacontableRepository->find($imputacionContable->cuentacontable_ids);

				if ($cuentacontable)
				{
					if ($imputacionContable->debeasientos != 0)
						$d_h = 'D';
					else
						$d_h = 'H';

					$asiento[] = [ 'cuentacontable_id' => $imputacionContable->cuentacontable_ids,
							'codigo' => $cuentacontable->codigo,
							'nombre' => $cuentacontable->nombre,
							'moneda_id' => $imputacionContable->monedaasiento_ids,
							'cotizacion' => $imputacionContable->cotizacionasientos,
							'centrocosto_id' => $imputacionContable->centrocostoasiento_ids,
							'debe' => $imputacionContable->debeasientos,
							'haber' => $imputacionContable->haberasientos,
							'd_h' => $d_h,
							'observacion' => $imputacionContable->observacionasientos,
							'carga_cuentacontable_manual' => $imputacionContable->carga_cuentacontable_manuales
							];
				}
			}
		}
		else
		{
			foreach($datosCaja as $movimiento)
			{
				// Busca la cuenta contable de la cuenta de caja 
				$cuentacaja = $this->cuentacajaRepository->find($movimiento->cuentacaja_ids);

				// Busca si la imputacion ya existe
				if ($cuentacaja)
				{
					if ((float) $movimiento->montos * $signo > 0)
						$d_h = 'D';
					else
						$d_h = 'H';

					Self::agregaCuenta(
						$asiento,
						CuentacontableEmpresaHomologacionSupport::idParaEmpresa((int) $cuentacaja->cuentacontable_id, $empresa_id),
						$movimiento->moneda_ids,
						$movimiento->cotizaciones,
						$d_h,
						$movimiento->montos
					);
				}
			}

			// Agrega cuentas de cheques
			foreach($datosCheque as $cheque)
			{
				$montoCheque = (float) ($cheque->montos ?? 0);
				if (abs($montoCheque) < 0.000001) {
					continue;
				}

				$cuentacontable = $this->resolverCuentaValoresADepositar((int) $empresa_id);

				if ($cuentacontable)
				{
					if ($montoCheque * $signo > 0)
						$d_h = 'D';
					else
						$d_h = 'H';

					Self::agregaCuenta($asiento, $cuentacontable->id, $cheque->moneda_ids, $cheque->cotizaciones, $d_h, abs($montoCheque));				
				}
			}

			// Agrega retenciones
			foreach($datosRetencion as $retencion)
			{
				// Lee la retencion de la tabla para sacar la cuenta contable
				$retencion_cobranza = $this->retencion_cobranzaRepository->find($retencion->cuenta_retencion_ids);

				if ($retencion_cobranza)
				{
					$cuentacontable_id = null;
					$cuentaBaseId = null;
					// Busca en funcion de la empresa; si no hay fila, homologa desde cualquier vínculo
					foreach ($retencion_cobranza->retencion_cobranza_cuentacontables as $cuenta)
					{
						$cuentaBaseId = (int) $cuenta->cuentacontable_id;
						if ((int) $cuenta->empresa_id === (int) $empresa_id) {
							$cuentacontable_id = (int) $cuenta->cuentacontable_id;
							break;
						}
					}
					if (! $cuentacontable_id && $cuentaBaseId) {
						$cuentacontable_id = CuentacontableEmpresaHomologacionSupport::idParaEmpresa(
							$cuentaBaseId,
							(int) $empresa_id
						);
					} elseif ($cuentacontable_id) {
						$cuentacontable_id = CuentacontableEmpresaHomologacionSupport::idParaEmpresa(
							(int) $cuentacontable_id,
							(int) $empresa_id
						);
					}
					if (!$cuentacontable_id) {
						continue;
					}
					if ((float) $retencion->montos * $signo > 0)
						$d_h = 'D';
					else
						$d_h = 'H';

					Self::agregaCuenta($asiento, $cuentacontable_id, $retencion->moneda_ids, $retencion->cotizaciones, $d_h, $retencion->montos);				
				}				
			}
		}

		// Contrapartida: una línea de deudores por moneda (no una por factura)
		if (count($datosContables) == 0)
		{
			$totalesDeudores = [];
			foreach ($datosComprobantes as $comprobante) {
				$montoComp = (float) ($comprobante->montos ?? 0);
				if (abs($montoComp) < 0.000001) {
					continue;
				}
				$monedaId = (int) ($comprobante->moneda_ids ?? 1) ?: 1;
				$cotizacion = (float) ($comprobante->cotizaciones ?? 1);
				if ($cotizacion <= 0) {
					$cotizacion = 1.0;
				}
				if (! isset($totalesDeudores[$monedaId])) {
					$totalesDeudores[$monedaId] = [
						'monto' => 0.0,
						'cotizacion' => $cotizacion,
					];
				}
				$totalesDeudores[$monedaId]['monto'] += $montoComp;
			}

			$codigoDeudores = (int) config('cliente.DEUDORES_POR_VENTAS');
			$cuentacontableDeudores = $codigoDeudores > 0
				? $this->resolverCuentacontablePorCodigo((int) $empresa_id, $codigoDeudores)
				: null;

			foreach ($totalesDeudores as $monedaId => $total) {
				if (! $cuentacontableDeudores) {
					break;
				}
				$montoDeudores = (float) ($total['monto'] ?? 0);
				if (abs($montoDeudores) < 0.000001) {
					continue;
				}
				$d_h = ($montoDeudores * $signo > 0) ? 'H' : 'D';
				Self::agregaCuenta(
					$asiento,
					$cuentacontableDeudores->id,
					$monedaId,
					$total['cotizacion'],
					$d_h,
					abs($montoDeudores)
				);
			}

			if ($asiento === []) {
				return [
					'mensaje' => 'ok',
					'asiento' => [],
					'errores' => 'No se pudo armar el asiento: faltan cuentas contables (valores a depositar / deudores) o no hay montos de medios/comprobantes.',
				];
			}

			// Agrega si se paga de mas va contra anticipo de clientes
			$monedaAsiento_id = $asiento[0]['moneda_id'];
			$cotizacion = $asiento[0]['cotizacion'];

			// Suma monto del asiento
			$totalDebe = $totalHaber = 0.;
			foreach($asiento as $movimiento)
			{
				$coef = calculaCoeficienteMoneda($monedaAsiento_id, $movimiento['moneda_id'], $movimiento['cotizacion']);

				if ($movimiento['debe'])
					$totalDebe += $movimiento['debe'] * $coef;

				if ($movimiento['haber'])
					$totalHaber += $movimiento['haber'] * $coef;
			}

			if (abs($totalDebe-$totalHaber) > 0.009)
			{
				$codigoAnticipo = (int) config('cliente.ANTICIPO_DE_CLIENTES');
				$cuentacontable = $codigoAnticipo > 0
					? $this->resolverCuentacontablePorCodigo((int) $empresa_id, $codigoAnticipo)
					: null;

				if ($cuentacontable)
				{
					$diferencia = $totalDebe - $totalHaber;

					// Invierte signos
					if ($diferencia > 0)
						$d_h = 'H';
					else
						$d_h = 'D';

					Self::agregaCuenta($asiento, $cuentacontable->id, $monedaAsiento_id, $cotizacion, $d_h, abs($diferencia));
				}
			}
		}
		//logger()->error('Error crítico', ['contexto' => $asiento]);
		return ['mensaje' => 'ok', 'asiento' => $asiento];
	}

	/**
	 * @param  mixed  $raw
	 * @return list<object>
	 */
	private function decodeListaAsiento($raw): array
	{
		if (is_array($raw)) {
			return array_values($raw);
		}
		if ($raw === null || $raw === '') {
			return [];
		}
		$decoded = is_string($raw) ? json_decode($raw) : $raw;
		if (! is_array($decoded)) {
			return [];
		}

		return array_values($decoded);
	}

	private function agregaCuenta(&$asiento, $cuentacontable_id, $moneda_id, $cotizacion, $d_h, $monto)
	{
		$monto = abs((float) $monto);
		if ($monto < 0.000001 || ! $cuentacontable_id) {
			return;
		}

		$moneda_id = (int) $moneda_id ?: 1;
		$cotizacion = (float) $cotizacion;
		if ($cotizacion <= 0) {
			$cotizacion = 1.0;
		}

		if ($d_h == 'D')
		{
			$debe = $monto; $haber = 0;
		}
		else
		{
			$debe = 0; $haber = $monto;
		}

		$indiceExistente = null;
		foreach ($asiento as $i => $linea) {
			if ((int) $linea['cuentacontable_id'] === (int) $cuentacontable_id &&
				(int) $linea['moneda_id'] === $moneda_id &&
				abs((float) $linea['cotizacion'] - $cotizacion) < 0.000001 &&
				$linea['d_h'] === $d_h) {
				$indiceExistente = $i;
				break;
			}
		}

		if ($indiceExistente === null)
		{
			$cuentacontable = $this->cuentacontableRepository->find($cuentacontable_id);

			if ($cuentacontable)
				$asiento[] = [ 'cuentacontable_id' => $cuentacontable_id,
								'codigo' => $cuentacontable->codigo,
								'nombre' => $cuentacontable->nombre,
								'moneda_id' => $moneda_id,
								'cotizacion' => $cotizacion,
								'centrocosto_id' => 0,
								'debe' => (float) $debe,
								'haber' => (float) $haber,
								'd_h' => $d_h,
								'observacion' => '',
								'carga_cuentacontable_manual' => 'N'
						];
		}
		else
		{
			$asiento[$indiceExistente]['debe'] += $debe;
			$asiento[$indiceExistente]['haber'] += $haber;
		}	
	}

	// Graba cobranza en Anita
	public function grabaAnita($fecha, $tipo, $letra, $puntoVenta, $numeroRecibo, $totalRecibo, $cotizacion,
								$leyenda, $empresa, $data,
								$servidor = null, $ifx_server = null)
	{
		$comprobantesAnita = $data[CobranzaDescuentoNotaCreditoService::CLAVE_COMPROBANTES_ANITA] ?? null;
		if (is_array($comprobantesAnita)) {
			$data = array_replace($data, $comprobantesAnita);
		}

		$cliente = $this->clienteRepository->find($data['cliente_id']);
		$codigoCliente = $cliente->codigo;
		$numerodocumento = $cliente->numerodocumento;

		$codigoTransporte = '0';
		if (EntornoEmpresaSupport::esElBierzo()) {
			$transporteId = (int) ($data['transporte_id'] ?? 0);
			if ($transporteId > 0) {
				$transporte = Transporte::query()->select(['id', 'codigo'])->find($transporteId);
				if ($transporte && $transporte->codigo !== null && $transporte->codigo !== '') {
					$codigoTransporte = (string) $transporte->codigo;
				}
			}
		}

		$ctxBase = [
			'codigoCliente' => $codigoCliente,
			'fecha' => $fecha,
			'tipo' => $tipo,
			'numeroRecibo' => $numeroRecibo,
			'totalRecibo' => $totalRecibo,
			'cotizacion' => $cotizacion,
			'leyenda' => $leyenda,
			'letra' => $letra,
			'puntoVenta' => $puntoVenta,
			'empresa' => $empresa,
			'codigoTransporte' => $codigoTransporte,
		];

		$apiAnita = new ApiAnita();
		$pagoPayload = CobranzaAnitaCheBanEsquemaSupport::payloadPago($ctxBase);
		$apiAnita->apiCallEscritura([
			'tabla' => 'pago',
			'acc' => 'insert',
			'sistema' => 'che_ban',
			'campos' => $pagoPayload['campos'],
			'valores' => $pagoPayload['valores'],
		]);

		// Graba cuentas de caja
		if (isset($data['cuentacaja_ids']))
		{
			$cuentacaja_ids = $data['cuentacaja_ids'];
			$moneda_ids = $data['moneda_ids'];
			$montos = $data['montos'];
			$cotizaciones = $data['cotizaciones'];
			$observaciones = $data['observaciones'];
			$fecha = $data['fecha'];

			for ($i = 0; $i < count($cuentacaja_ids); $i++)
			{
				$monto = (float) ($montos[$i] ?? 0);
				if (($cuentacaja_ids[$i] ?? null) === null || $cuentacaja_ids[$i] === '' || abs($monto) < 0.000001) {
					continue;
				}

				$cuentacaja = $this->cuentacajaRepository->find($cuentacaja_ids[$i]);
				$codigoCuenta = $cuentacaja ? (string) $cuentacaja->codigo : '';
				// axp_tipo_ap = clave tctes de la cuenta (BNA/ED1/ERE/…); no ATE fijo.
				$tipoApCuenta = IngresoEgresoAnitaTesmovSupport::tipoAplicacionPorCuentaCaja($codigoCuenta);

				$auxCtx = array_merge($ctxBase, [
					'nro' => '0',
					'tipoAp' => $tipoApCuenta,
					'monto' => $montos[$i],
					'monedaId' => $moneda_ids[$i],
					'banco' => $codigoCuenta,
					'letraComp' => ' ',
					'sucursal' => '0',
					'letraCob' => $letra,
					'sucursalCob' => $puntoVenta,
					'vendedor' => '0',
					'nroInterno' => '0',
					'concepto' => '0',
					'cbu' => ' ',
				]);
				$auxPayload = CobranzaAnitaCheBanEsquemaSupport::payloadAuxpag($auxCtx);
				$apiAnita->apiCallEscritura([
					'tabla' => 'auxpag',
					'acc' => 'insert',
					'sistema' => 'che_ban',
					'campos' => $auxPayload['campos'],
					'valores' => $auxPayload['valores'],
				]);

				$tesCtx = array_merge($ctxBase, [
					'codigoCuenta' => $codigoCuenta,
					'monto' => $montos[$i],
					'cotizacion' => $cotizaciones[$i],
					'detalle' => $data['detalle'] ?? '',
					'monedaId' => $moneda_ids[$i],
				]);
				$tesPayload = CobranzaAnitaCheBanEsquemaSupport::payloadTesmov($tesCtx);
				$apiAnita->apiCallEscritura([
					'tabla' => 'tesmov',
					'acc' => 'insert',
					'sistema' => 'che_ban',
					'campos' => $tesPayload['campos'],
					'valores' => $tesPayload['valores'],
				]);
			}
		}

		// Graba comprobantes
		if (isset($data['idcuentacorrientes']))
		{
			$cliente_cuentacorriente_ids = $data['idcuentacorrientes'];
			$moneda_ids = $data['monedacomprobante_ids'];
			$montos = $data['montoaplicadocomprobantes'];
			$cotizaciones = $data['cotizacioncomprobantes'];
			$codigoComprobantes = $data['codigocomprobantes'];
			$saldoComprobantes = $data['saldocomprobantes'];

			for ($i = 0; $i < count($cliente_cuentacorriente_ids); $i++)
			{
				$monto = (float) ($montos[$i] ?? 0);
				if (($cliente_cuentacorriente_ids[$i] ?? null) === null || $cliente_cuentacorriente_ids[$i] === '' || abs($monto) < 0.000001) {
					continue;
				}

				$codigo = $codigoComprobantes[$i];
				$tipoComprobante = substr($codigo, 0, 3);
				$letraComprobante = substr($codigo, 4, 1);
				$sucursalComprobante = substr($codigo, 6, 5);
				$nroComprobante = substr($codigo, 12, 8);

				$cliCtx = array_merge($ctxBase, [
					'tipoComprobante' => $tipoComprobante,
					'letraComprobante' => $letraComprobante,
					'sucursalComprobante' => $sucursalComprobante,
					'nroComprobante' => $nroComprobante,
					'monto' => $montos[$i],
					'monedaId' => $moneda_ids[$i],
					'cotizacion' => $cotizaciones[$i],
				]);
				$cliPayload = CobranzaAnitaCheBanEsquemaSupport::payloadClimov($cliCtx);
				$apiAnita->apiCallEscritura([
					'tabla' => 'climov',
					'acc' => 'insert',
					'sistema' => 'ventas',
					'campos' => $cliPayload['campos'],
					'valores' => $cliPayload['valores'],
				]);

				$apiAnita->apiCallEscritura([
					'acc' => 'update',
					'tabla' => 'climov',
					'sistema' => 'ventas',
					'valores' => "
								cliv_t_cobrado   = cliv_t_cobrado + ".$montos[$i].",
								cliv_fecha_cobro = '".date('Ymd', strtotime($fecha))."',
								cliv_estado 	 = '".($saldoComprobantes[$i] != 0 ? 'I' : 'C')."' ",
					'whereArmado' => " WHERE
									cliv_tipo     = '".$tipoComprobante."' AND
									cliv_letra    = '".$letraComprobante."' AND
									cliv_sucursal = '".$sucursalComprobante."' AND
									cliv_nro      = '".$nroComprobante."' ",
				]);

				$apiAnita->apiCallEscritura([
					'tabla' => 'aplmov',
					'acc' => 'insert',
					'sistema' => 'ventas',
					'campos' => '
										aplv_tipo,
										aplv_letra,
										aplv_sucursal,
										aplv_nro,
										aplv_nro_cuota,
										aplv_ref_tipo,
										aplv_ref_letra,
										aplv_ref_sucursal,
										aplv_ref_nro,
										aplv_fecha,
										aplv_monto,
										aplv_cod_mon,
										aplv_cotizacion,
										aplv_tipo_cob,
										aplv_letra_cob,
										aplv_sucursal_cob,
										aplv_nro_cob,
										aplv_fecha_aplic',
					'valores' => "
										'".$tipoComprobante."',
										'".$letraComprobante."',
										'".$sucursalComprobante."',
										'".$nroComprobante."',
										'1',
										'".substr($tipo, 0, 3)."',
										'".$letra."',
										'".$puntoVenta."',
										'".$numeroRecibo."',
										'".date('Ymd', strtotime($fecha))."',
										'".$montos[$i]."',
										'".\App\Support\Configuracion\MonedaAnitaCodigoSupport::normalizar($moneda_ids[$i])."',
										'".$cotizaciones[$i]."',
										'".substr($tipo, 0, 3)."',
										'".$letra."',
										'".$puntoVenta."',
										'".$numeroRecibo."',
										'".date('Ymd', strtotime($fecha))."'",
				]);

				$auxCtx = array_merge($ctxBase, [
					'nro' => $nroComprobante,
					'tipoAp' => $tipoComprobante,
					'monto' => $montos[$i],
					'monedaId' => $moneda_ids[$i],
					'banco' => '000001',
					'letraComp' => $letraComprobante,
					'sucursal' => $sucursalComprobante,
					'letraCob' => $letra,
					'sucursalCob' => $puntoVenta,
					'vendedor' => '0',
					'nroInterno' => '0',
					'concepto' => '0',
					'cbu' => ' ',
				]);
				$auxPayload = CobranzaAnitaCheBanEsquemaSupport::payloadAuxpag($auxCtx);
				$apiAnita->apiCallEscritura([
					'tabla' => 'auxpag',
					'acc' => 'insert',
					'sistema' => 'che_ban',
					'campos' => $auxPayload['campos'],
					'valores' => $auxPayload['valores'],
				]);
			}
		}

		// Graba cheques. El mostrador manda cheque_ids vacío y banco_ids, no codigobancos.
		if ($this->hayChequesParaAnita($data))
		{
			$data = $this->completarBancosChequesAnita($data);
			$cheque_ids = $data['cheque_ids'];
			$fechapagos = $data['fechapagos'];
			$codigobancos = $data['codigobancos'];
			$nombrebancos = $data['nombrebancos'];
			$numerocheques = $data['numerocheques'];
			$negociables = $data['negociables'] ?? [];
			$cotizacioncheques = $data['cotizacioncheques'];
			$sucursalpagos = $data['sucursalpagos'];
			$cuentalibradoras = $data['cuentalibradoras'];
			$monedacheque_ids = $data['monedacheque_ids'];
			$montocheques = $data['montocheques'];

			$numeroInternoSecuencia = null;

			for ($i = 0; $i < count($cheque_ids); $i++)
			{
				$monto = (float) ($montocheques[$i] ?? 0);
				if (abs($monto) < 0.000001) {
					continue;
				}

				$chequeErp = null;
				$cobranzaIdCheque = (int) ($data['cobranza_id'] ?? 0);
				if ($cobranzaIdCheque > 0) {
					$chequeErp = \App\Models\Caja\Cheque::query()
						->where('cobranza_id', $cobranzaIdCheque)
						->where('origen', 'R')
						->where('numerocheque', (string) ($numerocheques[$i] ?? ''))
						->orderByDesc('id')
						->first();
				}
				if ($chequeErp === null) {
					$chequeErp = \App\Models\Caja\Cheque::query()
						->where('origen', 'R')
						->where(function ($q) {
							$q->whereNull('nro_interno_anita')->orWhere('nro_interno_anita', 0);
						})
						->where('cliente_id', $data['cliente_id'] ?? null)
						->where('numerocheque', (string) ($numerocheques[$i] ?? ''))
						->orderByDesc('id')
						->first();
				}

				$numeroInterno = (int) ($chequeErp->nro_interno_anita ?? 0);
				if ($numeroInterno <= 0) {
					if ($numeroInternoSecuencia === null) {
						$numeroInternoBase = self::traeUltimoChequeDeTercero();
						if ($numeroInternoBase === 'error' || $numeroInternoBase === null || $numeroInternoBase === '') {
							throw new Exception('No se pudo obtener el próximo número interno de cheque Anita (ctermae).');
						}
						$numeroInternoSecuencia = (int) $numeroInternoBase;
					}
					$numeroInterno = $numeroInternoSecuencia;
					$numeroInternoSecuencia++;
					if ($chequeErp) {
						$this->chequeRepository->vincularNroInternoAnita((int) $chequeErp->id, (int) $numeroInterno);
					}
				}

				$fechaCheque = $fechapagos[$i] ?? ($data['fechapago'] ?? $fecha);
				$camaraFecha = ((string) $fechaCheque > (string) $fecha) ? '2' : '1';
				$negociable = \App\Support\Caja\ChequePropioInstrumentoSupport::negociable(
					(string) ($negociables[$i] ?? ''),
					'N'
				);
				$camara = \App\Support\Caja\ChequeTerceroCtermaeAnitaMapper::interiorDesdeNegociable(
					$negociable,
					$camaraFecha
				);

				$cterCtx = [
					'numeroInterno' => $numeroInterno,
					'fechaCheque' => $fechaCheque,
					'fechaIngreso' => $fecha,
					'numeroCheque' => $numerocheques[$i],
					'importe' => $montocheques[$i],
					'codigoCliente' => $codigoCliente,
					'numeroRecibo' => $numeroRecibo,
					'nombreBanco' => $nombrebancos[$i] ?? '',
					'entregadoPor' => $data['nombrecliente'] ?? '',
					'camara' => $camara,
					'nroEcheq' => \App\Support\Caja\ChequePropioInstrumentoSupport::nroEcheq(
						$negociable,
						(string) ($numerocheques[$i] ?? '')
					),
					'monedaId' => $monedacheque_ids[$i],
					'cotizacion' => $cotizacioncheques[$i],
					'sucursalBanco' => $sucursalpagos[$i] ?? '0',
					'cuentaLibradora' => $cuentalibradoras[$i] ?? '0',
					'codigoBanco' => $codigobancos[$i] ?? '0',
					'cuit' => $numerodocumento,
					'empresa' => $empresa,
				];
				$cterPayload = CobranzaAnitaCheBanEsquemaSupport::payloadCtermae($cterCtx);
				$apiAnita->apiCallEscritura([
					'tabla' => 'ctermae',
					'acc' => 'insert',
					'sistema' => 'che_ban',
					'campos' => $cterPayload['campos'],
					'valores' => $cterPayload['valores'],
				], 'ctermae insert cobranza');

				$auxCtx = array_merge($ctxBase, [
					'nro' => $numeroInterno,
					'tipoAp' => 'CHT',
					'monto' => $montocheques[$i],
					'monedaId' => $monedacheque_ids[$i],
					'banco' => '000001',
					'letraComp' => ' ',
					'sucursal' => '0',
					'letraCob' => $letra,
					'sucursalCob' => $puntoVenta,
					'vendedor' => '0',
					'nroInterno' => '0',
					'concepto' => '0',
					'cbu' => ' ',
				]);
				$auxPayload = CobranzaAnitaCheBanEsquemaSupport::payloadAuxpag($auxCtx);
				$apiAnita->apiCallEscritura([
					'tabla' => 'auxpag',
					'acc' => 'insert',
					'sistema' => 'che_ban',
					'campos' => $auxPayload['campos'],
					'valores' => $auxPayload['valores'],
				], 'auxpag CHT cobranza');
			}
		}

		// Graba retenciones
		if (isset($data['retencion_cobranza_ids']))
		{
			$retencion_cobranza_ids = $data['retencion_cobranza_ids'];
			$moneda_ids = $data['moneda_retencion_ids'];
			$montos = $data['monto_retenciones'];

			for ($i = 0; $i < count($retencion_cobranza_ids); $i++)
			{
				$monto = (float) ($montos[$i] ?? 0);
				if (($retencion_cobranza_ids[$i] ?? null) === null || $retencion_cobranza_ids[$i] === '' || abs($monto) < 0.000001) {
					continue;
				}

				$retencion_cobranza = $this->retencion_cobranzaRepository->find($retencion_cobranza_ids[$i]);
				// Ganancias / IVA / SUSS no tienen provincia; IIBB sí. Fallback 902 (misma lógica previa).
				$jurisdiccion = $retencion_cobranza?->provincias?->jurisdiccion ?? '902';
				$tipoComprobante = 'R'.substr((string) $jurisdiccion, 1, 2);

				$auxCtx = array_merge($ctxBase, [
					'nro' => '0',
					'tipoAp' => $tipoComprobante,
					'monto' => $montos[$i],
					'monedaId' => $moneda_ids[$i],
					'banco' => '0',
					'letraComp' => ' ',
					'sucursal' => '0',
					'letraCob' => $letra,
					'sucursalCob' => $puntoVenta,
					'vendedor' => '0',
					'nroInterno' => '0',
					'concepto' => '0',
					'cbu' => ' ',
				]);
				$auxPayload = CobranzaAnitaCheBanEsquemaSupport::payloadAuxpag($auxCtx);
				$apiAnita->apiCallEscritura([
					'tabla' => 'auxpag',
					'acc' => 'insert',
					'sistema' => 'che_ban',
					'campos' => $auxPayload['campos'],
					'valores' => $auxPayload['valores'],
				]);
			}
		}

		$cobranzaId = (int) ($data['cobranza_id'] ?? 0);
		if ($cobranzaId > 0) {
			$this->grabarAnticiposEnAnita($cobranzaId, (int) $empresa);
		}

		return ['Success'];
	}

	/**
	 * El recibo de caja queda en tesorería. El saldo a favor, propio o de un pago de más,
	 * entra además en la cuenta corriente de Anita como COA sin cobrar.
	 *
	 * @return list<array{numero:int,cliente:string,monto:float}>
	 */
	public function anticiposAnitaDeCobranza(int $cobranzaId): array
	{
		$coaTipoId = $this->tipoCajaIdPorAbreviatura('COA');
		if ($coaTipoId <= 0 || $cobranzaId <= 0) {
			return [];
		}

		$cobranzas = Cobranza::query()
			->where(function ($q) use ($cobranzaId) {
				$q->where('id', $cobranzaId)->orWhere('cobranza_origen_id', $cobranzaId);
			})
			->where('tipotransaccion_caja_id', $coaTipoId)
			->get();

		$salida = [];
		foreach ($cobranzas as $coa) {
			$anticipo = $this->anticipoDesdeCobranza($coa);
			if ($anticipo !== null) {
				$salida[] = $anticipo;
			}
		}

		return $salida;
	}

	/**
	 * @param  list<array{numero:int,cliente:string,monto:float}>  $anticipos
	 */
	public function assertAnticiposAnitaSinCobrar(array $anticipos): void
	{
		foreach ($anticipos as $anticipo) {
			foreach ([['X', 0], ['A', 1]] as [$letra, $sucursal]) {
				$fila = $this->leerClimovAnticipo($anticipo, $letra, $sucursal);
				if ($fila === null) {
					continue;
				}
				if (abs((float) ($fila['cliv_t_cobrado'] ?? 0)) > 0.05) {
					throw new Exception(
						'El anticipo COA '.$anticipo['numero'].' ya está cobrado en Anita. '
						.'Desaplicalo antes de anular la cobranza.'
					);
				}
			}
		}
	}

	/**
	 * @param  list<array{numero:int,cliente:string,monto:float}>  $anticipos
	 */
	public function borrarClimovAnticiposAnita(array $anticipos): void
	{
		$api = new ApiAnita();
		foreach ($anticipos as $anticipo) {
			$api->apiCallEscritura([
				'acc' => 'delete',
				'tabla' => 'climov',
				'sistema' => 'ventas',
				'whereArmado' => $this->whereClimovAnticipo($anticipo, 'X', 0),
			], 'climov delete COA '.$anticipo['numero']);

			$anterior = $this->leerClimovAnticipo($anticipo, 'A', 1);
			$mismoMonto = $anterior !== null
				&& abs((float) ($anterior['cliv_monto'] ?? 0) - $anticipo['monto']) <= 0.05
				&& abs((float) ($anterior['cliv_t_cobrado'] ?? 0)) <= 0.05;
			if ($mismoMonto) {
				$api->apiCallEscritura([
					'acc' => 'delete',
					'tabla' => 'climov',
					'sistema' => 'ventas',
					'whereArmado' => $this->whereClimovAnticipo($anticipo, 'A', 1),
				], 'climov delete COA A '.$anticipo['numero']);
			}
		}
	}

	private function grabarAnticiposEnAnita(int $cobranzaId, int $empresaId): void
	{
		foreach ($this->anticiposAnitaDeCobranza($cobranzaId) as $anticipo) {
			$existente = $this->leerClimovAnticipo($anticipo, 'X', 0);
			if ($existente !== null) {
				$mismoCliente = trim((string) ($existente['cliv_cliente'] ?? '')) === $anticipo['cliente'];
				$mismoMonto = abs((float) ($existente['cliv_monto'] ?? 0) - $anticipo['monto']) <= 0.05;
				if ($mismoCliente && $mismoMonto) {
					continue;
				}
				throw new Exception(
					'Anita ya tiene el COA '.$anticipo['numero'].' con otro cliente o importe. No se grabó el anticipo.'
				);
			}

			$payload = CobranzaAnitaCheBanEsquemaSupport::payloadClimovAnticipo([
				'codigoCliente' => $anticipo['cliente'],
				'fecha' => $anticipo['fecha'],
				'letra' => 'X',
				'puntoVenta' => 0,
				'numero' => $anticipo['numero'],
				'monto' => $anticipo['monto'],
				'monedaId' => $anticipo['monedaId'],
				'cotizacion' => $anticipo['cotizacion'],
				'empresa' => $empresaId,
			]);
			(new ApiAnita())->apiCallEscritura([
				'tabla' => 'climov',
				'acc' => 'insert',
				'sistema' => 'ventas',
				'campos' => $payload['campos'],
				'valores' => $payload['valores'],
			], 'climov COA '.$anticipo['numero']);
		}
	}

	/**
	 * @return array{numero:int,cliente:string,monto:float,fecha:string,monedaId:int,cotizacion:float}|null
	 */
	private function anticipoDesdeCobranza(Cobranza $coa): ?array
	{
		$numero = (int) $coa->numerotransaccion;
		if ($numero <= 0) {
			return null;
		}

		$cliente = $this->clienteRepository->find((int) $coa->cliente_id);
		$codigo = trim((string) ($cliente->codigo ?? ''));
		if ($codigo === '') {
			throw new Exception('La cobranza '.$numero.' no tiene código de cliente para grabar el anticipo en Anita.');
		}

		$filas = Cliente_Cuentacorriente::query()
			->where('cobranza_id', $coa->id)
			->where(function ($q) {
				$q->whereNull('venta_id')->orWhere('venta_id', 0);
			})
			->get();

		$monedas = [];
		foreach ($filas as $fila) {
			$importe = round(abs((float) $fila->total), 2);
			if ($importe < 0.01) {
				continue;
			}
			$monedaId = (int) ($fila->moneda_id ?: 1);
			if (! isset($monedas[$monedaId])) {
				$monedas[$monedaId] = [
					'monto' => 0.0,
					'cotizacion' => (float) ($fila->cotizacion ?: 1),
					'fecha' => (string) $fila->fecha,
				];
			}
			$monedas[$monedaId]['monto'] = round($monedas[$monedaId]['monto'] + $importe, 2);
		}

		if ($monedas === []) {
			return null;
		}
		if (count($monedas) > 1) {
			throw new Exception(
				'La cobranza '.$numero.' tiene saldo a favor en más de una moneda. Anita guarda un solo COA por recibo.'
			);
		}

		$monedaId = (int) array_key_first($monedas);
		$dato = $monedas[$monedaId];

		return [
			'numero' => $numero,
			'cliente' => str_pad($codigo, 6, '0', STR_PAD_LEFT),
			'monto' => $dato['monto'],
			'fecha' => $dato['fecha'],
			'monedaId' => $monedaId,
			'cotizacion' => $dato['cotizacion'] > 0 ? $dato['cotizacion'] : 1.0,
		];
	}

	/**
	 * @param  array{numero:int,cliente:string}  $anticipo
	 * @return array<string, mixed>|null
	 */
	private function leerClimovAnticipo(array $anticipo, string $letra, int $sucursal): ?array
	{
		$api = new ApiAnita();
		$raw = (string) $api->apiCall([
			'acc' => 'list',
			'sistema' => 'ventas',
			'tabla' => 'climov',
			'campos' => 'cliv_cliente,cliv_monto,cliv_t_cobrado,cliv_estado,cliv_nro',
			'whereArmado' => $this->whereClimovAnticipo($anticipo, $letra, $sucursal),
			'orderBy' => 'cliv_nro',
		]);
		$err = ApiAnita::extraerMensajeError($raw === '' ? null : $raw);
		if ($err !== null) {
			throw new Exception('No se pudo leer el COA '.$anticipo['numero'].' en Anita. '.$err);
		}
		$filas = ApiAnita::decodificarListaFilas($raw);
		if ($filas === []) {
			return null;
		}

		return (array) $filas[0];
	}

	/**
	 * @param  array{numero:int,cliente:string}  $anticipo
	 */
	private function whereClimovAnticipo(array $anticipo, string $letra, int $sucursal): string
	{
		$cliente = str_replace("'", '', (string) $anticipo['cliente']);
		$numero = (int) $anticipo['numero'];
		$letra = str_replace("'", '', substr($letra, 0, 1));

		return " WHERE cliv_tipo = 'COA'"
			." AND cliv_letra = '".$letra."'"
			." AND cliv_sucursal = '".$sucursal."'"
			." AND cliv_nro = '".$numero."'"
			." AND cliv_cliente = '".$cliente."'";
	}

	/**
	 * Solo El Bierzo: exige/conserva transporte_id y recuerda el último por usuario.
	 * En otros entornos no se persiste reparto en cobranza.
	 *
	 * @param  array<string, mixed>  $data
	 */
	private function aplicarRepartoBierzoEnData(array &$data): void
	{
		if (! EntornoEmpresaSupport::esElBierzo()) {
			unset($data['transporte_id']);

			return;
		}

		$transporteId = (int) ($data['transporte_id'] ?? 0);
		if ($transporteId <= 0) {
			throw new Exception('Debe indicar el reparto de la cobranza.');
		}

		$data['transporte_id'] = $transporteId;
		CobranzaRepartoPreferenciasUsuario::persistir($transporteId);
	}

	// Borra cobranza en Anita
	public function borraAnita($tipo, $letra, $puntoventa, $numero, $empresa)
	{
        $apiAnita = new ApiAnita();
        $grabaAnita = array( 'acc' => 'delete', 
						'sistema' => 'che_ban',
						'tabla' => 'pago', 
						'whereArmado' => " WHERE pag_tipo = '".$tipo."' AND
												pag_letra = '".$letra."' AND
												pag_sucursal = '".$puntoventa."' AND
												pag_rec = '".$numero."'
						" );

		$apiAnita->apiCallEscritura($grabaAnita);
	}

    public function traeUltimoChequeDeTercero()
    {
		$nro = \App\Support\Caja\ChequeTerceroCtermaeInsertAnitaSupport::siguienteNroInterno();
		if ($nro === null || $nro <= 0) {
			return 'error';
		}

		return $nro;
    }

	public function leeHistoriaCobranza($cobranza_id)
	{
		return $this->cobranza_estadoRepository->leeHistoriaCobranza($cobranza_id);
	}

	// Lista cobranza
	public function listarUnaCobranza($id)
	{
	  	ini_set('memory_limit', '512M');

		//$pdfMerger = PDFMerger::init();

		$cobranza = $this->cobranzaRepository->find($id);
		$cobranza->loadMissing([
			'usuarios',
			'monedas',
			'clientes',
			'empresas',
			'tipotransaccioncajas',
			'transportes',
			'asientos.asiento_movimientos.cuentacontables',
			'caja_movimientos.caja_movimiento_cuentacajas.cuentacajas',
			'caja_movimientos.caja_movimiento_cuentacajas.monedas',
			'cheques.bancos',
			'cheques.monedas',
		]);

		$letra = 'X';

		$nombreEmpresa = preg_replace('/[^A-Za-z0-9_\-]+/', '_', (string) ($cobranza->empresas->nombre ?? 'empresa'));
		$nombreCliente = preg_replace('/[^A-Za-z0-9_\-]+/', '_', (string) ($cobranza->clientes->nombre ?? 'cliente'));
		$nombre_pdf = 'cobranza-'.$cobranza->numerotransaccion.'-empresa-'.$nombreEmpresa.'-'.$nombreCliente;

		// Arma tablas para calculo de impuestos
		// Lee el cliente
		$cliente = $this->clienteRepository->find($cobranza->cliente_id);

		$tblComprobante = [];
		foreach($cobranza->cobranza_comprobantes as $comprobante)
		{
			$cc = $comprobante->cliente_cuentacorrientes;
			$totalAplicado = 0;
			foreach ($cc->cliente_cuentacorriente_aplicaciones as $aplicacion)
			{
				$coeficiente = calculaCoeficienteMoneda($cc->moneda_id, $aplicacion->moneda_id, $aplicacion->cotizacion);
				$totalAplicado += ($aplicacion->total * $coeficiente);
			}

			$tblComprobante[] = [
					"comprobante" => $cc->ventas?->codigo ?? '',
					"fecha" => $cc->fecha,
					"fechavencimiento" => $cc->fechavencimiento,
					"moneda" => $cc->monedas?->abreviatura ?? '',
					"cotizacion" => $cc->cotizacion,
					"monto" => $cc->total,
					"aplicado" => $totalAplicado,
					"saldo" => $cc->total + $totalAplicado,
					];
		}
		$promedioPagoDias = CobranzaPromedioPagoSupport::desdeCobranza($cobranza);

		// Arma datos del cliente. Consumidor final (y clientes importados) pueden
		// no tener tipo de documento, IIBB, provincia o localidad.
		$clienteCob = $cobranza->clientes;
		$datosCliente = [ "nombre" => $clienteCob->nombre ?? '',
						  "domicilio" => $clienteCob->domicilio ?? '',
						  "condicioniva" => $clienteCob?->condicionivas?->nombre ?? '',
						  "tipodocumento" => $clienteCob?->tipodocumentos?->abreviatura ?? '',
						  "numerodocumento" => $clienteCob->numerodocumento ?? '',
						  "retieneiva" => $clienteCob->retieneiva ?? '',
						  "condicioniibb" => $clienteCob?->condicioniibbs?->nombre ?? '',
						  "nroiibb" => $clienteCob->nroiibb ?? '',
						  "provincia" => $clienteCob?->provincias?->nombre ?? '',
						  "localidad" => $clienteCob?->localidades?->nombre ?? '',
						  "codigopostal" => $clienteCob->codigopostal ?? '',
						  "pais" => $clienteCob?->paises?->nombre ?? '',
						  "telefono" => $clienteCob->telefono ?? '',
						  "id" => $clienteCob->id ?? null,
						  "codigo" => $clienteCob->codigo ?? ''
						];

		$datosEmpresa = [
						"nombre" => $cobranza->empresas->nombre,
						"domicilio" => $cobranza->empresas->domicilio,
						"numeroinscripcion" => $cobranza->empresas->nroinscripcion,
						"numeroiibb" => $cobranza->empresas->numeroiibb
		];

		// Lee cuentas 
		$tblCuenta = [];
		$cajaMovimiento = $cobranza->caja_movimientos->first();
		if ($cajaMovimiento) {
			foreach ($cajaMovimiento->caja_movimiento_cuentacajas as $cuenta) {
				$tblCuenta[] = [
					'nombre' => $cuenta->cuentacajas->nombre ?? '',
					'moneda' => $cuenta->monedas->abreviatura ?? '',
					'moneda_id' => $cuenta->moneda_id,
					'monto' => $cuenta->monto,
					'cotizacion' => $cuenta->cotizacion,
				];
			}
		}

		// Lee Cheques
		$tblCheques = [];
		foreach($cobranza->cheques as $cheque)
		{
			$nroInterno = (int) ($cheque->nro_interno_anita ?? 0);
			$tblCheques[] = [
				'fechapago' => $cheque->fechapago,
				'numerocheque' => $cheque->numerocheque,
				'nro_interno_anita' => $nroInterno > 0 ? $nroInterno : null,
				'tipo_instrumento' => ChequePropioInstrumentoSupport::etiquetaNegociable($cheque->negociable ?? null),
				'moneda' => $cheque->monedas->abreviatura ?? '',
				'moneda_id' => $cheque->moneda_id,
				'monto' => $cheque->monto,
				'cotizacion' => $cheque->cotizacion,
				'banco' => $cheque->bancos->nombre ?? '',
				'sucursalpago' => $cheque->sucursalpago,
				'cuentalibradora' => $cheque->cuentalibradora
			];
		}

		$tblRetenciones = [];
		foreach($cobranza->cobranza_retenciones as $retencion)
		{
			$tblRetenciones[] = [
				'retencion' => $retencion->retencion_cobranzas->nombre,
				'comprobante' => $retencion->comprobante,
				'tasa' => $retencion->tasa,
				'moneda' => $retencion->monedas->abreviatura,
				'moneda_id' => $retencion->moneda_id,
				'monto' => $retencion->monto,
				'cotizacion' => $retencion->cotizacion,
			];
		}
		$totalCobranza = [ 	'moneda' => $cobranza->monedas->nombre,
							'abreviatura' => $cobranza->monedas->abreviatura,
							'cotizacion' => $cobranza->cotizacion,
							'monto' => $cobranza->monto
						];
		$view =  \View::make('exports.caja.formulariocobranza', compact('cobranza', 'tblComprobante', 
																		'datosCliente', 'datosEmpresa', 'letra',
																		'tblCuenta', 'tblCheques', 'tblRetenciones',
																		'totalCobranza', 'promedioPagoDias'
																		))
			    ->render();
		$path = storage_path('pdf/caja');
		if (! is_dir($path)) {
			mkdir($path, 0755, true);
		}

		$pdf = App::make('dompdf.wrapper');
		$pdf->loadHTML($view)->setPaper('a4');
		$archivo = $path.'/'.$nombre_pdf.'.pdf';
		$pdf->save($archivo);

		return response()->file($archivo, [
			'Content-Type' => 'application/pdf',
			'Content-Disposition' => 'inline; filename="'.$nombre_pdf.'.pdf"',
		]);
	}

	/**
	 * Respuesta AJAX post-alta: abre PDF del recibo (mismo patrón que IE / OP).
	 *
	 * @return array{mensaje: string, cobranza_id: int, url_comprobante_pdf: string, redirect_url?: string, aviso_politica?: string, cheques_nros_internos?: list<array<string,mixed>>}
	 */
	/**
	 * @param  list<string>  $avisosCae
	 */
	private function respuestaExitoGrabacionCobranza($cobranza, $request, ?string $avisoPolitica = null, array $avisosCae = []): array
	{
		$id = (int) ($cobranza->id ?? 0);
		$respuesta = [
			'mensaje' => 'ok',
			'cobranza_id' => $id,
			'url_comprobante_pdf' => route('listar_una_cobranza', ['id' => $id]),
		];
		if ($avisoPolitica) {
			$respuesta['aviso_politica'] = $avisoPolitica;
		}
		if ($avisosCae !== []) {
			$respuesta['avisos_cae'] = $avisosCae;
		}

		$chequesInternos = $this->chequeRepository->listarChequesInternosCobranza($id);
		if ($chequesInternos !== []) {
			$respuesta['cheques_nros_internos'] = $chequesInternos;
		}

		$origenUi = (string) ($request->input('origen') ?? '');
		if ($origenUi === 'movimientocaja') {
			$respuesta['redirect_url'] = url('caja/movimientocaja');
		} elseif ($origenUi === 'ordenventa') {
			$respuesta['redirect_url'] = (string) ($request->input('referer') ?: url('caja/cobranza'));
		} else {
			$respuesta['redirect_url'] = route('cobranza');
		}

		return $respuesta;
	}

	private function debeDiferirAnitaCobranza(): bool
	{
		if (config('queue.default') === 'sync') {
			return false;
		}

		return true;
	}

	/**
	 * Anita de la cobranza ABM, ya con el ERP confirmado.
	 *
	 * @param  array<string, mixed>  $data
	 */
	public function replicarAnitaCobranzaYaGrabada(array $data): void
	{
		$numero = trim((string) ($data['numerotransaccion'] ?? ''));
		$tipoAnita = $this->tipoPagoAnitaDesdeData($data);
		if ($numero !== '' && $this->pagoYaEnAnita($numero, $tipoAnita)) {
			Log::info('cobranza.anita.ya_en_anita', [
				'cobranza_id' => (int) ($data['cobranza_id'] ?? 0),
				'numerotransaccion' => $numero,
				'pag_tipo' => $tipoAnita,
			]);

			return;
		}

		$anita = $this->grabaAnita(
			(string) ($data['fecha'] ?? ''),
			$tipoAnita,
			'X',
			0,
			$numero,
			$data['totalfinalcobranza'] ?? 0,
			$data['cotizacion_cobranza'] ?? 1,
			(string) ($data['detalle'] ?? ''),
			$data['empresa_id'] ?? 0,
			$data,
		);
		if (isset($anita['error'])) {
			throw new \RuntimeException('Error en grabación Anita cobranza. '.($anita['mensaje'] ?? ''));
		}
	}

	/**
	 * @param  array<string, mixed>  $payload
	 */
	private function encolarAnitaCobranza(int $cobranzaId, array $payload): void
	{
		try {
			ReplicarAnitaCobranzaJob::dispatch($cobranzaId, $payload)->afterCommit();
			Log::info('cobranza.anita.cola.despachado', [
				'cobranza_id' => $cobranzaId,
				'cola' => config('facturacion.ANITA_PEDIDO_COLA', 'default'),
			]);
		} catch (\Throwable $e) {
			Log::warning('cobranza.anita.cola.despacho_fallo', [
				'cobranza_id' => $cobranzaId,
				'msg' => $e->getMessage(),
			]);
			$this->replicarAnitaCobranzaYaGrabada($payload);
		}
	}

	private function aplicarPoliticaTrasCobranzaConfirmada(array $data): ?string
	{
		if (($data['estado'] ?? '') !== Cobranza_Estado::$enumEstado[0]['nombre']) {
			return null;
		}

		$clienteId = (int) ($data['cliente_id'] ?? 0);
		if ($clienteId <= 0) {
			return null;
		}

		try {
			$cliente = Cliente::query()->find($clienteId);

			return ClientePoliticaComercialSupport::pasarMorosoAProformaPorCobranza($cliente);
		} catch (\Throwable $e) {
			Log::error('cobranza.politica.moroso_proforma', [
				'message' => $e->getMessage(),
				'cliente_id' => $clienteId,
			]);

			return null;
		}
	}

	public function editaUnaCobranza($cobranza_id, $origen = null)
	{
        can('editar-cobranza');

        if (!isset($origen))
            $origen = 'cobranza';

        $data = $this->cobranzaRepository->find($cobranza_id);

        $tipotransaccion_caja_query = $this->tipotransaccion_cajaRepository->all();
        $mediopago_query = $this->mediopagoRepository->all();
        $moneda_query = $this->monedaRepository->all();
        $empresa_query = $this->empresaRepository->allFiltrado();
        $centrocosto_query = $this->centrocostoRepository->all();
        $retencion_cobranza_query = $this->retencion_cobranzaRepository->all();
        $caja_id = $data->caja_id;

        $nombreCaja = '';
        if (isset($caja_id))
        {
            $caja = $this->cajaRepository->find($caja_id);

            if ($caja)
                $nombreCaja = $caja->nombre;
        }

        $tipotransaccion_caja_id = session('tipotransaccioncobranza_caja_id');
        $empresa_id = session('empresa_id');

        return view('caja.cobranza.editar', compact('data', 
                                                    'tipotransaccion_caja_query', 'moneda_query',
                                                    'mediopago_query', 'tipotransaccion_caja_id', 'empresa_id',
                                                    'empresa_query',  'retencion_cobranza_query',
                                                    'centrocosto_query', 'caja_id', 'nombreCaja', 'origen'));		
	}

	/**
	 * Cobranza confirmada desde POS gastronomía (sin pantalla de caja ni cuenta corriente).
	 *
	 * @param  array{
	 *   venta:Venta,
	 *   empresa_id:int,
	 *   tipotransaccion_caja_id:int,
	 *   lineas:list<array{cuentacaja_id:int,moneda_id:int,monto:float,cotizacion:float,observacion:string}>,
	 *   totalfinalcobranza:float,
	 *   monedafinalcobranza_id:int,
	 *   cotizacion_cobranza:float,
	 *   genera_contabilidad:bool,
	 *   detalle?:string
	 * }  $payload
	 * @return array{cobranza_id:int,caja_movimiento_id:int}
	 */
	public function guardaCobranzaGastronomia(array $payload): array
	{
		/** @var Venta $venta */
		$venta = $payload['venta'];
		$venta->loadMissing(['clientes', 'puntoventas']);

		$cobranzaExistente = Cobranza::query()
			->where('venta_id', (int) $venta->id)
			->first();
		if ($cobranzaExistente) {
			$cajaMovimientoId = (int) (Caja_Movimiento::query()
				->where('cobranza_id', $cobranzaExistente->id)
				->orderByDesc('id')
				->value('id') ?? 0);

			return [
				'cobranza_id' => (int) $cobranzaExistente->id,
				'caja_movimiento_id' => $cajaMovimientoId,
			];
		}

		session(['empresa_id' => $payload['empresa_id']]);

		$montoAplicado = abs((float) $venta->total);
		$fecha = $venta->fecha ?? Carbon::now()->format('Y-m-d');

		$data = [
			'empresa_id' => $payload['empresa_id'],
			'tipotransaccion_caja_id' => $payload['tipotransaccion_caja_id'],
			'cliente_id' => (int) $venta->cliente_id,
			'venta_id' => (int) $venta->id,
			'fecha' => $fecha,
			'caja_id' => null,
			'ordenventa_id' => 0,
			'totalfinalcobranza' => $payload['totalfinalcobranza'],
			'monedafinalcobranza_id' => $payload['monedafinalcobranza_id'],
			'cotizacion_cobranza' => $payload['cotizacion_cobranza'],
			'cuentacaja_ids' => [],
			'moneda_ids' => [],
			'montos' => [],
			'cotizaciones' => [],
			'observaciones' => [],
		];

		foreach ($payload['lineas'] as $linea) {
			$data['cuentacaja_ids'][] = $linea['cuentacaja_id'];
			$data['moneda_ids'][] = $linea['moneda_id'];
			$data['montos'][] = $linea['monto'];
			$data['cotizaciones'][] = $linea['cotizacion'];
			$data['observaciones'][] = $linea['observacion'];
		}

		$data['usuario_id'] = Auth::id();
		$detalleManual = trim((string) ($payload['detalle'] ?? ''));
		$data['detalle'] = $detalleManual !== ''
			? $detalleManual
			: 'Cobranza gastronomía — '.$venta->codigo;
		$data['estado'] = Cobranza_Estado::$enumEstado[0]['nombre'];
		$data['fechas'] = [Carbon::now()];
		$data['estados'] = [Cobranza_Estado::$enumEstado[0]['nombre']];
		$data['observacionestados'] = ['Alta de Cobranza (gastronomía)'];
		$data['usuario_ids'] = [Auth::id()];

		if ($payload['genera_contabilidad']) {
			$this->aplicarAsientoContableGastronomia($data, $montoAplicado, (int) $venta->moneda_id, (float) ($venta->cotizacion ?: 1.));
		}

		$data['numerotransaccion'] = CobranzaNumeracionTransaccion::numerotransaccionDesdeCodigoVenta(
			(string) ($venta->codigo ?? ''),
		);

		$transaccionExterna = DB::transactionLevel() > 0;
		if (! $transaccionExterna) {
			DB::beginTransaction();
		}
		try {
			$cobranza = $this->cobranzaRepository->create($data);
			if (! $cobranza || $cobranza === 'Error') {
				throw new Exception('No se pudo crear la cobranza.');
			}

			$request = new Request($data);
			self::agregaGastronomia($data, $cobranza, $request);

			$cajaMovimientoId = (int) (Caja_Movimiento::query()
				->where('cobranza_id', $cobranza->id)
				->orderByDesc('id')
				->value('id') ?? 0);

			if (! $transaccionExterna) {
				DB::commit();
			}

			return [
				'cobranza_id' => (int) $cobranza->id,
				'caja_movimiento_id' => $cajaMovimientoId,
			];
		} catch (\Throwable $e) {
			if (! $transaccionExterna) {
				DB::rollBack();
			}
			throw $e;
		}
	}

	/**
	 * Cobranza desde facturación mostrador (contado): aplica CC ERP + climov Anita + TES.
	 *
	 * @param  array{
	 *   venta: \App\Models\Ventas\Venta,
	 *   empresa_id: int,
	 *   tipotransaccion_caja_id: int,
	 *   lineas: list<array{cuentacaja_id:int,moneda_id:int,monto:float,cotizacion?:float,observacion?:string}>,
	 *   totalfinalcobranza: float,
	 *   monedafinalcobranza_id?: int,
	 *   cotizacion_cobranza?: float,
	 *   idcuentacorrientes: list<int>,
	 *   montoaplicadocomprobantes: list<float>,
	 *   idventas?: list<int>,
	 *   monedacomprobante_ids?: list<int>,
	 *   cotizacioncomprobantes?: list<float>,
	 *   codigocomprobantes?: list<string>,
	 *   cheque_ids?: list<mixed>,
	 *   fechapagos?: list<mixed>,
	 *   banco_ids?: list<mixed>,
	 *   numerocheques?: list<mixed>,
	 *   negociables?: list<mixed>,
	 *   cotizacioncheques?: list<mixed>,
	 *   sucursalpagos?: list<mixed>,
	 *   cuentalibradoras?: list<mixed>,
	 *   monedacheque_ids?: list<mixed>,
	 *   montocheques?: list<mixed>,
	 *   detalle?: string,
	 *   genera_contabilidad?: bool
	 * }  $payload
	 * @return array{cobranza_id:int,caja_movimiento_id?:int}
	 */
	public function guardaCobranzaMostradorConAplicacion(array $payload): array
	{
		/** @var Venta $venta */
		$venta = $payload['venta'];
		$venta->loadMissing(['clientes', 'puntoventas']);

		$cobranzaExistente = Cobranza::query()
			->where('venta_id', (int) $venta->id)
			->first();
		if ($cobranzaExistente) {
			$cajaMovimientoId = (int) (Caja_Movimiento::query()
				->where('cobranza_id', $cobranzaExistente->id)
				->orderByDesc('id')
				->value('id') ?? 0);

			return [
				'cobranza_id' => (int) $cobranzaExistente->id,
				'caja_movimiento_id' => $cajaMovimientoId,
			];
		}

		session(['empresa_id' => $payload['empresa_id']]);

		$fecha = $venta->fecha ?? Carbon::now()->format('Y-m-d');
		$transporteId = (int) ($payload['transporte_id'] ?? $venta->transporte_id ?? 0);
		$data = [
			'empresa_id' => $payload['empresa_id'],
			'tipotransaccion_caja_id' => $payload['tipotransaccion_caja_id'],
			'cliente_id' => (int) $venta->cliente_id,
			'venta_id' => (int) $venta->id,
			// Mostrador puede no tener reparto: NULL, nunca 0 (fk_cobranza_transporte).
			'transporte_id' => $transporteId > 0 ? $transporteId : null,
			'fecha' => $fecha,
			'caja_id' => null,
			'ordenventa_id' => 0,
			'totalfinalcobranza' => $payload['totalfinalcobranza'],
			'monedafinalcobranza_id' => $payload['monedafinalcobranza_id'] ?? 1,
			'cotizacion_cobranza' => $payload['cotizacion_cobranza'] ?? 1.,
			'cuentacaja_ids' => [],
			'moneda_ids' => [],
			'montos' => [],
			'cotizaciones' => [],
			'observaciones' => [],
			'idcuentacorrientes' => $payload['idcuentacorrientes'] ?? [],
			'montoaplicadocomprobantes' => $payload['montoaplicadocomprobantes'] ?? [],
			'idventas' => $payload['idventas'] ?? [],
			'monedacomprobante_ids' => $payload['monedacomprobante_ids'] ?? [],
			'cotizacioncomprobantes' => $payload['cotizacioncomprobantes'] ?? [],
			'codigocomprobantes' => $payload['codigocomprobantes'] ?? [],
			'saldocomprobantes' => $payload['saldocomprobantes'] ?? [],
		];

		// Si no vino saldo residual, asumir cuota cerrada (compat. payloads viejos).
		if ($data['saldocomprobantes'] === [] && $data['montoaplicadocomprobantes'] !== []) {
			$data['saldocomprobantes'] = array_fill(0, count($data['montoaplicadocomprobantes']), 0);
		}

		foreach ($payload['lineas'] as $linea) {
			$data['cuentacaja_ids'][] = $linea['cuentacaja_id'];
			$data['moneda_ids'][] = $linea['moneda_id'];
			$data['montos'][] = $linea['monto'];
			$data['cotizaciones'][] = $linea['cotizacion'] ?? 1.;
			$data['observaciones'][] = $linea['observacion'] ?? 'Mostrador';
		}

		foreach ([
			'cheque_ids', 'fechapagos', 'banco_ids', 'codigobancos', 'nombrebancos', 'numerocheques', 'negociables',
			'cotizacioncheques', 'sucursalpagos', 'cuentalibradoras', 'monedacheque_ids', 'montocheques',
		] as $claveCheque) {
			if (isset($payload[$claveCheque]) && is_array($payload[$claveCheque])) {
				$data[$claveCheque] = $payload[$claveCheque];
			}
		}
		if ($this->hayChequesParaAnita($data)) {
			$data = $this->completarBancosChequesAnita($data);
		}

		$data['usuario_id'] = Auth::id();
		$detalleManual = trim((string) ($payload['detalle'] ?? ''));
		$data['detalle'] = $detalleManual !== ''
			? $detalleManual
			: 'Cobranza mostrador — '.$venta->codigo;
		$data['estado'] = Cobranza_Estado::$enumEstado[0]['nombre'];
		$data['fechas'] = [Carbon::now()];
		$data['estados'] = [Cobranza_Estado::$enumEstado[0]['nombre']];
		$data['observacionestados'] = ['Alta de Cobranza (mostrador contado)'];
		$data['usuario_ids'] = [Auth::id()];

		if (! empty($payload['genera_contabilidad'])) {
			$this->aplicarAsientoContableMostrador(
				$data,
				abs((float) $venta->total),
				(int) $venta->moneda_id,
				(float) ($venta->cotizacion ?: 1.)
			);
		}

		$data['numerotransaccion'] = CobranzaNumeracionTransaccion::calcularSiguienteNumeroSecuencialBd(
			(int) $data['empresa_id'],
			(int) $data['tipotransaccion_caja_id'],
		);

		$transaccionExterna = DB::transactionLevel() > 0;
		if (! $transaccionExterna) {
			DB::beginTransaction();
		}
		try {
			$cobranza = $this->cobranzaRepository->create($data);
			if (! $cobranza || $cobranza === 'Error') {
				throw new Exception('No se pudo crear la cobranza.');
			}

			$request = new Request($data);
			self::agrega($data, $cobranza, $request);

			$data['cobranza_id'] = $cobranza->id;
			$diferirAnita = PedidoFacturaAnitaDeferSupport::enColaHabilitado();
			$payloadAnita = $diferirAnita ? $this->payloadAnitaMostradorEncolable($data) : null;
			if ($diferirAnita && $payloadAnita === null) {
				$diferirAnita = false;
			}

			if (! $diferirAnita) {
				$anita = self::grabaAnita(
					$data['fecha'],
					$this->tipoPagoAnitaDesdeData($data),
					'X',
					0,
					$data['numerotransaccion'],
					$data['totalfinalcobranza'],
					$data['cotizacion_cobranza'],
					$data['detalle'],
					$data['empresa_id'],
					$data,
				);
				if (isset($anita['error'])) {
					throw new Exception('Error en grabación Anita cobranza. '.($anita['mensaje'] ?? ''));
				}
			}

			$cajaMovimientoId = (int) (Caja_Movimiento::query()
				->where('cobranza_id', $cobranza->id)
				->orderByDesc('id')
				->value('id') ?? 0);

			if (! $transaccionExterna) {
				DB::commit();
			}

			if ($diferirAnita && is_array($payloadAnita)) {
				$this->encolarAnitaMostrador((int) $cobranza->id, (int) $venta->id, $payloadAnita);
			}

			return [
				'cobranza_id' => (int) $cobranza->id,
				'caja_movimiento_id' => $cajaMovimientoId,
			];
		} catch (\Throwable $e) {
			if (! $transaccionExterna) {
				DB::rollBack();
			}
			throw $e;
		}
	}

	/**
	 * Anita de la cobranza de mostrador, ya con el ERP confirmado.
	 * Si el pago existe, no lo vuelve a insertar.
	 *
	 * @param  array<string, mixed>  $data
	 */
	public function replicarAnitaMostradorYaGrabada(array $data): void
	{
		$numero = trim((string) ($data['numerotransaccion'] ?? ''));
		$tipoAnita = $this->tipoPagoAnitaDesdeData($data);
		if ($numero !== '' && $this->pagoYaEnAnita($numero, $tipoAnita)) {
			Log::info('cobranza.mostrador.anita.ya_en_anita', [
				'cobranza_id' => (int) ($data['cobranza_id'] ?? 0),
				'numerotransaccion' => $numero,
				'pag_tipo' => $tipoAnita,
			]);

			return;
		}

		$anita = $this->grabaAnita(
			(string) ($data['fecha'] ?? ''),
			$tipoAnita,
			'X',
			0,
			$numero,
			$data['totalfinalcobranza'] ?? 0,
			$data['cotizacion_cobranza'] ?? 1,
			(string) ($data['detalle'] ?? ''),
			$data['empresa_id'] ?? 0,
			$data,
		);
		if (isset($anita['error'])) {
			throw new \RuntimeException('Error en grabación Anita cobranza. '.($anita['mensaje'] ?? ''));
		}
	}

	/**
	 * @param  array<string, mixed>  $data
	 */
	private function hayChequesParaAnita(array $data): bool
	{
		$ids = $data['cheque_ids'] ?? null;
		if (! is_array($ids) || $ids === []) {
			return false;
		}
		$montos = is_array($data['montocheques'] ?? null) ? $data['montocheques'] : [];
		foreach ($ids as $i => $_) {
			if (abs((float) ($montos[$i] ?? 0)) >= 0.000001) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Completa código y nombre de banco. El mostrador solo trae banco_ids.
	 *
	 * @param  array<string, mixed>  $data
	 * @return array<string, mixed>
	 */
	private function completarBancosChequesAnita(array $data): array
	{
		$ids = is_array($data['cheque_ids'] ?? null) ? $data['cheque_ids'] : [];
		$n = count($ids);
		$codigos = is_array($data['codigobancos'] ?? null) ? $data['codigobancos'] : [];
		$nombres = is_array($data['nombrebancos'] ?? null) ? $data['nombrebancos'] : [];
		$bancoIds = is_array($data['banco_ids'] ?? null) ? $data['banco_ids'] : [];

		foreach ([
			'fechapagos', 'numerocheques', 'cotizacioncheques', 'sucursalpagos',
			'cuentalibradoras', 'monedacheque_ids', 'montocheques', 'negociables',
		] as $clave) {
			if (! isset($data[$clave]) || ! is_array($data[$clave])) {
				$data[$clave] = [];
			}
		}

		for ($i = 0; $i < $n; $i++) {
			$codigo = trim((string) ($codigos[$i] ?? ''));
			$nombre = trim((string) ($nombres[$i] ?? ''));
			$bancoId = (int) ($bancoIds[$i] ?? 0);
			if (($codigo === '' || $nombre === '') && $bancoId > 0) {
				$banco = Banco::query()->select(['id', 'codigo', 'nombre'])->find($bancoId);
				if ($banco) {
					if ($codigo === '') {
						$codigo = trim((string) $banco->codigo);
					}
					if ($nombre === '') {
						$nombre = trim((string) $banco->nombre);
					}
				}
			}
			$codigos[$i] = $codigo !== '' ? $codigo : '0';
			$nombres[$i] = $nombre;
		}

		$data['codigobancos'] = $codigos;
		$data['nombrebancos'] = $nombres;

		return $data;
	}

	/**
	 * @param  array<string, mixed>  $data
	 * @return array<string, mixed>|null
	 */
	private function payloadAnitaMostradorEncolable(array $data): ?array
	{
		$json = json_encode($data);
		if ($json === false) {
			Log::warning('cobranza.mostrador.anita.payload_no_encolable', [
				'cobranza_id' => (int) ($data['cobranza_id'] ?? 0),
			]);

			return null;
		}

		$plano = json_decode($json, true);

		return is_array($plano) ? $plano : null;
	}

	/**
	 * @param  array<string, mixed>  $payload
	 */
	private function encolarAnitaMostrador(int $cobranzaId, int $ventaId, array $payload): void
	{
		try {
			ReplicarAnitaCobranzaMostradorJob::dispatch($cobranzaId, $ventaId, $payload)->afterCommit();
			Log::info('cobranza.mostrador.anita.cola.despachado', [
				'cobranza_id' => $cobranzaId,
				'venta_id' => $ventaId,
				'cola' => config('facturacion.ANITA_PEDIDO_COLA', 'default'),
			]);
		} catch (\Throwable $e) {
			Log::warning('cobranza.mostrador.anita.cola.despacho_fallo', [
				'cobranza_id' => $cobranzaId,
				'venta_id' => $ventaId,
				'msg' => $e->getMessage(),
			]);
			$this->replicarAnitaMostradorYaGrabada($payload);
		}
	}

	private function pagoCobMostradorYaEnAnita(string $numeroRecibo): bool
	{
		return $this->pagoYaEnAnita($numeroRecibo, 'COB');
	}

	private function pagoYaEnAnita(string $numeroRecibo, string $tipoPago = 'COB'): bool
	{
		$numero = str_replace("'", '', $numeroRecibo);
		$tipo = str_replace("'", '', strtoupper(trim($tipoPago)));
		if ($tipo === '') {
			$tipo = 'COB';
		}
		$raw = (new ApiAnita())->apiCall([
			'acc' => 'list',
			'sistema' => 'che_ban',
			'tabla' => 'pago',
			'campos' => 'pag_tipo,pag_letra,pag_sucursal,pag_rec',
			'whereArmado' => " WHERE pag_tipo = '".$tipo."' AND pag_letra = 'X' AND pag_sucursal = '0' AND pag_rec = '".$numero."' ",
		]);
		$err = ApiAnita::extraerMensajeError($raw);
		if ($err !== null) {
			throw new \RuntimeException('No se pudo verificar el recibo en Anita: '.$err);
		}

		return ApiAnita::decodificarListaFilas($raw) !== [];
	}

	/**
	 * @param  array<string, mixed>  $data
	 */
	private function aplicarAsientoContableMostrador(
		array &$data,
		float $montoComprobante,
		int $monedaComprobanteId,
		float $cotizacionComprobante,
	): void {
		$datosCaja = [];
		foreach ($data['cuentacaja_ids'] as $i => $cuentacajaId) {
			$datosCaja[] = (object) [
				'cuentacaja_ids' => $cuentacajaId,
				'moneda_ids' => $data['moneda_ids'][$i],
				'montos' => $data['montos'][$i],
				'cotizaciones' => $data['cotizaciones'][$i],
			];
		}

		$datosCheques = [];
		if (! empty($data['cheque_ids']) && is_array($data['cheque_ids'])) {
			foreach ($data['cheque_ids'] as $i => $chequeId) {
				$monto = (float) ($data['montocheques'][$i] ?? 0);
				if (abs($monto) < 0.000001) {
					continue;
				}
				$datosCheques[] = (object) [
					'montos' => $monto,
					'moneda_ids' => $data['monedacheque_ids'][$i] ?? 1,
					'cotizaciones' => $data['cotizacioncheques'][$i] ?? 1,
				];
			}
		}

		$datosComprobantes = [(object) [
			'montos' => $montoComprobante,
			'moneda_ids' => $monedaComprobanteId,
			'cotizaciones' => $cotizacionComprobante,
		]];

		$resultado = $this->generaAsientoContable([
			'datoscaja' => json_encode($datosCaja),
			'datoscontables' => json_encode([]),
			'datoscheques' => json_encode($datosCheques),
			'datosretenciones' => json_encode([]),
			'datoscomprobantes' => json_encode($datosComprobantes),
			'tipotransaccion_caja_id' => json_encode($data['tipotransaccion_caja_id']),
			'empresa_id' => json_encode($data['empresa_id']),
		]);

		$lineas = $resultado['asiento'] ?? [];
		if ($lineas === []) {
			return;
		}

		$data['cuentacontable_ids'] = [];
		$data['monedaasiento_ids'] = [];
		$data['centrocostoasiento_ids'] = [];
		$data['debeasientos'] = [];
		$data['haberasientos'] = [];
		$data['cotizacionasientos'] = [];
		$data['observacionasientos'] = [];

		foreach ($lineas as $linea) {
			$data['cuentacontable_ids'][] = $linea['cuentacontable_id'];
			$data['monedaasiento_ids'][] = $linea['moneda_id'];
			$data['centrocostoasiento_ids'][] = $linea['centrocosto_id'] ?? null;
			$data['debeasientos'][] = $linea['debe'] ?? 0;
			$data['haberasientos'][] = $linea['haber'] ?? 0;
			$data['cotizacionasientos'][] = $linea['cotizacion'] ?? 1;
			$data['observacionasientos'][] = $linea['observacion'] ?? $data['detalle'];
		}
	}

	/**
	 * Persiste movimiento de caja sin cuenta corriente ni cobranza_comprobante (misma regla que factura gastronomía).
	 *
	 * @param  array<string, mixed>  $data
	 */
	private function agregaGastronomia(array $data, $cobranza, Request $request): void
	{
		$data['cobranza_id'] = $cobranza->id;

		$this->cobranza_retencionRepository->create($data, $cobranza->id);
		$this->cobranza_estadoRepository->create($data, $cobranza->id);
		$this->cobranza_archivoRepository->create($request, $cobranza->id);

		$caja_movimiento = $this->caja_movimientoRepository->create($data);
		$this->caja_movimiento_cuentacajaRepository->create($data, $caja_movimiento->id);

		$data['fechas'] = [];
		$data['estados'] = [];
		$data['observacionestados'] = [];
		$data['fechas'][] = Carbon::now();
		$data['estados'][] = Caja_Movimiento_Estado::$enumEstado[0]['valor'];
		$data['observacionestados'][] = 'Alta de Movimiento de Caja';

		$this->caja_movimiento_estadoRepository->create($data, $caja_movimiento->id);

		$this->chequeRepository->guardarChequeCobranza($data, 'create', $cobranza->id);

		if (isset($data['cuentacontable_ids']) && $data['estado'] != Cobranza_Estado::$enumEstado[1]['nombre']) {
			$tipoasiento = $this->tipoasientoRepository->findPorAbreviatura('TES');

			if ($tipoasiento) {
				$data['tipoasiento_id'] = $tipoasiento->id;
			} else {
				throw new Exception('Error en grabacion, no existe tipo de asiento de tesoreria');
			}

			$data = $this->asignarIdsAsientoDesdeFormulario($data);
			$data['cobranza_id'] = $cobranza->id;
			$data['observacion'] = $data['detalle'];

			for ($i = 0; $i < count($data['observaciones']); $i++) {
				if ($data['observaciones'][$i] == null) {
					$data['observaciones'][$i] = $data['detalle'];
				}
			}

			$asiento = $this->asientoRepository->create($data);

			if ($asiento == 'Error') {
				throw new Exception('Error en grabacion anita.');
			}

			if ($asiento) {
				$this->asiento_movimientoRepository->create($data, $asiento->id);
			}
		}
	}

	/**
	 * @param  array<string, mixed>  $data
	 */
	private function aplicarAsientoContableGastronomia(
		array &$data,
		float $montoComprobante,
		int $monedaComprobanteId,
		float $cotizacionComprobante,
	): void {
		$datosCaja = [];
		foreach ($data['cuentacaja_ids'] as $i => $cuentacajaId) {
			$datosCaja[] = (object) [
				'cuentacaja_ids' => $cuentacajaId,
				'moneda_ids' => $data['moneda_ids'][$i],
				'montos' => $data['montos'][$i],
				'cotizaciones' => $data['cotizaciones'][$i],
			];
		}

		$datosComprobantes = [(object) [
			'montos' => $montoComprobante,
			'moneda_ids' => $monedaComprobanteId,
			'cotizaciones' => $cotizacionComprobante,
		]];

		$resultado = $this->generaAsientoContable([
			'datoscaja' => json_encode($datosCaja),
			'datoscontables' => json_encode([]),
			'datoscheques' => json_encode([]),
			'datosretenciones' => json_encode([]),
			'datoscomprobantes' => json_encode($datosComprobantes),
			'tipotransaccion_caja_id' => json_encode($data['tipotransaccion_caja_id']),
			'empresa_id' => json_encode($data['empresa_id']),
		]);

		$lineas = $resultado['asiento'] ?? [];
		if ($lineas === []) {
			return;
		}

		$data['cuentacontable_ids'] = [];
		$data['monedaasiento_ids'] = [];
		$data['centrocostoasiento_ids'] = [];
		$data['debeasientos'] = [];
		$data['haberasientos'] = [];
		$data['cotizacionasientos'] = [];
		$data['observacionasientos'] = [];

		foreach ($lineas as $linea) {
			$data['cuentacontable_ids'][] = $linea['cuentacontable_id'];
			$data['monedaasiento_ids'][] = $linea['moneda_id'];
			$data['centrocostoasiento_ids'][] = $linea['centrocosto_id'] ?? null;
			$data['debeasientos'][] = $linea['debe'] ?? 0;
			$data['haberasientos'][] = $linea['haber'] ?? 0;
			$data['cotizacionasientos'][] = $linea['cotizacion'] ?? 1;
			$data['observacionasientos'][] = $linea['observacion'] ?? $data['detalle'];
		}
	}

	private function resolverCuentaValoresADepositar(int $empresaId): ?Cuentacontable
	{
		$id = \App\Support\Caja\ChequePropioImputacionSupport::resolverCuentacontableIdValoresADepositar(
			$empresaId,
			$this->cuentacontableRepository
		);
		if ($id !== null && $id > 0) {
			return $this->cuentacontableRepository->find($id);
		}

		$codigo = (int) config('caja.valores_a_depositar_cuenta_codigo');

		return $this->resolverCuentacontablePorCodigo($empresaId, $codigo);
	}

	private function resolverCuentacontablePorCodigo(int $empresaId, int $codigo): ?Cuentacontable
	{
		if ($codigo <= 0) {
			return null;
		}

		$cuenta = $this->cuentacontableRepository->findPorCodigo($empresaId, $codigo);
		if ($cuenta) {
			return $cuenta;
		}

		// Ferli: un solo plan en empresa 1; la cobranza puede ser de emp 2/3.
		if (EntornoEmpresaSupport::esFerli()) {
			return Cuentacontable::query()
				->where('codigo', $codigo)
				->orderBy('empresa_id')
				->first();
		}

		return null;
	}

	/**
	 * El select de CC del asiento no siempre viaja en el POST (cuenta de efectivo
	 * sin centros, o el combo todavía vacío al grabar). En edición ya se toleraba.
	 *
	 * @param  array<string, mixed>  $data
	 * @return array<string, mixed>
	 */
	private function asignarIdsAsientoDesdeFormulario(array $data): array
	{
		$monedaIds = $data['monedaasiento_ids'] ?? [];
		if (! is_array($monedaIds)) {
			$monedaIds = ($monedaIds !== null && $monedaIds !== '') ? [$monedaIds] : [];
		}
		$data['moneda_ids'] = $monedaIds;

		if (! isset($data['centrocostoasiento_ids']) || ! is_array($data['centrocostoasiento_ids'])) {
			$data['centrocosto_ids'] = [];
			foreach (array_keys($monedaIds) as $i) {
				$data['centrocosto_ids'][$i] = null;
			}
		} else {
			$data['centrocosto_ids'] = $data['centrocostoasiento_ids'];
		}

		$data['debes'] = is_array($data['debeasientos'] ?? null) ? $data['debeasientos'] : [];
		$data['haberes'] = is_array($data['haberasientos'] ?? null) ? $data['haberasientos'] : [];
		$data['cotizaciones'] = is_array($data['cotizacionasientos'] ?? null) ? $data['cotizacionasientos'] : [];
		$data['observaciones'] = is_array($data['observacionasientos'] ?? null) ? $data['observacionasientos'] : [];

		return $data;
	}
}