<?php

declare(strict_types=1);

namespace App\Support\Caja;

use Illuminate\Support\Facades\Cache;

/**
 * Último reparto (transporte) elegido en cobranza, por usuario.
 * Solo aplica en El Bierzo; el caller decide cuándo persistir/leer.
 */
final class CobranzaRepartoPreferenciasUsuario
{
    private const CACHE_KEY = 'cobranza_reparto_transporte_id';

    public static function persistir(int $transporteId): void
    {
        if ($transporteId <= 0) {
            return;
        }

        Cache::forever(generaKey(self::CACHE_KEY), $transporteId);
    }

    public static function leer(): ?int
    {
        $cached = cache()->get(generaKey(self::CACHE_KEY));
        if ($cached === null || $cached === '') {
            return null;
        }

        $id = (int) $cached;

        return $id > 0 ? $id : null;
    }
}
