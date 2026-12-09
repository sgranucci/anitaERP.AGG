<?php

namespace App\Queries\Ventas;

use App\Models\Stock\Linea;
use App\Support\Ventas\EstadisticaVentasLineaArticulosListadoFiltros;
use App\Support\Ventas\GastronomiaVentaComprobanteSignoSupport;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Agrega ventas (FAC − NC) por línea y artículo, con neto gravado firmado.
 */
final class EstadisticaVentasLineaArticulosQuery
{
    /**
     * @param  array<string, mixed>  $filtros
     * @param  list<int>  $puntoventaIds
     * @return list<object{
     *   linea_id:int,
     *   codigolinea:string,
     *   nombrelinea:string,
     *   articulo_id:int,
     *   sku:string,
     *   descripcion:string,
     *   cantidad:float,
     *   neto_gravado:float
     * }>
     */
    public function filasAgregadas(array $filtros, array $puntoventaIds): array
    {
        if ($puntoventaIds === []) {
            return [];
        }

        $cantidad = GastronomiaVentaComprobanteSignoSupport::sqlCantidadLineaVenta();
        $importe = GastronomiaVentaComprobanteSignoSupport::sqlImporteLineaVenta();
        $netoGravado = $this->sqlNetoGravadoLinea($importe);

        $query = $this->queryBase($filtros, $puntoventaIds)
            ->select([
                DB::raw('COALESCE(a.linea_id, 0) as linea_id'),
                DB::raw("COALESCE(l.codigo, '') as codigolinea"),
                DB::raw("COALESCE(l.nombre, '(sin línea)') as nombrelinea"),
                've.articulo_id',
                'a.sku',
                'a.descripcion',
            ])
            ->selectRaw("SUM({$cantidad}) as cantidad")
            ->selectRaw("SUM({$netoGravado}) as neto_gravado")
            ->groupBy([
                DB::raw('COALESCE(a.linea_id, 0)'),
                DB::raw("COALESCE(l.codigo, '')"),
                DB::raw("COALESCE(l.nombre, '(sin línea)')"),
                've.articulo_id',
                'a.sku',
                'a.descripcion',
            ])
            ->havingRaw("ABS(SUM({$cantidad})) > 0.0001 OR ABS(SUM({$netoGravado})) > 0.0001")
            ->orderByRaw("COALESCE(l.codigo, 'zzzz')")
            ->orderBy('a.sku');

        $out = [];
        foreach ($query->get() as $row) {
            $out[] = (object) [
                'linea_id' => (int) ($row->linea_id ?? 0),
                'codigolinea' => trim((string) ($row->codigolinea ?? '')),
                'nombrelinea' => trim((string) ($row->nombrelinea ?? '')),
                'articulo_id' => (int) $row->articulo_id,
                'sku' => trim((string) $row->sku),
                'descripcion' => trim((string) $row->descripcion),
                'cantidad' => round((float) ($row->cantidad ?? 0), 4),
                'neto_gravado' => round((float) ($row->neto_gravado ?? 0), 2),
            ];
        }

        return $out;
    }

    /**
     * Neto gravado de la línea:
     * - precio con IVA incluido → importe / (1 + tasa/100) si tasa > 0
     * - precio neto → importe si tasa > 0
     * - exento / tasa 0 → 0 (no es gravado)
     */
    private function sqlNetoGravadoLinea(string $importeExpr): string
    {
        $tasa = 'COALESCE(imp.valor, 0)';
        $incluye = "UPPER(TRIM(COALESCE(ve.incluyeimpuesto, '')))";
        $esConIva = '('.$incluye." IN ('1','S','SI','Y','YES'))";

        return 'CASE'
            .' WHEN '.$tasa.' <= 0 THEN 0'
            .' WHEN '.$esConIva.' THEN ('.$importeExpr.') / (1 + ('.$tasa.') / 100)'
            .' ELSE ('.$importeExpr.')'
            .' END';
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @param  list<int>  $puntoventaIds
     */
    private function queryBase(array $filtros, array $puntoventaIds): Builder
    {
        $query = DB::table('venta_emision as ve')
            ->join('venta as v', 'v.id', '=', 've.venta_id')
            ->join('tipotransaccion as tt', 'tt.id', '=', 'v.tipotransaccion_id')
            ->join('articulo as a', 'a.id', '=', 've.articulo_id')
            ->leftJoin('linea as l', 'l.id', '=', 'a.linea_id')
            ->leftJoin('impuesto as imp', 'imp.id', '=', 've.impuesto_id')
            ->whereNotNull('ve.articulo_id')
            ->whereIn('v.puntoventa_id', $puntoventaIds);

        if (Schema::hasColumn('tipotransaccion', 'iva_ventas')) {
            $query->where('tt.iva_ventas', true);
        }
        $query->whereRaw("UPPER(TRIM(COALESCE(tt.abreviatura, ''))) <> 'PRE'");

        [$desde, $hasta] = EstadisticaVentasLineaArticulosListadoFiltros::normalizarRangoFechas(
            (string) ($filtros['fecha_desde'] ?? ''),
            (string) ($filtros['fecha_hasta'] ?? ''),
        );
        if ($desde !== '') {
            $query->whereDate('v.fecha', '>=', $desde);
        }
        if ($hasta !== '') {
            $query->whereDate('v.fecha', '<=', $hasta);
        }

        $mventaId = (int) ($filtros['mventa_id'] ?? 0);
        if ($mventaId > 0) {
            $query->where('a.mventa_id', $mventaId);
        }

        $lineaDesde = (int) ($filtros['linea_desde_id'] ?? 0);
        $lineaHasta = (int) ($filtros['linea_hasta_id'] ?? 0);
        $codDesde = $lineaDesde > 0
            ? trim((string) (Linea::query()->whereKey($lineaDesde)->value('codigo') ?? ''))
            : '';
        $codHasta = $lineaHasta > 0
            ? trim((string) (Linea::query()->whereKey($lineaHasta)->value('codigo') ?? ''))
            : '';
        if ($codDesde !== '' && $codHasta !== '') {
            if ($codDesde > $codHasta) {
                [$codDesde, $codHasta] = [$codHasta, $codDesde];
            }
            $query->whereNotNull('a.linea_id')
                ->whereBetween(DB::raw("COALESCE(l.codigo, '')"), [$codDesde, $codHasta]);
        } elseif ($codDesde !== '') {
            $query->whereNotNull('a.linea_id')
                ->whereRaw("COALESCE(l.codigo, '') >= ?", [$codDesde]);
        } elseif ($codHasta !== '') {
            $query->whereNotNull('a.linea_id')
                ->whereRaw("COALESCE(l.codigo, '') <= ?", [$codHasta]);
        } elseif ($lineaDesde > 0 || $lineaHasta > 0) {
            // Fallback por id si la línea no tiene código cargado.
            if ($lineaDesde > 0 && $lineaHasta > 0) {
                $query->whereBetween('a.linea_id', [min($lineaDesde, $lineaHasta), max($lineaDesde, $lineaHasta)]);
            } elseif ($lineaDesde > 0) {
                $query->where('a.linea_id', $lineaDesde);
            } else {
                $query->where('a.linea_id', $lineaHasta);
            }
        }

        return $query;
    }
}
