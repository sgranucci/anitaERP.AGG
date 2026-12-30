<?php

namespace App\Support\Ventas;

/**
 * Fallas de ARCA en los POS (gastronomía, estacionamiento y Crown).
 *
 * Cuando ARCA no responde al pedir el último número, FacturacionService devuelve solo el aviso
 * para el operador, sin el texto original. Ese aviso no clasifica como transporte y el POS no
 * saltaba a CAEA. La facturación administrativa de El Bierzo tiene su propio salto y no pasa por acá.
 */
final class PosFallaArcaSupport
{
    /** Clasifica como transporte en ArcaWsfeEmisionResiliencia. */
    private const TEXTO_TRANSPORTE = 'No hubo respuesta de ARCA.';

    /**
     * Texto para clasificar el error y decidir el salto. Cualquier otro mensaje vuelve igual.
     */
    public static function textoParaClasificar(string $mensaje): string
    {
        return ArcaWsfeEmisionResiliencia::esMensajeOperadorTransporte($mensaje)
            ? self::TEXTO_TRANSPORTE
            : $mensaje;
    }
}
