<?php

namespace App\Support\Ventas;

/**
 * El informe de ventas de artículos suma las viandas como staff.
 * La vianda no genera factura: sin este cruce no aparecen refrigerios ni fruta de personal.
 */
final class GastronomiaVentasArticulosViandaMergeSupport
{
    /** Hasta el 30/11/2026 los reportes ya presentados salen sin viandas, como se emitieron. */
    public const VIGENCIA_DESDE = '2026-12-01';

    /**
     * Primera fecha de jornada (Y-m-d) desde la que se suman viandas, según el período pedido.
     */
    public static function fechaDesdeViandas(string $desde): string
    {
        return max($desde, self::VIGENCIA_DESDE);
    }

    /**
     * @param  list<object{
     *   articulo_id:int,
     *   sku:string,
     *   descripcion:string,
     *   cant_total:float,
     *   cant_externa:float,
     *   importe_externa:float,
     *   cant_invitacion:float,
     *   cant_staff:float
     * }>  $facturadas
     * @param  list<object{
     *   articulo_id:int,
     *   sku:string,
     *   descripcion:string,
     *   cant_staff:float
     * }>  $viandas
     * @return list<object{
     *   articulo_id:int,
     *   sku:string,
     *   descripcion:string,
     *   cant_total:float,
     *   cant_externa:float,
     *   importe_externa:float,
     *   cant_invitacion:float,
     *   cant_staff:float
     * }>
     */
    public static function fusionar(array $facturadas, array $viandas): array
    {
        $porId = [];
        foreach ($facturadas as $fila) {
            $articuloId = (int) ($fila->articulo_id ?? 0);
            if ($articuloId <= 0) {
                continue;
            }
            $porId[$articuloId] = (object) [
                'articulo_id' => $articuloId,
                'sku' => trim((string) ($fila->sku ?? '')),
                'descripcion' => trim((string) ($fila->descripcion ?? '')),
                'cant_total' => round((float) ($fila->cant_total ?? 0), 4),
                'cant_externa' => round((float) ($fila->cant_externa ?? 0), 4),
                'importe_externa' => round((float) ($fila->importe_externa ?? 0), 2),
                'cant_invitacion' => round((float) ($fila->cant_invitacion ?? 0), 4),
                'cant_staff' => round((float) ($fila->cant_staff ?? 0), 4),
                'cant_externa_parcial' => round((float) ($fila->cant_externa_parcial ?? 0), 4),
            ];
        }

        foreach ($viandas as $vianda) {
            $articuloId = (int) ($vianda->articulo_id ?? 0);
            $cantStaff = round((float) ($vianda->cant_staff ?? 0), 4);
            if ($articuloId <= 0 || abs($cantStaff) <= 0.0001) {
                continue;
            }

            if (! isset($porId[$articuloId])) {
                $porId[$articuloId] = (object) [
                    'articulo_id' => $articuloId,
                    'sku' => trim((string) ($vianda->sku ?? '')),
                    'descripcion' => trim((string) ($vianda->descripcion ?? '')),
                    'cant_total' => 0.0,
                    'cant_externa' => 0.0,
                    'importe_externa' => 0.0,
                    'cant_invitacion' => 0.0,
                    'cant_staff' => 0.0,
                    'cant_externa_parcial' => 0.0,
                ];
            }

            $porId[$articuloId]->cant_staff = round($porId[$articuloId]->cant_staff + $cantStaff, 4);
            $porId[$articuloId]->cant_total = round($porId[$articuloId]->cant_total + $cantStaff, 4);
        }

        $out = [];
        foreach ($porId as $fila) {
            if (abs((float) $fila->cant_total) <= 0.0001) {
                continue;
            }
            $out[] = $fila;
        }

        usort($out, static function (object $a, object $b): int {
            return strcasecmp((string) $a->sku, (string) $b->sku);
        });

        return $out;
    }
}
