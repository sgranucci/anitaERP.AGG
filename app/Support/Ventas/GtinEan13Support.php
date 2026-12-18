<?php

declare(strict_types=1);

namespace App\Support\Ventas;

/**
 * GTIN-13 / EAN-13 (dígito verificador GS1). Vacío no es inválido: el caller decide.
 */
final class GtinEan13Support
{
    /** Placeholder histórico MTXCA (logística El Bierzo antes del concepto 5). */
    public const PLACEHOLDER_MTXCA = '7790000000000';

    public static function normalizar(mixed $valor): ?string
    {
        $gtin = preg_replace('/\D+/', '', (string) $valor);
        if ($gtin === '' || $gtin === '0') {
            return null;
        }

        return substr($gtin, 0, 13);
    }

    public static function esPlaceholderMtxca(mixed $valor): bool
    {
        return self::normalizar($valor) === self::PLACEHOLDER_MTXCA;
    }

    /** GS1 válido o el placeholder que ARCA ya aceptaba en logística. */
    public static function esAceptable(mixed $valor): bool
    {
        return self::esPlaceholderMtxca($valor) || self::esValido($valor);
    }

    public static function esValido(mixed $valor): bool
    {
        $gtin = self::normalizar($valor);
        if ($gtin === null || strlen($gtin) !== 13) {
            return false;
        }
        if ($gtin === '0000000000000' || $gtin === self::PLACEHOLDER_MTXCA) {
            return false;
        }

        return $gtin[12] === (string) self::digitoVerificador(substr($gtin, 0, 12));
    }

    /**
     * GTIN-8, GTIN-12 o GTIN-13 con dígito verificador GS1.
     * No recorta: un valor más largo no se toma como EAN-13.
     */
    public static function esGtinValido(mixed $valor): bool
    {
        $gtin = preg_replace('/\D+/', '', (string) $valor) ?? '';
        $largo = strlen($gtin);
        if (! in_array($largo, [8, 12, 13], true)) {
            return false;
        }
        if ($gtin === str_repeat('0', $largo) || $gtin === self::PLACEHOLDER_MTXCA) {
            return false;
        }

        $cuerpo = substr($gtin, 0, -1);
        $verificador = (int) substr($gtin, -1);

        return $verificador === self::digitoVerificadorGs1($cuerpo);
    }

    /** GS1 o el placeholder histórico de MTXCA. */
    public static function esCodigoMtxAceptable(mixed $valor): bool
    {
        return self::esPlaceholderMtxca($valor) || self::esGtinValido($valor);
    }

    public static function digitos(mixed $valor): string
    {
        return preg_replace('/\D+/', '', (string) $valor) ?? '';
    }

    public static function digitoVerificador(string $doceDigitos): int
    {
        $doce = preg_replace('/\D+/', '', $doceDigitos);
        $doce = str_pad(substr((string) $doce, 0, 12), 12, '0', STR_PAD_LEFT);

        return self::digitoVerificadorGs1($doce);
    }

    public static function digitoVerificadorGs1(string $cuerpo): int
    {
        $digitos = preg_replace('/\D+/', '', $cuerpo) ?? '';
        $suma = 0;
        $reverso = strrev($digitos);
        $largo = strlen($reverso);
        for ($i = 0; $i < $largo; $i++) {
            $n = (int) $reverso[$i];
            $suma += ($i % 2 === 0) ? $n * 3 : $n;
        }

        return (10 - ($suma % 10)) % 10;
    }
}
