<?php

declare(strict_types=1);

namespace App\Support\Configuracion;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Día del cron de descarga ARBA.
 *
 * Corre el anteúltimo día del mes (padrón del mes siguiente). El último día
 * reintenta solo si ese período todavía no está en padron_iibb_arba: ARBA
 * puede publicar el archivo después del anteúltimo.
 */
final class PadronIibbArbaSyncDiaSupport
{
    public static function correspondeHoy(?Carbon $hoy = null, ?string $ultimaDesdefecha = null): bool
    {
        $hoy = ($hoy ?? now())->copy()->startOfDay();
        $dia = (int) $hoy->format('j');
        $ultimo = (int) $hoy->copy()->endOfMonth()->format('j');
        $anteultimo = $ultimo - 1;

        if ($dia === $anteultimo) {
            return true;
        }

        if ($dia !== $ultimo) {
            return false;
        }

        return ! self::siguienteYaCargado($hoy, $ultimaDesdefecha);
    }

    public static function siguienteYaCargado(?Carbon $hoy = null, ?string $ultimaDesdefecha = null): bool
    {
        $hoy = ($hoy ?? now())->copy();
        $siguiente = $hoy->copy()->addMonthNoOverflow()->startOfMonth()->toDateString();
        $ultima = $ultimaDesdefecha ?? self::ultimaDesdefechaArba();

        return $ultima !== null && $ultima >= $siguiente;
    }

    public static function ultimaDesdefechaArba(): ?string
    {
        try {
            $fila = DB::table('padron_iibb_arba')->orderByDesc('id')->first(['desdefecha']);
        } catch (Throwable) {
            return null;
        }

        if ($fila === null || $fila->desdefecha === null || $fila->desdefecha === '') {
            return null;
        }

        return substr((string) $fila->desdefecha, 0, 10);
    }
}
