<?php

declare(strict_types=1);

namespace App\Support\Compras;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;

/**
 * Lock por OP compartido entre el job de cola, el barrido, la auditoría diaria
 * y anular/revertir: dos escritores sobre la misma OP en Anita dejan filas
 * huérfanas o duplicadas. Requiere cache compartida entre workers (redis).
 */
final class PagoproveedorAnitaSyncLock
{
    public static function lock(int $pagoproveedorId): Lock
    {
        $segundos = max(120, (int) config('pagoproveedor.cola.job_timeout', 300) + 60);

        return Cache::lock('pagoproveedor-anita-sync-'.$pagoproveedorId, $segundos);
    }

    /**
     * Espera hasta $esperaSegundos a que se libere; si no, lanza LockTimeoutException.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function conLock(int $pagoproveedorId, int $esperaSegundos, callable $callback): mixed
    {
        return self::lock($pagoproveedorId)->block($esperaSegundos, $callback);
    }
}
