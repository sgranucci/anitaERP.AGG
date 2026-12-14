<?php

namespace App\Support\Ventas;

use App\Support\Stock\ArticuloSumaKilosSupport;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * F5 remito Z: kilos del día desde el ERP (venta + venta_emision de PV Villafranca).
 *
 * FAC y ND suman; NC restan. Remitos, cobranzas y otros tipos no entran.
 * No lee Anita (/usr2/villafranca): usa los comprobantes ya grabados en anitaERP.
 */
final class RemitoKilosVillafrancaSupport
{
    /**
     * Signo de kilos según abreviatura de tipo (FAC/ND/NC).
     * NC → -1, FAC/ND → +1, resto (REM, cobranzas, etc.) → 0.
     */
    public static function signoTipo(string $tipoAnita): int
    {
        $tipo = strtoupper(preg_replace('/[^A-Z0-9]/', '', trim($tipoAnita)) ?? '');
        if ($tipo === '') {
            return 0;
        }

        if (str_starts_with($tipo, 'NC')) {
            return -1;
        }
        if (str_starts_with($tipo, 'ND')) {
            return 1;
        }
        if (str_starts_with($tipo, 'FA') || $tipo === 'FCE') {
            return 1;
        }

        return 0;
    }

    public static function fechaHoy(): Carbon
    {
        return Carbon::today();
    }

    public static function fechaAnitaHoy(): int
    {
        return (int) self::fechaHoy()->format('Ymd');
    }

    public static function esLineaExcluida(string $sku): bool
    {
        return ArticuloSumaKilosSupport::excluyeSkuDeKilos($sku);
    }

    public static function normalizarSku(string $sku): string
    {
        $sku = trim($sku);
        $sinCeros = ltrim($sku, '0');

        return $sinCeros !== '' ? $sinCeros : $sku;
    }

    /**
     * Lee venta+venta_emision Villafranca del día y agrega kilos por SKU (ya firmados).
     *
     * @return array{ok: bool, error?: string, fecha: string, fecha_anita: int, items: list<array<string, mixed>>, comprobantes: int}
     */
    public static function agregarKilosDelDia(int $transporteId): array
    {
        $fecha = self::fechaHoy();
        $fechaAnita = self::fechaAnitaHoy();
        $base = [
            'ok' => false,
            'fecha' => $fecha->toDateString(),
            'fecha_anita' => $fechaAnita,
            'items' => [],
            'comprobantes' => 0,
        ];

        if ($transporteId <= 0) {
            $base['error'] = 'Reparto inválido';

            return $base;
        }

        $pvDivision = PedidoFacturaAnitaArchivosSupport::idsPuntoVentaDivision();
        if ($pvDivision === []) {
            $base['error'] = 'No hay puntos de venta Villafranca configurados';

            return $base;
        }

        $filas = DB::table('venta as v')
            ->join('tipotransaccion as tt', 'tt.id', '=', 'v.tipotransaccion_id')
            ->join('venta_emision as e', 'e.venta_id', '=', 'v.id')
            ->leftJoin('articulo as a', 'a.id', '=', 'e.articulo_id')
            ->whereDate('v.fecha', $fecha->toDateString())
            ->where('v.transporte_id', $transporteId)
            ->whereIn('v.puntoventa_id', $pvDivision)
            ->orderBy('v.id')
            ->orderBy('e.id')
            ->get([
                'v.id as venta_id',
                'tt.abreviatura as tipo_abrev',
                'a.sku as articulo_sku',
                'e.detalle as linea_detalle',
                'a.descripcion as articulo_descripcion',
                'e.cantidad',
                'e.pieza',
                'e.caja',
                'e.precio',
                'e.incluyeimpuesto',
            ]);

        if ($filas->isEmpty()) {
            $base['error'] = 'No hay comprobantes del día en Villafranca para ese reparto';

            return $base;
        }

        $agg = [];
        $ventasConSigno = [];
        foreach ($filas as $fila) {
            $signo = self::signoTipo((string) ($fila->tipo_abrev ?? ''));
            if ($signo === 0) {
                continue;
            }
            $ventasConSigno[(int) $fila->venta_id] = true;
            self::acumularLinea($agg, [
                'sku' => (string) ($fila->articulo_sku ?? ''),
                'descripcion' => trim((string) ($fila->linea_detalle ?? '')) !== ''
                    ? trim((string) $fila->linea_detalle)
                    : trim((string) ($fila->articulo_descripcion ?? '')),
                'kilo' => (float) ($fila->cantidad ?? 0),
                'pieza' => (float) ($fila->pieza ?? 0),
                'caja' => (float) ($fila->caja ?? 0),
                'precio' => (float) ($fila->precio ?? 0),
                'incluyeimpuesto' => $fila->incluyeimpuesto ?? 'N',
            ], $signo);
        }

        if ($ventasConSigno === []) {
            $base['error'] = 'No hay comprobantes del día en Villafranca para ese reparto';

            return $base;
        }

        if ($agg === []) {
            $base['error'] = 'No hay ítems con kilos en Villafranca para ese reparto';

            return $base;
        }

        $base['ok'] = true;
        $base['items'] = array_values($agg);
        $base['comprobantes'] = count($ventasConSigno);

        return $base;
    }

    /**
     * @param  array<string, array<string, mixed>>  $agg
     * @param  array<string, mixed>  $linea  claves: sku|compa_articulo, kilo|compa_cantidad, pieza|compa_pieza, …
     */
    public static function acumularLinea(array &$agg, array $linea, int $signo): void
    {
        if ($signo === 0) {
            return;
        }

        $skuRaw = trim((string) ($linea['sku'] ?? $linea['compa_articulo'] ?? ''));
        if (self::esLineaExcluida($skuRaw)) {
            return;
        }

        $sku = self::normalizarSku($skuRaw);
        $kilo = (float) ($linea['kilo'] ?? $linea['compa_cantidad'] ?? 0);
        $pieza = (float) ($linea['pieza'] ?? $linea['compa_pieza'] ?? 0);
        $caja = (float) ($linea['caja'] ?? 0);
        if ($kilo == 0.0 && $pieza == 0.0 && $caja == 0.0) {
            return;
        }

        if (! isset($agg[$sku])) {
            $descripcion = trim((string) ($linea['descripcion'] ?? $linea['compa_desc'] ?? ''));
            $agg[$sku] = [
                'sku' => $sku,
                'sku_anita' => $skuRaw,
                'descripcion' => $descripcion,
                'kilo' => 0.0,
                'pieza' => 0.0,
                'caja' => 0.0,
                'precio' => 0.0,
                'incluyeimpuesto' => self::incluyeImpuestoRemito(
                    $linea['incluyeimpuesto'] ?? $linea['compa_incl_imp'] ?? 'N'
                ),
            ];
        }

        $agg[$sku]['kilo'] += $kilo * $signo;
        $agg[$sku]['pieza'] += $pieza * $signo;
        $agg[$sku]['caja'] += $caja * $signo;

        $precio = (float) ($linea['precio'] ?? $linea['compa_precio'] ?? 0);
        if ($precio > 0 && $agg[$sku]['precio'] <= 0) {
            $agg[$sku]['precio'] = $precio;
        }
        if (trim((string) ($agg[$sku]['descripcion'] ?? '')) === '') {
            $agg[$sku]['descripcion'] = trim((string) ($linea['descripcion'] ?? $linea['compa_desc'] ?? ''));
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public static function aplicarPorcentaje(array $items, float $porcentaje): array
    {
        $factor = 1.0 - ($porcentaje / 100.0);
        $out = [];
        foreach ($items as $row) {
            // a-remito.c / a-comprob.c: Round(..., 1) al aplicar % Villafranca
            $row['kilo'] = VillafrancaFacturacionSupport::redondearCantidadDivision((float) $row['kilo'] * $factor);
            $row['pieza'] = VillafrancaFacturacionSupport::redondearCantidadDivision((float) ($row['pieza'] ?? 0) * $factor);
            $row['caja'] = VillafrancaFacturacionSupport::redondearCantidadDivision((float) ($row['caja'] ?? 0) * $factor);
            if ($row['kilo'] == 0.0 && $row['pieza'] == 0.0) {
                continue;
            }
            $out[] = $row;
        }

        return $out;
    }

    private static function incluyeImpuestoRemito(mixed $valor): string
    {
        return FacturaLineaPrecioImpresionSupport::precioIncluyeImpuesto($valor) ? 'S' : 'N';
    }
}
