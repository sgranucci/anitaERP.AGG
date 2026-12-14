<?php

namespace App\Services\Compras;

use App\Models\Compras\Comprobante_Proveedor;
use App\Models\Compras\Concepto_Ivacompra;
use App\Models\Compras\Proveedor;
use App\Models\Compras\Tipotransaccion_Compra;
use App\Models\Configuracion\Empresa;
use App\Models\Configuracion\Impuesto;
use App\Services\Arca\WscdcConstatacionService;
use App\Services\Configuracion\IIBBService;
use App\Support\Arca\WscdcImporteMargenSupport;
use App\Support\Compras\ComprobanteProveedorConceptoIvaTipos;
use App\Support\Compras\ComprobanteProveedorConceptosIvaCoherenciaSupport;
use App\Support\Compras\ComprobanteProveedorFacturaARiIvaSupport;
use App\Support\Compras\ComprobanteProveedorIibbPadronFechaSupport;
use App\Support\Compras\ComprobanteProveedorTipoAutorizacion;
use App\Support\Compras\ComprobanteProveedorUnicidadSupport;
use App\Support\Compras\ConceptoIvacompraFormulaSupport;
use App\Support\Compras\ProveedorFacturasApocrifasSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalMapeosSupport;
use App\Support\Contable\MontoEsArSupport;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Validaciones premium al grabar factura de proveedor:
 * WSCDC (comprobantes recibidos), WSAPOC (apócrifas), gravados↔alícuotas IVA.
 * IIBB vs padrones: al grabar solo avisa (el cotejo de concepto vive en precarga/agente).
 *
 * @phpstan-type ResultadoCompliance array{
 *     ok: bool,
 *     avisos: list<string>,
 *     errores: list<string>,
 *     wscdc: array<string, mixed>|null,
 *     apoc: array<string, mixed>|null
 * }
 */
class ComprobanteProveedorComplianceValidacionService
{
    private const TOLERANCIA_IIBB_PP = 0.15;

    public function __construct(
        private WscdcConstatacionService $wscdcService,
        private ProveedorFacturasApocrifasSupport $apocrifasSupport,
        private IIBBService $iibbService,
    ) {}

    /**
     * @param  array<string, mixed>  $payload  Cabecera del comprobante
     * @param  list<array{concepto_ivacompra_id: int, monto: float}>  $lineasConcepto
     * @return ResultadoCompliance
     */
    public function validarAlGrabar(array $payload, array $lineasConcepto): array
    {
        $resultado = [
            'ok' => true,
            'avisos' => [],
            'errores' => [],
            'wscdc' => null,
            'apoc' => null,
        ];

        $this->validarApoc($payload, $resultado);
        $this->validarWscdc($payload, $resultado);
        $this->validarGravadosVsTasas($lineasConcepto, $resultado);
        $this->validarFacturaARiConIva($payload, $lineasConcepto, $resultado);
        $this->validarIibbPadrones($payload, $lineasConcepto, $resultado);

        $resultado['ok'] = $resultado['errores'] === [];

        return $resultado;
    }

    /**
     * Constatación en vivo (AJAX): una llamada al WS y cache firmada por fingerprint.
     * El grabado reutiliza ese resultado y no vuelve a pegarle a ARCA.
     *
     * @param  array<string, mixed>  $payload
     * @return array{
     *   aplica: bool,
     *   listo: bool,
     *   ok: bool,
     *   fingerprint: string,
     *   token: string|null,
     *   mensaje: string|null,
     *   errores: list<string>,
     *   avisos: list<string>,
     *   total_arca: float|null,
     *   wscdc: array<string, mixed>|null
     * }
     */
    public function constatarEnVivo(array $payload): array
    {
        $base = [
            'aplica' => false,
            'listo' => false,
            'ok' => true,
            'fingerprint' => '',
            'token' => null,
            'mensaje' => null,
            'errores' => [],
            'avisos' => [],
            'total_arca' => null,
            'wscdc' => null,
        ];

        if (! $this->wscdcHabilitadoParaComprobante()) {
            $base['mensaje'] = 'WSCDC deshabilitado.';

            return $base;
        }

        $tipoAut = strtoupper(trim((string) ($payload['tipo_autorizacion'] ?? '')));
        $cae = preg_replace('/\D/', '', (string) ($payload['numerocae'] ?? '')) ?? '';

        if ($cae === '') {
            $base['mensaje'] = 'Sin CAE: no aplica constatación.';

            return $base;
        }

        if ($tipoAut === ComprobanteProveedorTipoAutorizacion::CAEA) {
            $base['aplica'] = true;
            $base['listo'] = true;
            $base['avisos'][] = 'CAEA: la constatación WSCDC no aplica del mismo modo que CAE.';
            $base['mensaje'] = $base['avisos'][0];
            $base['fingerprint'] = $this->fingerprintWscdc($payload);

            return $base;
        }

        if (strlen($cae) !== 14) {
            $base['aplica'] = true;
            $base['ok'] = false;
            $base['errores'][] = 'El CAE debe tener 14 dígitos.';
            $base['mensaje'] = $base['errores'][0];
            $base['fingerprint'] = $this->fingerprintWscdc($payload);

            return $base;
        }

        $cmpReq = $this->armarCmpReqDesdePayload($payload, $cae);
        if ($cmpReq === null) {
            $base['aplica'] = true;
            $base['mensaje'] = 'Faltan datos para constatar (CUIT, tipo AFIP, fecha, sucursal o número).';
            $base['fingerprint'] = $this->fingerprintWscdc($payload);

            return $base;
        }

        $fingerprint = $this->fingerprintWscdc($payload);
        $base['aplica'] = true;
        $base['listo'] = true;
        $base['fingerprint'] = $fingerprint;

        try {
            $respuesta = $this->wscdcService->comprobanteConstatar($cmpReq);
        } catch (Throwable $e) {
            Log::warning('WSCDC async comprobante proveedor: fallo de constatación', [
                'error' => $e->getMessage(),
                'cmp_req' => $cmpReq,
            ]);
            $wscdc = [
                'ejecutada' => true,
                'ok' => false,
                'ws_caido' => true,
                'error' => $e->getMessage(),
                'errores' => [],
                'avisos' => ['No se pudo constatar en ARCA (WSCDC). Detalle: '.$e->getMessage()],
            ];
            $token = $this->guardarCacheAsync($fingerprint, $wscdc, true, [], $wscdc['avisos']);

            return array_merge($base, [
                'ok' => true, // WS caído: no bloquea, igual que al grabar
                'token' => $token,
                'avisos' => $wscdc['avisos'],
                'mensaje' => $wscdc['avisos'][0],
                'wscdc' => $wscdc,
            ]);
        }

        $resultadoWscdc = $this->interpretarRespuestaWscdc($payload, $respuesta, $cmpReq);
        $errores = array_map('strval', $resultadoWscdc['errores'] ?? []);
        $avisos = array_map('strval', $resultadoWscdc['avisos'] ?? []);
        $ok = ($resultadoWscdc['ok'] ?? false) === true;
        $token = $this->guardarCacheAsync($fingerprint, $resultadoWscdc, $ok, $errores, $avisos);
        $totalArca = isset($resultadoWscdc['cmp_resp']['imp_total'])
            ? (float) $resultadoWscdc['cmp_resp']['imp_total']
            : null;

        return array_merge($base, [
            'ok' => $ok,
            'token' => $token,
            'errores' => $errores,
            'avisos' => $avisos,
            'mensaje' => $ok
                ? ($avisos[0] ?? 'Constatación ARCA OK.')
                : implode(' ', $errores !== [] ? $errores : ['Constatación ARCA rechazada.']),
            'total_arca' => $totalArca,
            'wscdc' => $resultadoWscdc,
        ]);
    }

    /**
     * Candado al ingreso por API/agente: con CAE de 14 dígitos exige constatación ARCA OK
     * (receptor, total, etc.). Sin CAE no aplica. WS caído: no bloquea; devuelve avisos.
     *
     * @param  array<string, mixed>  $payload
     * @return list<string> avisos (p.ej. WS caído)
     *
     * @throws \RuntimeException si ARCA rechaza o faltan datos para constatar con CAE presente
     */
    public function assertWscdcAlIngresoApi(array $payload): array
    {
        if (! $this->wscdcHabilitadoParaComprobante()) {
            return [];
        }

        $cae = preg_replace('/\D/', '', (string) ($payload['numerocae'] ?? '')) ?? '';
        if ($cae === '') {
            return [];
        }

        $tipoAut = strtoupper(trim((string) ($payload['tipo_autorizacion'] ?? '')));
        if ($tipoAut === ComprobanteProveedorTipoAutorizacion::CAEA) {
            return ['CAEA: la constatación WSCDC al ingreso API no aplica del mismo modo que CAE.'];
        }

        if (strlen($cae) !== 14) {
            throw new \RuntimeException(
                'El CAE debe tener 14 dígitos para constatar el comprobante en ARCA (WSCDC) al ingresar por API.'
            );
        }

        $resultado = $this->constatarEnVivo($payload);
        $avisos = array_map('strval', $resultado['avisos'] ?? []);
        $errores = array_map('strval', $resultado['errores'] ?? []);
        $wsCaido = ! empty($resultado['wscdc']['ws_caido']);

        if ($wsCaido) {
            Log::warning('WSCDC ingreso API: WS caído, se permite precarga con aviso', [
                'avisos' => $avisos,
                'empresa_id' => $payload['empresa_id'] ?? null,
                'proveedor_id' => $payload['proveedor_id'] ?? null,
            ]);

            return $avisos !== []
                ? $avisos
                : ['No se pudo constatar en ARCA (WSCDC) al ingresar: servicio no disponible.'];
        }

        if (($resultado['aplica'] ?? false) && ! ($resultado['listo'] ?? false)) {
            throw new \RuntimeException(
                (string) ($resultado['mensaje']
                    ?? 'No se pudo constatar en ARCA (WSCDC): faltan datos fiscales (CUIT, tipo, fecha, sucursal o número).')
            );
        }

        if (($resultado['ok'] ?? false) !== true) {
            $detalle = implode(' ', $errores !== [] ? $errores : [
                (string) ($resultado['mensaje'] ?? 'Constatación ARCA (WSCDC) rechazada.'),
            ]);
            throw new \RuntimeException(
                'ARCA rechazó el comprobante al ingresar por API (WSCDC). '.$detalle
            );
        }

        return $avisos;
    }

    /** @param  array<string, mixed>  $payload */
    public function fingerprintWscdc(array $payload): string
    {
        $cae = preg_replace('/\D/', '', (string) ($payload['numerocae'] ?? '')) ?? '';
        $fecha = (string) ($payload['fechacomprobante'] ?? '');
        // type=date manda Y-m-d; si llega d/m/Y, strtotime US lo invierte (09/11 → sep).
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $fecha, $m)) {
            $fechaYmd = $m[1].'-'.$m[2].'-'.$m[3];
        } elseif (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $fecha, $m)) {
            $fechaYmd = sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
        } else {
            $ts = strtotime($fecha);
            $fechaYmd = $ts !== false ? date('Y-m-d', $ts) : (preg_replace('/\D/', '', $fecha) ?: '');
        }

        // Total puede venir float o es-AR ("266.200,00"); (float) de es-AR da 266.2.
        $total = MontoEsArSupport::parse($payload['total'] ?? 0);

        return hash('sha256', implode('|', [
            (int) ($payload['empresa_id'] ?? 0),
            (int) ($payload['proveedor_id'] ?? 0),
            (int) ($payload['tipotransaccion_compra_id'] ?? 0),
            strtoupper(substr(trim((string) ($payload['letra'] ?? '')), 0, 1)),
            (int) ($payload['sucursal'] ?? 0),
            (int) ($payload['numerocomprobante'] ?? 0),
            (string) $fechaYmd,
            number_format(round($total, 2), 2, '.', ''),
            $cae,
            strtoupper(trim((string) ($payload['tipo_autorizacion'] ?? ''))),
        ]));
    }

    /**
     * Revalidación WSCDC al armar/confirmar OP. Si no aplica (sin número de CAE / CAEA / deshabilitado), ok.
     * Un tipo CAE grabado sin número (factura de servicio) no se constata ni bloquea el pago.
     * Al pagar, WS caído también se considera no OK (no emitir a ciegas).
     *
     * @return array{
     *   aplica: bool,
     *   ok: bool,
     *   ws_caido: bool,
     *   errores: list<string>,
     *   avisos: list<string>,
     *   mensaje: string|null,
     *   wscdc: array<string, mixed>|null
     * }
     */
    public function validarWscdcDesdeComprobante(Comprobante_Proveedor $comprobante): array
    {
        $base = [
            'aplica' => false,
            'ok' => true,
            'ws_caido' => false,
            'errores' => [],
            'avisos' => [],
            'mensaje' => null,
            'wscdc' => null,
        ];

        if (! $this->wscdcHabilitadoParaComprobante()) {
            return $base;
        }

        $payload = $this->payloadDesdeComprobante($comprobante);
        $tipoAut = strtoupper(trim((string) ($payload['tipo_autorizacion'] ?? '')));
        $cae = preg_replace('/\D/', '', (string) ($payload['numerocae'] ?? '')) ?? '';

        if ($cae === '') {
            return $base;
        }

        if ($tipoAut === ComprobanteProveedorTipoAutorizacion::CAEA) {
            return array_merge($base, [
                'aplica' => false,
                'avisos' => ['CAEA: no se revalida WSCDC al pagar.'],
            ]);
        }

        $base['aplica'] = true;

        if (strlen($cae) !== 14) {
            $msg = 'El CAE debe tener 14 dígitos para constatar el comprobante recibido en ARCA (WSCDC) antes de pagar.';

            return array_merge($base, [
                'ok' => false,
                'errores' => [$msg],
                'mensaje' => $msg,
            ]);
        }

        $cmpReq = $this->armarCmpReqDesdePayload($payload, $cae);
        if ($cmpReq === null) {
            $msg = 'Faltan datos fiscales para constatar el comprobante en ARCA (WSCDC) antes de pagar.';

            return array_merge($base, [
                'ok' => false,
                'errores' => [$msg],
                'mensaje' => $msg,
            ]);
        }

        try {
            $respuesta = $this->wscdcService->comprobanteConstatar($cmpReq);
        } catch (Throwable $e) {
            Log::warning('WSCDC pago proveedor: fallo de constatación', [
                'comprobante_proveedor_id' => (int) $comprobante->id,
                'error' => $e->getMessage(),
                'cmp_req' => $cmpReq,
            ]);
            $msg = 'No se pudo constatar en ARCA (WSCDC) antes de pagar. Reintente. Detalle: '.$e->getMessage();

            return array_merge($base, [
                'ok' => false,
                'ws_caido' => true,
                'errores' => [$msg],
                'mensaje' => $msg,
                'wscdc' => ['ejecutada' => true, 'ok' => false, 'error' => $e->getMessage()],
            ]);
        }

        $resultadoWscdc = $this->interpretarRespuestaWscdc($payload, $respuesta, $cmpReq);
        $errores = array_values(array_map('strval', $resultadoWscdc['errores'] ?? []));
        $avisos = array_values(array_map('strval', $resultadoWscdc['avisos'] ?? []));
        $ok = ($resultadoWscdc['ok'] ?? false) === true && $errores === [];

        return [
            'aplica' => true,
            'ok' => $ok,
            'ws_caido' => false,
            'errores' => $errores,
            'avisos' => $avisos,
            'mensaje' => $ok ? null : implode(' ', $errores !== [] ? $errores : ['Constatación ARCA (WSCDC) rechazada.']),
            'wscdc' => $resultadoWscdc,
        ];
    }

    /** @return array<string, mixed> */
    private function payloadDesdeComprobante(Comprobante_Proveedor $comprobante): array
    {
        $fecha = $comprobante->fechacomprobante;
        $fechaStr = is_object($fecha) && method_exists($fecha, 'format')
            ? $fecha->format('Y-m-d')
            : (string) $fecha;

        return [
            'empresa_id' => (int) $comprobante->empresa_id,
            'proveedor_id' => (int) $comprobante->proveedor_id,
            'tipotransaccion_compra_id' => (int) $comprobante->tipotransaccion_compra_id,
            'letra' => (string) $comprobante->letra,
            'sucursal' => (int) $comprobante->sucursal,
            'numerocomprobante' => (int) $comprobante->numerocomprobante,
            'fechacomprobante' => $fechaStr,
            'total' => (float) ($comprobante->total ?? 0),
            'numerocae' => (string) ($comprobante->numerocae ?? ''),
            'tipo_autorizacion' => (string) ($comprobante->tipo_autorizacion ?? ''),
            'proveedor_documento_eventual' => $comprobante->proveedor_documento_eventual ?? null,
        ];
    }

    /** @param ResultadoCompliance $resultado */
    private function validarApoc(array $payload, array &$resultado): void
    {
        if (! $this->apocrifasSupport->habilitadoParaComprobante()) {
            return;
        }

        $proveedorId = (int) ($payload['proveedor_id'] ?? 0);
        if ($proveedorId <= 0) {
            return;
        }

        $proveedor = Proveedor::query()->find($proveedorId);
        if (! $proveedor) {
            $resultado['errores'][] = 'Proveedor inexistente para validación de facturas apócrifas.';

            return;
        }

        $eval = $this->apocrifasSupport->evaluarProveedor($proveedor, suspenderSiApocrifo: false);
        $resultado['apoc'] = $eval;

        if (! empty($eval['error_servicio'])) {
            $resultado['avisos'][] = (string) ($eval['mensaje'] ?? 'WSAPOC no disponible; se continúa sin bloqueo.');

            return;
        }

        if (! empty($eval['es_apocrifo'])) {
            $resultado['errores'][] = (string) ($eval['mensaje']
                ?? 'El proveedor figura en la base de facturas apócrifas de ARCA (WSAPOC).');
        }
    }

    /** @param ResultadoCompliance $resultado */
    private function validarWscdc(array $payload, array &$resultado): void
    {
        if (! $this->wscdcHabilitadoParaComprobante()) {
            return;
        }

        $tipoAut = strtoupper(trim((string) ($payload['tipo_autorizacion'] ?? '')));
        $cae = preg_replace('/\D/', '', (string) ($payload['numerocae'] ?? '')) ?? '';

        if ($cae === '') {
            return;
        }

        if ($tipoAut === ComprobanteProveedorTipoAutorizacion::CAEA) {
            $resultado['avisos'][] = 'CAEA informado: la constatación WSCDC de comprobantes recibidos no aplica del mismo modo que CAE; revise manualmente si corresponde.';

            return;
        }

        if (strlen($cae) !== 14) {
            $this->agregarHallazgoWscdc(
                $resultado,
                'El CAE debe tener 14 dígitos para constatar el comprobante recibido en ARCA (WSCDC).'
            );

            return;
        }

        $cmpReq = $this->armarCmpReqDesdePayload($payload, $cae);
        if ($cmpReq === null) {
            $this->agregarHallazgoWscdc(
                $resultado,
                'Faltan datos (CUIT emisor/receptor, tipo AFIP, fecha, punto de venta o número) para constatar el comprobante en ARCA (WSCDC).'
            );

            return;
        }

        // Preferir la constatación async de pantalla: no volver a llamar al WS al grabar.
        $fingerprint = $this->fingerprintWscdc($payload);
        $cache = $this->leerCacheAsync((string) ($payload['wscdc_async_token'] ?? ''));
        if (! is_array($cache) || ($cache['fingerprint'] ?? '') !== $fingerprint) {
            // Token perdido (carrera al redisparar) o contabilizado sin async: misma firma en Redis.
            $cache = $this->leerCachePorFingerprint($fingerprint);
        }
        if (is_array($cache) && ($cache['fingerprint'] ?? '') === $fingerprint) {
            $this->aplicarCacheWscdcAlResultado($cache, $resultado);

            return;
        }

        // Fallback: una sola llamada al WS (token vacío / fingerprint distinto / edición contabilizada).
        $vivo = $this->constatarEnVivo($payload);
        if (! empty($vivo['listo']) && is_array($vivo['wscdc'] ?? null)) {
            $this->aplicarCacheWscdcAlResultado([
                'fingerprint' => $fingerprint,
                'ok' => (bool) ($vivo['ok'] ?? false),
                'ws_caido' => ! empty($vivo['wscdc']['ws_caido']),
                'errores' => $vivo['errores'] ?? [],
                'avisos' => $vivo['avisos'] ?? [],
                'wscdc' => array_merge($vivo['wscdc'], [
                    'ejecutada' => true,
                    'desde_cache_async' => false,
                    'desde_fallback_grabar' => true,
                ]),
            ], $resultado);

            return;
        }

        $this->agregarHallazgoWscdc(
            $resultado,
            'Falta la constatación ARCA (WSCDC) en vivo para estos datos. Esperá el resultado en pantalla o revisá CAE, número, fecha o total.'
        );
        $resultado['wscdc'] = [
            'ejecutada' => false,
            'ok' => false,
            'desde_cache_async' => false,
            'motivo' => 'sin_cache_async',
        ];
    }

    /**
     * @param  array<string, mixed>  $cache
     * @param  ResultadoCompliance  $resultado
     */
    private function aplicarCacheWscdcAlResultado(array $cache, array &$resultado): void
    {
        $resultado['wscdc'] = array_merge($cache['wscdc'] ?? [], [
            'ejecutada' => true,
            'desde_cache_async' => ! empty($cache['wscdc']['desde_cache_async'])
                || empty($cache['wscdc']['desde_fallback_grabar']),
        ]);
        if (! empty($cache['ws_caido'])) {
            foreach ($cache['avisos'] ?? [] as $aviso) {
                $resultado['avisos'][] = (string) $aviso;
            }

            return;
        }
        foreach ($cache['errores'] ?? [] as $err) {
            $this->agregarHallazgoWscdc($resultado, (string) $err);
        }
        foreach ($cache['avisos'] ?? [] as $aviso) {
            $resultado['avisos'][] = (string) $aviso;
        }
    }

    /**
     * @param  array<string, mixed>  $wscdc
     * @param  list<string>  $errores
     * @param  list<string>  $avisos
     */
    private function guardarCacheAsync(
        string $fingerprint,
        array $wscdc,
        bool $ok,
        array $errores,
        array $avisos,
    ): string {
        $token = Str::random(40);
        $ttl = now()->addHours(2);
        $payload = [
            'fingerprint' => $fingerprint,
            'ok' => $ok,
            'ws_caido' => ! empty($wscdc['ws_caido']),
            'errores' => array_values($errores),
            'avisos' => array_values($avisos),
            'wscdc' => $wscdc,
            'user_id' => Auth::id(),
        ];
        Cache::put($this->cacheKeyAsync($token), $payload, $ttl);
        // Índice por firma: el POST puede perder el token (carrera JS / edición contabilizada).
        if ($fingerprint !== '') {
            Cache::put($this->cacheKeyFingerprint($fingerprint), $payload, $ttl);
        }

        return $token;
    }

    /** @return array<string, mixed>|null */
    private function leerCacheAsync(string $token): ?array
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }
        $data = Cache::get($this->cacheKeyAsync($token));

        return is_array($data) ? $data : null;
    }

    /** @return array<string, mixed>|null */
    private function leerCachePorFingerprint(string $fingerprint): ?array
    {
        $fingerprint = trim($fingerprint);
        if ($fingerprint === '') {
            return null;
        }
        $data = Cache::get($this->cacheKeyFingerprint($fingerprint));

        return is_array($data) ? $data : null;
    }

    private function cacheKeyAsync(string $token): string
    {
        return 'wscdc:cp:async:'.sha1($token);
    }

    private function cacheKeyFingerprint(string $fingerprint): string
    {
        return 'wscdc:cp:fp:'.sha1($fingerprint);
    }

    /**
     * WSCDC: por defecto solo avisa (permite grabar). Con bloquear_al_fallar=true endurece.
     *
     * @param  ResultadoCompliance  $resultado
     */
    private function agregarHallazgoWscdc(array &$resultado, string $mensaje): void
    {
        if ($this->wscdcBloqueaAlFallar()) {
            $resultado['errores'][] = $mensaje;

            return;
        }

        $resultado['avisos'][] = $mensaje;
    }

    /**
     * @param  list<array{concepto_ivacompra_id: int, monto: float}>  $lineas
     * @param  ResultadoCompliance  $resultado
     */
    /**
     * Factura A de RI: tiene que haber IVA tipoconcepto I (no percepción / no vacío).
     *
     * @param  array<string, mixed>  $payload
     * @param  list<array{concepto_ivacompra_id: int, monto: float}>  $lineas
     * @param  ResultadoCompliance  $resultado
     */
    private function validarFacturaARiConIva(array $payload, array $lineas, array &$resultado): void
    {
        $letra = strtoupper(substr(trim((string) ($payload['letra'] ?? '')), 0, 1));
        if ($letra !== 'A') {
            return;
        }

        $proveedorId = (int) ($payload['proveedor_id'] ?? 0);
        $condicioniva = null;
        if ($proveedorId > 0) {
            $proveedor = Proveedor::query()->with('condicionivas')->find($proveedorId);
            $condicioniva = $proveedor?->condicionivas;
        }

        $mensaje = ComprobanteProveedorFacturaARiIvaSupport::mensajeSiFaltaIva($letra, $condicioniva, $lineas);
        if ($mensaje !== null) {
            $resultado['errores'][] = $mensaje;
        }
    }

    private function validarGravadosVsTasas(array $lineas, array &$resultado): void
    {
        if ($lineas === []) {
            return;
        }

        try {
            ComprobanteProveedorConceptosIvaCoherenciaSupport::normalizarYValidar($lineas);
        } catch (Throwable $e) {
            $resultado['errores'][] = $e->getMessage();

            return;
        }

        $conceptos = Concepto_Ivacompra::query()
            ->with('impuestos')
            ->whereIn('id', collect($lineas)->pluck('concepto_ivacompra_id')->unique()->all())
            ->get()
            ->keyBy('id');

        ConceptoIvacompraFormulaSupport::inferirTiposYTasasEnColeccion($conceptos);

        $tasasSistema = Impuesto::query()
            ->where('valor', '>', 0)
            ->pluck('valor')
            ->map(static fn ($v): float => round((float) $v, 3))
            ->unique()
            ->values()
            ->all();

        $ivasPorTasa = [];
        $netosPorTasa = [];
        $netoSinTasa = 0.0;

        foreach ($lineas as $linea) {
            $concepto = $conceptos->get((int) $linea['concepto_ivacompra_id']);
            if (! $concepto) {
                continue;
            }
            $tipo = strtoupper((string) ($concepto->tipoconcepto ?? ''));
            $monto = abs((float) ($linea['monto'] ?? 0));
            if ($monto < 0.0001) {
                continue;
            }

            $tasa = ConceptoIvacompraFormulaSupport::tasaEfectiva($concepto);
            $clave = $this->tasaKeyCompliance($tasa);

            if (ComprobanteProveedorConceptoIvaTipos::esNeto($tipo) && $tipo !== 'E') {
                if ($tasa > 0) {
                    $netosPorTasa[$clave] = round(($netosPorTasa[$clave] ?? 0) + $monto, 2);
                } else {
                    $netoSinTasa = round($netoSinTasa + $monto, 2);
                }
            }

            if ($tipo === 'I') {
                if (! isset($ivasPorTasa[$clave])) {
                    $ivasPorTasa[$clave] = [
                        'monto' => 0.0,
                        'tasa' => $tasa,
                        'nombres' => [],
                    ];
                }
                $ivasPorTasa[$clave]['monto'] = round($ivasPorTasa[$clave]['monto'] + $monto, 2);
                $ivasPorTasa[$clave]['nombres'][] = (string) $concepto->nombre;
            }
        }

        foreach ($ivasPorTasa as $clave => $iva) {
            $tasa = (float) $iva['tasa'];
            $nombres = array_values(array_unique(array_filter($iva['nombres'])));
            $etiquetaIva = count($nombres) > 1
                ? implode(' + ', $nombres)
                : ($nombres[0] ?? 'IVA');

            if ($tasa <= 0) {
                $resultado['avisos'][] = 'Concepto IVA «'.$etiquetaIva.'» sin alícuota en el maestro; no se pudo validar contra tasas del sistema.';
                continue;
            }

            if ($tasasSistema !== [] && ! in_array($tasa, $tasasSistema, true)) {
                $resultado['errores'][] = sprintf(
                    'La alícuota %s%% del IVA «%s» no está cargada en impuestos del sistema.',
                    number_format($tasa, 2, ',', '.'),
                    $etiquetaIva
                );
                continue;
            }

            // Varias líneas I a la misma alícuota (FPB multi-CC: 503+311+411) se cotejan
            // sumadas contra el gravado de esa tasa, no cada una contra el neto total.
            $netoTeorico = round($iva['monto'] / ($tasa / 100.0), 2);
            $netoReal = (float) ($netosPorTasa[$clave] ?? 0);
            // Solo cae al neto sin alícuota (un solo bucket G genérico), nunca a la suma
            // de otras tasas (eso mezclaba 21% con gravado 27%+21%).
            if ($netoReal <= 0 && $netoSinTasa > 0 && count($ivasPorTasa) === 1) {
                $netoReal = $netoSinTasa;
            }

            if ($netoReal <= 0) {
                $resultado['errores'][] = sprintf(
                    'Falta neto gravado para alícuota IVA %s%% (IVA «%s» cargado: $%s).',
                    number_format($tasa, 2, ',', '.'),
                    $etiquetaIva,
                    number_format($iva['monto'], 2, ',', '.')
                );
                continue;
            }

            if (abs($netoReal - $netoTeorico) > ComprobanteProveedorConceptosIvaCoherenciaSupport::TOLERANCIA) {
                $resultado['errores'][] = sprintf(
                    'IVA «%s» (%s%%) $%s implica gravado ≈ $%s, pero el neto informado es $%s (tol. $%s).',
                    $etiquetaIva,
                    number_format($tasa, 2, ',', '.'),
                    number_format($iva['monto'], 2, ',', '.'),
                    number_format($netoTeorico, 2, ',', '.'),
                    number_format($netoReal, 2, ',', '.'),
                    number_format(ComprobanteProveedorConceptosIvaCoherenciaSupport::TOLERANCIA, 2, ',', '.')
                );
            }
        }
    }

    /** Misma clave estable que ComprobanteProveedorConceptosIvaCoherenciaSupport. */
    private function tasaKeyCompliance(float $tasa): string
    {
        return number_format(round($tasa, 3), 3, '.', '');
    }

    /**
     * Cotejo alícuota implícita vs padrón. Al grabar el comprobante no bloquea:
     * el importe es un hecho de la factura; en precarga/agente sí se usa para
     * corregir el concepto (BA vs CABA, etc.).
     *
     * @param  list<array{concepto_ivacompra_id: int, monto: float}>  $lineas
     * @param  ResultadoCompliance  $resultado
     */
    private function validarIibbPadrones(array $payload, array $lineas, array &$resultado): void
    {
        if ($lineas === []) {
            return;
        }

        $empresaId = (int) ($payload['empresa_id'] ?? 0);
        $cuitEmpresa = '';
        if ($empresaId > 0) {
            $nro = Empresa::query()->whereKey($empresaId)->value('nroinscripcion');
            $cuitEmpresa = ComprobanteProveedorUnicidadSupport::normalizarCuitDigitos(is_string($nro) ? $nro : null);
        }
        if (strlen($cuitEmpresa) !== 11) {
            return;
        }

        $fecha = (string) ($payload['fechacomprobante'] ?? '');
        $conceptos = Concepto_Ivacompra::query()
            ->with('provincias')
            ->whereIn('id', collect($lineas)->pluck('concepto_ivacompra_id')->unique()->all())
            ->get()
            ->keyBy('id');

        $netoGravado = 0.0;
        foreach ($lineas as $linea) {
            $concepto = $conceptos->get((int) $linea['concepto_ivacompra_id']);
            if ($concepto && ComprobanteProveedorConceptoIvaTipos::esNeto((string) $concepto->tipoconcepto)
                && (string) $concepto->tipoconcepto !== 'E') {
                $netoGravado += abs((float) ($linea['monto'] ?? 0));
            }
        }
        if ($netoGravado <= 0) {
            $netoGravado = (float) ($payload['subtotal'] ?? 0);
        }
        if ($netoGravado <= 0) {
            return;
        }

        foreach ($lineas as $linea) {
            $concepto = $conceptos->get((int) $linea['concepto_ivacompra_id']);
            if (! $concepto) {
                continue;
            }

            // Solo tipoconcepto B (Importe percepciones IIBB). P = Perc. IVA; S = SIRCREB.
            if (! ComprobanteProveedorConceptoIvaTipos::esPercepcionIibb((string) ($concepto->tipoconcepto ?? ''))) {
                continue;
            }

            $importe = abs((float) ($linea['monto'] ?? 0));
            if ($importe < 0.0001) {
                continue;
            }

            $tasaImplicita = round(($importe / $netoGravado) * 100.0, 4);
            $jurisdiccion = (int) ($concepto->provincias?->jurisdiccion ?? 0);

            if ($jurisdiccion <= 0) {
                // Intentar ARBA/CABA por tasa.
                $match = $this->resolverJurisdiccionPorTasa($cuitEmpresa, $tasaImplicita, $fecha);
                if ($match === null) {
                    $resultado['avisos'][] = sprintf(
                        'Percepción IIBB «%s» $%s (≈%s%%) no coincide con padrones ARBA/CABA y el concepto no tiene provincia/jurisdicción.',
                        $concepto->nombre,
                        number_format($importe, 2, ',', '.'),
                        number_format($tasaImplicita, 2, ',', '.')
                    );
                } else {
                    $resultado['avisos'][] = sprintf(
                        'Percepción IIBB «%s» ≈ %s%%: coincide con padrón jurisdicción %s (%s%%).',
                        $concepto->nombre,
                        number_format($tasaImplicita, 2, ',', '.'),
                        $match['jurisdiccion'],
                        number_format($match['tasa'], 2, ',', '.')
                    );
                }
                continue;
            }

            $padron = $this->iibbService->leeTasaPercepcion($cuitEmpresa, $jurisdiccion, $fecha ?: null);
            $tasaPadron = $this->iibbService->tasaPercepcionDesdePadron($padron, $jurisdiccion);

            if ($tasaPadron === null) {
                if (ComprobanteProveedorIibbPadronFechaSupport::omitirPorFacturaAnterior(
                    $fecha ?: null,
                    $this->iibbService->minDesdefechaPercepcion($cuitEmpresa, $jurisdiccion)
                )) {
                    continue;
                }
                $resultado['avisos'][] = sprintf(
                    'Percepción IIBB «%s» (jur. %s): el CUIT %s no figura en el padrón descargado o no hay alícuota vigente.',
                    $concepto->nombre,
                    $jurisdiccion,
                    $this->formatearCuit($cuitEmpresa)
                );
                continue;
            }

            if (abs($tasaImplicita - $tasaPadron) > self::TOLERANCIA_IIBB_PP) {
                $resultado['avisos'][] = sprintf(
                    'Percepción IIBB «%s» ≈ %s%% vs padrón jurisdicción %s %s%% (tol. %s pp) para %s.',
                    $concepto->nombre,
                    number_format($tasaImplicita, 2, ',', '.'),
                    $jurisdiccion,
                    number_format($tasaPadron, 2, ',', '.'),
                    number_format(self::TOLERANCIA_IIBB_PP, 2, ',', '.'),
                    $this->formatearCuit($cuitEmpresa)
                );
            } else {
                $resultado['avisos'][] = sprintf(
                    'IIBB «%s» OK vs padrón jur. %s (%s%%).',
                    $concepto->nombre,
                    $jurisdiccion,
                    number_format($tasaPadron, 2, ',', '.')
                );
            }
        }
    }

    /**
     * @return array{jurisdiccion: int, tasa: float}|null
     */
    private function resolverJurisdiccionPorTasa(string $cuit, float $tasaImplicita, string $fecha): ?array
    {
        foreach ([902, 901, 921, 904, 908, 914, 924] as $jur) {
            $padron = $this->iibbService->leeTasaPercepcion($cuit, $jur, $fecha ?: null);
            $tasa = $this->iibbService->tasaPercepcionDesdePadron($padron, $jur);
            if ($tasa === null) {
                continue;
            }
            if (abs($tasaImplicita - $tasa) <= self::TOLERANCIA_IIBB_PP) {
                return ['jurisdiccion' => $jur, 'tasa' => $tasa];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $respuesta
     * @param  array<string, mixed>  $cmpReq
     * @return array<string, mixed>
     */
    private function interpretarRespuestaWscdc(array $payload, array $respuesta, array $cmpReq): array
    {
        $resultadoAfip = strtoupper((string) ($respuesta['resultado'] ?? ''));
        $cmpResp = is_array($respuesta['cmp_resp'] ?? null) ? $respuesta['cmp_resp'] : [];
        $errores = [];
        $avisos = [];

        foreach (($respuesta['errores'] ?? []) as $err) {
            $errores[] = '[WSCDC '.($err['code'] ?? '?').'] '.$err['msg'];
        }

        // En rechazo (R) las observaciones de ARCA son el motivo concreto (ej. obs 104 PV≠CAE).
        // Van a errores para que pago / API / pantalla muestren el detalle, no solo el genérico.
        foreach (($respuesta['observaciones'] ?? []) as $obs) {
            $linea = '[WSCDC obs '.($obs['code'] ?? '?').'] '.$obs['msg'];
            if ($resultadoAfip === 'R') {
                $errores[] = $linea;
            } else {
                $avisos[] = $linea;
            }
        }

        if ($resultadoAfip === 'R') {
            $errores[] = 'ARCA rechazó la constatación del comprobante recibido (WSCDC).';
        }

        $totalLocal = round((float) ($payload['total'] ?? 0), 2);
        $totalArca = isset($cmpResp['imp_total']) ? round((float) $cmpResp['imp_total'], 2) : null;
        if ($totalArca !== null && ! WscdcImporteMargenSupport::coinciden($totalLocal, $totalArca)) {
            $errores[] = 'Total factura ('.$totalLocal.') difiere del registrado en ARCA ('.$totalArca.').';
        }

        if ($resultadoAfip === 'A' && $errores === []) {
            $avisos[] = 'Constatación ARCA (WSCDC) OK: comprobante recibido validado.';
        }

        return [
            'ejecutada' => true,
            'ok' => $resultadoAfip === 'A' && $errores === [],
            'resultado' => $resultadoAfip,
            'cmp_req' => $cmpReq,
            'cmp_resp' => $cmpResp,
            'errores' => $errores,
            'avisos' => $avisos,
        ];
    }

    /** @param  array<string, mixed>  $payload */
    private function armarCmpReqDesdePayload(array $payload, string $cae): ?array
    {
        $proveedorId = (int) ($payload['proveedor_id'] ?? 0);
        $cuitEmisor = ComprobanteProveedorUnicidadSupport::resolverCuitDigitos($proveedorId, null);
        if (strlen($cuitEmisor) !== 11) {
            return null;
        }

        $empresaId = (int) ($payload['empresa_id'] ?? 0);
        $cuitReceptor = '';
        if ($empresaId > 0) {
            $nro = Empresa::query()->whereKey($empresaId)->value('nroinscripcion');
            $cuitReceptor = ComprobanteProveedorUnicidadSupport::normalizarCuitDigitos(is_string($nro) ? $nro : null);
        }
        if (strlen($cuitReceptor) !== 11) {
            return null;
        }

        $letra = strtoupper((string) ($payload['letra'] ?? 'A'));
        $tipoId = (int) ($payload['tipotransaccion_compra_id'] ?? 0);
        $tipo = $tipoId > 0 ? Tipotransaccion_Compra::query()->find($tipoId) : null;
        $codigoBase = (string) ($tipo?->codigoafip ?? '');
        if ($codigoBase === '') {
            return null;
        }
        $cbteTipo = (int) LibroIvaDigitalMapeosSupport::tipoComprobanteVentas($codigoBase, $letra);
        if ($cbteTipo <= 0) {
            return null;
        }

        $ptoVta = (int) ($payload['sucursal'] ?? 0);
        $cbteNro = (int) ($payload['numerocomprobante'] ?? 0);
        if ($ptoVta <= 0 || $cbteNro <= 0) {
            return null;
        }

        $fecha = (string) ($payload['fechacomprobante'] ?? '');
        $cbteFch = preg_replace('/\D/', '', $fecha) ?? '';
        if (strlen($cbteFch) === 8) {
            // ok Ymd already digits
        } else {
            $ts = strtotime($fecha);
            $cbteFch = $ts !== false ? date('Ymd', $ts) : '';
        }
        if (strlen($cbteFch) !== 8) {
            return null;
        }

        $modo = strtoupper(trim((string) ($payload['tipo_autorizacion'] ?? 'CAE')));
        if ($modo === '' || $modo === ComprobanteProveedorTipoAutorizacion::CAI) {
            $modo = (string) config('arca_wscdc.precarga.cbte_modo_default', 'CAE');
        }

        return [
            'cbte_modo' => $modo,
            'cuit_emisor' => $cuitEmisor,
            'pto_vta' => $ptoVta,
            'cbte_tipo' => $cbteTipo,
            'cbte_nro' => $cbteNro,
            'cbte_fch' => $cbteFch,
            'imp_total' => (float) ($payload['total'] ?? 0),
            'cod_autorizacion' => $cae,
            'doc_tipo_receptor' => '80',
            'doc_nro_receptor' => $cuitReceptor,
        ];
    }

    private function wscdcHabilitadoParaComprobante(): bool
    {
        return filter_var(config('arca_wscdc.habilitado', true), FILTER_VALIDATE_BOOLEAN)
            && filter_var(config('arca_wscdc.comprobante.habilitado', true), FILTER_VALIDATE_BOOLEAN);
    }

    private function wscdcBloqueaAlFallar(): bool
    {
        return filter_var(config('arca_wscdc.comprobante.bloquear_al_fallar', false), FILTER_VALIDATE_BOOLEAN);
    }

    private function formatearCuit(string $cuit): string
    {
        $d = preg_replace('/\D/', '', $cuit) ?? '';
        if (strlen($d) !== 11) {
            return $cuit;
        }

        return substr($d, 0, 2).'-'.substr($d, 2, 8).'-'.substr($d, 10, 1);
    }
}
