<?php

namespace App\Support\Stock;

use App\Support\Ventas\KiloPedidoListadoFiltros;
use Illuminate\Http\Request;

/**
 * Filtros del informe de incidencia de mercadería en el mercado (Anita l-incmerc.c).
 */
final class IncidenciaMercaderiaMercadoReporteFiltros
{
    public const TIPO_TOTALES = 1;

    public const TIPO_REPARTO = 2;

    public const TIPO_PROVINCIA = 3;

    /** @var array<int, string> */
    public const TIPOS_LISTADO = [
        self::TIPO_TOTALES => 'Totales por artículo',
        self::TIPO_REPARTO => 'Columnas por reparto',
        self::TIPO_PROVINCIA => 'Columnas por provincia',
    ];

    /**
     * @return array{
     *   tipo_listado: int,
     *   fecha_desde: string,
     *   fecha_hasta: string,
     *   articulo_desde: string,
     *   articulo_hasta: string,
     *   vendedor_desde: string,
     *   vendedor_hasta: string,
     *   reparto_desde: string,
     *   reparto_hasta: string,
     *   provincia_desde: string,
     *   provincia_hasta: string
     * }
     */
    public static function resolverDesdeRequest(Request $request): array
    {
        $tipo = (int) $request->input('tipo_listado', self::TIPO_TOTALES);
        if (! array_key_exists($tipo, self::TIPOS_LISTADO)) {
            $tipo = self::TIPO_TOTALES;
        }

        $desde = self::fecha($request->input('fecha_desde'));
        $hasta = self::fecha($request->input('fecha_hasta'));
        if ($desde !== '' && $hasta !== '' && $desde > $hasta) {
            [$desde, $hasta] = [$hasta, $desde];
        }

        $articuloDesde = KiloPedidoListadoFiltros::normalizarSku($request->input('articulo_desde', ''));
        $articuloHasta = KiloPedidoListadoFiltros::normalizarSku($request->input('articulo_hasta', ''));
        [$articuloDesde, $articuloHasta] = KiloPedidoListadoFiltros::normalizarRangoArticulos($articuloDesde, $articuloHasta);

        [$repartoDesde, $repartoHasta] = KiloPedidoListadoFiltros::normalizarRangoRepartos(
            trim((string) $request->input('reparto_desde', '')),
            trim((string) $request->input('reparto_hasta', '')),
        );

        [$vendedorDesde, $vendedorHasta] = self::normalizarRangoCodigo(
            trim((string) $request->input('vendedor_desde', '')),
            trim((string) $request->input('vendedor_hasta', '')),
        );

        [$provinciaDesde, $provinciaHasta] = self::normalizarRangoCodigo(
            trim((string) $request->input('provincia_desde', '')),
            trim((string) $request->input('provincia_hasta', '')),
        );

        return [
            'tipo_listado' => $tipo,
            'fecha_desde' => $desde,
            'fecha_hasta' => $hasta,
            'articulo_desde' => $articuloDesde,
            'articulo_hasta' => $articuloHasta,
            'vendedor_desde' => $vendedorDesde,
            'vendedor_hasta' => $vendedorHasta,
            'reparto_desde' => $repartoDesde,
            'reparto_hasta' => $repartoHasta,
            'provincia_desde' => $provinciaDesde,
            'provincia_hasta' => $provinciaHasta,
        ];
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public static function paraQueryString(array $filtros): array
    {
        return array_filter([
            'tipo_listado' => (int) ($filtros['tipo_listado'] ?? self::TIPO_TOTALES),
            'fecha_desde' => $filtros['fecha_desde'] ?? null,
            'fecha_hasta' => $filtros['fecha_hasta'] ?? null,
            'articulo_desde' => $filtros['articulo_desde'] ?? null,
            'articulo_hasta' => $filtros['articulo_hasta'] ?? null,
            'vendedor_desde' => $filtros['vendedor_desde'] ?? null,
            'vendedor_hasta' => $filtros['vendedor_hasta'] ?? null,
            'reparto_desde' => $filtros['reparto_desde'] ?? null,
            'reparto_hasta' => $filtros['reparto_hasta'] ?? null,
            'provincia_desde' => $filtros['provincia_desde'] ?? null,
            'provincia_hasta' => $filtros['provincia_hasta'] ?? null,
            'consultar' => 1,
        ], static fn ($v) => $v !== null && $v !== '');
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function subtitulo(array $filtros): string
    {
        $tipo = (int) ($filtros['tipo_listado'] ?? self::TIPO_TOTALES);
        $partes = [self::TIPOS_LISTADO[$tipo] ?? 'Totales por artículo'];
        $desde = (string) ($filtros['fecha_desde'] ?? '');
        $hasta = (string) ($filtros['fecha_hasta'] ?? '');
        if ($desde !== '' || $hasta !== '') {
            $partes[] = 'Desde '.self::fechaHumana($desde).' hasta '.self::fechaHumana($hasta);
        }
        $partes[] = self::textoRango('Art.', $filtros['articulo_desde'] ?? '', $filtros['articulo_hasta'] ?? '');
        $partes[] = self::textoRango('Vend.', $filtros['vendedor_desde'] ?? '', $filtros['vendedor_hasta'] ?? '');
        $partes[] = self::textoRango('Reparto', $filtros['reparto_desde'] ?? '', $filtros['reparto_hasta'] ?? '');
        $partes[] = self::textoRango('Prov.', $filtros['provincia_desde'] ?? '', $filtros['provincia_hasta'] ?? '');

        return implode(' · ', array_values(array_filter($partes)));
    }

    public static function fechaHumana(?string $ymd): string
    {
        $ymd = trim((string) $ymd);
        if ($ymd === '' || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m)) {
            return '…';
        }

        return $m[3].'/'.$m[2].'/'.$m[1];
    }

    private static function fecha(mixed $valor): string
    {
        $valor = trim((string) $valor);
        if ($valor === '') {
            return '';
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valor)) {
            return $valor;
        }
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $valor, $m)) {
            return $m[3].'-'.$m[2].'-'.$m[1];
        }

        return '';
    }

    /**
     * @return array{0: string, 1: string}
     */
    private static function normalizarRangoCodigo(string $desde, string $hasta): array
    {
        $desde = trim($desde);
        $hasta = trim($hasta);
        if ($desde !== '' && $hasta !== '' && self::codigoEntero($desde) > self::codigoEntero($hasta)) {
            return [$hasta, $desde];
        }

        return [$desde, $hasta];
    }

    public static function codigoEntero(string $codigo): int
    {
        $codigo = trim($codigo);
        if ($codigo === '' || ! preg_match('/^-?\d+$/', $codigo)) {
            return 0;
        }

        return (int) $codigo;
    }

    public static function pasaRangoCodigo(string $codigo, string $desde, string $hasta): bool
    {
        if ($desde === '' && $hasta === '') {
            return true;
        }
        $n = self::codigoEntero($codigo);
        if ($desde !== '' && $n < self::codigoEntero($desde)) {
            return false;
        }
        if ($hasta !== '' && $n > self::codigoEntero($hasta)) {
            return false;
        }

        return true;
    }

    private static function textoRango(string $etiqueta, string $desde, string $hasta): string
    {
        if ($desde === '' && $hasta === '') {
            return '';
        }
        if ($desde !== '' && $hasta !== '') {
            return $etiqueta.' '.$desde.' a '.$hasta;
        }
        if ($desde !== '') {
            return $etiqueta.' desde '.$desde;
        }

        return $etiqueta.' hasta '.$hasta;
    }
}
