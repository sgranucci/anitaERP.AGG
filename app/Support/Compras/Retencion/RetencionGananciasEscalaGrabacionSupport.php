<?php

namespace App\Support\Compras\Retencion;

/**
 * Qué renglón de la escala de ganancias se persiste al guardar el ABM.
 *
 * Un renglón vacío (alta o "Agrega renglón") queda en cero y no se graba.
 * Un renglón con solo "Sobre excedente" sí se conserva: esa columna es de la tabla.
 * Anita (tabla escala) no tiene excedente: allá se graban los tramos con monto o porcentaje.
 */
final class RetencionGananciasEscalaGrabacionSupport
{
    public static function filaParaErp(
        mixed $desde,
        mixed $hasta,
        mixed $retiene,
        mixed $porcentaje,
        mixed $excedente,
    ): bool {
        return self::numero($desde) != 0.0
            || self::numero($hasta) != 0.0
            || self::numero($retiene) != 0.0
            || self::numero($porcentaje) != 0.0
            || self::numero($excedente) != 0.0;
    }

    public static function filaParaAnita(
        mixed $desde,
        mixed $hasta,
        mixed $retiene,
        mixed $porcentaje,
    ): bool {
        return self::numero($hasta) > 0.0
            || self::numero($desde) > 0.0
            || self::numero($retiene) > 0.0
            || self::numero($porcentaje) > 0.0;
    }

    public static function numero(mixed $valor): float
    {
        if ($valor === null || $valor === '') {
            return 0.0;
        }

        return (float) $valor;
    }
}
