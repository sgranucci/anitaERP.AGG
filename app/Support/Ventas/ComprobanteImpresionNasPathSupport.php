<?php

namespace App\Support\Ventas;

use Illuminate\Support\Str;

/**
 * Destino NAS de copias ARCHIVO (facturas / remitos / pedidos).
 *
 * Convención histórica Anita en /NAS/ComprobantesPDF:
 * - carpeta de mes: yy-mm (ej. 26-12), no yyyy-mm
 * - archivo: "yy-mm-dd [cuit] codigo nombre-cliente.pdf"
 */
final class ComprobanteImpresionNasPathSupport
{
    public static function raizFormulario(string $formulario): string
    {
        return match ($formulario) {
            ComprobanteImpresionFormulario::REMITO => (string) config('impresion_comprobante.nas_remitos'),
            ComprobanteImpresionFormulario::PEDIDO => (string) config('impresion_comprobante.nas_pedidos'),
            default => (string) config('impresion_comprobante.nas_facturas'),
        };
    }

    public static function destino(
        string $formulario,
        string $fechaYmd,
        string $codigoComprobante,
        ?string $nombreCliente = null,
        ?string $cuitCliente = null,
    ): string {
        $periodo = self::periodoCarpeta($fechaYmd);
        $nombre = self::nombreArchivo($fechaYmd, $codigoComprobante, $nombreCliente, $cuitCliente);

        return rtrim(self::raizFormulario($formulario), '/').'/'.$periodo.'/'.$nombre;
    }

    /** Carpeta de mes al estilo Anita: yy-mm (26-12), nunca yyyy-mm. */
    public static function periodoCarpeta(string $fechaYmd): string
    {
        $fecha = self::normalizarFechaYmd($fechaYmd);
        if ($fecha !== null) {
            return substr($fecha, 2, 2).'-'.substr($fecha, 5, 2);
        }

        return date('y-m');
    }

    /**
     * Nombre de archivo: fecha primero, cliente al final.
     * Ej.: "26-12-10 30-12345678-9 FAC A-00010-00009007 FRUTIVER SRL.pdf"
     */
    public static function nombreArchivo(
        string $fechaYmd,
        string $codigo,
        ?string $nombreCliente = null,
        ?string $cuitCliente = null,
    ): string {
        $partes = [self::fechaArchivo($fechaYmd)];

        $cuit = self::segmentoSeguro((string) ($cuitCliente ?? ''), 20);
        if ($cuit !== '') {
            $partes[] = $cuit;
        }

        $codigoLimpio = self::segmentoSeguro($codigo, 80);
        if ($codigoLimpio !== '') {
            $partes[] = $codigoLimpio;
        }

        $cliente = self::segmentoSeguro((string) ($nombreCliente ?? ''), 80);
        if ($cliente !== '') {
            $partes[] = $cliente;
        }

        $base = trim(implode(' ', $partes));
        if ($base === '') {
            $base = 'comprobante';
        }

        return Str::limit($base, 180, '').'.pdf';
    }

    public static function nasMontado(): bool
    {
        $raiz = (string) config('impresion_comprobante.nas_raiz', '/NAS');
        if (! is_dir($raiz)) {
            return false;
        }

        $mounts = @file_get_contents('/proc/mounts');
        if (! is_string($mounts) || $mounts === '') {
            return false;
        }

        foreach (explode("\n", $mounts) as $linea) {
            $partes = preg_split('/\s+/', trim($linea));
            if (! is_array($partes) || count($partes) < 3) {
                continue;
            }
            if ($partes[1] === $raiz && str_contains($partes[2], 'nfs')) {
                return true;
            }
        }

        return false;
    }

    public static function esSalidaArchivo(?string $comando): bool
    {
        if ($comando === null || $comando === '') {
            return false;
        }

        return str_contains($comando, 'archivar-comprobante-nas');
    }

    private static function fechaArchivo(string $fechaYmd): string
    {
        $fecha = self::normalizarFechaYmd($fechaYmd);
        if ($fecha === null) {
            return date('y-m-d');
        }

        return substr($fecha, 2, 2).'-'.substr($fecha, 5, 2).'-'.substr($fecha, 8, 2);
    }

    private static function normalizarFechaYmd(string $fechaYmd): ?string
    {
        $raw = str_replace(['/', '.'], '-', trim($fechaYmd));
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $raw, $m) === 1) {
            return $m[1].'-'.$m[2].'-'.$m[3];
        }
        if (preg_match('/^(\d{4})-(\d{2})\b/', $raw, $m) === 1) {
            return $m[1].'-'.$m[2].'-01';
        }

        return null;
    }

    /** Conserva espacios (estilo Anita); saca solo caracteres peligrosos de path. */
    private static function segmentoSeguro(string $valor, int $max): string
    {
        $limpio = trim(preg_replace('/\s+/', ' ', $valor) ?? '');
        $limpio = str_replace(["\0", '/', '\\', ':', '*', '?', '"', '<', '>', '|'], ' ', $limpio);
        $limpio = trim(preg_replace('/\s+/', ' ', $limpio) ?? '');

        return Str::limit($limpio, $max, '');
    }
}
