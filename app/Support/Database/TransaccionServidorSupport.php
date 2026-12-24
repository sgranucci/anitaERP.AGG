<?php

namespace App\Support\Database;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * La transacción que Laravel cree abierta tiene que seguir viva en el motor.
 *
 * MariaDB con innodb_snapshot_isolation, ante el error 1020, aborta la
 * transacción entera del servidor. Laravel puede seguir con el contador en 1
 * y el próximo INSERT se autocompromea. Así el asiento desaparece y la cuota
 * o el comprobante quedan grabados igual.
 */
final class TransaccionServidorSupport
{
    /**
     * MariaDB expone @@in_transaction. MySQL 8 no: preguntarla tira 1193 y,
     * si eso se lee como «transacción muerta», se aborta un asiento sano.
     */
    private static ?bool $motorExponeInTransaction = null;

    public static function assertSigueAbierta(): void
    {
        $conn = DB::connection();
        if ($conn->transactionLevel() <= 0) {
            return;
        }

        if (self::servidorEnTransaccion($conn)) {
            return;
        }

        throw new RuntimeException(
            'La operación contable se cortó porque otro proceso modificó un saldo al mismo tiempo. '
            .'No se grabó el asiento ni la cuenta corriente. Vuelva a contabilizar.'
        );
    }

    public static function esConflictoSnapshot(Throwable $e): bool
    {
        $mensaje = strtolower($e->getMessage());

        return str_contains($mensaje, '1020')
            || str_contains($mensaje, 'record has changed since last read');
    }

    public static function esTransaccionServidorAbortada(Throwable $e): bool
    {
        return str_contains($e->getMessage(), 'modificó un saldo al mismo tiempo');
    }

    /**
     * Deadlock, lock wait, el 1020 de MariaDB, o la transacción que el servidor
     * ya abortó: se reintenta la operación completa, no el statement suelto.
     */
    public static function esReintentoDeContencion(Throwable $e): bool
    {
        return DbContencionSupport::esErrorReintentable($e)
            || self::esConflictoSnapshot($e)
            || self::esTransaccionServidorAbortada($e);
    }

    /**
     * Reintenta la operación completa ante 1020 / deadlock / lock wait.
     * Si ya hay una TX padre, no reintenta: el 1020 abortó esa TX y el caller de arriba decide.
     *
     * @template T
     *
     * @param  callable(): T  $operacion
     * @param  array{
     *     max_intentos?: int,
     *     espera_inicial_ms?: int,
     *     multiplicador_espera?: float,
     *     contexto?: string
     * }  $opciones
     * @return T
     */
    public static function ejecutarConReintento(callable $operacion, array $opciones = []): mixed
    {
        if (DB::transactionLevel() > 0) {
            return $operacion();
        }

        $maxIntentos = max(1, (int) ($opciones['max_intentos'] ?? 3));
        $esperaMs = max(50, (int) ($opciones['espera_inicial_ms'] ?? 80));
        $multiplicador = max(1.0, (float) ($opciones['multiplicador_espera'] ?? 2.0));
        $contexto = (string) ($opciones['contexto'] ?? 'db.transaccion');

        $ultimoError = null;
        for ($intento = 1; $intento <= $maxIntentos; $intento++) {
            try {
                return $operacion();
            } catch (Throwable $e) {
                $ultimoError = $e;
                self::alinearContadorTrasAborto();
                if (! self::esReintentoDeContencion($e) || $intento >= $maxIntentos) {
                    throw $e;
                }

                Log::warning($contexto.': reintento por contención de BD', [
                    'intento' => $intento,
                    'max_intentos' => $maxIntentos,
                    'espera_ms' => $esperaMs,
                    'error' => $e->getMessage(),
                ]);

                usleep($esperaMs * 1000);
                $esperaMs = (int) min(2000, round($esperaMs * $multiplicador));
            }
        }

        throw $ultimoError ?? new RuntimeException($contexto.': reintento agotado');
    }

    /**
     * MariaDB aborta la TX del servidor en el 1020; Laravel puede seguir con el contador > 0.
     * El próximo beginTransaction quedaría anidado y el INSERT se autocompromea.
     */
    public static function alinearContadorTrasAborto(): void
    {
        $conn = DB::connection();
        if ($conn->transactionLevel() <= 0) {
            return;
        }
        if (self::servidorEnTransaccion($conn)) {
            return;
        }

        try {
            $conn->rollBack(0);
        } catch (Throwable) {
            // El motor ya cerró la TX: el rollback de Laravel puede fallar.
        }

        if ($conn->transactionLevel() > 0) {
            $conn->disconnect();
            $conn->reconnect();
        }
    }

    private static function servidorEnTransaccion(Connection $conn): bool
    {
        if (self::motorExponeVariableInTransaction($conn)) {
            try {
                $fila = $conn->selectOne('SELECT @@in_transaction AS abierta');

                return (int) ($fila->abierta ?? 0) === 1;
            } catch (Throwable $e) {
                if (self::esVariableDesconocida($e)) {
                    self::$motorExponeInTransaction = false;

                    return self::pdoEnTransaccion($conn);
                }

                return false;
            }
        }

        return self::pdoEnTransaccion($conn);
    }

    private static function motorExponeVariableInTransaction(Connection $conn): bool
    {
        if (self::$motorExponeInTransaction !== null) {
            return self::$motorExponeInTransaction;
        }

        if (! in_array($conn->getDriverName(), ['mysql', 'mariadb'], true)) {
            self::$motorExponeInTransaction = false;

            return false;
        }

        try {
            $fila = $conn->selectOne('SELECT VERSION() AS version');
            self::$motorExponeInTransaction = str_contains(
                strtolower((string) ($fila->version ?? '')),
                'mariadb'
            );
        } catch (Throwable) {
            self::$motorExponeInTransaction = false;
        }

        return self::$motorExponeInTransaction;
    }

    private static function pdoEnTransaccion(Connection $conn): bool
    {
        try {
            return $conn->getPdo()->inTransaction();
        } catch (Throwable) {
            return false;
        }
    }

    private static function esVariableDesconocida(Throwable $e): bool
    {
        $mensaje = strtolower($e->getMessage());

        return str_contains($mensaje, '1193')
            || str_contains($mensaje, 'unknown system variable');
    }
}
