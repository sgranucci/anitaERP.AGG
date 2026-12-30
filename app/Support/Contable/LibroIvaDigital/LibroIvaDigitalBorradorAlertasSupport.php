<?php

declare(strict_types=1);

namespace App\Support\Contable\LibroIvaDigital;

/**
 * Bloque A de la solapa Borrador: errores (impiden confirmar) y alertas (se aprueban con motivo).
 */
final class LibroIvaDigitalBorradorAlertasSupport
{
    public const ERROR = 'Error';

    public const ALERTA = 'Alerta';

    /** @var array<string, float> */
    private const TASAS_LID = [
        '0003' => 0.0,
        '0004' => 10.5,
        '0005' => 21.0,
        '0006' => 27.0,
        '0008' => 5.0,
        '0009' => 2.5,
    ];

    /**
     * @param  array<string, mixed>  $resultado
     * @param  list<array<string, mixed>>  $registrosCompras
     * @param  list<array<string, mixed>>  $erroresCredito
     * @param  list<array<string, mixed>>  $alertasDebito
     * @param  array{total: float, saldo_periodo: float}  $percepciones
     * @param  array<int, array{fechacomprobante: string, fechaiva: string}>  $fechas
     * @param  array<string, float|int>  $topes
     * @param  array<string, string>  $aprobadas
     * @return list<array<string, mixed>>
     */
    public static function armar(
        array $resultado,
        array $registrosCompras,
        array $erroresCredito,
        array $alertasDebito,
        array $percepciones,
        array $fechas,
        array $topes,
        array $aprobadas,
    ): array {
        $items = [];

        foreach ($resultado['compras']['omitidos'] ?? [] as $omitido) {
            $sinCuit = ($omitido['motivo'] ?? '') === 'sin_cuit';
            $items[] = [
                'tipo' => $sinCuit ? self::ERROR : self::ALERTA,
                'codigo' => $sinCuit ? 'V01' : 'B04',
                'referencia' => self::referenciaOmitido($omitido),
                'comprobante_id' => (int) ($omitido['comprobante_id'] ?? 0),
                'proveedor' => (string) ($omitido['nombre_vendedor'] ?? ''),
                'importe' => (float) ($omitido['importe_total'] ?? 0),
                'mensaje' => $sinCuit
                    ? 'Sin CUIT o CUIT inválido: cargar el CUIT del proveedor.'
                    : 'No va al archivo de compras: '.($omitido['motivo_texto'] ?? $omitido['motivo'] ?? ''),
            ];
        }

        $items = array_merge(
            $items,
            self::validarComprobantes($registrosCompras, $fechas, (float) ($topes['v02'] ?? 1), (float) ($topes['v04'] ?? 50)),
        );

        foreach (array_merge($erroresCredito, $alertasDebito) as $error) {
            $items[] = $error + ['proveedor' => ''];
        }

        $difPercepciones = round(abs($percepciones['total']) - abs($percepciones['saldo_periodo']), 2);
        if (abs($difPercepciones) > 1) {
            $items[] = [
                'tipo' => self::ALERTA,
                'codigo' => 'V13',
                'referencia' => 'percepciones',
                'comprobante_id' => 0,
                'proveedor' => '',
                'importe' => $difPercepciones,
                'mensaje' => sprintf(
                    'Percepciones: archivo %s contra mayor %s.',
                    number_format($percepciones['total'], 2, ',', '.'),
                    number_format(abs($percepciones['saldo_periodo']), 2, ',', '.'),
                ),
            ];
        }

        foreach ($resultado['validaciones'] ?? [] as $i => $texto) {
            $items[] = [
                'tipo' => self::ALERTA,
                'codigo' => 'LID',
                'referencia' => 'validacion-'.($i + 1),
                'comprobante_id' => 0,
                'proveedor' => '',
                'importe' => null,
                'mensaje' => (string) $texto,
            ];
        }

        foreach ($items as $i => $item) {
            $clave = $item['codigo'].'|'.$item['referencia'];
            $items[$i]['clave'] = $clave;
            $items[$i]['aprobada'] = $item['tipo'] === self::ALERTA ? ($aprobadas[$clave] ?? null) : null;
        }

        return $items;
    }

    /**
     * @param  list<array<string, mixed>>  $alertas
     */
    public static function pendientes(array $alertas): int
    {
        return count(array_filter(
            $alertas,
            static fn (array $a): bool => $a['tipo'] === self::ERROR || ($a['aprobada'] ?? null) === null,
        ));
    }

    /**
     * @param  list<array<string, mixed>>  $alertas
     */
    public static function errores(array $alertas): int
    {
        return count(array_filter(
            $alertas,
            static fn (array $a): bool => ($a['tipo'] ?? '') === self::ERROR,
        ));
    }

    /**
     * V02 del asiento: el IVA del asiento se aparta del IVA del libro en más del margen (topes.v02_asiento).
     * A ARCA va el IVA del libro. El IVA contra la alícuota se controla aparte, con topes.v02.
     */
    public static function ivaAsientoDifiereDelLibro(float $ivaAsiento, float $ivaLibro, float $margen): bool
    {
        return round(abs(abs($ivaAsiento) - abs($ivaLibro)), 2) > $margen;
    }

    /**
     * @param  list<array<string, mixed>>  $registros
     * @param  array<int, array{fechacomprobante: string, fechaiva: string}>  $fechas
     * @return list<array<string, mixed>>
     */
    public static function validarComprobantes(array $registros, array $fechas, float $topeV02, float $topeV04): array
    {
        $items = [];
        foreach ($registros as $registro) {
            $cab = is_array($registro['cabecera'] ?? null) ? $registro['cabecera'] : [];
            $id = (int) ($registro['comprobante_id'] ?? 0);
            $base = [
                'referencia' => LibroIvaDigitalCreditoComputableSupport::referencia($registro),
                'comprobante_id' => $id,
                'proveedor' => (string) ($cab['nombre_vendedor'] ?? ''),
            ];

            $sumaNeto = 0.0;
            $sumaIva = 0.0;
            $sumaNetoV04 = 0.0;
            $sumaIvaV04 = 0.0;
            foreach ($registro['alicuotas'] ?? [] as $alicuota) {
                $codigo = (string) ($alicuota['alicuota_iva'] ?? '');
                $netoFirmado = (float) ($alicuota['neto_gravado'] ?? 0);
                $ivaFirmado = (float) ($alicuota['impuesto_liquidado'] ?? 0);
                $neto = abs($netoFirmado);
                $iva = abs($ivaFirmado);
                $sumaNeto += $neto;
                $sumaIva += $iva;
                $sumaNetoV04 += $netoFirmado;
                $sumaIvaV04 += $ivaFirmado;
                $tasa = self::TASAS_LID[$codigo] ?? null;
                if ($tasa === null || $tasa <= 0 || $neto <= 0.005) {
                    continue;
                }
                if ($iva <= 0.005) {
                    $items[] = $base + [
                        'tipo' => self::ERROR,
                        'codigo' => 'V03',
                        'importe' => $neto,
                        'mensaje' => "Neto gravado al {$tasa}% con IVA en cero: corresponde exento o no gravado.",
                    ];

                    continue;
                }
                $esperado = $neto * $tasa / 100;
                if (abs($esperado - $iva) > $topeV02) {
                    $items[] = $base + [
                        'tipo' => self::ERROR,
                        'codigo' => 'V02',
                        'importe' => $iva,
                        'mensaje' => sprintf(
                            'Neto %s al %s%% da IVA %s y está cargado %s.',
                            number_format($neto, 2, ',', '.'),
                            str_replace('.', ',', (string) $tasa),
                            number_format($esperado, 2, ',', '.'),
                            number_format($iva, 2, ',', '.'),
                        ),
                    ];
                }
            }

            // V14: IVA en cero, pero una percepción de IVA o IIBB da justo el 21%, 10,5% o 27% del neto.
            if (abs($sumaIva) <= 0.005 && $sumaNeto > 0.005) {
                foreach (['percepciones_iva' => 'IVA', 'percepciones_iibb' => 'IIBB'] as $campoPerc => $etiquetaPerc) {
                    $perc = abs((float) ($cab[$campoPerc] ?? 0));
                    if ($perc <= 0.005) {
                        continue;
                    }
                    foreach ([0.21, 0.105, 0.27] as $tasaPerc) {
                        if (abs($perc - $sumaNeto * $tasaPerc) <= $topeV02) {
                            $items[] = $base + [
                                'tipo' => self::ERROR,
                                'codigo' => 'V14',
                                'importe' => $perc,
                                'mensaje' => sprintf(
                                    'Percepción de %s por %s%% del neto y IVA en cero: IVA cargado como percepción.',
                                    $etiquetaPerc,
                                    str_replace('.', ',', (string) ($tasaPerc * 100)),
                                ),
                            ];
                            break;
                        }
                    }
                }
            }

            // V04 con signo: un descuento resta. El abs() por rubro inflaba el total y marcaba diferencia falsa.
            $componentes = $sumaNetoV04 + $sumaIvaV04;
            foreach (['no_integra_neto', 'operaciones_exentas', 'percepciones_iva', 'percepciones_nacionales', 'percepciones_iibb', 'percepciones_municipales', 'impuestos_internos', 'otros_tributos'] as $campo) {
                $componentes += (float) ($cab[$campo] ?? 0);
            }
            $total = (float) ($cab['importe_total'] ?? 0);
            $diferencia = round($total - $componentes, 2);
            // ARCA rechaza el comprobante aunque la diferencia sea de centavos: V04 es siempre Error.
            if (abs($diferencia) > 0.01) {
                $items[] = $base + [
                    'tipo' => self::ERROR,
                    'codigo' => 'V04',
                    'importe' => $diferencia,
                    'mensaje' => sprintf(
                        'El total no es la suma de los componentes (diferencia %s).',
                        number_format($diferencia, 2, ',', '.'),
                    ),
                ];
            }

            $f = $fechas[$id] ?? null;
            if ($f !== null && $f['fechaiva'] !== '' && $f['fechacomprobante'] !== '' && $f['fechaiva'] < $f['fechacomprobante']) {
                $items[] = $base + [
                    'tipo' => self::ERROR,
                    'codigo' => 'V05',
                    'importe' => $total,
                    'mensaje' => "Fecha de IVA {$f['fechaiva']} anterior a la del comprobante {$f['fechacomprobante']}.",
                ];
            }
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $omitido
     */
    private static function referenciaOmitido(array $omitido): string
    {
        $abrev = (string) ($omitido['tipo_abrev'] ?? '');

        return trim(($abrev !== '' ? $abrev.' ' : '')
            .str_pad((string) (int) ($omitido['punto_venta'] ?? 0), 4, '0', STR_PAD_LEFT)
            .'-'.str_pad((string) (int) ($omitido['numero_comprobante'] ?? 0), 8, '0', STR_PAD_LEFT));
    }
}
