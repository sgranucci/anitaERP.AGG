<?php

declare(strict_types=1);

namespace App\Support\Configuracion\Sircip;

use App\Models\Stock\Articulo;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Reconocimiento de los renglones SIRCIP de un comprobante y exclusión de artículos de la base.
 *
 * La leyenda de la guía operativa («Percepción SIRCIP …») no empieza con «Perc.» como el resto de
 * las percepciones de IIBB: los listados y asientos que reconocen la percepción por el texto
 * del concepto usan esConcepto() para no dejarla afuera.
 */
final class SircipConceptoSupport
{
    /** @var array<int, bool> */
    private static array $excluidos = [];

    public static function esConcepto(string $concepto): bool
    {
        return stripos($concepto, 'SIRCIP') !== false;
    }

    /** Bien de uso / insumo de fórmula: su neto no integra la base de SIRCIP. */
    public static function articuloExcluido(?int $articuloId): bool
    {
        if ($articuloId === null || $articuloId <= 0) {
            return false;
        }
        if (! array_key_exists($articuloId, self::$excluidos)) {
            try {
                self::$excluidos[$articuloId] = Schema::hasColumn('articulo', 'sin_percepcion_sircip')
                    && (bool) Articulo::query()->whereKey($articuloId)->value('sin_percepcion_sircip');
            } catch (Throwable) {
                self::$excluidos[$articuloId] = false;
            }
        }

        return self::$excluidos[$articuloId];
    }
}
