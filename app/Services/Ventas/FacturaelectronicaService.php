<?php
namespace App\Services\Ventas;

use Symfony\Component\Process\Process;
use Symfony\Component\Process\Exception\ProcessFailedException;
use App\Models\Configuracion\Empresa;
use App\Services\Configuracion\ImpuestoService;
use App\Repositories\Configuracion\CondicionivaRepositoryInterface;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Carbon\Carbon;
use App\ApiAnita;
use App\Services\Arca\ArcaCaeaLocalService;
use App\Services\Arca\ArcaMtxcaFacturaElectronicaService;
use App\Services\Arca\ArcaWsfeCaeaService;
use App\Services\Arca\ArcaWsfeFacturaElectronicaService;
use App\Services\Arca\ArcaWsfexFacturaElectronicaService;
use App\Support\Ventas\ArcaFceNcMostradorSupport;
use App\Support\Ventas\ArcaReceptorDocumentoSupport;
use App\Support\Ventas\ArcaWsfeEmisionResiliencia;
use App\Support\Ventas\ArcaPuntoventaWebserviceSupport;
use App\Support\Ventas\ArcaMtxcaComprobanteTotalesSupport;
use App\Support\Configuracion\ParametroSistemaSupport;
use App\Support\Configuracion\PercepcionNoCategorizadoSupport;

class FacturaElectronicaService 
{
	protected $condicionivaRepository;

	protected ArcaWsfeFacturaElectronicaService $arcaWsfeFacturaElectronicaService;

	protected ArcaWsfeCaeaService $arcaWsfeCaeaService;

	protected ArcaMtxcaFacturaElectronicaService $arcaMtxcaFacturaElectronicaService;

	protected ArcaWsfexFacturaElectronicaService $arcaWsfexFacturaElectronicaService;

	protected ArcaCaeaLocalService $arcaCaeaLocalService;

	public function __construct(
		CondicionivaRepositoryInterface $condicionivarepository,
		ArcaWsfeFacturaElectronicaService $arcaWsfeFacturaElectronicaService,
		ArcaWsfeCaeaService $arcaWsfeCaeaService,
		ArcaMtxcaFacturaElectronicaService $arcaMtxcaFacturaElectronicaService,
		ArcaWsfexFacturaElectronicaService $arcaWsfexFacturaElectronicaService,
		ArcaCaeaLocalService $arcaCaeaLocalService,
	) {
    	$this->condicionivaRepository = $condicionivarepository;
		$this->arcaWsfeFacturaElectronicaService = $arcaWsfeFacturaElectronicaService;
		$this->arcaWsfeCaeaService = $arcaWsfeCaeaService;
		$this->arcaMtxcaFacturaElectronicaService = $arcaMtxcaFacturaElectronicaService;
		$this->arcaWsfexFacturaElectronicaService = $arcaWsfexFacturaElectronicaService;
		$this->arcaCaeaLocalService = $arcaCaeaLocalService;
    }

	/** Comprobantes nacionales wsfev1 vía SOAP (config arca_wsfe.transporte = soap). */
	private function debeUsarSoapWsfe(object $puntoventa): bool
	{
		return ArcaPuntoventaWebserviceSupport::esWsfe((string) ($puntoventa->webservice ?? ''))
			&& (string) config('arca_wsfe.transporte', 'afip_php') === 'soap';
	}

	/** Factura con detalle wsmtxca vía SOAP (config arca_mtxca.transporte = soap). */
	private function debeUsarSoapMtxca(object $puntoventa): bool
	{
		return ArcaPuntoventaWebserviceSupport::esMtxca((string) ($puntoventa->webservice ?? ''))
			&& (string) config('arca_mtxca.transporte', 'afip_php') === 'soap';
	}

	/** Exportación wsfex_v1 vía SOAP (config arca_wsfex.transporte = soap). */
	private function debeUsarSoapWsfex(object $puntoventa): bool
	{
		return ArcaPuntoventaWebserviceSupport::esWsfex((string) ($puntoventa->webservice ?? ''))
			&& (string) config('arca_wsfex.transporte', 'afip_php') === 'soap';
	}

	public function traeUltimoNumeroComprobante($nroinscripcion, $tipotransaccion, $puntoventa, array $opciones = [])
	{
		if ($puntoventa->modofacturacion == 'A') // CAEA
		{
			try {
				$n = $this->ultimoComprobanteAutorizadoEnArca($puntoventa, (int) $tipotransaccion, $opciones);

				return $n > 0 ? (string) $n : -1;
			} catch (\Throwable $e) {
				if (ArcaWsfeEmisionResiliencia::esErrorTransporte($e->getMessage())) {
					throw $e;
				}

				return -1;
			}
		}
		else
		{
			if ($this->debeUsarSoapWsfe($puntoventa) || $this->debeUsarSoapMtxca($puntoventa) || $this->debeUsarSoapWsfex($puntoventa)) {
				$empresaId = (int) ($puntoventa->empresa_id ?? 0);
				if ($empresaId < 1) {
					return -1;
				}
				$webservice = (string) ($puntoventa->webservice ?? '');
				$soapTimeoutPos = ArcaWsfeEmisionResiliencia::soapTimeoutPosParaOpciones($opciones, $webservice);
				try {
					if ($this->debeUsarSoapMtxca($puntoventa)) {
						$n = $this->arcaMtxcaFacturaElectronicaService->consultarUltimoComprobanteAutorizado(
							$empresaId,
							(int) $puntoventa->codigo,
							(int) $tipotransaccion,
							$soapTimeoutPos,
						);
					} elseif ($this->debeUsarSoapWsfex($puntoventa)) {
						$n = $this->arcaWsfexFacturaElectronicaService->fexGetLastCmp(
							$empresaId,
							(int) $puntoventa->codigo,
							(int) $tipotransaccion,
							$soapTimeoutPos,
						);
					} else {
						$n = $this->arcaWsfeFacturaElectronicaService->feCompUltimoAutorizado(
							$empresaId,
							(int) $puntoventa->codigo,
							(int) $tipotransaccion,
							$soapTimeoutPos,
						);
					}

					// CbteNro 0: ese tipo/PV nunca tuvo comprobante. El llamador suma 1 y pide el CAE.
					if ($n === 0) {
						Log::info('arca.ultimo_numero.cero', [
							'empresa_id' => $empresaId,
							'pto_vta' => (int) $puntoventa->codigo,
							'cbte_tipo' => (int) $tipotransaccion,
							'webservice' => $webservice,
						]);

						return '0';
					}

					return $n > 0 ? (string) $n : -1;
				} catch (\Throwable $e) {
					$mensaje = $e->getMessage();
					if (ArcaWsfeEmisionResiliencia::esErrorTransporte($mensaje)) {
						if (empty($opciones['notificar_failover_transporte_en_capa_superior'])) {
							ArcaWsfeEmisionResiliencia::notificarFallaTransporteEmision(
								$mensaje,
								$webservice,
								['probe' => 'FECompUltimoAutorizado'],
							);
						}

						throw $e;
					}

					Log::warning('arca.ultimo_numero.rechazado', [
						'empresa_id' => $empresaId,
						'pto_vta' => (int) $puntoventa->codigo,
						'cbte_tipo' => (int) $tipotransaccion,
						'webservice' => $webservice,
						'msg' => $mensaje,
					]);

					// Propagar el motivo real (certificado, tipo AFIP, etc.) en lugar de -1 genérico.
					$detalle = trim((string) $mensaje);
					$error = 'No se pudo numerar el comprobante.';
					if ($detalle !== '' && stripos($error, $detalle) === false) {
						$error .= ' '.$detalle;
					}

					return [
						'error' => $error,
						'mensaje' => $detalle,
					];
				}
			}

			$req['solicitud']['servicio'] = $puntoventa->webservice;
			$req['solicitud']['funcion'] = 'SolicitarUltimoCompEnviado';
			$req['datos']['cuit']   = (double) str_replace("-","",$nroinscripcion);

			if ($puntoventa->webservice == 'wsfex_v1')
			{
				$req['solicitud']['funcion'] = 'SolicitarUltimoNroComp';
				$req['datos']['pvta'] = (int) $puntoventa->codigo;
				$req['datos']['tipo_cbt']   = (int) $tipotransaccion;	
			}
			else
			{
				$req['datos']['pventa'] = (int) $puntoventa->codigo;
				$req['datos']['tipo']   = (int) $tipotransaccion;
			}

			$base = "ultnrocomp-". Str::random(20);
			$nombreXml = $base.'.xml';
			$nombreXmlRespuesta = $base.'_RESP.xml';
			Storage::disk('public')->put($puntoventa->pathafip."/ent/$nombreXml", $this->GenerarXML ($req, null));

			$ret = $this->ejecutaAfip($puntoventa->pathafip, $nombreXml);

			//Storage::disk('public')->delete($puntoventa->pathafip."/ent/$nombreXml");
			$archivoXml = "storage/".$puntoventa->pathafip."/ent/$nombreXmlRespuesta";
			$ultimoNumero = -1;

			if (file_exists($archivoXml) && filesize($archivoXml) > 0) 
			{
				$resp = new \SimpleXMLElement($archivoXml, null, true);

				$mensaje = $resp->mensaje;
				if ($puntoventa->webservice == 'wsfex_v1')
				{
					$ultimoNumero = strval($resp->numero);
				}
				else
				{
					$tipo = $resp->detalle->tipo;
					$pventa = $resp->detalle->pventa;

					if ($tipo == $tipotransaccion && $pventa == $puntoventa->codigo)
						$ultimoNumero = strval($resp->detalle->numero);
				}
				
				Storage::disk('public')->delete($puntoventa->pathafip."/ent/$nombreXmlRespuesta");
			}
		}
		return $ultimoNumero;
	}

	/**
	 * Último comprobante registrado en ARCA/AFIP (FECompUltimoAutorizado / MTXCA).
	 * Usado en informe quincenal CAEA para detectar comprobantes ya informados.
	 *
	 * @throws \Throwable en error de transporte SOAP
	 */
	public function ultimoComprobanteAutorizadoEnArca(object $puntoventa, int $cbteTipo, array $opciones = []): int
	{
		if (! $this->debeUsarSoapWsfe($puntoventa) && ! $this->debeUsarSoapMtxca($puntoventa)) {
			throw new \InvalidArgumentException(
				'Punto de venta '.$puntoventa->codigo.' no usa WSFE/MTXCA SOAP; no se puede consultar último autorizado.',
			);
		}

		$empresaId = (int) ($puntoventa->empresa_id ?? 0);
		if ($empresaId < 1) {
			throw new \InvalidArgumentException('Punto de venta sin empresa asociada.');
		}

		$webservice = (string) ($puntoventa->webservice ?? '');
		$soapTimeoutPos = ArcaWsfeEmisionResiliencia::soapTimeoutPosParaOpciones($opciones, $webservice);

		if ($this->debeUsarSoapMtxca($puntoventa)) {
			return $this->arcaMtxcaFacturaElectronicaService->consultarUltimoComprobanteAutorizado(
				$empresaId,
				(int) $puntoventa->codigo,
				$cbteTipo,
				$soapTimeoutPos,
			);
		}

		return $this->arcaWsfeFacturaElectronicaService->feCompUltimoAutorizado(
			$empresaId,
			(int) $puntoventa->codigo,
			$cbteTipo,
			$soapTimeoutPos,
		);
	}

	public function solicitaCAE($nroinscripcion, $tipotransaccion, $puntoventa, $datos, array $opciones = [])
	{
		$webservice = (string) ($puntoventa->webservice ?? '');
		$soapTimeoutPos = ArcaWsfeEmisionResiliencia::soapTimeoutPosParaOpciones($opciones, $webservice);

		if (! ArcaPuntoventaWebserviceSupport::esWsfex($webservice) && isset($datos['tipodoc'])) {
			$errorDoc = ArcaReceptorDocumentoSupport::errorSiInvalido(
				(int) $datos['tipodoc'],
				$datos['numerodocumento'] ?? '',
				isset($datos['nombrecliente']) ? (string) $datos['nombrecliente'] : null,
			);
			if ($errorDoc !== null) {
				return ['Error' => $errorDoc];
			}
		}

		if ($this->debeUsarSoapMtxca($puntoventa)) {
			$empresaId = (int) ($puntoventa->empresa_id ?? 0);
			if ($empresaId < 1) {
				return ['Error' => 'Punto de venta sin empresa asociada; no se puede emitir con MTXCA SOAP.'];
			}
			try {
				if (($puntoventa->modofacturacion ?? '') === 'A') {
					$caea = $this->buscaCAEA($nroinscripcion, $datos['fechacomprobante'] ?? date('Y-m-d'));
					if (isset($caea['Error'])) {
						return $caea;
					}

					return [
						'cae' => $caea['cae'],
						'fechavencimientocae' => $caea['fechavencimientocae'],
					];
				}

				$out = $this->arcaMtxcaFacturaElectronicaService->solicitaCaeDomestico(
						$empresaId,
						$puntoventa,
						(int) $tipotransaccion,
						$datos,
						$soapTimeoutPos,
					);

				return [
					'cae' => $out['cae'],
					'fechavencimientocae' => $out['fechavencimientocae'],
				];
			} catch (\Throwable $e) {
				return ['Error' => $e->getMessage()];
			}
		}

		if ($this->debeUsarSoapWsfe($puntoventa)) {
			$empresaId = (int) ($puntoventa->empresa_id ?? 0);
			if ($empresaId < 1) {
				return ['Error' => 'Punto de venta sin empresa asociada; no se puede emitir con WSFE SOAP.'];
			}
			try {
				$out = $this->arcaWsfeFacturaElectronicaService->solicitaCaeDomestico(
					$empresaId,
					ArcaPuntoventaWebserviceSupport::puntoventaParaSoap($puntoventa),
					(int) $tipotransaccion,
					$datos,
					$soapTimeoutPos,
				);

				return [
					'cae' => $out['cae'],
					'fechavencimientocae' => $out['fechavencimientocae'],
				];
			} catch (\Throwable $e) {
				return ['Error' => $e->getMessage()];
			}
		}

		if ($this->debeUsarSoapWsfex($puntoventa)) {
			$empresaId = (int) ($puntoventa->empresa_id ?? 0);
			if ($empresaId < 1) {
				return ['Error' => 'Punto de venta sin empresa asociada; no se puede emitir con WSFEX SOAP.'];
			}
			try {
				$out = $this->arcaWsfexFacturaElectronicaService->solicitaCaeExportacion(
					$empresaId,
					ArcaPuntoventaWebserviceSupport::puntoventaParaSoap($puntoventa),
					(int) $tipotransaccion,
					$datos,
					$soapTimeoutPos,
				);

				return [
					'cae' => $out['cae'],
					'fechavencimientocae' => $out['fechavencimientocae'],
				];
			} catch (\Throwable $e) {
				return ['Error' => $e->getMessage()];
			}
		}

		// Si es exportacion tiene que pedir request
		if (ArcaPuntoventaWebserviceSupport::esWsfex((string) ($puntoventa->webservice ?? '')))
		{
			$nroId = -1;
			
			$req['solicitud']['servicio'] = $puntoventa->webservice;
			$req['solicitud']['funcion'] = 'SolicitarUltNroRequest';
			$req['datos']['cuit']   = (double) str_replace("-","",$nroinscripcion);

			$base = "solicitaID-". Str::random(20);
			$nombreXml = $base.'.xml';
			$nombreXmlRespuesta = $base.'_RESP.xml';
			Storage::disk('public')->put($puntoventa->pathafip."/ent/$nombreXml", $this->GenerarXML ($req, null));

			$ret = $this->ejecutaAfip($puntoventa->pathafip, $nombreXml);

			//Storage::disk('public')->delete($puntoventa->pathafip."/ent/$nombreXml");
			
			$resp = new \SimpleXMLElement("storage/".$puntoventa->pathafip."/ent/$nombreXmlRespuesta", null, true);
			
			if ($resp->estado == '0' && $resp->mensaje == 'OK')
			{
				$mensaje = $resp->mensaje;
				$nroId = strval($resp->numero)+1;
			}
			
			Storage::disk('public')->delete($puntoventa->pathafip."/ent/$nombreXmlRespuesta");
			$req = [];
		}
		else
		{
			// Lee condicion de iva del cliente
			$condicioniva = $this->condicionivaRepository->find($datos['condicioniva_id']);

			if ($condicioniva)
				$condicionIvaReceptor_id = $condicioniva->codigoexterno;
			else	
				$condicionIvaReceptor_id = 1; // Asume inscripto por default
		}

		$req['solicitud']['servicio'] = $puntoventa->webservice;
		$req['solicitud']['funcion'] = 'SolicitarCAE';
		
		if ($puntoventa->webservice == 'wsfex_v1')
		{
			$req['encabezado']['cuit']   = (double) str_replace("-","",$nroinscripcion);
			$req['encabezado']['id']   = (int) $nroId;
			$req['encabezado']['fecha_cbt'] = $datos['fechacomprobante'];
			$req['encabezado']['tipo_cbte']   = (int) $tipotransaccion;
			$req['encabezado']['punto_vta'] = (int) $puntoventa->codigo;
			$req['encabezado']['cbte_nro'] = $datos['numerocomprobante'];
			$req['encabezado']['tipo_expo']   = (int) 1; // Bienes

			if ($tipotransaccion == 19)
				$req['encabezado']['permiso_existente']   = 'N';
			else
				$req['encabezado']['permiso_existente']   = '';

			$req['encabezado']['dst_cmp'] = $datos['pais'];
			$req['encabezado']['cliente'] = str_replace("&"," ",$datos['nombrecliente']);
			$req['encabezado']['cuit_pais_cliente'] = str_replace("-","",$datos['nroinscripcion']);
			$req['encabezado']['domicilio_cliente'] = str_replace("&"," ",$datos['domicilio']);
			$req['encabezado']['id_impositivo'] = ' ';

			$req['encabezado']['moneda_id'] = $datos['moneda'];
			$req['encabezado']['moneda_ctz'] = $datos['cotizacion'];

			$req['encabezado']['obs_comerciales'] = ' ';
			$req['encabezado']['imp_total'] = Round($datos['total'],2);
			$req['encabezado']['obs'] = ' ';
			$req['encabezado']['forma_pago'] = $datos['formapagoexportacion'];
			$req['encabezado']['incoterms'] = $datos['incoterms'];
			if ($datos['incoterms'] == '')
				$req['encabezado']['incoterms_ds'] = '';
			else
				$req['encabezado']['incoterms_ds'] = ' ';

			if ($datos['moneda'] != 'PES')
				$req['encabezado']['CanMisMonExt'] = 'N';
				
			$req['encabezado']['idioma_cbte'] = '2';
			$req['encabezado']['permisos'] = ' ';
			$req['encabezado']['cmp_asoc'] = ' ';
 
			// Arma items
			$qItem = 0;
			for ($i = 0; $i < count($datos['items']); $i++)
			{
				$it = 'item_'.$qItem++;
				$req['detalle'][$it]['pro_codigo'] = $datos['items'][$i]['sku'];
				$req['detalle'][$it]['pro_ds'] = $datos['items'][$i]['descripcion'];
				$req['detalle'][$it]['pro_qty'] = $datos['items'][$i]['cantidad'];
				$req['detalle'][$it]['pro_umed'] = $datos['items'][$i]['codigounidadmedida'];
				$req['detalle'][$it]['pro_precio_uni'] = $datos['items'][$i]['precio'];
				$req['detalle'][$it]['pro_total_item'] = $datos['items'][$i]['precio'] * $datos['items'][$i]['cantidad'];
			}

			// Agrega impuestos como items
			$totalIngresosBrutos = 0;
			for ($j = 0; $j < count($datos['tributos']); $j++)
			{
				if ($datos['tributos'][$j]['importe'] != 0)
					$totalIngresosBrutos += $datos['tributos'][$j]['importe'];
			}

			if ($totalIngresosBrutos != 0)
			{
				$it = 'item_'.$qItem++;
				$req['detalle'][$it]['pro_codigo'] = ' ';
				$req['detalle'][$it]['pro_ds'] = 'Ingresos Brutos';
				$req['detalle'][$it]['pro_qty'] = 1;
				$req['detalle'][$it]['pro_umed'] = 7;
				$req['detalle'][$it]['pro_precio_uni'] = $totalIngresosBrutos;
				$req['detalle'][$it]['pro_total_item'] = $totalIngresosBrutos;
			}
		}
		else
		{
			$req['cabecera']['cuit']   = (double) str_replace("-","",$nroinscripcion);
			$req['cabecera']['pto_venta'] = (int) $puntoventa->codigo;
			$req['cabecera']['tipo_cbt']   = (int) $tipotransaccion;
		
			$req['detalle']['concepto'] = 1;

			$req['detalle']['doc_tipo'] = $datos['tipodoc'];
			$req['detalle']['doc_nro'] = str_replace("-","",$datos['numerodocumento']);
			$req['detalle']['cbt_desde'] = $datos['numerocomprobante'];
			$req['detalle']['cbt_hasta'] = $datos['numerocomprobante'];
			$req['detalle']['fecha_cbt'] = $datos['fechacomprobante'];
			$req['detalle']['importe_total'] = Round($datos['total'],2);
			$req['detalle']['importe_total_conc'] = Round($datos['nogravado'],2);
			$req['detalle']['importe_neto'] = Round($datos['gravado'],2);
			$req['detalle']['importe_op_ex'] = Round($datos['exento'],2);
			$req['detalle']['importe_iva'] = Round($datos['iva'],2);
			$req['detalle']['importe_trib'] = Round($datos['tributo'],2);
			$req['detalle']['fecha_serv_desde'] = '';
			$req['detalle']['fecha_serv_hasta'] = '';
			$req['detalle']['fecha_vto_pago'] = '';
			$req['detalle']['moneda_id'] = $datos['moneda'];
			$req['detalle']['moneda_cotizac'] = $datos['cotizacion'];

			if ($datos['fechacomprobante'] >= 20250406)
				$req['detalle']['cond_iva_receptor_id'] = $condicionIvaReceptor_id;

			if ($datos['fechaasignaciondesde'] > 0 && count($datos['comprobantesasociados']) == 0 &&
				ArcaFceNcMostradorSupport::admitePeriodoAsoc((int) $tipotransaccion))
			{
				$req['detalle']['fchdesde'] = $datos['fechaasignaciondesde'];
				$req['detalle']['fchhasta'] = $datos['fechaasignacionhasta'];
			}

			// Comprobantes asociados
			foreach($datos['comprobantesasociados'] as $asociado)
			{
				$req['detalle']['cbteasoc']['tipo'] = $asociado['tipo'];
				$req['detalle']['cbteasoc']['ptovta'] = $asociado['ptovta'];
				$req['detalle']['cbteasoc']['nro'] = $asociado['nro'];
			}

			// Tributos provinciales
			if (count($datos['tributos']) > 1)
			{
				for ($j = 0; $j < count($datos['tributos']); $j++)
				{
					if ($datos['tributos'][$j]['importe'] != 0)
					{
						$it = 'tributo_'.$j;
						$req['detalle']['tributos'][$it]['id'] = $datos['tributos'][$j]['id'];
						$req['detalle']['tributos'][$it]['base_imp'] = Round($datos['tributos'][$j]['base_imp'],2);
						$req['detalle']['tributos'][$it]['importe'] = Round($datos['tributos'][$j]['importe'],2);
						$req['detalle']['tributos'][$it]['alicuota'] = $datos['tributos'][$j]['alicuota'];
						$req['detalle']['tributos'][$it]['desc'] = $datos['tributos'][$j]['desc'];
					}
				}
			}
			else 
			{
				if (count($datos['tributos']) > 0)
				{
					$req['detalle']['tributos']['tributo']['id'] = $datos['tributos'][0]['id'];
					$req['detalle']['tributos']['tributo']['base_imp'] = Round($datos['tributos'][0]['base_imp'],2);
					$req['detalle']['tributos']['tributo']['importe'] = Round($datos['tributos'][0]['importe'],2);
					$req['detalle']['tributos']['tributo']['alicuota'] = $datos['tributos'][0]['alicuota'];
					$req['detalle']['tributos']['tributo']['desc'] = $datos['tributos'][0]['desc'];
				}
			}
		
			// Impuestos nacionales
			if (count($datos['impuestos']) > 1)
			{
				for ($j = 0; $j < count($datos['impuestos']); $j++)
				{
					if ($datos['impuestos'][$j]['importe'] != 0)
					{
						$it = 'aliciva'.$j;
						$req['detalle']['iva'][$it]['id'] = $datos['impuestos'][$j]['id'];
						$req['detalle']['iva'][$it]['base_imp'] = Round($datos['impuestos'][$j]['base_imp'],2);
						$req['detalle']['iva'][$it]['importe'] = Round($datos['impuestos'][$j]['importe'],2);
					}
				}
			}
			else
			{
				if ($datos['impuestos'][0]['importe'] != 0)
				{
					$req['detalle']['iva']['aliciva']['id'] = $datos['impuestos'][0]['id'];
					$req['detalle']['iva']['aliciva']['base_imp'] = Round($datos['impuestos'][0]['base_imp'],2);
					$req['detalle']['iva']['aliciva']['importe'] = Round($datos['impuestos'][0]['importe'],2);
				}
			}
		}

		$base = "solicitaCAE-". Str::random(20);
		$nombreXml = $base.'.xml';
		$nombreXmlRespuesta = $base.'_RESP.xml';

		// Reemplaza etiquetas numeros de id de repetidas
		$xml = preg_replace('/_(\d+)>/i', '>', $this->GenerarXML($req,null));
		Storage::disk('public')->put($puntoventa->pathafip."/ent/$nombreXml", $xml);

		$ret = $this->ejecutaAfip($puntoventa->pathafip, $nombreXml);

		//Storage::disk('public')->delete($puntoventa->pathafip."/ent/$nombreXml");
		
		$resp = new \SimpleXMLElement("storage/".$puntoventa->pathafip."/ent/$nombreXmlRespuesta", null, true);

		$fechaVto = 0;
		if ($puntoventa->webservice == 'wsfex_v1' ? $resp->estado == '0' || $resp->estado == '' : 
			$resp->cabecera->resultado == 'A')
		{
			$mensaje = $resp->mensaje;

			if ($puntoventa->webservice == 'wsfex_v1')
			{
				$cae = $resp->cae;
				$fechaVto = $resp->fvto;
				$tipo = $resp->tipo_cbte;
				$pventa = $resp->punto_vta;
				$numero = $resp->cbte_nro;
				$resultado = 'A';
			}
			else
			{
				$tipo = $resp->cabecera->cbte_tipo;
				$resultado = $resp->cabecera->resultado;
				$pventa = $resp->cabecera->pto_venta;
				$numero = $resp->detalle->cbt_desde;
			}
					
			$cae = ''; $fechaVto = '';
			if ($tipo == $tipotransaccion && $pventa == $puntoventa->codigo && $numero == $datos['numerocomprobante'])
			{
				if ($puntoventa->webservice == 'wsfex_v1')
				{
					$cae = $resp->cae;
					$fechaVto = $resp->fvto;
				}
				else
				{
					$cae = $resp->detalle->cae;
					$fechaVto = $resp->detalle->cae_fch_vto;
				}
			}
		}
		else // Verifica si el comprobante entro en AFIP
		{
			$ultimoNumero = Self::traeUltimoNumeroComprobante($nroinscripcion, $tipotransaccion, $puntoventa);

			if ($ultimoNumero + 1 == $datos['numerocomprobante'])
			{
				$resultado = Self::consultaCompEnviado($nroinscripcion, $tipotransaccion, $puntoventa,
														$datos['numerocomprobante']);

				if ($resultado != -1)
				{
					$cae = $resultado['cae'];
					$fechaVto = $resultado['fechavencimientocae'];
				}
			}
		}

		//Storage::disk('public')->delete($puntoventa->pathafip."/ent/$nombreXmlRespuesta");

		if ($resultado == 'A')
			return ['cae' => $cae, 'fechavencimientocae' => $fechaVto];
		else	
		{
			$retorno = $resp->detalle->observaciones->obs->msg;

			return ['Error' => $retorno];
		}
	}

	public function buscaCAEA($nroinscripcion, $fechafactura)
	{
		$local = $this->arcaCaeaLocalService->buscarCaeaParaFactura($nroinscripcion, $fechafactura);
		if ($local !== null) {
			return $local;
		}

		return ['Error' => 'No pudo asignar CAEA: no está en arca_caea para la quincena (verifique arca:solicitar-caea-quincenal)'];
	}

	/**
	 * Presentación quincenal: informa a ARCA un comprobante emitido bajo CAEA.
	 *
	 * @param  array<string, mixed>  $datos
	 * @param  array{caea: string, fechavencimientocae?: string}  $caeaVigente
	 * @return array{ok: bool, resultado?: string, observaciones?: string, error?: string}
	 */
	public function informarComprobanteCaea(
		$nroinscripcion,
		$tipotransaccion,
		$puntoventa,
		array $datos,
		array $caeaVigente,
	): array {
		$empresaId = (int) ($puntoventa->empresa_id ?? 0);
		if ($empresaId < 1) {
			return ['ok' => false, 'error' => 'Punto de venta sin empresa asociada.'];
		}

		$puntoventa = ArcaPuntoventaWebserviceSupport::puntoventaParaSoap($puntoventa);

		if ($this->debeUsarSoapMtxca($puntoventa)) {
			try {
				$out = $this->arcaMtxcaFacturaElectronicaService->informarComprobanteCaeaDomestico(
					$empresaId,
					$puntoventa,
					(int) $tipotransaccion,
					$datos,
					$caeaVigente,
				);

				return [
					'ok' => true,
					'resultado' => (string) ($out['resultado'] ?? 'A'),
					'observaciones' => (string) ($out['observaciones'] ?? ''),
				];
			} catch (\Throwable $e) {
				return ['ok' => false, 'error' => $e->getMessage()];
			}
		}

		if ($this->debeUsarSoapWsfe($puntoventa)) {
			try {
				$out = $this->arcaWsfeFacturaElectronicaService->feCaeaRegInformativoDomestico(
					$empresaId,
					$puntoventa,
					(int) $tipotransaccion,
					$datos,
					$caeaVigente,
				);

				return [
					'ok' => true,
					'resultado' => (string) ($out['resultado'] ?? 'A'),
					'observaciones' => (string) ($out['observaciones'] ?? ''),
				];
			} catch (\Throwable $e) {
				return ['ok' => false, 'error' => $e->getMessage()];
			}
		}

		return [
			'ok' => false,
			'error' => 'Transporte SOAP no activo para el webservice del punto de venta (ARCA_WSFE_TRANSPORTE / ARCA_MTXCA_TRANSPORTE).',
		];
	}

	public function consultaCompEnviado($nroinscripcion, $tipotransaccion, $puntoventa, $numero, array $opciones = [])
	{
		if ($this->debeUsarSoapWsfe($puntoventa) || $this->debeUsarSoapMtxca($puntoventa) || $this->debeUsarSoapWsfex($puntoventa)) {
			$empresaId = (int) ($puntoventa->empresa_id ?? 0);
			if ($empresaId < 1) {
				return -1;
			}
			$soapTimeoutPos = ArcaWsfeEmisionResiliencia::soapTimeoutPosParaOpciones(
				$opciones,
				(string) ($puntoventa->webservice ?? ''),
			);

			if ($this->debeUsarSoapMtxca($puntoventa)) {
				return $this->arcaMtxcaFacturaElectronicaService->consultaComprobanteEmitido(
					$empresaId,
					(int) $puntoventa->codigo,
					(int) $tipotransaccion,
					(int) $numero,
					$soapTimeoutPos,
				);
			}

			if ($this->debeUsarSoapWsfex($puntoventa)) {
				return $this->arcaWsfexFacturaElectronicaService->consultaComprobanteEmitido(
					$empresaId,
					(int) $puntoventa->codigo,
					(int) $tipotransaccion,
					(int) $numero,
					$soapTimeoutPos,
				);
			}

			return $this->arcaWsfeFacturaElectronicaService->consultaComprobanteEmitido(
				$empresaId,
				(int) $puntoventa->codigo,
				(int) $tipotransaccion,
				(int) $numero,
				$soapTimeoutPos,
			);
		}

		$req['solicitud']['servicio'] = $puntoventa->webservice;
		$req['solicitud']['funcion'] = 'ConsultaCompEnviado';
		$req['datos']['cuit']   = (double) str_replace("-","",$nroinscripcion);
        $req['datos']['pventa'] = (int) $puntoventa->codigo;
        $req['datos']['tipo']   = (int) $tipotransaccion;
		$req['datos']['nro']   = (int) $numero;

		$base = "ultnrocomp-". Str::random(20);
		$nombreXml = $base.'.xml';
		$nombreXmlRespuesta = $base.'_RESP.xml';
		Storage::disk('public')->put($puntoventa->pathafip."/ent/$nombreXml", $this->GenerarXML ($req, null));

		$ret = $this->ejecutaAfip($puntoventa->pathafip, $nombreXml);

		Storage::disk('public')->delete($puntoventa->pathafip."/ent/$nombreXml");

		$resp = new \SimpleXMLElement("storage/".$puntoventa->pathafip."/ent/$nombreXmlRespuesta", null, true);

		$mensaje = $resp->mensaje;
		$tipo = $resp->detalle->tipo;
		$pventa = $resp->detalle->pventa;
		$ultimoNumero = $resp->detalle->nro;
		$cae = $resp->detalle->cae;
		$fechavto = $resp->detalle->fevto;
		$resultado = $resp->detalle->resultado;

		Storage::disk('public')->delete($puntoventa->pathafip."/ent/$nombreXmlRespuesta");

		if ($resultado == 'A')
			return ['cae' => $cae, 'fechavencimientocae' => $fechaVto];
		else
			return -1;
	}

	/**
	 * @param  bool  $forzarNcNdFce  Mostrador: NC/ND sobre FCE → NCE/NDE (ARCA 212), sin mirar tope.
	 */
	public function armaTipoTransaccion($letra, $modofacturacion, &$tipotransaccion, $puntoventa, $totalcomprobante, bool $forzarNcNdFce = false)
	{
		// Normalizar a int AFIP (ej. "019" → 19) antes de remapear por letra/PV.
		$tipotransaccion = (int) preg_replace('/\D+/', '', (string) $tipotransaccion);

		if ($letra == 'B') {
			$tipotransaccion += 5;
		} elseif ($letra == 'E' || ArcaPuntoventaWebserviceSupport::esWsfex((string) ($puntoventa->webservice ?? ''))) {
			// Histórico: FAC 001 + letra E / PV wsfex → 19.
			// Interforming FAE/NCE/NDE ya traen 019/020/021: no sumar 18 de nuevo (quedaba 37/38/39).
			if (! in_array($tipotransaccion, [19, 20, 21], true)) {
				$tipotransaccion += 18;
			}
		} elseif ($letra == 'M') {
			$tipotransaccion += 50;
		}

		$tipo = (int) $tipotransaccion;
		if ($tipo >= 200) {
			return;
		}

		$esNcNd = in_array($tipo, [2, 3, 7, 8, 52, 53], true);
		if ($forzarNcNdFce && $esNcNd) {
			$tipotransaccion = $tipo + 200;

			return;
		}

		if (
			$modofacturacion == 'C'
			&& (float) $totalcomprobante >= ParametroSistemaSupport::limiteFce()
		) {
			$tipotransaccion = $tipo + 200;
		}
	}

	private function ejecutaAfip($pathafip, $nombrexml)
	{
		$path = Storage::path($nombrexml);

		$cmd = "cd storage/$pathafip; ./afip.php ".str_replace(".xml", "", $nombrexml)." 1>&2 2>err";
		//$array_cmd = explode(' ', $cmd);
		//$process = new Process($array_cmd);
		//$process->run();
		//if (!$process->isSuccessful()) {
		//	throw new ProcessFailedException($process);
		//}
		//echo $process->getOutput();
		system($cmd, $retorno);

		return($retorno);
	}
	
	private function GenerarXML ($data, $xml) {
        if ($xml == null) {
            $xml = simplexml_load_string ("<?xml version='1.0' encoding='utf-8'?><req />");
        }

        foreach($data as $key => $value) {
            if (is_numeric($key)) {
                $key = "unknownNode_". (string) $key;
			}
			
			if (is_array($value)) {
                $node = $xml->addChild($key);

                $this->GenerarXML ($value, $node);

            } else {
                $value = htmlentities($value);
                $xml->addChild($key,$value);
            }
		}
		
		return $xml->asXML();
    }

	// Prepara tabla de tributos
	public function armaTributo($conceptosTotales, &$tributos, &$totalTributo)
	{
		$totalTributo = 0;
		foreach ($conceptosTotales as $concepto)
		{
			// El concepto llega con la tasa ("Percepcion IVA 3%"): comparar por igualdad la dejaba
			// fuera de los tributos y el total del comprobante quedaba mayor que la suma declarada.
			if (str_starts_with((string) $concepto['concepto'], 'Percepcion IVA'))
			{
				$tributos[] = [
					'id' => 1,
					'base_imp' => $concepto['baseimponible'],
					'alicuota' => $concepto['tasa'],
					'desc' => $concepto['concepto'],
					'importe' => $concepto['importe']
				];
				$totalTributo += $concepto['importe'];
			}
			if (array_key_exists('jurisdiccion', $concepto) && $concepto['jurisdiccion'] != 0.)
			{
				$tributos[] = [
					'id' => 2,
					'base_imp' => $concepto['baseimponible'],
					'alicuota' => $concepto['tasa'],
					'desc' => $concepto['concepto'],
					'importe' => $concepto['importe']
				];
				$totalTributo += $concepto['importe'];
			}
			if ($concepto['concepto'] === 'Impuesto Interno' && (float) ($concepto['importe'] ?? 0) != 0.) {
				// ARCA WSFE: Id=4 = "Impuestos Internos".
				$tributos[] = [
					'id' => 4,
					'base_imp' => $concepto['baseimponible'] ?? 0,
					'alicuota' => $concepto['tasa'] ?? 0,
					'desc' => $concepto['concepto'],
					'importe' => $concepto['importe'],
				];
				$totalTributo += $concepto['importe'];
			}
			if (PercepcionNoCategorizadoSupport::esConcepto((string) $concepto['concepto'])
				&& (float) ($concepto['importe'] ?? 0) != 0.) {
				$tributos[] = [
					'id' => PercepcionNoCategorizadoSupport::CODIGO_TRIBUTO_ARCA,
					'base_imp' => $concepto['baseimponible'] ?? 0,
					'alicuota' => $concepto['tasa'] ?? 0,
					'desc' => $concepto['concepto'],
					'importe' => $concepto['importe'],
				];
				$totalTributo += $concepto['importe'];
			}
			// Bierzo: tasa de abasto por kilo. ARCA código 99 = Otros (ver AlinearFacturaAnitaArcaService).
			if (str_contains((string) $concepto['concepto'], 'Abasto') && (float) ($concepto['importe'] ?? 0) != 0.) {
				$tributos[] = [
					'id' => 99,
					'base_imp' => $concepto['baseimponible'] ?? 0,
					'alicuota' => $concepto['tasa'] ?? 0,
					'desc' => $concepto['concepto'],
					'importe' => $concepto['importe'],
				];
				$totalTributo += $concepto['importe'];
			}
		}
	}

	// Prepara tabla de impuestos
	public function armaImpuesto($conceptosTotales, &$impuestos)
	{
		foreach ($conceptosTotales as $concepto)
		{
			$pos = strpos($concepto['concepto'], 'Iva ');

			if ($pos >= 0 && $pos !== false)
			{
				$idAlicIva = ArcaMtxcaComprobanteTotalesSupport::resolverIdAlicIva(
					$concepto['codigoarca'] ?? null,
					$concepto['codigo'] ?? null,
					(float) ($concepto['tasa'] ?? 0),
				);
				$impuestos[] = [
					'id' => $idAlicIva,
					'codigo' => $concepto['codigo'] ?? null,
					'base_imp' => $concepto['baseimponible'] ?? 0,
					'alicuota' => $concepto['tasa'],
					'desc' => $concepto['concepto'],
					'importe' => $concepto['importe']
				];
			}
		}
	}
}