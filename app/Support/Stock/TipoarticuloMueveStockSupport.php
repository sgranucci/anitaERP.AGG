<?php

namespace App\Support\Stock;

use App\Models\Stock\Articulo;
use App\Models\Stock\Tipoarticulo;
use Illuminate\Support\Facades\Schema;

/**
 * Marca «Mueve stock» del tipo de artículo (ABM Tipos de artículo).
 *
 * Un tipo destildado (servicios, alquileres, conceptos contables) no ingresa al depósito al
 * confirmar la recepción y no sale en el inventario por saldo. Sin la columna, todos mueven stock.
 */
final class TipoarticuloMueveStockSupport
{
    private static ?bool $columna = null;

    public static function disponible(): bool
    {
        return self::$columna ??= Schema::hasColumn('tipoarticulo', 'mueve_stock');
    }

    /**
     * De los artículos pedidos, los que son de un tipo que no mueve stock.
     *
     * @param  iterable<int|string>  $articuloIds
     * @return array<int, true>
     */
    public static function articulosSinStock(iterable $articuloIds): array
    {
        if (! self::disponible()) {
            return [];
        }

        $tipos = Tipoarticulo::query()->where('mueve_stock', false)->pluck('id')->all();
        $ids = [];
        foreach ($articuloIds as $id) {
            if ((int) $id > 0) {
                $ids[(int) $id] = (int) $id;
            }
        }
        if ($tipos === [] || $ids === []) {
            return [];
        }

        $sinStock = [];
        foreach (array_chunk(array_values($ids), 1000) as $lote) {
            foreach (Articulo::query()->whereIn('id', $lote)->whereIn('tipoarticulo_id', $tipos)->pluck('id') as $id) {
                $sinStock[(int) $id] = true;
            }
        }

        return $sinStock;
    }
}
