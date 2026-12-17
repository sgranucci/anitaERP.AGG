<?php

declare(strict_types=1);

namespace App\Support\Ventas;

use Illuminate\Support\Facades\Cache;

/**
 * Snapshot de Facturación y cobranzas: file cache por usuario + firma de filtros.
 * Evita reconsultar ERP/Anita al paginar / exportar el mismo criterio.
 */
final class FacturacionCobranzasReporteCacheSupport
{
    private const TTL_HORAS = 4;

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function firma(array $filtros): string
    {
        $base = FacturacionCobranzasListadoFiltros::paraQueryString($filtros);
        ksort($base);

        return md5(json_encode($base, JSON_UNESCAPED_UNICODE) ?: '');
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function cacheKey(array $filtros): string
    {
        $userId = (int) (auth()->id() ?? 0);

        return 'facturacion_cobranzas_reporte_v1_'.$userId.'_'.self::firma($filtros);
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @param  array{
     *   filas: list<array<string, mixed>>,
     *   totales: array<string, float|int>,
     *   errores: list<string>,
     *   avisos: list<string>
     * }  $resultado
     */
    public static function guardar(array $filtros, array $resultado): void
    {
        Cache::store('file')->put(self::cacheKey($filtros), [
            'firma' => self::firma($filtros),
            'resultado' => [
                'filas' => array_values($resultado['filas'] ?? []),
                'totales' => $resultado['totales'] ?? [],
                'errores' => array_values($resultado['errores'] ?? []),
                'avisos' => array_values($resultado['avisos'] ?? []),
            ],
        ], now()->addHours(self::TTL_HORAS));
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array{
     *   filas: list<array<string, mixed>>,
     *   totales: array<string, float|int>,
     *   errores: list<string>,
     *   avisos: list<string>
     * }|null
     */
    public static function recuperar(array $filtros): ?array
    {
        $firma = self::firma($filtros);
        $pack = Cache::store('file')->get(self::cacheKey($filtros));
        if (! is_array($pack) || ($pack['firma'] ?? '') !== $firma) {
            return null;
        }

        $resultado = $pack['resultado'] ?? null;
        if (! is_array($resultado) || ! isset($resultado['filas']) || ! is_array($resultado['filas'])) {
            return null;
        }

        return [
            'filas' => array_values($resultado['filas']),
            'totales' => is_array($resultado['totales'] ?? null) ? $resultado['totales'] : [],
            'errores' => array_values(is_array($resultado['errores'] ?? null) ? $resultado['errores'] : []),
            'avisos' => array_values(is_array($resultado['avisos'] ?? null) ? $resultado['avisos'] : []),
        ];
    }
}
