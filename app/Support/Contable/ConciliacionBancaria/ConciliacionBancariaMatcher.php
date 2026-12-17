<?php

namespace App\Support\Contable\ConciliacionBancaria;

final class ConciliacionBancariaMatcher
{
    /**
     * @param  list<array<string, mixed>>  $contables
     * @param  list<array<string, mixed>>  $banco
     * @param  array<string, true>  $hashesContablesConciliados
     * @param  array<string, true>  $hashesBancoConciliados
     * @return array{
     *   pares: list<array{contable: array<string,mixed>, banco: array<string,mixed>, score: int}>,
     *   grupos: list<array{contables: list<array<string,mixed>>, bancos: list<array<string,mixed>>, score: int}>,
     *   contables_pendientes: list<array<string,mixed>>,
     *   banco_pendientes: list<array<string,mixed>>
     * }
     */
    public static function emparejar(
        array $contables,
        array $banco,
        array $hashesContablesConciliados = [],
        array $hashesBancoConciliados = [],
    ): array {
        $tolerancia = ConciliacionBancariaReglasSupport::toleranciaImporte();
        $diasTol = ConciliacionBancariaReglasSupport::diasToleranciaFecha();

        [$contablesLibres, $bancoLibre] = self::filtrarLibres(
            $contables,
            $banco,
            $hashesContablesConciliados,
            $hashesBancoConciliados,
        );

        $pares = [];
        $grupos = [];
        $usadosCont = [];
        $usadosBanco = [];

        self::emparejarPorReferenciaFuerte(
            $contablesLibres,
            $bancoLibre,
            $tolerancia,
            $diasTol,
            $pares,
            $usadosCont,
            $usadosBanco,
        );

        self::emparejarPorImporteYFecha(
            $contablesLibres,
            $bancoLibre,
            $tolerancia,
            $diasTol,
            $pares,
            $usadosCont,
            $usadosBanco,
        );

        // Pasada 3: importe único en ambos lados (candidatos IA "cercanos") con ventana ampliada.
        self::emparejarPorImporteUnico(
            $contablesLibres,
            $bancoLibre,
            $tolerancia,
            $pares,
            $usadosCont,
            $usadosBanco,
        );

        if (ConciliacionBancariaReglasSupport::multiMatchAuto()) {
            self::emparejarMultiPorSuma(
                $contablesLibres,
                $bancoLibre,
                $tolerancia,
                $grupos,
                $usadosCont,
                $usadosBanco,
            );
        }

        $contPend = [];
        foreach ($contablesLibres as $ic => $c) {
            if (! isset($usadosCont[$ic])) {
                $contPend[] = $c;
            }
        }

        $bancoPend = [];
        foreach ($bancoLibre as $ib => $b) {
            if (! isset($usadosBanco[$ib])) {
                $bancoPend[] = $b;
            }
        }

        return [
            'pares' => $pares,
            'grupos' => $grupos,
            'contables_pendientes' => $contPend,
            'banco_pendientes' => $bancoPend,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $contables
     * @param  list<array<string, mixed>>  $banco
     * @param  array<string, true>  $hashesContablesConciliados
     * @param  array<string, true>  $hashesBancoConciliados
     * @return array{0: list<array<string,mixed>>, 1: list<array<string,mixed>>}
     */
    private static function filtrarLibres(
        array $contables,
        array $banco,
        array $hashesContablesConciliados,
        array $hashesBancoConciliados,
    ): array {
        $contablesLibres = [];
        foreach ($contables as $c) {
            if (ConciliacionBancariaMarcaSupport::movimientoCubierto($c, $hashesContablesConciliados)) {
                continue;
            }
            $contablesLibres[] = $c;
        }

        $bancoLibre = [];
        foreach ($banco as $b) {
            $hash = (string) ($b['hash'] ?? '');
            if ($hash !== '' && isset($hashesBancoConciliados[$hash])) {
                continue;
            }
            $bancoLibre[] = $b;
        }

        return [$contablesLibres, $bancoLibre];
    }

    /**
     * Cheque (Ch: / voucher), CUIT y referencia explícita en texto contable.
     *
     * @param  list<array<string, mixed>>  $contablesLibres
     * @param  list<array<string, mixed>>  $bancoLibre
     * @param  list<array{contable: array<string,mixed>, banco: array<string,mixed>, score: int}>  $pares
     * @param  array<int, true>  $usadosCont
     * @param  array<int, true>  $usadosBanco
     */
    private static function emparejarPorReferenciaFuerte(
        array $contablesLibres,
        array $bancoLibre,
        float $tolerancia,
        int $diasTol,
        array &$pares,
        array &$usadosCont,
        array &$usadosBanco,
    ): void {
        foreach ($contablesLibres as $ic => $c) {
            if (isset($usadosCont[$ic])) {
                continue;
            }

            $impC = ConciliacionBancariaHashSupport::importeFirmadoContable($c);
            if (abs($impC) < 0.005) {
                continue;
            }

            $tieneCheque = ConciliacionBancariaReferenciaSupport::extraerChequeContable($c) !== null;
            $tieneCuit = ConciliacionBancariaReferenciaSupport::extraerCuitContable($c) !== null;

            if (! $tieneCheque && ! $tieneCuit) {
                continue;
            }

            $mejorIb = null;
            $mejorScore = -1;

            foreach ($bancoLibre as $ib => $b) {
                if (isset($usadosBanco[$ib])) {
                    continue;
                }

                $impB = ConciliacionBancariaHashSupport::importeFirmadoBanco($b);
                if (abs($impC - $impB) > $tolerancia) {
                    continue;
                }
                if (ConciliacionBancariaReferenciaSupport::chequeNoCoincideConBanco($c, $b)) {
                    continue;
                }

                $refScore = ConciliacionBancariaReferenciaSupport::puntajeReferencia($c, $b);
                if ($refScore < 50) {
                    continue;
                }

                if (! self::fechasCompatibles($c, $b, $diasTol)) {
                    continue;
                }

                $score = 100 + $refScore;
                if ($score > $mejorScore) {
                    $mejorScore = $score;
                    $mejorIb = $ib;
                }
            }

            if ($mejorIb !== null && $mejorScore >= 150) {
                $pares[] = [
                    'contable' => $c,
                    'banco' => $bancoLibre[$mejorIb],
                    'score' => $mejorScore,
                ];
                $usadosCont[$ic] = true;
                $usadosBanco[$mejorIb] = true;
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $contablesLibres
     * @param  list<array<string, mixed>>  $bancoLibre
     * @param  list<array{contable: array<string,mixed>, banco: array<string,mixed>, score: int}>  $pares
     * @param  array<int, true>  $usadosCont
     * @param  array<int, true>  $usadosBanco
     */
    private static function emparejarPorImporteYFecha(
        array $contablesLibres,
        array $bancoLibre,
        float $tolerancia,
        int $diasTol,
        array &$pares,
        array &$usadosCont,
        array &$usadosBanco,
    ): void {
        foreach ($contablesLibres as $ic => $c) {
            if (isset($usadosCont[$ic])) {
                continue;
            }

            $impC = ConciliacionBancariaHashSupport::importeFirmadoContable($c);
            if (abs($impC) < 0.005) {
                continue;
            }

            $mejor = null;
            $mejorScore = -1;
            $mejorIb = null;

            foreach ($bancoLibre as $ib => $b) {
                if (isset($usadosBanco[$ib])) {
                    continue;
                }

                $impB = ConciliacionBancariaHashSupport::importeFirmadoBanco($b);
                if (abs($impC - $impB) > $tolerancia) {
                    continue;
                }
                if (ConciliacionBancariaReferenciaSupport::chequeNoCoincideConBanco($c, $b)) {
                    continue;
                }

                $score = self::puntajeMatch($c, $b, $diasTol);
                if ($score > $mejorScore) {
                    $mejorScore = $score;
                    $mejor = $c;
                    $mejorIb = $ib;
                }
            }

            if ($mejor !== null && $mejorIb !== null && $mejorScore >= 10) {
                $pares[] = [
                    'contable' => $mejor,
                    'banco' => $bancoLibre[$mejorIb],
                    'score' => $mejorScore,
                ];
                $usadosCont[$ic] = true;
                $usadosBanco[$mejorIb] = true;
            }
        }
    }

    /**
     * Empareja cuando el importe firmado aparece una sola vez en contable y en banco
     * (dentro de la ventana de días configurada). Evita dejar candidatos IA sin persistir.
     *
     * @param  list<array<string, mixed>>  $contablesLibres
     * @param  list<array<string, mixed>>  $bancoLibre
     * @param  list<array{contable: array<string,mixed>, banco: array<string,mixed>, score: int}>  $pares
     * @param  array<int, true>  $usadosCont
     * @param  array<int, true>  $usadosBanco
     */
    private static function emparejarPorImporteUnico(
        array $contablesLibres,
        array $bancoLibre,
        float $tolerancia,
        array &$pares,
        array &$usadosCont,
        array &$usadosBanco,
    ): void {
        $diasMax = max(
            ConciliacionBancariaReglasSupport::entero(ConciliacionBancariaReglasSupport::CLAVE_DIAS_PAGO),
            ConciliacionBancariaReglasSupport::entero(ConciliacionBancariaReglasSupport::CLAVE_DIAS_UNICO),
        );

        $idxContPorImporte = [];
        foreach ($contablesLibres as $ic => $c) {
            if (isset($usadosCont[$ic])) {
                continue;
            }
            $imp = ConciliacionBancariaHashSupport::importeFirmadoContable($c);
            if (abs($imp) < 0.005) {
                continue;
            }
            $key = number_format($imp, 2, '.', '');
            $idxContPorImporte[$key][] = $ic;
        }

        $idxBancoPorImporte = [];
        foreach ($bancoLibre as $ib => $b) {
            if (isset($usadosBanco[$ib])) {
                continue;
            }
            $imp = ConciliacionBancariaHashSupport::importeFirmadoBanco($b);
            if (abs($imp) < 0.005) {
                continue;
            }
            $key = number_format($imp, 2, '.', '');
            $idxBancoPorImporte[$key][] = $ib;
        }

        foreach ($idxContPorImporte as $key => $ics) {
            if (count($ics) !== 1) {
                continue;
            }
            $ibs = $idxBancoPorImporte[$key] ?? [];
            if (count($ibs) !== 1) {
                // También probar signo invertido no aplica: firmados ya alineados debe-haber vs D/C.
                continue;
            }
            $ic = $ics[0];
            $ib = $ibs[0];
            if (isset($usadosCont[$ic]) || isset($usadosBanco[$ib])) {
                continue;
            }
            $c = $contablesLibres[$ic];
            $b = $bancoLibre[$ib];
            if (! self::fechasCompatibles($c, $b, $diasMax)) {
                continue;
            }
            if (ConciliacionBancariaReferenciaSupport::chequeNoCoincideConBanco($c, $b)) {
                continue;
            }
            $score = 35 + ConciliacionBancariaReferenciaSupport::puntajeReferencia($c, $b);
            $pares[] = [
                'contable' => $c,
                'banco' => $b,
                'score' => $score,
            ];
            $usadosCont[$ic] = true;
            $usadosBanco[$ib] = true;
        }
    }

    /**
     * N:1 (varios contables → un banco) y 1:N (un contable → varios bancos) por suma.
     *
     * @param  list<array<string, mixed>>  $contablesLibres
     * @param  list<array<string, mixed>>  $bancoLibre
     * @param  list<array{contables: list<array<string,mixed>>, bancos: list<array<string,mixed>>, score: int}>  $grupos
     * @param  array<int, true>  $usadosCont
     * @param  array<int, true>  $usadosBanco
     */
    private static function emparejarMultiPorSuma(
        array $contablesLibres,
        array $bancoLibre,
        float $tolerancia,
        array &$grupos,
        array &$usadosCont,
        array &$usadosBanco,
    ): void {
        $dias = ConciliacionBancariaReglasSupport::multiDias();
        $maxN = ConciliacionBancariaReglasSupport::multiMaxMiembros();

        // N:1 — varios contables suman un movimiento de banco (depósitos / acreditaciones).
        foreach ($bancoLibre as $ib => $b) {
            if (isset($usadosBanco[$ib])) {
                continue;
            }
            $impB = ConciliacionBancariaHashSupport::importeFirmadoBanco($b);
            if (abs($impB) < 0.005) {
                continue;
            }
            $cands = [];
            foreach ($contablesLibres as $ic => $c) {
                if (isset($usadosCont[$ic])) {
                    continue;
                }
                $impC = ConciliacionBancariaHashSupport::importeFirmadoContable($c);
                if (abs($impC) < 0.005) {
                    continue;
                }
                if (($impC > 0) !== ($impB > 0) && abs($impC + $impB) > $tolerancia) {
                    // Mismo signo preferido; si suman al objetivo se aceptan.
                }
                if (abs($impC) > abs($impB) + $tolerancia) {
                    continue;
                }
                if (! self::fechasCompatibles($c, $b, $dias)) {
                    continue;
                }
                if (ConciliacionBancariaReferenciaSupport::chequeNoCoincideConBanco($c, $b)) {
                    continue;
                }
                $cands[] = ['i' => $ic, 'imp' => $impC, 'mov' => $c];
            }
            $subset = self::buscarSubconjuntoSuma($cands, $impB, $tolerancia, $maxN);
            if ($subset === null || count($subset) < 2) {
                continue;
            }
            $grupos[] = [
                'contables' => array_map(static fn (array $x) => $x['mov'], $subset),
                'bancos' => [$b],
                'score' => 40 + count($subset) * 5,
            ];
            $usadosBanco[$ib] = true;
            foreach ($subset as $x) {
                $usadosCont[$x['i']] = true;
            }
        }

        // 1:N — un contable se liquida en varios movimientos de banco.
        foreach ($contablesLibres as $ic => $c) {
            if (isset($usadosCont[$ic])) {
                continue;
            }
            $impC = ConciliacionBancariaHashSupport::importeFirmadoContable($c);
            if (abs($impC) < 0.005) {
                continue;
            }
            $cands = [];
            foreach ($bancoLibre as $ib => $b) {
                if (isset($usadosBanco[$ib])) {
                    continue;
                }
                $impB = ConciliacionBancariaHashSupport::importeFirmadoBanco($b);
                if (abs($impB) < 0.005 || abs($impB) > abs($impC) + $tolerancia) {
                    continue;
                }
                if (! self::fechasCompatibles($c, $b, $dias)) {
                    continue;
                }
                if (ConciliacionBancariaReferenciaSupport::chequeNoCoincideConBanco($c, $b)) {
                    continue;
                }
                $cands[] = ['i' => $ib, 'imp' => $impB, 'mov' => $b];
            }
            $subset = self::buscarSubconjuntoSuma($cands, $impC, $tolerancia, $maxN);
            if ($subset === null || count($subset) < 2) {
                continue;
            }
            $grupos[] = [
                'contables' => [$c],
                'bancos' => array_map(static fn (array $x) => $x['mov'], $subset),
                'score' => 40 + count($subset) * 5,
            ];
            $usadosCont[$ic] = true;
            foreach ($subset as $x) {
                $usadosBanco[$x['i']] = true;
            }
        }
    }

    /**
     * Busca 2..maxN candidatos cuya suma de imp ≈ objetivo.
     *
     * @param  list<array{i: int, imp: float, mov: array<string,mixed>}>  $cands
     * @return list<array{i: int, imp: float, mov: array<string,mixed>}>|null
     */
    private static function buscarSubconjuntoSuma(array $cands, float $objetivo, float $tolerancia, int $maxN): ?array
    {
        if (count($cands) < 2) {
            return null;
        }
        usort($cands, static fn ($a, $b) => abs($b['imp']) <=> abs($a['imp']));
        $cands = array_slice($cands, 0, min(24, count($cands)));
        $n = count($cands);

        // Cota de lo que todavía pueden sumar r candidatos desde la posición p (ordenados por |imp| desc):
        // descarta ramas que no llegan al objetivo sin cambiar qué subconjunto se encuentra primero.
        $sufPos = array_fill(0, $n + 1, 0.0);
        $sufNeg = array_fill(0, $n + 1, 0.0);
        for ($p = $n - 1; $p >= 0; $p--) {
            $imp = (float) $cands[$p]['imp'];
            $sufPos[$p] = $sufPos[$p + 1] + max(0.0, $imp);
            $sufNeg[$p] = $sufNeg[$p + 1] + min(0.0, $imp);
        }
        $alcanzable = static function (float $suma, int $p, int $r) use ($n, $cands, $sufPos, $sufNeg, $objetivo, $tolerancia): bool {
            if ($r <= 0 || $p >= $n) {
                return false;
            }
            $tope = $r * abs((float) $cands[$p]['imp']);
            $max = $suma + min($sufPos[$p], $tope);
            $min = $suma + max($sufNeg[$p], -$tope);

            return $objetivo >= $min - $tolerancia && $objetivo <= $max + $tolerancia;
        };

        for ($i = 0; $i < $n; $i++) {
            if (! $alcanzable((float) $cands[$i]['imp'], $i + 1, max(1, $maxN - 1))) {
                continue;
            }
            for ($j = $i + 1; $j < $n; $j++) {
                $suma2 = $cands[$i]['imp'] + $cands[$j]['imp'];
                if (abs($suma2 - $objetivo) <= $tolerancia) {
                    return [$cands[$i], $cands[$j]];
                }
                if ($maxN < 3 || ! $alcanzable($suma2, $j + 1, $maxN - 2)) {
                    continue;
                }
                for ($k = $j + 1; $k < $n; $k++) {
                    $suma3 = $suma2 + $cands[$k]['imp'];
                    if (abs($suma3 - $objetivo) <= $tolerancia) {
                        return [$cands[$i], $cands[$j], $cands[$k]];
                    }
                    if ($maxN < 4 || ! $alcanzable($suma3, $k + 1, $maxN - 3)) {
                        continue;
                    }
                    for ($l = $k + 1; $l < $n; $l++) {
                        $suma4 = $suma3 + $cands[$l]['imp'];
                        if (abs($suma4 - $objetivo) <= $tolerancia) {
                            return [$cands[$i], $cands[$j], $cands[$k], $cands[$l]];
                        }
                        if ($maxN < 5 || ! $alcanzable($suma4, $l + 1, 1)) {
                            continue;
                        }
                        for ($m = $l + 1; $m < $n; $m++) {
                            $suma5 = $suma4 + $cands[$m]['imp'];
                            if (abs($suma5 - $objetivo) <= $tolerancia) {
                                return [$cands[$i], $cands[$j], $cands[$k], $cands[$l], $cands[$m]];
                            }
                        }
                    }
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $contable
     * @param  array<string, mixed>  $banco
     */
    private static function puntajeMatch(array $contable, array $banco, int $diasTol): int
    {
        if (! self::fechasCompatibles($contable, $banco, $diasTol)) {
            return -1;
        }

        $score = 10 + ConciliacionBancariaReferenciaSupport::puntajeReferencia($contable, $banco);

        $fechaC = self::fechaYmd($contable['fecha'] ?? null);
        $fechaB = self::fechaYmd($banco['process_date'] ?? null);
        if ($fechaC > 0 && $fechaB > 0) {
            $diff = self::diffDiasCalendario($fechaC, $fechaB);
            $maxDias = ConciliacionBancariaReferenciaSupport::diasToleranciaFecha($contable, $banco, $diasTol);
            if ($diff === 0) {
                $score += 30;
            } elseif ($diff <= $diasTol) {
                $score += 15;
            } elseif ($diff <= $maxDias) {
                $score += 8;
            }
        }

        return $score;
    }

    /**
     * @param  array<string, mixed>  $contable
     * @param  array<string, mixed>  $banco
     */
    private static function fechasCompatibles(array $contable, array $banco, int $diasTol): bool
    {
        $fechaC = self::fechaYmd($contable['fecha'] ?? null);
        $fechaB = self::fechaYmd($banco['process_date'] ?? null);

        if ($fechaC <= 0 || $fechaB <= 0) {
            return true;
        }

        $maxDias = ConciliacionBancariaReferenciaSupport::diasToleranciaFecha($contable, $banco, $diasTol);

        // Con signo, igual que Carbon 3 diffInDays: banco − contable.
        return self::diaNumero($fechaB) - self::diaNumero($fechaC) <= $maxDias;
    }

    private static function diffDiasCalendario(int $fechaC, int $fechaB): int
    {
        return self::diaNumero($fechaB) - self::diaNumero($fechaC);
    }

    /**
     * Días desde epoch para una fecha Ymd (mismo desborde de día/mes que Carbon::createFromFormat).
     */
    private static function diaNumero(int $ymd): int
    {
        static $cache = [];

        return $cache[$ymd] ??= intdiv(
            gmmktime(0, 0, 0, intdiv($ymd, 100) % 100, $ymd % 100, intdiv($ymd, 10000)),
            86400,
        );
    }

    private static function fechaYmd(mixed $valor): int
    {
        if ($valor === null || $valor === '') {
            return 0;
        }

        if (is_int($valor)) {
            return $valor;
        }

        if ($valor instanceof \DateTimeInterface) {
            return (int) $valor->format('Ymd');
        }

        $ts = strtotime((string) $valor);

        return $ts !== false ? (int) date('Ymd', $ts) : 0;
    }
}
