<?php

declare(strict_types=1);

namespace App\Support\Ventas;

/**
 * codigoMtx de WSMTXCA: ARCA exige GTIN-8/12/13.
 * El nomenclador COT (p. ej. 160100) no es un código GS1.
 */
final class ArcaMtxcaCodigoProductoSupport
{
    /**
     * Prioridad: GTIN de la línea, GTIN del código de barras, placeholder MTXCA.
     */
    public static function paraItem(?string $codigoLinea, ?string $codigoBarraArticulo): string
    {
        $linea = self::aceptable($codigoLinea);
        if ($linea !== null) {
            return $linea;
        }

        $barra = self::aceptable($codigoBarraArticulo);
        if ($barra !== null) {
            return $barra;
        }

        return GtinEan13Support::PLACEHOLDER_MTXCA;
    }

    public static function aceptable(?string $valor): ?string
    {
        $digitos = GtinEan13Support::digitos($valor);
        if ($digitos === '' || ! GtinEan13Support::esCodigoMtxAceptable($digitos)) {
            return null;
        }

        return $digitos;
    }
}
