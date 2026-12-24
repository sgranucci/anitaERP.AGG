<?php

declare(strict_types=1);

namespace App\Support\Caja;

use App\Support\Caja\IngresoEgresoAsientoPesosSupport;
use App\Support\Contable\AsientoBalanceSupport;
use App\Support\Numerico\NumeroDecimalLocalSupport;
use InvalidArgumentException;

/**
 * Cuadre cuentas de caja ↔ asiento en IE.
 *
 * Si hay una sola cuenta de caja en monto 0 y el asiento tiene importe,
 * copia el total del asiento a esa cuenta (incidente 97721).
 * El error de discrepancia solo aplica cuando la caja ya tenía monto ≠ 0.
 */
final class IngresoEgresoCuadreCajaAsientoSupport
{
    public const TOLERANCIA = 0.02;

    /**
     * Si hay exactamente una cuenta de caja con monto 0 y el asiento tiene total,
     * asigna ese total (positivo) al monto de la cuenta.
     *
     * @param  array<string, mixed>  $data
     * @return bool true si se copió un monto
     */
    public static function aplicarMontoAsientoSiCajaEnCero(array &$data): bool
    {
        if (IngresoEgresoOperacionVariaSupport::esOpvDesdeData($data)
            || IngresoEgresoMultichequeSupport::esMultichequeDesdeData($data)) {
            return false;
        }

        $indices = self::indicesCuentasCajaCargadas($data);
        if (count($indices) !== 1) {
            return false;
        }

        $i = $indices[0];
        $montos = array_values((array) ($data['montos'] ?? []));
        $montoActual = NumeroDecimalLocalSupport::aFloat($montos[$i] ?? 0);
        if (abs($montoActual) > 0.000001) {
            return false;
        }

        $totalesAsiento = self::totalesAsiento($data);
        $totalAsiento = max($totalesAsiento['debe'], $totalesAsiento['haber']);
        $totalAsiento = round($totalAsiento - self::importeAsientoPorEncimaDeLaCaja($data), 2);
        if ($totalAsiento <= self::TOLERANCIA) {
            return false;
        }

        while (count($montos) <= $i) {
            $montos[] = 0;
        }
        $montos[$i] = round($totalAsiento, 2);
        $data['montos'] = $montos;

        return true;
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidArgumentException
     */
    public static function assertCuadre(array $data): void
    {
        // Antes del cuadre caja↔asiento: Debe+Haber en la misma línea engaña los totales.
        AsientoBalanceSupport::assertLineasSinDebeYHaber($data, 'asiento');

        if (IngresoEgresoOperacionVariaSupport::esOpvDesdeData($data)) {
            IngresoEgresoOperacionVariaSupport::assertAsientoSolo($data);

            return;
        }

        $totalesCaja = self::totalesOperacionCaja($data);
        $totalesAsiento = self::totalesAsiento($data);

        $totalOperacion = max($totalesCaja['debe'], $totalesCaja['haber']);
        $totalAsiento = max($totalesAsiento['debe'], $totalesAsiento['haber']);

        // Caja en cero y asiento con importe: no se pudo autocompletar (p. ej. varias cuentas)
        if ($totalAsiento > self::TOLERANCIA && $totalOperacion <= self::TOLERANCIA) {
            throw new InvalidArgumentException(
                'Debe cargar el monto en las cuentas de caja. El asiento tiene importe pero las cuentas de caja quedaron en cero.'
            );
        }

        if ($totalOperacion > self::TOLERANCIA && $totalAsiento <= self::TOLERANCIA) {
            throw new InvalidArgumentException(
                'Debe generar el asiento contable. Las cuentas de caja tienen importe pero el asiento quedó en cero.'
            );
        }

        // La caja es el neto. El asiento puede ser mayor: retenciones de una OPA,
        // gastos del DTC en cobranza de tarjeta, o contrapartida Haber no-banco de una SP/OPP.
        $asientoEsperado = round($totalOperacion + self::importeAsientoPorEncimaDeLaCaja($data), 2);
        if ($totalOperacion > self::TOLERANCIA
            && abs($asientoEsperado - $totalAsiento) > self::TOLERANCIA) {
            throw new InvalidArgumentException(
                'Problemas en el asiento, no coincide el monto total de la operación con el asiento contable.'
            );
        }

        self::assertLineasCajaConMonto($data);
    }

    /**
     * Aplica autocompletado y valida; deja `$data['montos']` listo para persistir.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidArgumentException
     */
    public static function prepararYAssertCuadre(array &$data): void
    {
        self::aplicarMontoAsientoSiCajaEnCero($data);
        self::assertCuadre($data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    public static function indicesCuentasCajaCargadas(array $data): array
    {
        $cuentacajaIds = array_values((array) ($data['cuentacaja_ids'] ?? []));
        $indices = [];
        foreach ($cuentacajaIds as $i => $id) {
            if ((int) $id > 0) {
                $indices[] = (int) $i;
            }
        }

        return $indices;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{debe: float, haber: float}
     */
    public static function totalesOperacionCaja(array $data): array
    {
        $debe = 0.0;
        $haber = 0.0;

        $montos = array_values((array) ($data['montos'] ?? []));
        $cuentacajaIds = array_values((array) ($data['cuentacaja_ids'] ?? []));
        $monedaIds = array_values((array) ($data['moneda_ids'] ?? []));
        $cotizaciones = array_values((array) ($data['cotizaciones'] ?? []));
        $mezclaMonedas = IngresoEgresoAsientoPesosSupport::cajaTieneMonedasMezcladas($data);
        $n = max(count($montos), count($cuentacajaIds));

        for ($i = 0; $i < $n; $i++) {
            $cuentaId = (int) ($cuentacajaIds[$i] ?? 0);
            if ($cuentaId <= 0) {
                continue;
            }
            $monto = NumeroDecimalLocalSupport::aFloat($montos[$i] ?? 0);
            if ($mezclaMonedas) {
                $monedaLin = (int) ($monedaIds[$i] ?? 1);
                $monto = IngresoEgresoAsientoPesosSupport::aPesos(
                    $monto,
                    $monedaLin > 0 ? $monedaLin : 1,
                    $cotizaciones[$i] ?? 1,
                    $data['fecha'] ?? null
                );
            }
            if ($monto >= 0) {
                $debe += $monto;
            } else {
                $haber += abs($monto);
            }
        }

        foreach ((array) ($data['montocheque_recibidos'] ?? []) as $m) {
            $v = NumeroDecimalLocalSupport::aFloat($m);
            if ($v > 0) {
                $debe += $v;
            }
        }
        foreach ((array) ($data['montocheque_emitidos'] ?? []) as $m) {
            $v = NumeroDecimalLocalSupport::aFloat($m);
            if ($v > 0) {
                $haber += $v;
            }
        }

        // Canje / anulación+reemplazo: sin cuentas de caja; el importe vive en estos renglones.
        $totalesReemplazo = self::totalesChequesReemplazo($data);
        $debe += $totalesReemplazo['debe'];
        $haber += $totalesReemplazo['haber'];

        return ['debe' => round($debe, 2), 'haber' => round($haber, 2)];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{debe: float, haber: float}
     */
    public static function totalesChequesReemplazo(array $data): array
    {
        $debe = 0.0;
        $haber = 0.0;

        $montos = array_values((array) ($data['montocheque_reemplazo'] ?? []));
        $origenes = array_values((array) ($data['origen_reemplazo'] ?? []));
        $anulados = array_values((array) ($data['cheque_anulado_ids'] ?? []));
        $origenesAnulados = array_values((array) ($data['origen_anulado'] ?? []));
        $n = max(count($montos), count($origenes), count($anulados));

        for ($i = 0; $i < $n; $i++) {
            if ((int) ($anulados[$i] ?? 0) <= 0) {
                continue;
            }
            $v = NumeroDecimalLocalSupport::aFloat($montos[$i] ?? 0);
            if ($v <= 0) {
                continue;
            }
            $origen = strtoupper(trim((string) ($origenes[$i] ?? 'R')));
            if ($origen === 'T') {
                $anulado = strtoupper(trim((string) ($origenesAnulados[$i] ?? 'E')));
                if ($anulado === 'R') {
                    $debe += $v;
                } else {
                    $haber += $v;
                }
            } elseif ($origen === 'E') {
                $haber += $v;
            } else {
                $debe += $v;
            }
        }

        // Fallback si solo viene el JSON usado en preview de asiento.
        if ($debe <= 0.000001 && $haber <= 0.000001) {
            $raw = $data['datoscheques_reemplazo'] ?? null;
            $pares = is_string($raw) ? (json_decode($raw, true) ?: []) : (is_array($raw) ? $raw : []);
            foreach ($pares as $par) {
                if (! is_array($par) && ! is_object($par)) {
                    continue;
                }
                $par = (array) $par;
                if ((int) ($par['cheque_anulado_id'] ?? 0) <= 0) {
                    continue;
                }
                $v = NumeroDecimalLocalSupport::aFloat($par['monto_reemplazo'] ?? $par['monto_anulado'] ?? 0);
                if ($v <= 0) {
                    continue;
                }
                $origen = strtoupper(trim((string) ($par['origen_reemplazo'] ?? 'R')));
                if ($origen === 'T') {
                    $anulado = strtoupper(trim((string) ($par['origen_anulado'] ?? 'E')));
                    if ($anulado === 'R') {
                        $debe += $v;
                    } else {
                        $haber += $v;
                    }
                } elseif ($origen === 'E') {
                    $haber += $v;
                } else {
                    $debe += $v;
                }
            }
        }

        return ['debe' => round($debe, 2), 'haber' => round($haber, 2)];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{debe: float, haber: float}
     */
    public static function totalesAsiento(array $data): array
    {
        $totales = AsientoBalanceSupport::totalesEnMonedaPrimeraLinea(
            (array) ($data['debeasientos'] ?? $data['debes'] ?? []),
            (array) ($data['haberasientos'] ?? $data['haberes'] ?? []),
            (array) ($data['monedaasiento_ids'] ?? $data['moneda_ids'] ?? []),
            (array) ($data['cotizacionasientos'] ?? $data['cotizaciones'] ?? []),
        );

        return ['debe' => round($totales['total_debe'], 2), 'haber' => round($totales['total_haber'], 2)];
    }

    /**
     * Importe que está en el asiento y no entra a la cuenta de caja:
     * retenciones de una OPA, gastos del DTC de una cobranza de tarjeta,
     * o Haber no-banco del asiento de una SP (OPP) que se paga por un neto menor.
     *
     * @param  array<string, mixed>  $data
     */
    private static function importeAsientoPorEncimaDeLaCaja(array $data): float
    {
        return round(
            self::retencionesPrecalculadas($data)
            + self::gastosLiquidacionTarjeta($data)
            + self::contrapartidaHaberNoBancoSp($data),
            2
        );
    }

    /**
     * Haber no-caja/banco del asiento de la SP (OPP). La caja egresa el neto
     * y el asiento queda por el bruto de la solicitud.
     *
     * @param  array<string, mixed>  $data
     */
    private static function contrapartidaHaberNoBancoSp(array $data): float
    {
        if (array_key_exists('contrapartida_haber_no_banco', $data)) {
            return round(max(0, (float) $data['contrapartida_haber_no_banco']), 2);
        }

        $spId = (int) ($data['solicitudpago_id'] ?? 0);
        if ($spId <= 0) {
            return 0.0;
        }

        $sp = \App\Models\Solicitudpago\Solicitudpago::query()->find($spId);

        return IngresoEgresoSolicitudpagoSupport::contrapartidaHaberNoBanco($sp);
    }

    /**
     * Parte del asiento de liquidación de tarjeta que no entra en la caja.
     * Con neto a favor: asiento = bruto, caja = bruto − gastos → por encima = gastos.
     * Con gastos > bruto: asiento = gastos, caja = gastos − bruto → por encima = bruto.
     *
     * @param  array<string, mixed>  $data
     */
    private static function gastosLiquidacionTarjeta(array $data): float
    {
        $raw = $data['comprobantes_ivacompra_json'] ?? null;
        if (is_string($raw)) {
            $lista = json_decode($raw, true) ?: [];
        } elseif (is_array($raw)) {
            $lista = $raw;
        } else {
            return 0.0;
        }

        $gastos = 0.0;
        $bruto = 0.0;
        foreach ($lista as $comprobante) {
            if (! is_array($comprobante) || ! IngresoEgresoLiquidacionTarjetaSupport::es($comprobante)) {
                continue;
            }
            $gastos += NumeroDecimalLocalSupport::aFloat($comprobante['total'] ?? 0);
            $bruto += IngresoEgresoLiquidacionTarjetaSupport::bruto($comprobante);
        }

        return IngresoEgresoLiquidacionTarjetaSupport::importeAsientoNoEnCaja($bruto, $gastos);
    }

    /**
     * Retenciones de la solicitud anticipada. La caja transfiere el neto y el
     * asiento total es el bruto.
     *
     * @param  array<string, mixed>  $data
     */
    private static function retencionesPrecalculadas(array $data): float
    {
        if (array_key_exists('retenciones_precalculadas', $data)) {
            return round(max(0, (float) $data['retenciones_precalculadas']), 2);
        }

        $spId = (int) ($data['solicitudpago_id'] ?? 0);
        if ($spId <= 0) {
            return 0.0;
        }

        $sp = \App\Models\Solicitudpago\Solicitudpago::query()->find($spId);

        return round(max(0, \App\Support\Solicitudpago\SolicitudpagoRetencionCalculoSupport::totalImportes($sp)), 2);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidArgumentException
     */
    private static function assertLineasCajaConMonto(array $data): void
    {
        $montos = array_values((array) ($data['montos'] ?? []));
        $cuentacajaIds = array_values((array) ($data['cuentacaja_ids'] ?? []));
        $n = max(count($montos), count($cuentacajaIds));

        for ($i = 0; $i < $n; $i++) {
            $cuentaId = (int) ($cuentacajaIds[$i] ?? 0);
            if ($cuentaId <= 0) {
                continue;
            }
            $monto = NumeroDecimalLocalSupport::aFloat($montos[$i] ?? 0);
            if (abs($monto) < 0.000001) {
                throw new InvalidArgumentException(
                    'Ingrese un monto en todas las cuentas de caja seleccionadas.'
                );
            }
        }
    }
}
