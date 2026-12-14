<?php

namespace App\Support\Sueldos;

/**
 * Destino al crear una corrida:
 * - corridas: empresas extra (además de la actual) donde se copia la cabecera
 * - novedades: otras empresas del grupo adonde se copian las novedades del período
 */
final class LiquidacionReplicaDestino
{
    public const SOLO_ACTUAL = 'actual';

    public const ELEGIR = 'elegir';

    /**
     * @param  list<int>  $grupoIds  empresas del grupo (asignadas al usuario)
     * @param  list<int>  $elegidas  empresas marcadas para replicar la corrida
     * @param  list<int>|null  $elegidasNovedades  null = todas las otras del grupo
     * @return array{corridas: list<int>, novedades: list<int>}
     */
    public static function resolver(
        string $modo,
        int $empresaActual,
        array $grupoIds,
        array $elegidas,
        bool $replicarNovedades,
        ?array $elegidasNovedades = null
    ): array {
        $grupo = self::limpiar($grupoIds, $empresaActual);
        $permitidas = $grupo !== [] ? $grupo : self::limpiar($elegidas, $empresaActual);
        $elegidasLimpias = array_values(array_intersect(self::limpiar($elegidas, $empresaActual), $permitidas));

        $corridas = $modo === self::ELEGIR ? $elegidasLimpias : [];
        if (! $replicarNovedades) {
            $novedades = [];
        } elseif ($elegidasNovedades === null) {
            $novedades = $grupo !== [] ? $grupo : $permitidas;
        } else {
            $base = $grupo !== [] ? $grupo : self::limpiar($elegidasNovedades, $empresaActual);
            $novedades = array_values(array_intersect(self::limpiar($elegidasNovedades, $empresaActual), $base));
        }

        return [
            'corridas' => $corridas,
            'novedades' => $novedades,
        ];
    }

    /**
     * @param  list<int|string>  $ids
     * @return list<int>
     */
    private static function limpiar(array $ids, int $excluir): array
    {
        $out = [];
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id <= 0 || $id === $excluir || isset($out[$id])) {
                continue;
            }
            $out[$id] = $id;
        }

        return array_values($out);
    }
}
