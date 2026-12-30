<?php

declare(strict_types=1);

namespace App\Support\Contable\LibroIvaDigital;

/**
 * Crédito fiscal computable por concepto y alícuota para la DJ con asignación global.
 *
 * El IVA de cada comprobante se reparte según la cuenta de IVA de su asiento original
 * (directo, prorrateo o no computable) y el porcentaje configurado para esa cuenta o proveedor.
 */
final class LibroIvaDigitalCreditoComputableSupport
{
    public const CLASE_DIRECTO = 'directo';

    public const CLASE_PRORRATEO = 'prorrateo';

    public const CLASE_NO_COMPUTABLE = 'no_computable';

    private const CONCEPTO_AJUSTE = 1;

    private const ALICUOTA_AJUSTE = 5;

    /** @var list<string> */
    private const TIPOS_BANCARIOS = ['ICO', 'IDO'];

    /**
     * @param  list<array<string, mixed>>  $registros  Registros del libro de compras.
     * @param  array<int, list<array{cuenta: string, monto: float}>>  $ivaPorComprobante  IVA del asiento original por comprobante_id.
     * @param  list<array<string, mixed>>  $reglas  Filas de libro_iva_config_cuenta.
     * @param  float  $pctProrrateo  Porcentaje (ej. 3.911389074213).
     * @return array{
     *     filas: list<array<string, mixed>>,
     *     filas_restitucion: list<array<string, mixed>>,
     *     totales: array<string, float>,
     *     errores: list<array<string, mixed>>
     * }
     */
    public static function calcular(array $registros, array $ivaPorComprobante, array $reglas, float $pctProrrateo, string $fechaVigencia): array
    {
        $factorProrrateo = $pctProrrateo / 100;
        $filas = [];
        $filasRest = [];
        $errores = [];
        $restituir = 0.0;

        foreach ($registros as $registro) {
            $cab = is_array($registro['cabecera'] ?? null) ? $registro['cabecera'] : [];
            $meta = is_array($registro['iva_simple'] ?? null) ? $registro['iva_simple'] : [];
            $tipo = str_pad((string) ($cab['tipo_comprobante'] ?? ''), 3, '0', STR_PAD_LEFT);
            $restitucion = (bool) ($meta['restitucion'] ?? false) || LibroIvaDigitalMapeosSupport::esTipoNotaCredito($tipo);
            $abrev = strtoupper(trim((string) ($meta['abreviatura_tipo'] ?? '')));
            $cuit = preg_replace('/\D+/', '', (string) ($cab['numero_identificacion'] ?? '')) ?? '';
            $comprobanteId = (int) ($registro['comprobante_id'] ?? 0);
            $referencia = self::referencia($registro);

            $alicuotas = [];
            $ivaComprobante = 0.0;
            foreach ($registro['alicuotas'] ?? [] as $alicuota) {
                // Las facturas pueden traer alícuotas negativas (ajuste dentro del mismo comprobante):
                // se respetan para que el total del comprobante reste. Las notas de crédito van en valor absoluto.
                $netoCrudo = (float) ($alicuota['neto_gravado'] ?? $alicuota['neto'] ?? 0);
                $ivaCrudo = (float) ($alicuota['impuesto_liquidado'] ?? $alicuota['iva'] ?? 0);
                $neto = $restitucion ? abs($netoCrudo) : $netoCrudo;
                $iva = $restitucion ? abs($ivaCrudo) : $ivaCrudo;
                if (abs($neto) <= 0.0001 && abs($iva) <= 0.0001) {
                    continue;
                }
                $concepto = (int) ($alicuota['concepto_iva_simple'] ?? $alicuota['concepto'] ?? 1);
                if (in_array($abrev, self::TIPOS_BANCARIOS, true)) {
                    $concepto = 3;
                }
                $alicuotas[] = [
                    'concepto' => $concepto,
                    'alicuota_codigo' => isset($alicuota['alicuota_codigo'])
                        ? (int) $alicuota['alicuota_codigo']
                        : LibroIvaDigitalMapeosSupport::codigoAlicuotaIvaSimpleDesdeLid((string) ($alicuota['alicuota_iva'] ?? '')),
                    'neto' => $neto,
                    'iva' => $iva,
                ];
                $ivaComprobante += $iva;
            }
            if ($alicuotas === []) {
                continue;
            }

            $factores = self::factores($ivaPorComprobante[$comprobanteId] ?? [], $reglas, $cuit, $fechaVigencia, $restitucion);
            foreach ($factores['errores'] as $error) {
                $errores[] = $error + ['referencia' => $referencia, 'comprobante_id' => $comprobanteId, 'importe' => $ivaComprobante];
            }
            if (abs($ivaComprobante) > 0.005 && ! $factores['con_cuenta']) {
                $errores[] = [
                    'tipo' => 'Alerta',
                    'codigo' => 'B02',
                    'mensaje' => $comprobanteId > 0
                        ? 'El asiento del comprobante no tiene IVA en cuentas configuradas: queda no computable.'
                        : 'Comprobante sin asiento en el ERP (solo Anita): queda no computable.',
                    'referencia' => $referencia,
                    'comprobante_id' => $comprobanteId,
                    'importe' => $ivaComprobante,
                ];
            }

            foreach ($alicuotas as $a) {
                $directo = $a['iva'] * $factores['directo'];
                $prorrateo = $a['iva'] * $factores['prorrateo'] * $factorProrrateo;
                if ($restitucion) {
                    $restituir += $directo + $prorrateo;
                    self::acumular($filasRest, $a, 0.0, 0.0, $referencia, $comprobanteId);
                    continue;
                }
                self::acumular($filas, $a, $directo, $prorrateo, $referencia, $comprobanteId);
            }
        }

        ksort($filas);
        ksort($filasRest);

        $directoTotal = round(array_sum(array_column($filas, 'directo')), 2);
        $prorrateoTotal = round(array_sum(array_column($filas, 'prorrateo')), 2);
        $filas = self::redondearConAjuste($filas, $directoTotal + $prorrateoTotal);
        $filasRest = array_values(array_map(static function (array $fila): array {
            $fila['neto'] = round($fila['neto'], 2);
            $fila['iva'] = round($fila['iva'], 2);
            $fila['computable'] = $fila['iva'];

            return $fila;
        }, $filasRest));

        $ivaFacturado = round(array_sum(array_column($filas, 'iva')), 2);

        return [
            'filas' => $filas,
            'filas_restitucion' => $filasRest,
            'totales' => [
                'iva_facturado' => $ivaFacturado,
                'directo' => $directoTotal,
                'prorrateo' => $prorrateoTotal,
                'computable' => round($directoTotal + $prorrateoTotal, 2),
                'no_computable' => round($ivaFacturado - $directoTotal - $prorrateoTotal, 2),
                'restituir' => round($restituir, 2),
            ],
            'errores' => $errores,
        ];
    }

    /**
     * @param  list<array{cuenta: string, monto: float}>  $movimientos
     * @param  list<array<string, mixed>>  $reglas
     * @return array{directo: float, prorrateo: float, con_cuenta: bool, errores: list<array<string, mixed>>}
     */
    public static function factores(array $movimientos, array $reglas, string $cuit, string $fecha, bool $absoluto = false): array
    {
        $total = 0.0;
        $directo = 0.0;
        $prorrateo = 0.0;
        $errores = [];

        foreach ($movimientos as $mov) {
            // Facturas: monto con signo (un renglón negativo del asiento resta).
            // Notas de crédito: valor absoluto, como antes.
            $monto = $absoluto ? abs((float) $mov['monto']) : (float) $mov['monto'];
            if (abs($monto) <= 0.0001) {
                continue;
            }
            $cuenta = self::normalizarCuenta((string) $mov['cuenta']);
            $regla = self::resolverRegla($reglas, $cuenta, $cuit, $fecha);
            if ($regla === null) {
                continue;
            }
            $total += $monto;
            if (! empty($regla['requiere_proveedor']) && ($regla['proveedor_cuit'] ?? null) === null) {
                $errores[] = [
                    'tipo' => 'Error',
                    'codigo' => 'B01',
                    'mensaje' => "Proveedor CUIT {$cuit} con IVA en la {$cuenta} sin porcentaje configurado.",
                ];
                continue;
            }
            $porcentaje = $regla['porcentaje'] !== null ? (float) $regla['porcentaje'] / 100 : 1.0;
            match ((string) $regla['clase']) {
                self::CLASE_DIRECTO => $directo += $monto * $porcentaje,
                self::CLASE_PRORRATEO => $prorrateo += $monto,
                default => null,
            };
        }

        if (abs($total) <= 0.0001) {
            return ['directo' => 0.0, 'prorrateo' => 0.0, 'con_cuenta' => false, 'errores' => $errores];
        }

        return [
            'directo' => $directo / $total,
            'prorrateo' => $prorrateo / $total,
            'con_cuenta' => true,
            'errores' => $errores,
        ];
    }

    /**
     * La regla por proveedor vigente gana sobre la regla general de la cuenta.
     *
     * @param  list<array<string, mixed>>  $reglas
     * @return array<string, mixed>|null
     */
    public static function resolverRegla(array $reglas, string $cuenta, string $cuit, string $fecha): ?array
    {
        $general = null;
        foreach ($reglas as $regla) {
            if (self::normalizarCuenta((string) $regla['cuenta_codigo']) !== $cuenta) {
                continue;
            }
            if ((string) $regla['vigencia_desde'] > $fecha) {
                continue;
            }
            if (! empty($regla['vigencia_hasta']) && (string) $regla['vigencia_hasta'] < $fecha) {
                continue;
            }
            $cuitRegla = $regla['proveedor_cuit'] ?? null;
            if ($cuitRegla !== null && $cuitRegla !== '') {
                if ($cuitRegla === $cuit) {
                    return $regla;
                }
                continue;
            }
            $general = $regla + ['proveedor_cuit' => null];
        }

        return $general;
    }

    public static function normalizarCuenta(string $cuenta): string
    {
        $digitos = preg_replace('/\D+/', '', $cuenta) ?? '';
        if (strlen($digitos) === 9) {
            return substr($digitos, 0, 6).'-'.substr($digitos, 6);
        }

        return trim($cuenta);
    }

    /**
     * @param  array<string, array<string, mixed>>  $filas
     * @param  array{concepto: int, alicuota_codigo: int, neto: float, iva: float}  $a
     */
    private static function acumular(array &$filas, array $a, float $directo, float $prorrateo, string $referencia, int $comprobanteId): void
    {
        $clave = sprintf('%02d|%02d', $a['concepto'], $a['alicuota_codigo']);
        if (! isset($filas[$clave])) {
            $filas[$clave] = [
                'concepto' => $a['concepto'],
                'alicuota_codigo' => $a['alicuota_codigo'],
                'neto' => 0.0,
                'iva' => 0.0,
                'directo' => 0.0,
                'prorrateo' => 0.0,
                'comprobantes' => [],
            ];
        }
        $filas[$clave]['neto'] += $a['neto'];
        $filas[$clave]['iva'] += $a['iva'];
        $filas[$clave]['directo'] += $directo;
        $filas[$clave]['prorrateo'] += $prorrateo;
        $filas[$clave]['comprobantes'][] = [
            'referencia' => $referencia,
            'comprobante_id' => $comprobanteId,
            'neto' => round($a['neto'], 2),
            'iva' => round($a['iva'], 2),
            'computable' => round($directo + $prorrateo, 2),
        ];
    }

    /**
     * Redondea cada fila y deja la diferencia de centavos en concepto 1, alícuota 21%.
     *
     * @param  array<string, array<string, mixed>>  $filas
     * @return list<array<string, mixed>>
     */
    private static function redondearConAjuste(array $filas, float $totalComputable): array
    {
        $suma = 0.0;
        foreach ($filas as $clave => $fila) {
            $filas[$clave]['computable'] = round($fila['directo'] + $fila['prorrateo'], 2);
            $suma += $filas[$clave]['computable'];
        }

        $diferencia = round($totalComputable - $suma, 2);
        if (abs($diferencia) >= 0.01) {
            $claveAjuste = sprintf('%02d|%02d', self::CONCEPTO_AJUSTE, self::ALICUOTA_AJUSTE);
            if (! isset($filas[$claveAjuste])) {
                $claveAjuste = array_key_first($filas);
            }
            if ($claveAjuste !== null) {
                $filas[$claveAjuste]['computable'] = round($filas[$claveAjuste]['computable'] + $diferencia, 2);
            }
        }

        return array_values(array_map(static function (array $fila): array {
            $fila['neto'] = round($fila['neto'], 2);
            $fila['iva'] = round($fila['iva'], 2);
            $fila['directo'] = round($fila['directo'], 2);
            $fila['prorrateo'] = round($fila['prorrateo'], 2);

            return $fila;
        }, $filas));
    }

    /**
     * @param  array<string, mixed>  $registro
     */
    public static function referencia(array $registro): string
    {
        $cab = is_array($registro['cabecera'] ?? null) ? $registro['cabecera'] : [];
        $abrev = (string) ($registro['iva_simple']['abreviatura_tipo'] ?? '');

        return trim(($abrev !== '' ? $abrev.' ' : '')
            .str_pad((string) (int) ($cab['punto_venta'] ?? 0), 4, '0', STR_PAD_LEFT)
            .'-'.str_pad((string) (int) ($cab['numero_comprobante'] ?? 0), 8, '0', STR_PAD_LEFT));
    }
}
