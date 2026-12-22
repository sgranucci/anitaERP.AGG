<?php

namespace App\Support\Compras;

class OrdencompraArticuloPrecioHistoriaOrigen
{
    public const RECEPCION_CONFIRMADA = 'recepcion_confirmada';

    public const APLICACION_MANUAL = 'aplicacion_manual';

    public const EDICION_OC = 'edicion_oc';

    /**
     * @return array<string, string>
     */
    public static function etiquetas(): array
    {
        return [
            self::RECEPCION_CONFIRMADA => 'Confirmación de recepción',
            self::APLICACION_MANUAL => 'Aplicación manual desde OC',
            self::EDICION_OC => 'Edición de la orden de compra',
        ];
    }

    public static function etiqueta(string $origen): string
    {
        return self::etiquetas()[$origen] ?? $origen;
    }
}
