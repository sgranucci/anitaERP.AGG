<?php

declare(strict_types=1);

namespace App\Support\Contable\LibroIvaDigital;

/**
 * Importes de compras para el TXT (RG 4597).
 *
 * Los descuentos (concepto 80/81, etc.) y ajustes por alícuota (p. ej. Edesur
 * gravado/IVA 21 % en negativo junto a 27 %) vienen con signo: hay que
 * netearlos. Si se toma abs() por renglón o por bucket de alícuota, el neto
 * se infla, el IVA no cierra con la alícuota y el total no coincide con la suma.
 */
final class LibroIvaDigitalComprasImportesSupport
{
    /** @var array<string, float> */
    private const TASA_POR_LID = [
        '0004' => 10.5,
        '0005' => 21.0,
        '0006' => 27.0,
        '0008' => 5.0,
        '0009' => 2.5,
    ];

    public static function absolutoInformable(float $valor): float
    {
        return abs(round($valor, 2));
    }

    /**
     * Neto de un rubro de cabecera (exento / no gravado). Conserva el signo:
     * un descuento exento mayor al no gravado no puede pasar a positivo.
     */
    public static function importeNeteado(float $valor): float
    {
        return round($valor, 2);
    }

    /**
     * @param  list<array<string, mixed>>  $alicuotas
     */
    public static function residualCabecera(array $cabecera, array $alicuotas = []): float
    {
        $neto = 0.0;
        $iva = 0.0;
        foreach ($alicuotas as $fila) {
            $neto += (float) ($fila['neto_gravado'] ?? $fila['neto'] ?? 0);
            $iva += (float) ($fila['impuesto_liquidado'] ?? $fila['iva'] ?? 0);
        }

        $suma = $neto
            + $iva
            + (float) ($cabecera['no_integra_neto'] ?? 0)
            + (float) ($cabecera['operaciones_exentas'] ?? 0)
            + (float) ($cabecera['percepciones_iva'] ?? 0)
            + (float) ($cabecera['percepcion_no_categorizados'] ?? 0)
            + (float) ($cabecera['percepciones_nacionales'] ?? 0)
            + (float) ($cabecera['percepciones_iibb'] ?? 0)
            + (float) ($cabecera['percepciones_municipales'] ?? 0)
            + (float) ($cabecera['impuestos_internos'] ?? 0)
            + (float) ($cabecera['otros_tributos'] ?? 0);

        return round((float) ($cabecera['importe_total'] ?? 0) - $suma, 2);
    }

    /**
     * @param  array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}  $registro
     * @return array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}
     */
    public static function cerrarRegistro(array $registro): array
    {
        $registro = self::reubicarAlicuotasHuerfanas($registro);
        $registro = self::absorberAlicuotasSinNeto($registro);
        $registro = self::reconciliarAlicuotasRedondeo($registro);
        $registro = self::equilibrarResidual($registro);

        return self::sincronizarCreditoFiscal($registro);
    }

    /**
     * Factura C (011-016) y, en compras, también B (006-008): sin alícuotas.
     * El residual del total va a no gravado para que ARCA acepte Importe Total = suma.
     *
     * @param  array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}  $registro
     * @return array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}
     */
    public static function equilibrarTipoC(array $registro): array
    {
        return self::equilibrarSinAlicuotas($registro);
    }

    /**
     * @param  array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}  $registro
     * @return array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}
     */
    public static function equilibrarSinAlicuotas(array $registro): array
    {
        $tipo = str_pad((string) ($registro['cabecera']['tipo_comprobante'] ?? ''), 3, '0', STR_PAD_LEFT);
        $sinAlicuota = in_array($tipo, LibroIvaDigitalVentasAlicuotaSupport::TIPOS_SIN_ALICUOTA, true)
            || in_array($tipo, LibroIvaDigitalComprasAlicuotaSupport::TIPOS_SIN_ALICUOTA, true);
        if (! $sinAlicuota) {
            return $registro;
        }

        return self::equilibrarResidual($registro);
    }

    /**
     * @param  array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}  $registro
     * @return array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}
     */
    public static function equilibrarResidual(array $registro): array
    {
        $residual = self::residualCabecera($registro['cabecera'], $registro['alicuotas'] ?? []);
        // El IVA de importación (columna 9) no entra en alícuotas de compras: resta del
        // residual para que no caiga en «Otros tributos» (va a crédito fiscal / 066).
        $ivaImportacion = (float) ($registro['iva_importacion'] ?? 0);
        if (abs($ivaImportacion) > 0.0001) {
            $residual = round($residual - $ivaImportacion, 2);
        }
        if (abs($residual) < 0.005) {
            return $registro;
        }

        $campo = self::campoAjusteCabecera($registro);
        $nuevo = round((float) ($registro['cabecera'][$campo] ?? 0) + $residual, 2);
        if ($campo === 'otros_tributos' && $nuevo < -0.001) {
            return $registro;
        }
        $registro['cabecera'][$campo] = $nuevo;

        return $registro;
    }

    /**
     * ICO/IDO: Ret.IIBB y O.Conceptos no siguen el rubro del concepto.
     * El destino depende del CUIT del banco (liquidación 08 y 09/2026).
     */
    public static function destinoRubroIco(string $cuit, string $nombreConcepto, string $destinoActual): string
    {
        $d = preg_replace('/\D+/', '', $cuit) ?? '';
        $n = strtoupper($nombreConcepto);
        $esRetIibb = str_contains($n, 'RET')
            && (str_contains($n, 'IIBB') || str_contains($n, 'I.B') || str_contains($n, 'IBR'));
        $esOtrosConceptos = str_contains($n, 'CONCEPTO');

        if ($esRetIibb) {
            if (in_array($d, ['30580189411', '30703088534'], true)) {
                return 'no_integra';
            }
            if (in_array($d, ['30500010084', '33999242109', '30522714417'], true)) {
                return 'perc_iibb';
            }
        }

        if ($esOtrosConceptos) {
            return $d === '30500010912' ? 'perc_nacional' : 'perc_municipal';
        }

        return $destinoActual;
    }

    /**
     * Conservado para lecturas viejas. El Libro de compras ya no lo usa: el mismo
     * concepto+importe repetido es el neto partido por centro de costo y hay que sumarlo.
     *
     * @param  list<array{concepto?: int, importe?: float}>  $conceptos
     * @return list<array{concepto?: int, importe?: float}>
     */
    public static function conceptosSinDuplicar(array $conceptos): array
    {
        $vistos = [];
        $unicos = [];
        foreach ($conceptos as $linea) {
            $clave = ((int) ($linea['concepto'] ?? 0)).'|'.number_format((float) ($linea['importe'] ?? 0), 2, '.', '');
            if (isset($vistos[$clave])) {
                continue;
            }
            $vistos[$clave] = true;
            $unicos[] = $linea;
        }

        return $unicos;
    }

    /**
     * Sin alícuotas (C; en compras también B): el ajuste va a no gravado.
     * Resto: Otros tributos, para no inflar «Exento / no grav.» del cruce con Anita.
     */
    public static function campoAjusteCabecera(array $registro): string
    {
        $tipo = str_pad((string) ($registro['cabecera']['tipo_comprobante'] ?? ''), 3, '0', STR_PAD_LEFT);
        if (in_array($tipo, LibroIvaDigitalVentasAlicuotaSupport::TIPOS_SIN_ALICUOTA, true)
            || in_array($tipo, LibroIvaDigitalComprasAlicuotaSupport::TIPOS_SIN_ALICUOTA, true)) {
            return 'no_integra_neto';
        }

        return 'otros_tributos';
    }

    /**
     * SIRTAC de liquidaciones «medio de cobro» / FISE: no es no gravado.
     * Anita lo deja fuera de NO GRAVADO+EX; en el TXT va a Otros tributos.
     */
    public static function esRetencionMedioCobro(int $codigo, string $nombreConcepto, string $nombreVendedor): bool
    {
        $esSirtac = $codigo === 611 || str_contains(strtoupper($nombreConcepto), 'SIRTAC');
        if (! $esSirtac) {
            return false;
        }
        $v = strtoupper($nombreVendedor);

        return str_contains($v, 'FISE') || str_contains($v, 'MEDIO DE COBRO');
    }

    public static function destinoRubroLid(
        int $codigo,
        string $nombreConcepto,
        string $tipo,
        string $nombreVendedor = '',
    ): string {
        if (self::esRetencionMedioCobro($codigo, $nombreConcepto, $nombreVendedor)) {
            return 'otros';
        }

        return match (strtoupper(trim($tipo))) {
            'N' => 'no_integra',
            'G' => 'gravado',
            'I' => 'iva',
            'IM' => 'iva_importacion',
            'E' => 'exento',
            'P' => 'perc_iva',
            'B', 'S' => 'perc_iibb',
            'M' => 'perc_municipal',
            'V', 'A' => 'perc_nacional',
            'T' => 'imp_interno',
            default => '',
        };
    }

    /**
     * Neto en una alícuota e IVA en otra (concepto G e I con tasa distinta).
     * Si IVA / neto ≈ la tasa del IVA, el gravado se mueve a esa alícuota.
     *
     * @param  array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}  $registro
     * @return array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}
     */
    public static function reubicarAlicuotasHuerfanas(array $registro): array
    {
        $alicuotas = $registro['alicuotas'] ?? [];
        if (count($alicuotas) < 2) {
            return $registro;
        }

        $sinIva = [];
        $sinNeto = [];
        foreach ($alicuotas as $i => $fila) {
            $codigo = str_pad((string) ($fila['alicuota_iva'] ?? $fila['codigo_lid'] ?? ''), 4, '0', STR_PAD_LEFT);
            $tasa = self::TASA_POR_LID[$codigo] ?? 0.0;
            $neto = (float) ($fila['neto_gravado'] ?? $fila['neto'] ?? 0);
            $iva = (float) ($fila['impuesto_liquidado'] ?? $fila['iva'] ?? 0);
            // Neto gravado sin IVA: solo alícuotas con tasa > 0.
            if ($tasa > 0 && abs($neto) > 0.0001 && abs($iva) < 0.0001) {
                $sinIva[$i] = ['neto' => $neto, 'tasa' => $tasa, 'codigo' => $codigo];
            } elseif (abs($iva) > 0.0001 && abs($neto) < 0.0001) {
                // Incluye 0003: el IVA mal clasificado se puede pegar al neto si la tasa cierra.
                $sinNeto[$i] = ['iva' => $iva, 'tasa' => $tasa, 'codigo' => $codigo];
            }
        }

        $usadosNeto = [];
        foreach ($sinNeto as $iIva => $ivaFila) {
            $elegido = null;
            foreach ($sinIva as $iNeto => $netoFila) {
                if (isset($usadosNeto[$iNeto]) || abs($netoFila['neto']) < 0.0001) {
                    continue;
                }
                $implicita = abs($ivaFila['iva'] / $netoFila['neto'] * 100);
                if (abs($implicita - $ivaFila['tasa']) <= 0.5 || abs($implicita - $netoFila['tasa']) <= 0.5) {
                    $elegido = $iNeto;
                    break;
                }
            }
            if ($elegido === null) {
                continue;
            }

            $neto = (float) ($alicuotas[$elegido]['neto_gravado'] ?? $alicuotas[$elegido]['neto'] ?? 0);
            $codigoDestino = (string) ($sinIva[$elegido]['codigo'] ?? $alicuotas[$iIva]['alicuota_iva'] ?? '');
            $registro['alicuotas'][$iIva]['neto_gravado'] = $neto;
            $registro['alicuotas'][$iIva]['alicuota_iva'] = $codigoDestino;
            if (isset($registro['alicuotas'][$iIva]['neto'])) {
                $registro['alicuotas'][$iIva]['neto'] = $neto;
            }
            if (isset($registro['alicuotas'][$iIva]['codigo_lid'])) {
                $registro['alicuotas'][$iIva]['codigo_lid'] = $codigoDestino;
            }
            unset($registro['alicuotas'][$elegido]);
            $usadosNeto[$elegido] = true;
        }

        if ($usadosNeto === []) {
            return $registro;
        }

        $registro['alicuotas'] = array_values($registro['alicuotas']);
        $registro['cabecera']['cantidad_alicuotas'] = count($registro['alicuotas']);

        return $registro;
    }

    /**
     * Conserva el neto cargado. Al pasar dólares a pesos, reescribir el neto como
     * IVA / alícuota descuadraba el total (V04) y, si la diferencia era negativa,
     * no había dónde dejarla. El ERP no ajusta el archivo para que ARCA lo acepte.
     *
     * @param  array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}  $registro
     * @return array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}
     */
    public static function reconciliarAlicuotasRedondeo(array $registro): array
    {
        return $registro;
    }

    /**
     * Tras pasar a pesos, alinea el IVA con neto × alícuota solo si en la moneda
     * original esa alícuota ya cerraba. El neto convertido se conserva.
     * Si el IVA baja, la diferencia va a no gravado y el total no cambia.
     * Si el IVA sube y no hay cabecera para bajar, se mueve el total del archivo.
     *
     * @param  array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}  $registro
     * @param  list<array<string, mixed>>  $alicuotasOrigen
     * @return array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}
     */
    public static function ajustarIvaConversionPesos(array $registro, array $alicuotasOrigen, float $coeficiente): array
    {
        if (abs($coeficiente - 1.0) < 0.000001) {
            return $registro;
        }

        $cerradas = self::alicuotasOrigenCerradas($alicuotasOrigen);
        $cambio = false;
        foreach ($registro['alicuotas'] ?? [] as $i => $fila) {
            $codigo = self::codigoAlicuotaFila($fila);
            $tasa = self::TASA_POR_LID[$codigo] ?? 0.0;
            if ($tasa <= 0 || ! ($cerradas[$codigo] ?? false)) {
                continue;
            }
            $neto = (float) ($fila['neto_gravado'] ?? $fila['neto'] ?? 0);
            $iva = (float) ($fila['impuesto_liquidado'] ?? $fila['iva'] ?? 0);
            if (abs($neto) < 0.0001) {
                continue;
            }
            $esperado = round($neto * $tasa / 100, 2);
            if (abs($iva - $esperado) <= 0.01) {
                continue;
            }
            $registro['alicuotas'][$i]['impuesto_liquidado'] = $esperado;
            if (array_key_exists('iva', $registro['alicuotas'][$i])) {
                $registro['alicuotas'][$i]['iva'] = $esperado;
            }
            $cambio = true;
        }

        if (! $cambio) {
            return $registro;
        }

        $registro = self::cerrarResidualConversion($registro);

        return self::sincronizarCreditoFiscal($registro);
    }

    /**
     * Misma alineación de IVA, para el crédito de IVA Simple cuando no sale del libro.
     *
     * @param  array<string, mixed>  $totales
     * @param  list<array<string, mixed>>  $alicuotasOrigen
     * @return array<string, mixed>
     */
    public static function alinearIvaConversionEnTotales(array $totales, array $alicuotasOrigen, float $coeficiente): array
    {
        if (abs($coeficiente - 1.0) < 0.000001 || ! isset($totales['alicuotas']) || ! is_array($totales['alicuotas'])) {
            return $totales;
        }

        $cerradas = self::alicuotasOrigenCerradas($alicuotasOrigen);
        $iva = 0.0;
        $cambio = false;
        foreach ($totales['alicuotas'] as $i => $fila) {
            $codigo = self::codigoAlicuotaFila($fila);
            $tasa = self::TASA_POR_LID[$codigo] ?? (float) ($fila['tasa'] ?? 0);
            $neto = (float) ($fila['neto'] ?? $fila['neto_gravado'] ?? 0);
            $ivaFila = (float) ($fila['iva'] ?? $fila['impuesto_liquidado'] ?? 0);
            if ($tasa > 0 && ($cerradas[$codigo] ?? false) && abs($neto) >= 0.0001) {
                $esperado = round($neto * $tasa / 100, 2);
                if (abs($ivaFila - $esperado) > 0.01) {
                    $totales['alicuotas'][$i]['iva'] = $esperado;
                    if (array_key_exists('impuesto_liquidado', $totales['alicuotas'][$i])) {
                        $totales['alicuotas'][$i]['impuesto_liquidado'] = $esperado;
                    }
                    $ivaFila = $esperado;
                    $cambio = true;
                }
            }
            $iva += $ivaFila;
        }

        if ($cambio) {
            $totales['iva'] = round($iva, 2);
            $totales['credito_computable'] = round($iva + (float) ($totales['iva_importacion'] ?? 0), 2);
        }

        return $totales;
    }

    /**
     * @param  list<array<string, mixed>>  $alicuotasOrigen
     * @return array<string, bool>
     */
    private static function alicuotasOrigenCerradas(array $alicuotasOrigen): array
    {
        $cerradas = [];
        foreach ($alicuotasOrigen as $fila) {
            $codigo = self::codigoAlicuotaFila($fila);
            $tasa = self::TASA_POR_LID[$codigo] ?? (float) ($fila['tasa'] ?? 0);
            if ($tasa <= 0) {
                continue;
            }
            $neto = (float) ($fila['neto'] ?? $fila['neto_gravado'] ?? 0);
            $iva = (float) ($fila['iva'] ?? $fila['impuesto_liquidado'] ?? 0);
            $esperado = round($neto * $tasa / 100, 2);
            $cerradas[$codigo] = abs($iva - $esperado) <= 0.01;
        }

        return $cerradas;
    }

    /**
     * @param  array<string, mixed>  $fila
     */
    private static function codigoAlicuotaFila(array $fila): string
    {
        $codigo = (string) ($fila['alicuota_iva'] ?? $fila['codigo_lid'] ?? '');
        if ($codigo !== '') {
            return str_pad($codigo, 4, '0', STR_PAD_LEFT);
        }

        return LibroIvaDigitalMapeosSupport::codigoAlicuotaLid((float) ($fila['tasa'] ?? 0));
    }

    /**
     * @param  array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}  $registro
     * @return array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}
     */
    private static function cerrarResidualConversion(array $registro): array
    {
        $residual = self::residualCabecera($registro['cabecera'], $registro['alicuotas'] ?? []);
        $ivaImportacion = (float) ($registro['iva_importacion'] ?? 0);
        if (abs($ivaImportacion) > 0.0001) {
            $residual = round($residual - $ivaImportacion, 2);
        }
        if (abs($residual) < 0.005) {
            return $registro;
        }

        if ($residual > 0) {
            $registro['cabecera']['no_integra_neto'] = round(
                (float) ($registro['cabecera']['no_integra_neto'] ?? 0) + $residual,
                2,
            );

            return $registro;
        }

        $falta = round(-$residual, 2);
        foreach (['no_integra_neto', 'operaciones_exentas', 'otros_tributos'] as $campo) {
            $actual = round((float) ($registro['cabecera'][$campo] ?? 0), 2);
            if ($actual + 0.001 < $falta) {
                continue;
            }
            $registro['cabecera'][$campo] = round($actual - $falta, 2);

            return $registro;
        }

        $registro['cabecera']['importe_total'] = round(
            (float) ($registro['cabecera']['importe_total'] ?? 0) + $falta,
            2,
        );

        return $registro;
    }

    /**
     * IVA sin neto y sin pareja para reubicar (ej. concepto I 10.5% sin G),
     * o impuesto en alícuota 0% (0003): ARCA rechaza «impuesto liquidado ≠ 0».
     * Se mueve a Otros tributos (campo 22).
     *
     * @param  array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}  $registro
     * @return array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}
     */
    public static function absorberAlicuotasSinNeto(array $registro): array
    {
        $alicuotas = $registro['alicuotas'] ?? [];
        if ($alicuotas === []) {
            return $registro;
        }

        $conservar = [];
        $ivaHuerfano = 0.0;
        foreach ($alicuotas as $fila) {
            $codigo = str_pad((string) ($fila['alicuota_iva'] ?? $fila['codigo_lid'] ?? ''), 4, '0', STR_PAD_LEFT);
            $tasa = self::TASA_POR_LID[$codigo] ?? 0.0;
            $neto = (float) ($fila['neto_gravado'] ?? $fila['neto'] ?? 0);
            $iva = (float) ($fila['impuesto_liquidado'] ?? $fila['iva'] ?? 0);
            $ivaEnCero = $tasa <= 0 && abs($iva) > 0.0001;
            $ivaSinNeto = $tasa > 0 && abs($neto) < 0.0001 && abs($iva) > 0.0001;
            if ($ivaEnCero || $ivaSinNeto) {
                $ivaHuerfano += $iva;
                if ($ivaEnCero && abs($neto) > 0.0001) {
                    $fila['impuesto_liquidado'] = 0.0;
                    if (array_key_exists('iva', $fila)) {
                        $fila['iva'] = 0.0;
                    }
                    $conservar[] = $fila;
                }
                continue;
            }
            $conservar[] = $fila;
        }

        if (abs($ivaHuerfano) < 0.0001) {
            return $registro;
        }

        $registro['alicuotas'] = array_values($conservar);
        $registro['cabecera']['cantidad_alicuotas'] = count($registro['alicuotas']);
        $registro['cabecera']['otros_tributos'] = round(
            (float) ($registro['cabecera']['otros_tributos'] ?? 0) + $ivaHuerfano,
            2,
        );

        return $registro;
    }

    /**
     * Sin prorrateo CF global, el crédito computable debe = suma del impuesto liquidado.
     *
     * @param  array{cabecera: array<string, mixed>, alicuotas?: list<array<string, mixed>>}  $registro
     * @return array{cabecera: array<string, mixed>, alicuotas?: list<array<string, mixed>>}
     */
    public static function sincronizarCreditoFiscal(array $registro): array
    {
        $ivaSum = 0.0;
        foreach ($registro['alicuotas'] ?? [] as $fila) {
            $ivaSum += (float) ($fila['impuesto_liquidado'] ?? $fila['iva'] ?? 0);
        }
        $ivaSum = round($ivaSum + (float) ($registro['iva_importacion'] ?? 0), 2);
        $cf = round((float) ($registro['cabecera']['credito_fiscal_computable'] ?? 0), 2);
        // Prorrateo global: CF queda en 0 aunque haya IVA en alícuotas.
        if (abs($cf) < 0.001 && $ivaSum > 0.001) {
            return $registro;
        }
        $registro['cabecera']['credito_fiscal_computable'] = $ivaSum;

        return $registro;
    }

    /**
     * @param  array{cabecera: array<string, mixed>, alicuotas?: list<array<string, mixed>>}  $registro
     */
    public static function aplicarAjusteCabeceraSinNegativo(array &$registro, float $ajuste): void
    {
        $preferido = self::campoAjusteCabecera($registro);
        $candidatos = array_values(array_unique([
            $preferido,
            'impuestos_internos',
            'no_integra_neto',
            'operaciones_exentas',
            'otros_tributos',
        ]));

        foreach ($candidatos as $campo) {
            $nuevo = round((float) ($registro['cabecera'][$campo] ?? 0) + $ajuste, 2);
            if ($nuevo < -0.001) {
                continue;
            }
            $registro['cabecera'][$campo] = $nuevo;

            return;
        }
    }

    /**
     * Pasa un desglose en moneda del comprobante a pesos (× cotización).
     * El TXT de Portal IVA se informa siempre en PES con tipo de cambio 1.
     *
     * @param  array<string, mixed>  $totales
     * @return array<string, mixed>
     */
    public static function aplicarCoeficiente(array $totales, float $coeficiente): array
    {
        if (abs($coeficiente - 1.0) < 0.000001) {
            return $totales;
        }

        foreach ([
            'neto_gravado',
            'iva',
            'iva_importacion',
            'exento',
            'no_integra',
            'perc_iva',
            'perc_iibb',
            'perc_municipal',
            'perc_nacional',
            'imp_interno',
            'otros',
            'credito_computable',
        ] as $campo) {
            if (! array_key_exists($campo, $totales)) {
                continue;
            }
            $totales[$campo] = round((float) $totales[$campo] * $coeficiente, 2);
        }

        if (isset($totales['alicuotas']) && is_array($totales['alicuotas'])) {
            foreach ($totales['alicuotas'] as $i => $fila) {
                foreach (['neto', 'iva', 'neto_gravado', 'impuesto_liquidado'] as $campo) {
                    if (! array_key_exists($campo, $fila)) {
                        continue;
                    }
                    $totales['alicuotas'][$i][$campo] = round((float) $fila[$campo] * $coeficiente, 2);
                }
            }
            $ivas = array_column($totales['alicuotas'], 'iva');
            if ($ivas !== []) {
                $totales['credito_computable'] = round(array_sum($ivas), 2);
            }
        }

        return $totales;
    }
}
