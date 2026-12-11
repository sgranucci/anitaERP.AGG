<?php

namespace App\Support\Stock;

use Illuminate\Http\Request;

/**
 * Filtros del informe kilos vendidos totales (Villafranca + Bierzo, l-stkmovint.c).
 */
final class StkmovIntAgrupacionReporteFiltros
{
    /**
     * @return array{fecha_desde: string, fecha_hasta: string}
     */
    public static function resolverDesdeRequest(Request $request): array
    {
        return StkmovAgrupacionReporteFiltros::resolverDesdeRequest($request);
    }

    /**
     * @param  array{fecha_desde?: string, fecha_hasta?: string}  $filtros
     * @return array<string, mixed>
     */
    public static function paraQueryString(array $filtros): array
    {
        return StkmovAgrupacionReporteFiltros::paraQueryString($filtros);
    }

    /**
     * @param  array{fecha_desde?: string, fecha_hasta?: string}  $filtros
     * @param  list<string>  $codigos
     */
    public static function subtitulo(array $filtros, array $codigos): string
    {
        $partes = ['x Agrupación · Villafranca + Bierzo'];
        $desde = (string) ($filtros['fecha_desde'] ?? '');
        $hasta = (string) ($filtros['fecha_hasta'] ?? '');
        if ($desde !== '' || $hasta !== '') {
            $partes[] = 'Desde '.StkmovAgrupacionReporteFiltros::fechaHumana($desde)
                .' hasta '.StkmovAgrupacionReporteFiltros::fechaHumana($hasta);
        }
        if ($codigos !== []) {
            $partes[] = 'Comprobantes '.implode(', ', $codigos);
        }
        $partes[] = 'Kilos vendidos totales (stkmov)';

        return implode(' · ', $partes);
    }
}
