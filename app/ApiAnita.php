<?php

namespace App;

use App\Support\Caja\IngresoEgresoGrabacionTimingSupport;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

class ApiAnita
{
    protected string $fecha;

    protected string $servidorAnita;

    public function __construct()
    {
        $this->fecha = date('YmdHisu').'_'.random_int(0, 9999);
        $this->servidorAnita = (string) config('anita.ip', '');
    }

    /**
     * Resuelve host del bridge desde clave .env (ej. LOCAL_IP) o valor directo host:puerto.
     */
    public static function resolverHost(?string $claveServidor = null): string
    {
        if ($claveServidor !== null && trim($claveServidor) !== '') {
            $clave = strtoupper(trim($claveServidor));
            $mapa = config('anita.servidores', []);
            if (isset($mapa[$clave]) && trim((string) $mapa[$clave]) !== '') {
                return trim((string) $mapa[$clave]);
            }
            if (preg_match('#^[\w.\-]+(:\d+)?$#', trim($claveServidor))) {
                return trim($claveServidor);
            }
        }

        return trim((string) config('anita.ip', ''));
    }

    /**
     * URL del bridge HTTP (apiERP.php).
     */
    public static function urlBridge(?string $host = null): string
    {
        $host = trim((string) ($host ?? self::resolverHost()));
        if ($host === '') {
            throw new \RuntimeException(
                'ANITA_IP no está configurado. Defínalo en .env y ejecute php artisan config:cache (o config:clear).'
            );
        }

        $script = ltrim((string) config('anita.api_script', 'apiERP.php'), '/');

        if (preg_match('#^https?://#i', $host)) {
            $base = rtrim($host, '/');
            if (preg_match('#\.php(\?|$)#i', $base)) {
                return $base;
            }

            return $base.'/'.$script;
        }

        return 'http://'.$host.'/'.$script;
    }

    private static function resolverIfxServer(?string $claveIfx = null): string
    {
        if ($claveIfx !== null && trim($claveIfx) !== '') {
            $clave = strtoupper(trim($claveIfx));
            $mapa = config('anita.ifx_servers', []);
            if (isset($mapa[$clave]) && trim((string) $mapa[$clave]) !== '') {
                return trim((string) $mapa[$clave]);
            }
            if (preg_match('#^[\w.\-]+$#', trim($claveIfx))) {
                return trim($claveIfx);
            }
        }

        return trim((string) config('anita.ifx_server', ''));
    }

    /**
     * INFORMIXSERVER para el `sql` del bridge HTTP.
     * El CLI corre en el host Anita: sqlhosts local es IFX_SERVER_LOCAL (bincadmin).
     * IFX_SERVER (bi7ncadmin) es el alias remoto del ERP y dispara Informix 25596
     * (no está en sqlhosts) → UNLOAD no genera el CSV.
     */
    public static function resolverIfxServerDelBridge(?string $claveIfx = null): string
    {
        $resolved = self::resolverIfxServer($claveIfx);
        $local = trim((string) config('anita.ifx_server_local', ''));
        if ($local === '') {
            return $resolved;
        }

        // Solo remapear el alias remoto AGG (bi7ncadmin) al sqlhosts del host Anita.
        // En Ferli IFX_SERVER=fancadmin ya es el motor con datos; remapear a
        // IFX_SERVER_LOCAL (luncadmin) devolvía ctermae vacío (count 0).
        if ($resolved === '' || $resolved === 'bi7ncadmin') {
            return $local;
        }

        return $resolved;
    }

    public function apiCallHttp($data)
    {
        $acc = (string) ($data['acc'] ?? '');

        if (in_array($acc, ['insert', 'insertBatch', 'update', 'delete'], true)
            && ! filter_var(config('anita.escritura_habilitada', true), FILTER_VALIDATE_BOOLEAN)
        ) {
            Log::info('anita_bridge.escritura_bloqueada', [
                'acc' => $acc,
                'tabla' => $data['tabla'] ?? null,
                'sistema' => $data['sistema'] ?? null,
            ]);

            return json_encode([
                'Error' => 'Escritura Anita bridge deshabilitada (ANITA_BRIDGE_ESCRITURA_HABILITADA=false).',
            ]);
        }

        if (isset($data['servidor'])) {
            $this->servidorAnita = self::resolverHost((string) $data['servidor']);
        }

        if (isset($data['ifx_server'])) {
            $data['IFX_SERVER'] = self::resolverIfxServerDelBridge((string) $data['ifx_server']);
        } else {
            $data['IFX_SERVER'] = self::resolverIfxServerDelBridge();
        }

        $bdd = (string) config('anita.bdd', 'ventas');
        $bddPath = rtrim((string) ($data['path_sistema'] ?? config('anita.bdd_path', '')), '/');
        $sistema = (isset($data['sistema']) && trim((string) $data['sistema']) !== '')
            ? trim((string) $data['sistema'])
            : $bdd;
        $data['sistema'] = $sistema;
        $data['DB_NAME'] = $sistema;
        $data['IFX_DB_PATH'] = ($bddPath !== '' ? $bddPath.'/' : '').$sistema;
        if ($bddPath !== '') {
            $data['path_sistema'] = $bddPath;
        }

        try {
            $url = self::urlBridge($this->servidorAnita);
        } catch (\RuntimeException $e) {
            return json_encode(['Error' => 'Bridge HTTP Anita: '.$e->getMessage()]);
        }

        $timeout = (int) ($data['curl_timeout'] ?? config('anita.bridge_timeout', 120));
        unset($data['curl_timeout']);

        $payload = json_encode($data);
        $esLectura = in_array($acc, ['list', 'customSql'], true);
        $maxIntentos = $esLectura
            ? max(1, (int) config('anita.bridge_csv_faltante_reintentos', 3))
            : ($acc === 'delete'
                ? max(1, (int) config('anita.bridge_delete_reintentos', 3))
                : 1);

        $response = false;
        $httpCode = 0;
        $errorMsg = null;
        for ($intento = 1; $intento <= $maxIntentos; $intento++) {
            $http = $this->postBridgeHttp($url, $payload, $timeout);
            $response = $http['body'];
            $httpCode = $http['http_code'];
            $errorMsg = $http['curl_error'];
            if ($errorMsg !== null) {
                if (
                    $acc === 'delete'
                    && $intento < $maxIntentos
                    && self::esErrorCurlTransitorio($errorMsg)
                ) {
                    Log::warning('anita_bridge.delete_curl_reintento', [
                        'intento' => $intento,
                        'tabla' => $data['tabla'] ?? null,
                        'sistema' => $data['sistema'] ?? null,
                        'mensaje' => $errorMsg,
                    ]);
                    usleep(200000 * $intento);
                    continue;
                }
                break;
            }

            $trimIntento = trim((string) $response);
            // Reintentar con el body crudo: parsearRespuestaLista a veces pierde
            // "failed to open stream" / Permission denied (warnings PHP + []) y el
            // error_lectura queda genérico ("no parseable") → sin reintento el numerador REM falla.
            if (
                $esLectura
                && $intento < $maxIntentos
                && $httpCode < 400
                && $response !== false
                && $trimIntento !== ''
                && (
                    self::esErrorCsvUnloadFaltante(
                        self::parsearRespuestaLista($trimIntento)['error_lectura']
                    )
                    || self::esErrorCsvUnloadFaltante($trimIntento)
                )
            ) {
                // Reintento esperado (colisión cmd_sql / UNLOAD): debug, no warning.
                // El warning del digest queda para el fallo final vía extraerMensajeError.
                Log::debug('anita_bridge.list_csv_faltante_reintento', [
                    'intento' => $intento,
                    'tabla' => $data['tabla'] ?? null,
                    'sistema' => $data['sistema'] ?? null,
                    'acc' => $acc,
                ]);
                usleep(200000 * $intento);
                continue;
            }
            break;
        }

        if ($errorMsg !== null) {
            return json_encode(['Error' => 'Bridge HTTP Anita: '.$errorMsg]);
        }

        // Sin esto un 500/502 con body vacío se devolvía como '[]' en acc=list: indistinguible
        // de "no hay filas" y por lo tanto invisible para quien consume el resultado.
        if ($httpCode >= 400 && in_array($acc, ['list', 'customSql'], true)) {
            return json_encode(['Error' => 'Bridge HTTP Anita: HTTP '.$httpCode.' en '.$acc.' '.($data['tabla'] ?? '?')]);
        }

        $trimResponse = trim((string) $response);
        if ($response === false || $trimResponse === '') {
            // acc=list sin filas: el bridge puede responder vacío; no es error.
            if ($acc === 'list') {
                return '[]';
            }
            // insert/update/delete: body vacío NO confirma persistencia (Informix ocupado /
            // bridge cortado). Se normaliza a [] por compat legacy; quien grabe ctamov debe
            // verificar leyendo de vuelta (AsientoRepository) o exigirFilasAfectadas.
            if (in_array($acc, ['insert', 'insertBatch', 'update', 'delete'], true)) {
                Log::warning('anita_bridge.escritura_body_vacio', [
                    'acc' => $acc,
                    'tabla' => $data['tabla'] ?? null,
                    'sistema' => $data['sistema'] ?? null,
                    'curl_ok' => $response !== false,
                ]);

                return '[]';
            }

            return json_encode(['Error' => 'Bridge HTTP Anita: respuesta vacía']);
        }

        // Quita warnings HTML del bridge y devuelve JSON limpio en consultas.
        // Si el parse detecta error (p. ej. Parse error PHP 5.3), no devolver []:
        // eso hacía que el sync de maestros creyera que Anita no tenía filas.
        if (in_array($acc, ['list', 'customSql'], true)) {
            $parsed = self::parsearRespuestaLista($trimResponse);
            if ($parsed['error_lectura'] !== null && $parsed['filas'] === []) {
                return json_encode(['Error' => $parsed['error_lectura']]);
            }

            return json_encode($parsed['filas']);
        }

        return $response;
    }

    /**
     * @return array{body: string|false, http_code: int, curl_error: ?string}
     */
    private function postBridgeHttp(string $url, string $payload, int $timeout): array
    {
        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => false,
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_POSTFIELDS => $payload,
        ]);
        curl_setopt($curl, CURLOPT_HTTPHEADER, ['Accept: application/json', 'Content-Type: application/json']);
        curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, (int) config('anita.bridge_connect_timeout', 10));
        curl_setopt($curl, CURLOPT_TIMEOUT, max(5, $timeout));
        $response = curl_exec($curl);
        $curlError = curl_errno($curl) ? curl_error($curl) : null;
        $httpCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        return [
            'body' => $response,
            'http_code' => $httpCode,
            'curl_error' => $curlError,
        ];
    }

    /**
     * Corte de transporte: el DELETE puede no haber llegado, o llegó y se perdió la respuesta.
     * En ambos casos reintentar un DELETE es seguro.
     */
    public static function esErrorCurlTransitorio(?string $mensaje): bool
    {
        if ($mensaje === null || trim($mensaje) === '') {
            return false;
        }

        $m = $mensaje;

        return stripos($m, 'Empty reply from server') !== false
            || stripos($m, 'Connection reset by peer') !== false
            || stripos($m, 'Connection timed out') !== false
            || stripos($m, 'Operation timed out') !== false
            || stripos($m, 'Failed to connect') !== false
            || stripos($m, 'Recv failure') !== false
            || stripos($m, 'transfer closed') !== false;
    }

    /**
     * Informix 263 / ISAM 107: la fila está tomada. El INSERT/UPDATE/DELETE no se aplicó.
     */
    public static function esErrorFilaBloqueada(?string $mensaje): bool
    {
        if ($mensaje === null || trim($mensaje) === '') {
            return false;
        }

        $m = mb_strtolower($mensaje);

        return str_contains($m, 'could not lock')
            || str_contains($m, 'record is locked')
            || str_contains($m, 'bloqueado')
            || preg_match('/(^|\D)(-?263|-?107):/', $m) === 1;
    }

    /**
     * true si el bridge no llegó a generar/abrir el CSV del UNLOAD
     * (colisión de cmd_sql, Permission denied al crear .sql, o SQL fallido).
     */
    public static function esErrorCsvUnloadFaltante(?string $mensaje): bool
    {
        if ($mensaje === null || trim($mensaje) === '') {
            return false;
        }

        $m = $mensaje;

        return stripos($m, 'failed to open stream') !== false
            || stripos($m, 'Permission denied') !== false
            || stripos($m, 'UNLOAD no generó el archivo CSV') !== false
            || stripos($m, 'not a valid stream resource') !== false
            || stripos($m, 'INFORMIXSERVER value is not listed') !== false
            || (stripos($m, 'fopen(') !== false && stripos($m, '.csv') !== false)
            || (stripos($m, 'fopen(') !== false && stripos($m, '.sql') !== false);
    }

    /**
     * Quita advertencias PHP del body del bridge (insert/update) sin ocultar errores Informix.
     */
    public static function limpiarRespuestaBridgeEscritura(string $respuesta): string
    {
        $lineas = preg_split('/\R/', $respuesta) ?: [];
        $limpias = [];
        foreach ($lineas as $linea) {
            if (preg_match('/^\s*(?:Warning|Notice|Deprecated|Fatal error)\b/i', $linea)) {
                continue;
            }
            $limpias[] = $linea;
        }

        return trim(implode("\n", $limpias));
    }

    /**
     * Cantidad de filas insert/update/delete reportada por el bridge, o null si no hay mensaje parseable.
     * "[]" / body vacío (HTTP) no confirman filas afectadas.
     */
    public static function extraerFilasAfectadas(?string $respuesta): ?int
    {
        if ($respuesta === null) {
            return null;
        }

        $limpia = self::limpiarRespuestaBridgeEscritura($respuesta);
        if ($limpia === '' || $limpia === '[]' || $limpia === '{}') {
            return null;
        }

        if (preg_match('/(\d+)\s+row\(s\)\s+(?:inserted|updated|deleted)\b/i', $limpia, $m) === 1) {
            return (int) $m[1];
        }

        return null;
    }

    /**
     * Respuesta legacy del bridge en INSERT/UPDATE/DELETE con al menos 1 fila afectada.
     */
    public static function respuestaBridgeEscrituraExitosa(string $respuesta): bool
    {
        $filas = self::extraerFilasAfectadas($respuesta);

        return $filas !== null && $filas >= 1;
    }

    /**
     * Detecta respuesta de lectura Informix (UNLOAD) mezclada en una escritura.
     * Bajo carga el bridge a veces devuelve "N row(s) unloaded." en un INSERT;
     * no confirma persistencia y reintentar el mismo nro/línea dispara Informix 239.
     */
    public static function mensajeRespuestaUnloadEnEscritura(string $respuesta): ?string
    {
        $limpia = self::limpiarRespuestaBridgeEscritura($respuesta);
        if ($limpia === '') {
            return null;
        }

        if (preg_match('/\brow\(s\)\s+unloaded\b/i', $limpia) !== 1) {
            return null;
        }

        // Si también hay inserted/updated/deleted, priorizar el mensaje de escritura.
        if (self::extraerFilasAfectadas($limpia) !== null) {
            return null;
        }

        return 'Respuesta de lectura (unload) en escritura Anita: '.$limpia;
    }

    public static function esTablaInformixAusente(?string $mensaje): bool
    {
        return is_string($mensaje) && str_contains($mensaje, 'is not in the database');
    }

    /**
     * Detecta error en la respuesta del bridge (HTTP o legacy).
     * [] es válido: lista sin filas (consulta) o OK ambiguo en insert/update (bridge legacy/HTTP vacío).
     * Para escrituras que deben impactar filas, usar apiCallEscritura(..., exigirFilasAfectadas: true).
     */
    public static function extraerMensajeError(?string $respuesta): ?string
    {
        if ($respuesta === null) {
            return 'Sin respuesta del bridge Anita';
        }

        $trim = trim($respuesta);
        if ($trim === '') {
            return 'Respuesta vacía del bridge Anita';
        }

        if ($trim === '[]' || $trim === '{}') {
            return null;
        }

        $decoded = json_decode($trim, true);
        if (is_array($decoded)) {
            $msg = '';
            if (isset($decoded['Error']) && (string) $decoded['Error'] !== '') {
                $msg = (string) $decoded['Error'];
            } elseif (isset($decoded['error']) && (string) $decoded['error'] !== '') {
                $msg = (string) $decoded['error'];
            }
            if ($msg !== '') {
                $ifxOut = trim((string) ($decoded['informix_output'] ?? ''));
                if ($ifxOut !== '') {
                    $msg .= ' '.$ifxOut;
                }

                return $msg;
            }

            return null;
        }

        $limpia = self::limpiarRespuestaBridgeEscritura($trim);
        $filas = self::extraerFilasAfectadas($trim);
        if ($filas !== null && $filas >= 1) {
            return null;
        }
        // "0 row(s) updated" no es error genérico (borrado idempotente); quien lo necesite usa exigirFilasAfectadas.
        if ($filas === 0) {
            return null;
        }

        // "N row(s) unloaded" lo evalúa el caller de escritura (insert ctamov); en delete
        // el bridge a veces lo devuelve bajo carga y no debe tumbar la limpieza.

        if (strcasecmp($limpia, 'Error') === 0) {
            return 'Error en ejecución SQL Informix (revise el archivo .ret en el servidor Anita)';
        }

        if (stripos($trim, '<b>warning</b>') !== false
            || stripos($trim, '<b>fatal error</b>') !== false
            || stripos($trim, '<b>parse error</b>') !== false) {
            return strip_tags(html_entity_decode($trim));
        }

        if ($limpia === '' && preg_match('/\b(?:Warning|Notice|Fatal error|Parse error)\b/i', $trim)) {
            // Conservar keywords de fopen/permiso para que el reintento de list los detecte.
            if (self::esErrorCsvUnloadFaltante($trim)) {
                return $trim;
            }

            return 'Advertencia PHP en bridge Anita (actualice apiERP.php en el servidor)';
        }

        if (stripos($limpia, 'error') !== false) {
            return $limpia;
        }

        return null;
    }

    /**
     * Ejecuta escritura en Informix vía bridge y falla si la respuesta indica error.
     *
     * @param  bool  $exigirFilasAfectadas  Si true, rechaza []/vacío y "0 row(s) …" (UPDATE/DELETE deben impactar).
     */
    public function apiCallEscritura(
        array $payload,
        ?string $contexto = null,
        string $logEvento = 'anita_bridge.fallo',
        bool $exigirFilasAfectadas = false,
    ): string {
        if ($contexto === null || $contexto === '') {
            $tabla = $payload['tabla'] ?? 'sql';
            $acc = $payload['acc'] ?? '';
            $contexto = trim($tabla.' '.$acc);
        }

        $errWhere = self::mensajeWhereArmadoInseguro(
            (string) ($payload['acc'] ?? ''),
            (string) ($payload['tabla'] ?? ''),
            (string) ($payload['whereArmado'] ?? ''),
            ! empty($payload['permitir_escritura_masiva']),
        );
        if ($errWhere !== null) {
            Log::error($logEvento, [
                'contexto' => $contexto,
                'tabla' => $payload['tabla'] ?? null,
                'acc' => $payload['acc'] ?? null,
                'mensaje' => $errWhere,
                'whereArmado' => $payload['whereArmado'] ?? null,
            ]);
            throw new \RuntimeException('Error al grabar en Anita ('.$contexto.'): '.$errWhere);
        }

        // insertBatch no se reintenta entero: si cortó a mitad, las filas ya grabadas se duplicarían.
        $accEscritura = strtolower(trim((string) ($payload['acc'] ?? '')));
        $maxIntentosLock = $accEscritura === 'insertbatch'
            ? 1
            : max(1, (int) config('anita.bridge_lock_reintentos', 3));
        $raw = '';
        $err = null;
        for ($intento = 1; $intento <= $maxIntentosLock; $intento++) {
            $raw = (string) $this->apiCall($payload);
            $err = self::extraerMensajeError($raw === '' ? null : $raw);
            if ($err !== null && self::esErrorFilaBloqueada($err) && $intento < $maxIntentosLock) {
                // Reintento esperado: debug. El warning del digest queda para el fallo final.
                Log::debug('anita_bridge.escritura_lock_reintento', [
                    'intento' => $intento,
                    'contexto' => $contexto,
                    'tabla' => $payload['tabla'] ?? null,
                    'acc' => $payload['acc'] ?? null,
                    'mensaje' => $err,
                ]);
                usleep(350000 * $intento);
                continue;
            }
            break;
        }
        if ($err !== null) {
            // $logEvento vacío: el caller registra (p. ej. borraAnitaDeleteSeguro con 206 esperado).
            if ($logEvento !== '') {
                Log::warning($logEvento, [
                    'contexto' => $contexto,
                    'tabla' => $payload['tabla'] ?? null,
                    'acc' => $payload['acc'] ?? null,
                    'mensaje' => $err,
                ]);
            }
            throw new \RuntimeException('Error al grabar en Anita ('.$contexto.'): '.$err);
        }

        if ($exigirFilasAfectadas) {
            $filas = self::extraerFilasAfectadas($raw === '' ? null : $raw);
            if ($filas === null || $filas < 1) {
                $detalle = $filas === 0
                    ? '0 filas afectadas (el WHERE no coincidió o el UPDATE no tuvo efecto)'
                    : 'respuesta sin confirmación de filas afectadas ('.$raw.')';
                if ($logEvento !== '') {
                    Log::warning($logEvento, [
                        'contexto' => $contexto,
                        'tabla' => $payload['tabla'] ?? null,
                        'acc' => $payload['acc'] ?? null,
                        'mensaje' => $detalle,
                        'filas_afectadas' => $filas,
                        'respuesta' => $raw,
                    ]);
                }
                throw new \RuntimeException('Error al grabar en Anita ('.$contexto.'): '.$detalle);
            }
        }

        return $raw;
    }

    /**
     * Normaliza la respuesta JSON de acc=list del bridge a lista de filas (objetos).
     * El bridge HTTP puede devolver un array o un único objeto por fila; el acceso con [0]
     * sobre stdClass provoca "Cannot use object of type stdClass as array".
     *
     * @return list<object>
     */
    /**
     * @return array{filas: list<object>, error_lectura: ?string}
     */
    public static function parsearRespuestaLista(?string $respuesta): array
    {
        if ($respuesta === null) {
            return ['filas' => [], 'error_lectura' => 'Sin respuesta del bridge Anita'];
        }

        $trim = trim($respuesta);
        if ($trim === '' || $trim === '[]') {
            return ['filas' => [], 'error_lectura' => null];
        }

        // Warnings PHP (fopen cmd_sql) antes del JSON: si el SQL no corrió, no tratar como lista vacía.
        if (self::esErrorCsvUnloadFaltante($trim)) {
            return ['filas' => [], 'error_lectura' => $trim];
        }

        $err = self::extraerMensajeError($trim);
        if ($err !== null) {
            return ['filas' => [], 'error_lectura' => $err];
        }

        // Limpiar warnings y tomar el JSON final. No usar regex guloso sobre '[':
        // el texto "[function.fopen]" del Warning se come hasta el [] y rompe el parseo.
        $limpia = trim(self::limpiarRespuestaBridgeEscritura($trim));
        if ($limpia === '' || $limpia === '[]') {
            return ['filas' => [], 'error_lectura' => null];
        }
        if (preg_match('/(\[[\s\S]*\])\s*$/', $limpia, $m)) {
            $limpia = $m[1];
        }

        $decoded = json_decode($limpia, false);
        if ($decoded === null) {
            return ['filas' => [], 'error_lectura' => 'Respuesta Anita no parseable como JSON'];
        }

        if (is_array($decoded)) {
            return ['filas' => array_values($decoded), 'error_lectura' => null];
        }

        if (is_object($decoded)) {
            if (isset($decoded->Error) || isset($decoded->error)) {
                $msg = trim((string) ($decoded->Error ?? $decoded->error ?? 'Error Anita'));

                return ['filas' => [], 'error_lectura' => $msg !== '' ? $msg : 'Error Anita'];
            }

            return ['filas' => [$decoded], 'error_lectura' => null];
        }

        return ['filas' => [], 'error_lectura' => 'Formato de respuesta Anita no reconocido'];
    }

    public static function decodificarListaFilas(?string $respuesta): array
    {
        return self::parsearRespuestaLista($respuesta)['filas'];
    }

    /**
     * Primera fila de una respuesta acc=list, o null si no hay datos.
     */
    public static function primeraFilaLista(?string $respuesta): ?object
    {
        $filas = self::decodificarListaFilas($respuesta);

        return $filas === [] ? null : $filas[0];
    }

    private function usaBridgeHttp(): bool
    {
        $tipo = strtoupper(trim((string) config('anita.bridge_type', config('gastronomia.anita_bridge_type', 'HTTP'))));

        return $tipo === 'HTTP';
    }

    /**
     * Tablas de comprobante: UPDATE/DELETE exige tipo+letra+sucursal+número.
     * Incidente 20/nov/2026: UPDATE venta.ven_impuesto1 sin WHERE de clave.
     *
     * @var list<string>
     */
    private const TABLAS_COMPROBANTE_PK = [
        'venta', 'vengrav', 'vencae', 'venibr', 'comprob', 'compaux',
        'climov', 'stkmov', 'subdiario', 'subhist',
    ];

    /**
     * Rechaza UPDATE/DELETE que puedan barrer la tabla Informix.
     * Devuelve mensaje de error o null si el WHERE es aceptable.
     */
    public static function mensajeWhereArmadoInseguro(
        string $acc,
        string $tabla,
        string $whereArmado,
        bool $permitirEscrituraMasiva = false,
    ): ?string {
        $acc = strtolower(trim($acc));
        if ($acc !== 'update' && $acc !== 'delete') {
            return null;
        }

        if ($permitirEscrituraMasiva) {
            return null;
        }

        $where = trim($whereArmado);
        if ($where === '') {
            return 'UPDATE/DELETE Anita sin whereArmado: prohibido (riesgo de tabla completa)';
        }

        if (! preg_match('/\bwhere\b/i', $where)) {
            return 'UPDATE/DELETE Anita: whereArmado debe incluir WHERE';
        }

        // Quitar ruido WHERE 1=1 … AND … y exigir al menos un col = literal.
        $sinTrivial = preg_replace('/\bwhere\s+1\s*=\s*1\s*(and\s+)?/i', 'WHERE ', $where) ?? $where;
        $sinTrivial = trim($sinTrivial);
        if ($sinTrivial === '' || preg_match('/^\s*where\s*$/i', $sinTrivial)) {
            return 'UPDATE/DELETE Anita: whereArmado solo con WHERE 1=1 (sin clave)';
        }

        if (! preg_match('/\b[a-z_][a-z0-9_]*\s*=\s*(?:\'[^\']*\'|\d+)/i', $sinTrivial)) {
            return 'UPDATE/DELETE Anita: whereArmado sin predicado col=valor';
        }

        $tablaNorm = strtolower(trim($tabla));
        if (in_array($tablaNorm, self::TABLAS_COMPROBANTE_PK, true)) {
            $tieneTipo = (bool) preg_match('/\b\w*_tipo\s*=/i', $where);
            $tieneLetra = (bool) preg_match('/\b\w*_letra\s*=/i', $where);
            $tieneSucursal = (bool) preg_match('/\b\w*_sucursal\s*=/i', $where);
            $tieneNro = (bool) preg_match('/\b\w*_(?:nro|nro_fact)\s*=/i', $where);
            if (! ($tieneTipo && $tieneLetra && $tieneSucursal && $tieneNro)) {
                return 'UPDATE/DELETE Anita en '.$tablaNorm
                    .': whereArmado debe incluir tipo+letra+sucursal+nro (PK de comprobante)';
            }
        }

        return null;
    }

    public function apiCall($data)
    {
        // dd('anita.bridge'.env('ANITA_BRIDGE_TYPE'));
        // dd(env('DB_CONNECTION'));

        $timingActivo = IngresoEgresoGrabacionTimingSupport::activa();
        $t0 = $timingActivo ? microtime(true) : null;

        \App\Support\Ventas\AnitaNumeradorReservaSupport::esperarSiHayReserva();

        try {
            $accGuard = strtolower(trim((string) ($data['acc'] ?? '')));
            if ($accGuard === 'update' || $accGuard === 'delete') {
                $errWhere = self::mensajeWhereArmadoInseguro(
                    $accGuard,
                    (string) ($data['tabla'] ?? ''),
                    (string) ($data['whereArmado'] ?? ''),
                    ! empty($data['permitir_escritura_masiva']),
                );
                if ($errWhere !== null) {
                    Log::error('anita_bridge.escritura_where_inseguro', [
                        'acc' => $accGuard,
                        'tabla' => $data['tabla'] ?? null,
                        'whereArmado' => $data['whereArmado'] ?? null,
                        'mensaje' => $errWhere,
                    ]);

                    return json_encode(['Error' => $errWhere]);
                }
            }

            if ($this->usaBridgeHttp()) {
                return $this->apiCallHttp($data);
            }
            $puertoSsh = config('anita.puerto_ssh');
            $portSSH = ($puertoSsh == null ? '' : '-p '.$puertoSsh);
            $portSCP = ($puertoSsh == null ? '' : '-P '.$puertoSsh);
            $sql = $this->armarSql($data);
            $nomArch = $this->fecha.'.sql';
            $logsDir = storage_path('logs');
            if (! is_dir($logsDir)) {
                File::ensureDirectoryExists($logsDir);
            }
            $pathArch = $logsDir.'/'.$nomArch;
            File::put($logsDir.'/'.$this->fecha.'.sql', $sql);

            shell_exec('scp '.$portSCP.' '.$pathArch.' sergio@'.$this->servidorAnita.':/home/sergio/tmp/'.$nomArch.' > /dev/null');
            shell_exec('ssh '.$portSSH.' sergio@'.$this->servidorAnita.' "cd /usr2/www/htdocs; ./apiERP.php '.config('anita.bdd').' /home/sergio/tmp/'.$nomArch.' '.$this->fecha.' > /dev/null"');
            shell_exec('ssh '.$portSSH.' sergio@'.$this->servidorAnita.' "rm /home/sergio/tmp/'.$nomArch.' > /dev/null"');

            if ($data['acc'] == 'list' || $data['acc'] == 'customSql') {
                $csvPath = $logsDir.'/'.$this->fecha.'.csv';
                $bddPathSsh = rtrim((string) config('anita.bdd_path', ''), '/');
                $bddSsh = (string) config('anita.bdd', 'ventas');
                shell_exec('scp '.$portSCP.' sergio@'.$this->servidorAnita.':'.$bddPathSsh.'/'.$bddSsh.'/'.$this->fecha.'.csv '.$csvPath.' > /dev/null 2>&1');
                shell_exec('ssh '.$portSSH.' sergio@'.$this->servidorAnita.' "cd '.$bddPathSsh.'/'.$bddSsh.'; rm '.$this->fecha.'.csv > /dev/null"');

                if (! is_readable($csvPath)) {
                    if (is_file($logsDir.'/'.$this->fecha.'.sql')) {
                        @unlink($logsDir.'/'.$this->fecha.'.sql');
                    }

                    return json_encode([]);
                }

                $dataArr = [];
                $archivo = fopen($csvPath, 'r');
                $camposArr = explode(',', $data['campos']);
                while ($linea = fgets($archivo)) {
                    $registroAssoc = [];
                    $lineaArr = (explode('|', $linea));
                    foreach ($camposArr as $key => $value) {
                        $nombreAux = explode(' as ', $value);
                        if (count($nombreAux) == 2) {
                            $value = $nombreAux[1];
                        } else {
                            $nombreAux = explode(' AS ', $value);
                            if (count($nombreAux) == 2) {
                                $value = $nombreAux[1];
                            }
                        }
                        $registroAssoc[trim($value)] = $lineaArr[$key];
                    }
                    $dataArr[] = $registroAssoc;
                }
                fclose($archivo);

                @unlink($csvPath);
                @unlink($logsDir.'/'.$this->fecha.'.sql');

                // dd($dataArr);
                return json_encode($dataArr);
            }

            return json_encode([]);
        } finally {
            if ($t0 !== null) {
                IngresoEgresoGrabacionTimingSupport::registrarAnitaCall(
                    is_array($data) ? $data : [],
                    (microtime(true) - $t0) * 1000
                );
            }
        }
    }

    public function armarSql($data)
    {
        $data['where'] = (array_key_exists('where', $data) ? $data['where'] : '');
        $data['campos'] = (array_key_exists('campos', $data) ? $data['campos'] : '');
        $data['tabla'] = (array_key_exists('tabla', $data) ? $data['tabla'] : '');
        $data['whereArmado'] = (array_key_exists('whereArmado', $data) ? $data['whereArmado'] : '');
        $data['orderBy'] = (array_key_exists('orderBy', $data) ? ' ORDER BY '.$data['orderBy'] : '');
        $data['groupBy'] = (array_key_exists('groupBy', $data) ? ' GROUP BY '.$data['groupBy'] : '');
        $data['valores'] = (array_key_exists('valores', $data) ? $data['valores'] : '');

        switch ($data['acc']) {
            case 'list':
                $first = '';
                if (! empty($data['limit'])) {
                    $first = trim((string) $data['limit']).' ';
                }
                $sql = "UNLOAD TO '".$this->fecha.".csv' DELIMITER '|' SELECT ".$first.$data['campos'].' FROM '.$data['tabla'].' '.$data['whereArmado'].' '.$data['groupBy'].' '.$data['orderBy'];
                break;
            case 'insert':
                $sql = 'INSERT INTO '.$data['tabla'].' ('.$data['campos'].') VALUES ('.$data['valores'].')';
                break;
            case 'insertBatch':
                $filas = is_array($data['filas'] ?? null) ? $data['filas'] : [];
                $partes = [];
                foreach ($filas as $valoresFila) {
                    $partes[] = 'INSERT INTO '.$data['tabla'].' ('.$data['campos'].') VALUES ('.$valoresFila.')';
                }
                $sql = implode('; ', $partes);
                break;
            case 'update':
                $sql = 'UPDATE '.$data['tabla'].' SET '.$data['valores'].' '.$data['whereArmado'];
                break;
            case 'delete':
                $sql = 'DELETE FROM '.$data['tabla'].' '.$data['whereArmado'];
                break;
            case 'customSql':
                $sql = "UNLOAD TO '".$this->fecha.".csv' DELIMITER '|' ".$data['customSql'];
                break;
        }
        $sql = trim(preg_replace('/\s\s+/', ' ', $sql));

        return $sql;
    }

    public function obtenerSiguienteNumerador($tabla, $campoId = 'id')
    {
        $id = 1;
        $data = ['acc' => 'list', 'campos' => 'MAX('.$campoId.') AS id', 'tabla' => $tabla];
        $fila = self::primeraFilaLista($this->apiCall($data));
        if ($fila !== null && isset($fila->id) && (string) $fila->id !== '') {
            $id = (int) $fila->id + 1;
        }

        return $id;
    }
}
