<?php

namespace App\Support\Ventas;

final class FacturaPdfPaginacionSupport
{
    /** Última hoja (con totales + QR/CAE): caben menos renglones. */
    public const ITEMS_ULTIMA_ADMIN = 16;

    /** Hojas intermedias (solo ítems + transporte): más renglones. */
    public const ITEMS_ANTERIOR_ADMIN = 20;

    public const ITEMS_ULTIMA_POS = 16;

    public const ITEMS_ANTERIOR_POS = 22;

    public const ITEMS_ULTIMA_REMITO = 16;

    public const ITEMS_ANTERIOR_REMITO = 26;

    /** Filas por hoja A4 con tipografía grande (estilo Anita); más de esto corta a 2.ª hoja. */
    public const ITEMS_ULTIMA_PEDIDO = 16;

    public const ITEMS_ANTERIOR_PEDIDO = 16;

    public const ITEMS_ULTIMA_REMITO_HORIZONTAL = 16;

    public const ITEMS_ANTERIOR_REMITO_HORIZONTAL = 18;

    /** Ferli: filas agrupadas con cuadro de medidas (ocupan más alto). */
    public const ITEMS_ULTIMA_REMITO_FERLI = 8;

    public const ITEMS_ANTERIOR_REMITO_FERLI = 10;

    /**
     * Parte renglones reservando espacio del pie (totales + QR/CAE) en la última hoja.
     * Si no entran con el pie, abre hoja intermedia con transporte (RG 1415 / práctica AFIP).
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<list<array<string, mixed>>>
     */
    public static function paginas(array $items, string $tipo = 'admin'): array
    {
        [$ultima, $anterior] = match ($tipo) {
            'pos' => [self::ITEMS_ULTIMA_POS, self::ITEMS_ANTERIOR_POS],
            'remito' => [self::ITEMS_ULTIMA_REMITO, self::ITEMS_ANTERIOR_REMITO],
            'remito_ferli' => [self::ITEMS_ULTIMA_REMITO_FERLI, self::ITEMS_ANTERIOR_REMITO_FERLI],
            'pedido' => [self::ITEMS_ULTIMA_PEDIDO, self::ITEMS_ANTERIOR_PEDIDO],
            'remito_horizontal' => [self::ITEMS_ULTIMA_REMITO_HORIZONTAL, self::ITEMS_ANTERIOR_REMITO_HORIZONTAL],
            default => [self::ITEMS_ULTIMA_ADMIN, self::ITEMS_ANTERIOR_ADMIN],
        };

        $items = array_values($items);
        $n = count($items);
        if ($n === 0) {
            return [[]];
        }
        // Entran con pie → una sola hoja (evita QR/CAE huérfanos en hoja 2).
        if ($n <= $ultima) {
            return [$items];
        }

        $paginas = [];
        $offset = 0;
        $restan = $n;
        while ($restan > $ultima) {
            // Resto cabe en hoja “llena” sin pie pero no con pie: llenar con $ultima
            // y dejar el resto para la última (p. ej. 20 → 16 + 4, no 4 + 16).
            if ($restan <= $anterior) {
                $take = $ultima;
            } else {
                $take = $anterior;
            }
            if ($take >= $restan) {
                $take = $restan - $ultima;
            }
            if ($take < 1) {
                break;
            }
            $paginas[] = array_slice($items, $offset, $take);
            $offset += $take;
            $restan -= $take;
        }
        $paginas[] = array_slice($items, $offset);

        return $paginas;
    }

    /**
     * Importe de un renglón para el transporte (acumulado entre hojas).
     *
     * @param  array<string, mixed>  $item
     */
    public static function importeRenglon(array $item, bool $esElBierzo = false): float
    {
        $cantidad = (float) ($item['cantidad'] ?? 0);
        if ($esElBierzo) {
            return round((float) ($item['preciosindescuento'] ?? 0) * $cantidad, 2);
        }

        $precio = (float) ($item['preciosindescuento'] ?? $item['precio'] ?? 0);

        return round(round($precio, 2) * round($cantidad, 2), 2);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    public static function importeItems(array $items, bool $esElBierzo = false): float
    {
        $total = 0.0;
        foreach ($items as $item) {
            $total += self::importeRenglon($item, $esElBierzo);
        }

        return round($total, 2);
    }
}
