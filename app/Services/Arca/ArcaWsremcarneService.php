<?php

namespace App\Services\Arca;

use Exception;
use SoapClient;
use SoapFault;

/**
 * Cliente SOAP wsremcarne (RemCarneService) — remito electrónico cárnico.
 *
 * Port de afip_recprod/include/RemCarne.php + remito_electronico.fc.
 * Certificados bajo storage/app/arca/wsremcarne/certs/{carpeta}/ (Surmar/El Bierzo).
 */
class ArcaWsremcarneService
{
    public function __construct(
        private WsaaService $wsaa,
    ) {
    }

    public function dummy(int $empresaId): array
    {
        $this->assertHabilitado();
        $client = $this->soapClient();
        try {
            $raw = $client->dummy();
        } catch (SoapFault $e) {
            throw new Exception($this->formatSoapFault('dummy', $e, $client));
        }

        $ret = $raw->dummyReturn ?? $raw;

        return [
            'appserver' => (string) ($ret->appserver ?? ''),
            'authserver' => (string) ($ret->authserver ?? ''),
            'dbserver' => (string) ($ret->dbserver ?? ''),
        ];
    }

    /**
     * @param  array{
     *   id_req: int,
     *   cuit_representada?: int|string|null,
     *   remito: array<string, mixed>
     * }  $payload
     * @return array<string, mixed>
     */
    public function generarRemito(int $empresaId, array $payload): array
    {
        $this->assertHabilitado();
        $cuit = $this->cuitRepresentada($empresaId, $payload['cuit_representada'] ?? null);
        $ctx = $this->resolveWsaaContext($empresaId);
        $ts = $this->wsaa->getTokenSign((string) config('arca_wsremcarne.wsaa_service_id'), $ctx);
        $client = $this->soapClient();

        $req = [
            'authRequest' => [
                'token' => $ts['token'],
                'sign' => $ts['sign'],
                'cuitRepresentada' => $cuit,
            ],
            'idReq' => (int) $payload['id_req'],
            'remito' => $payload['remito'],
        ];

        try {
            $raw = $client->generarRemito($req);
        } catch (SoapFault $e) {
            throw new Exception($this->formatSoapFault('generarRemito', $e, $client));
        }

        $ret = $raw->generarRemitoReturn ?? null;
        if ($ret === null) {
            throw new Exception('wsremcarne: generarRemito sin generarRemitoReturn.');
        }

        $this->assertSinErrores($ret, 'generarRemito');

        return $this->normalizarRemitoReturn($ret);
    }

    /**
     * @return array<string, mixed>
     */
    public function consultarUltimoRemitoEmitido(int $empresaId, int $puntoEmision, ?int $cuitOverride = null): array
    {
        $this->assertHabilitado();
        $cuit = $this->cuitRepresentada($empresaId, $cuitOverride);
        $ctx = $this->resolveWsaaContext($empresaId);
        $ts = $this->wsaa->getTokenSign((string) config('arca_wsremcarne.wsaa_service_id'), $ctx);
        $client = $this->soapClient();

        $req = [
            'authRequest' => [
                'token' => $ts['token'],
                'sign' => $ts['sign'],
                'cuitRepresentada' => $cuit,
            ],
            'tipoComprobante' => (int) config('arca_wsremcarne.defaults.tipo_comprobante', 995),
            'puntoEmision' => $puntoEmision,
        ];

        try {
            $raw = $client->consultarUltimoRemitoEmitido($req);
        } catch (SoapFault $e) {
            throw new Exception($this->formatSoapFault('consultarUltimoRemitoEmitido', $e, $client));
        }

        $ret = $raw->consultarUltimoRemitoReturn
            ?? $raw->consultarUltimoRemitoEmitidoReturn
            ?? $raw;

        $remito = $ret->remito ?? null;
        $emision = is_object($remito) ? ($remito->datosEmision ?? null) : null;

        return [
            'raw' => $ret,
            'cod_remito' => (string) ($remito->codRemito ?? $ret->codRemito ?? ''),
            'id_req' => (int) ($ret->idReq ?? 0),
            'nro_remito' => (string) ($emision->nroRemito ?? $ret->codRemito ?? ''),
            'estado' => (string) ($remito->estado ?? $ret->estado ?? ''),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function consultarRemito(int $empresaId, int $codRemito, ?int $cuitOverride = null): array
    {
        $this->assertHabilitado();
        $cuit = $this->cuitRepresentada($empresaId, $cuitOverride);
        $ctx = $this->resolveWsaaContext($empresaId);
        $ts = $this->wsaa->getTokenSign((string) config('arca_wsremcarne.wsaa_service_id'), $ctx);
        $client = $this->soapClient();

        $req = [
            'authRequest' => [
                'token' => $ts['token'],
                'sign' => $ts['sign'],
                'cuitRepresentada' => $cuit,
            ],
            'codRemito' => $codRemito,
        ];

        try {
            $raw = $client->consultarRemito($req);
        } catch (SoapFault $e) {
            throw new Exception($this->formatSoapFault('consultarRemito', $e, $client));
        }

        $ret = $raw->consultarRemitoReturn ?? $raw;
        $this->assertSinErrores($ret, 'consultarRemito');

        return $this->normalizarConsultaRemito($ret);
    }

    /**
     * Remito cárnico por emisor + punto de emisión + número (lo que se tipea 0006-00009270).
     *
     * @return array<string, mixed>
     */
    public function consultarRemitoPorComprobante(
        int $empresaId,
        int $cuitEmisor,
        int $puntoEmision,
        int $nroComprobante,
        ?int $tipoComprobante = null,
    ): array {
        $this->assertHabilitado();
        if ($cuitEmisor <= 0 || $puntoEmision <= 0 || $nroComprobante <= 0) {
            throw new Exception('wsremcarne: faltan CUIT emisor, punto de emisión o número de remito.');
        }

        $cuit = $this->cuitRepresentada($empresaId, null);
        $ctx = $this->resolveWsaaContext($empresaId);
        $ts = $this->wsaa->getTokenSign((string) config('arca_wsremcarne.wsaa_service_id'), $ctx);
        $client = $this->soapClient();
        $tipo = $tipoComprobante ?? (int) config('arca_wsremcarne.defaults.tipo_comprobante', 995);

        $req = [
            'authRequest' => [
                'token' => $ts['token'],
                'sign' => $ts['sign'],
                'cuitRepresentada' => $cuit,
            ],
            'cuitEmisor' => $cuitEmisor,
            'tipoComprobante' => $tipo,
            'puntoEmision' => $puntoEmision,
            'nroComprobante' => $nroComprobante,
        ];

        try {
            $raw = $client->consultarRemito($req);
        } catch (SoapFault $e) {
            throw new Exception($this->formatSoapFault('consultarRemito', $e, $client));
        }

        $ret = $raw->consultarRemitoReturn ?? $raw;
        $this->assertSinErrores($ret, 'consultarRemito');

        return $this->normalizarConsultaRemito($ret);
    }

    /**
     * Historial de estados del remito. ARCA devuelve el estado como descripción («Aceptado»).
     *
     * @return list<array{estado: string, fecha: string, cuit_usuario: string, desc_usuario: string}>
     */
    public function consultarEstadosRemito(int $empresaId, int $codRemito): array
    {
        $this->assertHabilitado();
        $cuit = $this->cuitRepresentada($empresaId, null);
        $ctx = $this->resolveWsaaContext($empresaId);
        $ts = $this->wsaa->getTokenSign((string) config('arca_wsremcarne.wsaa_service_id'), $ctx);
        $client = $this->soapClient();

        $req = [
            'authRequest' => [
                'token' => $ts['token'],
                'sign' => $ts['sign'],
                'cuitRepresentada' => $cuit,
            ],
            'codRemito' => $codRemito,
        ];

        try {
            $raw = $client->consultarEstadosRemito($req);
        } catch (SoapFault $e) {
            throw new Exception($this->formatSoapFault('consultarEstadosRemito', $e, $client));
        }

        $ret = $raw->estadosRemitosReturn ?? null;
        if (! is_object($ret)) {
            throw new Exception('wsremcarne: consultarEstadosRemito sin estadosRemitosReturn.');
        }
        $this->assertSinErrores($ret, 'consultarEstadosRemito');

        $estados = [];
        foreach ($this->nodosLista($ret->arrayEstados->estados ?? null) as $item) {
            $estados[] = [
                'estado' => trim((string) ($item->estado ?? '')),
                'fecha' => substr((string) ($item->fecha ?? ''), 0, 10),
                'cuit_usuario' => trim((string) ($item->cuitUsuario ?? '')),
                'desc_usuario' => trim((string) ($item->descUsuario ?? '')),
            ];
        }

        return $estados;
    }

    /**
     * El receptor informa la recepción. ACE = aceptación total (entregado).
     *
     * @param  list<array{orden: int, kilos: float, unidades: float}>  $mercaderias
     * @return array<string, mixed>
     */
    public function registrarRecepcion(
        int $empresaId,
        int $codRemito,
        string $estado,
        int $categoriaReceptor,
        array $mercaderias = [],
    ): array {
        $this->assertHabilitado();
        $estado = strtoupper(trim($estado));
        if (! in_array($estado, ['ACE', 'ACP', 'NAC', 'PEN'], true)) {
            throw new Exception('wsremcarne: estado de recepción inválido (ACE, ACP, NAC o PEN).');
        }
        if ($codRemito <= 0) {
            throw new Exception('wsremcarne: falta el código de remito ARCA.');
        }
        if ($estado === 'ACP' && $mercaderias === []) {
            throw new Exception('wsremcarne: la aceptación parcial pide kilos y unidades por renglón.');
        }

        $cuit = $this->cuitRepresentada($empresaId, null);
        $ctx = $this->resolveWsaaContext($empresaId);
        $ts = $this->wsaa->getTokenSign((string) config('arca_wsremcarne.wsaa_service_id'), $ctx);
        $client = $this->soapClient();

        $req = [
            'authRequest' => [
                'token' => $ts['token'],
                'sign' => $ts['sign'],
                'cuitRepresentada' => $cuit,
            ],
            'codRemito' => $codRemito,
            'estado' => $estado,
            'categoriaReceptor' => $categoriaReceptor > 0
                ? $categoriaReceptor
                : (int) config('arca_wsremcarne.defaults.categoria_receptor', 2),
        ];
        if ($mercaderias !== []) {
            $req['arrayRecepcionMercaderia'] = [
                'recepcionMercaderia' => array_map(static fn (array $m): array => [
                    'orden' => (int) $m['orden'],
                    'kilos' => (float) $m['kilos'],
                    'unidades' => (float) $m['unidades'],
                ], $mercaderias),
            ];
        }

        try {
            $raw = $client->registrarRecepcion($req);
        } catch (SoapFault $e) {
            throw new Exception($this->formatSoapFault('registrarRecepcion', $e, $client));
        }

        $ret = $raw->registrarRecepcionReturn ?? null;
        if ($ret === null) {
            throw new Exception('wsremcarne: registrarRecepcion sin registrarRecepcionReturn.');
        }
        $this->assertSinErrores($ret, 'registrarRecepcion');

        $resultado = (string) ($ret->resultado ?? '');
        if ($resultado !== '' && strtoupper($resultado[0]) !== 'A') {
            throw new Exception('wsremcarne registrarRecepcion rechazado: resultado='.$resultado);
        }

        return [
            'cod_remito' => (string) ($ret->codRemito ?? $codRemito),
            'resultado' => $resultado,
            'estado' => $estado,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizarConsultaRemito(object $ret): array
    {
        $remito = is_object($ret->remito ?? null) ? $ret->remito : null;
        if ($remito === null) {
            $msg = $this->formatErrList($this->normalizeErrCollection($ret->arrayErrores->codigoDescripcion ?? null));
            throw new Exception($msg !== '' ? 'wsremcarne consultarRemito: '.$msg : 'wsremcarne: ARCA no devolvió el remito.');
        }

        $emision = is_object($remito->datosEmision ?? null) ? $remito->datosEmision : null;
        $mercaderias = [];
        foreach ($this->nodosLista($remito->arrayMercaderias->mercaderia ?? null) as $item) {
            $mercaderias[] = [
                'orden' => (int) ($item->orden ?? 0),
                'cod_tipo_prod' => trim((string) ($item->codTipoProd ?? '')),
                'tropa' => (int) ($item->tropa ?? 0),
                'kilos' => (float) ($item->kilos ?? 0),
                'unidades' => (float) ($item->unidades ?? 0),
                'kilos_rec' => (float) ($item->kilosRec ?? 0),
                'unidades_rec' => (float) ($item->unidadesRec ?? 0),
            ];
        }

        return [
            'cod_remito' => (string) ($remito->codRemito ?? ''),
            'estado' => trim((string) ($remito->estado ?? '')),
            'tipo_comprobante' => (int) ($remito->tipoComprobante ?? 0),
            'punto_emision' => (int) ($remito->puntoEmision ?? 0),
            'nro_remito' => (string) ($emision->nroRemito ?? ''),
            'cod_autorizacion' => (string) ($emision->codAutorizacion ?? ''),
            'fecha_emision' => substr((string) ($emision->fechaEmision ?? ''), 0, 10),
            'fecha_vencimiento' => substr((string) ($emision->fechaVencimiento ?? ''), 0, 10),
            'cuit_titular' => (string) ($remito->cuitTitularMercaderia ?? ''),
            'cuit_receptor' => (string) ($remito->cuitReceptor ?? ''),
            'categoria_receptor' => (int) ($remito->categoriaReceptor ?? 0),
            'tipo_receptor' => trim((string) ($remito->tipoReceptor ?? '')),
            'mercaderias' => $mercaderias,
        ];
    }

    /**
     * @return list<object>
     */
    private function nodosLista(mixed $nodo): array
    {
        if ($nodo === null) {
            return [];
        }
        if (is_object($nodo)) {
            return [$nodo];
        }
        if (! is_array($nodo)) {
            return [];
        }

        return array_values(array_filter($nodo, 'is_object'));
    }

    /**
     * @return list<array{codigo: int|string, descripcion: string}>
     */
    public function consultarGruposCarne(int $empresaId, ?int $cuitOverride = null): array
    {
        return $this->consultarCatalogo($empresaId, 'consultarGruposCarne', 'consultarGruposCarneReturn', $cuitOverride);
    }

    /**
     * @return list<array{codigo: int|string, descripcion: string}>
     */
    public function consultarTiposCarne(int $empresaId, ?int $cuitOverride = null): array
    {
        return $this->consultarCatalogo($empresaId, 'consultarTiposCarne', 'consultarTiposCarneReturn', $cuitOverride);
    }

    /**
     * @return list<array{codigo: int|string, descripcion: string}>
     */
    private function consultarCatalogo(int $empresaId, string $method, string $returnProp, ?int $cuitOverride): array
    {
        $this->assertHabilitado();
        $cuit = $this->cuitRepresentada($empresaId, $cuitOverride);
        $ctx = $this->resolveWsaaContext($empresaId);
        $ts = $this->wsaa->getTokenSign((string) config('arca_wsremcarne.wsaa_service_id'), $ctx);
        $client = $this->soapClient();

        $req = [
            'authRequest' => [
                'token' => $ts['token'],
                'sign' => $ts['sign'],
                'cuitRepresentada' => $cuit,
            ],
        ];

        try {
            $raw = $client->{$method}($req);
        } catch (SoapFault $e) {
            throw new Exception($this->formatSoapFault($method, $e, $client));
        }

        $ret = $raw->{$returnProp} ?? $raw;
        $items = $ret->arrayCodigoDescripcion->codigoDescripcion
            ?? $ret->arrayCodigosDescripciones->codigoDescripcion
            ?? $ret->codigoDescripcion
            ?? [];

        if (is_object($items)) {
            $items = [$items];
        }

        $out = [];
        foreach ((array) $items as $item) {
            if (! is_object($item) && ! is_array($item)) {
                continue;
            }
            $item = (object) $item;
            $out[] = [
                'codigo' => $item->codigo ?? '',
                'descripcion' => (string) ($item->descripcion ?? ''),
            ];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizarRemitoReturn(object $ret): array
    {
        $resultado = (string) ($ret->resultado ?? '');
        if ($resultado !== '' && strtoupper($resultado[0]) !== 'A') {
            $msg = $this->formatErrList($this->normalizeErrCollection($ret->arrayErrores->codigoDescripcion ?? null));
            if ($msg === '') {
                $msg = 'resultado='.$resultado.' estado='.(string) ($ret->estado ?? '');
            }
            throw new Exception('wsremcarne generarRemito rechazado: '.$msg);
        }

        return [
            'cod_remito' => (string) ($ret->codRemito ?? ''),
            'tipo_comprobante' => (int) ($ret->tipoComprobante ?? 995),
            'punto_emision' => (int) ($ret->puntoEmision ?? 0),
            'estado' => (string) ($ret->estado ?? ''),
            'resultado' => $resultado,
            'cod_autorizacion' => (string) ($ret->codAutorizacion ?? ''),
            'fecha_emision' => (string) ($ret->fechaEmision ?? ''),
            'fecha_vencimiento' => (string) ($ret->fechaVencimiento ?? ''),
            'qr' => $ret->qr ?? null,
            'observaciones' => $this->normalizeErrCollection($ret->arrayObservaciones->codigoDescripcion ?? null),
            'errores' => $this->normalizeErrCollection($ret->arrayErrores->codigoDescripcion ?? null),
        ];
    }

    private function assertSinErrores(object $ret, string $op): void
    {
        $errs = $this->normalizeErrCollection($ret->arrayErrores->codigoDescripcion ?? null);
        if ($errs !== []) {
            throw new Exception("wsremcarne {$op}: ".$this->formatErrList($errs));
        }
    }

    /**
     * @return list<array{codigo: string, descripcion: string}>
     */
    private function normalizeErrCollection(mixed $errs): array
    {
        if ($errs === null || $errs === '') {
            return [];
        }
        if (is_object($errs)) {
            $errs = [$errs];
        }
        if (! is_array($errs)) {
            return [];
        }
        $out = [];
        foreach ($errs as $e) {
            if (is_object($e) || is_array($e)) {
                $e = (object) $e;
                $out[] = [
                    'codigo' => (string) ($e->codigo ?? ''),
                    'descripcion' => (string) ($e->descripcion ?? ''),
                ];
            }
        }

        return $out;
    }

    /** @param list<array{codigo: string, descripcion: string}> $errs */
    private function formatErrList(array $errs): string
    {
        return implode('; ', array_map(
            fn ($e) => trim(($e['codigo'] ?? '').' '.($e['descripcion'] ?? '')),
            $errs
        ));
    }

    private function assertHabilitado(): void
    {
        if (! filter_var(config('arca_wsremcarne.habilitado', true), FILTER_VALIDATE_BOOLEAN)) {
            throw new Exception('wsremcarne está deshabilitado (ARCA_WSREMCARNE_HABILITADO).');
        }
    }

    private function soapClient(): SoapClient
    {
        $env = (string) config('arca.env', 'prod');
        $key = $env === 'homo' ? 'homo' : 'prod';
        $wsdl = (string) config('arca_wsremcarne.wsdl_path');
        if ($wsdl === '' || ! is_file($wsdl)) {
            $wsdl = (string) config("arca_wsremcarne.wsremcarne.{$key}.wsdl_local");
        }
        if ($wsdl === '' || ! is_file($wsdl)) {
            throw new Exception('wsremcarne: WSDL local no encontrado. Copie wsremcarne.wsdl a storage/app/arca/wsremcarne/.');
        }
        $location = (string) config("arca_wsremcarne.wsremcarne.{$key}.url");
        $timeout = max(10, (int) config('arca_wsremcarne.soap_timeout', 60));

        return new SoapClient($wsdl, [
            'soap_version' => SOAP_1_1,
            'location' => $location,
            'trace' => 1,
            'exceptions' => true,
            'cache_wsdl' => WSDL_CACHE_NONE,
            'connection_timeout' => $timeout,
            'default_socket_timeout' => $timeout,
            'stream_context' => stream_context_create([
                'http' => [
                    'timeout' => $timeout,
                    'user_agent' => 'anitaERP-ARCA-WSREMCARNE',
                ],
                'ssl' => [
                    'verify_peer' => true,
                    'verify_peer_name' => true,
                    'ciphers' => 'DEFAULT@SECLEVEL=1',
                    'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT,
                ],
            ]),
        ]);
    }

    /**
     * @return array{cert_path: string, private_key_path: string, private_key_passphrase: string, ta_storage_dir: string, cache_key: string, tmp_dir: string}
     */
    private function resolveWsaaContext(int $empresaId): array
    {
        $base = rtrim((string) config('arca_wsremcarne.base_storage'), '/');
        $emp = config("arca_wsremcarne.empresas.{$empresaId}");
        if (! is_array($emp) || empty($emp['carpeta_cert'])) {
            $entorno = (string) config('app.empresa', '');
            throw new Exception(
                "ARCA wsremcarne: la empresa {$empresaId} no está configurada para «{$entorno}». ".
                'Revise EMPRESA y config/arca_wsremcarne.php, o ARCA_WSREMCARNE_CARPETA_CERT. '.
                'Certs en storage/app/arca/wsremcarne/certs/{carpeta}/'
            );
        }
        $cdir = $base.'/certs/'.$emp['carpeta_cert'];

        return [
            'cert_path' => $cdir.'/cert.crt',
            'private_key_path' => $cdir.'/privada.key',
            'private_key_passphrase' => (string) ($emp['private_key_passphrase'] ?? ''),
            'ta_storage_dir' => (string) config('arca_wsremcarne.ta_storage_dir', $base.'/ta'),
            'cache_key' => 'remcarne_emp'.$empresaId,
            'tmp_dir' => (string) config('arca_wsremcarne.tmp_dir', $base.'/tmp'),
        ];
    }

    private function cuitRepresentada(int $empresaId, int|string|null $override): int
    {
        if ($override !== null && trim((string) $override) !== '') {
            $d = preg_replace('/\D+/', '', (string) $override) ?? '';
            if (strlen($d) === 11) {
                return (int) $d;
            }
        }

        $cfg = preg_replace('/\D+/', '', (string) config('arca_wsremcarne.cuit_titular_default', '')) ?? '';
        if (strlen($cfg) === 11) {
            return (int) $cfg;
        }

        $row = \App\Models\Configuracion\Empresa::query()->find($empresaId);
        if ($row === null || $row->nroinscripcion === null || trim((string) $row->nroinscripcion) === '') {
            throw new Exception("wsremcarne: sin CUIT para empresa {$empresaId}.");
        }
        $d = preg_replace('/\D+/', '', (string) $row->nroinscripcion) ?? '';
        if (strlen($d) !== 11) {
            throw new Exception("wsremcarne: CUIT inválido en empresa {$empresaId}.");
        }

        return (int) $d;
    }

    private function formatSoapFault(string $op, SoapFault $e, ?SoapClient $client): string
    {
        $extra = '';
        if ($client !== null) {
            try {
                $resp = $client->__getLastResponse();
                if (is_string($resp) && $resp !== '') {
                    $extra = ' | resp='.mb_substr($resp, 0, 500);
                }
            } catch (\Throwable) {
            }
        }

        return "wsremcarne {$op} SOAP: [{$e->faultcode}] {$e->faultstring}{$extra}";
    }
}
