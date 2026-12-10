<?php

/**
 * Credenciales Interbanking (OAuth client_credentials + customer_id por índice de empresa).
 * Todas las consultas GET (saldos, movimientos, transferencias) usan el mismo token por empresa
 * (`storage/app/tokeninterbanking_{empresa_id}.json`), renovación preventiva por vigencia y reintento ante HTTP 401.
 *
 * Movimientos (consulta vía Anita, proxy a la API de Interbanking):
 * - Ruta HTTP: GET `{APP_URL}/caja/interbanking/movimientos` (nombre de ruta: `interbanking_movimientos`).
 * - Permiso: `ver-movimientos-cuenta-interbanking`. El usuario debe pertenecer a `empresa_id`.
 * - Query string (todos los nombres en snake_case como en el request de Laravel):
 *   - `empresa_id` (obligatorio): id de empresa; define token OAuth y `customer-id` hacia Interbanking.
 *   - `account_number` (obligatorio): número de cuenta SIB.
 *   - `bank_number` (obligatorio): código BCRA 3 dígitos (ej. `011`).
 *   - `movement_type` (obligatorio): `dia` | `diferidos` | `anteriores` | `zughus`.
 *   - `account_type` (opcional): `CC` (defecto) | `CA`.
 *   - `currency` (opcional): `ARS` (defecto) | `USD`.
 *   - `date_since`, `date_until` (opcional): `Y-m-d`, útiles sobre todo para `anteriores` / `zughus`.
 *   - `limit` (opcional, 1–500), `page` (opcional, desde 0).
 * - Respuesta JSON: `ok`, `general_data`, `movements_detail`, `error`.
 * - Desde PHP: `app(InterbankingService::class)->leeMovimientos($empresaId, $accountNumber, $movementType, ['bank_number' => '011', ...])`.
 * - API externa llamada por el servicio: `GET https://api-gw.interbanking.com.ar/api/prod/v2/accounts/{account-number}/movements/{movement-type}` (OpenAPI Movimientos).
 *
 * Movimientos persistidos (base local + sincronización desde la API):
 * - Listado: GET `{APP_URL}/caja/interbanking/movimientos-persistidos` — permiso `listar-interbanking-movimientos-persistidos`.
 * - Sincronizar: POST `{APP_URL}/caja/interbanking/movimientos-persistidos/sincronizar` — permiso `sincronizar-interbanking-movimientos`.
 *
 * Transferencias / comprobantes (consulta vía Anita, proxy a la API de Interbanking):
 * - Ruta HTTP: GET `{APP_URL}/caja/interbanking/transferencias` (nombre de ruta: `interbanking_transferencias`).
 * - Permiso: `ver-transferencias-cuenta-interbanking`. El usuario debe pertenecer a `empresa_id`.
 * - Query string (snake_case):
 *   - `empresa_id` (obligatorio): token OAuth y `customer-id`.
 *   - `date_since`, `date_until` (opcional): `Y-m-d` (máx. 60 días por consulta en la API).
 *   - Filtros opcionales débito: `debit_account_number`, `debit_account_type` (`CC`|`CA`), `debit_bank_number` (3 dígitos), `debit_currency` (`ARS`|`USD`).
 *   - Filtros opcionales crédito: `credit_account_number`, `credit_account_type`, `credit_bank_number`, `credit_currency`.
 *   - `limit` (opcional, 1–500), `page` (opcional, desde 0).
 * - Respuesta JSON: `ok`, `general_data`, `transfers`, `error`.
 * - Desde PHP: `app(InterbankingService::class)->leeTransferencias($empresaId, ['date_since' => '2026-01-01', ...])`.
 * - API externa: `GET https://api-gw.interbanking.com.ar/api/prod/v1/transfers/vouchers` (Transferencias v1.09).
 * - Cada consulta exitosa persiste/actualiza filas en `interbanking_transferencia` (dedupe por hash).
 *
 * Transferencias persistidas (listado + sincronización masiva):
 * - Listado: GET `{APP_URL}/caja/interbanking/transferencias-persistidas` — permiso `listar-interbanking-transferencias-persistidas`.
 * - Sincronizar: POST `{APP_URL}/caja/interbanking/transferencias-persistidas/sincronizar` — permiso `sincronizar-interbanking-transferencias`.
 * - Automático (scheduler): `php artisan interbanking:persistir-transferencias`
 *   - Lunes a viernes (no feriados): cada hora, ventana 14 días incluyendo hoy.
 *   - Sábados, domingos y feriados: una vez al día (08:00), ventana 60 días incluyendo hoy.
 *   - Feriados: tabla `feriado` (configuración). Requiere `php artisan schedule:run` en cron.
 *
 * Movimientos persistidos — sincronización automática:
 * - Automático (scheduler): `php artisan interbanking:persistir-movimientos`
 *   - Diario 07:30, ventana configurable (`INTERBANKING_MOVIMIENTOS_SYNC_DIAS`, default 14).
 *   - Por cada cuenta de caja con `cuenta_interbanking` en empresas con `customer_id` configurado.
 *   - Consulta API `anteriores` (rango) + `dia` (movimientos del día).
 *
 * Transferencia a CBU (Confección de Transferencias):
 * - PHP: `app(InterbankingService::class)->crearTransferenciaACbu($empresaId, […])`.
 * - Auth distinta a consultas: `grant_type=password` + Operador API
 *   (`INTERBANKING_OPERADOR_*`, scope `INTERBANKING_CONFECCION_SCOPE`).
 * - OP / I-E → `POST …/v2/transfers/confection/supplier`
 * - Retiro juego / terceros → `POST …/v2/transfers/confection/third-party`
 * - Seguimiento: `GET …/v1/transfers/asynchronous-process/{idProceso}`
 */

// Salida HTTPS (Crown/AGG sin internet directo: mismo proxy que padrón ARCA).
$proxy = [
    'proxy_host' => (string) env('INTERBANKING_PROXY_HOST', env('ARCA_PADRON_PROXY_HOST', '')),
    'proxy_port' => (int) env('INTERBANKING_PROXY_PORT', env('ARCA_PADRON_PROXY_PORT', 3128)),
    'proxy_user' => (string) env('INTERBANKING_PROXY_USER', env('ARCA_PADRON_PROXY_USER', '')),
    'proxy_password' => (string) env('INTERBANKING_PROXY_PASSWORD', env('ARCA_PADRON_PROXY_PASSWORD', '')),
];

// Confección de Transferencias (portal Interbanking).
$apiProdBase = rtrim((string) env(
    'INTERBANKING_API_BASE',
    'https://api-gw.interbanking.com.ar/api/prod'
), '/');
$transferenciaCbu = [
    // Compat: URL única (si está seteada pisa el mapa por tipo).
    'transferencia_cbu_url' => (string) env('INTERBANKING_TRANSFERENCIA_CBU_URL', ''),
    'transferencia_confection_urls' => [
        'supplier' => (string) env(
            'INTERBANKING_TRANSFERENCIA_SUPPLIER_URL',
            $apiProdBase.'/v2/transfers/confection/supplier'
        ),
        'third-party' => (string) env(
            'INTERBANKING_TRANSFERENCIA_THIRD_PARTY_URL',
            $apiProdBase.'/v2/transfers/confection/third-party'
        ),
        'own-account' => (string) env(
            'INTERBANKING_TRANSFERENCIA_OWN_ACCOUNT_URL',
            $apiProdBase.'/v2/transfers/confection/own-account'
        ),
        'salary' => (string) env(
            'INTERBANKING_TRANSFERENCIA_SALARY_URL',
            $apiProdBase.'/v2/transfers/confection/salary'
        ),
    ],
    'transferencia_proceso_async_url' => (string) env(
        'INTERBANKING_TRANSFERENCIA_PROCESO_ASYNC_URL',
        $apiProdBase.'/v1/transfers/asynchronous-process'
    ),
    'operador_api_clave_sistema' => (string) env('INTERBANKING_OPERADOR_CLAVE_SISTEMA', ''),
    'operador_api_usuario' => (string) env('INTERBANKING_OPERADOR_USUARIO', ''),
    'operador_api_password' => (string) env('INTERBANKING_OPERADOR_PASSWORD', ''),
    'confeccion_scope' => (string) env('INTERBANKING_CONFECCION_SCOPE', 'confeccion-transferencias'),
];

switch (strtoupper(config('app.empresa'))) {
    case 'AGG':
        return array_merge([
            'client_id' => ['Qvj6P92Oi9Oyq1GGrCRftf4yXcheLmiigHUB', '6UyawCF9sxlI07NIjbUJded2333ULKtGiDUW', 'ohLciTIWzAgaNui7XbRH1wznR50PqepBYfhp'],
            'client_secret' => ['IKIybgzcoOIteljkZJBvl9YER2ihPBeq06ms', 'Rf13czG6uDolPtN60dSZHZUldaPk7MGICL36', 'QCOOkdzAzwUgLB1esv5XmDCrlG7DSrjJVoMF'],
            'customer_id' => ['X36888A', 'X36688A', 'C25656A'],
            'movimientos_sync_dias_ventana' => (int) env('INTERBANKING_MOVIMIENTOS_SYNC_DIAS', 14),
            // Reintentos diurnos (Macro publica tarde): ventana corta para no martillar la API.
            'movimientos_sync_dias_reintento' => (int) env('INTERBANKING_MOVIMIENTOS_SYNC_DIAS_REINTENTO', 3),
            // CBU cuenta origen default (Anita p-pagoxbanco / Biyemas)
            'archivo_pago_cbu_origen' => (string) env(
                'INTERBANKING_ARCHIVO_PAGO_CBU_ORIGEN',
                '2850651330094012507151'
            ),
        ], $proxy, $transferenciaCbu);
    case 'CROWN':
        // Solo empresa_id=1 (Emprendimientos Crown SA). Índice 0 en los arrays.
        return array_merge([
            'client_id' => ['xvkR97tiIclCRO9efVqDcfv35KXkKt4MSLp2'],
            'client_secret' => ['wZWvhSDFk57doHFmfOuodguA9rqX96E6Dgln'],
            'customer_id' => ['X23148A'],
            'movimientos_sync_dias_ventana' => (int) env('INTERBANKING_MOVIMIENTOS_SYNC_DIAS', 14),
            'movimientos_sync_dias_reintento' => (int) env('INTERBANKING_MOVIMIENTOS_SYNC_DIAS_REINTENTO', 3),
            // Macro CTA.CTE. 071080/1 (empresa 1)
            'archivo_pago_cbu_origen' => (string) env(
                'INTERBANKING_ARCHIVO_PAGO_CBU_ORIGEN',
                '2850665030049487108019'
            ),
        ], $proxy, $transferenciaCbu);
}

return array_merge([
    'client_id' => [],
    'client_secret' => [],
    'customer_id' => [],
    'movimientos_sync_dias_ventana' => (int) env('INTERBANKING_MOVIMIENTOS_SYNC_DIAS', 14),
    'movimientos_sync_dias_reintento' => (int) env('INTERBANKING_MOVIMIENTOS_SYNC_DIAS_REINTENTO', 3),
    'archivo_pago_cbu_origen' => (string) env('INTERBANKING_ARCHIVO_PAGO_CBU_ORIGEN', ''),
], $proxy, $transferenciaCbu);
