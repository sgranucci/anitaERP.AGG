<?php
namespace App\Services\Caja;

use Symfony\Component\Process\Process;
use Symfony\Component\Process\Exception\ProcessFailedException;
use App\Repositories\Configuracion\SeteosalidaRepositoryInterface;
use App\Repositories\Caja\Caja_MovimientoRepositoryInterface;
use App\Repositories\Caja\Caja_Movimiento_CuentacajaRepositoryInterface;
use App\Repositories\Caja\Caja_Movimiento_EstadoRepositoryInterface;
use App\Repositories\Caja\Caja_Movimiento_ArchivoRepositoryInterface;
use App\Repositories\Caja\Tipotransaccion_CajaRepositoryInterface;
use App\Repositories\Caja\ConceptogastoRepositoryInterface;
use App\Repositories\Caja\ChequeRepositoryInterface;
use App\Repositories\Contable\TipoasientoRepositoryInterface;
use App\Repositories\Caja\CuentacajaRepositoryInterface;
use App\Repositories\Contable\CuentacontableRepositoryInterface;
use App\Repositories\Contable\CentrocostoRepositoryInterface;
use App\Repositories\Contable\AsientoRepositoryInterface;
use App\Repositories\Contable\Asiento_MovimientoRepositoryInterface;
use App\Models\Configuracion\Empresa;
use App\Models\Configuracion\Localidad;
use App\Models\Caja\Caja_Movimiento_Estado;
use App\Models\Caja\Cuentacaja;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Carbon\Carbon;
use App\Support\Contable\CuentacontableEmpresaHomologacionSupport;
use App\Support\Contable\PeriodoContableCierreSupport;
use App\Support\FechaGrabacionSupport;
use App\Support\Caja\AsientoMonedaDesdeOperacionSupport;
use App\Support\Caja\IngresoEgresoAsientoPesosSupport;
use App\Support\Caja\IngresoEgresoAsientoComprobanteRefSupport;
use App\Support\Caja\IngresoEgresoAsientoDescripcionSupport;
use App\Support\Caja\IngresoEgresoAsientoFacturasSupport;
use App\Support\Caja\IngresoEgresoChequeAsientoSupport;
use App\Support\Caja\IngresoEgresoCajaMontoSignoSupport;
use App\Support\Caja\IngresoEgresoCotizacionMonedaSupport;
use App\Support\Caja\IngresoEgresoComprobanteIvaAsientoSupport;
use App\Support\Caja\IngresoEgresoCentroCajaHerenciaSupport;
use App\Support\Caja\IngresoEgresoLiquidacionTarjetaSupport;
use App\Support\Caja\IngresoEgresoAnitaTesmovSupport;
use App\Support\Caja\IngresoEgresoBancoAsientoSupport;
use App\Support\Caja\IngresoEgresoCuadreCajaAsientoSupport;
use App\Support\Caja\IngresoEgresoMonedaCuentaSupport;
use App\Support\Caja\IngresoEgresoGrabacionTimingSupport;
use App\Support\Numerico\NumeroDecimalLocalSupport;
use App\Support\Compras\ProveedorCbuPagoSupport;
use App\Support\Caja\IngresoEgresoEdicionCandadoSupport;
use App\Support\Caja\IngresoEgresoSolicitudpagoSupport;
use App\Support\Caja\IngresoEgresoSolicitudpagoOpaCuentacorrienteSupport;
use App\Support\Caja\IngresoEgresoCanjeChequeSupport;
use App\Support\Caja\IngresoEgresoMultichequeSupport;
use App\Support\Caja\IngresoEgresoOperacionVariaSupport;
use App\Support\Caja\IngresoEgresoTransferenciaSupport;
use App\Support\Contable\Sicore\SicoreEmpresaAnitaSupport;
use App\Models\Solicitudpago\Solicitudpago;
use InvalidArgumentException;
use App;
use Auth;
use DB;
use Exception;

class IngresoEgresoService 
{
	private $caja_movimientoRepository;
    private $caja_movimiento_cuentacajaRepository;
    private $caja_movimiento_estadoRepository;
    private $caja_movimiento_archivoRepository;
	private $tipoasientoRepository;
	private $cuentacontableRepository;
    private $centrocostoRepository;
	private $asientoRepository;
	private $asiento_movimientoRepository;
	private $cuentacajaRepository;
	private $tipotransaccion_cajaRepository;
	private $conceptogastoRepository;
	private $chequeRepository;
	private $comprobanteIvaService;

    public function __construct(Caja_MovimientoRepositoryInterface $caja_movimientorepository,
                                Caja_Movimiento_CuentacajaRepositoryInterface $caja_movimiento_cuentacajarepository,
                                Caja_Movimiento_EstadoRepositoryInterface $caja_movimiento_estadorepository,
                                Caja_Movimiento_ArchivoRepositoryInterface $caja_movimiento_archivorepository,
								ConceptogastoRepositoryInterface $conceptogastorepository,
								TipoasientoRepositoryInterface $tipoasientorepository,
								CuentacajaRepositoryInterface $cuentacajarepository,
								CuentacontableRepositoryInterface $cuentacontablerepository,
                                CentroCostoRepositoryInterface $centrocostorepository,
								AsientoRepositoryInterface $asientorepository,
								Asiento_MovimientoRepositoryInterface $asiento_movimientorepository,
								SeteosalidaRepositoryInterface $seteosalidarepository,
								TipoTransaccion_CajaRepositoryInterface $tipotransaccion_cajarepository,
								ChequeRepositoryInterface $chequeRepository,
								IngresoEgresoComprobanteIvaService $comprobanteIvaService,
								)
    {
		$this->caja_movimientoRepository = $caja_movimientorepository;
        $this->caja_movimiento_cuentacajaRepository = $caja_movimiento_cuentacajarepository;
        $this->caja_movimiento_estadoRepository = $caja_movimiento_estadorepository;
        $this->caja_movimiento_archivoRepository = $caja_movimiento_archivorepository;
		$this->conceptogastoRepository = $conceptogastorepository;
		$this->tipoasientoRepository = $tipoasientorepository;
		$this->asientoRepository= $asientorepository;
		$this->asiento_movimientoRepository= $asiento_movimientorepository;
		$this->seteoSalidaRepository = $seteosalidarepository;
		$this->cuentacajaRepository = $cuentacajarepository;
		$this->cuentacontableRepository = $cuentacontablerepository;
        $this->centrocostoRepository = $centrocostorepository;
		$this->tipotransaccion_cajaRepository = $tipotransaccion_cajarepository;
		$this->chequeRepository = $chequeRepository;
		$this->comprobanteIvaService = $comprobanteIvaService;
    }

	public function guardaIngresoEgreso($request, $origen = null)
	{
		FechaGrabacionSupport::assertGrabable($request->input('fecha'), 'fecha del movimiento de caja');
		$this->assertPeriodoEdicionIngresoEgreso($request, (int) $request->input('empresa_id'), null);

		return $this->guardaIngresoEgresoGrabando($request, $origen);
	}

	private function guardaIngresoEgresoGrabando($request, $origen = null)
	{
		session(['empresa_id' => $request->empresa_id]);

		PeriodoContableCierreSupport::assertOperacionPermitida(
			(int) $request->input('empresa_id'),
			(string) ($request->input('fecha') ?? date('Y-m-d')),
			PeriodoContableCierreSupport::ALCANCE_CAJA
		);

		$this->validarComprobantesIvaContraCaja($request);

		try {
			$this->assertAsientoCubreFacturas($request);
		} catch (InvalidArgumentException $e) {
			return ['errores' => $e->getMessage()];
		}

		try {
			$data = $this->aplicarPagoSolicitudEnRequest($request);
			$this->normalizarImportesEnDataYRequest($request, $data);
			$this->aplicarCbuPagoEnRequest($request, $data);
			IngresoEgresoMonedaCuentaSupport::assertMonedaDeLaCuenta($data);
			IngresoEgresoTransferenciaSupport::assertBalanceado($data);
			IngresoEgresoCanjeChequeSupport::assertTieneReemplazos($data);
			IngresoEgresoMultichequeSupport::assertPuedeGrabarNuevo($data, null);
			IngresoEgresoOperacionVariaSupport::assertPuedeGrabarNuevo($data, null);
			IngresoEgresoMultichequeSupport::prepararYAssert($data);
			IngresoEgresoCuadreCajaAsientoSupport::prepararYAssertCuadre($data);
			$this->mergeCajaTrasPrepararMulticheque($request, $data);
			IngresoEgresoSolicitudpagoSupport::assertMontoCoincideConSolicitud($data);
			IngresoEgresoSolicitudpagoSupport::pisarPiernaFinancieraEnDataAsiento($data);
		} catch (InvalidArgumentException $e) {
			return ['errores' => $e->getMessage()];
		}

		$this->avisarUmbralArbolIeSiCorresponde($data);
		$data = $this->completarDetalleOperacion($data);
		$request->merge(['detalle' => $data['detalle'] ?? '']);

   		// Crea estado
	   	$data['fechas'][] = Carbon::now();
	   	$data['estados'][] = Caja_Movimiento_Estado::$enumEstado[0]['valor'];
	   	$data['observacionestados'][] = "Alta de Movimiento de Caja";

		IngresoEgresoGrabacionTimingSupport::comenzar([
			'accion' => 'guarda',
			'solicitudpago_id' => (int) ($data['solicitudpago_id'] ?? $request->input('solicitudpago_id') ?? 0),
			'empresa_id' => (int) $request->input('empresa_id'),
			'origen' => $origen ? (string) $origen : null,
		]);

		try {
			if ($origen)
			{
				$tCreate = IngresoEgresoGrabacionTimingSupport::ahora();
				IngresoEgresoSolicitudpagoSupport::assertSolicitudDisponibleParaPagar($data, true);
				$caja_movimiento = $this->caja_movimientoRepository->create($request->all());
				IngresoEgresoGrabacionTimingSupport::marcarEtapa('create_ms', $tCreate);

				if (!$caja_movimiento)
					throw new Exception('Error en grabacion');

				Self::agrega($data, $caja_movimiento, $request);

				IngresoEgresoGrabacionTimingSupport::finalizar([
					'ok' => true,
					'caja_movimiento_id' => (int) $caja_movimiento->id,
					'numerotransaccion' => (string) ($caja_movimiento->numerotransaccion ?? ''),
				]);
			}
			else
			{
				DB::beginTransaction();
				try
				{
					$tCreate = IngresoEgresoGrabacionTimingSupport::ahora();
					IngresoEgresoSolicitudpagoSupport::assertSolicitudDisponibleParaPagar($data, true);
					$caja_movimiento = $this->caja_movimientoRepository->create($request->all());
					IngresoEgresoGrabacionTimingSupport::marcarEtapa('create_ms', $tCreate);

					if ($caja_movimiento == 'Error')
						throw new Exception('Error en grabacion');

					// Guarda tablas asociadas
					if ($caja_movimiento)
						Self::agrega($data, $caja_movimiento, $request);

					$tIva = IngresoEgresoGrabacionTimingSupport::ahora();
					$this->sincronizarComprobantesIva($request, (int) $caja_movimiento->id, (int) $request->input('empresa_id'));
					IngresoEgresoGrabacionTimingSupport::marcarEtapa('iva_ms', $tIva);

					DB::commit();

					if ($caja_movimiento) {
						$tSync = IngresoEgresoGrabacionTimingSupport::ahora();
						app(\App\Services\Solicitudpago\SolicitudpagoPagoDesdeCajaService::class)
							->sincronizarDesdeMovimiento($caja_movimiento->fresh());
						IngresoEgresoGrabacionTimingSupport::marcarEtapa('sync_sp_ms', $tSync);
					}

					IngresoEgresoGrabacionTimingSupport::finalizar([
						'ok' => true,
						'caja_movimiento_id' => (int) ($caja_movimiento->id ?? 0),
						'numerotransaccion' => (string) ($caja_movimiento->numerotransaccion ?? ''),
					]);
				} catch (\Exception $e) {
					DB::rollback();

					// Anita ya se escribió dentro de agrega(): el rollback ERP no la revierte.
					if (isset($caja_movimiento) && is_object($caja_movimiento)) {
						try {
							IngresoEgresoAnitaTesmovSupport::eliminarDesdeMovimiento($caja_movimiento);
						} catch (\Throwable $anitaEx) {
							Log::warning('caja.ie.anita.rollback_delete_fail', [
								'caja_movimiento_id' => (int) ($caja_movimiento->id ?? 0),
								'numerotransaccion' => (string) ($caja_movimiento->numerotransaccion ?? ''),
								'error' => $anitaEx->getMessage(),
							]);
						}
					}

					IngresoEgresoGrabacionTimingSupport::finalizar([
						'ok' => false,
						'error' => $e->getMessage(),
						'caja_movimiento_id' => isset($caja_movimiento) && is_object($caja_movimiento)
							? (int) $caja_movimiento->id
							: null,
					]);

					return ['errores' => $e->getMessage()];
				}
			}
		} catch (\Throwable $e) {
			IngresoEgresoGrabacionTimingSupport::finalizar([
				'ok' => false,
				'error' => $e->getMessage(),
			]);
			throw $e;
		}

		return $this->respuestaExitoGrabacion($caja_movimiento ?? null, $request);
	}

	private function agrega($data, $caja_movimiento, $request)
	{
		$tLocales = IngresoEgresoGrabacionTimingSupport::ahora();
		$caja_movimiento_cuentacaja = $this->caja_movimiento_cuentacajaRepository->create($data, $caja_movimiento->id);
		$caja_movimiento_estado = $this->caja_movimiento_estadoRepository->create($data, $caja_movimiento->id);
		$caja_movimiento_archivo = $this->caja_movimiento_archivoRepository->create($request, $caja_movimiento->id);

		$this->chequeRepository->guardarChequeIngresoEgreso($data, 'create', (int) $caja_movimiento->id);
		IngresoEgresoGrabacionTimingSupport::marcarEtapa('locales_ms', $tLocales);

		// Graba asiento contable
		$tAsiento = IngresoEgresoGrabacionTimingSupport::ahora();
		if (isset($data['cuentacontable_ids']))
		{
			// Busca tipo de asiento de tesoreria
			$tipoasiento = $this->tipoasientoRepository->findPorAbreviatura('TES');

			if ($tipoasiento)
				$data['tipoasiento_id'] = $tipoasiento->id;
			else
				throw new Exception('Error en grabacion, no existe tipo de asiento de tesoreria');

			// Arma el asiento contable. La moneda se toma de los medios antes de
			// pisar moneda_ids con la grilla del asiento.
			$origenesMoneda = AsientoMonedaDesdeOperacionSupport::origenesDesdeMedios($data);
			$data['moneda_ids'] = $data['monedaasiento_ids'];
			$data['centrocosto_ids'] = $data['centrocostoasiento_ids'];
			$data['debes'] = $data['debeasientos'];
			$data['haberes'] = $data['haberasientos'];
			$data['cotizaciones'] = $data['cotizacionasientos'];
			$data['observaciones'] = $data['observacionasientos'];
			$data['cheque_ids'] = $data['cheque_ids'] ?? [];
			$data = AsientoMonedaDesdeOperacionSupport::aplicarEnPayload($data, $origenesMoneda);
			$data['caja_movimiento_id'] = $caja_movimiento->id;

			$data['observacion'] = $data['detalle'];
			$data = $this->aplicarReferenciaComprobanteAsiento($data, $caja_movimiento);

			$asiento = $this->asientoRepository->create($data);

			if ($asiento == 'Error')
				throw new Exception('Error en grabacion anita.');

			if ($asiento) {
				$asiento_movimiento = $this->asiento_movimientoRepository->create($data, $asiento->id);
				\App\Support\Contable\AsientoMovimientoChequeVinculoSupport::vincularDesdeAsiento((int) $asiento->id);
			}
		}
		IngresoEgresoGrabacionTimingSupport::marcarEtapa('asiento_ms', $tAsiento);

		$tTesmov = IngresoEgresoGrabacionTimingSupport::ahora();
		IngresoEgresoAnitaTesmovSupport::grabarDesdeMovimiento($caja_movimiento->fresh());
		IngresoEgresoGrabacionTimingSupport::marcarEtapa('tesmov_ms', $tTesmov);

		$tOpa = IngresoEgresoGrabacionTimingSupport::ahora();
		IngresoEgresoSolicitudpagoOpaCuentacorrienteSupport::persistirDesdeMovimiento($caja_movimiento->fresh());
		IngresoEgresoGrabacionTimingSupport::marcarEtapa('opa_cc_ms', $tOpa);
	}

    public function actualizaIngresoEgreso($request, $id, $origen = null)
    {
        FechaGrabacionSupport::assertGrabable($request->input('fecha'), 'fecha del movimiento de caja');
        $this->assertPeriodoEdicionIngresoEgreso($request, (int) $request->input('empresa_id'), (int) $id);

        return $this->actualizaIngresoEgresoGrabando($request, $id, $origen);
    }

    private function actualizaIngresoEgresoGrabando($request, $id, $origen = null)
    {
        session(['empresa_id' => $request->empresa_id]);

		$movCandado = $this->caja_movimientoRepository->find($id);
		if ($movCandado) {
			try {
				IngresoEgresoEdicionCandadoSupport::assertEditable($movCandado);
			} catch (InvalidArgumentException $e) {
				return ['errores' => $e->getMessage()];
			}
		}

		PeriodoContableCierreSupport::assertOperacionPermitida(
			(int) $request->input('empresa_id'),
			(string) ($request->input('fecha') ?? date('Y-m-d')),
			PeriodoContableCierreSupport::ALCANCE_CAJA
		);

		$this->validarComprobantesIvaContraCaja($request);

		try {
			$this->assertAsientoCubreFacturas($request);
		} catch (InvalidArgumentException $e) {
			return ['errores' => $e->getMessage()];
		}

		try {
			$data = $this->aplicarPagoSolicitudEnRequest($request);
			$this->normalizarImportesEnDataYRequest($request, $data);
			$this->aplicarCbuPagoEnRequest($request, $data);
			IngresoEgresoMonedaCuentaSupport::assertMonedaDeLaCuenta($data);
			IngresoEgresoTransferenciaSupport::assertBalanceado($data);
			IngresoEgresoCanjeChequeSupport::assertTieneReemplazos($data);
			IngresoEgresoMultichequeSupport::assertPuedeGrabarNuevo($data, (int) $id);
			IngresoEgresoOperacionVariaSupport::assertPuedeGrabarNuevo($data, (int) $id);
			IngresoEgresoMultichequeSupport::prepararYAssert($data);
			IngresoEgresoCuadreCajaAsientoSupport::prepararYAssertCuadre($data);
			$this->mergeCajaTrasPrepararMulticheque($request, $data);
			IngresoEgresoSolicitudpagoSupport::assertMontoCoincideConSolicitud($data);
			IngresoEgresoSolicitudpagoSupport::pisarPiernaFinancieraEnDataAsiento($data);
		} catch (InvalidArgumentException $e) {
			return ['errores' => $e->getMessage()];
		}

		$data = $this->completarDetalleOperacion($data);
		$request->merge(['detalle' => $data['detalle'] ?? '']);

   		// Crea estado
	   	$data['fechas'][] = Carbon::now();
	   	$data['estados'][] = Caja_Movimiento_Estado::$enumEstado[0]['valor'];
	   	$data['observacionestados'][] = "Alta de Movimiento de Caja";

		if ($origen)
			Self::actualiza($data, $id, $request);
		else
		{
			DB::beginTransaction();
			try
			{
				Self::actualiza($data, $id, $request);

				$this->sincronizarComprobantesIva($request, $id, (int) $request->input('empresa_id'));

				DB::commit();

				$mov = $this->caja_movimientoRepository->find($id);
				if ($mov) {
					app(\App\Services\Solicitudpago\SolicitudpagoPagoDesdeCajaService::class)
						->sincronizarDesdeMovimiento($mov);
				}
			} catch (\Exception $e) {
				DB::rollback();

				return ['errores' => $e->getMessage()];
			}
		}
        return ['mensaje' => 'ok'];
    }

	private function actualiza($data, $id, $request)
	{
		$movAntes = $this->caja_movimientoRepository->find($id);

		// Graba movimiento de caja
		$caja_movimiento = $this->caja_movimientoRepository->update($data, $id);

		if ($caja_movimiento === 'Error')
			throw new Exception('Error en grabacion anita.');

		// Graba movimientos de cuentas de caja
		$this->caja_movimiento_cuentacajaRepository->update($data, $id);

		// Graba movimientos de estados del movimiento de caja
		$this->caja_movimiento_estadoRepository->update($data, $id);

		// Graba archivos del ingreso egreso
		$this->caja_movimiento_archivoRepository->update($request, $id);

		$this->chequeRepository->guardarChequeIngresoEgreso($data, 'update', (int) $id);

		// Graba asiento
		if (isset($data['cuentacontable_ids']))
		{
			// Busca el asiento correspondiente al movimiento de caja
			$asiento = $this->asientoRepository->leeAsientoPorClave($id, 'caja_movimiento_id');

			if (count($asiento) > 0) {
				$asiento_id = $asiento[0]->id;
				$data['tipoasiento_id'] = $asiento[0]->tipoasiento_id;
				$data['numeroasiento'] = $asiento[0]->numeroasiento;
			}

			// Arma el asiento contable. La moneda se toma de los medios antes de
			// pisar moneda_ids con la grilla del asiento.
			$origenesMoneda = AsientoMonedaDesdeOperacionSupport::origenesDesdeMedios($data);
			$data['moneda_ids'] = $data['monedaasiento_ids'];
			$data['centrocosto_ids'] = $data['centrocostoasiento_ids'];
			$data['debes'] = $data['debeasientos'];
			$data['haberes'] = $data['haberasientos'];
			$data['cotizaciones'] = $data['cotizacionasientos'];
			$data['observaciones'] = $data['observacionasientos'];
			$data['cheque_ids'] = $data['cheque_ids'] ?? [];
			$data = AsientoMonedaDesdeOperacionSupport::aplicarEnPayload($data, $origenesMoneda);
			$data['caja_movimiento_id'] = $id;
			$data['observacion'] = $data['detalle'];

			$movRef = $this->caja_movimientoRepository->find($id);
			$data = $this->aplicarReferenciaComprobanteAsiento($data, $movRef);

			if (count($asiento) > 0)
			{
				$asiento = $this->asientoRepository->update($data, $asiento_id);

				if ($asiento === 'Error')
					throw new Exception('Error en grabacion anita.');

				// Graba movimientos del asiento
				$this->asiento_movimientoRepository->update($data, $asiento_id);
				\App\Support\Contable\AsientoMovimientoChequeVinculoSupport::vincularDesdeAsiento((int) $asiento_id);
			}
			else
			{
				// Busca tipo de asiento de tesoreria
				$tipoasiento = $this->tipoasientoRepository->findPorAbreviatura('TES');

				if ($tipoasiento)
					$data['tipoasiento_id'] = $tipoasiento->id;
				else
					throw new Exception('Error en grabacion, no existe tipo de asiento de tesoreria');

				$asiento = $this->asientoRepository->create($data);

				if ($asiento == 'Error')
					throw new Exception('Error en grabacion anita.');

				if ($asiento) {
					$asiento_movimiento = $this->asiento_movimientoRepository->create($data, $asiento->id);
					\App\Support\Contable\AsientoMovimientoChequeVinculoSupport::vincularDesdeAsiento((int) $asiento->id);
				}
			}
		}

		$cambiosBanco = IngresoEgresoBancoAsientoSupport::alinearCuentasCajaDesdeAsiento((int) $id);
		$mov = $this->caja_movimientoRepository->find($id);
		IngresoEgresoAnitaTesmovSupport::eliminarDesdeMovimiento($movAntes);
		IngresoEgresoAnitaTesmovSupport::grabarDesdeMovimiento($mov);
		if ($cambiosBanco !== []) {
			IngresoEgresoAnitaTesmovSupport::actualizarEmisorPorCambioDeBanco($mov, $cambiosBanco);
		}
		IngresoEgresoSolicitudpagoOpaCuentacorrienteSupport::persistirDesdeMovimiento($mov);
	}

	public function copiarIngresoEgreso(Request $request)
    {
		$id = $request->id;
		$fechacopia = $request->fechacopia;
		$flRevierte = false;

		if (isset($request->revierte))
			$flRevierte = true;

		$data = $this->caja_movimientoRepository->find($id)->toArray();

		$cuentacaja_ids = [];
		$montos = [];
		$moneda_ids = [];
		$cotizaciones = [];
		foreach ($data['caja_movimiento_cuentacaja'] as $movimiento)
		{
			$cuentacaja_ids[] = $movimiento['cuentacaja_id'];

			if ($flRevierte)
			{
				if ($movimiento['monto'] >= 0)
					$montos[] = $movimiento['monto'] * -1.;
				else
					$montos[] = abs($movimiento['monto']);
			}
			else
				$montos[] = $movimiento['monto'];

			$cuentacaja_ids[] = $movimiento['cuentacaja_id'];
			$moneda_ids[] = $movimiento['moneda_id'];
			$cotizaciones[] = $movimiento['cotizacion'];
		}
		$nombrearchivos = [];
		foreach ($data['caja_movimiento_archivos'] as $archivo) 
			$nombrearchivos[] = $archivo['nombrearchivo'];

		$datas = ['cuentacaja_ids' => $cuentacaja_ids,
					'moneda_ids' => $moneda_ids,
					'cotizaciones' => $cotizaciones,
					'montos' => $montos,
					];

		// Modifica la observacion
		$data['detalle'] = ($flRevierte ? 'Revierte movimiento ' : 'Copiado de ').$data['numeroasiento'].' '.$data['detalle'];

		// Graba el ingreso y egreso
		DB::beginTransaction();
		try
		{
			$caja_movimiento = $this->caja_movimientoRepository->create($data);

			if ($caja_movimiento == 'Error')
				throw new Exception('Error en grabacion anita.');

			// Guarda tablas asociadas
			if ($caja_movimiento)
			{
				$this->caja_movimiento_cuentacajaRepository->create($datas, $caja_movimiento->id);
				$this->caja_movimiento_estadoRepository->create($datas, $caja_movimiento->id);
				
				foreach($nombrearchivos as $archivo)
					$caja_movimiento_archivo = $this->caja_movimiento_archivoRepository->copiaArchivo($id, $archivo, $caja_movimiento->id);
			}

			DB::commit();

			return ['caja_movimiento_id' => $caja_movimiento->id, 'numerotransaccion' => $caja_movimiento->numerotransaccion];

		} catch (\Exception $e) {
			DB::rollback();

			// Borra el asiento creado

			return ['errores' => $e->getMessage()];
		}
	}
	
	public function borraIngresoEgreso($id)
	{
	}

	public function generaAsientoContable(array $data)
	{
		try {
			IngresoEgresoSolicitudpagoSupport::aplicarPagoDesdeSolicitud($data);
		} catch (InvalidArgumentException $e) {
			return ['errores' => $e->getMessage()];
		}

		$datosCaja = json_decode($data['datoscaja'] ?? '[]') ?: [];
		$datosContables = json_decode($data['datoscontables'] ?? '[]') ?: [];
		$datosChequesEmitidos = json_decode($data['datoscheques_emitidos'] ?? '[]') ?: [];
		$datosChequesRecibidos = json_decode($data['datoscheques_recibidos'] ?? '[]') ?: [];
		$datosChequesReemplazo = json_decode($data['datoscheques_reemplazo'] ?? '[]') ?: [];
		$tipotransaccion_caja_id = (int) ($data['tipotransaccion_caja_id'] ?? 0);
		if ($tipotransaccion_caja_id <= 0) {
			$tipotransaccion_caja_id = (int) json_decode((string) ($data['tipotransaccion_caja_id'] ?? '0'));
		}
		$conceptogasto_id = json_decode($data['conceptogasto_id'] ?? '0');
		$empresa_id = (int) json_decode($data['empresa_id'] ?? '0');
		$fechaOperacion = (string) ($data['fecha'] ?? date('Y-m-d'));
		$solicitudpagoId = IngresoEgresoSolicitudpagoSupport::solicitudpagoIdDesdeData($data);

		$tipotransaccion_caja = $this->tipotransaccion_cajaRepository->find($tipotransaccion_caja_id);
		$signo = IngresoEgresoCajaMontoSignoSupport::signoPersistencia($tipotransaccion_caja);

		// IMC: fuerza Haber Multicheque = total cheques recibidos (preview AJAX).
		if (IngresoEgresoMultichequeSupport::esMulticheque($tipotransaccion_caja)) {
			$payloadImc = [
				'tipotransaccion_caja_id' => $tipotransaccion_caja_id,
				'datoscheques_recibidos' => $data['datoscheques_recibidos'] ?? '[]',
				'montocheque_recibidos' => $data['montocheque_recibidos'] ?? [],
				'montocheque_emitidos' => $data['montocheque_emitidos'] ?? [],
				'cheque_anulado_ids' => $data['cheque_anulado_ids'] ?? [],
			];
			foreach ($datosChequesRecibidos as $ch) {
				$payloadImc['montocheque_recibidos'][] = $ch->montos ?? 0;
			}
			try {
				IngresoEgresoMultichequeSupport::prepararYAssert($payloadImc);
			} catch (InvalidArgumentException $e) {
				return ['mensaje' => 'ng', 'errores' => $e->getMessage()];
			}
			$datosCaja = [(object) [
				'cuentacaja_ids' => (int) ($payloadImc['cuentacaja_ids'][0] ?? 0),
				'moneda_ids' => (int) ($payloadImc['moneda_ids'][0] ?? 1),
				'montos' => (float) ($payloadImc['montos'][0] ?? 0),
				'cotizaciones' => (float) ($payloadImc['cotizaciones'][0] ?? 1),
				'observaciones' => (string) ($payloadImc['observaciones'][0] ?? ''),
			]];
			$datosChequesEmitidos = [];
			$datosChequesReemplazo = [];
			// IMC siempre regenera el asiento desde Multicheque + cheques recibidos.
			$datosContables = [];
		}

		// Pago desde SP: asiento = cuentas de la solicitud (on the fly).
		if ($solicitudpagoId > 0 && count($datosContables) == 0) {
			$sp = Solicitudpago::query()
				->with(['cuentas.cuentacontables', 'retenciones'])
				->find($solicitudpagoId);
			if ($sp && $sp->cuentas->isNotEmpty()) {
				$monedaId = (int) ($sp->moneda_id ?? 0);
				$cotizacion = 1;
				if (is_array($datosCaja) || $datosCaja instanceof \Traversable) {
					foreach ($datosCaja as $movimiento) {
						$monedaMov = (int) ($movimiento->moneda_ids ?? 0);
						if ($monedaMov > 0) {
							$monedaId = $monedaMov;
							$cotizacion = $movimiento->cotizaciones ?? 1;
							break;
						}
					}
				}
				if ($monedaId <= 0) {
					foreach ($datosChequesEmitidos as $chequeSp) {
						$monedaMov = (int) ($chequeSp->moneda_ids ?? 0);
						if ($monedaMov > 0) {
							$monedaId = $monedaMov;
							$cotizacion = $chequeSp->cotizaciones ?? 1;
							break;
						}
					}
				}
				if ($monedaId <= 0) {
					$monedaId = 1;
				}

				try {
					$asientoSp = IngresoEgresoSolicitudpagoSupport::lineasAsientoDesdeSolicitud(
						$sp,
						$monedaId,
						$cotizacion,
						is_array($datosCaja) ? $datosCaja : [],
						$empresa_id,
						(int) $signo
					);
				} catch (InvalidArgumentException $e) {
					return ['mensaje' => 'ng', 'errores' => $e->getMessage()];
				}
				if ($asientoSp !== []) {
					$lineasCheques = [];
					IngresoEgresoChequeAsientoSupport::agregarLineasCheques(
						$lineasCheques,
						$datosChequesEmitidos,
						$datosChequesRecibidos,
						$datosChequesReemplazo,
						$signo,
						$empresa_id,
						$fechaOperacion,
						$this->cuentacajaRepository,
						$this->cuentacontableRepository
					);
					if ($lineasCheques !== []) {
						$hayCaja = false;
						foreach ($datosCaja as $movCajaSp) {
							if ((int) ($movCajaSp->cuentacaja_ids ?? 0) > 0
								&& abs((float) ($movCajaSp->montos ?? 0)) > 0.01) {
								$hayCaja = true;
								break;
							}
						}
						$financierasCaja = [];
						if ($hayCaja) {
							$financierasCaja = array_values(array_filter(
								$asientoSp,
								static fn (array $linea) => IngresoEgresoSolicitudpagoSupport::esCodigoCajaBanco(
									(string) ($linea['codigo'] ?? '')
								)
							));
						}
						$asientoSp = IngresoEgresoSolicitudpagoSupport::reemplazarPiernaFinanciera(
							$asientoSp,
							array_merge($financierasCaja, $lineasCheques)
						);
					}

					return [
						'mensaje' => 'ok',
						'asiento' => $this->aplicarDescripcionEnAsientoGenerado($asientoSp, $data, $datosCaja, $tipotransaccion_caja),
					];
				}
			}
		}

		// Arma cuentas contables de cada imputacion de caja
		$asiento = [];
		if (count($datosContables) > 0)
		{
			foreach($datosContables as $imputacionContable)
			{
				$cuentaImputacionId = CuentacontableEmpresaHomologacionSupport::idParaEmpresa(
					(int) $imputacionContable->cuentacontable_ids,
					$empresa_id,
				);
				$cuentacontable = $this->cuentacontableRepository->find($cuentaImputacionId);

				if ($cuentacontable)
					$asiento[] = [ 'cuentacontable_id' => $cuentaImputacionId,
							'codigo' => $cuentacontable->codigo,
							'nombre' => $cuentacontable->nombre,
							'moneda_id' => $imputacionContable->monedaasiento_ids,
							'cotizacion' => $imputacionContable->cotizacionasientos,
							'centrocosto_id' => $imputacionContable->centrocostoasiento_ids,
							'debe' => $imputacionContable->debeasientos,
							'haber' => $imputacionContable->haberasientos,
							'observacion' => $imputacionContable->observacionasientos,
							'carga_cuentacontable_manual' => $imputacionContable->carga_cuentacontable_manuales,
							'comprobante_ref' => (string) ($imputacionContable->comprobante_refs ?? ''),
							];
			}
		}
		else
		{
			$asientoNativoExtranjero = IngresoEgresoAsientoPesosSupport::esOperacionNativaExtranjeraDesdeCaja(
				$datosCaja,
				array_merge($datosChequesEmitidos, $datosChequesRecibidos, $datosChequesReemplazo)
			);
			foreach($datosCaja as $movimiento)
			{
				// Busca la cuenta contable de la cuenta de caja 
				$cuentacaja = $this->cuentacajaRepository->find($movimiento->cuentacaja_ids);

				// Busca si la imputacion ya existe
				if ($cuentacaja)
				{
					// Egreso: abs + signo. Ingreso: conserva el menos de la línea (salida de esa cuenta).
					$importeFirmado = IngresoEgresoCajaMontoSignoSupport::importeFirmadoParaAsiento(
						(float) $movimiento->montos,
						$tipotransaccion_caja
					);
					$decimalesAsiento = $asientoNativoExtranjero ? 2 : IngresoEgresoAsientoPesosSupport::DECIMALES_CAJA;
					if ($importeFirmado > 0)
					{
						$debe = round(abs($importeFirmado), $decimalesAsiento);
						$haber = '';
					}
					else
					{
						$debe = '';
						$haber = round(abs($importeFirmado), $decimalesAsiento);
					}

					$cuentaCajaId = CuentacontableEmpresaHomologacionSupport::idParaEmpresa(
						(int) $cuentacaja->cuentacontable_id,
						$empresa_id,
					);
					$monedaCuenta = (int) ($cuentacaja->moneda_id ?: ($movimiento->moneda_ids ?? 1));
					if (! $asientoNativoExtranjero && $monedaCuenta > 1) {
						if ($debe !== '') {
							$debe = IngresoEgresoAsientoPesosSupport::aPesos((float) $debe, $monedaCuenta, $movimiento->cotizaciones ?? 1, $fechaOperacion);
						}
						if ($haber !== '') {
							$haber = IngresoEgresoAsientoPesosSupport::aPesos((float) $haber, $monedaCuenta, $movimiento->cotizaciones ?? 1, $fechaOperacion);
						}
						$monedaCuenta = 1;
					}
					for ($i = 0, $flExiste = false; $i < count($asiento) && !$flExiste; $i++)
					{
						if ($asiento[$i]['cuentacontable_id'] == $cuentaCajaId &&
							$asiento[$i]['moneda_id'] == $monedaCuenta &&
							$asiento[$i]['cotizacion'] == $movimiento->cotizaciones)
							$flExiste = true;
					}
					if (!$flExiste)
					{
						$cuentacontable = $this->cuentacontableRepository->find($cuentaCajaId);

						if ($cuentacontable)
							$asiento[] = [ 'cuentacontable_id' => $cuentaCajaId,
											'codigo' => $cuentacontable->codigo,
											'nombre' => $cuentacontable->nombre,
											'moneda_id' => $monedaCuenta,
											'cotizacion' => $movimiento->cotizaciones,
											'centrocosto_id' => 0,
											'debe' => $debe,
											'haber' => $haber,
											'observacion' => '',
											'carga_cuentacontable_manual' => 'N'
									];
					}
					else
					{
						$asiento[$i - 1]['debe'] = (float) ($asiento[$i - 1]['debe'] ?: 0) + (float) ($debe ?: 0);
						$asiento[$i - 1]['haber'] = (float) ($asiento[$i - 1]['haber'] ?: 0) + (float) ($haber ?: 0);
					}
				}
			}

			IngresoEgresoChequeAsientoSupport::agregarLineasCheques(
				$asiento,
				$datosChequesEmitidos,
				$datosChequesRecibidos,
				$datosChequesReemplazo,
				$signo,
				$empresa_id,
				$fechaOperacion,
				$this->cuentacajaRepository,
				$this->cuentacontableRepository
			);
			if (! $asientoNativoExtranjero) {
				IngresoEgresoAsientoPesosSupport::pasarLineasAPesos($asiento, $fechaOperacion);
			}
		}

		// Comprobantes IVA (pueden ser menores que el pago) y el resto al concepto de gasto.
		$comprobantesIva = $this->decodificarComprobantesIvaJson($data['comprobantes_ivacompra_json'] ?? null);
		$comprobantesIva = IngresoEgresoCotizacionMonedaSupport::alinearComprobantesConCaja(
			$comprobantesIva,
			IngresoEgresoCotizacionMonedaSupport::lineasCajaDesdeData($data)
		);

		// Rango de líneas del gasto/IVA de los comprobantes: de ahí sale el centro de la contrapartida.
		$desdeGastoIva = count($asiento);
		$hastaGastoIva = $desdeGastoIva;
		if ($comprobantesIva !== []) {
			$this->agregarLineasDebeComprobantesIva($asiento, $comprobantesIva, $signo, $empresa_id);
			$hastaGastoIva = count($asiento);
		}

		if ($conceptogasto_id > 0 && count($datosContables) == 0 && $asiento !== [])
		{
			$conceptogasto = $this->conceptogastoRepository->find($conceptogasto_id);

			if ($conceptogasto)
			{
				// Asume como moneda del asiento la moneda del 1er. movimiento
				$monedaAsiento_id = $asiento[0]['moneda_id'];
				$cotizacion = $asiento[0]['cotizacion'];

				$totalDebe = $totalHaber = 0.;
				foreach($asiento as $movimiento)
				{
					$coef = calculaCoeficienteMoneda($monedaAsiento_id, $movimiento['moneda_id'], $movimiento['cotizacion']);

					if ($movimiento['debe'])
						$totalDebe += $movimiento['debe'] * $coef;

					if ($movimiento['haber'])
						$totalHaber += $movimiento['haber'] * $coef;
				}

				$diferencia = round($totalHaber - $totalDebe, 2);
				if (abs($diferencia) > 0.05)
				{
					if ($diferencia > 0)
					{
						$debe = $diferencia;
						$haber = '';
					}
					else
					{
						$debe = '';
						$haber = abs($diferencia);
					}

					foreach($conceptogasto->conceptogasto_cuentacontables as $cuenta)
					{
						// La empresa vive en la cuenta contable (el vínculo concepto-cuenta no la tiene).
						if ($cuenta->cuentacontables && (int) $cuenta->cuentacontables->empresa_id == (int) $empresa_id)
						{
							$cuentacontable = $this->cuentacontableRepository->find($cuenta->cuentacontable_id);

							if ($cuentacontable)
							{
								$asiento[] = [ 'cuentacontable_id' => $cuentacontable->id,
												'codigo' => $cuentacontable->codigo,
												'nombre' => $cuentacontable->nombre,
												'moneda_id' => $monedaAsiento_id,
												'cotizacion' => $cotizacion,
												'centrocosto_id' => 0,
												'debe' => $debe,
												'haber' => $haber,
												'observacion' => '',
												'carga_cuentacontable_manual' => 'N'
										];
							}
						}
					}
				}
			}
		}

		// Caja, cheques y cupones de tarjeta: si su cuenta maneja centro, heredan el del gasto.
		$asiento = IngresoEgresoCentroCajaHerenciaSupport::aplicar($asiento, $desdeGastoIva, $hastaGastoIva);

		if ($solicitudpagoId > 0 && $asiento !== []) {
			$monedaIdAsiento = (int) ($asiento[0]['moneda_id'] ?? 1);
			$cotizAsiento = $asiento[0]['cotizacion'] ?? 1;
			$cajaParaPierna = is_array($datosCaja) ? $datosCaja : [];
			foreach ($cajaParaPierna as $movimiento) {
				$monedaMov = (int) ($movimiento->moneda_ids ?? 0);
				if ($monedaMov > 0) {
					$monedaIdAsiento = $monedaMov;
					$cotizAsiento = $movimiento->cotizaciones ?? $cotizAsiento;
					break;
				}
			}
			$asiento = IngresoEgresoSolicitudpagoSupport::aplicarPiernaFinancieraALineas(
				$asiento,
				$cajaParaPierna,
				$empresa_id,
				$monedaIdAsiento,
				$cotizAsiento,
				(int) $signo
			);
		}

		return [
			'mensaje' => 'ok',
			'asiento' => $this->aplicarDescripcionEnAsientoGenerado($asiento, $data, $datosCaja, $tipotransaccion_caja),
		];
	}

	/** @param  list<array<string, mixed>>  $comprobantes */
	private function agregarLineasDebeComprobantesIva(array &$asiento, array $comprobantes, int $signo, int $empresaId = 0): void
	{
		if ($asiento === []) {
			return;
		}

		$monedaAsientoId = $asiento[0]['moneda_id'];
		$cotizacion = $asiento[0]['cotizacion'];

		// Las líneas del comprobante quedan en su moneda y cotización; el balanceo
		// (concepto de gasto y AsientoBalanceSupport) convierte con la de cada línea.
		try {
			foreach ($comprobantes as $comprobante) {
				if (! is_array($comprobante)) {
					continue;
				}
				// Misma moneda/cotización que caja y asiento (alineada antes de armar el DEBE).
				$monedaComp = (int) $monedaAsientoId;
				$cotComp = NumeroDecimalLocalSupport::aFloat($cotizacion, 1.0);

				// La liquidación de tarjeta es un ingreso de caja por el neto, pero
				// los gastos del DTC van al DEBE. El bruto acredita la cuenta de la tarjeta.
				$esLiquidacion = IngresoEgresoLiquidacionTarjetaSupport::es($comprobante);
				$signoConcepto = $esLiquidacion ? -1 : $signo;

				// Toda línea que sale de los conceptos de esta factura lleva su referencia:
				// aunque el operador le cambie la cuenta en la grilla, queda atada al comprobante.
				$refComprobante = IngresoEgresoAsientoComprobanteRefSupport::refDesdePayload($comprobante);

				foreach (IngresoEgresoComprobanteIvaAsientoSupport::lineasDebeDesdeComprobantes(
					[$comprobante],
					1,
					$empresaId > 0 ? $empresaId : null,
				) as $linea) {
					$linea['comprobante_ref'] = $refComprobante;
					$this->agregarLineaConceptoIva($asiento, $linea, $signoConcepto, $monedaComp, $cotComp);
				}

				if ($esLiquidacion) {
					$this->agregarHaberCuponesTarjeta($asiento, $comprobante, $monedaComp, $cotComp, $empresaId);
				}
			}
		} catch (\Throwable $e) {
			throw new Exception($e->getMessage());
		}
	}

	/** @param  array<string, mixed>  $linea */
	private function agregarLineaConceptoIva(array &$asiento, array $linea, int $signo, int $monedaId, float $cotizacion): void
	{
		$cuentacontable = $this->cuentacontableRepository->find($linea['cuentacontable_id']);
		if (! $cuentacontable) {
			return;
		}

		$importe = round((float) $linea['importe'], 2);
		// Contrapartida de la caja: egreso (signo < 0) deja el gasto/compra
		// al DEBE y la caja al HABER. El signo del tipo no se copia a estas líneas.
		$asiento[] = [
			'cuentacontable_id' => $linea['cuentacontable_id'],
			'codigo' => $cuentacontable->codigo,
			'nombre' => $cuentacontable->nombre,
			'moneda_id' => $monedaId,
			'cotizacion' => $cotizacion,
			'centrocosto_id' => $linea['centrocosto_id'] ?? 0,
			'debe' => $signo < 0 ? $importe : '',
			'haber' => $signo >= 0 ? $importe : '',
			'observacion' => $linea['observacion'] ?? '',
			'carga_cuentacontable_manual' => 'N',
			'comprobante_ref' => (string) ($linea['comprobante_ref'] ?? ''),
		];
	}

	/** @param  array<string, mixed>  $comprobante */
	private function agregarHaberCuponesTarjeta(array &$asiento, array $comprobante, int $monedaId, float $cotizacion, int $empresaId): void
	{
		$bruto = IngresoEgresoLiquidacionTarjetaSupport::bruto($comprobante);
		$cuentaCajaId = IngresoEgresoLiquidacionTarjetaSupport::cuentacajaTarjetaId($comprobante);
		if ($bruto <= 0 || $cuentaCajaId <= 0) {
			throw new Exception('La liquidación de tarjeta no tiene cupones o cuenta de tarjeta.');
		}

		$cuentacaja = $this->cuentacajaRepository->find($cuentaCajaId);
		if (! $cuentacaja) {
			throw new Exception('No está la cuenta de caja de la tarjeta.');
		}
		$cuentaId = CuentacontableEmpresaHomologacionSupport::idParaEmpresa(
			(int) ($cuentacaja->cuentacontable_id ?? 0),
			$empresaId,
		);
		$cuentacontable = $cuentaId > 0 ? $this->cuentacontableRepository->find($cuentaId) : null;
		if (! $cuentacontable) {
			$nombre = (string) ($cuentacaja->nombre ?? 'la tarjeta');
			throw new Exception('La cuenta de caja '.$nombre.' no tiene cuenta contable para acreditar los cupones.');
		}

		$asiento[] = [
			'cuentacontable_id' => (int) $cuentacontable->id,
			'codigo' => $cuentacontable->codigo,
			'nombre' => $cuentacontable->nombre,
			'moneda_id' => $monedaId,
			'cotizacion' => $cotizacion,
			'centrocosto_id' => 0,
			'debe' => '',
			'haber' => $bruto,
			'observacion' => 'Cupones '.$cuentacaja->nombre,
			'carga_cuentacontable_manual' => 'N',
		];
	}

	/**
	 * Cierres antes de grabar nada (ni caja ni Anita): fecha del movimiento vieja y nueva,
	 * y los comprobantes IVA bajo el período de Caja. Cuentas a pagar solo corta si el I/E
	 * graba o modifica cuenta corriente de proveedores (OPA directa o por SP anticipada).
	 *
	 * @param  int|null  $cajaMovimientoId  null en alta
	 */
	private function assertPeriodoEdicionIngresoEgreso($request, int $empresaId, ?int $cajaMovimientoId): void
	{
		$fechaNueva = (string) ($request->input('fecha') ?? date('Y-m-d'));
		$movAnterior = $cajaMovimientoId ? $this->caja_movimientoRepository->find($cajaMovimientoId) : null;
		$fechaAnterior = $movAnterior ? substr((string) $movAnterior->fecha, 0, 10) : null;
		$cambiaFecha = $fechaAnterior !== null && $fechaAnterior !== $fechaNueva;
		$cajaId = (int) ($cajaMovimientoId ?? 0);

		if ($cambiaFecha) {
			PeriodoContableCierreSupport::assertOperacionPermitida(
				$empresaId,
				$fechaAnterior,
				PeriodoContableCierreSupport::ALCANCE_CAJA
			);
		}

		$comprobantes = $this->comprobantesIvaPorSincronizar($request);
		if ($comprobantes !== null) {
			$this->comprobanteIvaService->assertPeriodoComprobantesJson($comprobantes, $empresaId, $cajaId);
		}

		if (! IngresoEgresoSolicitudpagoOpaCuentacorrienteSupport::grabaOModificaCuentacorrienteProveedor(
			$request->all(),
			$movAnterior
		)) {
			return;
		}

		PeriodoContableCierreSupport::assertOperacionPermitida(
			$empresaId,
			$fechaNueva,
			PeriodoContableCierreSupport::ALCANCE_CUENTAS_PAGAR
		);
		if ($cambiaFecha) {
			PeriodoContableCierreSupport::assertOperacionPermitida(
				$empresaId,
				$fechaAnterior,
				PeriodoContableCierreSupport::ALCANCE_CUENTAS_PAGAR
			);
		}
	}

	/**
	 * Lista de comprobantes IVA que el I/E va a grabar. Null = no toca comprobantes;
	 * [] = los quita (OPV o JSON vacío). Espeja sincronizarComprobantesIva.
	 *
	 * @return list<mixed>|null
	 */
	private function comprobantesIvaPorSincronizar($request): ?array
	{
		$contextoOpv = [
			'tipotransaccion_caja_id' => (int) $request->input('tipotransaccion_caja_id', 0),
			'tipo_abreviatura' => (string) $request->input('tipo_abreviatura', ''),
			'tipo_operacion' => (string) $request->input('tipo_operacion', ''),
		];
		if (IngresoEgresoOperacionVariaSupport::esOpvDesdeData($contextoOpv)) {
			return [];
		}

		$json = $request->input('comprobantes_ivacompra_json');
		if ($json === null || $json === '') {
			return null;
		}

		return $this->decodificarComprobantesIvaJson($json);
	}

	private function sincronizarComprobantesIva($request, int $cajaMovimientoId, int $empresaId): void
	{
		$contextoOpv = [
			'tipotransaccion_caja_id' => (int) $request->input('tipotransaccion_caja_id', 0),
			'tipo_abreviatura' => (string) $request->input('tipo_abreviatura', ''),
			'tipo_operacion' => (string) $request->input('tipo_operacion', ''),
		];
		if (IngresoEgresoOperacionVariaSupport::esOpvDesdeData($contextoOpv)) {
			// OPV no admite comprobantes: limpia cualquier asociación previa.
			$this->comprobanteIvaService->sincronizarDesdeJson($cajaMovimientoId, $empresaId, []);

			return;
		}

		$refsPorFilaId = $this->referenciasFacturaPorFilaAsiento($request);

		$json = $request->input('comprobantes_ivacompra_json');
		if ($json === null || $json === '') {
			// Facturas sin cambios, pero el asiento se reescribió por posición: reatar las filas.
			if ($refsPorFilaId !== []) {
				$this->comprobanteIvaService->vincularAsientoPorReferencias($cajaMovimientoId, $refsPorFilaId);
			}

			return;
		}

		$comprobantes = $this->decodificarComprobantesIvaJson($json);
		$comprobantes = $this->comprobanteIvaService->completarGastosBancarios(
			$comprobantes,
			$this->lineasCajaParaGastoBanco($request)
		);
		$comprobantes = IngresoEgresoCotizacionMonedaSupport::alinearComprobantesConCaja(
			$comprobantes,
			IngresoEgresoCotizacionMonedaSupport::lineasCajaDesdeData($request->all())
		);
		$this->comprobanteIvaService->sincronizarDesdeJson(
			$cajaMovimientoId,
			$empresaId,
			$comprobantes,
			true,
			$refsPorFilaId
		);
	}

	/**
	 * Cada fila de la grilla del asiento viaja con la referencia de la factura de la que salió
	 * (`comprobante_refs[]`, mismo orden que `cuentacontable_ids[]`). Se traduce al id de
	 * `asiento_movimiento` que grabó el repositorio en esta misma corrida.
	 *
	 * @param  \Illuminate\Http\Request  $request
	 * @return array<int, string> asiento_movimiento.id → referencia (solo filas con factura)
	 */
	private function referenciasFacturaPorFilaAsiento($request): array
	{
		// Pago desde solicitud de pago: el asiento se rearma en servidor y la grilla no coincide.
		if (IngresoEgresoSolicitudpagoSupport::solicitudpagoIdDesdeData($request->all()) > 0) {
			return [];
		}

		$cuentas = $request->input('cuentacontable_ids', []);
		$refs = IngresoEgresoAsientoComprobanteRefSupport::listaAlineada(
			$request->input('comprobante_refs'),
			is_array($cuentas) ? count($cuentas) : 0
		);
		if ($refs === []) {
			return [];
		}

		// Con una sola factura y un faltante exacto, las líneas sueltas se asignan solas.
		$evaluado = $this->evaluarAsientoFacturas($request);
		if ($evaluado !== null && $evaluado['error'] === null) {
			$refs = $evaluado['refs'];
		}

		$filas = $this->asiento_movimientoRepository->filasPorIndice();
		$out = [];
		foreach ($refs as $indice => $ref) {
			if ($ref === '' || ! isset($filas[$indice])) {
				continue;
			}
			$out[(int) $filas[$indice]] = $ref;
		}

		return $out;
	}

	/**
	 * Solo I/E de egreso con facturas de compras que vienen de la grilla del asiento.
	 * null = no corresponde controlar (liquidación de tarjeta, OPV, solicitud de pago,
	 * ingresos, o un cliente que no manda la columna Factura).
	 *
	 * @param  \Illuminate\Http\Request  $request
	 * @return array{refs: array<int, string>, error: ?string}|null
	 */
	private function evaluarAsientoFacturas($request): ?array
	{
		if (! $request->has('comprobante_refs')) {
			return null;
		}
		if (IngresoEgresoSolicitudpagoSupport::solicitudpagoIdDesdeData($request->all()) > 0) {
			return null;
		}

		$comprobantes = $this->decodificarComprobantesIvaJson($request->input('comprobantes_ivacompra_json'));
		if ($comprobantes === []) {
			return null;
		}

		$tipo = $this->tipotransaccion_cajaRepository->find((int) $request->input('tipotransaccion_caja_id', 0));
		if (IngresoEgresoCajaMontoSignoSupport::signoPersistencia($tipo) >= 0) {
			return null;
		}

		$cuentas = $this->listaRequest($request, 'cuentacontable_ids');
		$refs = IngresoEgresoAsientoComprobanteRefSupport::listaAlineada(
			$request->input('comprobante_refs'),
			count($cuentas)
		);
		if ($refs === []) {
			return null;
		}

		$debes = $this->listaRequest($request, 'debeasientos');
		$monedas = $this->listaRequest($request, 'monedaasiento_ids');
		$cotizaciones = $this->listaRequest($request, 'cotizacionasientos');
		$codigos = $this->listaRequest($request, 'codigoasientos');

		$filas = [];
		foreach ($cuentas as $i => $cuentaId) {
			$filas[] = [
				'indice' => (int) $i,
				'ref' => (string) ($refs[$i] ?? ''),
				'debe' => NumeroDecimalLocalSupport::aFloat($debes[$i] ?? 0),
				'moneda_id' => (int) ($monedas[$i] ?? 1),
				'cotizacion' => NumeroDecimalLocalSupport::aFloat($cotizaciones[$i] ?? 1, 1.0),
				'codigo' => (string) ($codigos[$i] ?? ''),
			];
		}

		$monedaIds = $this->listaRequest($request, 'moneda_ids');

		return IngresoEgresoAsientoFacturasSupport::evaluar($comprobantes, $filas, (int) ($monedaIds[0] ?? 1));
	}

	/** Cada factura tiene que cerrar contra las líneas del asiento atadas a ella. */
	private function assertAsientoCubreFacturas($request): void
	{
		$evaluado = $this->evaluarAsientoFacturas($request);
		if ($evaluado !== null && $evaluado['error'] !== null) {
			throw new InvalidArgumentException($evaluado['error']);
		}
	}

	/**
	 * @param  \Illuminate\Http\Request  $request
	 * @return list<array{cuentacaja_id: int, monto: float}>
	 */
	private function lineasCajaParaGastoBanco($request): array
	{
		$ids = $request->input('cuentacaja_ids', []);
		$montos = $request->input('montos', []);
		if (! is_array($ids)) {
			return [];
		}

		$lineas = [];
		foreach (array_values($ids) as $indice => $id) {
			$lineas[] = [
				'cuentacaja_id' => (int) $id,
				'monto' => (float) (is_array($montos) ? ($montos[$indice] ?? 0) : 0),
			];
		}

		return $lineas;
	}

	/**
	 * Leyenda que va al mayor: detalle del encabezado, si no los de las cuentas de caja,
	 * y si tampoco hay, tipo de operación y banco o cuenta.
	 *
	 * @param  array<string, mixed>  $data
	 */
	private function completarDetalleOperacion(array $data): array
	{
		$ids = [];
		foreach ((array) ($data['cuentacaja_ids'] ?? []) as $id) {
			$id = (int) $id;
			if ($id > 0) {
				$ids[$id] = $id;
			}
		}
		$observaciones = [];
		foreach ((array) ($data['observaciones'] ?? []) as $observacion) {
			$observaciones[] = (string) $observacion;
		}
		$tipo = null;
		$tipoId = (int) ($data['tipotransaccion_caja_id'] ?? 0);
		if ($tipoId > 0) {
			$tipo = $this->tipotransaccion_cajaRepository->find($tipoId);
		}
		$descripcion = $this->descripcionOperacion($data, $observaciones, $ids, $tipo);
		$data['descripcion_asiento'] = $descripcion;
		if (IngresoEgresoAsientoDescripcionSupport::esGenerica((string) ($data['detalle'] ?? ''))) {
			$data['detalle'] = $descripcion;
		}

		return $data;
	}

	/**
	 * @param  list<array<string, mixed>>  $asiento
	 * @param  array<string, mixed>  $data
	 * @param  mixed  $datosCaja
	 * @return list<array<string, mixed>>
	 */
	private function aplicarDescripcionEnAsientoGenerado(array $asiento, array $data, $datosCaja, $tipotransaccion): array
	{
		$observaciones = [];
		$ids = [];
		$filas = is_array($datosCaja) ? $datosCaja : [];
		foreach ($filas as $movimiento) {
			$observaciones[] = (string) ($movimiento->observaciones ?? '');
			$id = (int) ($movimiento->cuentacaja_ids ?? 0);
			if ($id > 0) {
				$ids[$id] = $id;
			}
		}
		$descripcion = $this->descripcionOperacion($data, $observaciones, $ids, $tipotransaccion);
		foreach ($asiento as $i => $linea) {
			if (IngresoEgresoAsientoDescripcionSupport::esGenerica((string) ($linea['observacion'] ?? ''))) {
				$asiento[$i]['observacion'] = $descripcion;
			}
		}

		return $asiento;
	}

	/**
	 * @param  array<string, mixed>  $data
	 * @param  list<string>  $observaciones
	 * @param  array<int, int>  $idsCuentacaja
	 */
	private function descripcionOperacion(array $data, array $observaciones, array $idsCuentacaja, $tipo): string
	{
		$bancos = [];
		$cuentas = [];
		if ($idsCuentacaja !== []) {
			$filas = Cuentacaja::query()->with('bancos')->whereIn('id', array_values($idsCuentacaja))->get();
			foreach ($filas as $cuenta) {
				$cuentas[] = (string) ($cuenta->nombre ?? '');
				$banco = trim((string) ($cuenta->bancos?->nombre ?? ''));
				if ($banco !== '') {
					$bancos[] = $banco;
				}
			}
		}

		return IngresoEgresoAsientoDescripcionSupport::resolver(
			(string) ($data['detalle'] ?? ''),
			$observaciones,
			trim((string) ($tipo->nombre ?? '')),
			$bancos,
			$cuentas
		);
	}

	/** @return list<array<string, mixed>> */
	private function decodificarComprobantesIvaJson(mixed $json): array
	{
		if (is_array($json)) {
			return $json;
		}

		if (! is_string($json) || trim($json) === '') {
			return [];
		}

		$decoded = json_decode($json, true);

		return is_array($decoded) ? $decoded : [];
	}

	/** @return list<mixed> */
	private function listaRequest($request, string $clave): array
	{
		$valor = $request->input($clave, []);

		return is_array($valor) ? array_values($valor) : [];
	}

	private function validarComprobantesIvaContraCaja($request): void
	{
		$contextoOpv = [
			'tipotransaccion_caja_id' => (int) $request->input('tipotransaccion_caja_id', 0),
			'tipo_abreviatura' => (string) $request->input('tipo_abreviatura', ''),
			'tipo_operacion' => (string) $request->input('tipo_operacion', ''),
			'comprobantes_ivacompra_json' => $request->input('comprobantes_ivacompra_json'),
		];
		IngresoEgresoOperacionVariaSupport::assertSinComprobantesIva($contextoOpv);

		$comprobantes = $this->decodificarComprobantesIvaJson($request->input('comprobantes_ivacompra_json'));
		if ($comprobantes === []) {
			return;
		}

		$lineasCaja = [];
		$montos = $request->input('montos', []);
		$monedaIds = $request->input('moneda_ids', []);
		$cotizaciones = $request->input('cotizaciones', []);

		if (is_array($montos)) {
			for ($i = 0; $i < count($montos); $i++) {
				$lineasCaja[] = [
					'montos' => $montos[$i] ?? 0,
					'moneda_ids' => $monedaIds[$i] ?? 1,
					'cotizaciones' => $cotizaciones[$i] ?? 1,
				];
			}
		}

		$comprobantes = IngresoEgresoCotizacionMonedaSupport::alinearComprobantesConCaja($comprobantes, $lineasCaja);

		$monedaRef = (int) ($monedaIds[0] ?? 1);
		$this->comprobanteIvaService->validarTotalesContraCaja(
			$comprobantes,
			$lineasCaja,
			$monedaRef,
			(int) $request->input('conceptogasto_id', 0),
			$this->listaRequest($request, 'debeasientos'),
			$this->listaRequest($request, 'haberasientos'),
			$this->listaRequest($request, 'monedaasiento_ids'),
			$this->listaRequest($request, 'cotizacionasientos'),
			$contextoOpv,
			(string) $request->input('fecha', ''),
		);
	}

	/**
	 * Referencia de comprobante en ctamov (tipo/letra/sucursal/nro) + leyenda por línea.
	 * Misma clave que pago/tesmov Anita (a-movim.c MultiEmpresa).
	 *
	 * @param  array<string, mixed>  $data
	 * @param  \App\Models\Caja\Caja_Movimiento|null  $movimiento
	 * @return array<string, mixed>
	 */
	private function aplicarReferenciaComprobanteAsiento(array $data, $movimiento = null): array
	{
		$tipoId = (int) ($data['tipotransaccion_caja_id'] ?? ($movimiento->tipotransaccion_caja_id ?? 0));
		$tipo = '';
		if ($tipoId > 0) {
			$tt = $this->tipotransaccion_cajaRepository->find($tipoId);
			$tipo = strtoupper(substr(trim((string) ($tt->abreviatura ?? '')), 0, 3));
		}
		if ($tipo === '' && $movimiento) {
			$movimiento->loadMissing('tipotransaccioncajas');
			if ($movimiento->tipotransaccioncajas) {
				$tipo = strtoupper(substr(trim((string) $movimiento->tipotransaccioncajas->abreviatura), 0, 3));
			}
		}
		if ($tipo === '') {
			$tipo = 'OPP';
		}

		$spId = IngresoEgresoSolicitudpagoSupport::solicitudpagoIdDesdeData($data);
		if ($spId <= 0 && $movimiento) {
			$spId = (int) ($movimiento->solicitudpago_id ?? 0);
		}
		if ($spId > 0) {
			$sp = $movimiento
				? ($movimiento->solicitudpagos ?? Solicitudpago::query()->find($spId))
				: Solicitudpago::query()->find($spId);
			$tipo = IngresoEgresoSolicitudpagoSupport::abreviaturaTipoPago($sp);
		}

		$nro = (int) ($data['numerotransaccion'] ?? ($movimiento->numerotransaccion ?? 0));

		$empresaId = (int) ($data['empresa_id'] ?? ($movimiento->empresa_id ?? 0));
		$empresaAnita = SicoreEmpresaAnitaSupport::codigoEmpresaAnita($empresaId);
		if ($empresaAnita <= 0) {
			$empresaAnita = $empresaId;
		}

		$sucursalCfg = config('caja.ingresoegreso_anita_tesmov_sucursal');
		$sucursal = $sucursalCfg === null || $sucursalCfg === ''
			? $empresaAnita
			: (int) $sucursalCfg;

		$letra = (string) config('caja.ingresoegreso_anita_tesmov_letra', ' ');
		if ($letra === '') {
			$letra = ' ';
		}

		$data['tipo'] = $tipo;
		$data['letra'] = $letra;
		$data['sucursal'] = $sucursal;
		$data['nro'] = $nro;
		$data['solicitudpago_id'] = $spId > 0 ? $spId : null;

		$detalle = (string) ($data['detalle'] ?? ($movimiento->detalle ?? ''));
		if ($spId > 0) {
			$spModelo = $movimiento
				? ($movimiento->solicitudpagos ?? Solicitudpago::query()->find($spId))
				: Solicitudpago::query()->find($spId);
			if ($spModelo && IngresoEgresoSolicitudpagoSupport::esDescripcionGenericaPagoSp($detalle)) {
				$detalleAnita = IngresoEgresoSolicitudpagoSupport::descripcionMovimientoDesdeSp($spModelo);
				if ($detalleAnita !== '') {
					$detalle = $detalleAnita;
					$data['detalle'] = $detalleAnita;
				}
			}
		}
		if (! isset($data['observaciones']) || ! is_array($data['observaciones'])) {
			$data['observaciones'] = [];
		}
		$descripcionLineas = trim($detalle);
		if (IngresoEgresoAsientoDescripcionSupport::esGenerica($descripcionLineas)) {
			$alternativa = trim((string) ($data['descripcion_asiento'] ?? ''));
			if (! IngresoEgresoAsientoDescripcionSupport::esGenerica($alternativa)) {
				$descripcionLineas = $alternativa;
			}
		}
		$qLineas = is_array($data['cuentacontable_ids'] ?? null) ? count($data['cuentacontable_ids']) : count($data['observaciones']);
		for ($i = 0; $i < $qLineas; $i++) {
			$obs = $data['observaciones'][$i] ?? null;
			$texto = $obs === null ? '' : (string) $obs;
			if (IngresoEgresoAsientoDescripcionSupport::esGenerica($texto)
				|| ($spId > 0 && IngresoEgresoSolicitudpagoSupport::esDescripcionGenericaPagoSp($texto))
			) {
				$data['observaciones'][$i] = $descripcionLineas;
			}
		}

		return $data;
	}

	/**
	 * Respuesta AJAX post-alta: PDF de OP si hay SP vinculada; redirect al index SP si origen=solicitudpago.
	 *
	 * @return array{mensaje: string, caja_movimiento_id?: int, url_comprobante_pdf?: string, redirect_url: string}
	 */
	private function respuestaExitoGrabacion($caja_movimiento, $request): array
	{
		$respuesta = ['mensaje' => 'ok'];

		$origenUi = (string) ($request->input('origen') ?? '');
		if ($origenUi === 'solicitudpago') {
			$respuesta['redirect_url'] = route('consultar_solicitudpago');
		} elseif ($origenUi === 'movimientocaja') {
			$respuesta['redirect_url'] = url('caja/movimientocaja');
		} else {
			$respuesta['redirect_url'] = route('ingresoegreso');
		}

		if ($caja_movimiento && isset($caja_movimiento->id)) {
			$id = (int) $caja_movimiento->id;
			$respuesta['caja_movimiento_id'] = $id;
			$spId = (int) ($caja_movimiento->solicitudpago_id ?? $request->input('solicitudpago_id') ?? 0);
			if ($spId > 0) {
				$respuesta['url_comprobante_pdf'] = route('imprimir_ingresoegreso', $id);
			}
		}

		return $respuesta;
	}

	/**
	 * Stub: si arbol_umbral_monto > 0 y el monto del IE lo alcanza, solo registra warning.
	 * No dispara árbol de aprobación IE (default off).
	 *
	 * @param  array<string, mixed>  $data
	 */
	private function avisarUmbralArbolIeSiCorresponde(array $data): void
	{
		$umbral = (float) config('caja.arbol_umbral_monto', 0);
		if ($umbral <= 0) {
			return;
		}

		$monto = 0.0;
		foreach ((array) ($data['montos'] ?? []) as $m) {
			$monto += abs(NumeroDecimalLocalSupport::aFloat($m));
		}
		if ($monto <= 0) {
			$monto = abs(NumeroDecimalLocalSupport::aFloat($data['monto'] ?? 0));
		}
		if ($monto < $umbral) {
			return;
		}

		Log::warning('IE supera umbral de árbol (stub; árbol IE no implementado)', [
			'umbral' => $umbral,
			'monto' => $monto,
			'empresa_id' => $data['empresa_id'] ?? null,
		]);
	}

	/**
	 * Formato AR del formulario (1.234.567,89) → float antes de validar/grabar ERP y Anita.
	 *
	 * @param  \Illuminate\Http\Request  $request
	 * @param  array<string, mixed>  $data
	 */
	/**
	 * Tras preparar IMC, el request debe llevar la línea Multicheque forzada.
	 *
	 * @param  array<string, mixed>  $data
	 */
	private function mergeCajaTrasPrepararMulticheque($request, array &$data): void
	{
		if (! IngresoEgresoMultichequeSupport::esMultichequeDesdeData($data)) {
			if (array_key_exists('montos', $data)) {
				$request->merge(['montos' => $data['montos']]);
			}

			return;
		}

		$request->merge([
			'cuentacaja_ids' => $data['cuentacaja_ids'] ?? [],
			'montos' => $data['montos'] ?? [],
			'moneda_ids' => $data['moneda_ids'] ?? [],
			'cotizaciones' => $data['cotizaciones'] ?? [],
			'observaciones' => $data['observaciones'] ?? [],
		]);
	}

	private function normalizarImportesEnDataYRequest($request, array &$data): void
	{
		$merge = [];
		foreach (['montos', 'debeasientos', 'haberasientos', 'debes', 'haberes'] as $campo) {
			if (! isset($data[$campo]) || ! is_array($data[$campo])) {
				continue;
			}
			$data[$campo] = NumeroDecimalLocalSupport::listaAFloat($data[$campo]);
			$merge[$campo] = $data[$campo];
		}
		foreach ([
			'cotizaciones',
			'cotizacionasientos',
			'cotizacioncheque_recibidos',
			'cotizacioncheque_emitidos',
			'cotizacioncheque_reemplazo',
		] as $campo) {
			if (! isset($data[$campo]) || ! is_array($data[$campo])) {
				continue;
			}
			$data[$campo] = NumeroDecimalLocalSupport::listaAFloat($data[$campo], 1.0);
			$merge[$campo] = $data[$campo];
		}
		// Una sola cotización por moneda (caja manda): evita desbalance en pesos si una
		// línea del asiento quedó con la tasa del día.
		$data = IngresoEgresoCotizacionMonedaSupport::alinearCotizacionesConOperacion($data);
		foreach ([
			'cotizaciones',
			'cotizacionasientos',
			'cotizacioncheque_recibidos',
			'cotizacioncheque_emitidos',
			'cotizacioncheque_reemplazo',
		] as $campo) {
			if (array_key_exists($campo, $data) && is_array($data[$campo])) {
				$merge[$campo] = $data[$campo];
			}
		}
		if ($merge !== []) {
			$request->merge($merge);
		}
	}

	/**
	 * @param  \Illuminate\Http\Request  $request
	 * @return array<string, mixed>
	 */
	private function aplicarPagoSolicitudEnRequest($request): array
	{
		$data = $request->all();
		IngresoEgresoSolicitudpagoSupport::aplicarPagoDesdeSolicitud($data);
		$merge = [];
		foreach (['tipotransaccion_caja_id', 'proveedor_id', 'solicitudpago_id'] as $campo) {
			if (array_key_exists($campo, $data)) {
				$merge[$campo] = $data[$campo];
			}
		}
		if ($merge !== []) {
			$request->merge($merge);
			foreach ($merge as $campo => $valor) {
				$data[$campo] = $valor;
			}
		}

		return $data;
	}


	/**
	 * Normaliza CBU elegido (proveedor_formapago) en el request/data del IE.
	 *
	 * @param  \Illuminate\Http\Request  $request
	 * @param  array<string, mixed>  $data
	 */
	private function aplicarCbuPagoEnRequest($request, array &$data): void
	{
		$proveedorId = (int) ($data['proveedor_id'] ?? $request->input('proveedor_id') ?? 0);
		if ($proveedorId <= 0) {
			$data['proveedor_formapago_id'] = null;
			$data['cbu_pago'] = null;
			$request->merge([
				'proveedor_formapago_id' => null,
				'cbu_pago' => null,
			]);

			return;
		}

		$elegido = ProveedorCbuPagoSupport::resolverDesdeRequest(
			$proveedorId,
			$data['proveedor_formapago_id'] ?? $request->input('proveedor_formapago_id'),
			$data['cbu_pago'] ?? $request->input('cbu_pago')
		);

		$fpId = $elegido['proveedor_formapago_id'] ?? null;
		$cbu = $elegido['cbu_pago'] ?? null;
		$data['proveedor_formapago_id'] = $fpId;
		$data['cbu_pago'] = $cbu;
		$request->merge([
			'proveedor_formapago_id' => $fpId,
			'cbu_pago' => $cbu,
		]);
	}

}
