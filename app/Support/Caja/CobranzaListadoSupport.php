<?php

declare(strict_types=1);

namespace App\Support\Caja;

use App\Support\Ventas\VentasListadoEtiquetasSupport;

/**
 * Helpers de listado de cobranzas (cierres de subtotal por reparto, Bierzo).
 */
final class CobranzaListadoSupport
{
    /** Abreviatura COA = cobro anticipado. */
    public const ABREV_ANTICIPO = 'COA';

    /** Abreviatura COB = cobranza. */
    public const ABREV_COBRANZA = 'COB';

    public static function abreviaturaTipo(object $cobranza): string
    {
        return strtoupper(trim((string) ($cobranza->abreviaturatipotransaccion_caja ?? '')));
    }

    public static function nombreTipo(object $cobranza): string
    {
        $nombre = trim((string) ($cobranza->nombretipotransaccion_caja ?? ''));
        if ($nombre !== '') {
            return $nombre;
        }

        return match (self::abreviaturaTipo($cobranza)) {
            self::ABREV_ANTICIPO => 'Cobro anticipado',
            self::ABREV_COBRANZA => 'Cobranza',
            default => '',
        };
    }

    public static function esAnticipo(object $cobranza): bool
    {
        return self::abreviaturaTipo($cobranza) === self::ABREV_ANTICIPO;
    }

    public static function claveReparto(object $cobranza): string
    {
        return (string) ((int) ($cobranza->transporte_id ?? 0));
    }

    /**
     * @param  \Illuminate\Support\Collection<string, object>|array<string, object>  $totalesPorReparto
     */
    public static function metaReparto(object $cobranza, $totalesPorReparto): ?object
    {
        $meta = $totalesPorReparto[self::claveReparto($cobranza)] ?? null;

        return $meta !== null ? (object) $meta : null;
    }

    /**
     * @param  \Illuminate\Support\Collection<string, object>|array<string, object>  $totalesPorReparto
     */
    public static function esCierreReparto(object $cobranza, $totalesPorReparto): bool
    {
        $meta = self::metaReparto($cobranza, $totalesPorReparto);
        if ($meta === null) {
            return false;
        }

        $id = (int) ($cobranza->id ?? 0);

        return $id > 0 && $id === (int) ($meta->ultimo_cobranza_id ?? 0);
    }

    public static function etiquetaSubtotalReparto(object $meta): string
    {
        $codigo = trim((string) ($meta->codigotransporte ?? ''));
        $nombre = trim((string) ($meta->nombretransporte ?? ''));
        $cantidad = (int) ($meta->cantidad_comprobantes ?? 0);

        $reparto = trim($codigo.($nombre !== '' ? ' '.$nombre : ''));
        if ($reparto === '') {
            $reparto = VentasListadoEtiquetasSupport::sinTransporte();
        }

        $compTxt = $cantidad === 1 ? '1 cobranza' : $cantidad.' cobranzas';
        $etiqueta = VentasListadoEtiquetasSupport::etiquetaTransporte();

        return $etiqueta.' '.$reparto.' — '.$compTxt;
    }
}
