<?php

namespace App\Support\Stock;

use Carbon\Carbon;

/**
 * Mail semanal El Bierzo: kilos vendidos totales x agrupación (l-stkmovint.c).
 *
 * Jueves 05:00 — rango: jueves de la semana anterior → miércoles de la corriente.
 * Excel adjunto; destinatarios iniciales: Roberto, Mario, Fernando Pascua, Maxi.
 */
final class StkmovIntAgrupacionSemanalMailSupport
{
    public const MODULO = 'stock';

    public const CODIGO_AVISO = 'stkmov_int_agrupacion_semanal';

    public const HORA_CRON = '05:00';

    /** Solo jueves (4). */
    public const DIAS_CRON = '4';

    /** @var list<string> */
    public const EMAILS_DEFAULT = [
        'robertof@elbierzo.com.ar',
        'mariom@elbierzo.com.ar',
        'fernandop@elbierzo.com.ar',
        'maximilianot@elbierzo.com.ar',
    ];

    public const NOMBRE_AVISO = 'Kilos vendidos totales semanal (l-stkmovint x agrupación)';

    public const DESCRIPCION_AVISO = 'Jueves 05:00: Excel x agrupación G1–G6 (Villafranca + Bierzo). '
        .'Período: jueves anterior → miércoles corriente. Reemplazo del listado Anita l-stkmovint.';

    /** Título visible en Excel y mail (qué informe es). */
    public const TITULO_REPORTE = 'INFORME SEMANAL — Kilos vendidos totales por agrupación (Anita l-stkmovint)';

    /**
     * @return array{emision: string, fecha_desde: string, fecha_hasta: string}
     */
    public static function rangoDesdeEmision(?string $emisionYmd = null): array
    {
        $emision = self::juevesEmision($emisionYmd);
        $desde = $emision->copy()->subDays(7);
        $hasta = $emision->copy()->subDay();

        return [
            'emision' => $emision->toDateString(),
            'fecha_desde' => $desde->toDateString(),
            'fecha_hasta' => $hasta->toDateString(),
        ];
    }

    public static function subtituloPeriodo(string $fechaDesde, string $fechaHasta, float $dtoCobro = 5.0): string
    {
        $desdeTxt = Carbon::parse($fechaDesde)->format('d/m/Y');
        $hastaTxt = Carbon::parse($fechaHasta)->format('d/m/Y');

        return sprintf(
            'Período: jueves %s al miércoles %s · Villafranca + Bierzo · agrupaciones G1–G6 · '
            .'comprobantes de ventas · totales solamente · dto. x cobranza %s%%',
            $desdeTxt,
            $hastaTxt,
            number_format($dtoCobro, 2, ',', '.')
        );
    }

    public static function juevesEmision(?string $emisionYmd = null): Carbon
    {
        $ref = $emisionYmd && preg_match('/^\d{4}-\d{2}-\d{2}$/', $emisionYmd)
            ? Carbon::parse($emisionYmd)->startOfDay()
            : Carbon::today()->startOfDay();

        if ($ref->dayOfWeek !== Carbon::THURSDAY) {
            $ref = $ref->previous(Carbon::THURSDAY);
        }

        return $ref;
    }
}
