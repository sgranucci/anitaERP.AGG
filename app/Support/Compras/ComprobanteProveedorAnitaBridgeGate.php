<?php

namespace App\Support\Compras;

/**
 * Escritura Anita de la factura de proveedor.
 *
 * El flag global del bridge habilita o corta toda escritura.
 * Con grabacion_en_linea=false (default) el ERP asienta y Anita va a cola /
 * barrido programado. true fuerza sync síncrono al contabilizar.
 */
final class ComprobanteProveedorAnitaBridgeGate
{
    public static function escrituraHabilitada(): bool
    {
        return filter_var(config('anita.escritura_habilitada', true), FILTER_VALIDATE_BOOLEAN);
    }

    public static function grabacionEnLineaHabilitada(): bool
    {
        if (! self::escrituraHabilitada()) {
            return false;
        }

        return filter_var(config('comprobante_proveedor_anita.grabacion_en_linea', false), FILTER_VALIDATE_BOOLEAN);
    }

    public static function syncBridgeProgramadoHabilitado(): bool
    {
        return self::escrituraHabilitada()
            && filter_var(config('comprobante_proveedor_anita.sync_bridge.habilitada', true), FILTER_VALIDATE_BOOLEAN);
    }

    public static function colaHabilitada(): bool
    {
        if (! self::escrituraHabilitada()) {
            return false;
        }

        if (self::grabacionEnLineaHabilitada()) {
            return false;
        }

        if (! filter_var(config('comprobante_proveedor_anita.cola.habilitada', true), FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        return config('queue.default') !== 'sync';
    }
}
