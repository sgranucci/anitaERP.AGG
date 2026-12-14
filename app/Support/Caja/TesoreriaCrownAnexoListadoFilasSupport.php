<?php

namespace App\Support\Caja;

/**
 * Filas planas Pdf/Excel/Csv de Anexo I, III y VIII (un día o varias con corte).
 */
final class TesoreriaCrownAnexoListadoFilasSupport
{
    /**
     * @param  array{filas: list<array<string, mixed>>}  $armado
     * @return list<list<mixed>>
     */
    public static function anexo1(array $armado, string $variante): array
    {
        $filas = [];
        if ($variante === 'nuevo') {
            foreach ($armado['filas'] as $fila) {
                if ($fila['seccion']) {
                    $filas[] = [$fila['concepto'], '', '', '', ''];

                    continue;
                }
                $filas[] = [
                    $fila['concepto'],
                    $fila['fecha'] ?? '',
                    $fila['debito'] === null ? '' : (float) $fila['debito'],
                    $fila['credito'] === null ? '' : (float) $fila['credito'],
                    $fila['saldo'] === null ? '' : (float) $fila['saldo'],
                ];
            }

            return $filas;
        }

        foreach ($armado['filas'] as $fila) {
            if ($fila['seccion']) {
                $filas[] = [$fila['concepto'], '', '', ''];

                continue;
            }
            $filas[] = [
                $fila['concepto'],
                $fila['dia'] === null ? '' : (float) $fila['dia'],
                $fila['mes'] === null ? '' : (float) $fila['mes'],
                $fila['anio'] === null ? '' : (float) $fila['anio'],
            ];
        }

        return $filas;
    }

    /**
     * @return list<array{label: string, ancho: int, wrap?: bool, numero?: bool}>
     */
    public static function columnasAnexo1(string $variante): array
    {
        if ($variante === 'nuevo') {
            return [
                ['label' => 'Concepto', 'ancho' => 48, 'wrap' => true],
                ['label' => 'Fecha', 'ancho' => 14],
                ['label' => 'Débito', 'ancho' => 16, 'numero' => true],
                ['label' => 'Crédito', 'ancho' => 16, 'numero' => true],
                ['label' => 'Saldo', 'ancho' => 16, 'numero' => true],
            ];
        }

        return [
            ['label' => 'Concepto', 'ancho' => 70, 'wrap' => true],
            ['label' => 'Día', 'ancho' => 18, 'numero' => true],
            ['label' => 'Mes', 'ancho' => 18, 'numero' => true],
            ['label' => 'Anual', 'ancho' => 18, 'numero' => true],
        ];
    }

    /**
     * @return list<mixed>
     */
    public static function corteDiaAnexo1(string $etiqueta, string $variante): array
    {
        $n = $variante === 'nuevo' ? 5 : 4;
        $fila = array_fill(0, $n, '');
        $fila[0] = $etiqueta;

        return $fila;
    }

    /**
     * @param  array{
     *     lugares: list<array<string, mixed>>,
     *     total: float,
     *     fichas: array<string, mixed>|null,
     *     componentes: array<string, mixed>|null
     * }  $armado
     * @return list<list<mixed>>
     */
    public static function anexo8(array $armado): array
    {
        $filas = [];
        $fichas = $armado['fichas'] ?? null;
        if (is_array($fichas) && ($fichas['filas'] ?? []) !== []) {
            $filas[] = ['Stock de fichas (no entra al total)', '', '', ''];
            foreach ($fichas['filas'] as $fila) {
                $filas[] = [
                    $fila['serie'].' '.$fila['descripcion'],
                    (float) $fila['valor'],
                    (float) $fila['cantidad'],
                    (float) $fila['monto'],
                ];
            }
            $filas[] = ['', 'Total conversión valorizado', '', (float) $fichas['conversion_valorizada']];
            $filas[] = ['', 'Total poder público valorizado', '', (float) $fichas['poder_valorizado']];
            $filas[] = ['', 'Total poder público diario', '', (float) $fichas['diario_valorizado']];
            $filas[] = ['', '', '', ''];
        }
        $c = $armado['componentes'] ?? null;
        if (is_array($c)) {
            $filas[] = ['Componentes', '', '', ''];
            $filas[] = ['', 'Pesos en bóveda', '', (float) ($c['pesos'] ?? 0)];
            $filas[] = ['', 'Slots (recuento)', '', (float) ($c['slots'] ?? 0)];
            $filas[] = ['', 'Drops de mesa', '', (float) ($c['drops_mesa'] ?? 0)];
            // Sin detalle de resumen ni USD/EUR convertidos: se listan abajo en lugares (evita repetir).
            $filas[] = ['', 'Items resumen final', '', (float) ($c['resumen'] ?? 0)];
            $filas[] = ['', 'Otras monedas segun cotiz.', '', (float) ($c['moneda_extranjera'] ?? 0)];
            $filas[] = ['', 'Total Anexo VIII', '', (float) $armado['total']];
            if (($c['saldo_final_anexo1'] ?? null) !== null) {
                $filas[] = ['', 'Saldo final Anexo I (caja por variación)', '', (float) $c['saldo_final_anexo1']];
                $filas[] = ['', 'Dif. final de bóveda', '', (float) ($c['dif_final_boveda'] ?? 0)];
            }
            $filas[] = ['', '', '', ''];
        }
        foreach ($armado['lugares'] as $lugar) {
            $filas[] = [$lugar['lugar'], '', '', ''];
            foreach ($lugar['grupos'] as $grupo) {
                $filas[] = [$grupo['titulo'], '', '', ''];
                foreach ($grupo['filas'] as $fila) {
                    $filas[] = [
                        '',
                        $fila['denominacion'],
                        (float) $fila['cantidad'],
                        (float) $fila['monto'],
                    ];
                }
                $filas[] = ['', 'Subtotal '.$grupo['titulo'], '', (float) $grupo['monto']];
            }
            $filas[] = ['', 'Total '.$lugar['lugar'], '', (float) $lugar['total']];
        }
        if ($armado['lugares'] !== []) {
            $filas[] = ['', 'Total general', '', (float) $armado['total']];
        }

        return $filas;
    }

    /**
     * @return list<array{label: string, ancho: int, wrap?: bool, numero?: bool}>
     */
    public static function columnasAnexo8(): array
    {
        return [
            ['label' => 'Grupo', 'ancho' => 36, 'wrap' => true],
            ['label' => 'Denominación', 'ancho' => 28, 'wrap' => true],
            ['label' => 'Cantidad', 'ancho' => 14, 'numero' => true],
            ['label' => 'Monto', 'ancho' => 16, 'numero' => true],
        ];
    }

    /**
     * @return list<mixed>
     */
    public static function corteDiaAnexo8(string $etiqueta): array
    {
        return [$etiqueta, '', '', ''];
    }

    /**
     * @param  array{
     *     grupos: list<array{titulo: string, filas: list<array<string, mixed>>, totales: array<string, mixed>}>,
     *     totales: array<string, mixed>,
     *     total_tarjetas?: float
     * }  $armado
     * @return list<list<mixed>>
     */
    public static function anexo3(array $armado): array
    {
        $vacio = array_fill(0, 23, '');
        $filas = [];
        foreach ($armado['grupos'] as $grupo) {
            $filas[] = array_replace($vacio, [0 => $grupo['titulo']]);
            foreach ($grupo['filas'] as $fila) {
                $filas[] = self::filaAnexo3($fila);
            }
            $filas[] = self::filaAnexo3(array_merge($grupo['totales'], [
                'caja' => 'Total '.$grupo['titulo'],
                'cajero' => '',
            ]));
        }
        if ($armado['grupos'] !== []) {
            $filas[] = self::filaAnexo3(array_merge($armado['totales'], [
                'caja' => 'Total general',
                'cajero' => '',
            ]));
            $filas[] = array_replace($vacio, [
                0 => 'Total de Tarj. Credito + Tarj. Debito + Total QR + Recargo fin.',
                2 => (float) ($armado['total_tarjetas'] ?? 0),
            ]);
        }

        return $filas;
    }

    /**
     * @return list<array{label: string, ancho: int, wrap?: bool, numero?: bool}>
     */
    public static function columnasAnexo3(): array
    {
        return [
            ['label' => 'Caja', 'ancho' => 10],
            ['label' => 'Cajero', 'ancho' => 20, 'wrap' => true],
            ['label' => 'Cierre X', 'ancho' => 10, 'numero' => true],
            ['label' => 'Egresos', 'ancho' => 10, 'numero' => true],
            ['label' => 'Efectivo', 'ancho' => 10, 'numero' => true],
            ['label' => 'T. crédito', 'ancho' => 10, 'numero' => true],
            ['label' => 'T. débito', 'ancho' => 10, 'numero' => true],
            ['label' => 'QR', 'ancho' => 9, 'numero' => true],
            ['label' => 'Recargo', 'ancho' => 9, 'numero' => true],
            ['label' => 'Cta.cte.', 'ancho' => 9, 'numero' => true],
            ['label' => 'Transf. hotel', 'ancho' => 10, 'numero' => true],
            ['label' => 'Ingresos', 'ancho' => 10, 'numero' => true],
            ['label' => 'Hab. fichas', 'ancho' => 10, 'numero' => true],
            ['label' => 'Rend. fichas', 'ancho' => 10, 'numero' => true],
            ['label' => 'Fichas Casino', 'ancho' => 10, 'numero' => true],
            ['label' => 'Pago cashless', 'ancho' => 10, 'numero' => true],
            ['label' => 'Vta. cashless', 'ancho' => 10, 'numero' => true],
            ['label' => 'Pagos online', 'ancho' => 10, 'numero' => true],
            ['label' => 'Ventas online', 'ancho' => 10, 'numero' => true],
            ['label' => 'Del Rio ONLINE', 'ancho' => 10, 'numero' => true],
            ['label' => 'Apuestas Dep.', 'ancho' => 10, 'numero' => true],
            ['label' => 'Resultado', 'ancho' => 10, 'numero' => true],
            ['label' => 'Dif. cajero', 'ancho' => 10, 'numero' => true],
        ];
    }

    /**
     * @return list<mixed>
     */
    public static function corteDiaAnexo3(string $etiqueta): array
    {
        $fila = array_fill(0, 23, '');
        $fila[0] = $etiqueta;

        return $fila;
    }

    /**
     * @param  array<string, mixed>  $fila
     * @return list<mixed>
     */
    private static function filaAnexo3(array $fila): array
    {
        return [
            $fila['caja'] ?? '',
            $fila['cajero'] ?? '',
            (float) ($fila['cierre_x'] ?? 0),
            (float) ($fila['egresos'] ?? 0),
            (float) ($fila['efectivo'] ?? 0),
            (float) ($fila['tarjeta_credito'] ?? 0),
            (float) ($fila['tarjeta_debito'] ?? 0),
            (float) ($fila['total_qr'] ?? 0),
            (float) ($fila['recargo_fin'] ?? 0),
            (float) ($fila['ctacte'] ?? 0),
            (float) ($fila['transferencia_hotel'] ?? 0),
            (float) ($fila['ingresos'] ?? 0),
            (float) ($fila['hab_fichas'] ?? 0),
            (float) ($fila['rend_fichas'] ?? 0),
            (float) ($fila['fichas_casino'] ?? 0),
            (float) ($fila['pago_cashless'] ?? 0),
            (float) ($fila['vta_cashless'] ?? 0),
            (float) ($fila['pago_online'] ?? 0),
            (float) ($fila['venta_online'] ?? 0),
            (float) ($fila['online'] ?? 0),
            (float) ($fila['apuestas'] ?? 0),
            (float) ($fila['resultado'] ?? 0),
            (float) ($fila['diferencia'] ?? 0),
        ];
    }
}
