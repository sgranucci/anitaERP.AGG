<?php

namespace App\Support\Compras;

use App\Models\Configuracion\Pais;

/**
 * Un proveedor es «del exterior» cuando su país no es Argentina (no hay un flag aparte).
 * Sus facturas se cargan con letra E.
 */
final class ProveedorExteriorSupport
{
    public const LETRA_EXTERIOR = 'E';

    /** Letras de comprobante de compras admitidas en la carga. */
    public const LETRAS_COMPROBANTE = ['A', 'B', 'C', 'M', 'E'];

    /**
     * true = país conocido y distinto de Argentina; false = Argentina; null = país no informado.
     */
    public static function esDelExterior(?int $paisId): ?bool
    {
        if ($paisId === null || $paisId <= 0) {
            return null;
        }

        $pais = Pais::query()->find($paisId, ['id', 'nombre', 'codigo', 'codigo_afip']);
        if ($pais === null) {
            return null;
        }

        return ! self::paisEsArgentina($pais->codigo, $pais->nombre, $pais->codigo_afip);
    }

    public static function paisEsArgentina(?string $codigo, ?string $nombre, ?string $codigoAfip = null): bool
    {
        if (trim((string) $codigoAfip) === '200' || trim((string) $codigo) === '200') {
            return true;
        }

        $nombreNorm = mb_strtoupper(trim((string) $nombre));
        $nombreNorm = preg_replace('/^\d+\s*-\s*/', '', $nombreNorm) ?? $nombreNorm;

        return $nombreNorm === 'ARGENTINA';
    }
}
