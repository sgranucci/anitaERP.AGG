<?php

namespace App\Support\Ventas;

use Illuminate\Http\Request;

/**
 * Tilde «criterio nuevo» de los reportes de artículos de gastronomía.
 *
 * Sin tilde (default) el reporte sale con el método anterior. Con el tilde se activan juntos,
 * para cualquier fecha: componentes de promo sin cantidad ni costo, reparto del costo en
 * descuentos parciales y viandas como staff.
 */
final class GastronomiaCriterioNuevoSupport
{
    public const CAMPO = 'criterio_nuevo';

    public static function desdeRequest(Request $request): bool
    {
        return $request->boolean(self::CAMPO);
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function activo(array $filtros): bool
    {
        return ! empty($filtros[self::CAMPO]);
    }

    /**
     * Solo viaja en la URL cuando está tildado.
     *
     * @param  array<string, mixed>  $filtros
     * @return array<string, int>
     */
    public static function paraQueryString(array $filtros): array
    {
        return self::activo($filtros) ? [self::CAMPO => 1] : [];
    }

    /**
     * Sufijo para el subtítulo de PDF / Excel. Vacío con el método anterior.
     *
     * @param  array<string, mixed>  $filtros
     */
    public static function sufijoSubtitulo(array $filtros): string
    {
        return self::activo($filtros) ? ' · Criterio nuevo' : '';
    }
}
