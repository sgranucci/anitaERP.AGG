<?php

declare(strict_types=1);

namespace App\Support\Ventas\FacturacionLocal;

use Illuminate\Support\Facades\DB;

/**
 * Búsqueda numérica del listado Facturas Local.
 *
 * Resolver los ids primero evita el OR con LIKE '%n%' y los EXISTS correlacionados
 * sobre todo `venta` (incidente 17/12/2026: ~63 s y ~275 millones de filas por consulta).
 */
final class FacturacionLocalFacturasBusquedaSupport
{
    /**
     * @return list<int>
     */
    public static function idsVentaPorNumero(int $id, string $busqueda, string $numeroComprobantePadded): array
    {
        if ($id <= 0 || $busqueda === '') {
            return [];
        }

        $ids = [];

        $ventaIds = DB::table('venta')
            ->where(function ($q) use ($id, $busqueda, $numeroComprobantePadded) {
                $q->where('id', $id)
                    ->orWhere('numerocomprobante', $id)
                    ->orWhere('codigo', 'like', '%'.$busqueda.'%')
                    ->orWhere('codigo', 'like', '%-'.$numeroComprobantePadded)
                    ->orWhere('cae', 'like', '%'.$busqueda.'%');
            })
            ->pluck('id');
        foreach ($ventaIds as $ventaId) {
            $ids[(int) $ventaId] = true;
        }

        $cobranzaVentaId = DB::table('cobranza')->where('id', $id)->value('venta_id');
        if ((int) $cobranzaVentaId > 0) {
            $ids[(int) $cobranzaVentaId] = true;
        }

        $cajaVentaIds = DB::table('caja_movimiento')
            ->where('cobranza_id', $id)
            ->whereNotNull('venta_id')
            ->pluck('venta_id');
        foreach ($cajaVentaIds as $ventaId) {
            if ((int) $ventaId > 0) {
                $ids[(int) $ventaId] = true;
            }
        }

        return array_map('intval', array_keys($ids));
    }
}
