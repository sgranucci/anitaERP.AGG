<?php

namespace App\Support\Contable\ConciliacionBancaria;

/**
 * Transforma movimientos Interbanking persistidos en:
 * - fila EXTRACTO (crudo API)
 * - fila SALDO (codificada según tabla Codificacion bcos + P.C.C)
 */
final class ConciliacionBancariaMovimientoBancoSupport
{
    /**
     * @param  array<string, mixed>  $mov
     * @return array<string, mixed>
     */
    public static function filaExtracto(array $mov): array
    {
        $fecha = self::fechaMovimiento($mov);

        return [
            'fecha_valor' => $fecha,
            'fecha_ingreso' => $fecha,
            'concepto' => trim((string) ($mov['code_description_ib'] ?? '')),
            'cod_op' => trim((string) ($mov['operation_code_ib'] ?? '')),
            'comprobante' => self::formatearReferencia($mov['voucher_number'] ?? null),
            'comprobante_raw' => $mov['voucher_number'] ?? null,
            'sucursal' => trim((string) ($mov['branch_office_activity'] ?? '')),
            'importe' => ConciliacionBancariaHashSupport::importeFirmadoBanco($mov),
            'descripcion' => trim((string) ($mov['code_description_bank'] ?? '')),
            'cod_op_bco' => trim((string) ($mov['operation_code_bank'] ?? '')),
            'pcc' => self::normalizarPcc($mov['grouping_code_ib'] ?? null),
            'depositor_description' => trim((string) ($mov['depositor_description'] ?? '')),
            'dedupe_hash' => $mov['dedupe_hash'] ?? '',
        ];
    }

    /**
     * @param  array<string, mixed>  $mov
     * @param  array<string, int|string>  $overridesSaldo
     * @return array<string, mixed>
     */
    public static function filaSaldo(array $mov, float $saldoCorriente, array $overridesSaldo = []): array
    {
        $importe = ConciliacionBancariaHashSupport::importeFirmadoBanco($mov);
        $clasif = ConciliacionBancariaCodificacionSupport::clasificarMovimientoBanco($mov, $overridesSaldo);
        $referencia = self::formatearReferencia($mov['voucher_number'] ?? null);

        return [
            'fecha' => self::fechaMovimiento($mov),
            'referencia' => $referencia,
            'referencia_raw' => $mov['voucher_number'] ?? null,
            'codigo' => $clasif['codigo'],
            'codigo_descripcion' => $clasif['descripcion'],
            'codigo_metodo' => $clasif['metodo'] ?? '',
            'concepto' => trim((string) ($mov['code_description_ib'] ?? '')),
            'importe' => $importe,
            'saldo' => round($saldoCorriente, 2),
            'pcc' => self::normalizarPcc($mov['grouping_code_ib'] ?? null),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $movimientos  Orden cronológico asc
     * @param  array<string, int|string>  $overridesSaldo
     * @return array{extracto: list<array<string,mixed>>, saldo: list<array<string,mixed>>, saldo_inicial: float, saldo_final: float}
     */
    /**
     * El extracto del día y el histórico repiten la misma línea con otro
     * movement_type (el hash de persistencia incluye el tipo). El saldo del
     * banco la cuenta una sola vez. Se conserva «anteriores» y se descarta «dia».
     *
     * @param  list<array<string, mixed>>  $movimientos
     * @return list<array<string, mixed>>
     */
    public static function descartarDuplicadoDiaAnteriores(array $movimientos): array
    {
        $grupos = [];
        foreach ($movimientos as $i => $mov) {
            $grupos[self::claveDuplicadoExtracto($mov)][] = $i;
        }

        $descartar = [];
        foreach ($grupos as $indices) {
            $dia = [];
            $anteriores = [];
            foreach ($indices as $i) {
                $tipo = strtolower(trim((string) ($movimientos[$i]['movement_type'] ?? '')));
                if ($tipo === 'dia') {
                    $dia[] = $i;
                } elseif ($tipo === 'anteriores') {
                    $anteriores[] = $i;
                }
            }
            $pares = min(count($dia), count($anteriores));
            for ($n = 0; $n < $pares; $n++) {
                $descartar[$dia[$n]] = true;
            }
        }

        if ($descartar === []) {
            return $movimientos;
        }

        $limpios = [];
        foreach ($movimientos as $i => $mov) {
            if (! isset($descartar[$i])) {
                $limpios[] = $mov;
            }
        }

        return $limpios;
    }

    /**
     * @param  array<string, mixed>  $mov
     */
    private static function claveDuplicadoExtracto(array $mov): string
    {
        $fecha = '';
        $cruda = $mov['process_date'] ?? null;
        if ($cruda !== null && $cruda !== '') {
            try {
                $fecha = \Carbon\Carbon::parse((string) $cruda)->toDateString();
            } catch (\Throwable) {
                $fecha = substr((string) $cruda, 0, 10);
            }
        }

        return implode('|', [
            $fecha,
            strtoupper(trim((string) ($mov['debit_credit_type'] ?? ''))),
            number_format(abs((float) ($mov['amount'] ?? 0)), 2, '.', ''),
            strtoupper(trim((string) ($mov['operation_code_ib'] ?? ''))),
        ]);
    }

    public static function procesarListado(array $movimientos, float $saldoInicial, array $overridesSaldo = []): array
    {
        $extracto = [];
        $saldo = [];
        $corriente = $saldoInicial;

        foreach ($movimientos as $mov) {
            $extracto[] = self::filaExtracto($mov);
            $corriente += ConciliacionBancariaHashSupport::importeFirmadoBanco($mov);
            $saldo[] = self::filaSaldo($mov, $corriente, $overridesSaldo);
        }

        return [
            'extracto' => $extracto,
            'saldo' => $saldo,
            'saldo_inicial' => round($saldoInicial, 2),
            'saldo_final' => round($corriente, 2),
        ];
    }

    public static function formatearReferencia(mixed $voucher): string|int
    {
        if ($voucher === null || $voucher === '' || (int) $voucher === 0) {
            return 0;
        }

        $n = preg_replace('/\D/', '', (string) $voucher) ?? '';
        if ($n === '' || $n === '0') {
            return 0;
        }

        $partes = [];
        while (strlen($n) > 3) {
            $partes[] = substr($n, -3);
            $n = substr($n, 0, -3);
        }
        if ($n !== '') {
            $partes[] = $n;
        }

        $formateado = implode('.', array_reverse($partes));

        return str_contains($formateado, '.') ? $formateado : (int) $formateado;
    }

    /**
     * @param  array<string, mixed>  $mov
     */
    public static function fechaMovimiento(array $mov): ?string
    {
        $fecha = $mov['process_date'] ?? null;
        if ($fecha === null || $fecha === '') {
            return null;
        }

        try {
            return \Carbon\Carbon::parse((string) $fecha)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    public static function normalizarPcc(mixed $pcc): string
    {
        $s = trim(preg_replace('/\s+/', ' ', (string) $pcc) ?? '');

        return $s;
    }
}
