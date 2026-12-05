<?php

namespace App\Support\Stock;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Universo de combinaciones contra el que se compara la foto del local.
 *
 * local_o_stock: activas en local, o activas con saldo > 0 del artículo en algún depósito.
 * activas: estado = A.
 * todas: sin filtro (catálogo histórico completo).
 */
final class CombinacionFotoUniversoSupport
{
    public const LOCAL_O_STOCK = 'local_o_stock';

    public const ACTIVAS = 'activas';

    public const TODAS = 'todas';

    public static function modo(?string $override = null): string
    {
        $modo = mb_strtolower(trim((string) ($override ?? config('combinacion_busqueda_foto.vision_universo', self::LOCAL_O_STOCK))));

        return in_array($modo, [self::LOCAL_O_STOCK, self::ACTIVAS, self::TODAS], true) ? $modo : self::LOCAL_O_STOCK;
    }

    /**
     * @param  EloquentBuilder|QueryBuilder  $query  con la tabla `combinacion` (sin alias) en el FROM o JOIN
     */
    public static function aplicar($query, ?string $modo = null)
    {
        $modo = self::modo($modo);
        if ($modo === self::TODAS) {
            return $query;
        }
        if ($modo === self::ACTIVAS) {
            return $query->where('combinacion.estado', 'A');
        }

        // El saldo es por artículo: sin exigir combinación activa entran colores discontinuados.
        return $query->where(function ($w) {
            $w->where('combinacion.estado_local', 'A')
                ->orWhere(function ($x) {
                    $x->where('combinacion.estado', 'A')
                        ->whereIn('combinacion.articulo_id', function (QueryBuilder $sub) {
                            $sub->select('articulo_id')
                                ->from('articulo_saldo_deposito')
                                ->where('cantidad', '>', 0);
                        });
                });
        });
    }

    /**
     * @return array<int,true>
     */
    public static function idsCombinacion(?string $modo = null): array
    {
        static $cache = [];
        $modo = self::modo($modo);
        if (isset($cache[$modo])) {
            return $cache[$modo];
        }

        $ids = self::aplicar(DB::table('combinacion')->select('combinacion.id'), $modo)
            ->pluck('combinacion.id')
            ->all();

        return $cache[$modo] = array_fill_keys(array_map('intval', $ids), true);
    }

    public static function etiqueta(?string $modo = null): string
    {
        return match (self::modo($modo)) {
            self::ACTIVAS => 'combinaciones activas',
            self::TODAS => 'todo el catálogo',
            default => 'activas en local o con stock',
        };
    }
}
