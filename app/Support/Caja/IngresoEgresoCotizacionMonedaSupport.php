<?php

declare(strict_types=1);

namespace App\Support\Caja;

use App\Models\Caja\Caja_Movimiento_Cuentacaja;
use App\Support\Configuracion\CotizacionVigenteSupport;
use App\Support\Numerico\NumeroDecimalLocalSupport;
use InvalidArgumentException;

/**
 * Cotización obligatoria y única en moneda extranjera al grabar un IE.
 *
 * El formulario arranca los renglones en 0 y el parseo de importes completa 1 cuando el campo
 * queda vacío. Un renglón en dólares con cotización 1 entra a caja, al asiento y a la cuenta
 * corriente como si fuera un peso, y recién aparece días después en el control contra Anita.
 *
 * La moneda del I/E es la de la cuenta de caja (y del asiento). El comprobante IVA (ICO/etc.)
 * tiene que grabarse con la misma moneda y cotización: si la cabecera queda en pesos y el
 * asiento en dólares, el control diario marca falso "Factura ≠ asiento I/E".
 *
 * Además, toda la operación (caja, asiento, cheques) comparte una sola cotización por moneda:
 * una línea del asiento agregada a mano con la tasa del día no puede quedar distinta de la
 * de la caja (desbalance en pesos tipo EGR 10291: 1580 vs 1625).
 */
final class IngresoEgresoCotizacionMonedaSupport
{
    /**
     * Grupos del formulario: moneda, cotización y monto de cada bloque de renglones.
     *
     * @var list<array{titulo: string, moneda: string, cotizacion: string, montos: list<string>, campo: string}>
     */
    private const GRUPOS = [
        [
            'titulo' => 'la cuenta de caja',
            'moneda' => 'moneda_ids',
            'cotizacion' => 'cotizaciones',
            'montos' => ['montos'],
            'campo' => 'cotizaciones',
        ],
        [
            'titulo' => 'el asiento contable',
            'moneda' => 'monedaasiento_ids',
            'cotizacion' => 'cotizacionasientos',
            'montos' => ['debeasientos', 'haberasientos'],
            'campo' => 'cotizacionasientos',
        ],
        [
            'titulo' => 'el cheque recibido',
            'moneda' => 'monedacheque_recibido_ids',
            'cotizacion' => 'cotizacioncheque_recibidos',
            'montos' => ['montocheque_recibidos'],
            'campo' => 'cotizacioncheque_recibidos',
        ],
        [
            'titulo' => 'el cheque emitido',
            'moneda' => 'moneda_emitido_ids',
            'cotizacion' => 'cotizacioncheque_emitidos',
            'montos' => ['montocheque_emitidos'],
            'campo' => 'cotizacioncheque_emitidos',
        ],
        [
            'titulo' => 'el cheque de reemplazo',
            'moneda' => 'moneda_reemplazo_ids',
            'cotizacion' => 'cotizacioncheque_reemplazo',
            'montos' => ['montocheque_reemplazo'],
            'campo' => 'cotizacioncheque_reemplazo',
        ],
    ];

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidArgumentException
     */
    public static function assertCotizacionEnMonedaExtranjera(array $data): void
    {
        foreach (self::GRUPOS as $grupo) {
            $renglon = self::primerRenglonSinCotizacion($data, $grupo);
            if ($renglon === null) {
                continue;
            }

            throw new InvalidArgumentException(
                'Cargue la cotización en '.$grupo['titulo'].' del renglón '.$renglon.
                ': en moneda extranjera no puede quedar en 0 ni en 1.'
            );
        }
    }

    /**
     * Campo del formulario donde mostrar el error del primer grupo que falla.
     *
     * @param  array<string, mixed>  $data
     */
    public static function campoConError(array $data): string
    {
        foreach (self::GRUPOS as $grupo) {
            if (self::primerRenglonSinCotizacion($data, $grupo) !== null) {
                return $grupo['campo'];
            }
        }

        return self::GRUPOS[0]['campo'];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{titulo: string, moneda: string, cotizacion: string, montos: list<string>, campo: string}  $grupo
     * @return int|null número de renglón (base 1) sin cotización válida
     */
    private static function primerRenglonSinCotizacion(array $data, array $grupo): ?int
    {
        $monedas = array_values((array) ($data[$grupo['moneda']] ?? []));
        $cotizaciones = array_values((array) ($data[$grupo['cotizacion']] ?? []));

        $montos = [];
        foreach ($grupo['montos'] as $campoMonto) {
            $montos[] = array_values((array) ($data[$campoMonto] ?? []));
        }

        foreach ($monedas as $i => $moneda) {
            if ((int) $moneda <= CotizacionVigenteSupport::MONEDA_LOCAL_ID) {
                continue;
            }

            $importe = 0.0;
            foreach ($montos as $lista) {
                $importe += abs(NumeroDecimalLocalSupport::aFloat($lista[$i] ?? 0));
            }
            if ($importe < 0.000001) {
                continue;
            }

            $cotizacion = NumeroDecimalLocalSupport::aFloat($cotizaciones[$i] ?? 0);
            if ($cotizacion <= CotizacionVigenteSupport::COTIZACION_MINIMA_EXTRANJERA) {
                return (int) $i + 1;
            }
        }

        return null;
    }

    /**
     * Líneas de caja del request/payload (montos + moneda + cotización).
     *
     * @param  array<string, mixed>  $data
     * @return list<array{monto: float, moneda_id: int, cotizacion: float}>
     */
    public static function lineasCajaDesdeData(array $data): array
    {
        $montos = array_values((array) ($data['montos'] ?? []));
        $monedas = array_values((array) ($data['moneda_ids'] ?? []));
        $cotizaciones = array_values((array) ($data['cotizaciones'] ?? []));
        $out = [];
        foreach ($montos as $i => $monto) {
            $out[] = [
                'monto' => NumeroDecimalLocalSupport::aFloat($monto),
                'moneda_id' => (int) ($monedas[$i] ?? CotizacionVigenteSupport::MONEDA_LOCAL_ID),
                'cotizacion' => NumeroDecimalLocalSupport::aFloat($cotizaciones[$i] ?? 1, 1.0),
            ];
        }

        return $out;
    }

    /**
     * Moneda de la operación: si hay ME con importe, manda esa; si no, la 1ª con importe.
     *
     * @param  list<array{monto?: mixed, montos?: mixed, moneda_id?: mixed, moneda_ids?: mixed, cotizacion?: mixed, cotizaciones?: mixed}>  $lineas
     * @return array{moneda_id: int, cotizacion: float}|null
     */
    public static function monedaOperacionDesdeLineasCaja(array $lineas): ?array
    {
        $candidatas = [];
        foreach ($lineas as $linea) {
            if (! is_array($linea)) {
                continue;
            }
            $monto = abs(NumeroDecimalLocalSupport::aFloat($linea['monto'] ?? $linea['montos'] ?? 0));
            if ($monto < 0.000001) {
                continue;
            }
            $monedaId = (int) ($linea['moneda_id'] ?? $linea['moneda_ids'] ?? CotizacionVigenteSupport::MONEDA_LOCAL_ID);
            if ($monedaId <= 0) {
                $monedaId = CotizacionVigenteSupport::MONEDA_LOCAL_ID;
            }
            $cotizacion = NumeroDecimalLocalSupport::aFloat(
                $linea['cotizacion'] ?? $linea['cotizaciones'] ?? 1,
                1.0
            );
            if ($monedaId > CotizacionVigenteSupport::MONEDA_LOCAL_ID
                && $cotizacion <= CotizacionVigenteSupport::COTIZACION_MINIMA_EXTRANJERA) {
                continue;
            }
            $candidatas[] = [
                'moneda_id' => $monedaId,
                'cotizacion' => $monedaId > CotizacionVigenteSupport::MONEDA_LOCAL_ID ? $cotizacion : 1.0,
                'me' => $monedaId > CotizacionVigenteSupport::MONEDA_LOCAL_ID,
            ];
        }

        if ($candidatas === []) {
            return null;
        }

        foreach ($candidatas as $c) {
            if ($c['me']) {
                return ['moneda_id' => $c['moneda_id'], 'cotizacion' => $c['cotizacion']];
            }
        }

        $primera = $candidatas[0];

        return ['moneda_id' => $primera['moneda_id'], 'cotizacion' => $primera['cotizacion']];
    }

    /**
     * @return array{moneda_id: int, cotizacion: float}|null
     */
    public static function monedaOperacionDesdeCajaMovimiento(int $cajaMovimientoId): ?array
    {
        if ($cajaMovimientoId <= 0) {
            return null;
        }

        $lineas = Caja_Movimiento_Cuentacaja::query()
            ->where('caja_movimiento_id', $cajaMovimientoId)
            ->orderBy('id')
            ->get(['monto', 'moneda_id', 'cotizacion'])
            ->map(static fn ($fila): array => [
                'monto' => (float) ($fila->monto ?? 0),
                'moneda_id' => (int) ($fila->moneda_id ?? CotizacionVigenteSupport::MONEDA_LOCAL_ID),
                'cotizacion' => (float) ($fila->cotizacion ?? 1),
            ])
            ->all();

        return self::monedaOperacionDesdeLineasCaja($lineas);
    }

    /**
     * Fuerza moneda/cotización de cada comprobante IVA a la de la caja.
     *
     * @param  list<array<string, mixed>>  $comprobantes
     * @param  list<array<string, mixed>>  $lineasCaja
     * @return list<array<string, mixed>>
     */
    public static function alinearComprobantesConCaja(array $comprobantes, array $lineasCaja): array
    {
        $op = self::monedaOperacionDesdeLineasCaja($lineasCaja);
        if ($op === null) {
            return $comprobantes;
        }

        foreach ($comprobantes as $i => $comprobante) {
            if (! is_array($comprobante)) {
                continue;
            }
            $comprobantes[$i]['moneda_id'] = $op['moneda_id'];
            $comprobantes[$i]['cotizacion'] = $op['cotizacion'];
        }

        return $comprobantes;
    }

    /**
     * Cotización de operación por moneda extranjera, tomada de las cuentas de caja.
     * Si la caja declara dos tasas distintas para la misma moneda, corta: el asiento
     * y Anita se desbalancean en pesos (caso EGR 10291: 1580 vs 1625).
     *
     * @param  array<string, mixed>  $data
     * @return array<int, float> moneda_id → cotización
     *
     * @throws InvalidArgumentException
     */
    public static function cotizacionesOperacionDesdeCaja(array $data): array
    {
        $porMoneda = [];
        foreach (self::lineasCajaDesdeData($data) as $linea) {
            $monedaId = (int) ($linea['moneda_id'] ?? CotizacionVigenteSupport::MONEDA_LOCAL_ID);
            if ($monedaId <= CotizacionVigenteSupport::MONEDA_LOCAL_ID) {
                continue;
            }
            if (abs((float) ($linea['monto'] ?? 0)) < 0.000001) {
                continue;
            }
            $cotizacion = (float) ($linea['cotizacion'] ?? 0);
            if ($cotizacion <= CotizacionVigenteSupport::COTIZACION_MINIMA_EXTRANJERA) {
                continue;
            }
            if (isset($porMoneda[$monedaId])
                && abs($porMoneda[$monedaId] - $cotizacion) >= 0.02) {
                throw new InvalidArgumentException(
                    'Hay más de una cotización en las cuentas de caja para la misma moneda. '
                    .'En un I/E toda la operación (caja, asiento y cheques) debe usar una sola tasa.'
                );
            }
            $porMoneda[$monedaId] = $cotizacion;
        }

        return $porMoneda;
    }

    /**
     * Una sola cotización por moneda en toda la operación: pisa asiento/cheques con
     * la tasa de la caja. Una línea agregada a mano con la cotización del día
     * (p. ej. 1625) no puede quedar distinta de la de la operación (1580).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException
     */
    public static function alinearCotizacionesConOperacion(array $data): array
    {
        $tasas = self::cotizacionesOperacionDesdeCaja($data);
        if ($tasas === []) {
            return $data;
        }

        foreach (self::GRUPOS as $grupo) {
            $monedas = array_values((array) ($data[$grupo['moneda']] ?? []));
            if ($monedas === []) {
                continue;
            }
            $cotizaciones = array_values((array) ($data[$grupo['cotizacion']] ?? []));
            foreach ($monedas as $i => $moneda) {
                $monedaId = (int) $moneda;
                if (! isset($tasas[$monedaId])) {
                    continue;
                }
                $cotizaciones[$i] = $tasas[$monedaId];
            }
            $data[$grupo['cotizacion']] = $cotizaciones;
        }

        return $data;
    }
}
