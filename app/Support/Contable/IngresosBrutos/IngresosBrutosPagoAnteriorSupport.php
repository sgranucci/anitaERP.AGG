<?php

declare(strict_types=1);

namespace App\Support\Contable\IngresosBrutos;

/**
 * Pago de la DJ ARBA de la quincena anterior asentado en la quincena actual.
 * Identificación por SP (proveedor/concepto de la config), no por texto ni banco.
 */
final class IngresosBrutosPagoAnteriorSupport
{
    /**
     * Quincena inmediata anterior: 2Q → 1Q mismo mes; 1Q → 2Q del mes previo.
     *
     * @return array{periodo: string, quincena: int}|null
     */
    public static function periodoQuincenaAnterior(string $periodoYm, int $quincena): ?array
    {
        $periodoYm = substr(preg_replace('/\D+/', '', $periodoYm) ?? '', 0, 6);
        if (strlen($periodoYm) !== 6 || ($quincena !== 1 && $quincena !== 2)) {
            return null;
        }

        if ($quincena === 2) {
            return ['periodo' => $periodoYm, 'quincena' => 1];
        }

        $anio = (int) substr($periodoYm, 0, 4);
        $mes = (int) substr($periodoYm, 4, 2);
        $mes--;
        if ($mes < 1) {
            $mes = 12;
            $anio--;
        }

        return [
            'periodo' => sprintf('%04d%02d', $anio, $mes),
            'quincena' => 2,
        ];
    }

    public static function coincideConVep(float $importe, float $vep, float $tolerancia = 1.0): bool
    {
        if ($vep < 0.01 || $importe < 0.01) {
            return false;
        }

        return abs($importe - $vep) <= $tolerancia + 0.001;
    }

    /**
     * Referencia contra la que comparar el Debe del pago (± $1):
     * 1) VEP de la liquidación guardada de la quincena anterior;
     * 2) si no hay, importe de la SP vinculada;
     * 3) si tampoco, VEP de referencia calculado para esa quincena.
     *
     * @return array{importe: float|null, origen: 'liquidacion'|'sp'|'calculado'|null}
     */
    public static function referenciaMatch(
        ?float $vepLiquidacion,
        ?float $montoSp,
        ?float $vepCalculado,
    ): array {
        if ($vepLiquidacion !== null && $vepLiquidacion >= 0.01) {
            return ['importe' => round($vepLiquidacion, 2), 'origen' => 'liquidacion'];
        }
        if ($montoSp !== null && $montoSp >= 0.01) {
            return ['importe' => round($montoSp, 2), 'origen' => 'sp'];
        }
        if ($vepCalculado !== null && $vepCalculado >= 0.01) {
            return ['importe' => round($vepCalculado, 2), 'origen' => 'calculado'];
        }

        return ['importe' => null, 'origen' => null];
    }
}
