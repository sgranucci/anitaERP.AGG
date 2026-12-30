<?php

namespace App\Support\Ventas\Gastronomia;

use App\Models\Ventas\CuentaGastronomia;
use InvalidArgumentException;

/**
 * El canje de fidelidad aplica 100 % de descuento a toda la cuenta: solo puede llevar el artículo canjeado.
 * Otros artículos saldrían gratis y, con impuesto interno (cigarrillos), ARCA rechaza con 10048.
 */
final class CanjeFidelidadCuentaExclusivaSupport
{
    public const MENSAJE_CUENTA_CON_ARTICULOS = 'El canje de fidelidad necesita una cuenta vacía. '
        .'Recargue la página (Ctrl+F5) y vuelva a aplicar el canje: se abrirá una cuenta nueva.';

    public const MENSAJE_ARTICULOS_EXTRA = 'La cuenta de un canje de fidelidad solo puede llevar una unidad del artículo canjeado. '
        .'Quite los demás artículos y cóbrelos en otra cuenta.';

    public static function exigirCuentaVacia(CuentaGastronomia $cuenta): void
    {
        if ($cuenta->lineas()->exists()) {
            throw new InvalidArgumentException(self::MENSAJE_CUENTA_CON_ARTICULOS);
        }
    }

    public static function errorAntesDeEmitir(CuentaGastronomia $cuenta): ?string
    {
        if (! $cuenta->tieneCanjeFidelidadPendiente()) {
            return null;
        }

        $articuloId = (int) ($cuenta->canje_fidelidad_pendiente['articulo_seleccionado_id'] ?? 0);
        if ($articuloId <= 0) {
            return null;
        }

        $lineas = $cuenta->lineas()->get(['articulo_id', 'cantidad'])
            ->map(fn ($l) => ['articulo_id' => (int) $l->articulo_id, 'cantidad' => (float) $l->cantidad])
            ->all();

        return self::tieneArticulosExtra($articuloId, $lineas) ? self::MENSAJE_ARTICULOS_EXTRA : null;
    }

    /**
     * @param  iterable<array{articulo_id:int,cantidad:float}>  $lineas
     */
    public static function tieneArticulosExtra(int $articuloCanjeadoId, iterable $lineas): bool
    {
        $cantidad = 0.0;
        foreach ($lineas as $linea) {
            if ((int) $linea['articulo_id'] !== $articuloCanjeadoId) {
                return true;
            }
            $cantidad += (float) $linea['cantidad'];
        }

        return $cantidad > 1.0001;
    }
}
