<?php

namespace App\Support\Ventas;

/**
 * Precio editable en el renglón de artículo de la factura de mostrador.
 * El rol administrador ya pasa can(); el permiso se asigna a otros roles desde la pantalla.
 */
final class FacturaPrecioEditableSupport
{
    public const PERMISO = 'modificar-precio-factura';

    public static function puedeModificarPrecio(): bool
    {
        return can(self::PERMISO, false);
    }
}
