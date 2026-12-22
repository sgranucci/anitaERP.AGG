<?php

declare(strict_types=1);

namespace App\Support\Stock;

use App\Support\Listado\ListadoCortesSupport;
use App\Support\Listado\ListadoQbeSupport;

/**
 * Catálogo del workbench de artículos estándar (grilla, QBE, cortes).
 */
final class ArticuloListadoColumnas
{
    public const RECURSO = 'stock.articulo';

    /**
     * @var array<string, array{label: string, default: bool, type: string, source: string, attr: string, group: string}>
     */
    public const COLUMNAS = [
        'sku' => ['label' => 'SKU', 'default' => true, 'type' => 'texto', 'source' => 'articulo.sku', 'attr' => 'codigoarticulo', 'group' => 'identificacion'],
        // Cód. barra: disponible en Diseñar vista / QBE; fuera de la vista estándar para que entre la grilla.
        'codigobarra' => ['label' => 'Cód. barra', 'default' => false, 'type' => 'texto', 'source' => 'articulo.codigobarra', 'attr' => 'codigobarra', 'group' => 'identificacion'],
        'descripcion' => ['label' => 'Descripción', 'default' => true, 'type' => 'texto', 'source' => 'articulo.descripcion', 'attr' => 'descripcion', 'group' => 'identificacion'],
        'unidadmedida' => ['label' => 'Unidad', 'default' => true, 'type' => 'texto', 'source' => 'unidadmedida.nombre', 'attr' => 'nombreunidadmedida', 'group' => 'clasificacion'],
        'categoria' => ['label' => 'Categoría', 'default' => true, 'type' => 'texto', 'source' => 'categoria.nombre', 'attr' => 'nombrecategoria', 'group' => 'clasificacion'],
        'tipoarticulo' => ['label' => 'Tipo', 'default' => true, 'type' => 'texto', 'source' => 'tipoarticulo.nombre', 'attr' => 'nombretipoarticulo', 'group' => 'clasificacion'],
        'usoarticulo' => ['label' => 'Uso', 'default' => true, 'type' => 'texto', 'source' => 'usoarticulo.nombre', 'attr' => 'nombreusoarticulo', 'group' => 'clasificacion'],
        'canal' => ['label' => 'Canal', 'default' => true, 'type' => 'texto', 'source' => '', 'attr' => 'canal', 'group' => 'clasificacion'],
        'empresa' => ['label' => 'Empresa', 'default' => true, 'type' => 'texto', 'source' => 'empresa.nombre', 'attr' => 'nombreempresa', 'group' => 'clasificacion'],
        'numeroparte' => ['label' => 'Parte', 'default' => true, 'type' => 'texto', 'source' => 'articulo.numeroparte', 'attr' => 'numeroparte', 'group' => 'partes'],
        'ubicacionparte' => ['label' => 'Ubic.', 'default' => true, 'type' => 'texto', 'source' => 'articulo.ubicacionparte', 'attr' => 'ubicacionparte', 'group' => 'partes'],
        'saldo' => ['label' => 'Saldo', 'default' => true, 'export' => false, 'type' => 'decimal', 'source' => 'saldo_dep.saldo', 'attr' => 'saldo', 'group' => 'stock'],
        'proveedor_art' => ['label' => 'Proveedor', 'default' => false, 'export' => true, 'type' => 'texto', 'source' => 'art_prov.proveedor_nombre', 'attr' => 'proveedor_art', 'group' => 'compras', 'enlace' => 'proveedor', 'enlace_ids' => 'proveedor_ids'],
        'precio_proveedor' => ['label' => 'Precio proveedor', 'default' => false, 'export' => true, 'type' => 'texto', 'source' => 'art_prov.precio_min', 'attr' => 'precio_proveedor', 'group' => 'compras'],
        'nofactura' => ['label' => 'Fact.', 'default' => true, 'type' => 'texto', 'source' => 'articulo.nofactura', 'attr' => 'nofactura', 'group' => 'clasificacion'],
        'skualternativo' => ['label' => 'SKU Alt./Insumo', 'default' => false, 'type' => 'texto', 'source' => 'articulo.skualternativo', 'attr' => 'skualternativo', 'group' => 'identificacion'],
        'unidadesxenvase' => ['label' => 'Unidades x envase', 'default' => false, 'type' => 'decimal', 'source' => 'articulo.unidadesxenvase', 'attr' => 'unidadesxenvase', 'group' => 'stock'],
        'peso' => ['label' => 'Peso', 'default' => false, 'type' => 'decimal', 'source' => 'articulo.peso', 'attr' => 'peso', 'group' => 'stock'],
        'coeficienteconversion' => ['label' => 'Coeficiente de conversión', 'default' => false, 'type' => 'decimal', 'source' => 'articulo.coeficienteconversion', 'attr' => 'coeficienteconversion', 'group' => 'stock'],
        'formula' => ['label' => 'Fórmula', 'default' => false, 'type' => 'entero', 'source' => 'articulo.formula', 'attr' => 'formula', 'group' => 'clasificacion'],
        'estado' => ['label' => 'Estado', 'default' => true, 'type' => 'texto', 'source' => 'articulo.estado', 'attr' => 'estado', 'group' => 'clasificacion'],
        'fecha_alta' => ['label' => 'Fecha de alta', 'default' => false, 'type' => 'fecha', 'source' => 'articulo.created_at', 'attr' => 'created_at', 'group' => 'fechas'],
        'fecha_modificacion' => ['label' => 'Fecha de modificación', 'default' => false, 'type' => 'fecha', 'source' => 'articulo.updated_at', 'attr' => 'updated_at', 'group' => 'fechas'],
        'cuentaventa' => ['label' => 'Cta. contable venta', 'default' => false, 'export' => true, 'type' => 'texto', 'source' => 'cta_cuentaventa.etiqueta', 'attr' => 'cuentaventa', 'group' => 'contable'],
        'cuentacompra' => ['label' => 'Cta. contable compra', 'default' => false, 'export' => true, 'type' => 'texto', 'source' => 'cta_cuentacompra.etiqueta', 'attr' => 'cuentacompra', 'group' => 'contable'],
        'cuentagasto' => ['label' => 'Cta. contable gasto', 'default' => false, 'export' => true, 'type' => 'texto', 'source' => 'cta_cuentagasto.etiqueta', 'attr' => 'cuentagasto', 'group' => 'contable'],
    ];

    /** @return array<string, array{label: string, default: bool, type: string, source: string, attr: string, group: string}> */
    public static function catalogoActivo(): array
    {
        $cols = self::COLUMNAS;
        if (! ArticuloListadoFiltros::filtroCanalActivo()) {
            unset($cols['canal']);
        }
        if (! ArticuloListadoFiltros::filtroEmpresaActivo()) {
            unset($cols['empresa']);
        }

        return $cols;
    }

    /** @return list<string> */
    public static function defaultsVisibles(): array
    {
        $keys = [];
        foreach (self::catalogoActivo() as $key => $meta) {
            if ($meta['default']) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * @param  list<string>  $keys
     * @return list<string>
     */
    public static function normalizarVisibles(array $keys): array
    {
        $catalogo = self::catalogoActivo();
        $out = [];
        foreach ($keys as $key) {
            if (isset($catalogo[$key]) && ! in_array($key, $out, true)) {
                $out[] = $key;
            }
        }

        return $out !== [] ? $out : self::defaultsVisibles();
    }

    public static function valorCelda(object $data, string $key): string
    {
        return match ($key) {
            'sku' => self::primero($data, 'codigoarticulo', 'sku'),
            'unidadmedida' => self::primero($data, 'nombreunidadmedida', 'unidadmedida'),
            'categoria' => self::primero($data, 'nombrecategoria', 'categoria'),
            'tipoarticulo' => self::primero($data, 'nombretipoarticulo', 'tipoarticulo'),
            'usoarticulo' => self::primero($data, 'nombreusoarticulo', 'usoarticulo'),
            'empresa' => ($nombre = self::primero($data, 'nombreempresa', 'empresa')) !== '' ? $nombre : 'Todas',
            'canal' => self::nombresCanal($data),
            'nofactura' => match ((string) ($data->nofactura ?? '')) {
                '0' => 'Facturable',
                '1' => 'No facturable',
                default => self::primero($data, 'nofactura'),
            },
            'estado' => self::textoEstado($data),
            'fecha_alta' => ListadoQbeSupport::formatearFecha(self::primero($data, 'fecha_alta', 'created_at')),
            'fecha_modificacion' => ListadoQbeSupport::formatearFecha(self::primero($data, 'fecha_modificacion', 'updated_at')),
            'saldo' => self::formatearSaldo($data),
            'precio_proveedor' => self::formatearPrecios((string) ($data->precio_proveedor ?? '')),
            'unidadesxenvase', 'peso', 'coeficienteconversion' => self::formatearDecimalArticulo($data->{$key} ?? null),
            'formula' => self::formatearFormula($data->formula ?? null),
            'cuentaventa', 'cuentacompra', 'cuentagasto' => trim((string) ($data->{$key} ?? '')),
            default => (string) ($data->{$key} ?? ''),
        };
    }

    /**
     * Columnas que salen en PDF y Excel. El saldo de depósito se arma en pantalla.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    public static function columnasExportables(array $keys): array
    {
        $catalogo = self::catalogoActivo();
        $out = [];
        foreach ($keys as $key) {
            if (! isset($catalogo[$key]) || in_array($key, $out, true)) {
                continue;
            }
            if (array_key_exists('export', $catalogo[$key]) && ! $catalogo[$key]['export']) {
                continue;
            }
            $out[] = $key;
        }

        if ($out !== []) {
            return $out;
        }

        $defaults = [];
        foreach (self::defaultsVisibles() as $key) {
            if (array_key_exists('export', $catalogo[$key] ?? []) && ! $catalogo[$key]['export']) {
                continue;
            }
            $defaults[] = $key;
        }

        return $defaults;
    }

    /**
     * @return array{select: list<string>, groupBy: list<string>}|null
     */
    public static function sqlAgrupacion(string $key): ?array
    {
        if ($key === 'canal') {
            return null;
        }

        $ordenable = ArticuloListadoFiltros::camposOrdenables()[$key] ?? null;
        if ($ordenable !== null) {
            return ListadoCortesSupport::sqlAgrupacionDefault($key, $ordenable);
        }

        $meta = self::catalogoActivo()[$key] ?? null;
        if ($meta === null || ($meta['source'] ?? '') === '') {
            return null;
        }

        return ListadoCortesSupport::sqlAgrupacionDefault($key, [
            'column' => $meta['source'],
            'attr' => $key,
            'type' => $meta['type'],
        ]);
    }

    private static function formatearSaldo(object $data): string
    {
        if (! isset($data->saldo) || $data->saldo === null || $data->saldo === '') {
            return '';
        }

        return number_format((float) $data->saldo, 2, ',', '.');
    }

    private static function formatearDecimalArticulo(mixed $valor): string
    {
        if ($valor === null || $valor === '') {
            return '';
        }

        return number_format((float) $valor, 6, ',', '.');
    }

    private static function formatearFormula(mixed $valor): string
    {
        if ($valor === null || $valor === '') {
            return '';
        }

        $id = (int) $valor;

        return $id > 0 ? (string) $id : '';
    }

    private static function formatearPrecios(string $lista): string
    {
        $lista = trim($lista);
        if ($lista === '') {
            return '';
        }
        $partes = array_map(static function (string $parte): string {
            $parte = trim($parte);
            if ($parte === '' || ! is_numeric($parte)) {
                return $parte;
            }

            return number_format((float) $parte, 2, ',', '.');
        }, explode(' | ', $lista));

        return implode(' | ', $partes);
    }

    private static function primero(object $data, string ...$keys): string
    {
        foreach ($keys as $key) {
            $valor = trim((string) ($data->{$key} ?? ''));
            if ($valor !== '') {
                return $valor;
            }
        }

        return '';
    }

    private static function nombresCanal(object $data): string
    {
        if (method_exists($data, 'relationLoaded') && $data->relationLoaded('canales')) {
            return $data->canales->pluck('nombre')->filter()->implode(', ');
        }

        return (string) ($data->canal ?? '');
    }

    private static function textoEstado(object $data): string
    {
        if (ArticuloEstadoCanalSupport::uiFerliActiva()) {
            $ef = strtoupper((string) ($data->estado_fabrica ?? $data->estado ?? ''));
            $el = strtoupper((string) ($data->estado_local ?? $data->estado ?? ''));

            return 'Fab '.($ef === 'ACTIVO' ? 'A' : 'I').' / Loc '.($el === 'ACTIVO' ? 'A' : 'I');
        }

        return (string) ($data->estado ?? '');
    }
}
