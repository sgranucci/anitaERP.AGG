<?php

namespace App\Support\Ventas;

/**
 * Descuento de línea de la prefactura (segmento de URL).
 * prompt() cancelado llega como "null"; PHP 8 no puede dividir ese string.
 */
final class PedidoPrefacturaDescuentoSupport
{
    public static function normalizar(mixed $valor): float
    {
        if ($valor === null) {
            return 0.0;
        }

        $texto = trim((string) $valor);
        if ($texto === '' || strcasecmp($texto, 'null') === 0 || strcasecmp($texto, 'undefined') === 0) {
            return 0.0;
        }

        $texto = str_replace(',', '.', $texto);
        if (! is_numeric($texto)) {
            return 0.0;
        }

        return max(0.0, (float) $texto);
    }
}
