<?php

declare(strict_types=1);

namespace App\Support\Configuracion\Sircip;

/**
 * Datos de comprobante que pide la DDJJ de SIRCIP, derivados del código de comprobante ARCA
 * (venta.codigo_afip): tipo de comprobante de la DJ, letra y referencia al original (campo 15).
 *
 * Tipo de comprobante de la DJ según los ejemplos de la guía: 1 factura, 2 nota de débito,
 * 102 nota de crédito. Pendiente de confirmar con la Comisión Arbitral (ver docs/sircip).
 */
final class SircipComprobanteSupport
{
    public const TIPO_FACTURA = 1;

    public const TIPO_NOTA_DEBITO = 2;

    public const TIPO_NOTA_CREDITO = 102;

    /** Código ARCA → letra del comprobante. */
    private const LETRAS = [
        1 => 'A', 2 => 'A', 3 => 'A', 201 => 'A', 202 => 'A', 203 => 'A',
        6 => 'B', 7 => 'B', 8 => 'B', 206 => 'B', 207 => 'B', 208 => 'B',
        11 => 'C', 12 => 'C', 13 => 'C', 211 => 'C', 212 => 'C', 213 => 'C',
        51 => 'M', 52 => 'M', 53 => 'M',
    ];

    private const FACTURAS = [1, 6, 11, 51, 201, 206, 211];

    private const DEBITOS = [2, 7, 12, 52, 202, 207, 212];

    private const CREDITOS = [3, 8, 13, 53, 203, 208, 213];

    public static function tipoDj(int $codigoAfip): ?int
    {
        return match (true) {
            in_array($codigoAfip, self::FACTURAS, true) => self::TIPO_FACTURA,
            in_array($codigoAfip, self::DEBITOS, true) => self::TIPO_NOTA_DEBITO,
            in_array($codigoAfip, self::CREDITOS, true) => self::TIPO_NOTA_CREDITO,
            default => null,
        };
    }

    public static function esNotaCredito(int $codigoAfip): bool
    {
        return in_array($codigoAfip, self::CREDITOS, true);
    }

    public static function letra(int $codigoAfip): ?string
    {
        return self::LETRAS[$codigoAfip] ?? null;
    }

    /**
     * Campo 15: tipo(3) + letra(1) + punto de venta(5) + número(8), con ceros a la izquierda. 17 caracteres.
     */
    public static function referenciaOriginal(int $codigoAfip, string $puntoVentaCodigo, int|string $numero): ?string
    {
        $letra = self::letra($codigoAfip);
        $pv = preg_replace('/\D+/', '', $puntoVentaCodigo) ?? '';
        $nro = preg_replace('/\D+/', '', (string) $numero) ?? '';
        if ($letra === null || $pv === '' || $nro === '') {
            return null;
        }

        return str_pad((string) $codigoAfip, 3, '0', STR_PAD_LEFT)
            .$letra
            .str_pad($pv, 5, '0', STR_PAD_LEFT)
            .str_pad($nro, 8, '0', STR_PAD_LEFT);
    }
}
