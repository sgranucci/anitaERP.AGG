<?php

namespace App\Support\Sueldos;

use App\ApiAnita;
use RuntimeException;

/**
 * Lee infohab de Anita (sueldos) para clasificar conceptos por rango de código.
 */
final class AnitaInfohabRangosSupport
{
    private static ?AnitaInfohabRangos $cache = null;

    public static function olvidarCache(): void
    {
        self::$cache = null;
    }

    public static function actual(): AnitaInfohabRangos
    {
        if (self::$cache instanceof AnitaInfohabRangos) {
            return self::$cache;
        }

        self::$cache = self::leerDesdeAnita();

        return self::$cache;
    }

    public static function leerDesdeAnita(): AnitaInfohabRangos
    {
        $api = new ApiAnita;
        $parsed = ApiAnita::parsearRespuestaLista($api->apiCall([
            'acc' => 'list',
            'sistema' => 'sueldos',
            'tabla' => 'infohab',
            'campos' => 'inf_phab, inf_uhab, inf_pret, inf_uret, inf_pasi, inf_uasi, inf_papo, inf_uapo',
        ]));

        if (! empty($parsed['error_lectura'])) {
            throw new RuntimeException('No se pudo leer infohab de Anita: '.$parsed['error_lectura']);
        }

        $fila = $parsed['filas'][0] ?? null;
        if ($fila === null) {
            throw new RuntimeException('Anita infohab no devolvió filas.');
        }

        $rangos = new AnitaInfohabRangos(
            (int) ($fila->inf_phab ?? 0),
            (int) ($fila->inf_uhab ?? 0),
            (int) ($fila->inf_pret ?? 0),
            (int) ($fila->inf_uret ?? 0),
            (int) ($fila->inf_pasi ?? 0),
            (int) ($fila->inf_uasi ?? 0),
            (int) ($fila->inf_papo ?? 0),
            (int) ($fila->inf_uapo ?? 0),
        );

        self::assertRangosValidos($rangos);

        return $rangos;
    }

    public static function assertRangosValidos(AnitaInfohabRangos $rangos): void
    {
        if ($rangos->phab <= 0 || $rangos->uhab < $rangos->phab) {
            throw new RuntimeException('infohab: rango de haberes inválido.');
        }
        if ($rangos->pret <= 0 || $rangos->uret < $rangos->pret) {
            throw new RuntimeException('infohab: rango de retenciones inválido.');
        }
        if ($rangos->pasi <= 0 || $rangos->uasi < $rangos->pasi) {
            throw new RuntimeException('infohab: rango de asignaciones inválido.');
        }
        if ($rangos->papo <= 0 || $rangos->uapo < $rangos->papo) {
            throw new RuntimeException('infohab: rango papo–uapo inválido.');
        }
    }
}
