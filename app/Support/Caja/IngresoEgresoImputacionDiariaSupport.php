<?php

namespace App\Support\Caja;

use App\Support\Configuracion\CotizacionVigenteSupport;
use App\Support\Configuracion\MonedaAnitaCodigoSupport;
use App\Support\Contable\AsientoBalanceSupport;

/**
 * Control I/E: tesorería ERP (caja + cheques) ↔ tesmov Anita;
 * asiento ERP ↔ ctamov Anita. ING/EGR/TRA también exigen caja ↔ asiento.
 * El cheque propio no tiene tesmov con el nro del I/E: el importe está en tesmov CHP,
 * imputado al comprobante por auxpag.
 * Los importes en moneda extranjera se comparan en pesos con la cotización de cada línea.
 */
final class IngresoEgresoImputacionDiariaSupport
{
    public const TIPOS_IE = ['ING', 'EGR', 'TRA'];

    public const TIPOS_OPP_IE = ['OPP', 'OPA'];

    public const TOLERANCIA = 0.05;

    public static function tipoDesdeAbreviatura(?string $abreviatura): string
    {
        return strtoupper(substr(trim((string) $abreviatura), 0, 3));
    }

    public static function esTipoIePuro(string $tipo): bool
    {
        return in_array($tipo, self::TIPOS_IE, true);
    }

    public static function esTipoOppIe(string $tipo): bool
    {
        return in_array($tipo, self::TIPOS_OPP_IE, true);
    }

    public static function esTipoControl(string $tipo): bool
    {
        return self::esTipoIePuro($tipo) || self::esTipoOppIe($tipo);
    }

    public static function esTransferencia(string $tipo): bool
    {
        return $tipo === IngresoEgresoTransferenciaSupport::ABREV_TRA;
    }

    /**
     * TRA se graba en tesmov como TED/TEH (a-tesmov.c). auxpag.axp_tipo_ap es
     * el tctes de la cuenta (IBI/GPB), no el tipo tesmov.
     * axp_sucursal 0 = TED (debe), 1 = TEH (haber).
     *
     * @return list<string>
     */
    public static function tiposTesmovTraDesdeSucursalAxp(int $sucursalAxp): array
    {
        if ($sucursalAxp === 0) {
            return [IngresoEgresoAnitaTesmovSupport::TIPO_TESMOV_DEBE];
        }
        if ($sucursalAxp === 1) {
            return [IngresoEgresoAnitaTesmovSupport::TIPO_TESMOV_HABER];
        }

        return [
            IngresoEgresoAnitaTesmovSupport::TIPO_TESMOV_DEBE,
            IngresoEgresoAnitaTesmovSupport::TIPO_TESMOV_HABER,
        ];
    }

    /**
     * Elige el tesmov de una pierna TRA.
     * La cuenta numérica (Macro 127 → 00000127) coincide con auxpag.
     * auxpag guarda la imputación (solo dígitos: 625-9 → 00006259, 50563/5 → 00505635)
     * y tesmov conserva el código (000625-9, 050563/5). Si no hay coincidencia
     * exacta, se cruza por esos dígitos.
     * Una cuenta alfanumérica (GMEP) queda en tesmov como 0000GMEP y en auxpag
     * como 00000000, porque la imputación descarta las letras. Si no hay
     * coincidencia y auxpag no tiene dígitos, se toma esa pierna.
     *
     * @param  list<object|array<string, mixed>>  $filas
     * @return list<object|array<string, mixed>>
     */
    public static function elegirFilasTesmovPierna(array $filas, string $cuentaAuxpag): array
    {
        $cuenta = self::normalizarCuentaTesmov($cuentaAuxpag);
        if ($cuenta === '') {
            return $filas;
        }

        $exactas = [];
        foreach ($filas as $fila) {
            if (self::cuentaDeFilaTesmov($fila) === $cuenta) {
                $exactas[] = $fila;
            }
        }
        if ($exactas !== []) {
            return $exactas;
        }

        $imputacion = self::imputacionNumericaCuenta($cuenta);
        if ($imputacion !== '') {
            $porImputacion = [];
            foreach ($filas as $fila) {
                $tes = self::cuentaDeFilaTesmov($fila);
                if ($tes !== '' && self::imputacionNumericaCuenta($tes) === $imputacion) {
                    $porImputacion[] = $fila;
                }
            }

            return $porImputacion;
        }

        $alfanumericas = [];
        foreach ($filas as $fila) {
            $tes = self::cuentaDeFilaTesmov($fila);
            if ($tes !== '' && $tes !== $cuenta && self::cuentaSinImputacionNumerica($tes)) {
                $alfanumericas[] = $fila;
            }
        }

        return $alfanumericas;
    }

    /**
     * Tipo de tesmov del cheque propio según el comprobante Anita.
     * Alta (OPP/OPA/…): CHP. Compensatorio AOP: ACP (auxpag sigue con axp_tipo_ap = CHP).
     */
    public static function tipoTesmovChequePropioParaComprobante(string $tipoComprobante): string
    {
        $tipo = self::tipoDesdeAbreviatura($tipoComprobante);

        return $tipo === 'AOP'
            ? IngresoEgresoAnitaTesmovSupport::TIPO_TESMOV_ANULA_CHEQUE
            : 'CHP';
    }

    /**
     * Tesmov CHP/ACP de los cheques propios imputados al comprobante (auxpag axp_tipo_ap = CHP).
     * Un OPP solo-cheque no graba tesmov con el nro del OPP: el importe queda en tesmov CHP
     * de la cuenta del cheque. En AOP el reverso va en ACP (mismo nro de cheque).
     * Se cruza por número y por la imputación de la cuenta.
     *
     * @param  list<object|array<string, mixed>>  $auxpag
     * @param  list<object|array<string, mixed>>  $tesmovChp
     * @return list<object|array<string, mixed>>
     */
    public static function filasTesmovChpDeComprobante(array $auxpag, array $tesmovChp): array
    {
        $buscados = [];
        foreach ($auxpag as $fila) {
            $row = is_array($fila) ? $fila : get_object_vars($fila);
            $tipoAp = strtoupper(substr(trim((string) ($row['axp_tipo_ap'] ?? '')), 0, 3));
            if ($tipoAp !== 'CHP') {
                continue;
            }
            $nro = (int) ($row['axp_nro'] ?? 0);
            if ($nro <= 0) {
                continue;
            }
            $cuenta = self::imputacionNumericaCuenta(self::normalizarCuentaTesmov((string) ($row['axp_banco'] ?? '')));
            $buscados[$nro.'|'.$cuenta] = true;
        }
        if ($buscados === []) {
            return [];
        }

        $out = [];
        $vistos = [];
        foreach ($tesmovChp as $fila) {
            $row = is_array($fila) ? $fila : get_object_vars($fila);
            $nro = (int) ($row['tesv_nro'] ?? 0);
            if ($nro <= 0) {
                continue;
            }
            $cuenta = self::imputacionNumericaCuenta(self::cuentaDeFilaTesmov($fila));
            $key = $nro.'|'.$cuenta;
            if (! isset($buscados[$key]) || isset($vistos[$key])) {
                continue;
            }
            $vistos[$key] = true;
            $out[] = $fila;
        }

        return $out;
    }

    public static function normalizarCuentaTesmov(string $cuenta): string
    {
        $cuenta = strtoupper(trim($cuenta));
        if ($cuenta === '') {
            return '';
        }

        return str_pad($cuenta, 8, '0', STR_PAD_LEFT);
    }

    private static function cuentaSinImputacionNumerica(string $cuenta): bool
    {
        return self::imputacionNumericaCuenta($cuenta) === '';
    }

    /**
     * Misma clave que auxpag.axp_banco: solo dígitos, sin ceros a la izquierda, en 8.
     * Vacío si el código no tiene dígitos (GMEP → auxpag 00000000).
     */
    private static function imputacionNumericaCuenta(string $cuenta): string
    {
        $digits = preg_replace('/\D+/', '', $cuenta) ?? '';
        $digits = ltrim($digits, '0');
        if ($digits === '') {
            return '';
        }

        return str_pad($digits, 8, '0', STR_PAD_LEFT);
    }

    private static function cuentaDeFilaTesmov(object|array $fila): string
    {
        $raw = is_array($fila)
            ? (string) ($fila['tesv_cuenta'] ?? '')
            : (string) ($fila->tesv_cuenta ?? '');

        return self::normalizarCuentaTesmov($raw);
    }

    /**
     * Una cotización en 1 sobre moneda extranjera compara dólares contra pesos y el control
     * marca un desvío del orden de la cotización. Se resuelve con la del resto del documento
     * y, si no hay, con la vigente de la fecha.
     */
    public static function aPesos(
        float $importe,
        int $monedaId,
        mixed $cotizacion,
        mixed $fecha = null,
        mixed $cotizacionDocumento = null,
    ): float {
        $coeficiente = CotizacionVigenteSupport::ventaEfectiva(
            $cotizacion,
            (int) $monedaId,
            self::fechaYmd($fecha),
            $cotizacionDocumento,
        );

        return round((float) $importe * $coeficiente, 2);
    }

    private static function fechaYmd(mixed $fecha): ?string
    {
        if ($fecha instanceof \DateTimeInterface) {
            return $fecha->format('Y-m-d');
        }

        $fecha = trim((string) $fecha);

        return $fecha !== '' ? $fecha : null;
    }

    /**
     * Asiento ERP en pesos. El monto de la línea está en su moneda; la cotización
     * solo se aplica si la moneda no es pesos (igual que la caja).
     *
     * @param  iterable<mixed>  $movimientos
     * @return array{total_debe: float, total_haber: float, diferencia: float, lineas_con_importe: int, balanceado: bool}
     */
    public static function balanceAsientoEnPesos(iterable $movimientos, mixed $fecha = null): array
    {
        $lineas = [];
        foreach ($movimientos as $mov) {
            $monto = is_array($mov)
                ? (float) ($mov['monto'] ?? 0)
                : (float) ($mov->monto ?? 0);
            if (abs($monto) < 0.0001) {
                continue;
            }
            $monedaId = is_array($mov)
                ? (int) ($mov['moneda_id'] ?? 1)
                : (int) ($mov->moneda_id ?: 1);
            $lineas[] = [
                'monto' => $monto,
                'moneda_id' => $monedaId > 0 ? $monedaId : 1,
                'cotizacion' => is_array($mov) ? ($mov['cotizacion'] ?? 1) : ($mov->cotizacion ?? 1),
            ];
        }

        // Misma tasa por moneda para todo el asiento (como el auditor AP con cotización
        // de operación): una línea suelta con otra cotización (p. ej. 1625 vs 1580) no
        // debe inventar desbalance en pesos si los importes en ME cierran.
        $cotizacionesAsiento = CotizacionVigenteSupport::cotizacionesDeclaradas($lineas);

        $debes = [];
        $haberes = [];
        foreach ($lineas as $linea) {
            $tasa = $cotizacionesAsiento[$linea['moneda_id']] ?? $linea['cotizacion'];
            $pesos = self::aPesos(
                $linea['monto'],
                $linea['moneda_id'],
                $tasa,
                $fecha,
            );
            $debes[] = $pesos > 0 ? $pesos : 0.0;
            $haberes[] = $pesos < 0 ? abs($pesos) : 0.0;
        }

        return AsientoBalanceSupport::totalesDesdeDebeHaber($debes, $haberes);
    }

    /**
     * Retenciones de un OPP/OPA en pesos, en valor absoluto. Una retención de pago graba
     * importe positivo y su devolución (DEV RET) negativo: en tesmov ambas quedan como
     * líneas de retención (RGP/RIP/RSP/RTP) imputadas al mismo comprobante.
     *
     * @param  iterable<object>  $retenciones  Pagoproveedor_Retencion
     */
    public static function retencionesPagoEnPesos(iterable $retenciones, mixed $fecha = null): float
    {
        $total = 0.0;
        foreach ($retenciones as $ret) {
            $importe = abs((float) ($ret->importe ?? 0));
            if ($importe < 0.0001) {
                continue;
            }
            $total += self::aPesos(
                $importe,
                (int) ($ret->moneda_id ?: 1),
                $ret->cotizacion ?? 1,
                $fecha,
            );
        }

        return round($total, 2);
    }

    /**
     * Ferli no guarda tesv_cod_mon: el importe queda en la moneda de la línea y, si la
     * cotización no se aplicó, el control compara dólares contra la caja en pesos.
     * Solo se reescala cuando el producto cierra con la tesorería; una cotización
     * decorativa sobre un importe que ya está en pesos no entra.
     *
     * @param  array<int, float>  $cotizacionesPorMoneda
     */
    public static function reconciliarTesmovEnPesos(
        float $tesmovArs,
        float $tesoreriaArs,
        array $cotizacionesPorMoneda,
        float $tolerancia = self::TOLERANCIA,
    ): float {
        $tesmovArs = round($tesmovArs, 2);
        $tesoreriaArs = round($tesoreriaArs, 2);
        if (abs($tesmovArs - $tesoreriaArs) < $tolerancia) {
            return $tesmovArs;
        }

        foreach ($cotizacionesPorMoneda as $monedaId => $cotizacion) {
            if ((int) $monedaId <= 1) {
                continue;
            }
            $cotizacion = (float) $cotizacion;
            if ($cotizacion <= CotizacionVigenteSupport::COTIZACION_MINIMA_EXTRANJERA) {
                continue;
            }
            $enPesos = round($tesmovArs * $cotizacion, 2);
            if (abs($enPesos - $tesoreriaArs) < $tolerancia) {
                return $enPesos;
            }
        }

        return $tesmovArs;
    }

    /**
     * Clave de imputación (solo dígitos, 8) para cruzar tesmov con la cuenta de caja.
     * 000625-9 y 625-9 comparten 00006259.
     */
    public static function claveImputacionCuenta(string $cuenta): string
    {
        return self::imputacionNumericaCuenta(self::normalizarCuentaTesmov($cuenta));
    }

    /**
     * Moneda de la cuenta de la pierna. Primero el código tal cual; si no, la imputación
     * numérica (códigos con barra o guion).
     *
     * @param  array<string, int|string>  $exactas
     * @param  array<string, int|string>  $porImputacion
     */
    public static function monedaCuentaEnMapas(string $cuenta, array $exactas, array $porImputacion): ?int
    {
        $norm = self::normalizarCuentaTesmov($cuenta);
        if ($norm === '') {
            return null;
        }
        if (isset($exactas[$norm]) && (int) $exactas[$norm] > 0) {
            return (int) $exactas[$norm];
        }
        $imp = self::imputacionNumericaCuenta($norm);
        if ($imp !== '' && isset($porImputacion[$imp]) && (int) $porImputacion[$imp] > 0) {
            return (int) $porImputacion[$imp];
        }

        return null;
    }

    /**
     * tesmov se graba en la moneda de la cuenta de caja (no se mezclan monedas).
     * AGG trae tesv_cod_mon. Ferli no: la moneda sale de tesmae o de cuentacaja.
     * Una cotización alta sobre una cuenta en pesos no convierte el importe.
     *
     * @param  object|array<string, mixed>  $fila
     */
    public static function tesmovImporteEnPesos(object|array $fila, int|string|null $monedaCuenta = null): float
    {
        $row = is_array($fila) ? $fila : get_object_vars($fila);
        $codMon = $row['tesv_cod_mon'] ?? null;
        if ($codMon !== null && $codMon !== '') {
            $moneda = (int) MonedaAnitaCodigoSupport::normalizar($codMon);
        } elseif ($monedaCuenta !== null && $monedaCuenta !== '' && (int) $monedaCuenta > 0) {
            $moneda = (int) MonedaAnitaCodigoSupport::normalizar($monedaCuenta);
        } else {
            $moneda = 1;
        }

        return abs(self::aPesos(
            (float) ($row['tesv_importe'] ?? 0),
            $moneda > 0 ? $moneda : 1,
            $row['tesv_cotizacion'] ?? 1,
            $row['tesv_fecha'] ?? null,
        ));
    }

    /**
     * ctamov guarda ctav_importe en la moneda de la línea (ctav_cod_mon).
     *
     * @param  iterable<mixed>  $filas
     * @return array{total_debe: float, total_haber: float, diferencia: float, lineas_con_importe: int, balanceado: bool}
     */
    public static function totalesCtamovEnPesos(iterable $filas): array
    {
        $norm = [];
        foreach ($filas as $fila) {
            $row = is_array($fila) ? $fila : get_object_vars($fila);
            $importe = abs((float) ($row['ctav_importe'] ?? 0));
            if ($importe < 0.0001) {
                continue;
            }
            $moneda = (int) MonedaAnitaCodigoSupport::normalizar($row['ctav_cod_mon'] ?? 1);
            $moneda = $moneda > 0 ? $moneda : 1;
            $norm[] = [
                'importe' => $importe,
                'moneda_id' => $moneda,
                'cotizacion' => $row['ctav_cotizacion'] ?? 1,
                'fecha' => $row['ctav_fecha'] ?? null,
                'd_h' => strtoupper(trim((string) ($row['ctav_d_h'] ?? 'D'))),
            ];
        }

        // Misma tasa por moneda que en el asiento ERP (línea suelta con otra cotización
        // no inventa desvío frente a caja / ctamov).
        $cotizaciones = CotizacionVigenteSupport::cotizacionesDeclaradas($norm);

        $debes = [];
        $haberes = [];
        foreach ($norm as $linea) {
            $tasa = $cotizaciones[$linea['moneda_id']] ?? $linea['cotizacion'];
            $pesos = self::aPesos(
                $linea['importe'],
                $linea['moneda_id'],
                $tasa,
                $linea['fecha'],
            );
            if ($linea['d_h'] === 'H') {
                $debes[] = 0.0;
                $haberes[] = $pesos;
            } else {
                $debes[] = $pesos;
                $haberes[] = 0.0;
            }
        }

        return AsientoBalanceSupport::totalesDesdeDebeHaber($debes, $haberes);
    }

    /**
     * @return array{
     *     ok: bool,
     *     alertas: list<string>,
     *     diff_caja_asiento: float,
     *     diff_caja_tesmov: float,
     *     diff_asiento_ctamov: float
     * }
     */
    public static function evaluar(
        float $cajaArs,
        float $chequesArs,
        float $asientoArs,
        float $tesoreriaVsAsiento,
        float $tesmovArs,
        float $ctamovDebe,
        float $ctamovHaber,
        float $asientoDebe,
        float $asientoHaber,
        bool $tieneAsiento,
        bool $asientoBalanceado,
        bool $tieneTesmov,
        bool $tieneCtamov,
        bool $tienePagoAnita,
        string $tipo,
        int $chequesEmitidos,
        int $chequesSinCpromae,
        int $chequesSinTesmov,
        float $tolerancia = self::TOLERANCIA,
        float $retencionesArs = 0.0,
    ): array {
        $alertas = [];
        $tesoreriaArs = round($cajaArs + $chequesArs, 2);
        $tesoreriaTesmovArs = round($tesoreriaArs + $retencionesArs, 2);
        $tesoreriaVsAsiento = round($tesoreriaVsAsiento, 2);

        if (! $tieneAsiento) {
            $alertas[] = 'Sin asiento';
        } elseif (! $asientoBalanceado) {
            $alertas[] = 'Asiento desbalanceado';
        }

        if (self::esTipoIePuro($tipo) && $tieneAsiento
            && abs($tesoreriaVsAsiento - $asientoArs) >= $tolerancia) {
            $alertas[] = 'Caja ≠ asiento';
        }

        if (! $tieneTesmov) {
            $alertas[] = 'Sin tesmov Anita';
        } elseif (abs($tesmovArs - $tesoreriaTesmovArs) >= $tolerancia) {
            $alertas[] = 'Caja ≠ tesmov';
        }

        if ($chequesEmitidos > 0 && $chequesSinCpromae > 0) {
            $alertas[] = 'Cheque sin cpromae';
        }
        if ($chequesEmitidos > 0 && $chequesSinTesmov > 0) {
            $alertas[] = 'Cheque sin tesmov CHP';
        }

        if (! $tienePagoAnita) {
            $alertas[] = 'Sin pago Anita';
        }

        if (! $tieneCtamov) {
            $alertas[] = 'Sin ctamov Anita';
        } elseif ($tieneAsiento) {
            if (abs($ctamovDebe - $asientoDebe) >= $tolerancia
                || abs($ctamovHaber - $asientoHaber) >= $tolerancia) {
                $alertas[] = 'Asiento ≠ ctamov';
            }
        }

        return [
            'ok' => $alertas === [],
            'alertas' => $alertas,
            'diff_caja_asiento' => round($asientoArs - $tesoreriaVsAsiento, 2),
            'diff_caja_tesmov' => round($tesmovArs - $tesoreriaTesmovArs, 2),
            'diff_asiento_ctamov' => round(($ctamovDebe + $ctamovHaber) - ($asientoDebe + $asientoHaber), 2),
        ];
    }
}
