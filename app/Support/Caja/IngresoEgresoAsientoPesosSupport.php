<?php

declare(strict_types=1);

namespace App\Support\Caja;

use App\Support\Configuracion\CotizacionVigenteSupport;

/**
 * El asiento de I/E se graba en pesos, con la cotización de la operación.
 * Solo queda en moneda extranjera cuando todas las patas con importe están
 * en esa misma moneda (operación nativa en dólares).
 *
 * La caja sigue en la moneda de cada cuenta. Los dólares de caja admiten
 * 6 decimales para que la conversión a pesos cierre al centavo.
 */
final class IngresoEgresoAsientoPesosSupport
{
    public const DECIMALES_CAJA = 6;

    public static function redondearCaja(float $monto): float
    {
        return round($monto, self::DECIMALES_CAJA);
    }

    public static function formatearCaja(float $monto): string
    {
        $monto = self::redondearCaja($monto);
        $decimales = abs($monto - round($monto, 2)) > 0.0000005 ? self::DECIMALES_CAJA : 2;

        return number_format($monto, $decimales, ',', '.');
    }

    public static function aPesos(float $importe, int $monedaId, mixed $cotizacion, mixed $fecha = null): float
    {
        $monedaId = $monedaId > 0 ? $monedaId : 1;
        if ($monedaId <= 1) {
            return round($importe, 2);
        }

        $tasa = CotizacionVigenteSupport::ventaEfectiva($cotizacion, $monedaId, is_string($fecha) ? $fecha : null);

        return round($importe * $tasa, 2);
    }

    /**
     * @param  list<mixed>  $monedaIds
     * @param  list<mixed>  $montos
     */
    public static function esOperacionNativaExtranjera(array $monedaIds, array $montos): bool
    {
        $moneda = null;
        $n = max(count($monedaIds), count($montos));
        for ($i = 0; $i < $n; $i++) {
            $monto = (float) ($montos[$i] ?? 0);
            if (abs($monto) < 0.0000005) {
                continue;
            }
            $monedaLinea = (int) ($monedaIds[$i] ?? 1);
            if ($monedaLinea <= 1) {
                return false;
            }
            if ($moneda === null) {
                $moneda = $monedaLinea;
            } elseif ($moneda !== $monedaLinea) {
                return false;
            }
        }

        return $moneda !== null;
    }

    /**
     * @param  iterable<mixed>  $datosCaja
     * @param  iterable<mixed>  $cheques
     */
    public static function esOperacionNativaExtranjeraDesdeCaja(iterable $datosCaja, iterable $cheques = []): bool
    {
        $monedas = [];
        $montos = [];
        foreach ($datosCaja as $linea) {
            $linea = (object) $linea;
            $monedas[] = (int) ($linea->moneda_ids ?? $linea->moneda_id ?? 1);
            $montos[] = (float) ($linea->montos ?? $linea->monto ?? 0);
        }
        foreach ($cheques as $cheque) {
            $cheque = (object) $cheque;
            $monedas[] = (int) ($cheque->moneda_ids ?? $cheque->moneda_id ?? 1);
            $montos[] = (float) ($cheque->montos ?? $cheque->monto ?? 0);
        }

        return self::esOperacionNativaExtranjera($monedas, $montos);
    }

    /**
     * Pasa a pesos las líneas del asiento que vinieron en moneda extranjera.
     *
     * @param  list<array<string, mixed>>  $asiento
     */
    public static function pasarLineasAPesos(array &$asiento, mixed $fecha = null): void
    {
        foreach ($asiento as &$linea) {
            $monedaId = (int) ($linea['moneda_id'] ?? 1);
            if ($monedaId <= 1) {
                $linea['moneda_id'] = 1;
                if ($linea['debe'] !== '' && $linea['debe'] !== null) {
                    $linea['debe'] = round((float) $linea['debe'], 2);
                }
                if ($linea['haber'] !== '' && $linea['haber'] !== null) {
                    $linea['haber'] = round((float) $linea['haber'], 2);
                }

                continue;
            }

            $cotizacion = $linea['cotizacion'] ?? 1;
            if ($linea['debe'] !== '' && $linea['debe'] !== null) {
                $linea['debe'] = self::aPesos((float) $linea['debe'], $monedaId, $cotizacion, $fecha);
            }
            if ($linea['haber'] !== '' && $linea['haber'] !== null) {
                $linea['haber'] = self::aPesos((float) $linea['haber'], $monedaId, $cotizacion, $fecha);
            }
            $linea['moneda_id'] = 1;
        }
        unset($linea);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function cajaTieneMonedasMezcladas(array $data): bool
    {
        $monedaIds = array_values((array) ($data['moneda_ids'] ?? []));
        $montos = array_values((array) ($data['montos'] ?? []));
        $vista = null;
        $n = max(count($monedaIds), count($montos));
        for ($i = 0; $i < $n; $i++) {
            if (abs((float) ($montos[$i] ?? 0)) < 0.0000005) {
                continue;
            }
            $moneda = (int) ($monedaIds[$i] ?? 1);
            if ($moneda <= 0) {
                $moneda = 1;
            }
            if ($vista === null) {
                $vista = $moneda;
            } elseif ($vista !== $moneda) {
                return true;
            }
        }

        return false;
    }
}
