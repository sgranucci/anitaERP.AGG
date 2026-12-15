<?php

namespace App\Support\Ventas;

use App\Support\Database\SqlDialectSupport;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;

final class KiloPedidoListadoFiltros
{
    public const TIPOS_LISTADO = [
        'ABRE' => 'Abre ítems de pedidos',
        'TOTAL' => 'Totales de pedidos',
    ];

    /** l-pedkilo.c: el batch y la opción 1 arrancan en Todos (pendientes y cumplidos). */
    public const ESTADO_DEFAULT = 'TODO';

    public const ESTADOS = [
        'TODO' => 'Pendientes y cumplidos',
        'PENDIENTE' => 'Pendientes',
    ];

    /** Columna de kilos a mostrar (Anita: teórico vs pesado). */
    public const TIPO_KILO_DEFAULT = 'TEORICO';

    public const TIPOS_KILO = [
        'TEORICO' => 'Kilos teóricos',
        'PESADO' => 'Kilos reales (pesados)',
    ];

    private const REPARTO_HASTA_ABIERTO = 999999;

    /**
     * @return array<string, mixed>
     */
    public static function resolverDesdeRequest(Request $request): array
    {
        $tipolistado = strtoupper(trim((string) $request->input('tipolistado', 'TOTAL')));
        if (! array_key_exists($tipolistado, self::TIPOS_LISTADO)) {
            $tipolistado = 'TOTAL';
        }

        $estado = strtoupper(trim((string) $request->input('estado', self::ESTADO_DEFAULT)));
        if (! array_key_exists($estado, self::ESTADOS)) {
            $estado = self::ESTADO_DEFAULT;
        }

        $tipoKilo = strtoupper(trim((string) $request->input('tipo_kilo', self::TIPO_KILO_DEFAULT)));
        if (! array_key_exists($tipoKilo, self::TIPOS_KILO)) {
            $tipoKilo = self::TIPO_KILO_DEFAULT;
        }

        $repartoDesde = trim((string) $request->input('reparto_desde', $request->input('codigodesdetransporte', '')));
        $repartoHasta = trim((string) $request->input('reparto_hasta', $request->input('codigohastatransporte', '')));

        [$repartoDesde, $repartoHasta] = self::normalizarRangoRepartos($repartoDesde, $repartoHasta);

        $articuloDesde = self::normalizarSku($request->input('articulo_desde', $request->input('desde_sku', '')));
        $articuloHasta = self::normalizarSku($request->input('articulo_hasta', $request->input('hasta_sku', '')));
        [$articuloDesde, $articuloHasta] = self::normalizarRangoArticulos($articuloDesde, $articuloHasta);

        $fechaDesde = trim((string) $request->input('fecha_desde', $request->input('desdefecha', date('Y-m-d'))));
        $fechaHasta = trim((string) $request->input('fecha_hasta', $request->input('hastafecha', date('Y-m-d'))));

        return [
            'fecha_desde' => $fechaDesde,
            'fecha_hasta' => $fechaHasta,
            'reparto_desde' => $repartoDesde,
            'reparto_hasta' => $repartoHasta,
            'articulo_desde' => $articuloDesde,
            'articulo_hasta' => $articuloHasta,
            'tipolistado' => $tipolistado,
            'estado' => $estado,
            'tipo_kilo' => $tipoKilo,
        ];
    }

    public static function normalizarSku(mixed $valor): string
    {
        return strtoupper(trim((string) $valor));
    }

    /**
     * @return array{0: string, 1: string}
     */
    public static function normalizarRangoArticulos(string $desde, string $hasta): array
    {
        $desde = self::normalizarSku($desde);
        $hasta = self::normalizarSku($hasta);

        if ($desde !== '' && $hasta !== '' && strcmp($desde, $hasta) > 0) {
            return [$hasta, $desde];
        }

        return [$desde, $hasta];
    }

    /**
     * Rango opcional de SKU (vacío = sin filtro).
     *
     * @param  EloquentBuilder|\Illuminate\Database\Query\Builder  $query
     */
    public static function aplicarFiltroArticuloEnQuery($query, string $desde, string $hasta, string $columna = 'articulo.sku'): void
    {
        [$desde, $hasta] = self::normalizarRangoArticulos($desde, $hasta);

        if ($desde === '' && $hasta === '') {
            return;
        }

        if ($desde !== '') {
            $query->where($columna, '>=', $desde);
        }
        if ($hasta !== '') {
            $query->where($columna, '<=', $hasta);
        }
    }

    /**
     * Filtro en memoria para líneas Anita (SKU ya normalizado a mayúsculas).
     */
    public static function pasaFiltroArticuloSku(string $sku, string $desde, string $hasta): bool
    {
        $sku = self::normalizarSku($sku);
        [$desde, $hasta] = self::normalizarRangoArticulos($desde, $hasta);

        if ($desde === '' && $hasta === '') {
            return true;
        }
        if ($sku === '') {
            return false;
        }
        if ($desde !== '' && strcmp($sku, $desde) < 0) {
            return false;
        }
        if ($hasta !== '' && strcmp($sku, $hasta) > 0) {
            return false;
        }

        return true;
    }

    public static function usaKiloPesado(array $filtros): bool
    {
        return strtoupper((string) ($filtros['tipo_kilo'] ?? self::TIPO_KILO_DEFAULT)) === 'PESADO';
    }

    public static function etiquetaColumnaKilo(array $filtros): string
    {
        $tipo = strtoupper((string) ($filtros['tipo_kilo'] ?? self::TIPO_KILO_DEFAULT));

        return self::TIPOS_KILO[$tipo] ?? self::TIPOS_KILO[self::TIPO_KILO_DEFAULT];
    }

    /**
     * @return array{0: string, 1: string}
     */
    public static function normalizarRangoRepartos(string $desde, string $hasta): array
    {
        $desde = trim($desde);
        $hasta = trim($hasta);

        if (str_contains($desde, '/')) {
            $partes = array_map('trim', explode('/', $desde, 2));
            $desde = $partes[0] ?? '';
            if (($partes[1] ?? '') !== '') {
                $hasta = $partes[1];
            }
        }

        if ($desde === '' && $hasta !== '' && ! self::esListaRepartos($hasta)) {
            $desde = '1';
        }

        if (! self::esListaRepartos($desde)) {
            $desdeNum = self::codigoRepartoANumero($desde);
            $hastaNum = self::codigoRepartoANumero($hasta);
            if ($desdeNum !== null && $hastaNum !== null
                && $hastaNum !== self::REPARTO_HASTA_ABIERTO
                && $desdeNum > $hastaNum) {
                [$desde, $hasta] = [(string) $hastaNum, (string) $desdeNum];
            }
        }

        return [$desde, $hasta];
    }

    public static function esListaRepartos(string $valor): bool
    {
        return str_contains($valor, ',') || str_contains($valor, ';');
    }

    /**
     * @param  EloquentBuilder|\Illuminate\Database\Query\Builder  $query
     */
    public static function aplicarFiltroRepartoEnQuery($query, string $desde, string $hasta): void
    {
        $desde = trim($desde);
        $hasta = trim($hasta);

        if ($desde === '' && $hasta === '') {
            return;
        }

        $query->whereNotNull('transporte.id');

        if (self::esListaRepartos($desde)) {
            $codigos = self::parseListaRepartos($desde);
            if ($codigos === []) {
                return;
            }

            $query->where(function ($q) use ($codigos) {
                foreach ($codigos as $codigo) {
                    $q->orWhere('transporte.codigo', $codigo);
                }
            });

            return;
        }

        $desdeNum = self::codigoRepartoANumero($desde);
        $hastaNum = self::codigoRepartoANumero($hasta);

        if ($desdeNum === null) {
            return;
        }

        if ($hasta === '' || $hastaNum === null || $hastaNum === self::REPARTO_HASTA_ABIERTO) {
            $query->where('transporte.codigo', $desde);

            return;
        }

        if ($desdeNum > $hastaNum) {
            [$desdeNum, $hastaNum] = [$hastaNum, $desdeNum];
        }

        $query->whereRaw(SqlDialectSupport::castEntero('transporte.codigo').' BETWEEN ? AND ?', [$desdeNum, $hastaNum]);
    }

    /**
     * l-pedkilo.c: Todos incluye facturados y deja afuera suspendidos y anulados.
     * Pendientes es la opción 2 (cabecera todavía sin facturar).
     *
     * @param  EloquentBuilder|\Illuminate\Database\Query\Builder  $query
     */
    public static function aplicarFiltroEstadoEnQuery($query, string $estado): void
    {
        if ($estado === 'PENDIENTE') {
            $query->where('pedido.estadopedido', 'Pendiente');

            return;
        }

        $query->whereNotIn('pedido.estadopedido', ['Anulado', 'Suspendido']);
    }

    /**
     * Restringe la consulta al vendedor del usuario y sus asociados (El Bierzo).
     * Sin efecto si $vendedorIds está vacío (admin / sin permiso listar-clientes-vendedor).
     *
     * @param  EloquentBuilder|\Illuminate\Database\Query\Builder  $query
     * @param  list<int>  $vendedorIds
     */
    public static function aplicarFiltroVendedorUsuarioEnQuery($query, array $vendedorIds, string $columna = 'cliente.vendedor_id'): void
    {
        if ($vendedorIds === []) {
            return;
        }

        $query->whereIn($columna, $vendedorIds);
    }

    /**
     * @return list<string>
     */
    public static function parseListaRepartos(string $valor): array
    {
        $partes = preg_split('/[,;]+/', $valor) ?: [];

        return array_values(array_unique(array_filter(array_map(
            static fn ($c) => trim((string) $c),
            $partes,
        ), static fn ($c) => $c !== '')));
    }

    public static function codigoRepartoANumero(?string $codigo): ?int
    {
        $codigo = trim((string) $codigo);
        if ($codigo === '' || ! ctype_digit($codigo)) {
            return null;
        }

        return (int) $codigo;
    }

    public static function esRepartoHastaAbierto(string $hasta): bool
    {
        return self::codigoRepartoANumero($hasta) === self::REPARTO_HASTA_ABIERTO;
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function tieneCriteriosAplicados(array $filtros): bool
    {
        return trim((string) ($filtros['fecha_desde'] ?? '')) !== ''
            && trim((string) ($filtros['fecha_hasta'] ?? '')) !== '';
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public static function paraQueryString(array $filtros): array
    {
        $hasta = (string) ($filtros['reparto_hasta'] ?? '');

        return array_filter([
            'fecha_desde' => (string) ($filtros['fecha_desde'] ?? ''),
            'fecha_hasta' => (string) ($filtros['fecha_hasta'] ?? ''),
            'reparto_desde' => (string) ($filtros['reparto_desde'] ?? ''),
            'reparto_hasta' => self::esRepartoHastaAbierto($hasta) ? '' : $hasta,
            'articulo_desde' => (string) ($filtros['articulo_desde'] ?? ''),
            'articulo_hasta' => (string) ($filtros['articulo_hasta'] ?? ''),
            'tipolistado' => (string) ($filtros['tipolistado'] ?? 'TOTAL'),
            'estado' => (string) ($filtros['estado'] ?? self::ESTADO_DEFAULT),
            'tipo_kilo' => (string) ($filtros['tipo_kilo'] ?? self::TIPO_KILO_DEFAULT),
            'consultar' => 1,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function formatearRepartoTexto(array $filtros): string
    {
        $desde = trim((string) ($filtros['reparto_desde'] ?? ''));
        $hasta = trim((string) ($filtros['reparto_hasta'] ?? ''));

        if ($desde === '' && $hasta === '') {
            return 'Todos';
        }

        if (self::esListaRepartos($desde)) {
            return 'Repartos '.implode(', ', self::parseListaRepartos($desde));
        }

        if ($hasta !== '' && ! self::esRepartoHastaAbierto($hasta)) {
            return $desde.' al '.$hasta;
        }

        return 'Reparto '.$desde;
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function formatearPeriodoTexto(array $filtros): string
    {
        $desde = trim((string) ($filtros['fecha_desde'] ?? ''));
        $hasta = trim((string) ($filtros['fecha_hasta'] ?? ''));

        if ($desde === '' || $hasta === '') {
            return '';
        }

        return date('d/m/Y', strtotime($desde)).' – '.date('d/m/Y', strtotime($hasta));
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function formatearArticuloTexto(array $filtros): string
    {
        $desde = self::normalizarSku($filtros['articulo_desde'] ?? '');
        $hasta = self::normalizarSku($filtros['articulo_hasta'] ?? '');

        if ($desde === '' && $hasta === '') {
            return 'Todos';
        }

        if ($desde !== '' && $hasta !== '') {
            return $desde === $hasta ? $desde : $desde.' al '.$hasta;
        }

        if ($desde !== '') {
            return 'Desde '.$desde;
        }

        return 'Hasta '.$hasta;
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function formatearTipoKiloTexto(array $filtros): string
    {
        return self::etiquetaColumnaKilo($filtros);
    }
}
