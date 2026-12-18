<?php

declare(strict_types=1);

namespace App\Support\Contable\PercepcionSufrida;

/**
 * Cruza cada línea del mayor contra el reporte por comprobante e importe.
 * Lo que está en el reporte y no en el mayor no se lista ni se informa.
 * El importe que sale en el archivo es el del mayor: unos centavos de diferencia
 * con el concepto del comprobante no dejan la percepción afuera.
 */
final class PercepcionSufridaCruceSupport
{
    /** Centavos de redondeo entre el asiento y el concepto del comprobante. */
    private const TOLERANCIA_REDONDEO = 0.10;
    /**
     * @param  list<array<string, mixed>>  $mayor
     * @param  list<array<string, mixed>>  $reporte
     * @return array{
     *     cruzados: list<array<string, mixed>>,
     *     diferencias: list<array<string, mixed>>,
     *     totales: array<string, float|int>
     * }
     */
    public static function cruzar(array $mayor, array $reporte, bool $porJurisdiccion): array
    {
        $pool = [];
        foreach ($reporte as $linea) {
            $clave = (string) ($linea['clave_comprobante'] ?? '');
            if ($clave === '') {
                continue;
            }
            $pool[$clave][] = $linea;
        }

        $gruposMayor = [];
        foreach ($mayor as $linea) {
            $gruposMayor[(string) ($linea['clave_comprobante'] ?? '')][] = $linea;
        }

        $cruzados = [];
        $diferencias = [];

        foreach ($gruposMayor as $clave => $lineasMayor) {
            $disponibles = $pool[$clave] ?? [];
            $usados = [];
            $sinMatch = [];

            foreach ($lineasMayor as $lineaMayor) {
                $importeMayor = round((float) ($lineaMayor['importe'] ?? 0), 2);
                $idx = self::indiceImporteExacto($disponibles, $usados, $importeMayor);
                if ($idx === null) {
                    $sinMatch[] = $lineaMayor;
                    continue;
                }
                $usados[$idx] = true;
                $cruzados[] = self::lineaCruzada($lineaMayor, $disponibles[$idx]);
            }

            $restantes = [];
            foreach ($disponibles as $idx => $linea) {
                if (! isset($usados[$idx])) {
                    $restantes[] = $linea;
                }
            }

            // El asiento puede partir una percepción en varias líneas y el
            // comprobante guardarla en un solo concepto. Si la suma cierra,
            // entra un renglón con el total: SIFERE informa un importe por
            // comprobante y jurisdicción.
            if ($porJurisdiccion) {
                $consolidado = self::cruzarSumaMayorContraUnConcepto($sinMatch, $restantes);
                if ($consolidado !== null) {
                    $cruzados[] = $consolidado;
                    $sinMatch = [];
                    $restantes = [];
                }
            }

            foreach ($sinMatch as $lineaMayor) {
                if ($porJurisdiccion && $restantes !== [] && self::sumaNativa($restantes, (float) ($lineaMayor['importe'] ?? 0))) {
                    foreach ($restantes as $reporteLinea) {
                        $cruzados[] = self::lineaCruzada($lineaMayor, $reporteLinea);
                    }
                    $restantes = [];
                    continue;
                }
                $idxCercano = self::indiceDentroDeTolerancia($restantes, (float) ($lineaMayor['importe'] ?? 0));
                if ($idxCercano !== null) {
                    $cruzados[] = self::lineaCruzada($lineaMayor, $restantes[$idxCercano], true);
                    unset($restantes[$idxCercano]);
                    $restantes = array_values($restantes);
                    continue;
                }
                $importeMayor = self::pesos($lineaMayor);
                $reporteLinea = array_shift($restantes);
                if ($reporteLinea === null && $porJurisdiccion && self::informableSinConcepto($lineaMayor)) {
                    $cruzados[] = self::lineaInformadaDesdeMayor($lineaMayor);
                    continue;
                }
                $importeReporte = $reporteLinea === null ? 0.0 : self::pesosDeParte($lineaMayor, $reporteLinea);
                $diferencias[] = self::filaDiferencia($lineaMayor, $reporteLinea, $importeMayor, $importeReporte);
            }
        }

        $totalMayor = round(array_sum(array_map(
            static fn (array $l) => self::pesos($l),
            $mayor,
        )), 2);
        $totalDif = round(array_sum(array_map(
            static fn (array $l) => (float) ($l['diferencia'] ?? 0),
            $diferencias,
        )), 2);

        $cruzado = 0.0;
        $cruzadoPorJurisdiccion = [];
        foreach ($cruzados as $linea) {
            $importe = self::pesos($linea);
            $cruzado += $importe;
            if (! $porJurisdiccion) {
                continue;
            }
            $jur = (int) ($linea['jurisdiccion'] ?? 0);
            if (! PercepcionSufridaLineaSupport::esJurisdiccionSifere($jur)) {
                continue;
            }
            $cruzadoPorJurisdiccion[$jur] = round(($cruzadoPorJurisdiccion[$jur] ?? 0.0) + $importe, 2);
        }
        ksort($cruzadoPorJurisdiccion);

        $cruzado = round($cruzado, 2);
        $sumaJurisdicciones = round(array_sum($cruzadoPorJurisdiccion), 2);
        $desvioCierre = $porJurisdiccion
            ? round($totalMayor - $sumaJurisdicciones - $totalDif, 2)
            : round($totalMayor - $cruzado - $totalDif, 2);

        return [
            'cruzados' => $cruzados,
            'diferencias' => $diferencias,
            'totales' => [
                'mayor' => $totalMayor,
                'cruzado' => $cruzado,
                'cruzado_por_jurisdiccion' => $cruzadoPorJurisdiccion,
                'cruzado_901' => round((float) ($cruzadoPorJurisdiccion[901] ?? 0), 2),
                'cruzado_902' => round((float) ($cruzadoPorJurisdiccion[902] ?? 0), 2),
                'diferencias' => $totalDif,
                'desvio_cierre' => $desvioCierre,
                'lineas_mayor' => count($mayor),
                'lineas_cruzadas' => count($cruzados),
                'lineas_diferencia' => count($diferencias),
            ],
        ];
    }

    /**
     * Varias líneas del mayor del mismo comprobante suman un único concepto.
     *
     * @param  list<array<string, mixed>>  $sinMatch
     * @param  list<array<string, mixed>>  $restantes
     * @return array<string, mixed>|null
     */
    private static function cruzarSumaMayorContraUnConcepto(array $sinMatch, array $restantes): ?array
    {
        if (count($sinMatch) < 2 || count($restantes) !== 1) {
            return null;
        }

        $concepto = $restantes[0];
        $jurisdiccion = (int) ($concepto['jurisdiccion'] ?? 0);
        if (! PercepcionSufridaLineaSupport::esJurisdiccionSifere($jurisdiccion)) {
            return null;
        }

        $suma = 0.0;
        $sumaNativa = 0.0;
        foreach ($sinMatch as $linea) {
            $jurLinea = (int) ($linea['jurisdiccion'] ?? 0);
            if ($jurLinea > 0 && $jurLinea !== $jurisdiccion) {
                return null;
            }
            $suma += self::pesos($linea);
            $sumaNativa += round((float) ($linea['importe'] ?? 0), 2);
        }
        $suma = round($suma, 2);
        $importeConcepto = self::pesos($concepto);
        if (abs($suma - $importeConcepto) > self::TOLERANCIA_REDONDEO) {
            return null;
        }

        $cruzada = self::lineaCruzada($sinMatch[0], $concepto, true);
        $cruzada['jurisdiccion'] = $jurisdiccion;
        $cruzada['importe'] = $suma;
        $cruzada['importe_pesos'] = $suma;
        $cruzada['importe_nativo'] = round($sumaNativa, 2);
        $cruzada['importe_reporte'] = $importeConcepto;
        $cruzada['clave_importe'] = (string) ($cruzada['clave_comprobante'] ?? '')
            .'|'.number_format($suma, 2, '.', '');

        return $cruzada;
    }

    /**
     * El importe nativo del mayor es la suma de las partes que quedaron sin cruzar.
     *
     * @param  list<array<string, mixed>>  $partes
     */
    private static function sumaNativa(array $partes, float $importeMayor): bool
    {
        if (count($partes) < 2) {
            return false;
        }
        $suma = 0.0;
        foreach ($partes as $parte) {
            $suma += round((float) ($parte['importe'] ?? 0), 2);
        }

        return abs(round($suma, 2) - round($importeMayor, 2)) < 0.02;
    }

    /**
     * Percepción del mayor con jurisdicción y CUIT, sin concepto en el comprobante.
     * Entra al archivo por el importe contable (por ejemplo la anulación de un EGR).
     *
     * @param  array<string, mixed>  $mayor
     */
    private static function informableSinConcepto(array $mayor): bool
    {
        return (string) ($mayor['cuit'] ?? '') !== ''
            && PercepcionSufridaLineaSupport::esJurisdiccionSifere((int) ($mayor['jurisdiccion'] ?? 0));
    }

    /**
     * @param  list<array<string, mixed>>  $pool
     */
    private static function indiceDentroDeTolerancia(array $pool, float $importe): ?int
    {
        $importe = round($importe, 2);
        $mejor = null;
        $distancia = self::TOLERANCIA_REDONDEO + 1;
        foreach ($pool as $idx => $linea) {
            $otro = round((float) ($linea['importe'] ?? 0), 2);
            $delta = abs($otro - $importe);
            if ($delta <= self::TOLERANCIA_REDONDEO && $delta < $distancia) {
                $mejor = (int) $idx;
                $distancia = $delta;
            }
        }

        return $mejor;
    }

    /**
     * @param  array<string, mixed>  $mayor
     * @return array<string, mixed>
     */
    private static function lineaInformadaDesdeMayor(array $mayor): array
    {
        $pesos = self::pesos($mayor);
        $mayor['importe'] = $pesos;
        $mayor['importe_pesos'] = $pesos;
        $mayor['importe_reporte'] = 0.0;

        return $mayor;
    }

    /**
     * @param  array<string, mixed>  $mayor
     * @param  array<string, mixed>  $reporte
     * @return array<string, mixed>
     */
    private static function lineaCruzada(array $mayor, array $reporte, bool $importeDelMayor = false): array
    {
        $pesos = $importeDelMayor ? self::pesos($mayor) : self::pesosDeParte($mayor, $reporte);

        return array_merge($mayor, [
            'jurisdiccion' => (int) ($reporte['jurisdiccion'] ?? $mayor['jurisdiccion'] ?? 0),
            'importe' => $pesos,
            'importe_pesos' => $pesos,
            'importe_reporte' => $pesos,
            'cuit' => self::primeroNoVacio($mayor, $reporte, 'cuit'),
            'emisor' => self::primeroNoVacio($mayor, $reporte, 'emisor'),
            'emisor_nombre' => self::primeroNoVacio($mayor, $reporte, 'emisor_nombre'),
            'descripcion' => self::primeroNoVacio($reporte, $mayor, 'descripcion'),
            'letra' => self::primeroNoVacio($reporte, $mayor, 'letra') !== ''
                ? self::primeroNoVacio($reporte, $mayor, 'letra')
                : ($mayor['letra'] ?? ''),
        ]);
    }

    /**
     * @param  array<string, mixed>  $linea
     */
    private static function pesos(array $linea): float
    {
        if (array_key_exists('importe_pesos', $linea)) {
            return round((float) $linea['importe_pesos'], 2);
        }

        return round((float) ($linea['importe'] ?? 0), 2);
    }

    /**
     * La parte del reporte, en pesos. Si el mayor está en moneda extranjera,
     * la cotización del movimiento manda sobre la del comprobante.
     *
     * @param  array<string, mixed>  $mayor
     * @param  array<string, mixed>  $reporte
     */
    private static function pesosDeParte(array $mayor, array $reporte): float
    {
        $nativo = round((float) ($reporte['importe'] ?? 0), 2);
        $cotizacion = self::cotizacionEnPesos($mayor);
        if ($cotizacion <= 1.0001) {
            $cotizacion = self::cotizacionEnPesos($reporte);
        }
        if ($cotizacion <= 1.0001) {
            return self::pesos($reporte) !== 0.0 && abs(self::pesos($reporte) - $nativo) > 0.009
                ? self::pesos($reporte)
                : $nativo;
        }

        return round($nativo * $cotizacion, 2);
    }

    /**
     * @param  array<string, mixed>  $linea
     */
    private static function cotizacionEnPesos(array $linea): float
    {
        if ((int) ($linea['moneda_id'] ?? 1) <= 1) {
            return 1.0;
        }

        return (float) ($linea['cotizacion'] ?? 0);
    }

    /**
     * @param  list<array<string, mixed>>  $pool
     * @param  array<int, true>  $usados
     */
    private static function indiceImporteExacto(array $pool, array $usados, float $importe): ?int
    {
        foreach ($pool as $idx => $linea) {
            if (isset($usados[$idx])) {
                continue;
            }
            $otro = round((float) ($linea['importe'] ?? 0), 2);
            if (abs($otro - $importe) < 0.009) {
                return (int) $idx;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $mayor
     * @param  array<string, mixed>|null  $reporte
     * @return array<string, mixed>
     */
    private static function filaDiferencia(array $mayor, ?array $reporte, float $importeMayor, float $importeReporte): array
    {
        return [
            'fecha' => (string) ($mayor['fecha'] ?? ''),
            'tipo' => (string) ($mayor['tipo'] ?? ''),
            'comprobante' => (string) ($mayor['comprobante'] ?? ''),
            'emisor' => (string) ($mayor['emisor'] ?? ''),
            'emisor_nombre' => (string) ($mayor['emisor_nombre'] ?? ''),
            'cuit' => (string) ($mayor['cuit'] ?? ''),
            'descripcion' => (string) ($mayor['descripcion'] ?? ''),
            'importe_mayor' => $importeMayor,
            'importe_reporte' => $importeReporte,
            'diferencia' => round($importeMayor - $importeReporte, 2),
            'jurisdiccion' => (int) ($reporte['jurisdiccion'] ?? $mayor['jurisdiccion'] ?? 0),
        ];
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    private static function primeroNoVacio(array $a, array $b, string $campo): string
    {
        $va = trim((string) ($a[$campo] ?? ''));
        if ($va !== '') {
            return $va;
        }

        return trim((string) ($b[$campo] ?? ''));
    }
}
