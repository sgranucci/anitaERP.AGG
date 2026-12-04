<?php

declare(strict_types=1);

namespace App\Support\Contable\IngresosBrutos;

/**
 * Desde el 1/10/2026 las retenciones y percepciones de IIBB se graban en el ERP.
 * Anita (retibrmov / venibr) no tiene movimientos nuevos: consultarla en esos
 * períodos solo demora el listado.
 */
final class IngresosBrutosFuenteDatosSupport
{
    public const ERP_DESDE = '2026-10-01';

    /**
     * Rango a leer en Anita, o null si el período cae entero en el ERP.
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

    private static function esFecha(string $valor): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor);
    }
}
