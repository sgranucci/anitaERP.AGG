<?php

declare(strict_types=1);

namespace App\Support\Contable\LibroIvaDigital;

use Illuminate\Support\Facades\DB;

/**
 * Movimientos de caja revertidos cuyo original y anulación caen en el mismo período: se compensan y no se informan.
 *
 * Si la anulación es de otro mes, cada uno cuenta en el suyo. Si alguno conserva un comprobante de compras,
 * el comprobante está en el libro y la anulación tiene que seguir contando.
 */
final class LibroIvaMovimientosAnuladosSupport
{
    /**
     * @return list<int>  ids de caja_movimiento (originales y anulaciones)
     */
    public static function idsDelPeriodo(int $empresaId, string $desde, string $hasta): array
    {
        $pares = DB::table('caja_movimiento as o')
            ->join('caja_movimiento as r', 'r.id', '=', 'o.caja_movimiento_revertido_por_id')
            ->where('o.empresa_id', $empresaId)
            ->where('r.empresa_id', $empresaId)
            ->whereBetween('o.fecha', [$desde, $hasta])
            ->whereBetween('r.fecha', [$desde, $hasta])
            ->whereNotExists(fn ($q) => $q->from('comprobante_proveedor as cp')
                ->where(fn ($w) => $w->whereColumn('cp.caja_movimiento_id', 'o.id')->orWhereColumn('cp.caja_movimiento_id', 'r.id')))
            ->get(['o.id as original_id', 'r.id as anulacion_id']);

        return $pares->flatMap(static fn (object $p): array => [(int) $p->original_id, (int) $p->anulacion_id])
            ->unique()->values()->all();
    }

    /**
     * @return list<int>  ids de asiento de esos movimientos
     */
    public static function asientosDelPeriodo(int $empresaId, string $desde, string $hasta): array
    {
        $movimientos = self::idsDelPeriodo($empresaId, $desde, $hasta);
        if ($movimientos === []) {
            return [];
        }

        return DB::table('asiento')
            ->whereIn('caja_movimiento_id', $movimientos)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }
}
