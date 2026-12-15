<?php

namespace App\Services\Caja;

use App\Models\Caja\Cuentacaja;
use App\Models\Caja\InterbankingMovimiento;
use App\Support\Caja\InterbankingCuentacajaParametrosSupport;
use Carbon\Carbon;
use Throwable;

class InterbankingMovimientoPersistenciaService
{
    /**
     * Identificador estable por fila API para upsert (evita duplicados al re-sincronizar).
     *
     * `$ocurrencia` distingue réplicas idénticas del mismo día (mismo importe / voucher 0 /
     * mismo código IB) que la API de Interbanking no identifica con un id propio.
     * La ocurrencia 0 conserva el hash histórico para no romper filas ya persistidas.
     */
    public function dedupeHash(
        int $empresaId,
        string $accountNumber,
        string $bankNumber,
        string $currency,
        string $movementType,
        array $m,
        int $ocurrencia = 0
    ): string {
        $payload = $this->dedupePayloadBase(
            $empresaId,
            $accountNumber,
            $bankNumber,
            $currency,
            $movementType,
            $m
        );

        if ($ocurrencia > 0) {
            $payload .= '|occ|'.$ocurrencia;
        }

        return hash('sha256', $payload);
    }

    /**
     * Clave de negocio sin índice de réplica (compartida entre páginas del mismo sync).
     *
     * @param  array<string, mixed>  $m
     */
    public function dedupePayloadBase(
        int $empresaId,
        string $accountNumber,
        string $bankNumber,
        string $currency,
        string $movementType,
        array $m
    ): string {
        $processDate = isset($m['process_date']) ? (string) $m['process_date'] : '';
        $voucher = array_key_exists('voucher_number', $m) && $m['voucher_number'] !== null
            ? (string) $m['voucher_number'] : '';
        $opIb = isset($m['operation_code_ib']) ? (string) $m['operation_code_ib'] : '';
        $amount = isset($m['amount']) ? (string) $m['amount'] : '';
        $dc = isset($m['debit_credit_type']) ? (string) $m['debit_credit_type'] : '';
        $cbu = isset($m['account_cbu']) ? (string) $m['account_cbu'] : '';

        return implode('|', [
            $empresaId,
            $accountNumber,
            $bankNumber,
            $currency,
            $movementType,
            $processDate,
            $voucher,
            $opIb,
            $amount,
            $dc,
            $cbu,
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $filasApi
     * @param  array<string, int>|null  $contadorOcurrencias  Contador por payload base; se reusa entre páginas.
     */
    public function persistirLote(
        int $empresaId,
        string $bankNumber,
        string $accountNumber,
        string $accountType,
        string $currency,
        string $movementType,
        array $filasApi,
        ?Carbon $syncedAt = null,
        bool $omitirValidacionCierre = false,
        ?array &$contadorOcurrencias = null
    ): int {
        // Flag legado: traer/persistir extracto no contabiliza; el cierre aplica al generar gastos.
        unset($omitirValidacionCierre);
        $syncedAt = $syncedAt ?? now();
        $guardados = 0;
        $contadorLocal = $contadorOcurrencias ?? [];

        foreach ($filasApi as $m) {
            if (! is_array($m)) {
                continue;
            }

            $processDate = null;
            if (! empty($m['process_date'])) {
                try {
                    $processDate = Carbon::parse($m['process_date']);
                } catch (Throwable) {
                    $processDate = null;
                }
            }

            $base = $this->dedupePayloadBase(
                $empresaId,
                $accountNumber,
                $bankNumber,
                $currency,
                $movementType,
                $m
            );
            $ocurrencia = (int) ($contadorLocal[$base] ?? 0);
            $contadorLocal[$base] = $ocurrencia + 1;
            $hash = $this->dedupeHash(
                $empresaId,
                $accountNumber,
                $bankNumber,
                $currency,
                $movementType,
                $m,
                $ocurrencia
            );

            InterbankingMovimiento::updateOrCreate(
                ['dedupe_hash' => $hash],
                [
                    'empresa_id' => $empresaId,
                    'bank_number' => $bankNumber,
                    'account_number' => $accountNumber,
                    'account_type' => $accountType !== '' ? $accountType : 'CC',
                    'currency' => $currency,
                    'movement_type' => $movementType,
                    'process_date' => $processDate,
                    'debit_credit_type' => strtoupper(substr((string) ($m['debit_credit_type'] ?? ''), 0, 1)),
                    'amount' => $m['amount'] ?? 0,
                    'operation_code_ib' => $m['operation_code_ib'] ?? null,
                    'operation_code_bank' => $m['operation_code_bank'] ?? null,
                    'code_description_ib' => $m['code_description_ib'] ?? null,
                    'code_description_bank' => $m['code_description_bank'] ?? null,
                    'customer_cuit' => $m['customer_cuit'] ?? null,
                    'depositor_code' => $m['depositor_code'] ?? null,
                    'depositor_description' => $m['depositor_description'] ?? null,
                    'voucher_number' => $m['voucher_number'] ?? null,
                    'account_cbu' => $m['account_cbu'] ?? null,
                    'grouping_code_ib' => $m['grouping_code_ib'] ?? null,
                    'branch_office_activity' => $m['branch_office_activity'] ?? null,
                    'synced_at' => $syncedAt,
                ]
            );
            $guardados++;
        }

        if ($contadorOcurrencias !== null) {
            $contadorOcurrencias = $contadorLocal;
        }

        return $guardados;
    }

    /**
     * Descarga todas las páginas disponibles de la API y persiste (hasta límite de páginas).
     *
     * @return array{ok: bool, filas_guardadas: int, paginas: int, error: string|null}
     */
    public function sincronizarDesdeApi(
        InterbankingService $interbankingService,
        int $empresaId,
        string $accountNumber,
        string $bankNumber,
        string $accountType,
        string $currency,
        string $movementType,
        ?string $dateSince,
        ?string $dateUntil,
        int $pageSize = 200,
        int $maxPaginas = 80,
        bool $omitirValidacionCierre = false
    ): array {
        // Sincronizar IB no contabiliza; el cierre aplica al generar gastos.
        $omitirValidacionCierre = true;

        $pageSize = max(1, min(500, $pageSize));
        $filasTotales = 0;
        $paginas = 0;
        $syncedAt = now();
        // Misma clave base en páginas distintas: seguir el índice de réplica (no resetear a 0).
        $contadorOcurrencias = [];

        for ($page = 0; $page < $maxPaginas; $page++) {
            $res = $interbankingService->leeMovimientos($empresaId, $accountNumber, $movementType, [
                'bank_number' => $bankNumber,
                'account_type' => $accountType,
                'currency' => $currency,
                'date_since' => $dateSince,
                'date_until' => $dateUntil,
                'limit' => $pageSize,
                'page' => $page,
            ]);

            if (empty($res['ok'])) {
                return [
                    'ok' => false,
                    'filas_guardadas' => $filasTotales,
                    'paginas' => $paginas,
                    'error' => $res['error'] ?? 'Error desconocido al consultar la API.',
                ];
            }

            $filas = $res['movements_detail'] ?? [];
            if (! is_array($filas) || $filas === []) {
                break;
            }

            $filasTotales += $this->persistirLote(
                $empresaId,
                $bankNumber,
                $accountNumber,
                $accountType,
                $currency,
                $movementType,
                $filas,
                $syncedAt,
                $omitirValidacionCierre,
                $contadorOcurrencias
            );
            $paginas++;

            $gen = $res['general_data'] ?? null;
            $totalRows = is_array($gen) && isset($gen['total_rows']) ? (int) $gen['total_rows'] : null;
            if ($totalRows !== null && ($page + 1) * $pageSize >= $totalRows) {
                break;
            }

            if (count($filas) < $pageSize) {
                break;
            }
        }

        return [
            'ok' => true,
            'filas_guardadas' => $filasTotales,
            'paginas' => $paginas,
            'error' => null,
        ];
    }

    /**
     * Sincroniza movimientos de todas las cuentas de caja con Interbanking de una empresa.
     * Banco / tipo / moneda salen de cada cuentacaja (no del formulario).
     *
     * @return array{
     *   ok: bool,
     *   cuentas_procesadas: int,
     *   filas_guardadas: int,
     *   paginas: int,
     *   errores: array<string, string>,
     *   error: string|null
     * }
     */
    public function sincronizarCuentasEmpresa(
        InterbankingService $interbankingService,
        int $empresaId,
        string $movementType,
        ?string $dateSince = null,
        ?string $dateUntil = null,
        int $pageSize = 200,
        int $maxPaginas = 80
    ): array {
        $cuentas = Cuentacaja::query()
            ->paraEmpresa($empresaId)
            ->whereNotNull('cuenta_interbanking')
            ->where('cuenta_interbanking', '!=', '')
            ->with(['bancos', 'monedas'])
            ->orderBy('codigo')
            ->get();

        if ($cuentas->isEmpty()) {
            return [
                'ok' => false,
                'cuentas_procesadas' => 0,
                'filas_guardadas' => 0,
                'paginas' => 0,
                'errores' => [],
                'error' => 'La empresa no tiene cuentas de caja con cuenta Interbanking configurada.',
            ];
        }

        $cuentasProcesadas = 0;
        $filasTotales = 0;
        $paginasTotales = 0;
        $errores = [];

        foreach ($cuentas as $cuenta) {
            $accountNumber = trim((string) ($cuenta->cuenta_interbanking ?? ''));
            if ($accountNumber === '') {
                continue;
            }

            $params = InterbankingCuentacajaParametrosSupport::parametrosApiDesdeCuentacaja($cuenta, $empresaId);
            if ($params === null) {
                $errores[$empresaId.':'.$cuenta->codigo] = 'Sin código de banco para sincronizar movimientos.';

                continue;
            }

            $resultado = $this->sincronizarDesdeApi(
                $interbankingService,
                $empresaId,
                $accountNumber,
                $params['bank_number'],
                $params['account_type'],
                $params['currency'],
                $movementType,
                $dateSince,
                $dateUntil,
                $pageSize,
                $maxPaginas,
                true
            );

            $clave = $empresaId.':'.$cuenta->codigo;
            if (! empty($resultado['ok'])) {
                $cuentasProcesadas++;
                $filasTotales += (int) ($resultado['filas_guardadas'] ?? 0);
                $paginasTotales += (int) ($resultado['paginas'] ?? 0);
            } else {
                $errores[$clave] = $resultado['error'] ?? 'Error al sincronizar movimientos.';
            }
        }

        $ok = $cuentasProcesadas > 0;
        $errorResumen = null;
        if (! $ok) {
            $errorResumen = $errores === []
                ? 'No se pudo sincronizar ninguna cuenta.'
                : implode(' | ', array_slice(array_values($errores), 0, 5));
        }

        return [
            'ok' => $ok,
            'cuentas_procesadas' => $cuentasProcesadas,
            'filas_guardadas' => $filasTotales,
            'paginas' => $paginasTotales,
            'errores' => $errores,
            'error' => $errorResumen,
        ];
    }

    /**
     * Sincroniza movimientos de todas las cuentas de caja con Interbanking configurado
     * para cada empresa con `customer_id` en config.
     *
     * @return array{ok: bool, cuentas_procesadas: int, filas_guardadas: int, errores: array<string, string>}
     */
    public function sincronizarEmpresasConfiguradas(
        InterbankingService $interbankingService,
        int $diasVentana = 14
    ): array {
        $customerIds = config('interbanking.customer_id');
        if (! is_array($customerIds) || $customerIds === []) {
            return [
                'ok' => false,
                'cuentas_procesadas' => 0,
                'filas_guardadas' => 0,
                'errores' => ['0' => 'interbanking.customer_id no configurado.'],
            ];
        }

        [$dateSince, $dateUntil] = $this->rangoFechasSincronizacion($diasVentana);

        $cuentasProcesadas = 0;
        $filasTotales = 0;
        $errores = [];

        foreach ($customerIds as $idx => $_customerId) {
            $empresaId = (int) $idx + 1;

            $cuentas = Cuentacaja::query()
                ->paraEmpresa($empresaId)
                ->whereNotNull('cuenta_interbanking')
                ->where('cuenta_interbanking', '!=', '')
                ->with(['bancos', 'monedas'])
                ->get();

            foreach ($cuentas as $cuenta) {
                $accountNumber = trim((string) ($cuenta->cuenta_interbanking ?? ''));
                if ($accountNumber === '') {
                    continue;
                }

                $params = InterbankingCuentacajaParametrosSupport::parametrosApiDesdeCuentacaja($cuenta, $empresaId);
                if ($params === null) {
                    $errores[$empresaId.':'.$cuenta->codigo] = 'Sin código de banco para sincronizar movimientos.';

                    continue;
                }

                $clave = $empresaId.':'.$cuenta->codigo;
                $filasCuenta = 0;
                $okAlguno = false;
                $mensajesError = [];

                $resultadoAnteriores = $this->sincronizarDesdeApi(
                    $interbankingService,
                    $empresaId,
                    $accountNumber,
                    $params['bank_number'],
                    $params['account_type'],
                    $params['currency'],
                    'anteriores',
                    $dateSince,
                    $dateUntil,
                    200,
                    80,
                    true
                );

                if (! empty($resultadoAnteriores['ok'])) {
                    $okAlguno = true;
                    $filasCuenta += (int) ($resultadoAnteriores['filas_guardadas'] ?? 0);
                } else {
                    $mensajesError[] = $resultadoAnteriores['error'] ?? 'Error al sincronizar movimientos anteriores.';
                }

                $resultadoDia = $this->sincronizarDesdeApi(
                    $interbankingService,
                    $empresaId,
                    $accountNumber,
                    $params['bank_number'],
                    $params['account_type'],
                    $params['currency'],
                    'dia',
                    null,
                    null,
                    200,
                    80,
                    true
                );

                if (! empty($resultadoDia['ok'])) {
                    $okAlguno = true;
                    $filasCuenta += (int) ($resultadoDia['filas_guardadas'] ?? 0);
                } else {
                    $mensajesError[] = $resultadoDia['error'] ?? 'Error al sincronizar movimientos del día.';
                }

                if ($okAlguno) {
                    $cuentasProcesadas++;
                    $filasTotales += $filasCuenta;
                } else {
                    $errores[$clave] = implode(' / ', array_filter($mensajesError));
                }
            }
        }

        return [
            'ok' => $errores === [],
            'cuentas_procesadas' => $cuentasProcesadas,
            'filas_guardadas' => $filasTotales,
            'errores' => $errores,
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function rangoFechasSincronizacion(int $diasVentana): array
    {
        $diasVentana = max(1, min(60, $diasVentana));
        $dateUntil = Carbon::today();
        $dateSince = $dateUntil->copy()->subDays($diasVentana - 1);

        return [$dateSince->toDateString(), $dateUntil->toDateString()];
    }
}
