<?php

declare(strict_types=1);

namespace App\Support\Caja\Flash;

use Carbon\Carbon;

/**
 * Corte de fuente del Flash Crown.
 * Hasta el día anterior al corte, el flash puede completar huecos desde Anita
 * (resultado / resulol). Desde el corte, solo lee el ERP: jornada, resultado
 * online y casino online diario.
 */
final class FlashCrownFuenteErpSupport
{
    public static function fechaDesde(): string
    {
        $raw = trim((string) config('caja.flash_crown_fuente_erp_desde', '2027-01-01'));
        if ($raw === '') {
            return '2027-01-01';
        }

        return Carbon::parse($raw)->toDateString();
    }

    public static function soloErp(string $fechaYmd): bool
    {
        $fecha = Carbon::parse($fechaYmd)->toDateString();

        return $fecha >= self::fechaDesde();
    }

    public static function leeAnita(string $fechaYmd): bool
    {
        return ! self::soloErp($fechaYmd);
    }
}
