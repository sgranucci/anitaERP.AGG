<?php

namespace App\Support\Stock;

/**
 * Qué queda afuera del inventario de contaduría cuando sale del saldo de movimientos.
 * El recuento no pasa por acá: lo contado se informa tal cual.
 */
final class ContaduriaInventarioExclusionSupport
{
    public const SIN_STOCK = 'sin_stock';

    public const RECETA = 'receta';

    /**
     * La venta descuenta el plato y también sus ingredientes. El plato no tiene ingreso, así que
     * su negativo repite lo que ya se descontó. Un saldo positivo es mercadería y se informa.
     */
    public static function motivo(float $saldo, bool $tieneReceta, bool $sinStock): ?string
    {
        if ($sinStock) {
            return self::SIN_STOCK;
        }

        return $tieneReceta && $saldo < 0 ? self::RECETA : null;
    }

    /**
     * Aviso al pie de la hoja: lo que se saca tiene que quedar a la vista.
     *
     * @param  array<string, array{lineas:int,valor:float}>  $excluidos
     */
    public static function leyenda(array $excluidos): string
    {
        $partes = [];
        foreach ([
            self::RECETA => 'platos con receta en negativo',
            self::SIN_STOCK => 'artículos de tipos que no mueven stock',
        ] as $motivo => $texto) {
            $lineas = (int) ($excluidos[$motivo]['lineas'] ?? 0);
            if ($lineas > 0) {
                $partes[] = $lineas.' '.$texto.' ('.number_format((float) $excluidos[$motivo]['valor'], 2, ',', '.').')';
            }
        }

        return $partes === [] ? '' : 'No incluye en este depósito: '.implode(' y ', $partes);
    }
}
