<?php

namespace App\Support\Caja;

use App\Repositories\Caja\CuentacajaRepositoryInterface;
use App\Repositories\Contable\CuentacontableRepositoryInterface;
use App\Support\Contable\AsientoMovimientoChequeVinculoSupport;

/**
 * Arma líneas contables de cheques para ingreso/egreso (preview AJAX y grabación).
 */
final class IngresoEgresoChequeAsientoSupport
{
    /**
     * @param  array<int, object>  $datosEmitidos
     * @param  array<int, object>  $datosRecibidos
     * @param  array<int, object>  $datosReemplazos
     */
    public static function agregarLineasCheques(
        array &$asiento,
        array $datosEmitidos,
        array $datosRecibidos,
        array $datosReemplazos,
        int $signo,
        int $empresaId,
        string $fechaOperacion,
        CuentacajaRepositoryInterface $cuentacajaRepository,
        CuentacontableRepositoryInterface $cuentacontableRepository
    ): void {
        foreach ($datosEmitidos as $cheque) {
            $monto = (float) ($cheque->montos ?? 0);
            if ($monto <= 0) {
                continue;
            }

            $cuentacajaId = (int) ($cheque->cuentacaja_ids ?? 0);
            $fechaPago = (string) ($cheque->fechapagos ?? $fechaOperacion);
            $cuentacontableId = ChequePropioImputacionSupport::resolverCuentacontableIdEmitido(
                $empresaId,
                $cuentacajaId,
                $fechaOperacion,
                $fechaPago,
                $cuentacajaRepository,
                $cuentacontableRepository
            );

            if ($cuentacontableId === null) {
                continue;
            }

            $nroCh = trim((string) ($cheque->numerocheques ?? $cheque->numerocheque ?? ''));
            $chequeId = (int) ($cheque->ids ?? $cheque->id ?? $cheque->cheque_ids ?? 0);
            $obs = AsientoMovimientoChequeVinculoSupport::asegurarChEnObservacion(
                trim((string) ($cheque->anombrede ?? $cheque->detalle ?? '')),
                $nroCh
            );

            // Emisión = salida de tesorería (banco / diferidos). Igual que OP proveedor: siempre Haber.
            // El signo I/E invertía la OP (egreso) y dejaba el banco en el Debe.
            $d_h = self::dhEmitido();
            self::agregaCuenta(
                $asiento,
                $cuentacontableId,
                (int) ($cheque->moneda_ids ?? 1),
                (float) ($cheque->cotizaciones ?? 1),
                $d_h,
                $monto,
                $cuentacontableRepository,
                $obs,
                $chequeId > 0 ? $chequeId : null,
            );
        }

        $valoresId = ChequePropioImputacionSupport::resolverCuentacontableIdValoresADepositar(
            $empresaId,
            $cuentacontableRepository
        );

        foreach ($datosRecibidos as $cheque) {
            $monto = (float) ($cheque->montos ?? 0);
            if ($monto <= 0 || $valoresId === null) {
                continue;
            }

            $d_h = self::dhRecibido($signo);
            self::agregaCuenta(
                $asiento,
                $valoresId,
                (int) ($cheque->moneda_ids ?? 1),
                (float) ($cheque->cotizaciones ?? 1),
                $d_h,
                $monto,
                $cuentacontableRepository
            );
        }

        foreach ($datosReemplazos as $par) {
            $montoAnulado = (float) ($par->monto_anulado ?? 0);
            $montoReemplazo = (float) ($par->monto_reemplazo ?? 0);
            if ($montoAnulado <= 0 && $montoReemplazo <= 0) {
                continue;
            }

            $origenAnulado = strtoupper((string) ($par->origen_anulado ?? 'R'));
            $origenReemplazo = strtoupper((string) ($par->origen_reemplazo ?? 'E'));

            if ($montoAnulado > 0) {
                self::imputarReemplazoLinea(
                    $asiento,
                    $origenAnulado,
                    $par,
                    $montoAnulado,
                    $signo,
                    $empresaId,
                    $fechaOperacion,
                    true,
                    $cuentacajaRepository,
                    $cuentacontableRepository
                );
            }

            if ($montoReemplazo > 0) {
                self::imputarReemplazoLinea(
                    $asiento,
                    $origenReemplazo,
                    $par,
                    $montoReemplazo,
                    $signo,
                    $empresaId,
                    $fechaOperacion,
                    false,
                    $cuentacajaRepository,
                    $cuentacontableRepository
                );
            }
        }
    }

    private static function imputarReemplazoLinea(
        array &$asiento,
        string $origen,
        object $par,
        float $monto,
        int $signo,
        int $empresaId,
        string $fechaOperacion,
        bool $esAnulacion,
        CuentacajaRepositoryInterface $cuentacajaRepository,
        CuentacontableRepositoryInterface $cuentacontableRepository
    ): void {
        $origenReemplazo = strtoupper((string) ($par->origen_reemplazo ?? ''));
        if ($origen === 'T') {
            $cuentacajaId = (int) ($par->cuentacaja_reemplazo_ids ?? $par->cuentacaja_ids ?? 0);
            $cuentacaja = $cuentacajaId > 0 ? $cuentacajaRepository->find($cuentacajaId) : null;
            $cuentacontableId = $cuentacaja ? ((int) ($cuentacaja->cuentacontable_id ?? 0) ?: null) : null;
        } elseif ($origen === 'E') {
            $cuentacajaId = (int) ($par->cuentacaja_reemplazo_ids ?? $par->cuentacaja_ids ?? 0);
            $fechaPago = (string) ($par->fechapago_reemplazo ?? $par->fechapagos ?? $fechaOperacion);
            if ($esAnulacion && $origenReemplazo === 'T') {
                $cuentaAnulada = (int) ($par->cuentacaja_anulado_ids ?? 0);
                if ($cuentaAnulada > 0) {
                    $cuentacajaId = $cuentaAnulada;
                }
                $fechaAnulada = trim((string) ($par->fechapago_anulado ?? ''));
                if ($fechaAnulada !== '') {
                    $fechaPago = $fechaAnulada;
                }
            }
            $cuentacontableId = ChequePropioImputacionSupport::resolverCuentacontableIdEmitido(
                $empresaId,
                $cuentacajaId,
                $fechaOperacion,
                $fechaPago,
                $cuentacajaRepository,
                $cuentacontableRepository
            );
        } else {
            $cuentacontableId = ChequePropioImputacionSupport::resolverCuentacontableIdValoresADepositar(
                $empresaId,
                $cuentacontableRepository
            );
        }

        if ($cuentacontableId === null) {
            return;
        }

        $monedaId = (int) ($par->moneda_ids ?? $par->moneda_reemplazo_ids ?? 1);
        $cotizacion = (float) ($par->cotizaciones ?? $par->cotizacion_reemplazo ?? 1);

        if ($origen === 'T') {
            $d_h = self::dhTransferenciaReemplazo((string) ($par->origen_anulado ?? 'E'));
        } elseif ($origen === 'E') {
            $d_h = self::dhEmitido($esAnulacion);
        } else {
            $d_h = self::dhRecibido($signo, $esAnulacion);
        }

        $datos = IngresoEgresoCanjeChequeSupport::datosPataAsiento($par);
        $observacion = IngresoEgresoCanjeChequeSupport::observacionAsientoPata(
            $datos['origen_anulado'],
            $datos['nro_anulado'],
            $esAnulacion,
            $datos['origen_reemplazo'],
            $datos['nro_reemplazo'],
        );

        self::agregaCuenta(
            $asiento,
            $cuentacontableId,
            $monedaId,
            $cotizacion,
            $d_h,
            $monto,
            $cuentacontableRepository,
            $observacion,
        );
    }

    /**
     * Transferencia que reemplaza un cheque: sale de la cuenta si el anulado
     * era propio (Haber) y entra si era de terceros (Debe).
     */
    public static function dhTransferenciaReemplazo(string $origenAnulado): string
    {
        return strtoupper(trim($origenAnulado)) === 'R' ? 'D' : 'H';
    }

    /** Cheque propio emitido: sale plata del banco. Anulación revierte. */
    public static function dhEmitido(bool $esAnulacion = false): string
    {
        return $esAnulacion ? 'D' : 'H';
    }

    /** Cheque de terceros: ingreso a cartera (Debe) o entrega/egreso (Haber). */
    public static function dhRecibido(int $signo, bool $esAnulacion = false): string
    {
        $dh = $signo > 0 ? 'D' : 'H';
        if ($esAnulacion) {
            return $dh === 'D' ? 'H' : 'D';
        }

        return $dh;
    }

    private static function agregaCuenta(
        array &$asiento,
        int $cuentacontableId,
        int $monedaId,
        float $cotizacion,
        string $d_h,
        float $monto,
        CuentacontableRepositoryInterface $cuentacontableRepository,
        string $observacion = '',
        ?int $chequeId = null,
    ): void {
        $debe = $d_h === 'D' ? $monto : '';
        $haber = $d_h === 'H' ? $monto : '';
        $chequeId = $chequeId !== null && $chequeId > 0 ? $chequeId : null;
        $tieneIdentidadCheque = $chequeId !== null || AsientoMovimientoChequeVinculoSupport::extraerNroDeObservacion($observacion) !== null;

        // Solo acumula en la misma pierna (D o H). Canje banco→banco: anulación
        // (Debe) + reemplazo (Haber) en la misma cuenta deben ser 2 líneas; si se
        // mezclan en una, Anita rechaza ("al menos dos movimientos") y el ERP
        // pierde el Debe al persistir (haber pisa el monto).
        // Emitidos con Ch:/cheque_id no se mezclan entre sí.
        $indice = null;
        if (! $tieneIdentidadCheque) {
            for ($i = 0; $i < count($asiento); $i++) {
                $mismaCuenta = (int) $asiento[$i]['cuentacontable_id'] === $cuentacontableId
                    && (int) $asiento[$i]['moneda_id'] === $monedaId
                    && (float) $asiento[$i]['cotizacion'] === (float) $cotizacion;
                if (! $mismaCuenta) {
                    continue;
                }
                $lineaChequeId = (int) ($asiento[$i]['cheque_id'] ?? 0);
                $lineaObs = (string) ($asiento[$i]['observacion'] ?? '');
                if ($lineaChequeId > 0 || AsientoMovimientoChequeVinculoSupport::extraerNroDeObservacion($lineaObs) !== null) {
                    continue;
                }

                $existeDebe = (float) ($asiento[$i]['debe'] ?: 0) > 0;
                $existeHaber = (float) ($asiento[$i]['haber'] ?: 0) > 0;
                $mismaPierna = ($d_h === 'D' && $existeDebe && ! $existeHaber)
                    || ($d_h === 'H' && $existeHaber && ! $existeDebe);
                if ($mismaPierna) {
                    $indice = $i;
                    break;
                }
            }
        }

        if ($indice === null) {
            $cuentacontable = $cuentacontableRepository->find($cuentacontableId);
            if ($cuentacontable === null) {
                return;
            }

            $asiento[] = [
                'cuentacontable_id' => $cuentacontableId,
                'codigo' => $cuentacontable->codigo,
                'nombre' => $cuentacontable->nombre,
                'moneda_id' => $monedaId,
                'cotizacion' => $cotizacion,
                'centrocosto_id' => 0,
                'debe' => $debe,
                'haber' => $haber,
                'd_h' => $d_h,
                'observacion' => $observacion,
                'cheque_id' => $chequeId,
                'carga_cuentacontable_manual' => 'N',
            ];

            return;
        }

        if ($debe !== '') {
            $asiento[$indice]['debe'] = (float) ($asiento[$indice]['debe'] ?: 0) + $debe;
        }
        if ($haber !== '') {
            $asiento[$indice]['haber'] = (float) ($asiento[$indice]['haber'] ?: 0) + $haber;
        }
    }
}
