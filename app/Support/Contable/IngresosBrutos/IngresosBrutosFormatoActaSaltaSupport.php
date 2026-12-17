<?php

declare(strict_types=1);

namespace App\Support\Contable\IngresosBrutos;

/**
 * Archivo de ítems «pago a cuenta» de Salta (Anita p-ingbruto, ACTASALTA).
 *
 * Una línea por renglón de factura con destino Salta, terminador LF:
 *   descripcion|cantidad|kilogramo|precio|
 *
 * El precio es el unitario de la factura ya con el descuento del renglón
 * (el archivo de prueba aceptado por DGR cierra así; el flete no entra).
 * La unidad sale siempre «kilogramo», como el C (strcpy fijo).
 */
final class IngresosBrutosFormatoActaSaltaSupport
{
    public const EOL = "\n";

    public const UNIDAD = 'kilogramo';

    /** ldchar(stkm_desc, 30) del C. */
    public const LARGO_DESCRIPCION = 30;

    /**
     * @param  list<array<string, mixed>>  $registros
     */
    public static function generarArchivo(array $registros): string
    {
        $out = '';
        foreach ($registros as $reg) {
            $out .= self::formatearLinea(
                (string) ($reg['descripcion'] ?? ''),
                (float) ($reg['cantidad'] ?? 0),
                (float) ($reg['precio'] ?? 0),
            );
        }

        return $out;
    }

    public static function formatearLinea(string $descripcion, float $cantidad, float $precio): string
    {
        return self::descripcion($descripcion)
            .'|'.self::numero($cantidad)
            .'|'.self::UNIDAD
            .'|'.self::numero($precio)
            .'|'.self::EOL;
    }

    public static function nombreArchivo(): string
    {
        return 'actasalta.txt';
    }

    public static function excluido(string $descripcion): bool
    {
        return str_starts_with(self::descripcion($descripcion), 'Flete');
    }

    /**
     * Precio unitario de la factura: lista menos el descuento del renglón.
     */
    public static function precioUnitario(float $precioLista, float $descuentoPorcentaje): float
    {
        if (abs($descuentoPorcentaje) < 0.0000001) {
            return round($precioLista, 2);
        }

        return round($precioLista * (1 - $descuentoPorcentaje / 100), 2);
    }

    public static function descripcion(string $descripcion): string
    {
        $texto = str_replace('|', ' ', trim($descripcion));
        if (mb_strlen($texto) > self::LARGO_DESCRIPCION) {
            $texto = mb_substr($texto, 0, self::LARGO_DESCRIPCION);
        }

        return rtrim($texto);
    }

    public static function numero(float $valor): string
    {
        return number_format($valor, 2, '.', '');
    }
}
