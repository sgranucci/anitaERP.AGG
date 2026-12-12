<?php

namespace App\Support\Stock;

use Illuminate\Http\Request;

/**
 * Filtros del informe kilos vendidos totales (Villafranca + Bierzo, l-stkmovint.c).
 */
final class StkmovIntAgrupacionReporteFiltros
{
    public const DTO_COBRO_DEFAULT = 5.0;

    /**
     * @return array{fecha_desde: string, fecha_hasta: string, dto_cobro: float}
     */
    public static function resolverDesdeRequest(Request $request): array
    {
        $fechas = StkmovAgrupacionReporteFiltros::resolverDesdeRequest($request);

        return $fechas + [
            'dto_cobro' => self::dtoCobro($request->input('dto_cobro')),
        ];
    }

    /**
     * @param  array{fecha_desde?: string, fecha_hasta?: string, dto_cobro?: float|string}  $filtros
     * @return array<string, mixed>
     */
    public static function paraQueryString(array $filtros): array
    {
        $query = StkmovAgrupacionReporteFiltros::paraQueryString($filtros);
        $query['dto_cobro'] = number_format(self::dtoCobro($filtros['dto_cobro'] ?? null), 2, '.', '');

        return $query;
    }

    /**
     * @param  array{fecha_desde?: string, fecha_hasta?: string, dto_cobro?: float|string}  $filtros
     */
    public static function subtitulo(array $filtros): string
    {
        $partes = ['x Agrupación (Art + Fecha)'];
        $desde = (string) ($filtros['fecha_desde'] ?? '');
        $hasta = (string) ($filtros['fecha_hasta'] ?? '');
        if ($desde !== '' || $hasta !== '') {
            $partes[] = 'Desde '.StkmovAgrupacionReporteFiltros::fechaHumana($desde)
                .' hasta '.StkmovAgrupacionReporteFiltros::fechaHumana($hasta);
        }
        $partes[] = 'Dto. x cobro: '.number_format(self::dtoCobro($filtros['dto_cobro'] ?? null), 2, ',', '.').'%';
        $partes[] = 'Solo ventas (facturas y notas de crédito)';

        return implode(' · ', $partes);
    }

    public static function dtoCobro(mixed $valor): float
    {
        if ($valor === null || $valor === '') {
            return self::DTO_COBRO_DEFAULT;
        }
        $texto = str_replace(',', '.', trim((string) $valor));
        if (! is_numeric($texto)) {
            return self::DTO_COBRO_DEFAULT;
        }
        $n = (float) $texto;
        if ($n < 0) {
            return 0.0;
        }
        if ($n > 100) {
            return 100.0;
        }

        return round($n, 2);
    }
}
