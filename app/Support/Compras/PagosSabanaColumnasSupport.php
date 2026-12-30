<?php

namespace App\Support\Compras;

/**
 * Columnas fijas y dinámicas del listado sábana de pagos (l-movim.c ENCABPC + extras ERP).
 */
final class PagosSabanaColumnasSupport
{
    public const TIPO_TEXTO = 'texto';

    public const TIPO_IMPORTE = 'importe';

    public const TIPO_FECHA = 'fecha';

    public const TIPO_ENTERO = 'entero';

    /**
     * Columnas de identidad / siempre visibles.
     *
     * @return list<array{clave: string, etiqueta: string, tipo: string, fijo: bool}>
     */
    public static function fijas(): array
    {
        return [
            ['clave' => 'proveedor_codigo', 'etiqueta' => 'N.Pro.', 'tipo' => self::TIPO_TEXTO, 'fijo' => true],
            ['clave' => 'proveedor_cuit', 'etiqueta' => 'CUIT', 'tipo' => self::TIPO_TEXTO, 'fijo' => true],
            ['clave' => 'proveedor_nombre', 'etiqueta' => 'Proveedor', 'tipo' => self::TIPO_TEXTO, 'fijo' => true],
            ['clave' => 'tip', 'etiqueta' => 'Tip', 'tipo' => self::TIPO_TEXTO, 'fijo' => true],
            ['clave' => 'numero_op', 'etiqueta' => 'O.P.', 'tipo' => self::TIPO_TEXTO, 'fijo' => true],
            ['clave' => 'fecha', 'etiqueta' => 'Fecha', 'tipo' => self::TIPO_FECHA, 'fijo' => true],
            ['clave' => 'tipo_medio', 'etiqueta' => 'TIPO', 'tipo' => self::TIPO_TEXTO, 'fijo' => true],
            ['clave' => 'total_pago', 'etiqueta' => 'Total Pago', 'tipo' => self::TIPO_IMPORTE, 'fijo' => true],
        ];
    }

    /**
     * Medios de pago: se muestran solo si hay importe/texto en el rango.
     *
     * @return list<array{clave: string, etiqueta: string, tipo: string, fijo: bool}>
     */
    public static function dinamicasImporte(): array
    {
        return [
            ['clave' => 'efectivo', 'etiqueta' => 'Efectivo', 'tipo' => self::TIPO_IMPORTE, 'fijo' => false],
            ['clave' => 'transferencia', 'etiqueta' => 'Transferencia', 'tipo' => self::TIPO_IMPORTE, 'fijo' => false],
            ['clave' => 'tarjeta', 'etiqueta' => 'Tarjeta', 'tipo' => self::TIPO_IMPORTE, 'fijo' => false],
            ['clave' => 'ch_propios', 'etiqueta' => 'Ch.Propios', 'tipo' => self::TIPO_IMPORTE, 'fijo' => false],
            ['clave' => 'ch_terceros', 'etiqueta' => 'Ch.Terceros', 'tipo' => self::TIPO_IMPORTE, 'fijo' => false],
            ['clave' => 'doc_propios', 'etiqueta' => 'Doc.Propios', 'tipo' => self::TIPO_IMPORTE, 'fijo' => false],
            ['clave' => 'doc_terceros', 'etiqueta' => 'Doc.Terceros', 'tipo' => self::TIPO_IMPORTE, 'fijo' => false],
            ['clave' => 'retencion_iva', 'etiqueta' => 'Retencion IVA', 'tipo' => self::TIPO_IMPORTE, 'fijo' => false],
            ['clave' => 'retencion_gan', 'etiqueta' => 'Retencion Gan.', 'tipo' => self::TIPO_IMPORTE, 'fijo' => false],
            ['clave' => 'retencion_ibr', 'etiqueta' => 'Retencion IBR', 'tipo' => self::TIPO_IMPORTE, 'fijo' => false],
            ['clave' => 'retencion_suss', 'etiqueta' => 'Retencion SUSS', 'tipo' => self::TIPO_IMPORTE, 'fijo' => false],
            ['clave' => 'creditos', 'etiqueta' => 'Creditos', 'tipo' => self::TIPO_IMPORTE, 'fijo' => false],
            ['clave' => 'adelantos', 'etiqueta' => 'Adelantos', 'tipo' => self::TIPO_IMPORTE, 'fijo' => false],
            ['clave' => 'varios', 'etiqueta' => 'Varios', 'tipo' => self::TIPO_IMPORTE, 'fijo' => false],
            ['clave' => 'intercompany', 'etiqueta' => 'Intercompany', 'tipo' => self::TIPO_IMPORTE, 'fijo' => false],
        ];
    }

    /**
     * @return list<array{clave: string, etiqueta: string, tipo: string, fijo: bool}>
     */
    public static function dinamicasTexto(): array
    {
        return [
            ['clave' => 'comprobantes', 'etiqueta' => 'Comprobantes', 'tipo' => self::TIPO_TEXTO, 'fijo' => false],
            ['clave' => 'ch_prop_emi', 'etiqueta' => 'Ch.Prop.Emi.', 'tipo' => self::TIPO_TEXTO, 'fijo' => false],
            ['clave' => 'fecha_cheque', 'etiqueta' => 'Fecha cheque', 'tipo' => self::TIPO_TEXTO, 'fijo' => false],
            ['clave' => 'banco', 'etiqueta' => 'Banco', 'tipo' => self::TIPO_TEXTO, 'fijo' => false],
            ['clave' => 'ch_terc_ent', 'etiqueta' => 'Ch.Terc.Ent.', 'tipo' => self::TIPO_TEXTO, 'fijo' => false],
            ['clave' => 'doc_prop_emit', 'etiqueta' => 'D.Prop.Emit.', 'tipo' => self::TIPO_TEXTO, 'fijo' => false],
            ['clave' => 'doc_terc_entr', 'etiqueta' => 'D.Terc.Entr.', 'tipo' => self::TIPO_TEXTO, 'fijo' => false],
            ['clave' => 'cuenta_contable', 'etiqueta' => 'Cuenta contable', 'tipo' => self::TIPO_TEXTO, 'fijo' => false],
        ];
    }

    /**
     * Extras ERP (siempre visibles).
     *
     * @return list<array{clave: string, etiqueta: string, tipo: string, fijo: bool}>
     */
    public static function extras(): array
    {
        return [
            ['clave' => 'centros_costo', 'etiqueta' => 'Centro de costo', 'tipo' => self::TIPO_TEXTO, 'fijo' => true],
            ['clave' => 'ordenes_compra', 'etiqueta' => 'Orden de compra', 'tipo' => self::TIPO_TEXTO, 'fijo' => true],
            ['clave' => 'detalle', 'etiqueta' => 'Detalle', 'tipo' => self::TIPO_TEXTO, 'fijo' => true],
            ['clave' => 'empresa', 'etiqueta' => 'Empr.', 'tipo' => self::TIPO_TEXTO, 'fijo' => true],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @return list<array{clave: string, etiqueta: string, tipo: string, fijo: bool}>
     */
    public static function resolverVisibles(array $filas): array
    {
        $usadas = [];
        foreach (array_merge(self::dinamicasImporte(), self::dinamicasTexto()) as $col) {
            $clave = $col['clave'];
            $usadas[$clave] = false;
            foreach ($filas as $fila) {
                if (($fila['tipo_fila'] ?? '') === 'header_empresa') {
                    continue;
                }
                if ($col['tipo'] === self::TIPO_IMPORTE) {
                    if (abs((float) ($fila[$clave] ?? 0)) >= 0.005) {
                        $usadas[$clave] = true;
                        break;
                    }
                } elseif (trim((string) ($fila[$clave] ?? '')) !== '') {
                    $usadas[$clave] = true;
                    break;
                }
            }
        }

        $visibles = self::fijas();
        foreach (self::dinamicasImporte() as $col) {
            if ($usadas[$col['clave']] ?? false) {
                $visibles[] = $col;
            }
        }
        foreach (self::dinamicasTexto() as $col) {
            if ($usadas[$col['clave']] ?? false) {
                $visibles[] = $col;
            }
        }

        return self::asegurarColumnaAnulado(array_merge($visibles, self::extras()), $filas);
    }

    /**
     * La columna aparece junto a la O.P. solo si hay algún pago anulado en el resultado.
     *
     * @param  list<array<string, mixed>>  $columnas
     * @param  list<array<string, mixed>>  $filas
     * @return list<array{clave: string, etiqueta: string, tipo: string, fijo: bool}>
     */
    public static function asegurarColumnaAnulado(array $columnas, array $filas): array
    {
        $hay = false;
        foreach ($filas as $fila) {
            if (($fila['tipo_fila'] ?? '') === 'header_empresa') {
                continue;
            }
            if (! empty($fila['anulado'])) {
                $hay = true;
                break;
            }
        }

        $sin = [];
        foreach ($columnas as $col) {
            if (($col['clave'] ?? '') === 'anulado_ref') {
                continue;
            }
            $sin[] = $col;
        }
        if (! $hay) {
            return $sin;
        }

        $columna = [
            'clave' => 'anulado_ref',
            'etiqueta' => 'Anulado',
            'tipo' => self::TIPO_TEXTO,
            'fijo' => true,
        ];
        $out = [];
        $insertada = false;
        foreach ($sin as $col) {
            $out[] = $col;
            if (($col['clave'] ?? '') === 'numero_op') {
                $out[] = $columna;
                $insertada = true;
            }
        }
        if (! $insertada) {
            $out[] = $columna;
        }

        return $out;
    }

    /**
     * Alineación de la columna: los importes y fechas van a la derecha.
     */
    public static function alineacion(string $tipo, string $clave = ''): string
    {
        if (in_array($clave, ['tip', 'tipo_medio', 'empresa', 'anulado_ref'], true)) {
            return 'center';
        }

        return match ($tipo) {
            self::TIPO_IMPORTE, self::TIPO_ENTERO, self::TIPO_FECHA => 'right',
            default => 'left',
        };
    }

    /**
     * Peso relativo de ancho. Sirve para porcentajes del PDF y para el ancho de Excel.
     */
    public static function pesoAncho(string $clave, string $tipo): int
    {
        return match ($clave) {
            'proveedor_codigo' => 8,
            'proveedor_cuit' => 12,
            'proveedor_nombre' => 24,
            'tip' => 5,
            'numero_op' => 11,
            'anulado_ref' => 11,
            'fecha' => 10,
            'fecha_cheque' => 12,
            'tipo_medio' => 6,
            'total_pago' => 12,
            'comprobantes' => 26,
            'detalle' => 22,
            'centros_costo' => 16,
            'ordenes_compra' => 14,
            'banco' => 16,
            'empresa' => 7,
            'ch_prop_emi', 'ch_terc_ent', 'doc_prop_emit', 'doc_terc_entr' => 14,
            default => $tipo === self::TIPO_IMPORTE ? 12 : 11,
        };
    }

    /**
     * Ancho de columna en Excel (unidades de carácter).
     */
    public static function anchoExcel(string $clave, string $tipo): float
    {
        return (float) max(8, (int) round(self::pesoAncho($clave, $tipo) * 1.15));
    }

    /**
     * Ancho mínimo en pantalla, en píxeles.
     */
    public static function anchoHtmlPx(string $clave, string $tipo): int
    {
        return self::pesoAncho($clave, $tipo) * 9;
    }
}
