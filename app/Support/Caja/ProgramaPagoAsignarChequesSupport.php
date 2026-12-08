<?php

namespace App\Support\Caja;

use App\Models\Caja\Cheque;
use App\Models\Compras\ProgramaPago;
use App\Models\Compras\ProgramaPagoAsignacion;
use App\Models\Compras\ProgramaPagoCheque;
use App\Models\Compras\ProgramaPagoLinea;
use App\Support\Compras\ProgramaPagoMesesSupport;
use App\Support\Compras\ProgramaPagoRetencionEstimacionSupport;
use App\Support\Database\EloquentAuditDeleteSupport;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Asigna CHT diferidos en cartera al neto (programado − retenciones estimadas).
 *
 * Cada proveedor se planifica entero (ProgramaPagoChequesPlanificadorSupport): si un mes
 * no cuadra con ningún paquete de cheques, paga el más cercano y la diferencia pasa al
 * mes siguiente, aunque ese mes no estuviera programado. Lo que queda sin cheque
 * (efectivo / transferencia) se busca dejar por debajo del tope configurado.
 * Si con los meses del programa no alcanza, propone cheques posteriores (sin grabar).
 * Al alinear, cada mes queda igual a sus cheques y TRANSF recibe el resto.
 */
final class ProgramaPagoAsignarChequesSupport
{
    /**
     * Estimación de retenciones por fila dentro de una corrida (objetivos y alineación
     * piden la misma estimación; cada una consulta deuda y motor de retenciones).
     *
     * @var array<string, array{bruto: float, retenciones: float, neto: float, ya_neto: bool}>
     */
    private static array $memoRetenciones = [];

    public static function anticipoMaximo(): float
    {
        return ProgramaPagoAsignarChequesConfigSupport::anticipoMaximo();
    }

    public static function efectivoMaximo(): float
    {
        return ProgramaPagoAsignarChequesConfigSupport::efectivoMaximo();
    }

    /**
     * @return array{
     *   asignados: list<array<string, mixed>>,
     *   discrepancias: list<array<string, mixed>>,
     *   propuestas: list<array<string, mixed>>,
     *   ajustes: list<array<string, mixed>>,
     *   corrimientos: list<array<string, mixed>>,
     *   resumen: array{asignados: int, discrepancias: int, monto_asignado: float, monto_sin_cubrir: float, efectivo_total: float, efectivo_maximo: float}
     * }
     */
    public static function asignar(ProgramaPago $programa, ?int $lineaId = null): array
    {
        $lineaId = $lineaId !== null && $lineaId > 0 ? $lineaId : null;
        self::$memoRetenciones = [];

        return DB::transaction(function () use ($programa, $lineaId) {
            $borrar = ProgramaPagoCheque::query();
            if ($lineaId !== null) {
                $borrar->where('programa_pago_linea_id', $lineaId);
            } else {
                $borrar->whereHas('linea', static fn ($q) => $q->where('programa_pago_id', $programa->id));
            }
            EloquentAuditDeleteSupport::each($borrar);

            $idsYaEnPrograma = ProgramaPagoCheque::query()
                ->whereHas('linea', static fn ($q) => $q->where('programa_pago_id', $programa->id))
                ->pluck('cheque_id')
                ->map(static fn ($id) => (int) $id)
                ->all();

            $plan = self::planificar($programa, $lineaId, $idsYaEnPrograma);
            if ($plan['planes'] === []) {
                return self::resultadoSinProgramacion($lineaId !== null);
            }

            $efectivoMaximo = self::efectivoMaximo();
            $asignados = [];
            $discrepancias = [];
            $propuestas = [];
            $corrimientos = [];
            $montoAsignado = 0.0;
            $montoSinCubrir = 0.0;
            $efectivoTotal = 0.0;

            foreach ($plan['planes'] as $p) {
                $fila = $p['fila'];
                $proveedor = trim($fila['codigo'].' '.$fila['nombre']);
                $demanda = [
                    'linea_id' => $fila['linea_id'],
                    'codigo' => $fila['codigo'],
                    'nombre' => $fila['nombre'],
                ];

                $posteriores = [];
                $porClave = [];
                foreach ($p['plan']['por_etapa'] as $idx => $cheques) {
                    $etapa = $p['etapas'][$idx];
                    if ($etapa['posterior']) {
                        $posteriores = $cheques;
                        continue;
                    }
                    $porClave[$etapa['clave']] = round(array_sum(array_column($cheques, 'monto')), 2);
                    self::grabarElegidos(
                        $demanda + ['clave' => $etapa['clave']],
                        $cheques,
                        (float) $etapa['objetivo'],
                        $asignados,
                        $montoAsignado
                    );
                }

                foreach ($p['etapas'] as $etapa) {
                    if ($etapa['posterior']) {
                        continue;
                    }
                    $objetivo = round((float) $etapa['objetivo'], 2);
                    $enCheques = $porClave[$etapa['clave']] ?? 0.0;
                    if (abs($enCheques - $objetivo) > 0.009) {
                        $corrimientos[] = [
                            'linea_id' => $fila['linea_id'],
                            'proveedor' => $proveedor,
                            'clave' => $etapa['clave'],
                            'objetivo' => $objetivo,
                            'cheques' => $enCheques,
                            'diferencia' => round($objetivo - $enCheques, 2),
                        ];
                    }
                }

                $sumaPosteriores = round(array_sum(array_column($posteriores, 'monto')), 2);
                $remanente = (float) $p['plan']['remanente'];
                $remanenteSinPropuesta = round($remanente + $sumaPosteriores, 2);
                $efectivoTotal = round($efectivoTotal + max(0.0, $remanenteSinPropuesta), 2);

                if ($posteriores !== []) {
                    $propuestas[] = [
                        'linea_id' => $fila['linea_id'],
                        'clave' => $p['clave_propuesta'],
                        'proveedor' => $proveedor,
                        // Se completa después de alinear: persistirPropuestas lo compara con la celda.
                        'monto_programado' => 0.0,
                        'monto_objetivo' => $remanenteSinPropuesta,
                        'suma' => $sumaPosteriores,
                        'suma_mes' => 0.0,
                        'suma_adelante' => $sumaPosteriores,
                        'efectivo_restante' => $remanente,
                        'dentro_tolerancia' => $remanente <= $efectivoMaximo + 0.005,
                        'cheques' => array_map(static fn (array $ch) => $ch + ['adelantado' => true], $posteriores),
                    ];
                }

                $detalle = self::detalleDiscrepancia($p, $remanente, $remanenteSinPropuesta, $sumaPosteriores, $efectivoMaximo);
                if ($detalle !== null) {
                    $discrepancias[] = [
                        'tipo' => $detalle['tipo'],
                        'proveedor' => $proveedor,
                        'linea_id' => $fila['linea_id'],
                        'clave' => $p['clave_propuesta'],
                        'monto_programado' => (float) $fila['total'],
                        'monto_objetivo' => (float) $fila['total'],
                        'monto_asignado' => round((float) $p['plan']['pagado'] - $sumaPosteriores, 2),
                        'monto_propuesto' => $sumaPosteriores,
                        'detalle' => $detalle['texto'],
                    ];
                    $montoSinCubrir = round($montoSinCubrir + max(0.0, $remanente - $efectivoMaximo), 2);
                }
            }

            $ajustes = self::alinearProgramado(
                $programa,
                array_map(static fn ($p) => (int) $p['fila']['linea_id'], $plan['planes']),
                [],
                $plan['fecha_estimacion']
            );

            foreach ($propuestas as $i => $prop) {
                $propuestas[$i]['monto_programado'] = round((float) ProgramaPagoAsignacion::query()
                    ->where('programa_pago_linea_id', $prop['linea_id'])
                    ->where('clave', $prop['clave'])
                    ->value('monto'), 2);
            }

            return [
                'asignados' => $asignados,
                'discrepancias' => $discrepancias,
                'propuestas' => $propuestas,
                'ajustes' => $ajustes,
                'corrimientos' => $corrimientos,
                'resumen' => [
                    'asignados' => count($asignados),
                    'discrepancias' => count($discrepancias),
                    'monto_asignado' => $montoAsignado,
                    'monto_sin_cubrir' => $montoSinCubrir,
                    'efectivo_total' => $efectivoTotal,
                    'efectivo_maximo' => $efectivoMaximo,
                ],
            ];
        });
    }

    /**
     * Arma el plan de cheques sin grabar nada.
     *
     * Sin $excluirChequeIds toma como libres los cheques que ya tiene el alcance que se
     * reasigna (todo el programa o la fila indicada), igual que asignar() después de borrarlos.
     *
     * @param  list<int>|null  $excluirChequeIds
     * @return array{
     *   planes: list<array<string, mixed>>,
     *   claves: list<string>,
     *   fecha_estimacion: string
     * }
     */
    public static function planificar(ProgramaPago $programa, ?int $lineaId = null, ?array $excluirChequeIds = null): array
    {
        $clavesPrograma = self::clavesMesPrograma($programa);
        $fechaEstimacion = optional($programa->fecha_base)->format('Y-m-d') ?: date('Y-m-d');
        $vacio = ['planes' => [], 'claves' => $clavesPrograma, 'fecha_estimacion' => $fechaEstimacion];
        if ($clavesPrograma === []) {
            return $vacio;
        }

        $lineasQuery = ProgramaPagoLinea::query()
            ->where('programa_pago_id', $programa->id)
            ->with([
                'asignaciones',
                'proveedores:id,codigo,nombre,acepta_cheque_fisico,acepta_echeq',
            ]);
        if ($lineaId !== null && $lineaId > 0) {
            $lineasQuery->where('id', $lineaId);
        }
        /** @var Collection<int, ProgramaPagoLinea> $lineas */
        $lineas = $lineasQuery->orderBy('orden')->orderBy('id')->get();

        $filas = self::filasAPlanificar($programa, $lineas, array_fill_keys($clavesPrograma, true), $fechaEstimacion);
        if ($filas === []) {
            return $vacio;
        }

        if ($excluirChequeIds === null) {
            $excluirChequeIds = $lineaId !== null && $lineaId > 0
                ? ProgramaPagoCheque::query()
                    ->whereHas('linea', static fn ($q) => $q->where('programa_pago_id', $programa->id))
                    ->where('programa_pago_linea_id', '!=', $lineaId)
                    ->pluck('cheque_id')
                    ->map(static fn ($id) => (int) $id)
                    ->all()
                : [];
        }

        $empresaId = (int) $programa->empresa_id;
        $poolPorMes = self::cargarPoolCheques($empresaId, $clavesPrograma, $excluirChequeIds);
        $desdePosterior = Carbon::createFromFormat('Y-m', $clavesPrograma[count($clavesPrograma) - 1])
            ->startOfMonth()
            ->addMonthNoOverflow()
            ->toDateString();
        $poolPosterior = self::cargarChequesDesde($empresaId, $desdePosterior, $excluirChequeIds);

        $vacio['planes'] = self::planificarPrograma(
            $filas,
            $clavesPrograma,
            $poolPorMes,
            $poolPosterior,
            self::anticipoMaximo(),
            self::efectivoMaximo()
        );

        return $vacio;
    }

    /**
     * Planifica todas las filas compartiendo los cheques. Prueba más de un orden
     * (proveedores grandes primero / chicos primero) y se queda con el de menor costo total.
     *
     * @param  list<array<string, mixed>>  $filas
     * @param  list<string>  $clavesPrograma
     * @param  array<string, list<array<string, mixed>>>  $poolPorMes
     * @param  list<array<string, mixed>>  $poolPosterior
     * @return list<array<string, mixed>>
     */
    public static function planificarPrograma(
        array $filas,
        array $clavesPrograma,
        array $poolPorMes,
        array $poolPosterior,
        float $anticipoMaximo,
        float $efectivoMaximo,
    ): array {
        sort($clavesPrograma);
        $ordenes = [
            static fn ($a, $b) => [$b['total'], $a['linea_id']] <=> [$a['total'], $b['linea_id']],
            static fn ($a, $b) => [$a['total'], $a['linea_id']] <=> [$b['total'], $b['linea_id']],
        ];

        $mejor = [];
        $mejorCosto = INF;
        foreach ($ordenes as $cmp) {
            $orden = $filas;
            usort($orden, $cmp);
            $usados = [];
            $planes = [];
            $costo = 0.0;
            foreach ($orden as $fila) {
                $r = self::planificarFila($fila, $clavesPrograma, $poolPorMes, $poolPosterior, $usados, $anticipoMaximo, $efectivoMaximo);
                $costo += (float) $r['plan']['costo'];
                foreach ($r['plan']['por_etapa'] as $cheques) {
                    foreach ($cheques as $ch) {
                        $usados[(int) $ch['id']] = true;
                    }
                }
                $planes[] = $r;
            }
            if ($costo < $mejorCosto - 0.005) {
                $mejor = $planes;
                $mejorCosto = $costo;
            }
        }

        usort($mejor, static fn ($a, $b) => [$a['fila']['orden_original'], $a['fila']['linea_id']] <=> [$b['fila']['orden_original'], $b['fila']['linea_id']]);

        return $mejor;
    }

    /**
     * Etapas de la fila: desde su primer mes programado hasta el último mes del programa
     * (los meses sin programar reciben lo que se corre) y, si hay, cheques posteriores.
     *
     * @param  array<string, mixed>  $fila
     * @param  list<string>  $clavesPrograma
     * @param  array<string, list<array<string, mixed>>>  $poolPorMes
     * @param  list<array<string, mixed>>  $poolPosterior
     * @param  array<int, bool>  $usados
     * @return array<string, mixed>
     */
    private static function planificarFila(
        array $fila,
        array $clavesPrograma,
        array $poolPorMes,
        array $poolPosterior,
        array $usados,
        float $anticipoMaximo,
        float $efectivoMaximo,
    ): array {
        $fisico = (bool) $fila['acepta_cheque_fisico'];
        $echeq = (bool) $fila['acepta_echeq'];
        $libres = static fn (array $pool) => array_values(array_filter(
            $pool,
            static fn ($c) => ! isset($usados[(int) $c['id']])
        ));

        $primera = array_key_first($fila['objetivos']);
        $etapas = [];
        $hayCartera = false;
        $hayAceptados = false;
        foreach ($clavesPrograma as $clave) {
            if ($clave < $primera) {
                continue;
            }
            $base = $libres($poolPorMes[$clave] ?? []);
            $pool = self::filtrarPoolPorAceptacion($base, $fisico, $echeq);
            $hayCartera = $hayCartera || $base !== [];
            $hayAceptados = $hayAceptados || $pool !== [];
            $etapas[] = [
                'clave' => $clave,
                'objetivo' => (float) ($fila['objetivos'][$clave] ?? 0),
                'pool' => $pool,
                'posterior' => false,
            ];
        }
        $claveUltima = $clavesPrograma[count($clavesPrograma) - 1];
        $basePosterior = $libres($poolPosterior);
        $posterior = self::filtrarPoolPorAceptacion($basePosterior, $fisico, $echeq);
        $hayCartera = $hayCartera || $basePosterior !== [];
        $hayAceptados = $hayAceptados || $posterior !== [];
        if ($posterior !== []) {
            $etapas[] = [
                'clave' => $claveUltima,
                'objetivo' => 0.0,
                'pool' => $posterior,
                'posterior' => true,
            ];
        }

        $plan = ProgramaPagoChequesPlanificadorSupport::planificarLinea($etapas, $anticipoMaximo, $efectivoMaximo);

        return [
            'fila' => $fila,
            'etapas' => array_map(static fn ($e) => [
                'clave' => $e['clave'],
                'objetivo' => $e['objetivo'],
                'posterior' => $e['posterior'],
            ], $etapas),
            'plan' => $plan,
            'clave_propuesta' => $claveUltima,
            'hay_cartera' => $hayCartera,
            'hay_aceptados' => $hayAceptados,
        ];
    }

    /**
     * @param  Collection<int, ProgramaPagoLinea>  $lineas
     * @param  array<string, bool>  $clavesMes
     * @return list<array<string, mixed>>
     */
    private static function filasAPlanificar(ProgramaPago $programa, Collection $lineas, array $clavesMes, string $fechaEstimacion): array
    {
        $netoPorLinea = self::netosObjetivoPorLinea($programa, $lineas, $clavesMes, $fechaEstimacion);
        $filas = [];
        foreach ($lineas->values() as $posicion => $linea) {
            $brutos = [];
            foreach ($linea->asignaciones as $asig) {
                $clave = (string) $asig->clave;
                $monto = round((float) $asig->monto, 2);
                if (isset($clavesMes[$clave]) && $monto >= 0.01) {
                    $brutos[$clave] = $monto;
                }
            }
            if ($brutos === []) {
                continue;
            }
            ksort($brutos);
            $info = $netoPorLinea[(int) $linea->id] ?? ['retenciones' => 0.0, 'por_clave' => $brutos];
            $objetivos = [];
            foreach (array_keys($brutos) as $clave) {
                $objetivo = round((float) ($info['por_clave'][$clave] ?? 0), 2);
                if ($objetivo >= 0.01) {
                    $objetivos[$clave] = $objetivo;
                }
            }
            if ($objetivos === []) {
                continue;
            }
            $prov = $linea->proveedores;
            $filas[] = [
                'linea_id' => (int) $linea->id,
                'orden_original' => $posicion,
                'proveedor_id' => (int) $linea->proveedor_id,
                'codigo' => (string) ($prov->codigo ?? ''),
                'nombre' => (string) ($prov->nombre ?? ''),
                'acepta_cheque_fisico' => $prov ? $prov->aceptaChequeFisico() : true,
                'acepta_echeq' => $prov ? $prov->aceptaEcheq() : true,
                'brutos' => $brutos,
                'objetivos' => $objetivos,
                'total' => round(array_sum($objetivos), 2),
                'retenciones' => (float) ($info['retenciones'] ?? 0),
            ];
        }

        return $filas;
    }

    /**
     * @return list<string>
     */
    private static function clavesMesPrograma(ProgramaPago $programa): array
    {
        $claves = [];
        foreach (ProgramaPagoMesesSupport::columnas(
            (string) $programa->anio_mes_inicio,
            (int) $programa->cantidad_meses,
            (bool) $programa->incluye_transf
        ) as $col) {
            if (($col['anio_mes'] ?? null) !== null) {
                $claves[] = (string) $col['clave'];
            }
        }
        sort($claves);

        return array_values(array_unique($claves));
    }

    /**
     * @param  array<string, mixed>  $p
     * @return array{tipo: string, texto: string}|null
     */
    private static function detalleDiscrepancia(
        array $p,
        float $remanente,
        float $remanenteSinPropuesta,
        float $sumaPosteriores,
        float $efectivoMaximo,
    ): ?array {
        if ($remanente <= $efectivoMaximo + 0.005) {
            return null;
        }
        $fmt = static fn (float $v) => number_format($v, 2, ',', '.');
        $tope = $fmt($efectivoMaximo);
        $retenciones = (float) $p['fila']['retenciones'];
        $sufijo = $retenciones > 0.009
            ? ' Neto a cubrir '.$fmt((float) $p['fila']['total']).' (descontadas retenciones estimadas '.$fmt($retenciones).').'
            : '';

        if (! $p['hay_cartera']) {
            return [
                'tipo' => 'sin_cheques',
                'texto' => 'No hay cheques en cartera desde el primer mes programado. Quedan '.$fmt($remanente).' a pagar en efectivo / transferencia.'.$sufijo,
            ];
        }
        if (! $p['hay_aceptados']) {
            return [
                'tipo' => 'sin_aceptacion',
                'texto' => 'El proveedor no acepta el tipo de cheque disponible (Físico / e-cheq en el ABM del proveedor). Quedan '.$fmt($remanente).' a pagar en efectivo / transferencia.'.$sufijo,
            ];
        }
        if ($sumaPosteriores > 0.009) {
            return [
                'tipo' => 'efectivo_excedido',
                'texto' => 'Sin la propuesta quedan '.$fmt($remanenteSinPropuesta).' en efectivo / transferencia; aceptándola, '.$fmt($remanente).'. Supera el tope de '.$tope.'.'.$sufijo,
            ];
        }

        return [
            'tipo' => 'efectivo_excedido',
            'texto' => 'Quedan '.$fmt($remanente).' a pagar en efectivo / transferencia (tope '.$tope.'). Ningún cheque en cartera lo acerca más sin pasar el anticipo máximo.'.$sufijo,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function resultadoSinProgramacion(bool $soloLinea): array
    {
        return [
            'asignados' => [],
            'discrepancias' => [[
                'tipo' => 'sin_programacion',
                'proveedor' => '',
                'clave' => '',
                'monto_programado' => 0.0,
                'monto_asignado' => 0.0,
                'detalle' => $soloLinea
                    ? 'El proveedor no tiene montos programados en meses (solo TRANSF o vacío).'
                    : 'No hay montos programados en meses para asignar cheques.',
            ]],
            'propuestas' => [],
            'ajustes' => [],
            'corrimientos' => [],
            'resumen' => [
                'asignados' => 0,
                'discrepancias' => 1,
                'monto_asignado' => 0.0,
                'monto_sin_cubrir' => 0.0,
                'efectivo_total' => 0.0,
                'efectivo_maximo' => self::efectivoMaximo(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $demanda
     * @param  list<array{id:int,monto:float,numerocheque:string,nro_interno_anita:?int,fechapago:string}>  $elegidos
     * @param  list<array<string, mixed>>  $asignados
     * @return list<int>
     */
    private static function grabarElegidos(array $demanda, array $elegidos, float $target, array &$asignados, float &$montoAsignado): array
    {
        $idsUsados = [];
        foreach ($elegidos as $ch) {
            ProgramaPagoCheque::query()->create([
                'programa_pago_linea_id' => $demanda['linea_id'],
                'clave' => $demanda['clave'],
                'cheque_id' => $ch['id'],
                'monto_cheque' => $ch['monto'],
                'monto_programado' => $target,
            ]);
            $asignados[] = [
                'cheque_id' => $ch['id'],
                'numerocheque' => $ch['numerocheque'],
                'nro_interno_anita' => $ch['nro_interno_anita'],
                'fechapago' => $ch['fechapago'],
                'monto' => $ch['monto'],
                'proveedor' => trim($demanda['codigo'].' '.$demanda['nombre']),
                'linea_id' => $demanda['linea_id'],
                'clave' => $demanda['clave'],
                'monto_programado' => $target,
            ];
            $idsUsados[] = (int) $ch['id'];
            $montoAsignado = round($montoAsignado + $ch['monto'], 2);
        }

        return $idsUsados;
    }

    /**
     * @param  list<string>  $clavesMes
     * @param  list<int>  $excluirChequeIds
     * @return array<string, list<array{id:int,monto:float,numerocheque:string,nro_interno_anita:?int,fechapago:string}>>
     */
    public static function cargarPoolCheques(int $empresaId, array $clavesMes, array $excluirChequeIds = []): array
    {
        $porMes = [];
        foreach ($clavesMes as $clave) {
            $porMes[$clave] = [];
        }
        if ($clavesMes === []) {
            return $porMes;
        }

        sort($clavesMes);
        $desde = Carbon::createFromFormat('Y-m', $clavesMes[0])->startOfMonth()->toDateString();
        $hasta = Carbon::createFromFormat('Y-m', $clavesMes[count($clavesMes) - 1])->endOfMonth()->toDateString();

        $query = self::queryCarteraDisponible($empresaId)
            ->whereBetween('fechapago', [$desde, $hasta])
            ->when($excluirChequeIds !== [], static fn (Builder $q) => $q->whereNotIn('id', $excluirChequeIds));

        foreach ($query->get(['id', 'monto', 'numerocheque', 'nro_interno_anita', 'fechapago', 'negociable']) as $cheque) {
            $clave = Carbon::parse((string) $cheque->fechapago)->format('Y-m');
            if (! array_key_exists($clave, $porMes)) {
                continue;
            }
            $porMes[$clave][] = [
                'id' => (int) $cheque->id,
                'monto' => round((float) $cheque->monto, 2),
                'negociable' => strtoupper(trim((string) ($cheque->negociable ?? 'N'))) ?: 'N',
                'numerocheque' => (string) ($cheque->numerocheque ?? ''),
                'nro_interno_anita' => $cheque->nro_interno_anita !== null ? (int) $cheque->nro_interno_anita : null,
                'fechapago' => (string) $cheque->fechapago,
            ];
        }

        return $porMes;
    }

    /**
     * Cheques en cartera con fecha de pago desde $fechaDesde (inclusive), ordenados por fecha.
     *
     * @param  list<int>  $excluirChequeIds
     * @return list<array{id:int,monto:float,numerocheque:string,nro_interno_anita:?int,fechapago:string}>
     */
    public static function cargarChequesDesde(int $empresaId, string $fechaDesde, array $excluirChequeIds = []): array
    {
        $query = self::queryCarteraDisponible($empresaId)
            ->whereDate('fechapago', '>=', $fechaDesde)
            ->orderBy('fechapago')
            ->orderBy('id')
            ->when($excluirChequeIds !== [], static fn (Builder $q) => $q->whereNotIn('id', $excluirChequeIds));

        $out = [];
        foreach ($query->get(['id', 'monto', 'numerocheque', 'nro_interno_anita', 'fechapago', 'negociable']) as $cheque) {
            $out[] = self::filaCheque($cheque);
        }

        return $out;
    }

    /**
     * @return Builder<Cheque>
     */
    public static function queryCarteraDisponible(int $empresaId): Builder
    {
        $query = Cheque::query()
            ->where('origen', 'R')
            ->whereNull('pagoproveedor_id')
            ->where(function (Builder $e) {
                $e->whereNull('estado')->orWhereIn('estado', [' ', 'N', '']);
            })
            ->where(function (Builder $c) {
                $c->whereNull('nro_caucion')->orWhere('nro_caucion', '')->orWhere('nro_caucion', '0');
            })
            ->whereNull('fecha_deposito');

        if ($empresaId > 0) {
            $query->where('empresa_id', $empresaId);
        }

        return $query;
    }

    /**
     * @return array{id:int,monto:float,numerocheque:string,nro_interno_anita:?int,fechapago:string,negociable:string}
     */
    private static function filaCheque(Cheque $cheque): array
    {
        return [
            'id' => (int) $cheque->id,
            'monto' => round((float) $cheque->monto, 2),
            'numerocheque' => (string) ($cheque->numerocheque ?? ''),
            'nro_interno_anita' => $cheque->nro_interno_anita !== null ? (int) $cheque->nro_interno_anita : null,
            'fechapago' => Carbon::parse((string) $cheque->fechapago)->toDateString(),
            'negociable' => strtoupper(trim((string) ($cheque->negociable ?? 'N'))) ?: 'N',
        ];
    }

    /**
     * Deja en el pool solo CHT del tipo que el proveedor acepta (físico / e-cheq).
     *
     * @param  list<array{id:int,monto:float,negociable?:string}>  $pool
     * @return list<array{id:int,monto:float,negociable?:string}>
     */
    public static function filtrarPoolPorAceptacion(array $pool, bool $aceptaFisico, bool $aceptaEcheq): array
    {
        if ($aceptaFisico && $aceptaEcheq) {
            return array_values($pool);
        }
        if (! $aceptaFisico && ! $aceptaEcheq) {
            return [];
        }

        return array_values(array_filter(
            $pool,
            static function (array $c) use ($aceptaFisico, $aceptaEcheq): bool {
                $esEcheq = strtoupper(trim((string) ($c['negociable'] ?? 'N'))) === 'E';

                return $esEcheq ? $aceptaEcheq : $aceptaFisico;
            }
        ));
    }

    /**
     * Mueve el programado de cada mes al total de cheques de ese mes.
     * Descuenta retenciones estimadas: TRANSF = neto − cheques (solo transferencia).
     * Las claves de $excluirPorLinea se dejan como están (propuestas todavía no aceptadas).
     *
     * @param  list<int>  $lineaIds
     * @param  array<int, list<string>>  $excluirPorLinea
     * @return list<array{linea_id:int,proveedor:string,transf:float,retenciones:float,neto:float,antes:array<string,float>,despues:array<string,float>}>
     */
    public static function alinearProgramado(
        ProgramaPago $programa,
        array $lineaIds,
        array $excluirPorLinea = [],
        ?string $fechaEstimacion = null,
    ): array {
        $lineaIds = array_values(array_unique(array_filter(array_map('intval', $lineaIds))));
        if ($lineaIds === []) {
            return [];
        }

        $fechaEstimacion = $fechaEstimacion
            ?: (optional($programa->fecha_base)->format('Y-m-d') ?: date('Y-m-d'));

        $lineas = ProgramaPagoLinea::query()
            ->where('programa_pago_id', $programa->id)
            ->whereIn('id', $lineaIds)
            ->with(['asignaciones', 'chequesAsignados', 'proveedores:id,codigo,nombre'])
            ->get();

        $ajustes = [];
        foreach ($lineas as $linea) {
            $ajuste = self::alinearLinea(
                $linea,
                (bool) $programa->incluye_transf,
                $excluirPorLinea[(int) $linea->id] ?? [],
                (int) $programa->empresa_id,
                $fechaEstimacion
            );
            if ($ajuste !== null) {
                $ajustes[] = $ajuste;
            }
        }

        return $ajustes;
    }

    /**
     * @param  list<string>  $clavesExcluidas
     * @return array{linea_id:int,proveedor:string,transf:float,retenciones:float,neto:float,antes:array<string,float>,despues:array<string,float>}|null
     */
    private static function alinearLinea(
        ProgramaPagoLinea $linea,
        bool $incluyeTransf,
        array $clavesExcluidas,
        int $empresaId,
        string $fechaEstimacion,
    ): ?array {
        $excluir = [];
        foreach ($clavesExcluidas as $clave) {
            $excluir[(string) $clave] = true;
        }

        $actual = [];
        foreach ($linea->asignaciones as $asig) {
            $monto = round((float) $asig->monto, 2);
            if ($monto < 0.005) {
                continue;
            }
            $actual[(string) $asig->clave] = $monto;
        }
        $total = round(array_sum($actual), 2);
        if ($total < 0.01) {
            return null;
        }

        $cheques = [];
        foreach ($linea->chequesAsignados as $fila) {
            $clave = (string) $fila->clave;
            if (isset($excluir[$clave])) {
                continue;
            }
            $cheques[$clave] = round(($cheques[$clave] ?? 0) + (float) $fila->monto_cheque, 2);
        }
        if ($cheques === []) {
            return null;
        }

        $bloqueado = 0.0;
        foreach (array_keys($excluir) as $clave) {
            $bloqueado += $actual[$clave] ?? 0;
        }
        $bloqueado = round($bloqueado, 2);
        if (round($total - $bloqueado, 2) < 0.01) {
            return null;
        }

        $estimacion = self::estimarRetencionesFila(
            $empresaId,
            (int) $linea->proveedor_id,
            $total,
            (float) $linea->saldo_adeudado,
            $fechaEstimacion
        );
        $retenciones = (float) $estimacion['retenciones'];
        $netoTotal = (float) $estimacion['neto'];
        $movable = round(max(0, $netoTotal - $bloqueado), 2);

        $nuevos = [];
        foreach (array_keys($excluir) as $clave) {
            // Propuestas pendientes: se dejan en bruto hasta aceptarlas.
            if (($actual[$clave] ?? 0) > 0.009) {
                $nuevos[$clave] = $actual[$clave];
            }
        }

        $sumaCheques = round(array_sum($cheques), 2);
        $claveTransf = ProgramaPagoMesesSupport::CLAVE_TRANSF;
        if ($sumaCheques <= $movable + 0.009) {
            foreach ($cheques as $clave => $monto) {
                if ($monto > 0.009) {
                    $nuevos[$clave] = $monto;
                }
            }
            $resto = round($movable - $sumaCheques, 2);
            if ($resto > 0.009) {
                if ($incluyeTransf && ! isset($excluir[$claveTransf])) {
                    $nuevos[$claveTransf] = round(($nuevos[$claveTransf] ?? 0) + $resto, 2);
                } else {
                    $ultima = array_key_last($cheques);
                    $nuevos[$ultima] = round(($nuevos[$ultima] ?? 0) + $resto, 2);
                }
            }
        } else {
            $restante = $movable;
            ksort($cheques);
            foreach ($cheques as $clave => $monto) {
                if ($restante < 0.01) {
                    break;
                }
                $tomar = round(min($monto, $restante), 2);
                if ($tomar > 0.009) {
                    $nuevos[$clave] = round(($nuevos[$clave] ?? 0) + $tomar, 2);
                }
                $restante = round($restante - $tomar, 2);
            }
        }

        ksort($actual);
        ksort($nuevos);
        if ($actual == $nuevos) {
            return null;
        }

        $clavesConservar = [];
        foreach ($nuevos as $clave => $monto) {
            $monto = round((float) $monto, 2);
            if ($monto < 0.005) {
                continue;
            }
            $clavesConservar[] = (string) $clave;
            ProgramaPagoAsignacion::query()->updateOrCreate(
                [
                    'programa_pago_linea_id' => $linea->id,
                    'clave' => $clave,
                ],
                ['monto' => $monto]
            );
        }
        $borrar = ProgramaPagoAsignacion::query()->where('programa_pago_linea_id', $linea->id);
        if ($clavesConservar !== []) {
            $borrar->whereNotIn('clave', $clavesConservar);
        }
        EloquentAuditDeleteSupport::each($borrar);

        foreach ($linea->chequesAsignados as $fila) {
            $clave = (string) $fila->clave;
            if (! isset($nuevos[$clave])) {
                continue;
            }
            $nuevoProg = round((float) $nuevos[$clave], 2);
            if (abs((float) $fila->monto_programado - $nuevoProg) > 0.009) {
                $fila->monto_programado = $nuevoProg;
                $fila->save();
            }
        }

        return [
            'linea_id' => (int) $linea->id,
            'proveedor' => trim((string) (($linea->proveedores->codigo ?? '').' '.($linea->proveedores->nombre ?? ''))),
            'transf' => round((float) ($nuevos[$claveTransf] ?? 0), 2),
            'retenciones' => $retenciones,
            'neto' => $movable,
            'antes' => $actual,
            'despues' => $nuevos,
        ];
    }

    /**
     * @return array{bruto: float, retenciones: float, neto: float, ya_neto: bool}
     */
    private static function estimarRetencionesFila(
        int $empresaId,
        int $proveedorId,
        float $totalFila,
        float $saldoAdeudado,
        string $fecha,
    ): array {
        $clave = $empresaId.'|'.$proveedorId.'|'.round($totalFila, 2).'|'.round($saldoAdeudado, 2).'|'.$fecha;

        return self::$memoRetenciones[$clave] ??= ProgramaPagoRetencionEstimacionSupport::resolverBrutoNeto(
            $empresaId,
            $proveedorId,
            $totalFila,
            $saldoAdeudado,
            $fecha
        );
    }

    /**
     * Estima retenciones sobre el total de la fila y reparte el neto en los meses
     * (objetivos de CHT). Lo que no cubran los cheques irá a TRANSF al alinear.
     *
     * @param  Collection<int, ProgramaPagoLinea>  $lineas
     * @param  array<string, bool>  $clavesMes
     * @return array<int, array{bruto:float,retenciones:float,neto:float,por_clave:array<string,float>}>
     */
    private static function netosObjetivoPorLinea(
        ProgramaPago $programa,
        Collection $lineas,
        array $clavesMes,
        string $fechaEstimacion,
    ): array {
        $out = [];
        foreach ($lineas as $linea) {
            $brutosMes = [];
            $totalFila = 0.0;
            foreach ($linea->asignaciones as $asig) {
                $monto = round((float) $asig->monto, 2);
                if ($monto < 0.01) {
                    continue;
                }
                $totalFila += $monto;
                $clave = (string) $asig->clave;
                if (isset($clavesMes[$clave])) {
                    $brutosMes[$clave] = $monto;
                }
            }
            $totalFila = round($totalFila, 2);
            if ($brutosMes === [] || $totalFila < 0.01) {
                continue;
            }
            $est = self::estimarRetencionesFila(
                (int) $programa->empresa_id,
                (int) $linea->proveedor_id,
                $totalFila,
                (float) $linea->saldo_adeudado,
                $fechaEstimacion
            );
            $out[(int) $linea->id] = [
                'bruto' => (float) $est['bruto'],
                'retenciones' => (float) $est['retenciones'],
                'neto' => (float) $est['neto'],
                'por_clave' => ProgramaPagoRetencionEstimacionSupport::repartirNetoPorClave(
                    $brutosMes,
                    (float) $est['neto']
                ),
            ];
        }

        return $out;
    }

    public static function desasignar(
        ProgramaPago $programa,
        string $alcance,
        ?int $lineaId,
        ?string $clave,
        ?int $asignacionId
    ): int {
        $query = ProgramaPagoCheque::query()
            ->whereHas('linea', static fn ($q) => $q->where('programa_pago_id', $programa->id));

        if ($alcance === 'uno') {
            if ($asignacionId === null || $asignacionId <= 0) {
                throw new RuntimeException('No se indicó el cheque a quitar.');
            }
            $query->where('id', $asignacionId);
        } elseif ($alcance === 'celda') {
            if ($lineaId === null || $lineaId <= 0 || $clave === null || $clave === '') {
                throw new RuntimeException('No se indicó el mes a desasignar.');
            }
            $query->where('programa_pago_linea_id', $lineaId)->where('clave', $clave);
        } elseif ($alcance === 'linea') {
            if ($lineaId === null || $lineaId <= 0) {
                throw new RuntimeException('No se indicó el proveedor.');
            }
            $query->where('programa_pago_linea_id', $lineaId);
        } elseif ($alcance !== 'todos') {
            throw new RuntimeException('No se indicó qué cheques quitar.');
        }

        $lineasAfectadas = (clone $query)
            ->distinct()
            ->pluck('programa_pago_linea_id')
            ->map(static fn ($id) => (int) $id)
            ->filter(static fn ($id) => $id > 0)
            ->values()
            ->all();

        $n = EloquentAuditDeleteSupport::each($query);

        // Al quitar cheques se vuelve al bruto del saldo (repartido en los meses).
        if ($n > 0 && in_array($alcance, ['linea', 'todos', 'celda'], true)) {
            self::restaurarProgramadoDesdeSaldo($programa, $lineasAfectadas);
        } elseif ($n > 0 && $alcance === 'uno' && $lineasAfectadas !== []) {
            $quedan = ProgramaPagoCheque::query()
                ->whereIn('programa_pago_linea_id', $lineasAfectadas)
                ->exists();
            if (! $quedan) {
                self::restaurarProgramadoDesdeSaldo($programa, $lineasAfectadas);
            }
        }

        return $n;
    }

    /**
     * Vuelve a repartir el saldo adeudado en los meses del programa y limpia TRANSF.
     *
     * @param  list<int>  $lineaIds
     */
    private static function restaurarProgramadoDesdeSaldo(ProgramaPago $programa, array $lineaIds): void
    {
        $lineaIds = array_values(array_unique(array_filter(array_map('intval', $lineaIds))));
        if ($lineaIds === []) {
            return;
        }

        $columnas = ProgramaPagoMesesSupport::columnas(
            (string) $programa->anio_mes_inicio,
            (int) $programa->cantidad_meses,
            (bool) $programa->incluye_transf
        );
        $clavesMes = [];
        foreach ($columnas as $col) {
            if (($col['anio_mes'] ?? null) !== null) {
                $clavesMes[] = (string) $col['clave'];
            }
        }
        if ($clavesMes === []) {
            return;
        }

        $claveTransf = ProgramaPagoMesesSupport::CLAVE_TRANSF;
        $lineas = ProgramaPagoLinea::query()
            ->where('programa_pago_id', $programa->id)
            ->whereIn('id', $lineaIds)
            ->with('asignaciones')
            ->get();

        foreach ($lineas as $linea) {
            $saldo = round((float) $linea->saldo_adeudado, 2);
            $mesesUsados = [];
            foreach ($linea->asignaciones as $asig) {
                $clave = (string) $asig->clave;
                if (in_array($clave, $clavesMes, true) && (float) $asig->monto > 0.009) {
                    $mesesUsados[] = $clave;
                }
            }
            if ($mesesUsados === []) {
                $mesesUsados = $clavesMes;
            }
            $mesesUsados = array_values(array_unique($mesesUsados));
            $n = count($mesesUsados);
            if ($n < 1 || $saldo < 0.01) {
                continue;
            }

            $acum = 0.0;
            foreach ($mesesUsados as $i => $clave) {
                $monto = ($i === $n - 1)
                    ? round(max(0, $saldo - $acum), 2)
                    : round($saldo / $n, 2);
                $acum = round($acum + $monto, 2);
                ProgramaPagoAsignacion::query()->updateOrCreate(
                    [
                        'programa_pago_linea_id' => $linea->id,
                        'clave' => $clave,
                    ],
                    ['monto' => $monto]
                );
            }

            EloquentAuditDeleteSupport::each(
                ProgramaPagoAsignacion::query()
                    ->where('programa_pago_linea_id', $linea->id)
                    ->where(function ($q) use ($mesesUsados, $claveTransf) {
                        $q->where('clave', $claveTransf)
                            ->orWhereNotIn('clave', $mesesUsados);
                    })
            );
        }
    }

    /**
     * Graba propuestas ya aceptadas por el usuario. Cada propuesta se toma completa.
     *
     * @param  list<array<string, mixed>>  $propuestas
     * @return array{grabados: int, errores: list<string>, claves_ok: list<string>}
     */
    public static function persistirPropuestas(ProgramaPago $programa, array $propuestas): array
    {
        $grabados = 0;
        $errores = [];
        $clavesOk = [];

        DB::transaction(function () use ($programa, $propuestas, &$grabados, &$errores, &$clavesOk) {
            foreach ($propuestas as $prop) {
                $lineaId = (int) ($prop['linea_id'] ?? 0);
                $clave = (string) ($prop['clave'] ?? '');
                $target = round((float) ($prop['monto_programado'] ?? 0), 2);
                $cheques = is_array($prop['cheques'] ?? null) ? $prop['cheques'] : [];
                $proveedor = trim((string) ($prop['proveedor'] ?? ''));
                $etiqueta = trim($proveedor.' '.$clave);

                if ($lineaId <= 0 || ! preg_match('/^\d{4}-\d{2}$/', $clave) || $cheques === []) {
                    $errores[] = $etiqueta.': la propuesta no es válida.';
                    continue;
                }

                $linea = ProgramaPagoLinea::query()
                    ->with('asignaciones')
                    ->where('programa_pago_id', $programa->id)
                    ->where('id', $lineaId)
                    ->first();
                if ($linea === null) {
                    $errores[] = $etiqueta.': el proveedor no está en este programa.';
                    continue;
                }

                $montoActual = 0.0;
                foreach ($linea->asignaciones as $asig) {
                    if ((string) $asig->clave === $clave) {
                        $montoActual = round((float) $asig->monto, 2);
                    }
                }
                if (abs($montoActual - $target) > 0.05) {
                    $errores[] = $etiqueta.': el monto programado cambió. Volvé a asignar cheques.';
                    continue;
                }

                $modelos = [];
                $rota = false;
                $idsVistos = [];
                foreach ($cheques as $ch) {
                    $chequeId = (int) ($ch['id'] ?? 0);
                    if ($chequeId <= 0 || isset($idsVistos[$chequeId])) {
                        $errores[] = $etiqueta.': cheque inválido en la propuesta.';
                        $rota = true;
                        break;
                    }
                    $idsVistos[$chequeId] = true;
                    $disponible = self::queryCarteraDisponible((int) $programa->empresa_id)
                        ->where('id', $chequeId)
                        ->lockForUpdate()
                        ->first();
                    $usado = ProgramaPagoCheque::query()
                        ->where('cheque_id', $chequeId)
                        ->whereHas('linea', static fn ($q) => $q->where('programa_pago_id', $programa->id))
                        ->exists();
                    if ($disponible === null || $usado) {
                        $errores[] = $etiqueta.': el cheque '.(int) ($ch['nro_interno_anita'] ?? $chequeId).' ya no está disponible.';
                        $rota = true;
                        break;
                    }
                    $modelos[] = $disponible;
                }
                if ($rota) {
                    continue;
                }

                foreach ($modelos as $disponible) {
                    ProgramaPagoCheque::query()->create([
                        'programa_pago_linea_id' => $lineaId,
                        'clave' => $clave,
                        'cheque_id' => (int) $disponible->id,
                        'monto_cheque' => round((float) $disponible->monto, 2),
                        'monto_programado' => $target,
                    ]);
                    $grabados++;
                }
                $clavesOk[] = $lineaId.'|'.$clave;
            }
        });

        return ['grabados' => $grabados, 'errores' => $errores, 'claves_ok' => $clavesOk];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function listarAsignados(ProgramaPago $programa): array
    {
        $filas = ProgramaPagoCheque::query()
            ->whereHas('linea', static fn ($q) => $q->where('programa_pago_id', $programa->id))
            ->with([
                'cheque:id,numerocheque,nro_interno_anita,fechapago,monto,banco_id',
                'cheque.bancos:id,codigo,nombre',
                'linea:id,proveedor_id',
                'linea.proveedores:id,codigo,nombre',
            ])
            ->orderBy('clave')
            ->orderBy('id')
            ->get();

        $out = [];
        foreach ($filas as $fila) {
            $ch = $fila->cheque;
            $linea = $fila->linea;
            $banco = $ch?->bancos;
            $out[] = [
                'id' => (int) $fila->id,
                'linea_id' => (int) $fila->programa_pago_linea_id,
                'clave' => (string) $fila->clave,
                'cheque_id' => (int) $fila->cheque_id,
                'numerocheque' => (string) ($ch->numerocheque ?? ''),
                'nro_interno_anita' => $ch && $ch->nro_interno_anita !== null ? (int) $ch->nro_interno_anita : null,
                'fechapago' => $ch && $ch->fechapago ? (string) $ch->fechapago : '',
                'monto' => round((float) $fila->monto_cheque, 2),
                'monto_programado' => round((float) $fila->monto_programado, 2),
                'banco' => $banco ? trim(($banco->codigo ?? '').' '.($banco->nombre ?? '')) : '',
                'proveedor' => $linea && $linea->proveedores
                    ? trim(($linea->proveedores->codigo ?? '').' '.($linea->proveedores->nombre ?? ''))
                    : '',
            ];
        }

        return $out;
    }
}
