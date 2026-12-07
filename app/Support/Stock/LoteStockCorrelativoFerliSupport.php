<?php

declare(strict_types=1);

namespace App\Support\Stock;

use App\Models\Stock\Articulo_Movimiento;
use Illuminate\Support\Facades\DB;

/**
 * Ferli: serie única de lotes de stock (alta de movimiento de stock «LOTE DE ALTA» y NC sin factura).
 *
 * La fórmula histórica es último id de movimientostock + 500001. La NC sin factura toma
 * números de la misma serie sin crear un movimientostock, así que la fórmula sola puede
 * repetir un lote ya usado: se toma el mayor entre la fórmula y el último lote grabado + 1.
 */
final class LoteStockCorrelativoFerliSupport
{
    public const OFFSET_ALTA = 500001;

    public const RANGO_MIN = 500000;

    public const RANGO_MAX = 999999;

    public static function siguiente(int $porFormula = 0): int
    {
        if ($porFormula <= 0) {
            $porFormula = (int) (DB::table('movimientostock')->max('id') ?? 0) + self::OFFSET_ALTA;
        }
        $maxExistente = (int) (Articulo_Movimiento::query()
            ->whereBetween('lote', [self::RANGO_MIN, self::RANGO_MAX])
            ->max('lote') ?? 0);

        return max($porFormula, $maxExistente + 1);
    }
}
