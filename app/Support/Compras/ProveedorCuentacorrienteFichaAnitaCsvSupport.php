<?php

declare(strict_types=1);

namespace App\Support\Compras;

/**
 * Parsea el export Anita l-ctacte (movimientos de Cta.Cte. x Proveedor, pesos T/M hist.).
 *
 * Columnas: Fecha, F.Iva, Vto, Tip, Nro.Comp, de cred, Tip ref, Nro ref, M/O, Debe, Haber, Saldo.
 * TRA del 01/01 = saldo de arranque. El Saldo corrido al último movimiento ≤ fin de mes
 * es el corte que debe igualar la ficha ERP.
 */
final class ProveedorCuentacorrienteFichaAnitaCsvSupport
{
    public const PREFIJO_LEYENDA = 'Ficha Anita lote:';

    /** @var list<string> */
    private const TIPOS_PAGO = ['OPP', 'OPA', 'AOP', 'REC', 'CHP', 'ANT', 'OPV'];

    /**
     * Documentos de aplicación en Anita (l-ctacte / bridge).
     * APA cancela la OPA; NCI cancela la factura aplicada. El ERP no los genera:
     * solo graba aplicaciones CC. No deben entrar a la ficha ERP.
     *
     * @var list<string>
     */
    private const TIPOS_APLICACION = ['APA', 'NCI'];

    /**
     * @return array{
     *   titulo: string,
     *   desde: ?string,
     *   hasta: ?string,
     *   proveedores: list<array{
     *     codigo: string,
     *     nombre: string,
     *     tra: float,
     *     saldo_final: float,
     *     debe: float,
     *     haber: float,
     *     movimientos: list<array{
     *       fecha: string,
     *       fecha_iva: ?string,
     *       vencimiento: ?string,
     *       tipo: string,
     *       nro_comp: string,
     *       letra: string,
     *       sucursal: int,
     *       numero: int,
     *       cuota: int,
     *       ref_tipo: string,
     *       ref_nro: string,
     *       debe: float,
     *       haber: float,
     *       importe: float,
     *       sentido: string,
     *       saldo: float,
     *       es_tra: bool,
     *       es_pago: bool,
     *       es_aplicacion: bool
     *     }>
     *   }>,
     *   total_general: array{debe: float, haber: float, saldo: float}
     * }
     */
    public static function parsear(string $path): array
    {
        if (! is_readable($path)) {
            throw new \InvalidArgumentException('No se puede leer el CSV: '.$path);
        }

        $fh = fopen($path, 'rb');
        if ($fh === false) {
            throw new \InvalidArgumentException('No se puede abrir el CSV: '.$path);
        }

        $titulo = '';
        $desde = null;
        $hasta = null;
        $proveedores = [];
        $actual = null;
        $totalGeneral = ['debe' => 0.0, 'haber' => 0.0, 'saldo' => 0.0];

        try {
            while (($row = fgetcsv($fh)) !== false) {
                if ($row === [null] || $row === false) {
                    continue;
                }
                $c0 = trim((string) ($row[0] ?? ''));
                if ($c0 === '') {
                    continue;
                }

                if (str_starts_with($c0, 'Movimientos') || str_starts_with($c0, 'Expr.')) {
                    $titulo = trim($titulo.' '.$c0);
                    if (preg_match('/Desde\s+(\d{2}\/\d{2}\/\d{2})\s+hasta\s+(\d{2}\/\d{2}\/\d{2})/i', $c0, $m)) {
                        $desde = self::fechaIso($m[1]);
                        $hasta = self::fechaIso($m[2]);
                    }

                    continue;
                }

                if (preg_match('/^Proveedor:\s*\((\d+)\)\s*(.*)$/u', $c0, $m)) {
                    if ($actual !== null) {
                        $proveedores[] = $actual;
                    }
                    $actual = [
                        'codigo' => str_pad($m[1], 6, '0', STR_PAD_LEFT),
                        'nombre' => trim(rtrim($m[2], " \t,")),
                        'tra' => 0.0,
                        'saldo_final' => 0.0,
                        'debe' => 0.0,
                        'haber' => 0.0,
                        'movimientos' => [],
                    ];

                    continue;
                }

                if (str_starts_with($c0, 'Total General')) {
                    $totalGeneral = [
                        'debe' => self::money($row[9] ?? '') ?? 0.0,
                        'haber' => self::money($row[10] ?? '') ?? 0.0,
                        'saldo' => self::money($row[11] ?? '') ?? 0.0,
                    ];

                    continue;
                }

                if (str_starts_with($c0, 'Total ') && $actual !== null) {
                    $actual['saldo_final'] = self::money($row[11] ?? '') ?? 0.0;
                    $actual['debe'] = self::money($row[9] ?? '') ?? 0.0;
                    $actual['haber'] = self::money($row[10] ?? '') ?? 0.0;

                    continue;
                }

                if ($actual === null || ! preg_match('/^\d{2}\/\d{2}\/\d{2}/', $c0) || count($row) < 12) {
                    continue;
                }

                $tipo = strtoupper(trim((string) ($row[3] ?? '')));
                $nroComp = trim((string) ($row[4] ?? ''));
                $debe = self::money($row[9] ?? '') ?? 0.0;
                $haber = self::money($row[10] ?? '') ?? 0.0;
                $saldo = self::money($row[11] ?? '') ?? 0.0;
                $esTra = $tipo === 'TRA';
                $parsed = self::parseNroComp($nroComp);
                $importe = $haber > 0.0001 ? $haber : $debe;
                $sentido = $haber > 0.0001 ? 'haber' : 'debe';
                if ($esTra) {
                    $importe = abs($saldo);
                    $sentido = $saldo < 0 ? 'debe' : 'haber';
                    $actual['tra'] = $saldo;
                }

                $mov = [
                    'fecha' => self::fechaIso($c0) ?? $c0,
                    'fecha_iva' => self::fechaIso(trim((string) ($row[1] ?? ''))),
                    'vencimiento' => self::fechaIso(trim((string) ($row[2] ?? ''))),
                    'tipo' => $tipo,
                    'nro_comp' => $nroComp,
                    'letra' => $parsed['letra'],
                    'sucursal' => $parsed['sucursal'],
                    'numero' => $parsed['numero'],
                    'cuota' => $parsed['cuota'],
                    'ref_tipo' => strtoupper(trim((string) ($row[6] ?? ''))),
                    'ref_nro' => trim((string) ($row[7] ?? '')),
                    'debe' => $debe,
                    'haber' => $haber,
                    'importe' => round($importe, 2),
                    'sentido' => $sentido,
                    'saldo' => round($saldo, 2),
                    'es_tra' => $esTra,
                    'es_pago' => in_array($tipo, self::TIPOS_PAGO, true),
                    'es_aplicacion' => in_array($tipo, self::TIPOS_APLICACION, true),
                ];
                $actual['movimientos'][] = $mov;
            }
        } finally {
            fclose($fh);
        }

        if ($actual !== null) {
            $proveedores[] = $actual;
        }

        return [
            'titulo' => trim($titulo),
            'desde' => $desde,
            'hasta' => $hasta,
            'proveedores' => $proveedores,
            'total_general' => $totalGeneral,
        ];
    }

    /**
     * Saldo corrido Anita al último movimiento con fecha ≤ $corteYmd.
     *
     * @param  array{movimientos: list<array{fecha: string, saldo: float, es_tra: bool}>}  $proveedor
     */
    public static function saldoAlCorte(array $proveedor, string $corteYmd): float
    {
        $saldo = 0.0;
        $hay = false;
        foreach ($proveedor['movimientos'] as $mov) {
            $f = (string) ($mov['fecha'] ?? '');
            if ($f === '' || $f > $corteYmd) {
                continue;
            }
            $saldo = (float) $mov['saldo'];
            $hay = true;
        }
        if ($hay) {
            return round($saldo, 2);
        }

        return round((float) ($proveedor['tra'] ?? 0), 2);
    }

    /**
     * Saldo al corte reconstruido sin APA (aplicación de anticipo).
     * Es el que debe igualar la ficha ERP / deuda abierta: el ERP no genera APA.
     *
     * @param  array{tra?: float, movimientos: list<array{fecha: string, importe: float, sentido: string, es_aplicacion?: bool, tipo?: string}>}  $proveedor
     */
    public static function saldoAlCorteSinAplicaciones(array $proveedor, string $corteYmd): float
    {
        $saldo = round((float) ($proveedor['tra'] ?? 0), 2);
        foreach ($proveedor['movimientos'] as $mov) {
            $f = (string) ($mov['fecha'] ?? '');
            if ($f === '' || $f > $corteYmd) {
                continue;
            }
            if (! empty($mov['es_tra'])) {
                continue;
            }
            if (! empty($mov['es_aplicacion']) || in_array(strtoupper((string) ($mov['tipo'] ?? '')), ['APA', 'NCI'], true)) {
                continue;
            }
            $imp = round((float) ($mov['importe'] ?? 0), 2);
            $saldo += (($mov['sentido'] ?? '') === 'haber') ? $imp : -$imp;
        }

        return round($saldo, 2);
    }

    /**
     * @return array{letra: string, sucursal: int, numero: int, cuota: int}
     */
    public static function parseNroComp(string $nro): array
    {
        $nro = trim($nro);
        $out = ['letra' => '', 'sucursal' => 0, 'numero' => 0, 'cuota' => 1];
        if ($nro === '') {
            return $out;
        }
        // A0-213034 | A258-16/1 | A2-351/1 | C2-35/1 | A526-18824000/
        if (preg_match('/^([A-Za-z])\s*(\d+)\s*-\s*(\d+)(?:\s*\/\s*(\d+))?/', $nro, $m)) {
            $out['letra'] = strtoupper($m[1]);
            $out['sucursal'] = (int) $m[2];
            $out['numero'] = (int) $m[3];
            $out['cuota'] = isset($m[4]) && $m[4] !== '' ? max(1, (int) $m[4]) : 1;

            return $out;
        }
        if (preg_match('/(\d+)/', $nro, $m)) {
            $out['numero'] = (int) $m[1];
        }

        return $out;
    }

    public static function money(?string $raw): ?float
    {
        $s = trim((string) $raw);
        if ($s === '' || str_starts_with($s, '--')) {
            return null;
        }
        $s = str_replace([' ', '"'], '', $s);
        $s = str_replace(',', '', $s);
        if ($s === '' || ! is_numeric($s)) {
            return null;
        }

        return round((float) $s, 2);
    }

    public static function fechaIso(?string $dmy): ?string
    {
        $s = trim((string) $dmy);
        if ($s === '' || str_starts_with($s, '--')) {
            return null;
        }
        if (! preg_match('/^(\d{2})\/(\d{2})\/(\d{2})$/', $s, $m)) {
            return null;
        }

        return sprintf('20%s-%s-%s', $m[3], $m[2], $m[1]);
    }

    public static function leyendaLote(int $loteId, string $tipo, string $nroComp): string
    {
        $base = self::PREFIJO_LEYENDA.$loteId.'|'.trim($tipo.' '.$nroComp);

        return mb_substr($base, 0, 255);
    }

    public static function esLeyendaDeLote(?string $leyenda, ?int $loteId = null): bool
    {
        $l = trim((string) $leyenda);
        if ($l === '' || ! str_starts_with($l, self::PREFIJO_LEYENDA)) {
            return false;
        }
        if ($loteId === null) {
            return true;
        }

        return str_starts_with($l, self::PREFIJO_LEYENDA.$loteId.'|');
    }
}
