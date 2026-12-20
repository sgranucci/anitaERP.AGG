<?php

namespace App\Support\Contable;

use Illuminate\Support\Facades\DB;

/**
 * Ventanas mensuales y tipos de asiento para lecturas de mayor / SyS / definible.
 * Un rango largo se parte por mes para que cada SELECT quede bajo el umbral de slow query.
 */
class AsientoMovimientoVentanaSupport
{
    /** @var array<string, int>|null abreviatura en mayúsculas => id */
    private static ?array $idsPorAbreviatura = null;

    /**
     * @return list<array{0: string, 1: string}>
     */
    public static function ventanasMensuales(string $fechaDesde, string $fechaHasta): array
    {
        $desde = substr($fechaDesde, 0, 10);
        $hasta = substr($fechaHasta, 0, 10);
        if ($desde === '' || $hasta === '' || $hasta < $desde) {
            return [];
        }

        $out = [];
        $cursor = substr($desde, 0, 8).'01';
        while ($cursor <= $hasta) {
            $mesHasta = date('Y-m-t', strtotime($cursor));
            $out[] = [
                $desde > $cursor ? $desde : $cursor,
                $hasta < $mesHasta ? $hasta : $mesHasta,
            ];
            $cursor = date('Y-m-d', strtotime($cursor.' +1 month'));
        }

        return $out;
    }

    public static function esMesCompleto(string $fechaDesde, string $fechaHasta): bool
    {
        $desde = substr($fechaDesde, 0, 10);
        $hasta = substr($fechaHasta, 0, 10);
        if (strlen($desde) < 10 || strlen($hasta) < 10) {
            return false;
        }

        return substr($desde, 8, 2) === '01'
            && $hasta === date('Y-m-t', strtotime($desde))
            && substr($desde, 0, 7) === substr($hasta, 0, 7);
    }

    public static function rangoMesesCompletos(string $fechaDesde, string $fechaHasta): bool
    {
        $ventanas = self::ventanasMensuales($fechaDesde, $fechaHasta);
        if ($ventanas === []) {
            return false;
        }
        foreach ($ventanas as [$desde, $hasta]) {
            if (! self::esMesCompleto($desde, $hasta)) {
                return false;
            }
        }

        return true;
    }

    public static function anioMesDesdeFecha(string $fechaYmd): int
    {
        $fecha = substr($fechaYmd, 0, 10);
        if (strlen($fecha) < 7) {
            return 0;
        }

        return ((int) substr($fecha, 0, 4)) * 100 + (int) substr($fecha, 5, 2);
    }

    public static function primerDiaAnioMes(int $anioMes): string
    {
        $anio = intdiv($anioMes, 100);
        $mes = $anioMes % 100;

        return sprintf('%04d-%02d-01', $anio, $mes);
    }

    /**
     * @param  list<string>  $abreviaturas
     * @return list<int>
     */
    public static function idsTipoPorAbreviaturas(array $abreviaturas): array
    {
        if ($abreviaturas === []) {
            return [];
        }
        self::cargarTipos();
        $ids = [];
        foreach ($abreviaturas as $abrev) {
            $key = strtoupper(trim($abrev));
            if ($key !== '' && isset(self::$idsPorAbreviatura[$key])) {
                $ids[] = self::$idsPorAbreviatura[$key];
            }
        }

        return array_values(array_unique($ids));
    }

    private static function cargarTipos(): void
    {
        if (self::$idsPorAbreviatura !== null) {
            return;
        }
        self::$idsPorAbreviatura = [];
        foreach (DB::table('tipoasiento')->get(['id', 'abreviatura']) as $row) {
            $key = strtoupper(trim((string) $row->abreviatura));
            if ($key !== '') {
                self::$idsPorAbreviatura[$key] = (int) $row->id;
            }
        }
    }
}
