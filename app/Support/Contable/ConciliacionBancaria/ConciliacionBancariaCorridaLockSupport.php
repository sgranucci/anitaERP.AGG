<?php

declare(strict_types=1);

namespace App\Support\Contable\ConciliacionBancaria;

use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

/**
 * Evita apilar varias corridas del mismo período (reintentos con el overlay puesto).
 */
final class ConciliacionBancariaCorridaLockSupport
{
    public static function clave(int $empresaId, int $cuentacajaId, int $mes, int $anio): string
    {
        return sprintf('conciliacion_bancaria:corrida:%d:%d:%04d%02d', $empresaId, $cuentacajaId, $anio, $mes);
    }

    public static function ttlSegundos(): int
    {
        return max(60, (int) config('conciliacion_bancaria.corrida_lock_segundos', 900));
    }

    /**
     * @template T
     * @param  callable(): T  $fn
     * @return T
     */
    public static function ejecutar(
        int $empresaId,
        int $cuentacajaId,
        int $mes,
        int $anio,
        callable $fn,
    ): mixed {
        $lock = Cache::lock(self::clave($empresaId, $cuentacajaId, $mes, $anio), self::ttlSegundos());

        if (! $lock->get()) {
            throw new RuntimeException(
                'Ya hay una consulta de este período en curso. No reintentés: esperá a que termine '
                .'(puede demorar varios minutos). Si el aviso quedó pegado, cerrá la pestaña y volvé a entrar.'
            );
        }

        try {
            return $fn();
        } finally {
            try {
                $lock->release();
            } catch (Throwable) {
                // El TTL libera el lock si el worker murió a mitad de corrida.
            }
        }
    }
}
