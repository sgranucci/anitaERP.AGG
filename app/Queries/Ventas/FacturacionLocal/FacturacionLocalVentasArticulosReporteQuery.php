<?php

namespace App\Queries\Ventas\FacturacionLocal;

use App\Support\Ventas\FacturacionLocal\FacturacionLocalVentasArticulosReporteFiltros;
use App\Support\Ventas\FacturacionLocal\RemitoInternoEstadosSupport;
use App\Support\Ventas\FacturacionLocal\RemitoInternoTiposSupport;
use App\Support\Ventas\GastronomiaVentaComprobanteSignoSupport;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ventas del punto de venta local por artículo / combinación-color / talle.
 *
 * Orígenes:
 * - Facturas y NC (venta / venta_emision): mostrador, Facturante y Tiendanube.
 * - REX confirmados (remito_interno / remito_interno_linea) del local ligado al PV.
 *
 * El importe de línea de factura es el precio grabado (ya con IVA).
 * En REX el importe es cantidad × precio de lista grabado en el remito.
 */
final class FacturacionLocalVentasArticulosReporteQuery
{
    private static function cantidadExpr(): string
    {
        return GastronomiaVentaComprobanteSignoSupport::sqlCantidadLineaVenta();
    }

    private static function importeExpr(): string
    {
        return GastronomiaVentaComprobanteSignoSupport::sqlImporteLineaVenta();
    }

    /**
     * Bruto de lista: ve.precio es el unitario grabado y ve.descuento el porcentaje de línea.
     * Importe venta = cantidad firmada × precio. Bruto = ese importe / (1 − dto/100).
     */
    private static function importeBrutoExpr(): string
    {
        $neto = self::importeExpr();
        $dto = 'COALESCE(ve.descuento, 0)';

        return 'CASE WHEN '.$dto.' > 0 AND '.$dto.' < 100'
            .' THEN ('.$neto.') / (1 - '.$dto.' / 100)'
            .' ELSE ('.$neto.') END';
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return list<object{
     *   articulo_id:int,
     *   sku:string,
     *   descripcion:string,
     *   combinacion_id:int|null,
     *   combinacion_codigo:string,
     *   combinacion_nombre:string,
     *   color_id:int|null,
     *   color_codigo:string,
     *   color_nombre:string,
     *   talle_id:int|null,
     *   talle_codigo:string,
     *   talle_nombre:string,
     *   cantidad:float,
     *   importe_bruto:float,
     *   importe:float
     * }>
     */
    public function filasAgregadas(array $filtros): array
    {
        $filas = [];
        if (FacturacionLocalVentasArticulosReporteFiltros::incluyeFacturas($filtros)) {
            $filas = $this->filasDesdeVentas($filtros);
        }
        if (FacturacionLocalVentasArticulosReporteFiltros::incluyeRex($filtros)) {
            $filasRex = $this->filasDesdeRex($filtros);
            $filas = FacturacionLocalVentasArticulosReporteFiltros::incluyeFacturas($filtros)
                ? $this->fusionarFilas($filas, $filasRex)
                : $filasRex;
        }

        usort($filas, static function (object $a, object $b): int {
            $cmp = strcmp((string) $a->sku, (string) $b->sku);
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmp = strcmp(
                (string) ($a->combinacion_codigo ?: $a->color_codigo),
                (string) ($b->combinacion_codigo ?: $b->color_codigo),
            );
            if ($cmp !== 0) {
                return $cmp;
            }

            return strcmp((string) $a->talle_codigo, (string) $b->talle_codigo);
        });

        return $filas;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return list<object>
     */
    private function filasDesdeVentas(array $filtros): array
    {
        $cantidad = self::cantidadExpr();
        $importe = self::importeExpr();
        $importeBruto = self::importeBrutoExpr();
        $abiertoTalle = FacturacionLocalVentasArticulosReporteFiltros::esAbiertoPorTalle($filtros);
        $tieneColor = Schema::hasColumn('venta_emision', 'color_id');

        [$select, $groupBy] = $this->selectGroupArticulo($abiertoTalle, $tieneColor, 've');

        $query = $this->queryBaseLineasVenta($filtros, $tieneColor)
            ->select($select)
            ->selectRaw("SUM({$cantidad}) as cantidad")
            ->selectRaw("SUM({$importeBruto}) as importe_bruto")
            ->selectRaw("SUM({$importe}) as importe")
            ->groupBy($groupBy)
            ->havingRaw("ABS(SUM({$cantidad})) > 0.0001");

        return $this->mapearFilasQuery($query->get(), $abiertoTalle, $tieneColor);
    }

    /**
     * REX confirmados del local ligado a los puntos de venta elegidos.
     *
     * @param  array<string, mixed>  $filtros
     * @return list<object>
     */
    private function filasDesdeRex(array $filtros): array
    {
        $abiertoTalle = FacturacionLocalVentasArticulosReporteFiltros::esAbiertoPorTalle($filtros);
        $tieneColor = Schema::hasColumn('remito_interno_linea', 'color_id');
        $localIds = $this->idsLocalVentaDesdePuntoventa(
            FacturacionLocalVentasArticulosReporteFiltros::idsPuntoventa($filtros),
        );
        if ($localIds === []) {
            return [];
        }

        [$select, $groupBy] = $this->selectGroupArticulo($abiertoTalle, $tieneColor, 'l');

        $query = DB::table('remito_interno_linea as l')
            ->join('remito_interno as ri', 'ri.id', '=', 'l.remito_interno_id')
            ->join('articulo as a', 'a.id', '=', 'l.articulo_id')
            ->leftJoin('combinacion as c', 'c.id', '=', 'l.combinacion_id')
            ->leftJoin('talle as t', 't.id', '=', 'l.talle_id')
            ->where('ri.tipo', RemitoInternoTiposSupport::REX)
            ->where('ri.estado', RemitoInternoEstadosSupport::CONFIRMADO)
            ->whereIn('ri.local_venta_id', $localIds)
            ->whereNotNull('l.articulo_id');

        if ($tieneColor) {
            $query->leftJoin('color as col', 'col.id', '=', 'l.color_id');
        }

        [$desde, $hasta] = FacturacionLocalVentasArticulosReporteFiltros::normalizarRangoFechas(
            (string) ($filtros['fecha_desde'] ?? ''),
            (string) ($filtros['fecha_hasta'] ?? ''),
        );
        if ($desde !== '') {
            $query->whereDate('ri.fecha', '>=', $desde);
        }
        if ($hasta !== '') {
            $query->whereDate('ri.fecha', '<=', $hasta);
        }

        // Cantidad e importe ya vienen firmados en REX (negativo = cambio/devolución).
        // Sin % de descuento persistido en línea: bruto = importe grabado.
        $query->select($select)
            ->selectRaw('SUM(l.cantidad) as cantidad')
            ->selectRaw('SUM(l.importe) as importe_bruto')
            ->selectRaw('SUM(l.importe) as importe')
            ->groupBy($groupBy)
            ->havingRaw('ABS(SUM(l.cantidad)) > 0.0001');

        return $this->mapearFilasQuery($query->get(), $abiertoTalle, $tieneColor);
    }

    /**
     * @param  list<int>  $puntoventaIds
     * @return list<int>
     */
    private function idsLocalVentaDesdePuntoventa(array $puntoventaIds): array
    {
        if ($puntoventaIds === []) {
            return [];
        }

        $desdeCabecera = DB::table('local_venta')
            ->whereIn('puntoventa_id', $puntoventaIds)
            ->pluck('id')
            ->all();

        $desdePivot = [];
        if (Schema::hasTable('local_venta_puntoventa')) {
            $desdePivot = DB::table('local_venta_puntoventa')
                ->whereIn('puntoventa_id', $puntoventaIds)
                ->pluck('local_venta_id')
                ->all();
        }

        $ids = [];
        foreach (array_merge($desdeCabecera, $desdePivot) as $id) {
            $id = (int) $id;
            if ($id > 0 && ! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * @return array{0:list<string|\Illuminate\Database\Query\Expression>,1:list<string>}
     */
    private function selectGroupArticulo(bool $abiertoTalle, bool $tieneColor, string $aliasLinea): array
    {
        $select = [
            $aliasLinea.'.articulo_id',
            'a.sku',
            'a.descripcion',
            $aliasLinea.'.combinacion_id',
            DB::raw('c.codigo as combinacion_codigo'),
            DB::raw('c.nombre as combinacion_nombre'),
        ];
        $groupBy = [
            $aliasLinea.'.articulo_id',
            'a.sku',
            'a.descripcion',
            $aliasLinea.'.combinacion_id',
            'c.codigo',
            'c.nombre',
        ];

        if ($tieneColor) {
            $select[] = $aliasLinea.'.color_id';
            $select[] = DB::raw('col.codigo as color_codigo');
            $select[] = DB::raw('col.nombre as color_nombre');
            $groupBy[] = $aliasLinea.'.color_id';
            $groupBy[] = 'col.codigo';
            $groupBy[] = 'col.nombre';
        }

        if ($abiertoTalle) {
            $select[] = $aliasLinea.'.talle_id';
            $select[] = DB::raw('t.codigo as talle_codigo');
            $select[] = DB::raw('t.nombre as talle_nombre');
            $groupBy[] = $aliasLinea.'.talle_id';
            $groupBy[] = 't.codigo';
            $groupBy[] = 't.nombre';
        }

        return [$select, $groupBy];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, object>|iterable<object>  $rows
     * @return list<object>
     */
    private function mapearFilasQuery(iterable $rows, bool $abiertoTalle, bool $tieneColor): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[] = (object) [
                'articulo_id' => (int) $row->articulo_id,
                'sku' => trim((string) $row->sku),
                'descripcion' => trim((string) $row->descripcion),
                'combinacion_id' => isset($row->combinacion_id) && $row->combinacion_id !== null
                    ? (int) $row->combinacion_id
                    : null,
                'combinacion_codigo' => trim((string) ($row->combinacion_codigo ?? '')),
                'combinacion_nombre' => trim((string) ($row->combinacion_nombre ?? '')),
                'color_id' => $tieneColor && isset($row->color_id) && $row->color_id !== null
                    ? (int) $row->color_id
                    : null,
                'color_codigo' => $tieneColor ? trim((string) ($row->color_codigo ?? '')) : '',
                'color_nombre' => $tieneColor ? trim((string) ($row->color_nombre ?? '')) : '',
                'talle_id' => $abiertoTalle && isset($row->talle_id) && $row->talle_id !== null
                    ? (int) $row->talle_id
                    : null,
                'talle_codigo' => $abiertoTalle ? trim((string) ($row->talle_codigo ?? '')) : '',
                'talle_nombre' => $abiertoTalle ? trim((string) ($row->talle_nombre ?? '')) : '',
                'cantidad' => round((float) ($row->cantidad ?? 0), 4),
                'importe_bruto' => round((float) ($row->importe_bruto ?? 0), 2),
                'importe' => round((float) ($row->importe ?? 0), 2),
            ];
        }

        return $out;
    }

    /**
     * @param  list<object>  $a
     * @param  list<object>  $b
     * @return list<object>
     */
    private function fusionarFilas(array $a, array $b): array
    {
        $map = [];
        foreach (array_merge($a, $b) as $row) {
            $key = implode('|', [
                (int) $row->articulo_id,
                (int) ($row->combinacion_id ?? 0),
                (int) ($row->color_id ?? 0),
                (int) ($row->talle_id ?? 0),
            ]);
            if (! isset($map[$key])) {
                $map[$key] = clone $row;
                continue;
            }
            $map[$key]->cantidad = round((float) $map[$key]->cantidad + (float) $row->cantidad, 4);
            $map[$key]->importe_bruto = round((float) $map[$key]->importe_bruto + (float) $row->importe_bruto, 2);
            $map[$key]->importe = round((float) $map[$key]->importe + (float) $row->importe, 2);
        }

        $out = [];
        foreach ($map as $row) {
            if (abs((float) $row->cantidad) <= 0.0001) {
                continue;
            }
            $out[] = $row;
        }

        return $out;
    }

    private function queryBaseLineasVenta(array $filtros, bool $tieneColor): Builder
    {
        $query = DB::table('venta_emision as ve')
            ->join('venta as v', 'v.id', '=', 've.venta_id')
            ->join('tipotransaccion as tt', 'tt.id', '=', 'v.tipotransaccion_id')
            ->join('articulo as a', 'a.id', '=', 've.articulo_id')
            ->leftJoin('combinacion as c', 'c.id', '=', 've.combinacion_id')
            ->leftJoin('talle as t', 't.id', '=', 've.talle_id')
            ->whereNotNull('ve.articulo_id');

        $puntoventaIds = FacturacionLocalVentasArticulosReporteFiltros::idsPuntoventa($filtros);
        if ($puntoventaIds === []) {
            $query->whereRaw('1 = 0');
        } else {
            $query->whereIn('v.puntoventa_id', $puntoventaIds);
        }

        if ($tieneColor) {
            $query->leftJoin('color as col', 'col.id', '=', 've.color_id');
        }

        [$desde, $hasta] = FacturacionLocalVentasArticulosReporteFiltros::normalizarRangoFechas(
            (string) ($filtros['fecha_desde'] ?? ''),
            (string) ($filtros['fecha_hasta'] ?? ''),
        );
        if ($desde !== '') {
            $query->whereDate('v.fecha', '>=', $desde);
        }
        if ($hasta !== '') {
            $query->whereDate('v.fecha', '<=', $hasta);
        }

        return $query;
    }
}
