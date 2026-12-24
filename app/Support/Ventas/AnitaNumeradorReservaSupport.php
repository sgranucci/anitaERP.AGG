<?php

declare(strict_types=1);

namespace App\Support\Ventas;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Mientras se reserva un número en Anita, el resto de las llamadas al bridge
 * espera. La réplica diferida de la factura anterior, si no, alarga cada
 * lectura y el UPDATE del numerador (23/12: 6 a 20 s con el bridge libre en 15 ms).
 */
final class AnitaNumeradorReservaSupport
{
    private const CLAVE = 'anita:numerador:reserva-en-curso';

    private const ESPERA_MAX_SEG = 20;

    private static int $local = 0;

    public static function iniciar(): void
    {
        self::$local++;
        try {
            Cache::add(self::CLAVE, 0, self::ESPERA_MAX_SEG + 10);
            Cache::increment(self::CLAVE);
        } catch (\Throwable) {
            // Sin cache la reserva sigue: el candado de la serie ya serializa el número.
        }
    }

    public static function terminar(): void
    {
        self::$local = max(0, self::$local - 1);
        try {
            $quedan = (int) Cache::decrement(self::CLAVE);
            if ($quedan <= 0) {
                Cache::forget(self::CLAVE);
            }
        } catch (\Throwable) {
        }
    }

    /**
     * El proceso que está reservando no se espera a sí mismo.
     */
    public static function esperarSiHayReserva(): void
    {
        if (self::$local > 0) {
            return;
        }

        $inicio = microtime(true);
        $limite = $inicio + self::ESPERA_MAX_SEG;
        try {
            while (microtime(true) < $limite) {
                if ((int) Cache::get(self::CLAVE, 0) <= 0) {
                    break;
                }
                usleep(40000);
            }
        } catch (\Throwable) {
            return;
        }

        $esperoMs = (int) round((microtime(true) - $inicio) * 1000);
        if ($esperoMs >= 200) {
            try {
                Log::info('anita.numerador.bridge_espero_reserva', ['ms' => $esperoMs]);
            } catch (\Throwable) {
            }
        }
    }
}
