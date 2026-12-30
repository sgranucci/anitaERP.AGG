<?php

namespace App\Support\Stock;

use Illuminate\Http\Request;

/**
 * Filtros del informe kilos vendidos totales (Villafranca + Bierzo, l-stkmovint.c).
 *
 * `linea` elige qué Anita leer: Bierzo, Villafranca o ambos. No es empresa del ERP
 * ni depende de las empresas asignadas al usuario.
 */
final class StkmovIntAgrupacionReporteFiltros
{
    public const DTO_COBRO_DEFAULT = 5.0;

    public const LINEA_TODOS = 'todos';

    public const LINEA_BIERZO = 'bierzo';

    public const LINEA_VILLAFRANCA = 'villafranca';

    /**
     * @return array{fecha_desde: string, fecha_hasta: string, dto_cobro: float, linea: string}
     */
    public static function resolverDesdeRequest(Request $request): array
    {
        $fechas = StkmovAgrupacionReporteFiltros::resolverDesdeRequest($request);

        return $fechas + [
            'dto_cobro' => self::dtoCobro($request->input('dto_cobro')),
            'linea' => self::linea($request->input('linea')),
        ];
    }

    /**
     * @param  array{fecha_desde?: string, fecha_hasta?: string, dto_cobro?: float|string, linea?: string}  $filtros
     * @return array<string, mixed>
     */
    public static function paraQueryString(array $filtros): array
    {
        $query = StkmovAgrupacionReporteFiltros::paraQueryString($filtros);
        $query['dto_cobro'] = number_format(self::dtoCobro($filtros['dto_cobro'] ?? null), 2, '.', '');
        $query['linea'] = self::linea($filtros['linea'] ?? null);

        return $query;
    }

    /**
     * @param  array{fecha_desde?: string, fecha_hasta?: string, dto_cobro?: float|string, linea?: string}  $filtros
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
        $partes[] = 'Línea: '.self::etiquetaLinea($filtros['linea'] ?? null);
        $partes[] = 'Dto. x cobro: '.number_format(self::dtoCobro($filtros['dto_cobro'] ?? null), 2, ',', '.').'%';
        $partes[] = 'Solo ventas (facturas y notas de crédito)';

        return implode(' · ', $partes);
    }

    public static function linea(mixed $valor): string
    {
        $linea = strtolower(trim((string) $valor));
        if ($linea === self::LINEA_BIERZO || $linea === self::LINEA_VILLAFRANCA) {
            return $linea;
        }

        return self::LINEA_TODOS;
    }

    public static function etiquetaLinea(mixed $valor): string
    {
        return match (self::linea($valor)) {
            self::LINEA_BIERZO => 'Bierzo',
            self::LINEA_VILLAFRANCA => 'Villafranca',
            default => 'Todos',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function opcionesLinea(): array
    {
        return [
            self::LINEA_BIERZO => 'Bierzo',
            self::LINEA_VILLAFRANCA => 'Villafranca',
            self::LINEA_TODOS => 'Todos',
        ];
    }

    public static function leeVillafranca(mixed $valor): bool
    {
        return self::linea($valor) !== self::LINEA_BIERZO;
    }

    public static function leeBierzo(mixed $valor): bool
    {
        return self::linea($valor) !== self::LINEA_VILLAFRANCA;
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
