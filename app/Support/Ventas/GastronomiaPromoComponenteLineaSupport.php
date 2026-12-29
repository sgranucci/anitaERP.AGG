<?php

namespace App\Support\Ventas;

use Illuminate\Database\Query\Builder;

/**
 * Renglón a precio 0 posterior a un ítem con precio: componente de promo u opcional de fórmula.
 * El costo y la cantidad vendida quedan en el artículo padre.
 */
final class GastronomiaPromoComponenteLineaSupport
{
    public const TOLERANCIA_PRECIO = 0.0001;

    public static function sqlEsComponente(string $alias = 've'): string
    {
        $tolerancia = self::TOLERANCIA_PRECIO;

        return '(ABS('.$alias.'.precio) <= '.$tolerancia.'
            AND EXISTS (
                SELECT 1 FROM venta_emision ve_padre_promo
                WHERE ve_padre_promo.venta_id = '.$alias.'.venta_id
                  AND ve_padre_promo.precio > '.$tolerancia.'
                  AND (
                    ve_padre_promo.numeroitem < '.$alias.'.numeroitem
                    OR (ve_padre_promo.numeroitem = '.$alias.'.numeroitem AND ve_padre_promo.id < '.$alias.'.id)
                  )
            ))';
    }

    /**
     * Saca los componentes de promo solo si el usuario tildó el criterio nuevo.
     *
     * @param  array<string, mixed>  $filtros
     */
    public static function aplicarExclusion(Builder $query, array $filtros, string $alias = 've'): void
    {
        if (! GastronomiaCriterioNuevoSupport::activo($filtros)) {
            return;
        }

        $query->whereRaw('NOT '.self::sqlEsComponente($alias));
    }

    /**
     * @param  list<object{id:int, venta_id:int, numeroitem:int, precio:float|int|string}>  $lineasOrdenadas
     * @return array<int, true> ids de emisión que son componente
     */
    public static function idsComponentes(array $lineasOrdenadas): array
    {
        $ids = [];
        $ventaActual = null;
        $huboPadre = false;

        foreach ($lineasOrdenadas as $linea) {
            $ventaId = (int) ($linea->venta_id ?? 0);
            if ($ventaActual !== $ventaId) {
                $ventaActual = $ventaId;
                $huboPadre = false;
            }

            $precio = (float) ($linea->precio ?? 0);
            if ($precio > self::TOLERANCIA_PRECIO) {
                $huboPadre = true;

                continue;
            }

            if ($huboPadre) {
                $ids[(int) ($linea->id ?? 0)] = true;
            }
        }

        return $ids;
    }
}
