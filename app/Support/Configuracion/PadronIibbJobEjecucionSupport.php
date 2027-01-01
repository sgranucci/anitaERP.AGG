<?php

declare(strict_types=1);

namespace App\Support\Configuracion;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Un solo worker importa cada carga de padrón.
 *
 * El worker de supervisor y el drenado del schedule pueden ver el mismo job
 * si la reserva de Redis se pierde antes de QUEUE_RETRY_AFTER. Con tries=1
 * el segundo pop dispara MaxAttemptsExceeded y failed() avisaba error
 * mientras la importación original seguía.
 */
final class PadronIibbJobEjecucionSupport
{
    public const LATIDO_SEGUNDOS = 600;

    private const CLAVE_VIVA = 'padron-iibb-job:viva';

    /** @var array<string, Lock> */
    private static array $locks = [];

    public static function clave(string $jobClass, ?int $cargaId, string $archivo): string
    {
        if ($cargaId !== null && $cargaId > 0) {
            return 'padron-iibb-job:carga:'.$cargaId;
        }

        return 'padron-iibb-job:archivo:'.sha1($jobClass.'|'.$archivo);
    }

    public static function tomar(string $clave, int $ttlSegundos): bool
    {
        $ttlSegundos = max(self::LATIDO_SEGUNDOS, $ttlSegundos);
        $lock = Cache::lock($clave, $ttlSegundos);
        if (! $lock->get()) {
            return false;
        }

        self::$locks[$clave] = $lock;
        self::latir();

        return true;
    }

    public static function latir(): void
    {
        if (self::$locks === []) {
            return;
        }

        try {
            Cache::put(self::CLAVE_VIVA, 1, self::LATIDO_SEGUNDOS);
        } catch (Throwable $e) {
            Log::warning('padron_iibb:job_ejecucion:latido_error', ['error' => $e->getMessage()]);
        }
    }

    public static function soltar(string $clave): void
    {
        $lock = self::$locks[$clave] ?? null;
        unset(self::$locks[$clave]);

        try {
            $lock?->release();
            if (self::$locks === []) {
                Cache::forget(self::CLAVE_VIVA);
            }
        } catch (Throwable $e) {
            Log::warning('padron_iibb:job_ejecucion:soltar_error', [
                'clave' => $clave,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public static function hayImportacionViva(): bool
    {
        try {
            return Cache::has(self::CLAVE_VIVA);
        } catch (Throwable $e) {
            Log::warning('padron_iibb:job_ejecucion:viva_error', ['error' => $e->getMessage()]);

            return false;
        }
    }

    public static function debeIgnorarFallo(?Throwable $e, ?int $cargaId): bool
    {
        $cargaOk = PadronIibbCargaRegistroSupport::yaTerminoOk($cargaId);
        $maxAttempts = $e instanceof MaxAttemptsExceededException;

        return self::ignorarFalloDuplicado($maxAttempts, self::hayImportacionViva(), $cargaOk);
    }

    public static function ignorarFalloDuplicado(bool $maxAttempts, bool $importacionViva, bool $cargaOk): bool
    {
        if ($cargaOk) {
            return true;
        }

        return $maxAttempts && $importacionViva;
    }
}
