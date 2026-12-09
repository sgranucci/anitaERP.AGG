<?php

namespace App\Support\Compras;

/**
 * Escritura Anita de la orden de pago a proveedores.
 *
 * El flag global del bridge y el de la OP habilitan o cortan toda escritura.
 * Con grabacion_en_linea=false (default) el ERP asienta y Anita va a cola /
 * barrido programado. true fuerza sync síncrono al grabar, actualizar o confirmar.
 */
final class PagoproveedorAnitaBridgeGate
{
    public static function escrituraHabilitada(): bool
    {
        if (! filter_var(config('anita.escritura_habilitada', true), FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        return filter_var(config('pagoproveedor.anita_escritura_habilitada', true), FILTER_VALIDATE_BOOLEAN);
    }

    public static function grabacionEnLineaHabilitada(): bool
    {
        if (! self::escrituraHabilitada()) {
            return false;
        }

        return filter_var(config('pagoproveedor.grabacion_en_linea', false), FILTER_VALIDATE_BOOLEAN);
    }

    public static function syncBridgeProgramadoHabilitado(): bool
    {
        return self::escrituraHabilitada()
            && filter_var(config('pagoproveedor.sync_bridge.habilitada', true), FILTER_VALIDATE_BOOLEAN);
    }

    public static function colaHabilitada(): bool
    {
        if (! self::escrituraHabilitada()) {
            return false;
        }

        if (self::grabacionEnLineaHabilitada()) {
            return false;
        }

        if (! filter_var(config('pagoproveedor.cola.habilitada', true), FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        return config('queue.default') !== 'sync';
    }
}
