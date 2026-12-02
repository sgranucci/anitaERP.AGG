<?php

declare(strict_types=1);

namespace App\Support\Contable;

use Carbon\Carbon;

final class CalendarioImpositivoPeriodoSupport
{
    /** @var list<string> */
    public const MESES = [
        'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio',
        'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre',
    ];

    public static function desdeTitulo(string $titulo): ?string
    {
        $t = mb_strtolower($titulo);
        if (! preg_match('/(enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|octubre|noviembre|diciembre)\s+(\d{4})/u', $t, $m)) {
            return null;
        }
        $mes = array_search($m[1], self::MESES, true);
        if ($mes === false) {
            return null;
        }

        return sprintf('%02d-%s', $mes + 1, $m[2]);
    }

    public static function etiqueta(string $periodo): string
    {
        [$m, $a] = array_pad(explode('-', $periodo), 2, '');
        $idx = ((int) $m) - 1;
        $nombre = self::MESES[$idx] ?? $m;

        return ucfirst($nombre).' '.$a;
    }

    public static function orden(string $periodo): string
    {
        // YYYYMM
        return substr($periodo, 3, 4).substr($periodo, 0, 2);
    }

    public static function anio(string $periodo): int
    {
        return (int) substr($periodo, 3, 4);
    }

    public static function mes(string $periodo): int
    {
        return (int) substr($periodo, 0, 2);
    }

    public static function desdeFecha(Carbon|string $fecha): string
    {
        $c = $fecha instanceof Carbon ? $fecha : Carbon::parse($fecha);

        return $c->format('m-Y');
    }

    public static function primerDia(string $periodo): Carbon
    {
        return Carbon::create(self::anio($periodo), self::mes($periodo), 1)->startOfDay();
    }

    public static function ultimoDia(string $periodo): Carbon
    {
        return self::primerDia($periodo)->copy()->endOfMonth()->startOfDay();
    }

    /** Corte del mes: hoy si está en curso, último día si cerró. */
    public static function corte(string $periodo, ?Carbon $hoy = null): Carbon
    {
        $hoy = ($hoy ?? Carbon::today())->startOfDay();
        $fin = self::ultimoDia($periodo);

        return $hoy->lt($fin) ? $hoy : $fin;
    }

    public static function estaCerrado(string $periodo, ?Carbon $hoy = null): bool
    {
        $hoy = ($hoy ?? Carbon::today())->startOfDay();

        return $hoy->gte(self::ultimoDia($periodo));
    }
}
