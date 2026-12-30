<?php

namespace App\Support;

use Carbon\Carbon;
use RuntimeException;

/**
 * Corta una fecha de operación con el año mal tipeado.
 * El 16/10/2026 cargado como 16/10/26 quedó grabado 0026-10-16: el asiento
 * salió del mes y el saldo mensual se fue al período 2610.
 */
final class FechaGrabacionSupport
{
    public static function anioMinimo(): int
    {
        return max(1900, (int) config('contable.fecha_grabacion.anio_minimo', 2000));
    }

    public static function anioMaximo(): int
    {
        return max(self::anioMinimo(), (int) config('contable.fecha_grabacion.anio_maximo', 2100));
    }

    /**
     * Null y vacío no se validan: el campo puede ser opcional.
     */
    public static function assertGrabable(mixed $fecha, string $etiqueta): void
    {
        if ($fecha === null || $fecha === '') {
            return;
        }

        $carbon = self::aCarbon($fecha);
        if ($carbon === null) {
            throw new RuntimeException(
                'La '.$etiqueta.' no es una fecha válida. Indique día, mes y año completo de 4 dígitos.'
            );
        }

        $anio = (int) $carbon->year;
        $min = self::anioMinimo();
        $max = self::anioMaximo();
        if ($anio >= $min && $anio <= $max) {
            return;
        }

        throw new RuntimeException(
            'La '.$etiqueta.' ('.$carbon->format('d/m/Y').') tiene un año fuera de '.$min.'–'.$max
            .'. Revisá el año: un 26 se graba como 0026 y el asiento sale del mes.'
        );
    }

    private static function aCarbon(mixed $fecha): ?Carbon
    {
        try {
            if ($fecha instanceof Carbon) {
                return $fecha->copy();
            }
            if ($fecha instanceof \DateTimeInterface) {
                return Carbon::instance(\DateTimeImmutable::createFromInterface($fecha));
            }

            $texto = trim((string) $fecha);
            if ($texto === '') {
                return null;
            }

            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $texto, $m) === 1) {
                if (! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                    return null;
                }

                return Carbon::create((int) $m[1], (int) $m[2], (int) $m[3])->startOfDay();
            }

            return Carbon::parse($texto);
        } catch (\Throwable) {
            return null;
        }
    }
}
