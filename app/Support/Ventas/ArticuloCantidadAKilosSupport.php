<?php

declare(strict_types=1);

namespace App\Support\Ventas;

use App\Models\Stock\Articulo;
use App\Support\Stock\ArticuloSumaKilosSupport;

/**
 * Convierte la cantidad de un renglón (en unidad de venta) a kilos.
 *
 * Misma regla que COT / redondeaCaja:
 * - UN… + peso > 0 → cantidad × peso
 * - CAJ / CJ / C + peso → cantidad × unidadesxenvase × peso (cajas → kilos)
 * - KG u otras → la cantidad ya es el peso
 *
 * Los artículos con suma_kilos=false (flete) no entran en totalKilosDesdeItems.
 */
final class ArticuloCantidadAKilosSupport
{
    public static function aKilos(float $cantidad, ?Articulo $articulo): float
    {
        if (abs($cantidad) < 0.00001 || $articulo === null) {
            return $cantidad;
        }

        $um = strtoupper(trim((string) optional($articulo->unidadesdemedidas)->abreviatura));

        $peso = (float) ($articulo->peso ?? $articulo->coeficienteconversion ?? 0);
        if ($peso <= 0.00001) {
            return $cantidad;
        }

        if (str_starts_with($um, 'UN')) {
            return $cantidad * $peso;
        }

        if (in_array($um, ['CAJ', 'CJ', 'C'], true)) {
            $uxe = (float) ($articulo->unidadesxenvase ?? 0);
            if ($uxe > 0.00001) {
                return $cantidad * $uxe * $peso;
            }

            return $cantidad * $peso;
        }

        return $cantidad;
    }

    /**
     * @param  list<array<string, mixed>>  $items  filas con cantidad / kilodescuento / articulo_id
     * @param  array<int, Articulo>  $articulosPorId
     */
    public static function totalKilosDesdeItems(
        array $items,
        array $articulosPorId,
        bool $incluirBonificacion = true
    ): float {
        $total = 0.0;
        foreach ($items as $item) {
            if (! ArticuloSumaKilosSupport::itemSumaKilos($item, $articulosPorId)) {
                continue;
            }
            $articuloId = (int) ($item['articulo_id'] ?? 0);
            $articulo = $articuloId > 0 ? ($articulosPorId[$articuloId] ?? null) : null;
            $cantidad = (float) ($item['cantidad'] ?? 0);
            if ($incluirBonificacion) {
                $cantidad += (float) ($item['kilodescuento'] ?? 0);
            }
            $total += self::aKilos($cantidad, $articulo);
        }

        return $total;
    }
}
