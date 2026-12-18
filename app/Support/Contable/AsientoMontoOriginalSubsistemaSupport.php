<?php

declare(strict_types=1);

namespace App\Support\Contable;

use App\Models\Contable\Asiento;
use App\Support\Numerico\NumeroDecimalLocalSupport;
use InvalidArgumentException;

/**
 * Al corregir desde Contable un asiento nacido en un subsistema no se cambia
 * el monto general original: se pueden mover cuentas, centros y el detalle
 * entre líneas, pero el total Debe/Haber (en pesos) queda el de origen.
 *
 * Aplica cuando el asiento tiene FK de proceso y el ABM deja editarlo
 * (AGG: control de bloqueo inactivo; resto: recepción y comprobante de proveedor).
 */
final class AsientoMontoOriginalSubsistemaSupport
{
    public const TOLERANCIA = AsientoBalanceSupport::TOLERANCIA;

    /**
     * @param  object|array<string, mixed>  $asiento
     */
    public static function aplica(object|array $asiento): bool
    {
        return AsientoOrigenProcesoSupport::tieneOrigenProceso($asiento)
            && ! AsientoOrigenProcesoSupport::bloqueaEdicion($asiento);
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws InvalidArgumentException
     */
    public static function assertConservaMonto(Asiento $asiento, array $payload): void
    {
        if (! self::aplica($asiento)) {
            return;
        }

        $asiento->loadMissing('asiento_movimientos');
        $original = self::totalesDesdeMovimientos($asiento->asiento_movimientos ?? []);
        $nuevo = self::totalesDesdePayload($payload);

        if (self::difiere($original, $nuevo)) {
            throw new InvalidArgumentException(self::mensaje($original, $nuevo));
        }
    }

    /**
     * @param  iterable<int, object|array<string, mixed>>  $movimientos
     * @return array{debe_pesos: float, haber_pesos: float}
     */
    public static function totalesDesdeMovimientos(iterable $movimientos): array
    {
        $debe = 0.0;
        $haber = 0.0;

        foreach ($movimientos as $linea) {
            $monto = (float) (is_array($linea) ? ($linea['monto'] ?? 0) : ($linea->monto ?? 0));
            if (abs($monto) < 0.0001) {
                continue;
            }
            $monedaId = (int) (is_array($linea) ? ($linea['moneda_id'] ?? 1) : ($linea->moneda_id ?? 1));
            $cotizacion = (float) (is_array($linea) ? ($linea['cotizacion'] ?? 0) : ($linea->cotizacion ?? 0));
            $enPesos = AsientoBalanceSupport::montoFirmadoEnPesos(abs($monto), $monedaId > 0 ? $monedaId : 1, $cotizacion);
            if ($monto > 0) {
                $debe += $enPesos;
            } else {
                $haber += $enPesos;
            }
        }

        return [
            'debe_pesos' => round($debe, 2),
            'haber_pesos' => round($haber, 2),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{debe_pesos: float, haber_pesos: float}
     */
    public static function totalesDesdePayload(array $payload): array
    {
        $debes = array_values(is_array($payload['debes'] ?? null) ? $payload['debes'] : []);
        $haberes = array_values(is_array($payload['haberes'] ?? null) ? $payload['haberes'] : []);
        $monedas = array_values(is_array($payload['moneda_ids'] ?? null) ? $payload['moneda_ids'] : []);
        $cotizaciones = array_values(is_array($payload['cotizaciones'] ?? null) ? $payload['cotizaciones'] : []);
        $q = max(count($debes), count($haberes));

        $debe = 0.0;
        $haber = 0.0;
        for ($i = 0; $i < $q; $i++) {
            $montoDebe = AsientoBalanceSupport::parseMonto($debes[$i] ?? null);
            $montoHaber = AsientoBalanceSupport::parseMonto($haberes[$i] ?? null);
            if ($montoDebe <= 0 && $montoHaber <= 0) {
                continue;
            }

            $monedaId = self::monedaId($monedas[$i] ?? null);
            $cotizacion = NumeroDecimalLocalSupport::aFloat($cotizaciones[$i] ?? null, 0.0);
            if ($montoDebe > 0) {
                $debe += AsientoBalanceSupport::montoFirmadoEnPesos($montoDebe, $monedaId, $cotizacion);
            }
            if ($montoHaber > 0) {
                $haber += AsientoBalanceSupport::montoFirmadoEnPesos($montoHaber, $monedaId, $cotizacion);
            }
        }

        return [
            'debe_pesos' => round($debe, 2),
            'haber_pesos' => round($haber, 2),
        ];
    }

    /**
     * @param  array{debe_pesos: float, haber_pesos: float}  $original
     * @param  array{debe_pesos: float, haber_pesos: float}  $nuevo
     */
    public static function difiere(array $original, array $nuevo): bool
    {
        return abs($original['debe_pesos'] - $nuevo['debe_pesos']) > self::TOLERANCIA
            || abs($original['haber_pesos'] - $nuevo['haber_pesos']) > self::TOLERANCIA;
    }

    /**
     * @param  array{debe_pesos: float, haber_pesos: float}  $original
     * @param  array{debe_pesos: float, haber_pesos: float}  $nuevo
     */
    public static function mensaje(array $original, array $nuevo): string
    {
        return 'Este asiento viene de un subsistema. Se pueden corregir cuentas, centros y detalle, '
            .'pero el monto total original no se puede cambiar (Debe '
            .AsientoImportColumnasSupport::formatearImporte($original['debe_pesos'])
            .'). El asiento quedó en Debe '
            .AsientoImportColumnasSupport::formatearImporte($nuevo['debe_pesos'])
            .'. Para cambiar importes, modificá la operación de origen.';
    }

    private static function monedaId(mixed $valor): int
    {
        if ($valor === null || $valor === '') {
            return 1;
        }
        if (is_numeric($valor)) {
            $id = (int) $valor;

            return $id > 0 ? $id : 1;
        }

        return 1;
    }
}
