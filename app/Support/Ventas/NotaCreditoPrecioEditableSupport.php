<?php

namespace App\Support\Ventas;

/**
 * Precio editable en notas de crédito de facturación mostrador (permiso especial).
 *
 * Sin el permiso, la NC conserva el precio de la factura origen
 * ({@see VentaNotaCreditoPrecioLiteralSupport}).
 */
final class NotaCreditoPrecioEditableSupport
{
    public const PERMISO = 'modificar-precio-nota-credito';

    public static function puedeModificarPrecio(): bool
    {
        return can(self::PERMISO, false);
    }
}
