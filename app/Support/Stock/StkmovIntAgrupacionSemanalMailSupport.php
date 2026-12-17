<?php

namespace App\Support\Stock;

use Carbon\Carbon;

/**
 * Mail semanal El Bierzo: kilos vendidos totales x agrupación (l-stkmovint.c).
 *
 * Perfiles:
 * - jueves 05:00 → jueves anterior → miércoles corriente
 * - viernes 13:00 → lunes → viernes de la semana en curso
 *
 * Destinatarios iniciales: Roberto, Mario, Fernando Pascua, Maxi.
 */
final class StkmovIntAgrupacionSemanalMailSupport
{
    public const MODULO = 'stock';

    public const PERFIL_JUEVES = 'jueves';

    public const PERFIL_VIERNES = 'viernes';

    public const CODIGO_AVISO = 'stkmov_int_agrupacion_semanal';

    public const CODIGO_AVISO_VIERNES = 'stkmov_int_agrupacion_semanal_viernes';

    public const HORA_CRON = '05:00';

    public const HORA_CRON_VIERNES = '13:00';

    /** Solo jueves (4). */
    public const DIAS_CRON = '4';

    /** Solo viernes (5). */
    public const DIAS_CRON_VIERNES = '5';

    /** @var list<string> */
    public const EMAILS_DEFAULT = [
        'robertof@elbierzo.com.ar',
        'mariom@elbierzo.com.ar',
        'fernandop@elbierzo.com.ar',
        'maximilianot@elbierzo.com.ar',
    ];

    public const NOMBRE_AVISO = 'Kilos vendidos totales semanal (l-stkmovint x agrupación)';

    public const NOMBRE_AVISO_VIERNES = 'Kilos vendidos totales semana en curso (l-stkmovint x agrupación)';

    public const DESCRIPCION_AVISO = 'Jueves 05:00: Excel x agrupación G1–G6 (Villafranca + Bierzo). '
        .'Período: jueves anterior → miércoles corriente. Reemplazo del listado Anita l-stkmovint.';

    public const DESCRIPCION_AVISO_VIERNES = 'Viernes 13:00: Excel x agrupación G1–G6 (Villafranca + Bierzo). '
        .'Período: lunes → viernes de la semana en curso. Mismo informe Anita l-stkmovint.';

    public const TITULO_REPORTE = 'INFORME SEMANAL — Kilos vendidos totales por agrupación (Anita l-stkmovint)';

    public const TITULO_REPORTE_VIERNES = 'INFORME SEMANA EN CURSO (LUNES A VIERNES) — Kilos vendidos totales por agrupación (Anita l-stkmovint)';

    /**
     * @return array{
     *   perfil: string,
     *   codigo_aviso: string,
     *   titulo: string,
     *   etiqueta_emision: string,
     *   etiqueta_desde: string,
     *   etiqueta_hasta: string,
     *   prefijo_archivo: string,
     *   asunto_corto: string
     * }
     */
    public static function metaPerfil(string $perfil): array
    {
        $perfil = self::normalizarPerfil($perfil);
        if ($perfil === self::PERFIL_VIERNES) {
            return [
                'perfil' => self::PERFIL_VIERNES,
                'codigo_aviso' => self::CODIGO_AVISO_VIERNES,
                'titulo' => self::TITULO_REPORTE_VIERNES,
                'etiqueta_emision' => 'Emisión (viernes)',
                'etiqueta_desde' => 'lunes',
                'etiqueta_hasta' => 'viernes',
                'prefijo_archivo' => 'informe_semana_en_curso_kilos_vendidos_agrupacion',
                'asunto_corto' => 'INFORME SEMANA EN CURSO (LUNES A VIERNES) — Kilos vendidos totales por agrupación',
            ];
        }

        return [
            'perfil' => self::PERFIL_JUEVES,
            'codigo_aviso' => self::CODIGO_AVISO,
            'titulo' => self::TITULO_REPORTE,
            'etiqueta_emision' => 'Emisión (jueves)',
            'etiqueta_desde' => 'jueves',
            'etiqueta_hasta' => 'miércoles',
            'prefijo_archivo' => 'informe_semanal_kilos_vendidos_agrupacion',
            'asunto_corto' => 'INFORME SEMANAL — Kilos vendidos totales por agrupación',
        ];
    }

    public static function normalizarPerfil(?string $perfil): string
    {
        $perfil = strtolower(trim((string) $perfil));
        if ($perfil === self::PERFIL_VIERNES) {
            return self::PERFIL_VIERNES;
        }

        return self::PERFIL_JUEVES;
    }

    /**
     * @return array{emision: string, fecha_desde: string, fecha_hasta: string}
     */
    public static function rangoDesdeEmision(?string $emisionYmd = null, string $perfil = self::PERFIL_JUEVES): array
    {
        $perfil = self::normalizarPerfil($perfil);
        if ($perfil === self::PERFIL_VIERNES) {
            $emision = self::viernesEmision($emisionYmd);
            $desde = $emision->copy()->startOfWeek(Carbon::MONDAY);
            $hasta = $emision->copy();

            return [
                'emision' => $emision->toDateString(),
                'fecha_desde' => $desde->toDateString(),
                'fecha_hasta' => $hasta->toDateString(),
            ];
        }

        $emision = self::juevesEmision($emisionYmd);
        $desde = $emision->copy()->subDays(7);
        $hasta = $emision->copy()->subDay();

        return [
            'emision' => $emision->toDateString(),
            'fecha_desde' => $desde->toDateString(),
            'fecha_hasta' => $hasta->toDateString(),
        ];
    }

    public static function subtituloPeriodo(
        string $fechaDesde,
        string $fechaHasta,
        float $dtoCobro = 5.0,
        string $perfil = self::PERFIL_JUEVES,
    ): string {
        $meta = self::metaPerfil($perfil);
        $desdeTxt = Carbon::parse($fechaDesde)->format('d/m/Y');
        $hastaTxt = Carbon::parse($fechaHasta)->format('d/m/Y');

        return sprintf(
            'Período: %s %s al %s %s · Villafranca + Bierzo · agrupaciones G1–G6 · '
            .'comprobantes de ventas · totales solamente · dto. x cobranza %s%%',
            $meta['etiqueta_desde'],
            $desdeTxt,
            $meta['etiqueta_hasta'],
            $hastaTxt,
            number_format($dtoCobro, 2, ',', '.')
        );
    }

    public static function juevesEmision(?string $emisionYmd = null): Carbon
    {
        $ref = self::fechaReferencia($emisionYmd);
        if ($ref->dayOfWeek !== Carbon::THURSDAY) {
            $ref = $ref->previous(Carbon::THURSDAY);
        }

        return $ref;
    }

    public static function viernesEmision(?string $emisionYmd = null): Carbon
    {
        $ref = self::fechaReferencia($emisionYmd);
        if ($ref->dayOfWeek !== Carbon::FRIDAY) {
            // Si aún no es viernes (ej. jueves), tomar el viernes de esta semana.
            if ($ref->dayOfWeekIso < Carbon::FRIDAY) {
                $ref = $ref->next(Carbon::FRIDAY);
            } else {
                $ref = $ref->previous(Carbon::FRIDAY);
            }
        }

        return $ref;
    }

    private static function fechaReferencia(?string $emisionYmd): Carbon
    {
        return $emisionYmd && preg_match('/^\d{4}-\d{2}-\d{2}$/', $emisionYmd)
            ? Carbon::parse($emisionYmd)->startOfDay()
            : Carbon::today()->startOfDay();
    }
}
