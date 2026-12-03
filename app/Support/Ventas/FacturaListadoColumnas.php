<?php

declare(strict_types=1);

namespace App\Support\Ventas;

use App\Support\Listado\ListadoOrdenamientoSupport;

/**
 * Catálogo de columnas del index de comprobantes de venta (pantalla + Diseñar vista).
 * Las cantidades (cajas/unidades) dependen de VentasListadoEtiquetasSupport.
 */
final class FacturaListadoColumnas
{
    public const RECURSO = 'ventas.factura';

    public const GRUPO_COMPROBANTE = 'comprobante';

    public const GRUPO_MERCADERIA = 'mercaderia';

    public const GRUPO_IMPORTES = 'importes';

    /** @var array<string, string> */
    public const GRUPOS = [
        self::GRUPO_COMPROBANTE => 'Comprobante',
        self::GRUPO_MERCADERIA => 'Mercadería',
        self::GRUPO_IMPORTES => 'Importes',
    ];

    /**
     * Columnas fijas (sin cajas/unidades; esas se agregan en catalogoActivo()).
     *
     * @var array<string, array<string, mixed>>
     */
    private const COLUMNAS_BASE = [
        'id' => [
            'label' => 'ID',
            'default' => true,
            'type' => 'entero',
            'group' => self::GRUPO_COMPROBANTE,
            'ancho' => 70,
        ],
        'fecha' => [
            'label' => 'Fecha',
            'default' => true,
            'type' => 'fecha',
            'group' => self::GRUPO_COMPROBANTE,
            'ancho' => 86,
        ],
        'comprobante' => [
            'label' => 'Comprobante',
            'default' => true,
            'type' => 'texto',
            'group' => self::GRUPO_COMPROBANTE,
            'ancho' => 200,
        ],
        'cliente' => [
            'label' => 'Cliente',
            'default' => true,
            'type' => 'texto',
            'group' => self::GRUPO_COMPROBANTE,
            'ancho' => 180,
        ],
        'empresa' => [
            'label' => 'Empresa',
            'default' => true,
            'type' => 'texto',
            'group' => self::GRUPO_COMPROBANTE,
            'ancho' => 110,
        ],
        'cantidad' => [
            'label' => 'Cantidad',
            'default' => true,
            'type' => 'decimal',
            'group' => self::GRUPO_MERCADERIA,
            'alinea' => 'derecha',
            'ancho' => 80,
        ],
        'transporte' => [
            'label' => 'Transporte',
            'default' => true,
            'type' => 'texto',
            'group' => self::GRUPO_COMPROBANTE,
            'ancho' => 120,
        ],
        'moneda' => [
            'label' => 'Mon.',
            'default' => true,
            'type' => 'texto',
            'group' => self::GRUPO_IMPORTES,
            'alinea' => 'centro',
            'ancho' => 44,
        ],
        'total' => [
            'label' => 'Total',
            'default' => true,
            'type' => 'decimal',
            'group' => self::GRUPO_IMPORTES,
            'alinea' => 'derecha',
            'ancho' => 110,
        ],
    ];

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function catalogoActivo(): array
    {
        $out = self::COLUMNAS_BASE;
        $out['cantidad']['label'] = VentasListadoEtiquetasSupport::etiquetaCantidad();
        $out['transporte']['label'] = VentasListadoEtiquetasSupport::etiquetaTransporte();

        if (VentasListadoEtiquetasSupport::muestraCajaUnidad()) {
            $out = self::insertarAntes($out, 'cantidad', [
                'cajas' => [
                    'label' => 'Cajas',
                    'default' => true,
                    'type' => 'decimal',
                    'group' => self::GRUPO_MERCADERIA,
                    'alinea' => 'derecha',
                    'ancho' => 70,
                ],
                'unidades' => [
                    'label' => 'Unidades',
                    'default' => true,
                    'type' => 'decimal',
                    'group' => self::GRUPO_MERCADERIA,
                    'alinea' => 'derecha',
                    'ancho' => 80,
                ],
            ]);
        }

        return $out;
    }

    /**
     * @param  array<string, array<string, mixed>>  $base
     * @param  array<string, array<string, mixed>>  $insertar
     * @return array<string, array<string, mixed>>
     */
    private static function insertarAntes(array $base, string $antesDe, array $insertar): array
    {
        $out = [];
        foreach ($base as $key => $meta) {
            if ($key === $antesDe) {
                foreach ($insertar as $ik => $im) {
                    $out[$ik] = $im;
                }
            }
            $out[$key] = $meta;
        }

        return $out;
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
        $catalogo = self::catalogoActivo();
        if ($solicitadas === null || $solicitadas === []) {
            return self::defaultsVisibles();
        }

        $keys = [];
        foreach ($solicitadas as $key) {
            $key = (string) $key;
            if (isset($catalogo[$key]) && ! in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }

        return $keys === [] ? self::defaultsVisibles() : $keys;
    }

    /**
     * Columnas donde cabe el texto de subtotal / total de rango.
     */
    public static function esColumnaEtiquetaResumen(string $key): bool
    {
        return in_array($key, ['id', 'fecha', 'comprobante', 'cliente', 'empresa'], true);
    }

    /**
     * Campos ordenables desde el thead (flechas). Las cantidades agregadas no entran.
     *
     * @return array<string, array{label: string, type: string, column: string}>
     */
    public static function camposOrdenables(): array
    {
        $catalogo = self::catalogoActivo();
        $map = [
            'id' => 'venta.id',
            'fecha' => 'venta.fecha',
            'comprobante' => 'venta.numerocomprobante',
            'cliente' => 'cliente.nombre',
            'empresa' => 'empresa.nombre',
            'transporte' => 'transporte.codigo',
            'moneda' => 'moneda.abreviatura',
            'total' => 'venta.total',
        ];
        $out = [];
        foreach ($map as $key => $column) {
            if (! isset($catalogo[$key]) || ! ListadoOrdenamientoSupport::esColumnaSqlSegura($column)) {
                continue;
            }
            $out[$key] = [
                'label' => (string) ($catalogo[$key]['label'] ?? $key),
                'type' => (string) ($catalogo[$key]['type'] ?? 'texto'),
                'column' => $column,
            ];
        }

        return $out;
    }

    /**
     * Joins necesarios para ordenar por columnas de relaciones.
     *
     * @param  list<array{campo: string, dir: string}>  $orden
     * @return list<string>
     */
    public static function joinsParaOrden(array $orden): array
    {
        $joins = [];
        foreach ($orden as $criterio) {
            $campo = (string) ($criterio['campo'] ?? '');
            if ($campo === 'cliente') {
                $joins['cliente'] = 'cliente';
            } elseif ($campo === 'empresa') {
                $joins['puntoventa'] = 'puntoventa';
                $joins['empresa'] = 'empresa';
            } elseif ($campo === 'transporte') {
                $joins['transporte'] = 'transporte';
            } elseif ($campo === 'moneda') {
                $joins['moneda'] = 'moneda';
            }
        }

        return array_values($joins);
    }

    /**
     * Texto plano de celda (export / preview).
     *
     * @param  array{caja?: float, pieza?: float, kilo?: float}|null  $totales
     */
    public static function valorCelda(object $comprobante, string $key, ?array $totales = null): string
    {
        $totales ??= FacturaListadoSupport::totalesFactura($comprobante);
        $fmt = static fn (float $v): string => PedidoListadoSupport::formatearTotal($v);

        return match ($key) {
            'id' => (string) ($comprobante->id ?? ''),
            'fecha' => $comprobante->fecha
                ? date('d/m/Y', strtotime((string) $comprobante->fecha))
                : '',
            'comprobante' => self::textoComprobante($comprobante),
            'cliente' => GastronomiaVentaDisplaySupport::nombreReceptorFactura($comprobante),
            'empresa' => (string) ($comprobante->puntoventas->empresas->nombre ?? ''),
            'cajas' => $fmt((float) ($totales['caja'] ?? 0)),
            'unidades' => $fmt((float) ($totales['pieza'] ?? 0)),
            'cantidad' => $fmt((float) ($totales['kilo'] ?? 0)),
            'transporte' => FacturaListadoSupport::etiquetaReparto($comprobante),
            'moneda' => FacturaListadoSupport::etiquetaMoneda($comprobante),
            'total' => number_format((float) ($comprobante->total ?? 0), 2, ',', '.'),
            default => '',
        };
    }

    public static function textoComprobante(object $comprobante): string
    {
        $tipo = trim((string) ($comprobante->tipotransacciones->nombre ?? ''));
        $letra = trim((string) ($comprobante->clientes->condicionivas->letra ?? ''));
        $pv = trim((string) ($comprobante->puntoventas->codigo ?? ''));
        $nro = trim((string) ($comprobante->numerocomprobante ?? ''));

        return trim($tipo.' '.$letra.' '.$pv.'-'.$nro);
    }

    /**
     * Celda de fila de resumen (subtotal reparto / total rango).
     *
     * @param  object|array<string, mixed>|null  $totales
     */
    public static function valorCeldaResumen(string $key, $totales, ?string $etiquetaTexto = null, bool $mostrarEtiqueta = false): string
    {
        if ($mostrarEtiqueta && self::esColumnaEtiquetaResumen($key)) {
            return (string) ($etiquetaTexto ?? '');
        }

        $leer = static function ($src, string $clave): float {
            if (is_array($src)) {
                return (float) ($src[$clave] ?? 0);
            }
            if (is_object($src)) {
                return (float) ($src->{$clave} ?? 0);
            }

            return 0.0;
        };
        $fmt = static fn (float $v): string => PedidoListadoSupport::formatearTotal($v);

        if ($key === 'total') {
            $tieneTotal = (is_object($totales) && isset($totales->total))
                || (is_array($totales) && array_key_exists('total', $totales));

            return $tieneTotal
                ? number_format($leer($totales, 'total'), 2, ',', '.')
                : '';
        }

        return match ($key) {
            'cajas' => $fmt($leer($totales, 'caja')),
            'unidades' => $fmt($leer($totales, 'pieza')),
            'cantidad' => $fmt($leer($totales, 'kilo')),
            'transporte' => is_object($totales)
                ? trim((string) ($totales->nombretransporte ?? ''))
                : '',
            default => '',
        };
    }
}
