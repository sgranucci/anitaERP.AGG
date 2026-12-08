<?php

namespace App\Support\Caja;

/**
 * Planifica qué cheques van en cada mes de una fila (proveedor) del programa de pagos.
 *
 * Evalúa la fila entera, no mes por mes: si ningún paquete del mes cuadra con lo
 * programado, toma el más cercano y la diferencia pasa al mes siguiente (o se
 * descuenta si el cheque se pasó). Lo que queda sin cheque al final se paga en
 * efectivo / transferencia y se busca dejarlo por debajo del tope configurado.
 * La suma de cheques nunca supera el neto de la fila en más que el tope de anticipo.
 *
 * Búsqueda en haz sobre las etapas (meses) con paquetes candidatos de 1, 2 o más
 * cheques alrededor de lo que falta. No lee ni graba la base.
 */
final class ProgramaPagoChequesPlanificadorSupport
{
    /** Planes parciales que se conservan entre un mes y el siguiente. */
    private const ANCHO_HAZ = 10;

    /** Paquetes por debajo y por encima de lo que falta que se prueban en cada mes. */
    private const CANDIDATOS_POR_LADO = 5;

    /** Cheques grandes que se fijan antes de completar con 1 o 2 cheques. */
    private const MAX_PREFIJO = 15;

    /*
     * Costos relativos (en pesos equivalentes) para comparar planes.
     * Corrimiento: diferir $1.000.000 al mes siguiente "cuesta" como $20.000 en efectivo.
     */
    private const PESO_DIFERIDO = 0.02;

    private const PESO_ADELANTADO = 0.05;

    private const PESO_EFECTIVO_EXCEDIDO = 5.0;

    private const PESO_ANTICIPO = 1.5;

    private const PESO_POSTERIOR = 0.03;

    private const COSTO_CHEQUE = 500.0;

    private const COSTO_CHEQUE_POSTERIOR = 2000.0;

    /**
     * @param  list<array{clave:string, objetivo:float, pool:list<array<string, mixed>>, posterior?:bool}>  $etapas  en orden cronológico
     * @return array{
     *   por_etapa: array<int, list<array<string, mixed>>>,
     *   objetivo: float,
     *   pagado: float,
     *   remanente: float,
     *   costo: float
     * }
     */
    public static function planificarLinea(array $etapas, float $anticipoMaximo, float $efectivoMaximo): array
    {
        $etapas = array_values($etapas);
        $anticipoC = self::centavos($anticipoMaximo);
        $efectivoC = self::centavos($efectivoMaximo);
        $totalC = 0;
        foreach ($etapas as $etapa) {
            $totalC += self::centavos((float) $etapa['objetivo']);
        }
        if ($etapas === [] || $totalC <= 0) {
            return [
                'por_etapa' => [],
                'objetivo' => round($totalC / 100, 2),
                'pagado' => 0.0,
                'remanente' => round($totalC / 100, 2),
                'costo' => 0.0,
            ];
        }

        $techoC = $totalC + $anticipoC;
        $ultimaIdx = count($etapas) - 1;
        $acumC = 0;
        $estados = [['pagado' => 0, 'costo' => 0.0, 'orden' => 0.0, 'elegidos' => []]];

        foreach ($etapas as $i => $etapa) {
            $acumC += self::centavos((float) $etapa['objetivo']);
            $ultima = $i === $ultimaIdx;
            $posterior = ! empty($etapa['posterior']);
            $pool = self::prepararPool($etapa['pool'] ?? []);
            $costoCheque = $posterior ? self::COSTO_CHEQUE_POSTERIOR : self::COSTO_CHEQUE;
            $memo = [];
            $siguientes = [];

            foreach ($estados as $estado) {
                $faltaC = $acumC - $estado['pagado'];
                $libreC = $techoC - $estado['pagado'];
                $clave = $faltaC.'|'.$libreC;
                if (! isset($memo[$clave])) {
                    $memo[$clave] = self::candidatos(max(0, $faltaC), $libreC, $pool);
                }

                foreach ($memo[$clave] as $cand) {
                    $pagado = $estado['pagado'] + $cand['suma'];
                    $desvioC = $acumC - $pagado;
                    $costo = $estado['costo'] + count($cand['cheques']) * $costoCheque;
                    if ($posterior) {
                        $costo += $cand['suma'] / 100 * self::PESO_POSTERIOR;
                    }
                    $costo += $ultima
                        ? self::costoRemanente($desvioC, $efectivoC)
                        : self::costoCorrimiento($desvioC);

                    $elegidos = $estado['elegidos'];
                    if ($cand['cheques'] !== []) {
                        $elegidos[$i] = $cand['cheques'];
                    }
                    $siguientes[] = [
                        'pagado' => $pagado,
                        'costo' => $costo,
                        // Un desvío abierto todavía hay que resolverlo en los meses que siguen.
                        'orden' => $ultima ? $costo : $costo + abs($desvioC) / 100 * 0.1,
                        'elegidos' => $elegidos,
                    ];
                }
            }

            $estados = self::podar($siguientes);
        }

        $mejor = $estados[0];
        $porEtapa = [];
        foreach ($mejor['elegidos'] as $i => $cheques) {
            $porEtapa[$i] = array_map(static function (array $ch): array {
                unset($ch['c']);

                return $ch;
            }, $cheques);
        }

        return [
            'por_etapa' => $porEtapa,
            'objetivo' => round($totalC / 100, 2),
            'pagado' => round($mejor['pagado'] / 100, 2),
            'remanente' => round(($totalC - $mejor['pagado']) / 100, 2),
            'costo' => round($mejor['costo'], 2),
        ];
    }

    /**
     * Paquetes de cheques alrededor de lo que falta, sin pasar lo libre.
     * Siempre incluye el paquete vacío (diferir todo al mes siguiente).
     *
     * Fija de a uno los cheques más grandes que entran en lo que falta y, en cada paso,
     * completa con el mejor cheque o par de cheques por debajo y por encima.
     *
     * @param  list<array<string, mixed>>  $pool  ordenado de mayor a menor, con 'c' en centavos
     * @return list<array{suma:int, cheques:list<array<string, mixed>>}>
     */
    private static function candidatos(int $faltaC, int $libreC, array $pool): array
    {
        $vacio = ['suma' => 0, 'cheques' => []];
        $desc = [];
        foreach ($pool as $i => $ch) {
            if ($ch['c'] <= $libreC) {
                $desc[] = $i;
            }
        }
        if ($desc === []) {
            return [$vacio];
        }
        $montos = [];
        foreach ($desc as $i) {
            $montos[$i] = $pool[$i]['c'];
        }
        $asc = array_reverse($desc);

        /** @var array<string, array{suma:int, idx:list<int>}> $paquetes */
        $paquetes = [];
        $agregar = static function (array $idx, int $suma) use (&$paquetes, $libreC): void {
            if ($suma <= 0 || $suma > $libreC) {
                return;
            }
            sort($idx);
            $paquetes[implode(',', $idx)] = ['suma' => $suma, 'idx' => $idx];
        };

        $prefijo = [];
        $usados = [];
        $sumaP = 0;
        for ($k = 0; $k <= self::MAX_PREFIJO; $k++) {
            $resto = $faltaC - $sumaP;
            $libre = $libreC - $sumaP;

            // Un cheque: el mayor que no se pasa y el menor que se pasa.
            $abajo = null;
            $arriba = null;
            foreach ($asc as $i) {
                if (isset($usados[$i])) {
                    continue;
                }
                $m = $montos[$i];
                if ($m > $libre) {
                    break;
                }
                if ($m <= $resto) {
                    $abajo = $i;
                } elseif ($arriba === null) {
                    $arriba = $i;
                }
            }
            foreach ([$abajo, $arriba] as $i) {
                if ($i !== null) {
                    $agregar([...$prefijo, $i], $sumaP + $montos[$i]);
                }
            }

            // Dos cheques: dos punteros sobre la lista ascendente.
            $lo = 0;
            $hi = count($asc) - 1;
            $parAbajo = null;
            $parArriba = null;
            $sAbajo = -1;
            $sArriba = PHP_INT_MAX;
            while ($lo < $hi) {
                $a = $asc[$lo];
                if (isset($usados[$a])) {
                    $lo++;

                    continue;
                }
                $b = $asc[$hi];
                if (isset($usados[$b]) || $montos[$b] > $libre) {
                    $hi--;

                    continue;
                }
                $s = $montos[$a] + $montos[$b];
                if ($s <= $resto) {
                    if ($s > $sAbajo) {
                        $sAbajo = $s;
                        $parAbajo = [$a, $b];
                    }
                    $lo++;
                } else {
                    if ($s <= $libre && $s < $sArriba) {
                        $sArriba = $s;
                        $parArriba = [$a, $b];
                    }
                    $hi--;
                }
            }
            if ($parAbajo !== null) {
                $agregar([...$prefijo, ...$parAbajo], $sumaP + $sAbajo);
            }
            if ($parArriba !== null) {
                $agregar([...$prefijo, ...$parArriba], $sumaP + $sArriba);
            }
            if ($prefijo !== []) {
                $agregar($prefijo, $sumaP);
            }

            $siguiente = null;
            foreach ($desc as $i) {
                if (! isset($usados[$i]) && $montos[$i] <= $resto) {
                    $siguiente = $i;
                    break;
                }
            }
            if ($siguiente === null) {
                break;
            }
            $prefijo[] = $siguiente;
            $usados[$siguiente] = true;
            $sumaP += $montos[$siguiente];
        }

        $abajo = [];
        $arriba = [];
        foreach ($paquetes as $p) {
            $p['dist'] = abs($faltaC - $p['suma']);
            if ($p['suma'] <= $faltaC) {
                $abajo[] = $p;
            } else {
                $arriba[] = $p;
            }
        }
        $cmp = static fn ($a, $b) => [$a['dist'], count($a['idx'])] <=> [$b['dist'], count($b['idx'])];
        usort($abajo, $cmp);
        usort($arriba, $cmp);

        $out = [$vacio];
        foreach (array_merge(
            array_slice($abajo, 0, self::CANDIDATOS_POR_LADO),
            array_slice($arriba, 0, self::CANDIDATOS_POR_LADO)
        ) as $p) {
            $out[] = [
                'suma' => $p['suma'],
                'cheques' => array_map(static fn (int $i) => $pool[$i], $p['idx']),
            ];
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $estados
     * @return list<array<string, mixed>>
     */
    private static function podar(array $estados): array
    {
        $porPagado = [];
        foreach ($estados as $estado) {
            $k = $estado['pagado'];
            if (! isset($porPagado[$k]) || $estado['orden'] < $porPagado[$k]['orden']) {
                $porPagado[$k] = $estado;
            }
        }
        $lista = array_values($porPagado);
        usort($lista, static fn ($a, $b) => $a['orden'] <=> $b['orden']);

        return array_slice($lista, 0, self::ANCHO_HAZ);
    }

    private static function costoCorrimiento(int $desvioC): float
    {
        return $desvioC >= 0
            ? $desvioC / 100 * self::PESO_DIFERIDO
            : -$desvioC / 100 * self::PESO_ADELANTADO;
    }

    /**
     * Remanente > 0: efectivo / transferencia. Remanente < 0: anticipo (ya acotado por el techo).
     */
    private static function costoRemanente(int $remanenteC, int $efectivoC): float
    {
        if ($remanenteC < 0) {
            return -$remanenteC / 100 * self::PESO_ANTICIPO;
        }

        return $remanenteC / 100 + max(0, $remanenteC - $efectivoC) / 100 * self::PESO_EFECTIVO_EXCEDIDO;
    }

    /**
     * @param  list<array<string, mixed>>  $pool
     * @return list<array<string, mixed>>
     */
    private static function prepararPool(array $pool): array
    {
        $out = [];
        foreach ($pool as $ch) {
            $c = self::centavos((float) $ch['monto']);
            if ($c > 0) {
                $ch['c'] = $c;
                $out[] = $ch;
            }
        }
        usort($out, static fn ($a, $b) => [$b['c'], $a['id']] <=> [$a['c'], $b['id']]);

        return $out;
    }

    private static function centavos(float $importe): int
    {
        return (int) round($importe * 100);
    }
}
