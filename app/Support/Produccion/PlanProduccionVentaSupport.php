<?php

namespace App\Support\Produccion;

use App\Support\Stock\SurmarSupport;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Venta de Bierzo y Villafranca para la planificación. Hasta la fecha de corte sale de Anita; después, del ERP.
 */
final class PlanProduccionVentaSupport
{
    public const PARAMETRO_CORTE = 'anita_hasta';

    /** Respaldo mientras la configuración esté vacía; la pantalla lo muestra y permite cambiarlo. */
    private const CORTE_INICIAL = '2026-11-30';

    /** Último día (Y-m-d) que se lee de Anita. */
    public static function fechaCorte(): string
    {
        $valor = Schema::hasTable('produccion_plan_parametro')
            ? trim((string) DB::table('produccion_plan_parametro')->where('clave', self::PARAMETRO_CORTE)->value('valor'))
            : '';

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) ? $valor : self::CORTE_INICIAL;
    }

    /**
     * Kilos netos vendidos por SKU en el rango.
     *
     * @param  list<string>  $skus
     * @return array{por_sku: array<string, float>, aviso: string}
     */
    public static function ventasKgPorSku(string $desde, string $hasta, array $skus): array
    {
        $skus = self::normalizar($skus);
        $porSku = array_fill_keys($skus, 0.0);
        [$anita, $erp] = self::tramos($desde, $hasta);
        $aviso = '';

        if ($anita !== null) {
            $leido = PlanProduccionAnitaSupport::ventasKgPorSku($anita[0], $anita[1], $skus);
            $aviso = $leido['aviso'];
            foreach ($leido['por_sku'] as $sku => $kg) {
                $porSku[$sku] = ($porSku[$sku] ?? 0) + $kg;
            }
        }
        if ($erp !== null) {
            $filas = self::consulta($erp[0], $erp[1], $skus)
                ->groupBy('a.sku')
                ->selectRaw('a.sku, -SUM(am.cantidad) AS kg')
                ->get();
            foreach ($filas as $fila) {
                $porSku[$fila->sku] = ($porSku[$fila->sku] ?? 0) + (float) $fila->kg;
            }
        }

        return ['por_sku' => array_map(fn ($kg) => round($kg, 3), $porSku), 'aviso' => $aviso];
    }

    /**
     * Unidades netas vendidas por SKU y día.
     *
     * @param  list<string>  $skus
     * @return array{por_sku: array<string, array<string, float>>, aviso: string} sku => Y-m-d => unidades
     */
    public static function ventasUnidadesPorDia(string $desde, string $hasta, array $skus): array
    {
        $skus = self::normalizar($skus);
        [$anita, $erp] = self::tramos($desde, $hasta);
        $leido = $anita !== null
            ? PlanProduccionAnitaSupport::ventasUnidadesPorDia($anita[0], $anita[1], $skus)
            : ['por_sku' => [], 'aviso' => ''];

        if ($erp !== null) {
            // pieza se graba sin signo también en las notas de crédito: la dirección la da cantidad.
            $filas = self::consulta($erp[0], $erp[1], $skus)
                ->groupBy('a.sku', 'v.fecha')
                ->selectRaw('a.sku, v.fecha, -SUM(SIGN(am.cantidad) * ABS(COALESCE(am.pieza, 0))) AS unidades')
                ->get();
            foreach ($filas as $fila) {
                $fecha = substr((string) $fila->fecha, 0, 10);
                $leido['por_sku'][$fila->sku][$fecha] = ($leido['por_sku'][$fila->sku][$fecha] ?? 0) + (float) $fila->unidades;
            }
        }

        return $leido;
    }

    /** @param  list<string>  $skus */
    private static function consulta(string $desde, string $hasta, array $skus): Builder
    {
        return DB::table('venta as v')
            ->join('puntoventa as pv', 'pv.id', '=', 'v.puntoventa_id')
            ->join('articulo_movimiento as am', 'am.venta_id', '=', 'v.id')
            ->join('articulo as a', 'a.id', '=', 'am.articulo_id')
            ->where('pv.empresa_id', '!=', SurmarSupport::EMPRESA_ID)
            ->whereBetween('v.fecha', [$desde, $hasta])
            ->whereIn('a.sku', $skus);
    }

    /** @return array{0: array{0: string, 1: string}|null, 1: array{0: string, 1: string}|null} tramo Anita, tramo ERP */
    private static function tramos(string $desde, string $hasta): array
    {
        $corte = self::fechaCorte();
        $inicioErp = Carbon::parse($corte)->addDay()->toDateString();

        return [
            $desde <= $corte ? [$desde, min($hasta, $corte)] : null,
            $hasta > $corte ? [max($desde, $inicioErp), $hasta] : null,
        ];
    }

    /**
     * @param  list<string>  $skus
     * @return list<string>
     */
    private static function normalizar(array $skus): array
    {
        return array_values(array_unique(array_filter(array_map('strval', $skus))));
    }
}
