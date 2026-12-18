<?php

declare(strict_types=1);

namespace App\Support\Compras\Retencion;

use App\Models\Compras\Proveedor;
use App\Support\Compras\ProveedorRetencionGananciasSinCodigoAvisoSupport;
use RuntimeException;

/**
 * Corta el pago cuando Ganancias no puede resolverse sin dejar salir la OP sin retener.
 */
final class RetencionGananciasPagoCorteSupport
{
    public static function mensaje(RetencionGananciasResultado $ganancias): ?string
    {
        if ($ganancias->motivo !== RetencionGananciasResultado::MOTIVO_RETIENE_SIN_CODIGO) {
            return null;
        }

        $mensaje = trim((string) ($ganancias->detalle['mensaje'] ?? ''));

        return $mensaje !== ''
            ? $mensaje
            : 'El proveedor tiene Retiene ganancias = Sí y Sin código. No se puede pagar sin retención.';
    }

    public static function cortarSiCorresponde(RetencionGananciasResultado $ganancias, ?Proveedor $proveedor): void
    {
        $mensaje = self::mensaje($ganancias);
        if ($mensaje === null) {
            return;
        }

        if ($proveedor !== null) {
            ProveedorRetencionGananciasSinCodigoAvisoSupport::avisarSiCorresponde($proveedor);
        }

        throw new RuntimeException($mensaje);
    }
}
