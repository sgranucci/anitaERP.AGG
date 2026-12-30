<?php

namespace App\Support\Contable;

use App\Support\Database\DbContencionSupport;
use App\Support\Database\TransaccionServidorSupport;
use Carbon\Carbon;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Aplica deltas sobre cuentacontable_saldo_mes (agregado mensual por moneda origen).
 *
 * - monto / monto_local: neto firmado (debe +, haber −).
 * - debe / haber (+ _local): brutos del mes (para Balance SyS por períodos).
 */
class CuentacontableSaldoMesSupport
{
    public static function observerHabilitado(): bool
    {
        return (bool) config('contable.saldos_cuenta_mes.observer_habilitado', false);
    }

    public static function monedaLocalId(): int
    {
        return (int) config('contable.saldos_cuenta_mes.moneda_local_id', 1);
    }

    /**
     * Alta (+1) o baja (−1) de un movimiento firmado sobre el agregado mensual.
     *
     * @param  array{
     *   empresa_id: int|null,
     *   cuentacontable_id: int|null,
     *   centrocosto_id: int|null,
     *   fecha: mixed,
     *   moneda_id: int|null,
     *   monto: float,
     *   cotizacion: float|null
     * }  $contexto
     */
    public static function aplicarMovimiento(array $contexto, float $signedMonto, int $factor = 1): void
    {
        if (! self::observerHabilitado() || abs($signedMonto) < 1e-9 || $factor === 0) {
            return;
        }

        $factor = $factor >= 0 ? 1 : -1;
        $deltaNeto = $signedMonto * $factor;
        $deltaDebe = ($signedMonto > 0 ? $signedMonto : 0.0) * $factor;
        $deltaHaber = ($signedMonto < 0 ? abs($signedMonto) : 0.0) * $factor;

        $monedaId = (int) ($contexto['moneda_id'] ?? 0);
        $deltaLocal = self::convertirMontoLocal($signedMonto, $monedaId, $contexto['cotizacion'] ?? null) * $factor;
        $deltaDebeLocal = ($signedMonto > 0
            ? self::convertirMontoLocal($signedMonto, $monedaId, $contexto['cotizacion'] ?? null)
            : 0.0) * $factor;
        $deltaHaberLocal = ($signedMonto < 0
            ? abs(self::convertirMontoLocal($signedMonto, $monedaId, $contexto['cotizacion'] ?? null))
            : 0.0) * $factor;

        self::aplicarDeltas(
            $contexto,
            $deltaNeto,
            $deltaLocal,
            $deltaDebe,
            $deltaHaber,
            $deltaDebeLocal,
            $deltaHaberLocal,
        );
    }

    /**
     * @param  array{
     *   empresa_id: int|null,
     *   cuentacontable_id: int|null,
     *   centrocosto_id: int|null,
     *   fecha: mixed,
     *   moneda_id: int|null,
     *   monto: float,
     *   cotizacion: float|null
     * }  $contexto
     *
     * @deprecated Preferir aplicarMovimiento() para mantener debe/haber brutos.
     */
    public static function aplicarDelta(array $contexto, float $deltaMonto): void
    {
        if (abs($deltaMonto) < 1e-9) {
            return;
        }

        // Compat: tratar el delta como un movimiento completo (alta o baja neta).
        self::aplicarMovimiento($contexto, $deltaMonto, 1);
    }

    /**
     * @param  array{
     *   empresa_id: int|null,
     *   cuentacontable_id: int|null,
     *   centrocosto_id: int|null,
     *   fecha: mixed,
     *   moneda_id: int|null,
     *   monto?: float,
     *   cotizacion?: float|null
     * }  $contexto
     */
    public static function aplicarDeltas(
        array $contexto,
        float $deltaNeto,
        float $deltaLocal,
        float $deltaDebe,
        float $deltaHaber,
        float $deltaDebeLocal,
        float $deltaHaberLocal,
    ): void {
        if (! self::observerHabilitado()) {
            return;
        }

        if (
            abs($deltaNeto) < 1e-9
            && abs($deltaLocal) < 1e-9
            && abs($deltaDebe) < 1e-9
            && abs($deltaHaber) < 1e-9
            && abs($deltaDebeLocal) < 1e-9
            && abs($deltaHaberLocal) < 1e-9
        ) {
            return;
        }

        $empresaId = (int) ($contexto['empresa_id'] ?? 0);
        $cuentaId = (int) ($contexto['cuentacontable_id'] ?? 0);
        $monedaId = (int) ($contexto['moneda_id'] ?? 0);
        $anioMes = self::anioMesDesdeFecha($contexto['fecha'] ?? null);

        if ($empresaId <= 0 || $cuentaId <= 0 || $monedaId <= 0 || $anioMes <= 0) {
            return;
        }

        $centrocostoId = self::normalizarCentrocostoId($contexto['centrocosto_id'] ?? null);

        $aplicar = function () use (
            $empresaId,
            $cuentaId,
            $centrocostoId,
            $anioMes,
            $monedaId,
            $deltaNeto,
            $deltaLocal,
            $deltaDebe,
            $deltaHaber,
            $deltaDebeLocal,
            $deltaHaberLocal,
        ): void {
            self::aplicarEnConexion(
                DB::connection(),
                $empresaId,
                $cuentaId,
                $centrocostoId,
                $anioMes,
                $monedaId,
                $deltaNeto,
                $deltaLocal,
                $deltaDebe,
                $deltaHaber,
                $deltaDebeLocal,
                $deltaHaberLocal,
            );
        };

        // Dentro de la contabilización el saldo va en la misma transacción que el
        // asiento. No se abre otra: en MariaDB un choque 1020 aborta toda la
        // transacción del servidor. Si se traga, el asiento desaparece y el
        // comprobante sigue (FK de asiento_id, comprobante 32502).
        if (DB::connection()->transactionLevel() > 0) {
            $aplicar();

            return;
        }

        try {
            self::reintentarEnTransaccionPropia($aplicar);
        } catch (Throwable $e) {
            Log::error('CuentacontableSaldoMesSupport delta error', [
                'empresa_id' => $empresaId,
                'cuentacontable_id' => $cuentaId,
                'anio_mes' => $anioMes,
                'moneda_id' => $monedaId,
                'delta' => $deltaNeto,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Solo cuando no hay transacción de un comprobante arriba.
     * Acá un rollback no se lleva un asiento sin commitear.
     *
     * @param  callable(): void  $aplicar
     */
    private static function reintentarEnTransaccionPropia(callable $aplicar): void
    {
        $esperaMs = 40;
        for ($intento = 1; $intento <= 4; $intento++) {
            try {
                DB::transaction($aplicar);

                return;
            } catch (Throwable $e) {
                $reintentar = $intento < 4 && (
                    DbContencionSupport::esErrorReintentable($e)
                    || TransaccionServidorSupport::esConflictoSnapshot($e)
                );
                if (! $reintentar) {
                    throw $e;
                }
                usleep($esperaMs * 1000);
                $esperaMs = min(500, $esperaMs * 2);
            }
        }
    }

    private static function aplicarEnConexion(
        Connection $conn,
        int $empresaId,
        int $cuentaId,
        ?int $centrocostoId,
        int $anioMes,
        int $monedaId,
        float $deltaNeto,
        float $deltaLocal,
        float $deltaDebe,
        float $deltaHaber,
        float $deltaDebeLocal,
        float $deltaHaberLocal,
    ): void {
        // Incremento en el motor: no se lee el saldo para volver a grabarlo.
        // MariaDB 11.8, con snapshot isolation, aborta con 1020 un UPDATE de un
        // renglón cambiado después del snapshot de la TX (la OP ya leyó antes
        // del asiento). En ese UPDATE se apaga el chequeo solo para esa
        // sentencia: la otra grabación espera el lock y suma sobre el valor
        // ya confirmado. El resto de la transacción sigue en REPEATABLE READ.
        if (self::incrementarAtomico(
            $conn,
            $empresaId,
            $cuentaId,
            $centrocostoId,
            $anioMes,
            $monedaId,
            $deltaNeto,
            $deltaLocal,
            $deltaDebe,
            $deltaHaber,
            $deltaDebeLocal,
            $deltaHaberLocal,
        ) > 0) {
            return;
        }

        self::conCandadoDeGrano(
            $conn,
            $empresaId,
            $cuentaId,
            $centrocostoId,
            $anioMes,
            $monedaId,
            function () use (
                $conn,
                $empresaId,
                $cuentaId,
                $centrocostoId,
                $anioMes,
                $monedaId,
                $deltaNeto,
                $deltaLocal,
                $deltaDebe,
                $deltaHaber,
                $deltaDebeLocal,
                $deltaHaberLocal,
            ): void {
                if (self::incrementarAtomico(
                    $conn,
                    $empresaId,
                    $cuentaId,
                    $centrocostoId,
                    $anioMes,
                    $monedaId,
                    $deltaNeto,
                    $deltaLocal,
                    $deltaDebe,
                    $deltaHaber,
                    $deltaDebeLocal,
                    $deltaHaberLocal,
                ) > 0) {
                    return;
                }

                try {
                    self::insertarGrano(
                        $conn,
                        $empresaId,
                        $cuentaId,
                        $centrocostoId,
                        $anioMes,
                        $monedaId,
                        $deltaNeto,
                        $deltaLocal,
                        $deltaDebe,
                        $deltaHaber,
                        $deltaDebeLocal,
                        $deltaHaberLocal,
                    );
                } catch (Throwable $e) {
                    if (! DbContencionSupport::esViolacionUnicidad($e, 'cuentacontable_saldo_mes', 'uk_ctasaldmes_grano')) {
                        throw $e;
                    }

                    if (self::incrementarAtomico(
                        $conn,
                        $empresaId,
                        $cuentaId,
                        $centrocostoId,
                        $anioMes,
                        $monedaId,
                        $deltaNeto,
                        $deltaLocal,
                        $deltaDebe,
                        $deltaHaber,
                        $deltaDebeLocal,
                        $deltaHaberLocal,
                    ) <= 0) {
                        throw $e;
                    }
                }
            },
        );
    }

    private static function incrementarAtomico(
        Connection $conn,
        int $empresaId,
        int $cuentaId,
        ?int $centrocostoId,
        int $anioMes,
        int $monedaId,
        float $deltaNeto,
        float $deltaLocal,
        float $deltaDebe,
        float $deltaHaber,
        float $deltaDebeLocal,
        float $deltaHaberLocal,
    ): int {
        $sql = 'UPDATE cuentacontable_saldo_mes SET '
            .'debe = debe + '.self::decimalSql($deltaDebe)
            .', haber = haber + '.self::decimalSql($deltaHaber)
            .', debe_local = debe_local + '.self::decimalSql($deltaDebeLocal)
            .', haber_local = haber_local + '.self::decimalSql($deltaHaberLocal)
            .', monto = monto + '.self::decimalSql($deltaNeto)
            .', monto_local = monto_local + '.self::decimalSql($deltaLocal)
            .', updated_at = '.self::ahoraSql($conn)
            .' WHERE empresa_id = '.$empresaId
            .' AND cuentacontable_id = '.$cuentaId
            .' AND anio_mes = '.$anioMes
            .' AND moneda_id = '.$monedaId
            .' AND '.self::predicadoCentrocosto($centrocostoId);

        return self::ejecutarEsperando($conn, $sql);
    }

    private static function insertarGrano(
        Connection $conn,
        int $empresaId,
        int $cuentaId,
        ?int $centrocostoId,
        int $anioMes,
        int $monedaId,
        float $deltaNeto,
        float $deltaLocal,
        float $deltaDebe,
        float $deltaHaber,
        float $deltaDebeLocal,
        float $deltaHaberLocal,
    ): void {
        $ahora = self::ahoraSql($conn);
        $cc = $centrocostoId === null ? 'NULL' : (string) $centrocostoId;
        $sql = 'INSERT INTO cuentacontable_saldo_mes ('
            .'empresa_id, cuentacontable_id, centrocosto_id, anio_mes, moneda_id, '
            .'debe, haber, debe_local, haber_local, monto, monto_local, created_at, updated_at'
            .') VALUES ('
            .$empresaId.', '.$cuentaId.', '.$cc.', '.$anioMes.', '.$monedaId.', '
            .self::decimalSql($deltaDebe).', '
            .self::decimalSql($deltaHaber).', '
            .self::decimalSql($deltaDebeLocal).', '
            .self::decimalSql($deltaHaberLocal).', '
            .self::decimalSql($deltaNeto).', '
            .self::decimalSql($deltaLocal).', '
            .$ahora.', '.$ahora
            .')';

        self::ejecutarEsperando($conn, $sql);
    }

    /**
     * El UPDATE/INSERT del saldo tiene que esperar, no abortar con 1020.
     * SET STATEMENT no admite placeholders en este MariaDB: los valores ya van casteados.
     */
    private static function ejecutarEsperando(Connection $conn, string $sql): int
    {
        if (self::puedeEsperarSinAbortar($conn)) {
            $sql = 'SET STATEMENT innodb_snapshot_isolation=OFF FOR '.$sql;
        }

        return $conn->affectingStatement($sql);
    }

    private static function puedeEsperarSinAbortar(Connection $conn): bool
    {
        if (! in_array($conn->getDriverName(), ['mysql', 'mariadb'], true)) {
            return false;
        }

        try {
            $fila = $conn->selectOne('SELECT @@innodb_snapshot_isolation AS activo');
        } catch (Throwable) {
            return false;
        }

        return (int) ($fila->activo ?? 0) === 1;
    }

    /**
     * El unique del grano admite varios NULL en centrocosto_id. El candado
     * cubre el alta del mes para que dos asientos no inserten el mismo grano.
     *
     * @param  callable(): void  $accion
     */
    private static function conCandadoDeGrano(
        Connection $conn,
        int $empresaId,
        int $cuentaId,
        ?int $centrocostoId,
        int $anioMes,
        int $monedaId,
        callable $accion,
    ): void {
        if (! in_array($conn->getDriverName(), ['mysql', 'mariadb'], true)) {
            $accion();

            return;
        }

        $nombre = 'cssm'.substr(hash('sha256', implode(':', [
            $empresaId,
            $cuentaId,
            $centrocostoId ?? 0,
            $anioMes,
            $monedaId,
        ])), 0, 40);

        $fila = $conn->selectOne('SELECT GET_LOCK(?, 15) AS ok', [$nombre]);
        if ((int) ($fila->ok ?? 0) !== 1) {
            throw new RuntimeException(
                'No se pudo tomar el saldo mensual de la cuenta '.$cuentaId.' porque otra grabación lo está creando.'
            );
        }

        $liberar = function () use ($conn, $nombre): void {
            try {
                $conn->selectOne('SELECT RELEASE_LOCK(?) AS ok', [$nombre]);
            } catch (Throwable) {
                // La conexión al cerrarse también suelta el candado.
            }
        };

        if ($conn->transactionLevel() > 0) {
            $conn->afterCommit($liberar);
            $conn->afterRollBack($liberar);
        }

        try {
            $accion();
        } catch (Throwable $e) {
            if ($conn->transactionLevel() <= 0) {
                $liberar();
            }
            throw $e;
        }

        if ($conn->transactionLevel() <= 0) {
            $liberar();
        }
    }

    private static function predicadoCentrocosto(?int $centrocostoId): string
    {
        return $centrocostoId === null
            ? 'centrocosto_id IS NULL'
            : 'centrocosto_id = '.$centrocostoId;
    }

    private static function decimalSql(float $valor): string
    {
        if (! is_finite($valor)) {
            throw new RuntimeException('Delta de saldo mensual inválido.');
        }

        return number_format($valor, 4, '.', '');
    }

    private static function ahoraSql(Connection $conn): string
    {
        return $conn->getPdo()->quote(now()->format('Y-m-d H:i:s'));
    }

    /**
     * @return array{
     *   empresa_id: int|null,
     *   cuentacontable_id: int|null,
     *   centrocosto_id: int|null,
     *   fecha: mixed,
     *   moneda_id: int|null,
     *   monto: float,
     *   cotizacion: float|null
     * }
     */
    public static function contextoDesdeMovimiento(object $movimiento, ?object $asiento = null): array
    {
        $asiento = $asiento ?? ($movimiento->asientos ?? null);

        return [
            'empresa_id' => $asiento->empresa_id ?? null,
            'cuentacontable_id' => $movimiento->cuentacontable_id ?? null,
            'centrocosto_id' => $movimiento->centrocosto_id ?? null,
            'fecha' => $asiento->fecha ?? null,
            'moneda_id' => $movimiento->moneda_id ?? null,
            'monto' => (float) ($movimiento->monto ?? 0),
            'cotizacion' => isset($movimiento->cotizacion) ? (float) $movimiento->cotizacion : null,
        ];
    }

    public static function anioMesDesdeFecha(mixed $fecha): int
    {
        if ($fecha === null || $fecha === '') {
            return 0;
        }

        return (int) Carbon::parse($fecha)->format('Ym');
    }

    public static function normalizarCentrocostoId(mixed $centrocostoId): ?int
    {
        if ($centrocostoId === null || $centrocostoId === '' || $centrocostoId === 0 || $centrocostoId === '0') {
            return null;
        }

        return (int) $centrocostoId;
    }

    public static function convertirMontoLocal(float $monto, int $monedaId, mixed $cotizacion): float
    {
        if ($monto === 0.0) {
            return 0.0;
        }

        $monedaLocalId = self::monedaLocalId();
        if ($monedaId === $monedaLocalId) {
            return $monto;
        }

        $coef = calculaCoeficienteMoneda($monedaLocalId, $monedaId, $cotizacion ?? 1.0);

        return $monto * $coef;
    }
}
