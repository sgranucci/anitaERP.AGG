<?php

declare(strict_types=1);

namespace App\Support\Caja;

use App\Models\Caja\Cheque;
use App\Models\Caja\Tipotransaccion_Caja;

/**
 * Canje / reemplazo de cheques vía Ingreso/Egreso (CANJE).
 *
 * Tipo dedicado (operación J) para el escenario de anulación + reemplazo.
 * Signo I (como TRA) para no invertir montos ni forzar proveedor/gasto.
 * En Anita se replica como IEV (p-enviamacro / tctes X1·X2·X3), no como "CAN".
 */
final class IngresoEgresoCanjeChequeSupport
{
    public const ABREV_CANJE = 'CANJE';

    /** Tipo de comprobante Anita (pago/auxpag/tesmov) para el canje. */
    public const TIPO_ANITA = 'IEV';

    public const OPERACION = 'J';

    public const NOMBRE = 'Canje de cheques';

    /**
     * Línea de caja generada al reemplazar un cheque por transferencia.
     * No se edita en la grilla: se rearma al grabar el reemplazo.
     */
    public const PREFIJO_OBS_LINEA_CAJA_TRF = 'Canje TRF ch ';

    public static function esCanje(?Tipotransaccion_Caja $tipo): bool
    {
        if (! $tipo) {
            return false;
        }

        return strtoupper(trim((string) ($tipo->abreviatura ?? ''))) === self::ABREV_CANJE
            || strtoupper(trim((string) ($tipo->operacion ?? ''))) === self::OPERACION;
    }

    public static function esCanjePorId(null|int|string $tipoId): bool
    {
        $id = (int) $tipoId;
        if ($id <= 0) {
            return false;
        }

        $tipo = Tipotransaccion_Caja::query()->find($id);

        return self::esCanje($tipo);
    }

    /**
     * Tipo Anita a usar en pago/auxpag (IEV). Null si no es canje.
     */
    public static function tipoAnita(?Tipotransaccion_Caja $tipo): ?string
    {
        return self::esCanje($tipo) ? self::TIPO_ANITA : null;
    }

    /**
     * Exige al menos un renglón de anulación/reemplazo completo.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws \InvalidArgumentException
     */
    public static function assertTieneReemplazos(array $data): void
    {
        if (! self::esCanjePorId($data['tipotransaccion_caja_id'] ?? null)) {
            return;
        }

        self::assertFilasReemplazo($data);
    }

    /**
     * Valida los renglones de anulación sin consultar el tipo de transacción.
     * Origen T = transferencia: cuenta de banco e importe, sin número de cheque.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws \InvalidArgumentException
     */
    public static function assertFilasReemplazo(array $data): void
    {
        $anulados = array_values((array) ($data['cheque_anulado_ids'] ?? []));
        $numeros = array_values((array) ($data['numerocheque_reemplazo'] ?? []));
        $montos = array_values((array) ($data['montocheque_reemplazo'] ?? []));
        $origenes = array_values((array) ($data['origen_reemplazo'] ?? []));
        $cuentas = array_values((array) ($data['cuentacaja_reemplazo_ids'] ?? []));
        $bancos = array_values((array) ($data['banco_reemplazo_ids'] ?? []));

        $completos = 0;
        $n = max(count($anulados), count($numeros), count($montos), count($origenes));
        for ($i = 0; $i < $n; $i++) {
            if ((int) ($anulados[$i] ?? 0) <= 0) {
                continue;
            }
            $monto = is_numeric($montos[$i] ?? null) ? (float) $montos[$i] : 0.0;
            $origen = strtoupper(trim((string) ($origenes[$i] ?? 'R')));
            if ($origen === 'T') {
                if ($monto <= 0) {
                    throw new \InvalidArgumentException(
                        'Indique el importe de la transferencia que reemplaza el cheque.'
                    );
                }
                if ((int) ($cuentas[$i] ?? 0) <= 0) {
                    throw new \InvalidArgumentException(
                        'Indique la cuenta de banco de la transferencia que reemplaza el cheque.'
                    );
                }
                $completos++;

                continue;
            }
            $nro = trim((string) ($numeros[$i] ?? ''));
            if ($nro === '' || $monto <= 0) {
                throw new \InvalidArgumentException(
                    'Complete número e importe del cheque de reemplazo en cada renglón de anulación.'
                );
            }
            if ($origen === 'E' && (int) ($cuentas[$i] ?? 0) <= 0) {
                throw new \InvalidArgumentException(
                    'Indique la cuenta de tesorería del cheque de reemplazo emitido.'
                );
            }
            if ($origen !== 'E' && (int) ($bancos[$i] ?? 0) <= 0) {
                throw new \InvalidArgumentException(
                    'Indique el banco del cheque de reemplazo recibido.'
                );
            }
            $completos++;
        }

        if ($completos === 0) {
            throw new \InvalidArgumentException(
                'Canje de cheques: cargue al menos un cheque a anular con su reemplazo.'
            );
        }
    }

    /**
     * Frase determinística de detalle a partir de los cheques a canjear.
     *
     * @param  list<array<string, mixed>>  $cheques
     */
    public static function detalleDeterministico(array $cheques): string
    {
        $partes = [];
        foreach ($cheques as $ch) {
            if (! is_array($ch)) {
                continue;
            }
            $nro = trim((string) ($ch['numerocheque'] ?? ''));
            if ($nro === '') {
                continue;
            }
            $banco = trim((string) ($ch['banco'] ?? ''));
            $origen = strtoupper(trim((string) ($ch['origen'] ?? ''))) === 'E' ? 'propio' : 'terceros';
            $monto = self::formatearMonto($ch['monto'] ?? null);
            $aNombre = trim((string) ($ch['anombrede'] ?? ''));
            $medio = strtoupper(trim((string) ($ch['medio'] ?? '')));
            $cuenta = trim((string) ($ch['cuentacaja_nombre'] ?? ''));

            $frag = 'ch. '.$origen.' N° '.$nro;
            if ($banco !== '') {
                $frag .= ' '.$banco;
            }
            if ($monto !== '') {
                $frag .= ' $'.$monto;
            }
            if ($aNombre !== '') {
                $frag .= ' a '.$aNombre;
            }
            if ($medio === 'T' || $medio === 'TRANSFERENCIA') {
                $frag .= ' reemplazado por transferencia';
                if ($cuenta !== '') {
                    $frag .= ' '.$cuenta;
                }
            } else {
                $nroNuevo = trim((string) (
                    $ch['numerocheque_reemplazo']
                    ?? $ch['numerocheque_nuevo']
                    ?? $ch['cheque_vigente']
                    ?? ''
                ));
                if ($nroNuevo !== '' && $nroNuevo !== $nro) {
                    $frag .= ' reemplazado por Ch N° '.$nroNuevo;
                }
            }
            $partes[] = $frag;
        }

        if ($partes === []) {
            return 'Canje / reemplazo de cheques';
        }

        $texto = 'Canje: '.implode('; ', $partes);
        if (mb_strlen($texto) > 255) {
            $texto = mb_substr($texto, 0, 252).'…';
        }

        return $texto;
    }

    public static function observacionLineaCajaTransferencia(string $numerocheque): string
    {
        $texto = self::PREFIJO_OBS_LINEA_CAJA_TRF.trim($numerocheque);

        return mb_substr($texto, 0, 255);
    }

    /**
     * Leyenda de cada pata contable del canje.
     * El número anulado va como "ch. propio/terceros N°" para que la conciliación arme el legajo.
     */
    public static function observacionAsientoPata(
        string $origenAnulado,
        string $nroAnulado,
        bool $esAnulacion,
        string $origenReemplazo,
        string $nroReemplazo = '',
    ): string {
        $clase = strtoupper(trim($origenAnulado)) === 'R' ? 'terceros' : 'propio';
        $nro = self::soloNumeroCheque($nroAnulado);
        $base = 'ch. '.$clase.($nro !== '' ? ' N° '.$nro : '');

        if ($esAnulacion) {
            return self::recortarObservacion('Canje: anula '.$base);
        }

        if (strtoupper(trim($origenReemplazo)) === 'T') {
            return self::recortarObservacion('Canje: transferencia reemplazo de '.$base);
        }

        $nroNuevo = self::soloNumeroCheque($nroReemplazo);
        if ($nroNuevo !== '' && $nroNuevo !== $nro) {
            return self::recortarObservacion('Canje: '.$base.' reemplazado por Ch N° '.$nroNuevo);
        }

        return self::recortarObservacion('Canje: reemplazo de '.$base);
    }

    /**
     * Completa número y origen del cheque anulado cuando el preview solo trae el id.
     *
     * @return array{nro_anulado: string, origen_anulado: string, nro_reemplazo: string, origen_reemplazo: string}
     */
    public static function datosPataAsiento(object $par): array
    {
        $nroAnulado = self::soloNumeroCheque((string) ($par->numerocheque_anulado ?? ''));
        $origenAnulado = strtoupper(trim((string) ($par->origen_anulado ?? '')));
        $id = (int) ($par->cheque_anulado_id ?? 0);
        if (($nroAnulado === '' || ! in_array($origenAnulado, ['E', 'R'], true)) && $id > 0) {
            $cheque = Cheque::query()->find($id);
            if ($cheque !== null) {
                if ($nroAnulado === '') {
                    $nroAnulado = self::soloNumeroCheque((string) ($cheque->numerocheque ?? ''));
                }
                if (! in_array($origenAnulado, ['E', 'R'], true)) {
                    $origenAnulado = strtoupper(trim((string) ($cheque->origen ?? '')));
                }
            }
        }
        if (! in_array($origenAnulado, ['E', 'R'], true)) {
            $origenAnulado = 'E';
        }

        return [
            'nro_anulado' => $nroAnulado,
            'origen_anulado' => $origenAnulado,
            'nro_reemplazo' => self::soloNumeroCheque((string) ($par->numerocheque_reemplazo ?? '')),
            'origen_reemplazo' => strtoupper(trim((string) ($par->origen_reemplazo ?? ''))),
        ];
    }

    private static function soloNumeroCheque(string $valor): string
    {
        $digitos = preg_replace('/\D+/', '', $valor) ?? '';

        return ltrim($digitos, '0');
    }

    private static function recortarObservacion(string $texto): string
    {
        $texto = trim($texto);
        if (mb_strlen($texto) > 255) {
            return mb_substr($texto, 0, 252).'…';
        }

        return $texto;
    }

    public static function esObservacionLineaCajaTransferencia(mixed $observacion): bool
    {
        return str_starts_with(trim((string) $observacion), self::PREFIJO_OBS_LINEA_CAJA_TRF);
    }

    /**
     * Cheque propio anulado: la transferencia sale de la cuenta (negativo).
     * Cheque de terceros: la transferencia entra (positivo).
     */
    public static function montoFirmadoLineaCajaTransferencia(string $origenAnulado, float $monto): float
    {
        $signo = strtoupper(trim($origenAnulado)) === 'R' ? 1.0 : -1.0;

        return round(abs($monto) * $signo, 2);
    }

    /**
     * La línea de caja ya es la salida/entrada de esa transferencia.
     * Cada transferencia se consume una sola vez.
     *
     * @param  iterable<mixed>  $transferencias
     * @param  array<int|string, true>  $consumidas
     */
    public static function lineaCajaRepresentaTransferencia(object $linea, iterable $transferencias, array &$consumidas): bool
    {
        $cuenta = (int) ($linea->cuentacaja_id ?? 0);
        $monto = round((float) ($linea->monto ?? 0), 2);
        if ($cuenta <= 0 || abs($monto) < 0.01) {
            return false;
        }

        foreach ($transferencias as $i => $tr) {
            if (! is_object($tr) || isset($consumidas[$i])) {
                continue;
            }
            if ((int) ($tr->cuentacaja_id ?? 0) !== $cuenta) {
                continue;
            }
            $anulado = $tr->chequeAnulado ?? $tr->cheque_anulado ?? null;
            $origen = is_object($anulado) ? (string) ($anulado->origen ?? 'E') : 'E';
            $firmado = self::montoFirmadoLineaCajaTransferencia($origen, (float) ($tr->monto ?? 0));
            if (abs($monto - $firmado) < 0.02) {
                $consumidas[$i] = true;

                return true;
            }
        }

        return false;
    }

    private static function formatearMonto(mixed $monto): string
    {
        if ($monto === null || $monto === '') {
            return '';
        }
        $n = is_numeric($monto) ? (float) $monto : 0.0;
        if (abs($n) < 0.000001) {
            return '';
        }

        return number_format($n, 2, ',', '.');
    }
}
