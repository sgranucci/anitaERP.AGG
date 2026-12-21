<?php

declare(strict_types=1);

namespace App\Support\Contable;

/**
 * Columnas del informe de revalúo de bienes de uso (pantalla, PDF y Excel).
 */
final class BienUsoRevaluoColumnas
{
    public const TEXTO = 'texto';

    public const ENTERO = 'entero';

    public const IMPORTE = 'importe';

    public const COEFICIENTE = 'coeficiente';

    /**
     * @return list<array{key: string, label: string, tipo: string, total: bool, ancho: int}>
     */
    public static function definiciones(): array
    {
        return [
            ['key' => 'codigo_bien', 'label' => 'Código', 'tipo' => self::TEXTO, 'total' => false, 'ancho' => 9],
            ['key' => 'descripcion', 'label' => 'Descripción', 'tipo' => self::TEXTO, 'total' => false, 'ancho' => 36],
            ['key' => 'rubro', 'label' => 'Rubro', 'tipo' => self::TEXTO, 'total' => false, 'ancho' => 24],
            ['key' => 'centrocosto', 'label' => 'Centro de costo', 'tipo' => self::TEXTO, 'total' => false, 'ancho' => 24],
            ['key' => 'fecha_alta', 'label' => 'Alta', 'tipo' => self::TEXTO, 'total' => false, 'ancho' => 11],
            ['key' => 'factura_nro', 'label' => 'Factura', 'tipo' => self::TEXTO, 'total' => false, 'ancho' => 20],
            ['key' => 'proveedor_nombre', 'label' => 'Proveedor', 'tipo' => self::TEXTO, 'total' => false, 'ancho' => 28],
            ['key' => 'vida_util', 'label' => 'V.U.', 'tipo' => self::ENTERO, 'total' => false, 'ancho' => 7],
            ['key' => 'vida_util_transcurrida', 'label' => 'Trans.', 'tipo' => self::ENTERO, 'total' => false, 'ancho' => 8],
            ['key' => 'valor_origen_inicio', 'label' => 'V. origen inicio', 'tipo' => self::IMPORTE, 'total' => true, 'ancho' => 17],
            ['key' => 'aumentos', 'label' => 'Altas', 'tipo' => self::IMPORTE, 'total' => true, 'ancho' => 16],
            ['key' => 'bajas', 'label' => 'Bajas', 'tipo' => self::IMPORTE, 'total' => true, 'ancho' => 16],
            ['key' => 'valor_origen_cierre', 'label' => 'V. origen cierre', 'tipo' => self::IMPORTE, 'total' => true, 'ancho' => 17],
            ['key' => 'amort_acum_inicio', 'label' => 'Amort. acum. inicio', 'tipo' => self::IMPORTE, 'total' => true, 'ancho' => 18],
            ['key' => 'amort_acum_baja', 'label' => 'Amort. bajas', 'tipo' => self::IMPORTE, 'total' => true, 'ancho' => 16],
            ['key' => 'amort_ejercicio', 'label' => 'Amort. ejercicio', 'tipo' => self::IMPORTE, 'total' => true, 'ancho' => 17],
            ['key' => 'amort_mensual', 'label' => 'Amort. mensual', 'tipo' => self::IMPORTE, 'total' => true, 'ancho' => 16],
            ['key' => 'amort_cierre', 'label' => 'Amort. acum. cierre', 'tipo' => self::IMPORTE, 'total' => true, 'ancho' => 18],
            ['key' => 'valor_residual_contable', 'label' => 'V. residual', 'tipo' => self::IMPORTE, 'total' => true, 'ancho' => 17],
            ['key' => 'coef_act', 'label' => 'Coef.', 'tipo' => self::COEFICIENTE, 'total' => false, 'ancho' => 9],
            ['key' => 'valor_origen_act', 'label' => 'V. origen ajust.', 'tipo' => self::IMPORTE, 'total' => true, 'ancho' => 18],
            ['key' => 'amort_acum_inicio_act', 'label' => 'Amort. acum. ajust.', 'tipo' => self::IMPORTE, 'total' => true, 'ancho' => 18],
            ['key' => 'amort_ejercicio_act', 'label' => 'Amort. ej. ajust.', 'tipo' => self::IMPORTE, 'total' => true, 'ancho' => 18],
            ['key' => 'valor_residual_contable_act', 'label' => 'V. residual ajust.', 'tipo' => self::IMPORTE, 'total' => true, 'ancho' => 18],
            ['key' => 'valor_comienzo', 'label' => 'V. comienzo ej.', 'tipo' => self::IMPORTE, 'total' => true, 'ancho' => 18],
            ['key' => 'valor_actual', 'label' => 'V. actual', 'tipo' => self::IMPORTE, 'total' => true, 'ancho' => 18],
            ['key' => 'incr_revaluo', 'label' => 'Incr. revalúo', 'tipo' => self::IMPORTE, 'total' => true, 'ancho' => 18],
        ];
    }

    public static function esNumerica(string $tipo): bool
    {
        return $tipo !== self::TEXTO;
    }

    /**
     * Valor formateado para pantalla / PDF (formato AR).
     *
     * @param  array<string, mixed>  $fila
     * @param  array{key: string, tipo: string}  $col
     */
    public static function valorPantalla(array $fila, array $col): string
    {
        $valor = $fila[$col['key']] ?? null;

        return match ($col['tipo']) {
            self::IMPORTE => number_format((float) $valor, 2, ',', '.'),
            self::COEFICIENTE => number_format((float) $valor, 3, ',', '.'),
            self::ENTERO => (string) (int) $valor,
            default => (string) ($valor ?? ''),
        };
    }

    /**
     * Valor crudo para Excel (importes con punto decimal y sin miles).
     *
     * @param  array<string, mixed>  $fila
     * @param  array{key: string, tipo: string}  $col
     */
    public static function valorExcel(array $fila, array $col): string
    {
        $valor = $fila[$col['key']] ?? null;

        return match ($col['tipo']) {
            self::IMPORTE => number_format((float) $valor, 2, '.', ''),
            self::COEFICIENTE => number_format((float) $valor, 3, '.', ''),
            self::ENTERO => (string) (int) $valor,
            default => (string) ($valor ?? ''),
        };
    }

    /**
     * Subtítulo con los filtros activos del informe.
     *
     * @param  array<string, mixed>  $meta
     */
    public static function subtitulo(array $meta): string
    {
        $partes = [];
        if (! empty($meta['fecha_revaluo'])) {
            $partes[] = 'Al '.date('d/m/Y', strtotime((string) $meta['fecha_revaluo']));
        }
        if (! empty($meta['periodo_base'])) {
            $partes[] = 'Período base '.$meta['periodo_base'];
        }
        $partes[] = ! empty($meta['indice_nombre'])
            ? 'Índice: '.$meta['indice_nombre']
            : 'Sin índice (coeficiente 1)';
        if (! empty($meta['filtrar_bajas'])) {
            $partes[] = 'Excluye bienes con baja';
        }

        return implode(' — ', $partes);
    }
}
