<?php

namespace App\Support\Ventas;

/**
 * Decide si un comprobante ya autorizado en ARCA es el mismo que se está grabando.
 * Solo el importe no alcanza: hay muchas ventas iguales en el mismo punto de venta.
 */
final class ArcaCaeRecuperadoSupport
{
    private const TOLERANCIA = 0.05;

    private const DOC_CONSUMIDOR_FINAL = 99;

    /**
     * @param  array<string, mixed>  $dataCae  lo que se le pidió a ARCA
     * @param  array<string, mixed>  $consulta  respuesta de consultaComprobanteEmitido
     * @return string|null  motivo del rechazo, o null si es el mismo comprobante
     */
    public static function motivoNoCoincide(array $dataCae, array $consulta): ?string
    {
        if (! isset($dataCae['total'], $consulta['imp_total'])) {
            return 'falta el importe para comparar';
        }
        if (abs(abs((float) $dataCae['total']) - abs((float) $consulta['imp_total'])) > self::TOLERANCIA) {
            return 'importe distinto';
        }

        $fechaLocal = self::digitos($dataCae['fechacomprobante'] ?? '');
        $fechaArca = self::digitos($consulta['cbte_fch'] ?? '');
        if ($fechaLocal === '' || $fechaLocal !== $fechaArca) {
            return 'fecha distinta';
        }

        $tipoLocal = (int) ($dataCae['tipodoc'] ?? self::DOC_CONSUMIDOR_FINAL);
        $tipoArca = (int) ($consulta['doc_tipo'] ?? self::DOC_CONSUMIDOR_FINAL);
        $numeroLocal = (int) self::digitos($dataCae['numerodocumento'] ?? '');
        $numeroArca = (int) self::digitos($consulta['doc_nro'] ?? '');
        if ($tipoLocal !== $tipoArca || $numeroLocal !== $numeroArca) {
            return 'receptor distinto';
        }

        return null;
    }

    private static function digitos(mixed $valor): string
    {
        return preg_replace('/\D+/', '', (string) $valor) ?? '';
    }
}
