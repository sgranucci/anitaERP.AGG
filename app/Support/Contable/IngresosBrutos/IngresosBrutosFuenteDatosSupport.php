<?php

declare(strict_types=1);

namespace App\Support\Contable\IngresosBrutos;

/**
 * Desde el 1/10/2026 las retenciones y percepciones de IIBB se graban en el ERP.
 * El listado prefiere el ERP; si el período es solo-ERP y el ERP viene vacío
 * (o faltan comprobantes), se consulta Anita (venibr / retibrmov / retibmov) como fallback.
 */
final class IngresosBrutosFuenteDatosSupport
{
    public const ERP_DESDE = '2026-10-01';

    /**
     * Tramo preferido de Anita antes del corte, o null si el período cae entero en el ERP.
     * Si el rango cruza el corte, Anita llega solo hasta el 30/09/2026.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function tramoAnita(string $fechaDesde, string $fechaHasta): ?array
    {
        $desde = substr(trim($fechaDesde), 0, 10);
        $hasta = substr(trim($fechaHasta), 0, 10);
        if (! self::esFecha($desde) || ! self::esFecha($hasta) || $hasta < $desde) {
            return [$fechaDesde, $fechaHasta];
        }
        if ($desde >= self::ERP_DESDE) {
            return null;
        }
        if ($hasta >= self::ERP_DESDE) {
            $hasta = date('Y-m-d', strtotime(self::ERP_DESDE.' -1 day'));
        }

        return [$desde, $hasta];
    }

    /**
     * Rango a consultar en Anita cuando el ERP no alcanza (fallback post-corte).
     *
     * @return array{0: string, 1: string}
     */
    public static function tramoAnitaFallback(string $fechaDesde, string $fechaHasta): array
    {
        $desde = substr(trim($fechaDesde), 0, 10);
        $hasta = substr(trim($fechaHasta), 0, 10);
        if (! self::esFecha($desde) || ! self::esFecha($hasta) || $hasta < $desde) {
            return [$fechaDesde, $fechaHasta];
        }

        return [$desde, $hasta];
    }

    public static function prefiereErp(string $fechaDesde): bool
    {
        $desde = substr(trim($fechaDesde), 0, 10);

        return self::esFecha($desde) && $desde >= self::ERP_DESDE;
    }

    private static function esFecha(string $valor): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor);
    }
}
