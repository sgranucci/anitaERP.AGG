<?php

declare(strict_types=1);

namespace App\Support\Stock;

use App\Support\Listado\ListadoCortesSupport;
use App\Support\Listado\ListadoOrdenamientoSupport;
use App\Support\Listado\ListadoQbeSupport;

/**
 * Catálogo único de columnas del workbench de recepciones de proveedor
 * (pantalla, export, QBE y etiquetas).
 */
final class RecepcionProveedorListadoColumnas
{
    public const RECURSO = 'stock.recepcion_proveedor';

    public const GRUPO_RECEPCION = 'recepcion';

    public const GRUPO_PARTES = 'partes';

    public const GRUPO_CIRCUITO = 'circuito';

    public const GRUPO_CONTROL = 'control';

    /** @var array<string, string> */
    public const GRUPOS = [
        self::GRUPO_RECEPCION => 'Recepción',
        self::GRUPO_PARTES => 'Empresa / proveedor',
        self::GRUPO_CIRCUITO => 'Circuito de compras',
        self::GRUPO_CONTROL => 'Control',
    ];

    /** @var array<string, array<string, mixed>> */
    public const COLUMNAS = [
        'id' => [
            'label' => 'ID',
            'default' => false,
            'export' => true,
            'filterable' => true,
            'type' => 'entero',
            'source' => 'recepcion_proveedor.id',
            'attr' => 'id',
            'group' => self::GRUPO_RECEPCION,
            'ancho' => 56,
        ],
        'numerorecepcion' => [
            'label' => 'Nº recepción',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'entero',
            'source' => 'recepcion_proveedor.numerorecepcion',
            'attr' => 'numerorecepcion',
            'group' => self::GRUPO_RECEPCION,
            'ancho' => 90,
        ],
        'fecha' => [
            'label' => 'Fecha',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'fecha',
            'source' => 'recepcion_proveedor.fecha',
            'attr' => 'fecha',
            'group' => self::GRUPO_RECEPCION,
            'ancho' => 76,
        ],
        'tipo' => [
            'label' => 'Tipo',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'recepcion_proveedor.tipo',
            'attr' => 'tipo',
            'group' => self::GRUPO_RECEPCION,
            'ancho' => 110,
        ],
        'com_origen' => [
            'label' => 'COM origen',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'entero',
            'source' => 'rp_origen.numerorecepcion',
            'attr' => 'numerorecepcion_origen',
            'group' => self::GRUPO_RECEPCION,
            'ancho' => 80,
        ],
        'numeroordencompra' => [
            'label' => 'OC',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'entero',
            'source' => 'ordencompra.numeroordencompra',
            'attr' => 'numeroordencompra',
            'group' => self::GRUPO_PARTES,
            'ancho' => 64,
        ],
        'nombreproveedor' => [
            'label' => 'Proveedor',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'proveedor.nombre',
            'attr' => 'nombreproveedor',
            'group' => self::GRUPO_PARTES,
            'ancho' => 200,
        ],
        'nombreempresa' => [
            'label' => 'Empresa',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'empresa.nombre',
            'attr' => 'nombreempresa',
            'group' => self::GRUPO_PARTES,
            'ancho' => 96,
        ],
        'estado' => [
            'label' => 'Estado',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'recepcion_proveedor.estado',
            'attr' => 'estado',
            'group' => self::GRUPO_RECEPCION,
            'ancho' => 96,
        ],
        'numerofactura' => [
            'label' => 'Remito/Fact.',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'recepcion_proveedor.numerofactura',
            'attr' => 'numerofactura',
            'group' => self::GRUPO_RECEPCION,
            'ancho' => 110,
        ],
        'factura_numero' => [
            'label' => 'Factura CxP',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'rp_fac.factura_numero',
            'attr' => 'factura_numero',
            'group' => self::GRUPO_CIRCUITO,
            'ancho' => 110,
            'enlace' => 'comprobante_proveedor',
            'enlace_ids' => 'factura_ids',
        ],
        'pago_numero' => [
            'label' => 'Orden de pago',
            'default' => true,
            'export' => true,
            'filterable' => true,
            'type' => 'texto',
            'source' => 'rp_pago.pago_numero',
            'attr' => 'pago_numero',
            'group' => self::GRUPO_CIRCUITO,
            'ancho' => 110,
            'enlace' => 'pagoproveedor',
            'enlace_ids' => 'pago_ids',
        ],
        'diferencias' => [
            'label' => 'Diferencias',
            'default' => true,
            'export' => true,
            'filterable' => false,
            'type' => 'texto',
            'source' => '',
            'attr' => 'resumen_diferencias',
            'group' => self::GRUPO_CONTROL,
            'ancho' => 110,
        ],
        'fecha_alta' => [
            'label' => 'Fecha de alta',
            'default' => false,
            'export' => true,
            'filterable' => true,
            'type' => 'fecha',
            'source' => 'recepcion_proveedor.created_at',
            'attr' => 'created_at',
            'group' => self::GRUPO_CONTROL,
        ],
        'fecha_modificacion' => [
            'label' => 'Fecha de modificación',
            'default' => false,
            'export' => true,
            'filterable' => true,
            'type' => 'fecha',
            'source' => 'recepcion_proveedor.updated_at',
            'attr' => 'updated_at',
            'group' => self::GRUPO_CONTROL,
        ],
    ];

    /**
     * Claves que dependen del join de circuito (factura / orden de pago).
     *
     * @var list<string>
     */
    public const CLAVES_CIRCUITO = ['factura_numero', 'pago_numero'];

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function catalogoActivo(): array
    {
        return self::COLUMNAS;
    }

    /**
     * @return list<string>
     */
    public static function defaultsVisibles(): array
    {
        $keys = [];
        foreach (self::catalogoActivo() as $key => $meta) {
            if (! empty($meta['default'])) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * @param  list<string>|null  $solicitadas
     * @return list<string>
     */
    public static function normalizarVisibles(?array $solicitadas): array
    {
        $permitidas = array_keys(self::catalogoActivo());
        if ($solicitadas === null || $solicitadas === []) {
            return self::defaultsVisibles();
        }
        $keys = [];
        foreach ($solicitadas as $key) {
            $key = (string) $key;
            if (in_array($key, $permitidas, true) && ! in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }

        return $keys === [] ? self::defaultsVisibles() : $keys;
    }

    /**
     * @return array<string, array{label: string, type: string, column: string, group?: string}>
     */
    public static function camposFiltrables(): array
    {
        $out = [];
        foreach (self::catalogoActivo() as $key => $meta) {
            if (empty($meta['filterable']) || ($meta['source'] ?? '') === '') {
                continue;
            }
            $out[$key] = [
                'label' => $meta['label'],
                'type' => $meta['type'],
                'column' => $meta['source'],
                'group' => $meta['group'] ?? '',
            ];
        }

        return $out;
    }

    /**
     * @return array<string, array{label: string, type: string, column: string}>
     */
    public static function camposOrdenables(): array
    {
        $out = [];
        foreach (self::camposFiltrables() as $key => $meta) {
            $column = (string) $meta['column'];
            if (! ListadoOrdenamientoSupport::esColumnaSqlSegura($column)) {
                continue;
            }
            $out[$key] = [
                'label' => $meta['label'],
                'type' => $meta['type'],
                'column' => $column,
            ];
        }

        return $out;
    }

    public static function resumenDiferencias(object $data): string
    {
        $partes = [];
        if (! empty($data->fl_precio_pendiente_aprobacion)) {
            $partes[] = '$ OC';
        }
        if (! empty($data->fl_precio_diferencia)) {
            $partes[] = 'P';
        }
        if (! empty($data->fl_diferencia_cantidad)) {
            $partes[] = 'C';
        }
        if (! empty($data->fl_articulo_extra)) {
            $partes[] = 'A';
        }
        if (! empty($data->fl_faltante_oc)) {
            $partes[] = 'F';
        }
        if (! empty($data->fl_laboratorio)) {
            $partes[] = 'LAB';
        }

        return implode(' ', $partes);
    }

    public static function valorCelda(object $data, string $key): string
    {
        if ($key === 'tipo') {
            $tipo = trim((string) ($data->tipo ?? ''));
            $deps = is_array($data->deps_confirmadas ?? null) ? $data->deps_confirmadas : [];
            foreach ($deps as $dep) {
                $tipo .= ' · DEP '.($dep['numerorecepcion'] ?? '');
            }

            return $tipo;
        }
        if ($key === 'com_origen') {
            return trim((string) ($data->numerorecepcion_origen ?? ''));
        }
        if ($key === 'estado') {
            return RecepcionProveedorEstados::etiqueta($data->estado ?? null);
        }
        if ($key === 'diferencias') {
            return self::resumenDiferencias($data);
        }

        $meta = self::catalogoActivo()[$key] ?? null;
        if ($meta === null) {
            return '';
        }
        $attr = (string) ($meta['attr'] ?? $key);
        $valor = $data->{$attr} ?? '';
        $type = (string) ($meta['type'] ?? 'texto');
        if ($type === 'fecha') {
            if ($valor instanceof \DateTimeInterface) {
                $valor = $valor->format('Y-m-d H:i:s');
            }

            return ListadoQbeSupport::formatearFecha($valor);
        }

        return trim((string) $valor);
    }

    /**
     * @return array{select: list<string>, groupBy: list<string>}|null
     */
    public static function sqlAgrupacion(string $key): ?array
    {
        $meta = self::catalogoActivo()[$key] ?? [];

        return ListadoCortesSupport::sqlAgrupacionDefault($key, $meta);
    }
}
