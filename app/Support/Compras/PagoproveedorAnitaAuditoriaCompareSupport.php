<?php

namespace App\Support\Compras;

use App\Support\Caja\ChequePropioCpromaeAnitaMapper;
use App\Support\Contable\AsientoBalanceSupport;

/**
 * Comparaciones puras ERP ↔ Anita para la auditoría de OP (sin I/O).
 */
final class PagoproveedorAnitaAuditoriaCompareSupport
{
    public const TOLERANCIA_IMPORTE = 0.05;

    /**
     * OP generada en anitaERP: el circuito de pago crea el asiento y lo deja sin
     * anita_origen. Un asiento copiado de Anita (subdiario, subhist, ctamov) no
     * cuenta, aunque el backfill haya llenado asiento_id.
     */
    public static function esGeneradaEnErp(int|string|null $asientoId, ?string $anitaOrigen = null): bool
    {
        return (int) $asientoId > 0 && trim((string) $anitaOrigen) === '';
    }

    public static function normalizarChar1(string $valor): string
    {
        $v = strtoupper(trim($valor));

        return $v === '' ? ' ' : $v;
    }

    public static function importesCercanos(float|int|string $a, float|int|string $b, float $tol = self::TOLERANCIA_IMPORTE): bool
    {
        return abs((float) $a - (float) $b) <= $tol;
    }

    public static function fechaYmd(string $fecha): string
    {
        return ChequePropioCpromaeAnitaMapper::ymd($fecha);
    }

    /**
     * @param  iterable<mixed>  $movimientos
     * @return array{total_debe: float, total_haber: float, diferencia: float, lineas_con_importe: int, balanceado: bool}
     */
    public static function balanceDesdeAsientoMovimientos(iterable $movimientos): array
    {
        $debes = [];
        $haberes = [];
        foreach ($movimientos as $mov) {
            $monto = is_array($mov)
                ? (float) ($mov['monto'] ?? 0)
                : (float) ($mov->monto ?? 0);
            if (abs($monto) < 0.0001) {
                continue;
            }
            $debes[] = $monto > 0 ? $monto : 0;
            $haberes[] = $monto < 0 ? abs($monto) : 0;
        }

        return AsientoBalanceSupport::totalesDesdeDebeHaber($debes, $haberes);
    }

    /**
     * @param  iterable<mixed>  $filas  filas ctamov (ctav_d_h / ctav_importe)
     * @return array{total_debe: float, total_haber: float, diferencia: float, lineas_con_importe: int, balanceado: bool}
     */
    public static function totalesDesdeCtamov(iterable $filas): array
    {
        $debes = [];
        $haberes = [];
        foreach ($filas as $fila) {
            $row = is_array($fila) ? $fila : get_object_vars($fila);
            $importe = abs((float) ($row['ctav_importe'] ?? 0));
            if ($importe < 0.0001) {
                continue;
            }
            $dh = strtoupper(trim((string) ($row['ctav_d_h'] ?? 'D')));
            if ($dh === 'H') {
                $debes[] = 0;
                $haberes[] = $importe;
            } else {
                $debes[] = $importe;
                $haberes[] = 0;
            }
        }

        return AsientoBalanceSupport::totalesDesdeDebeHaber($debes, $haberes);
    }

    /**
     * @param  array{total_debe: float, total_haber: float, lineas_con_importe: int, balanceado?: bool}  $erp
     * @param  array{total_debe: float, total_haber: float, lineas_con_importe: int, balanceado?: bool}  $ctamov
     * @return list<string>
     */
    public static function discrepanciasCtamovVsErp(array $erp, array $ctamov): array
    {
        $problemas = [];
        $lineasErp = (int) ($erp['lineas_con_importe'] ?? 0);
        $lineasAnita = (int) ($ctamov['lineas_con_importe'] ?? 0);
        if ($lineasAnita <= 0) {
            return ['Falta ctamov'];
        }
        if ($lineasErp > 0 && $lineasErp !== $lineasAnita) {
            $problemas[] = 'ctamov líneas '.$lineasAnita.' ≠ asiento ERP '.$lineasErp;
        }
        if (! self::importesCercanos($erp['total_debe'] ?? 0, $ctamov['total_debe'] ?? 0)) {
            $problemas[] = 'ctamov Debe '.($ctamov['total_debe'] ?? 0).' ≠ asiento ERP '.($erp['total_debe'] ?? 0);
        }
        if (! self::importesCercanos($erp['total_haber'] ?? 0, $ctamov['total_haber'] ?? 0)) {
            $problemas[] = 'ctamov Haber '.($ctamov['total_haber'] ?? 0).' ≠ asiento ERP '.($erp['total_haber'] ?? 0);
        }
        if (! ($ctamov['balanceado'] ?? true)) {
            $problemas[] = 'ctamov desbalanceado Debe '.($ctamov['total_debe'] ?? 0)
                .' vs Haber '.($ctamov['total_haber'] ?? 0);
        }

        return $problemas;
    }

    /**
     * True si alguna línea de ctamov corresponde al comprobante (tipo + nro).
     * Filas de otro documento bajo el mismo numeroasiento (colisión) → false.
     *
     * @param  iterable<mixed>  $filas
     */
    public static function ctamovPerteneceAComprobante(iterable $filas, string $tipo, int $nro): bool
    {
        $tipo = strtoupper(substr(trim($tipo), 0, 3));
        if ($tipo === '' || $nro <= 0) {
            return false;
        }

        foreach ($filas as $fila) {
            $row = is_array($fila) ? $fila : get_object_vars($fila);
            $tipoFila = strtoupper(substr(trim((string) ($row['ctav_tipo'] ?? '')), 0, 3));
            $nroFila = (int) ($row['ctav_nro'] ?? 0);
            if ($tipoFila === $tipo && $nroFila === $nro) {
                return true;
            }
        }

        return false;
    }

    /**
     * True si alguna línea de ctamov lleva la identidad de OTRO comprobante (tipo y/o nro).
     * Líneas sin identidad (ctav_tipo vacío y ctav_nro 0, ej. movimientos sistema B de
     * pago de OP) no prueban que sean de otro documento: el control de importes decide.
     *
     * @param  iterable<mixed>  $filas
     */
    public static function ctamovTieneOtroComprobante(iterable $filas, string $tipo, int $nro): bool
    {
        $tipo = strtoupper(substr(trim($tipo), 0, 3));

        foreach ($filas as $fila) {
            $row = is_array($fila) ? $fila : get_object_vars($fila);
            $tipoFila = strtoupper(substr(trim((string) ($row['ctav_tipo'] ?? '')), 0, 3));
            $nroFila = (int) ($row['ctav_nro'] ?? 0);

            if ($tipoFila === '' && $nroFila === 0) {
                continue;
            }
            if ($tipoFila === $tipo && $nroFila === $nro) {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * Líneas de caja con importe real. Monto ~0 (aplicación de anticipo neto 0)
     * no exige tesmov en Anita.
     *
     * @param  iterable<mixed>  $lineas
     */
    public static function cantidadLineasCajaConImporte(iterable $lineas, float $minimo = 0.01): int
    {
        $n = 0;
        foreach ($lineas as $linea) {
            $monto = is_array($linea)
                ? (float) ($linea['monto'] ?? $linea['importe'] ?? 0)
                : (float) ($linea->monto ?? $linea->importe ?? 0);
            if (abs($monto) >= $minimo) {
                $n++;
            }
        }

        return $n;
    }

    /**
     * Cabecera de la OP en promov. Cualquier cuota sirve: el alta deja la 0 y un
     * reproceso puede haber actualizado la 1.
     *
     * @param  iterable<mixed>  $filas
     * @return list<string>
     */
    public static function discrepanciasPromov(iterable $filas, float $montoOp): array
    {
        $montos = [];
        foreach ($filas as $fila) {
            $row = is_array($fila) ? $fila : get_object_vars($fila);
            $montos[] = abs((float) ($row['prov_monto'] ?? 0));
        }
        if ($montos === []) {
            return ['Falta promov de la OP'];
        }
        foreach ($montos as $monto) {
            if (self::importesCercanos($monto, abs($montoOp))) {
                return [];
            }
        }

        return ['promov monto '.implode('/', $montos).' ≠ OP '.abs($montoOp)];
    }

    /**
     * @param  array<string, mixed>  $esperado  salida de ChequePropioCpromaeAnitaMapper::mapear
     * @param  array<string, mixed>|object  $anita
     * @return list<string>
     */
    public static function discrepanciasCpromae(array $esperado, array|object $anita): array
    {
        $a = is_array($anita) ? $anita : (array) $anita;
        $problemas = [];

        $pares = [
            'cpro_cuenta' => 'cuenta',
            'cpro_nro_cheque' => 'nro',
            'cpro_fecha_cheque' => 'fecha pago',
            'cpro_fecha_emision' => 'fecha emisión',
            'cpro_nro_op' => 'nro OP',
            'cpro_para_dep' => 'para_dep',
            'cpro_negociable' => 'negociable',
        ];
        foreach ($pares as $campo => $etiqueta) {
            // Ferli/Crown: mapear() omite columnas que no existen en Informix.
            if (! array_key_exists($campo, $esperado)) {
                continue;
            }
            $exp = self::normalizarComparable((string) ($esperado[$campo] ?? ''));
            $got = self::normalizarComparable((string) ($a[$campo] ?? ''));
            if ($exp !== $got) {
                $problemas[] = $etiqueta.' Anita '.$got.' ≠ ERP '.$exp;
            }
        }

        if (! self::importesCercanos($esperado['cpro_importe'] ?? 0, $a['cpro_importe'] ?? 0)) {
            $problemas[] = 'importe Anita '.($a['cpro_importe'] ?? '?').' ≠ ERP '.($esperado['cpro_importe'] ?? '?');
        }

        $cotExp = ChequePropioCpromaeAnitaMapper::cotizacion((float) ($esperado['cpro_cotizacion'] ?? 0));
        $cotGot = ChequePropioCpromaeAnitaMapper::cotizacion((float) ($a['cpro_cotizacion'] ?? 0));
        if (! self::importesCercanos($cotExp, $cotGot, 0.0001)) {
            $problemas[] = 'cotización Anita '.$cotGot.' ≠ ERP '.$cotExp;
        }

        $estExp = self::normalizarChar1((string) ($esperado['cpro_estado'] ?? ''));
        $estGot = self::normalizarChar1((string) ($a['cpro_estado'] ?? ''));
        if ($estExp !== $estGot) {
            $problemas[] = 'estado Anita "'.$estGot.'" ≠ ERP "'.$estExp.'"';
        }

        return $problemas;
    }

    public static function normalizarComparable(string $valor): string
    {
        $v = trim($valor);
        if ($v === '' || $v === '0') {
            return $v === '0' ? '0' : '';
        }
        if (is_numeric($v)) {
            if (str_contains($v, '.')) {
                return rtrim(rtrim(sprintf('%.8F', (float) $v), '0'), '.');
            }

            return (string) (int) $v;
        }

        return strtoupper($v);
    }
}
