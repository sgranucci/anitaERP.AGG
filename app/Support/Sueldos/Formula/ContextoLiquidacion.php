<?php

namespace App\Support\Sueldos\Formula;

use App\ApiAnita;
use App\Models\Sueldos\Empleado_Sueldos;
use App\Models\Sueldos\Liquidacion_Sueldos;
use App\Support\Sueldos\AnitaAuxLiquidacionSupport;
use App\Support\Sueldos\AntiguedadTablaResolver;
use App\Support\Sueldos\CategoriaOrigenBases;
use App\Support\Sueldos\Lsd\LsdDetraccionSupport;
use App\Support\Sueldos\NovedadSueldosVigencia;
use App\Support\Sueldos\VacacionEscalaAntiguedad;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Entorno de evaluacion de una liquidacion para UN empleado. Resuelve:
 *  - variables: empleado.*, periodo.*, corrida.*, y escalares del concepto en
 *    curso (cantidad, valor, factor).
 *  - funciones de dominio: concepto()/im(), acum(), param(), base(),
 *    antiguedad(), dias().
 *
 * Mantiene el estado corriente de acumuladores y conceptos ya calculados, que
 * el calculador va alimentando a medida que recorre la secuencia.
 */
class ContextoLiquidacion implements EntornoFormula
{
    /** @var array<string, float|int|string> */
    private array $vars = [];

    /** @var array<int, array{codigo: string, tipos: array<int,string>, signo: int}> */
    private array $acumDefs = [];

    /** @var array<string, float> Totales corrientes de acumuladores. */
    private array $acum = [];

    /** @var array<int, float> Importe de conceptos ya calculados (codigo => importe). */
    private array $conceptos = [];

    /** @var array<string, float> Bases del empleado (codigo => valor). */
    private array $bases = [];

    /** @var array<int, float>|null Factores por codigo de concepto (hab_factor). Carga perezosa. */
    private ?array $factores = null;

    /** @var array<int, array{periodo: int, cod: string, valor: float, tipo: string}> Historico de acumuladores. */
    private array $historico = [];

    /** @var array<int, float> Valor1 de novedades de la corrida/período actual (concepto_codigo => suma). */
    private array $novedadesV1 = [];

    /** @var array<int, float> Valor2 de novedades de la corrida/período actual. */
    private array $novedadesV2 = [];

    /** @var list<array{periodo: int, cod: int, v1: float, v2: float, liq_id: int}> Histórico de novedades del empleado. */
    private array $novedadesHist = [];

    /**
     * Saldo de vacaciones por año (TVAC): anio => días (SUM dias del ledger).
     *
     * @var array<int, float>|null
     */
    private ?array $saldoVacacionesPorAnio = null;

    /**
     * IL(concepto, liquidación): legajo => importe. Clave empresa|número|concepto.
     *
     * @var array<string, array<int, float>>
     */
    private static array $importeLiquidacionCache = [];

    private ParametroSueldosResolver $parametros;

    private int $empleadoId = 0;

    private ?int $empresaId = null;

    private int $liquidacionId = 0;

    private int $periodoYm = 0;

    private int $anio = 0;

    private int $mes = 0;

    private string $tipoCorrida = 'mensual';

    /** Conceptos de días de vacaciones admitidos (420/422); vacío si no es vacaciones. */
    /** @var list<int> */
    private array $conceptosDiasVacaciones = [];

    private Carbon $fechaRef;

    private ?Carbon $fechaIngreso = null;

    private ?Carbon $fechaEgreso = null;

    /** Ventana de la corrida (periodo_desde/hasta); si falta, el mes YYYYMM. */
    private ?Carbon $periodoCorridaDesde = null;

    private ?Carbon $periodoCorridaHasta = null;

    /**
     * @param  array<int, array{codigo: string, tipos: array<int,string>, signo: int}>  $acumDefs
     */
    public function __construct(
        Empleado_Sueldos $empleado,
        Liquidacion_Sueldos $liquidacion,
        array $acumDefs,
        ParametroSueldosResolver $parametros
    ) {
        $this->acumDefs = $acumDefs;
        $this->parametros = $parametros;
        $this->empleadoId = (int) $empleado->id;
        $this->empresaId = $liquidacion->empresa_id ? (int) $liquidacion->empresa_id : null;
        $this->tipoCorrida = (string) $liquidacion->tipo;
        $this->conceptosDiasVacaciones = $this->tipoCorrida === 'vacaciones'
            ? $liquidacion->conceptosDiasVacaciones()
            : [];
        foreach ($acumDefs as $def) {
            $this->acum[strtoupper($def['codigo'])] = 0.0;
        }
        $this->cargarVariables($empleado, $liquidacion);
        $this->liquidacionId = (int) ($liquidacion->id ?? 0);
        $this->periodoYm = (int) ($liquidacion->periodo ?: ($this->anio * 100 + $this->mes));
        $this->definirVentanaCorrida($liquidacion);
        $this->cargarBases($empleado, $this->fechaRef);
        // Categoría origen T: B(1)/B(2)/B(3) salen de la tabla de la categoría
        // (no del legajo ni de un max). Origen C: quedan los del legajo.
        $this->aplicarRemuneracionDesdeCategoriaSiCorresponde($empleado);
        $this->cargarHistorico($this->empleadoId, $this->liquidacionId);
        $this->cargarNovedades();
    }

    /**
     * Si la categoría usa tabla (cat_tabla=T), pisa las 3 variables de remuneración
     * del contexto con las bases 1/2/3 de la categoría.
     */
    private function aplicarRemuneracionDesdeCategoriaSiCorresponde(Empleado_Sueldos $empleado): void
    {
        $categoriaId = (int) ($empleado->categoria_id ?? 0);
        if ($categoriaId <= 0) {
            return;
        }
        try {
            $origen = DB::table('categoria_sueldos')->where('id', $categoriaId)->value('origen_bases');
        } catch (\Throwable $e) {
            return;
        }
        if (! CategoriaOrigenBases::usaTablaCategoria($origen)) {
            return;
        }

        $b1 = (float) ($this->bases['1'] ?? 0.0);
        $b2 = (float) ($this->bases['2'] ?? 0.0);
        $b3 = (float) ($this->bases['3'] ?? 0.0);
        $this->vars['empleado.sueldo_basico'] = $b1;
        $this->vars['empleado.jornal_dia'] = $b2;
        $this->vars['empleado.jornal_hora'] = $b3;
        $this->bases['1'] = $b1;
        $this->bases['2'] = $b2;
        $this->bases['3'] = $b3;
    }

    private function cargarVariables(Empleado_Sueldos $emp, Liquidacion_Sueldos $liq): void
    {
        $fechaRef = $liq->fecha_liquidacion ?: ($liq->periodo_hasta ?: Carbon::now());
        $fechaRef = $fechaRef instanceof Carbon ? $fechaRef : Carbon::parse($fechaRef);
        $this->fechaRef = $fechaRef;
        $this->fechaIngreso = $emp->fecha_ingreso
            ? ($emp->fecha_ingreso instanceof Carbon ? $emp->fecha_ingreso : Carbon::parse($emp->fecha_ingreso))
            : null;
        $this->fechaEgreso = $emp->fecha_egreso
            ? ($emp->fecha_egreso instanceof Carbon ? $emp->fecha_egreso : Carbon::parse($emp->fecha_egreso))
            : null;
        $this->anio = (int) ($liq->periodo_anio ?: $fechaRef->year);
        $this->mes = (int) ($liq->periodo_mes ?: $fechaRef->month);

        [$antAnios, $antMeses] = $this->calcularAntiguedad($emp, $fechaRef);
        $dias = $this->diasPeriodo($liq);
        $claseEgreso = $this->claseMotivoEgreso($emp->motivoegreso_id ? (int) $emp->motivoegreso_id : 0);
        $diaEgreso = 0;
        if ($this->fechaEgreso
            && (int) $this->fechaEgreso->year === $this->anio
            && (int) $this->fechaEgreso->month === $this->mes) {
            $diaEgreso = (int) $this->fechaEgreso->day;
        }
        $codigos = $this->codigosMaestrosEmpleado($emp);
        $vag = $this->variablesAgrupamiento($emp);
        // Anita LVAC: 1 = plus (422), 2 = adelanto (420), 3 = ambos. Fuera de vacaciones = 0.
        $tipoVac = method_exists($liq, 'lvac') ? (int) $liq->lvac() : ($this->tipoCorrida === 'vacaciones' ? 3 : 0);

        $this->vars = [
            'empleado.sueldo_basico' => (float) $emp->sueldo_basico,
            'empleado.jornal_dia' => (float) $emp->jornal_dia,
            'empleado.jornal_hora' => (float) $emp->jornal_hora,
            'empleado.antiguedad_anios' => $antAnios,
            'empleado.antiguedad_meses' => $antMeses,
            'empleado.legajo' => (int) $emp->legajo,
            'empleado.sexo' => (string) $emp->sexo,
            'empleado.categoria_id' => (int) $emp->categoria_id,
            'empleado.categoria_codigo' => $codigos['categoria'],
            'empleado.agrupamiento_id' => (int) $emp->agrupamiento_id,
            'empleado.agrupamiento_codigo' => $codigos['agrupamiento'],
            'empleado.sindicato_codigo' => $codigos['sindicato'],
            'empleado.obrasocial_codigo' => $codigos['obrasocial'],
            'empleado.lugartrabajo_codigo' => $codigos['lugartrabajo'],
            'empleado.empresa_codigo' => $codigos['empresa'],
            'empleado.agrupamiento_var1' => $vag[1],
            'empleado.agrupamiento_var2' => $vag[2],
            'empleado.agrupamiento_var3' => $vag[3],
            'empleado.agrupamiento_var4' => $vag[4],
            // Anita emp_modalidad (SIJP). La detracción Ley 27.430 usa detraccion(), no el 1002.
            'empleado.modalidad_sijp' => (int) ($emp->modalidad_sijp ?? 0),
            'empleado.condicion_sijp' => (string) ($emp->condicion_sijp ?? '01'),
            'empleado.mano_obra' => is_numeric($emp->mano_obra ?? null) ? (int) $emp->mano_obra : 0,
            // Anita GRRE/GRDE / emp_grp*: espejo de los primeros 3 del pivot N (o códigos sync)
            'empleado.grupo_remuneracion' => (int) ($emp->grupo_concepto_1_codigo ?? 0),
            'empleado.grupo_deduccion' => (int) ($emp->grupo_concepto_2_codigo ?? 0),
            'empleado.grupo_concepto_1' => (int) ($emp->grupo_concepto_1_codigo ?? 0),
            'empleado.grupo_concepto_2' => (int) ($emp->grupo_concepto_2_codigo ?? 0),
            'empleado.grupo_concepto_3' => (int) ($emp->grupo_concepto_3_codigo ?? 0),
            'empleado.grupo_aporte' => 0,
            'empleado.centrocosto_id' => (int) $emp->centrocosto_id,
            'empleado.motivo_egreso_id' => (int) ($emp->motivoegreso_id ?? 0),
            'empleado.motivo_egreso_clase' => $claseEgreso,
            'empleado.tiene_egreso' => $this->fechaEgreso !== null ? 1 : 0,
            'empleado.egreso_anio' => $this->fechaEgreso ? (int) $this->fechaEgreso->year : 0,
            'empleado.egreso_mes' => $this->fechaEgreso ? (int) $this->fechaEgreso->month : 0,
            'empleado.dia_egreso' => $diaEgreso,
            'empleado.fecha_ingreso_n' => $this->fechaIngreso ? (int) $this->fechaIngreso->format('Ymd') : 0,
            'empleado.fecha_egreso_n' => $this->fechaEgreso ? (int) $this->fechaEgreso->format('Ymd') : 0,
            'periodo.dias' => $dias,
            'periodo.dias_trabajados' => $dias,
            'periodo.anio' => $this->anio,
            'periodo.mes' => $this->mes,
            'periodo.periodo' => $this->anio * 100 + $this->mes,
            'periodo.fecha_liq' => (int) $fechaRef->format('Ymd'),
            'periodo.tipo_vacaciones' => $tipoVac,
            // Anita TLQ = tlq() sobre mael_tipo_liq (parser.fc). No confundir con TLIQ.
            'periodo.tipo_liq_n' => $this->tlqAnita((string) $liq->tipo, $this->mes),
            // Anita TLIQ = tliq() según emp_men_quin (frecuencia del legajo).
            'empleado.tliq_n' => $this->tliqAnita($emp),
            'corrida.tipo' => (string) $liq->tipo,
            // Escalares del concepto en curso (los setea el calculador)
            'cantidad' => 0.0,
            'valor' => 0.0,
            'factor' => 0.0,
        ];
    }

    /**
     * Códigos Anita de maestros vinculados al empleado (SIND/OSOC/LUGT/CATE/AGRU/EACT).
     *
     * @return array{categoria: int, agrupamiento: int, sindicato: int, obrasocial: int, lugartrabajo: int, empresa: int}
     */
    private function codigosMaestrosEmpleado(Empleado_Sueldos $emp): array
    {
        $out = [
            'categoria' => 0,
            'agrupamiento' => 0,
            'sindicato' => 0,
            'obrasocial' => 0,
            'lugartrabajo' => 0,
            'empresa' => (int) ($emp->empresa_id ?? 0),
        ];
        $map = [
            'categoria' => ['categoria_sueldos', (int) ($emp->categoria_id ?? 0)],
            'agrupamiento' => ['agrupamiento_sueldos', (int) ($emp->agrupamiento_id ?? 0)],
            'sindicato' => ['sindicato_sueldos', (int) ($emp->sindicato_id ?? 0)],
            'obrasocial' => ['obrasocial_sueldos', (int) ($emp->obrasocial_id ?? 0)],
            'lugartrabajo' => ['lugartrabajo_sueldos', (int) ($emp->lugartrabajo_id ?? 0)],
        ];
        foreach ($map as $clave => [$tabla, $id]) {
            if ($id <= 0) {
                continue;
            }
            try {
                $out[$clave] = (int) (DB::table($tabla)->where('id', $id)->value('codigo') ?? 0);
            } catch (\Throwable $e) {
                $out[$clave] = 0;
            }
        }

        return $out;
    }

    /**
     * Anita VAG1..VAG4 ← agrupamiento.variable1..4 (premio fallo de caja, etc.).
     *
     * @return array{1: float, 2: float, 3: float, 4: float}
     */
    private function variablesAgrupamiento(Empleado_Sueldos $emp): array
    {
        $out = [1 => 0.0, 2 => 0.0, 3 => 0.0, 4 => 0.0];
        $id = (int) ($emp->agrupamiento_id ?? 0);
        if ($id <= 0) {
            return $out;
        }
        try {
            $row = DB::table('agrupamiento_sueldos')->where('id', $id)->first([
                'variable1', 'variable2', 'variable3', 'variable4',
            ]);
            if ($row === null) {
                return $out;
            }
            $out[1] = (float) ($row->variable1 ?? 0);
            $out[2] = (float) ($row->variable2 ?? 0);
            $out[3] = (float) ($row->variable3 ?? 0);
            $out[4] = (float) ($row->variable4 ?? 0);
        } catch (\Throwable $e) {
            // Columnas aún no migradas: VAG queda en 0.
        }

        return $out;
    }

    /**
     * @return array{0: int, 1: int} [anios, meses totales]
     */
    private function calcularAntiguedad(Empleado_Sueldos $emp, Carbon $ref): array
    {
        $anterior = VacacionEscalaAntiguedad::componentesAntiguedadAnterior(
            $emp->antiguedad_anterior
        );
        if (! $emp->fecha_ingreso) {
            $meses = $anterior['anios'] * 12 + $anterior['meses'];

            return [intdiv($meses, 12), $meses];
        }
        $ingreso = $emp->fecha_ingreso instanceof Carbon ? $emp->fecha_ingreso : Carbon::parse($emp->fecha_ingreso);
        // Anita guarda antigüedad reconocida como duración aa-mm-dd. Restarla a
        // la fecha de ingreso preserva los acarreos de meses/días antes de medir.
        $ingresoComputable = $ingreso->copy()
            ->subYears($anterior['anios'])
            ->subMonths($anterior['meses'])
            ->subDays($anterior['dias']);
        $meses = (int) $ingresoComputable->diffInMonths($ref);

        return [intdiv($meses, 12), $meses];
    }

    private function diasPeriodo(Liquidacion_Sueldos $liq): int
    {
        if ($liq->periodo_desde && $liq->periodo_hasta) {
            $d = $liq->periodo_desde instanceof Carbon ? $liq->periodo_desde : Carbon::parse($liq->periodo_desde);
            $h = $liq->periodo_hasta instanceof Carbon ? $liq->periodo_hasta : Carbon::parse($liq->periodo_hasta);

            return (int) $d->diffInDays($h) + 1;
        }

        return 30;
    }

    private function claseMotivoEgreso(int $motivoegresoId): string
    {
        if ($motivoegresoId <= 0) {
            return '';
        }
        try {
            return (string) (DB::table('motivoegreso_sueldos')->where('id', $motivoegresoId)->value('clase') ?? '');
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Carga nombrebase vigentes: si la categoría es origen T → tabla categoría;
     * si es C → bases del legajo. Espejo Anita cat_tabla.
     */
    private function cargarBases(Empleado_Sueldos $emp, Carbon $fechaRef): void
    {
        try {
            $fecha = $fechaRef->toDateString();
            $origen = null;
            $categoriaId = (int) ($emp->categoria_id ?? 0);
            if ($categoriaId > 0) {
                $origen = DB::table('categoria_sueldos')->where('id', $categoriaId)->value('origen_bases');
            }

            if ($categoriaId > 0 && CategoriaOrigenBases::usaTablaCategoria($origen)) {
                $filas = DB::table('categoria_base_sueldos as cb')
                    ->join('nombrebase_sueldos as nb', 'nb.id', '=', 'cb.nombrebase_id')
                    ->where('cb.categoria_id', $categoriaId)
                    ->where(function ($q) use ($fecha) {
                        $q->whereNull('cb.fecha_vigencia')
                            ->orWhere('cb.fecha_vigencia', '<=', $fecha);
                    })
                    ->orderBy('nb.codigo')
                    ->orderBy('cb.fecha_vigencia')
                    ->get(['nb.codigo', 'cb.valor', 'cb.fecha_vigencia']);
            } else {
                $filas = DB::table('empleado_base_sueldos as eb')
                    ->join('nombrebase_sueldos as nb', 'nb.id', '=', 'eb.nombrebase_id')
                    ->where('eb.empleado_id', (int) $emp->id)
                    ->where(function ($q) use ($fecha) {
                        $q->whereNull('eb.fecha_vigencia')
                            ->orWhere('eb.fecha_vigencia', '<=', $fecha);
                    })
                    ->orderBy('nb.codigo')
                    ->orderBy('eb.fecha_vigencia')
                    ->get(['nb.codigo', 'eb.valor', 'eb.fecha_vigencia']);
            }

            // Última vigencia por código (orderBy fecha asc → sobrescribe).
            foreach ($filas as $f) {
                $this->bases[(string) $f->codigo] = (float) $f->valor;
            }

            // Con origen T (tabla categoría) aún pueden vivir bases de legajo
            // (ej. mutual B(7) AMUPEJA). Completar códigos ausentes desde el empleado.
            if ($categoriaId > 0 && CategoriaOrigenBases::usaTablaCategoria($origen)) {
                $extra = DB::table('empleado_base_sueldos as eb')
                    ->join('nombrebase_sueldos as nb', 'nb.id', '=', 'eb.nombrebase_id')
                    ->where('eb.empleado_id', (int) $emp->id)
                    ->where(function ($q) use ($fecha) {
                        $q->whereNull('eb.fecha_vigencia')
                            ->orWhere('eb.fecha_vigencia', '<=', $fecha);
                    })
                    ->orderBy('nb.codigo')
                    ->orderBy('eb.fecha_vigencia')
                    ->get(['nb.codigo', 'eb.valor']);
                foreach ($extra as $f) {
                    $cod = (string) $f->codigo;
                    if (! isset($this->bases[$cod])) {
                        $this->bases[$cod] = (float) $f->valor;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Sin tabla de bases o esquema distinto: base() devolvera 0.
        }
    }

    /**
     * Carga los acumuladores historicos del empleado (excluye la corrida actual
     * para no auto-referenciarse en un recalculo).
     */
    private function cargarHistorico(int $empleadoId, int $liquidacionId): void
    {
        if ($empleadoId <= 0) {
            return;
        }
        try {
            $rows = DB::table('liquidacion_acumulador_sueldos')
                ->where('empleado_id', $empleadoId)
                ->when($liquidacionId > 0, fn ($q) => $q->where('liquidacion_id', '!=', $liquidacionId))
                ->get(['periodo', 'codigo', 'valor', 'tipo_corrida']);
            foreach ($rows as $r) {
                $this->historico[] = [
                    'periodo' => (int) $r->periodo,
                    'cod' => strtoupper((string) $r->codigo),
                    'valor' => (float) $r->valor,
                    'tipo' => (string) $r->tipo_corrida,
                ];
            }
        } catch (\Throwable $e) {
            // Sin tabla de historico todavia: las funciones hacia atras devuelven 0.
        }
    }

    /**
     * Carga novedades del empleado: mapa de la corrida/período actual + histórico por período.
     */
    private function cargarNovedades(): void
    {
        if ($this->empleadoId <= 0) {
            return;
        }
        try {
            $rows = DB::table('novedad_sueldos')
                ->where('empleado_id', $this->empleadoId)
                ->where('estado', '!=', 'anulada')
                ->get([
                    'liquidacion_id', 'concepto_codigo', 'valor1', 'valor2',
                    'periodo', 'fecha_desde', 'fecha_hasta',
                ]);
            foreach ($rows as $r) {
                $cod = (int) $r->concepto_codigo;
                if ($cod <= 0) {
                    continue;
                }
                // Corrida de vacaciones: solo conceptos admitidos por LVAC (plus 422 / adelanto 420 / ambos).
                if ($this->tipoCorrida === 'vacaciones'
                    && in_array($cod, [420, 422], true)
                    && ! in_array($cod, $this->conceptosDiasVacaciones, true)) {
                    continue;
                }
                $v1 = (float) $r->valor1;
                $v2 = (float) $r->valor2;
                if (NovedadSueldosVigencia::aplicaACorrida($r, $this->liquidacionId, $this->periodoYm)) {
                    $this->novedadesV1[$cod] = ($this->novedadesV1[$cod] ?? 0.0) + $v1;
                    $this->novedadesV2[$cod] = ($this->novedadesV2[$cod] ?? 0.0) + $v2;
                }
                // Histórico: one-shot por su período; recurrentes expandidas al período actual
                // y a su período base si lo tienen (VC/IC resuelven por período pedido).
                $perHist = (int) ($r->periodo ?? 0);
                if ($perHist > 0 && NovedadSueldosVigencia::aplicaAPeriodoHistorico($r, $perHist)) {
                    $this->novedadesHist[] = [
                        'periodo' => $perHist,
                        'cod' => $cod,
                        'v1' => $v1,
                        'v2' => $v2,
                        'liq_id' => (int) ($r->liquidacion_id ?? 0),
                    ];
                }
                // Para recurrentes: también registrar el período de la corrida en curso
                // si aplica (permite VC con meses atrás sobre vigencia viva).
                if (! empty($r->fecha_desde)
                    && $this->periodoYm > 0
                    && $this->periodoYm !== $perHist
                    && NovedadSueldosVigencia::aplicaAPeriodoHistorico($r, $this->periodoYm)
                ) {
                    $this->novedadesHist[] = [
                        'periodo' => $this->periodoYm,
                        'cod' => $cod,
                        'v1' => $v1,
                        'v2' => $v2,
                        'liq_id' => (int) ($r->liquidacion_id ?? 0),
                    ];
                }
            }
        } catch (\Throwable $e) {
            // Tabla ausente o sin migrar: novedad() queda en 0.
        }

        // Vacaciones: si no hay novedad 420/422, tomar días de la grilla de ausencias
        // del período (planificada/aprobada/tomada/liquidada) según LVAC.
        $this->incorporarDiasVacacionesDesdeAusencias();
    }

    /**
     * Ventana efectiva de la corrida: periodo_desde/hasta si están cargados;
     * si no, el mes calendario del período YYYYMM.
     */
    private function definirVentanaCorrida(Liquidacion_Sueldos $liq): void
    {
        try {
            if (! empty($liq->periodo_desde) && ! empty($liq->periodo_hasta)) {
                $this->periodoCorridaDesde = Carbon::parse($liq->periodo_desde)->startOfDay();
                $this->periodoCorridaHasta = Carbon::parse($liq->periodo_hasta)->endOfDay();

                return;
            }
        } catch (\Throwable $e) {
            // cae al mes
        }
        if ($this->periodoYm > 0) {
            [$ini, $fin] = NovedadSueldosVigencia::limitesPeriodo($this->periodoYm);
            $this->periodoCorridaDesde = $ini;
            $this->periodoCorridaHasta = $fin;
        }
    }

    /**
     * Anita liquida vacaciones desde el plan/grilla sin novedad ABM obligatoria.
     * Si no hay novedad explícita 420/422, suma días de ausencias por modalidad
     * (plus→422, adelanto→420) que solapan la ventana → novedad(420|422).
     */
    private function incorporarDiasVacacionesDesdeAusencias(): void
    {
        if ($this->tipoCorrida !== 'vacaciones'
            || $this->empleadoId <= 0
            || $this->periodoYm <= 0
            || $this->conceptosDiasVacaciones === []
        ) {
            return;
        }

        $faltan = [];
        foreach ($this->conceptosDiasVacaciones as $cod) {
            if ((float) ($this->novedadesV1[$cod] ?? 0.0) <= 0.5) {
                $faltan[] = $cod;
            }
        }
        if ($faltan === []) {
            return;
        }

        $ini = $this->periodoCorridaDesde;
        $fin = $this->periodoCorridaHasta;
        if ($ini === null || $fin === null) {
            return;
        }

        try {
            // Solo tramos cuya salida (fecha_desde) cae en la ventana de la corrida:
            // 1ra quincena = salidas 01–15; 2da = 16–fin de mes. Evita liquidar en la
            // 2da a quien salió en la 1ra aunque el tramo solape el día 16.
            $filas = DB::table('empleado_ausencia_sueldos as a')
                ->join('tipo_ausencia_sueldos as t', 't.id', '=', 'a.tipo_ausencia_id')
                ->where('a.empleado_id', $this->empleadoId)
                ->whereIn('a.estado', ['planificada', 'aprobada', 'tomada'])
                ->where(function ($q) {
                    $q->where('t.categoria', 'vacaciones')
                        ->orWhere('t.afecta_saldo_vacaciones', true);
                })
                ->whereDate('a.fecha_desde', '>=', $ini->toDateString())
                ->whereDate('a.fecha_desde', '<=', $fin->toDateString())
                ->get(['a.dias', 'a.modalidad_vacaciones']);
        } catch (\Throwable $e) {
            return;
        }

        $sumaPorConcepto = [];
        foreach ($filas as $fila) {
            $modalidad = (int) ($fila->modalidad_vacaciones ?? Liquidacion_Sueldos::TIPO_VACACIONES_PLUS);
            if ($modalidad === Liquidacion_Sueldos::TIPO_VACACIONES_ADELANTO) {
                $cod = 420;
            } else {
                $cod = 422;
            }
            if (! in_array($cod, $faltan, true)) {
                continue;
            }
            $sumaPorConcepto[$cod] = ($sumaPorConcepto[$cod] ?? 0.0) + (float) $fila->dias;
        }

        foreach ($sumaPorConcepto as $cod => $dias) {
            if ($dias > 0.5) {
                $this->novedadesV1[$cod] = $dias;
            }
        }
    }

    private function novedadValor(int $conceptoCodigo, int $cual): float
    {
        if ($conceptoCodigo <= 0) {
            return 0.0;
        }

        return $cual === 2
            ? (float) ($this->novedadesV2[$conceptoCodigo] ?? 0.0)
            : (float) ($this->novedadesV1[$conceptoCodigo] ?? 0.0);
    }

    private function novedadRango(int $desde, int $hasta): float
    {
        if ($desde <= 0 || $hasta < $desde) {
            return 0.0;
        }
        $suma = 0.0;
        foreach ($this->novedadesV1 as $cod => $valor) {
            if ($cod >= $desde && $cod <= $hasta) {
                $suma += $valor;
            }
        }

        return $suma;
    }

    /**
     * Anita IL(concepto, número de liquidación).
     */
    private function importeEnLiquidacion(int $concepto, int $numeroLiquidacion): float
    {
        if ($concepto <= 0 || $numeroLiquidacion <= 0) {
            return 0.0;
        }
        $legajo = (int) ($this->vars['empleado.legajo'] ?? 0);
        if ($legajo <= 0) {
            return 0.0;
        }
        $clave = ((int) $this->empresaId).'|'.$numeroLiquidacion.'|'.$concepto;
        if (! array_key_exists($clave, self::$importeLiquidacionCache)) {
            self::$importeLiquidacionCache[$clave] = $this->cargarImporteLiquidacion($concepto, $numeroLiquidacion);
        }

        return (float) (self::$importeLiquidacionCache[$clave][$legajo] ?? 0.0);
    }

    /**
     * @return array<int, float>
     */
    private function cargarImporteLiquidacion(int $concepto, int $numeroLiquidacion): array
    {
        $empresaId = (int) $this->empresaId;
        if ($empresaId <= 0) {
            return [];
        }

        $liqId = DB::table('liquidacion_sueldos')
            ->where('empresa_id', $empresaId)
            ->where('numero', $numeroLiquidacion)
            ->where('estado', '!=', 'anulada')
            ->value('id');
        if ($liqId) {
            $map = [];
            $filas = DB::table('liquidacion_detalle_sueldos as d')
                ->join('empleado_sueldos as e', 'e.id', '=', 'd.empleado_id')
                ->where('d.liquidacion_id', $liqId)
                ->where('d.concepto_codigo', $concepto)
                ->groupBy('e.legajo')
                ->selectRaw('e.legajo as legajo, SUM(d.importe) as importe')
                ->get();
            foreach ($filas as $f) {
                $map[(int) $f->legajo] = (float) $f->importe;
            }
            // Corrida ERP sin ese concepto: no tapa el historial de Anita.
            if ($map !== []) {
                return $map;
            }
        }

        try {
            $anita = (new AnitaAuxLiquidacionSupport(new ApiAnita()))
                ->valoresPorLegajoConcepto($empresaId, $numeroLiquidacion, [$concepto]);
            $map = [];
            foreach ($anita as $legajo => $porConcepto) {
                $map[(int) $legajo] = (float) ($porConcepto[$concepto]['importe'] ?? 0);
            }

            return $map;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * IC/VC: 2º arg absoluto YYYYMM (>=190001) o meses relativos
     * (0 = período de la corrida, 1 = mes anterior, …).
     */
    private function resolverPeriodoYmNovedad(int $periodoOMeses): int
    {
        if ($periodoOMeses >= 190001) {
            return $periodoOMeses;
        }
        if ($this->periodoYm <= 0) {
            return 0;
        }
        $mesesAtras = max(0, $periodoOMeses);
        $anio = (int) floor($this->periodoYm / 100);
        $mes = $this->periodoYm % 100;
        $mes -= $mesesAtras;
        while ($mes <= 0) {
            $mes += 12;
            $anio--;
        }

        return $anio * 100 + $mes;
    }

    private function novedadEnPeriodo(int $conceptoCodigo, int $periodoYm, int $cual): float
    {
        if ($conceptoCodigo <= 0 || $periodoYm <= 0) {
            return 0.0;
        }
        // SAC: IC(441,0) es el aguinaldo ya liquidado en OTRAS corridas del período.
        // La fórmula 1000 suma IM(441) aparte; si IC devolviera la novedad/importe
        // de esta misma corrida, el tope del SAC se cuenta dos veces (Perdomo 12/2026:
        // base 108.263,73 = mitad del tope − SAC, en vez del SAC completo).
        if ($cual === 1
            && $conceptoCodigo === 441
            && $periodoYm === $this->periodoYm
            && $this->tipoCorrida === 'sac'
        ) {
            return $this->importeConceptoOtrasCorridasPeriodo(441);
        }
        // Primero el mapa histórico ya expandido.
        $suma = 0.0;
        $vioHist = false;
        foreach ($this->novedadesHist as $h) {
            if ($h['cod'] === $conceptoCodigo && $h['periodo'] === $periodoYm) {
                // En el período de esta corrida, IC no toma novedades de OTRA liquidación
                // (el SAC 441 del mismo mes no tiene que inflar el 1000 de la mensual).
                $liqNov = (int) ($h['liq_id'] ?? 0);
                if ($periodoYm === $this->periodoYm
                    && $liqNov > 0
                    && $this->liquidacionId > 0
                    && $liqNov !== $this->liquidacionId
                ) {
                    continue;
                }
                $suma += $cual === 2 ? $h['v2'] : $h['v1'];
                $vioHist = true;
            }
        }
        if ($vioHist) {
            return $suma;
        }

        // Recurrentes: evaluar vigencia on-the-fly para el período pedido (VC/IC).
        try {
            $rows = DB::table('novedad_sueldos')
                ->where('empleado_id', $this->empleadoId)
                ->where('concepto_codigo', $conceptoCodigo)
                ->where('estado', '!=', 'anulada')
                ->whereNotNull('fecha_desde')
                ->get(['liquidacion_id', 'periodo', 'fecha_desde', 'fecha_hasta', 'valor1', 'valor2']);
            foreach ($rows as $r) {
                if (NovedadSueldosVigencia::aplicaAPeriodoHistorico($r, $periodoYm)) {
                    $suma += $cual === 2 ? (float) $r->valor2 : (float) $r->valor1;
                }
            }
        } catch (\Throwable $e) {
            $suma = 0.0;
        }

        if (abs($suma) > 0.0000001) {
            return $suma;
        }

        // Anita IC también lee el resultado del concepto en la liquidación del período
        // (aux/historial). Conceptos como 230 no son novedad ABM.
        if ($cual === 1) {
            return $this->importeConceptoEnPeriodo($conceptoCodigo, $periodoYm);
        }

        return 0.0;
    }

    /**
     * Importe liquidado del concepto en un período (IC / novedad_periodo).
     *
     * No suma todas las corridas del mes (duplicaba ERP+Anita). Elige UNA mensual:
     * - En el mismo período de la corrida actual: primero el importe ya calculado
     *   en esta corrida (`registrarConcepto` / im()), como Anita IC sobre el aux
     *   en curso. Sin eso, IC(110,0) en la mensual da 0 (se excluía esta liquidación
     *   y solo se aceptaban cerradas) y fórmulas como premio fallo de caja (190)
     *   quedan en cero (Riquelme / Bingo nov-2026).
     * - Si aún no se calculó en esta corrida: si la corrida es de vacaciones,
     *   la mensual liquidada de ese mes (calculada, revisada o cerrada): vacaciones
     *   de noviembre toman la mensual de noviembre aunque no esté cerrada. En el
     *   resto de las corridas solo cuenta si está cerrada. Si la mensual es
     *   borrador o no existe, IC=0 y la fórmula cae al mes anterior, como Anita.
     * - En períodos históricos (mes anterior): manda la mensual cerrada (o
     *   contabilizada/pagada). No preferir una calculada motor_erp sobre la
     *   cerrada oficial — eso inflaba 761 AJUSTE DIA (incidente BAEZ 11/2026).
     */
    private function importeConceptoEnPeriodo(int $conceptoCodigo, int $periodoYm): float
    {
        if ($conceptoCodigo <= 0 || $periodoYm <= 0 || $this->empleadoId <= 0) {
            return 0.0;
        }

        $mismoPeriodoCorrida = $periodoYm === $this->periodoYm;
        // Anita IC(concepto, 0): lee el aux de la corrida en curso (ya liquidado).
        if ($mismoPeriodoCorrida && array_key_exists($conceptoCodigo, $this->conceptos)) {
            return (float) $this->conceptos[$conceptoCodigo];
        }

        try {
            $candidatas = DB::table('liquidacion_sueldos as l')
                ->where('l.periodo', (string) $periodoYm)
                ->where('l.estado', '!=', 'anulada')
                ->whereIn('l.tipo', ['mensual', 'quincena_1', 'quincena_2'])
                ->when($this->liquidacionId > 0, fn ($q) => $q->where('l.id', '!=', $this->liquidacionId))
                ->when($this->empresaId, fn ($q) => $q->where('l.empresa_id', $this->empresaId))
                ->when($mismoPeriodoCorrida, fn ($q) => $q->whereIn(
                    'l.estado',
                    $this->tipoCorrida === 'vacaciones'
                        ? ['calculada', 'revisada', 'cerrada', 'contabilizada', 'pagada']
                        : ['cerrada', 'contabilizada', 'pagada']
                ))
                ->orderByRaw("CASE l.tipo WHEN 'mensual' THEN 0 WHEN 'quincena_2' THEN 1 ELSE 2 END")
                ->orderByRaw("CASE l.estado WHEN 'pagada' THEN 0 WHEN 'contabilizada' THEN 1 WHEN 'cerrada' THEN 2 WHEN 'revisada' THEN 3 WHEN 'calculada' THEN 4 ELSE 5 END")
                ->orderByDesc('l.id')
                ->get(['l.id', 'l.estado', 'l.tipo']);

            if ($candidatas->isEmpty()) {
                return 0.0;
            }

            // Si hay al menos una cerrada/contabilizada/pagada, descartar borradores
            // y calculadas del mismo período (duplicados de prueba / reimport).
            $oficiales = $candidatas->filter(fn ($c) => in_array(
                (string) $c->estado,
                ['cerrada', 'contabilizada', 'pagada'],
                true
            ));
            if ($oficiales->isNotEmpty()) {
                $candidatas = $oficiales->values();
            }

            $ids = $candidatas->pluck('id')->map(fn ($v) => (int) $v)->all();
            $origenPorLiq = DB::table('liquidacion_recibo_sueldos')
                ->where('empleado_id', $this->empleadoId)
                ->whereIn('liquidacion_id', $ids)
                ->pluck('origen', 'liquidacion_id');

            $elegida = null;
            foreach (['motor_erp', 'anita_auxhist', null] as $origenPref) {
                foreach ($candidatas as $c) {
                    $origen = (string) ($origenPorLiq[$c->id] ?? '');
                    if ($origenPref === null || $origen === $origenPref) {
                        $elegida = (int) $c->id;
                        break 2;
                    }
                }
            }
            if ($elegida === null) {
                $elegida = (int) $candidatas->first()->id;
            }

            return (float) DB::table('liquidacion_detalle_sueldos')
                ->where('empleado_id', $this->empleadoId)
                ->where('concepto_codigo', $conceptoCodigo)
                ->where('liquidacion_id', $elegida)
                ->sum('importe');
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    /**
     * VC(concepto, mesesAtras|periodoYYYYMM): valor1 histórico.
     * Si el 2º arg >= 190001 se interpreta como período YYYYMM; si no, meses hacia atrás (mín. 1).
     */
    private function novedadHist(int $conceptoCodigo, int $mesesOPeriodo): float
    {
        if ($conceptoCodigo <= 0) {
            return 0.0;
        }
        if ($mesesOPeriodo >= 190001) {
            return $this->novedadEnPeriodo($conceptoCodigo, $mesesOPeriodo, 1);
        }
        // VC histórico: meses atrás con mínimo 1 (compat Anita).
        $periodo = $this->resolverPeriodoYmNovedad(max(1, $mesesOPeriodo));

        return $this->novedadEnPeriodo($conceptoCodigo, $periodo, 1);
    }

    // ---- API que usa el calculador ----

    /**
     * Fija los escalares del concepto en curso, para que la formula de importe
     * pueda referirse a cantidad/valor/factor.
     */
    public function setEscalares(float $cantidad, float $valor, float $factor): void
    {
        $this->vars['cantidad'] = $cantidad;
        $this->vars['valor'] = $valor;
        $this->vars['factor'] = $factor;
    }

    public function registrarConcepto(int $codigo, float $importe): void
    {
        $this->conceptos[$codigo] = $importe;
    }

    /**
     * Suma el importe del concepto a los acumuladores. Regla:
     *   - override excluir  => no suma aunque el tipo coincida.
     *   - override incluir  => suma con el signo del override (aunque el tipo no coincida).
     *   - sin override      => suma si el tipo esta en tipos_incluye, con el signo del acumulador.
     *
     * @param  array<string, array{signo: int, excluir: bool}>  $overrides  keyed por codigo de acumulador
     */
    public function aplicarAcumuladores(string $tipoConcepto, float $importe, array $overrides = []): void
    {
        foreach ($this->acumDefs as $def) {
            $cod = strtoupper($def['codigo']);
            if (array_key_exists($cod, $overrides)) {
                if ($overrides[$cod]['excluir']) {
                    continue;
                }
                $this->acum[$cod] = ($this->acum[$cod] ?? 0.0) + $overrides[$cod]['signo'] * $importe;

                continue;
            }
            if (in_array($tipoConcepto, $def['tipos'], true)) {
                $this->acum[$cod] = ($this->acum[$cod] ?? 0.0) + $def['signo'] * $importe;
            }
        }
    }

    /**
     * @return array<string, float>
     */
    public function acumuladores(): array
    {
        return $this->acum;
    }

    /**
     * Neto parcial de la corrida (Anita TG): haberes + asignaciones − descuentos.
     * Se usa como acum("NETO") porque no existe acumulador físico NETO.
     */
    public function netoParcial(): float
    {
        return round(
            (float) ($this->acum['REM'] ?? 0.0)
            + (float) ($this->acum['NOREM'] ?? 0.0)
            + (float) ($this->acum['ASIG'] ?? 0.0)
            - (float) ($this->acum['DESC'] ?? 0.0),
            2
        );
    }

    /**
     * Snapshot para el debugger de fórmulas (no muta estado).
     *
     * @return array{
     *   variables: array<string, float|int|string>,
     *   acumuladores: array<string, float>,
     *   conceptos_calculados: array<int, float>,
     *   novedades_v1: array<int, float>,
     *   novedades_v2: array<int, float>,
     *   bases: array<string, float>
     * }
     */
    public function snapshotDebug(): array
    {
        ksort($this->vars);
        $acum = $this->acum;
        $acum['NETO'] = $this->netoParcial();
        ksort($acum);
        $conceptos = $this->conceptos;
        ksort($conceptos);
        $bases = $this->bases;
        ksort($bases);

        return [
            'variables' => $this->vars,
            'acumuladores' => $acum,
            'conceptos_calculados' => $conceptos,
            'novedades_v1' => $this->novedadesV1,
            'novedades_v2' => $this->novedadesV2,
            'bases' => $bases,
        ];
    }

    // ---- EntornoFormula ----

    public function variable(string $ruta)
    {
        return $this->vars[$ruta] ?? null;
    }

    public function existeFuncion(string $nombre): bool
    {
        return in_array(strtolower($nombre), [
            'concepto', 'im', 'im_rango', 'concepto_rango', 'factor', 'base_num', 'acum', 'param', 'p', 'base', 'antiguedad', 'ant', 'dias',
            // funciones "hacia atras" (historico)
            'acum_hist', 'mejor_rem_semestre', 'prom_rem_semestre', 'mejor_rem_meses',
            'dias_semestre', 'dias_trabajados_semestre', 'dias_mes', 'dias_trabajados_mes',
            'antiguedad_245', 'antiguedad_meses',
            // Ganancias 4ta
            'ganancias', 'ganancia_linea',
            // Dominio Anita (stubs / parciales hasta tener novedades y tablas auxiliares)
            'novedad', 'novedad2', 'novedad_rango', 'novedad_periodo', 'novedad_hist',
            'novedad_empresa', 'novedad2_empresa',
            'dias_trabajados', 'dias_no_trabajados', 'dias_del_mes', 'meses_trabajados',
            'im_liquidacion', 'im_empresa', 'valor_liquidacion', 'cantidad_liquidacion',
            'aux_rango', 'acum_periodos', 'acum_variable_periodos', 'acum_anio', 'mejor_mes_acum',
            'acum_cantidad_concepto', 'acum_valor_concepto', 'acum_importe_concepto', 'acum_importe_por_concepto',
            'aguinaldo', 'cantidad_vacaciones', 'dias_vacaciones', 'total_vacaciones',
            'cantidad_asignacion', 'importe_asignacion', 'tabla_empleado', 'descuento_bruto',
            'base_categoria', 'es_empresa_madre', 'es_asociacion', 'im_concepto_rem', 'val',
            'antiguedad_tabla', 'detraccion', 'detraccion_lsd',
        ], true);
    }

    public function funcion(string $nombre, array $args)
    {
        switch (strtolower($nombre)) {
            case 'concepto':
            case 'im':
                $cod = (int) ($args[0] ?? 0);

                return $this->conceptos[$cod] ?? 0.0;
            case 'im_rango':
            case 'concepto_rango':
                // Anita IR(desde, hasta): suma de importes de conceptos en rango.
                return $this->imRango((int) ($args[0] ?? 0), (int) ($args[1] ?? 0));
            case 'factor':
                // Anita F(n): factor (hab_factor) del concepto n. Sin argumento
                // devuelve el factor del concepto en curso.
                if (! isset($args[0])) {
                    return (float) ($this->vars['factor'] ?? 0.0);
                }

                return $this->factorConcepto((int) $args[0]);
            case 'base_num':
                // Anita B(n): base de calculo numerica. 1/2/3 = basico/jornal dia/hora;
                // resto = base del empleado por codigo numerico de nombrebase.
                return $this->baseNum((int) ($args[0] ?? 0));
            case 'acum':
                $cod = strtoupper((string) ($args[0] ?? ''));
                // Anita TG → NETO: no hay acumulador físico; se deriva del parcial.
                if ($cod === 'NETO') {
                    return $this->netoParcial();
                }

                return $this->acum[$cod] ?? 0.0;
            case 'param':
            case 'p':
                return $this->parametros->valor((string) ($args[0] ?? ''));
            case 'base':
                $cod = strtoupper((string) ($args[0] ?? ''));

                return $this->bases[$cod] ?? 0.0;
            case 'antiguedad':
            case 'ant':
                return $this->vars['empleado.antiguedad_anios'];
            case 'antiguedad_meses':
                return $this->vars['empleado.antiguedad_meses'];
            case 'dias':
                return $this->vars['periodo.dias'];

            // ---- funciones hacia atras (historico) ----
            case 'acum_hist':
                // acum_hist(codigo, desde_yyyymm, hasta_yyyymm [, op])
                return $this->acumHist(
                    (string) ($args[0] ?? ''),
                    (int) ($args[1] ?? 0),
                    (int) ($args[2] ?? 999912),
                    (string) ($args[3] ?? 'sum')
                );
            case 'mejor_rem_semestre':
                // mejor_rem_semestre([codigo]) codigo por defecto REM
                return $this->mejorRemSemestre(strtoupper((string) ($args[0] ?? 'REM')));
            case 'prom_rem_semestre':
                return $this->promRemSemestre(strtoupper((string) ($args[0] ?? 'REM')));
            case 'mejor_rem_meses':
                // mejor_rem_meses(cantidad_meses [, codigo])
                return $this->mejorRemMeses((int) ($args[0] ?? 6), strtoupper((string) ($args[1] ?? 'REM')));
            case 'dias_semestre':
                return $this->diasSemestre();
            case 'dias_trabajados_semestre':
                return $this->diasTrabajadosSemestre();
            case 'dias_mes':
                return $this->diasMes();
            case 'dias_trabajados_mes':
                return $this->diasTrabajadosMes();
            case 'antiguedad_245':
                return $this->antiguedad245();
            case 'ganancias':
                // Retencion del mes (linea RET_GANANCIAS del plan).
                return $this->gananciaLineaResultado('RET_GANANCIAS');
            case 'ganancia_linea':
                return $this->gananciaLineaResultado((string) ($args[0] ?? 'RET_GANANCIAS'));

            case 'novedad':
                return $this->novedadValor((int) ($args[0] ?? 0), 1);
            case 'novedad2':
                return $this->novedadValor((int) ($args[0] ?? 0), 2);
            case 'novedad_rango':
                return $this->novedadRango((int) ($args[0] ?? 0), (int) ($args[1] ?? 0));
            case 'novedad_periodo':
                // Anita IC(concepto, n): n=0 período actual, n=1 mes anterior, o YYYYMM.
                return $this->novedadEnPeriodo(
                    (int) ($args[0] ?? 0),
                    $this->resolverPeriodoYmNovedad((int) ($args[1] ?? 0)),
                    1
                );
            case 'novedad_hist':
                return $this->novedadHist((int) ($args[0] ?? 0), (int) ($args[1] ?? 1));
            // ---- Dominio Anita: stubs seguros (0) hasta cablear aux / otras tablas ----
            case 'novedad_empresa':
            case 'novedad2_empresa':
            case 'im_liquidacion':
                // Anita IL(concepto, nro_liquidacion): importe de ese concepto
                // en otra corrida. Primero el ERP; si esa corrida no está
                // importada, auxhist.
                return $this->importeEnLiquidacion((int) ($args[0] ?? 0), (int) ($args[1] ?? 0));
            case 'im_empresa':
            case 'valor_liquidacion':
            case 'cantidad_liquidacion':
            case 'aux_rango':
            case 'acum_periodos':
            case 'acum_variable_periodos':
            case 'acum_anio':
            case 'mejor_mes_acum':
            case 'acum_cantidad_concepto':
            case 'acum_valor_concepto':
            case 'acum_importe_concepto':
            case 'acum_importe_por_concepto':
            case 'aguinaldo':
            case 'cantidad_vacaciones':
            case 'dias_vacaciones':
                // Sin args: saldo total. Con año: saldo de ese período.
                return $this->saldoVacaciones((int) ($args[0] ?? 0));
            case 'total_vacaciones':
                // Anita TVAC(anio [, tipo]): saldo de días del año en el ledger ERP.
                // El 2º arg (tipo Anita) se ignora: el ledger no discrimina tipo.
                return $this->saldoVacaciones((int) ($args[0] ?? 0));
            case 'cantidad_asignacion':
            case 'importe_asignacion':
            case 'tabla_empleado':
                return 0.0;
            case 'descuento_bruto':
                // Anita DTBR(concepto): factor del haber si no se liquidó ya en el período.
                return $this->descuentoBruto((int) ($args[0] ?? 0));
            case 'detraccion':
            case 'detraccion_lsd':
                // Ley 27.430 art. 4. Reemplaza la fórmula Anita del 1002.
                // En SAC el cupo es la mitad del mensual (3501,84 si el mes es 7003,68).
                return LsdDetraccionSupport::importeParaFormula(
                    $this->parametros,
                    (int) round((float) ($this->vars['periodo.dias_trabajados'] ?? $this->vars['periodo.dias'] ?? 30)),
                    (int) ($this->vars['empleado.modalidad_sijp'] ?? 0),
                    (string) ($this->vars['empleado.condicion_sijp'] ?? '01'),
                    (float) ($this->acum['REM'] ?? 0),
                    $this->tipoCorrida,
                );
            case 'base_categoria':
            case 'im_concepto_rem':
                return 0.0;
            case 'antiguedad_tabla':
                // Anita ANT(tabla): suma % de tramos con anio <= años de antigüedad.
                return AntiguedadTablaResolver::porcentaje(
                    (int) ($args[0] ?? 0),
                    (float) ($this->vars['empleado.antiguedad_anios'] ?? 0),
                    $this->empresaId
                );
            case 'dias_trabajados':
                return (float) ($this->vars['periodo.dias_trabajados'] ?? $this->vars['periodo.dias'] ?? 0);
            case 'dias_no_trabajados':
                $tot = (float) ($this->vars['periodo.dias'] ?? 30);
                $trab = (float) ($this->vars['periodo.dias_trabajados'] ?? $tot);

                return max(0.0, $tot - $trab);
            case 'dias_del_mes':
                return (float) ($this->vars['periodo.dias'] ?? 30);
            case 'meses_trabajados':
                return (float) ($this->vars['empleado.antiguedad_meses'] ?? 0);
            case 'es_empresa_madre':
            case 'es_asociacion':
                return 0.0;
            case 'val':
                return 1.0;
        }

        return 0.0;
    }

    /**
     * Anita TVAC / CANTVAC / DVAC: saldo de días de vacaciones del ledger ERP
     * (empleado_cuota_movimiento_sueldos). anio=0 → suma de todos los años.
     */
    private function saldoVacaciones(int $anio): float
    {
        if ($this->saldoVacacionesPorAnio === null) {
            $this->saldoVacacionesPorAnio = [];
            try {
                $filas = DB::table('empleado_cuota_movimiento_sueldos')
                    ->where('empleado_id', $this->empleadoId)
                    ->selectRaw('anio_periodo, SUM(dias) as saldo')
                    ->groupBy('anio_periodo')
                    ->get();
                foreach ($filas as $f) {
                    $this->saldoVacacionesPorAnio[(int) $f->anio_periodo] = (float) $f->saldo;
                }
            } catch (\Throwable $e) {
                $this->saldoVacacionesPorAnio = [];
            }
        }

        if ($anio > 0) {
            return (float) ($this->saldoVacacionesPorAnio[$anio] ?? 0.0);
        }

        return (float) array_sum($this->saldoVacacionesPorAnio);
    }

    /**
     * Suma los importes de los conceptos cuyo código está en [desde, hasta].
     * Equivale a IR(desde, hasta) de Anita.
     */
    private function imRango(int $desde, int $hasta): float
    {
        if ($hasta < $desde) {
            [$desde, $hasta] = [$hasta, $desde];
        }
        $suma = 0.0;
        foreach ($this->conceptos as $cod => $importe) {
            if ($cod >= $desde && $cod <= $hasta) {
                $suma += (float) $importe;
            }
        }

        return $suma;
    }

    /**
     * Factor (hab_factor) de un concepto por codigo. Carga perezosa cacheada.
     */
    private function factorConcepto(int $codigo): float
    {
        if ($this->factores === null) {
            $this->factores = [];
            try {
                $filas = DB::table('concepto_sueldos')->get(['codigo', 'factor']);
                foreach ($filas as $f) {
                    $this->factores[(int) $f->codigo] = (float) $f->factor;
                }
            } catch (\Throwable $e) {
                // sin tabla: factor 0
            }
        }

        return $this->factores[$codigo] ?? 0.0;
    }

    /**
     * Anita tlq() (parser.fc): código numérico del tipo de maeliq.
     * Biyemas: mensuales suelen ser MENSUAL_SQUIN (=3); finales del mismo corte también.
     */
    private function tlqAnita(string $tipoCorrida, int $mes): int
    {
        return match ($tipoCorrida) {
            'quincena_1' => 1,
            'quincena_2' => 2,
            'mensual', 'final' => 3, // MAEL_MENSUAL_SQUIN (FFEP/ART fija usa TLQ=3)
            'semanal' => 4,
            'vacaciones' => 5,
            'sac' => ($mes >= 7 ? 7 : 6), // 1er / 2do aguinaldo
            'ajuste' => 8, // MAEL_ESP_CRET (aprox.)
            default => 3,
        };
    }

    /**
     * Anita tliq(): frecuencia de liquidación del legajo (emp_men_quin).
     */
    private function tliqAnita(Empleado_Sueldos $emp): int
    {
        $menQuin = (int) ($emp->codigo_liquidacion ?? 0);
        if ($menQuin === 1) {
            // Quincenal: 1 o 2 según corrida actual.
            return $this->tipoCorrida === 'quincena_2' ? 2 : 1;
        }
        if ($menQuin === 2) {
            return 3;
        }

        return 4;
    }

    /**
     * Anita DTBR(concepto): devuelve hab_factor del concepto si aún no se
     * liquidó en otra corrida del mismo período; si ya hay importe, 0.
     */
    private function descuentoBruto(int $codigoConcepto): float
    {
        if ($codigoConcepto <= 0) {
            return 0.0;
        }

        $factor = $this->factorConcepto($codigoConcepto);
        if (abs($factor) < 0.0000001) {
            return 0.0;
        }

        // Ley 27.430: el SAC detrae la mitad del cupo mensual. El 1002 de la
        // mensual y el del SAC son cupos distintos (diciembre: 7003,68 y 3501,84).
        $esDetraccionSac = $codigoConcepto === 1002 && $this->tipoCorrida === 'sac';
        if ($esDetraccionSac) {
            $factor = round($factor / 2, 2);
        }

        // Ya calculado en esta corrida.
        if (isset($this->conceptos[$codigoConcepto]) && abs($this->conceptos[$codigoConcepto]) > 0.0000001) {
            return 0.0;
        }

        // Otras corridas del mismo período / mismo legajo.
        // El 1002 de SAC no consume el cupo de la mensual, ni al revés.
        if ($this->empleadoId > 0 && $this->periodoYm > 0) {
            try {
                $ya = (float) DB::table('liquidacion_detalle_sueldos as d')
                    ->join('liquidacion_recibo_sueldos as r', 'r.id', '=', 'd.recibo_id')
                    ->join('liquidacion_sueldos as l', 'l.id', '=', 'r.liquidacion_id')
                    ->where('r.empleado_id', $this->empleadoId)
                    ->where('d.concepto_codigo', $codigoConcepto)
                    ->where('l.periodo', (string) $this->periodoYm)
                    ->when($this->liquidacionId > 0, fn ($q) => $q->where('l.id', '!=', $this->liquidacionId))
                    ->when($codigoConcepto === 1002 && $this->tipoCorrida === 'sac', fn ($q) => $q->where('l.tipo', 'sac'))
                    ->when($codigoConcepto === 1002 && $this->tipoCorrida !== 'sac', fn ($q) => $q->where('l.tipo', '!=', 'sac'))
                    ->sum('d.importe');
                if (abs($ya) > 0.0000001) {
                    return 0.0;
                }
            } catch (\Throwable $e) {
                // sin tablas: usa factor
            }
        }

        return $factor;
    }

    /**
     * Importe del concepto en otras liquidaciones del mismo período (no esta corrida).
     */
    private function importeConceptoOtrasCorridasPeriodo(int $conceptoCodigo): float
    {
        if ($conceptoCodigo <= 0 || $this->empleadoId <= 0 || $this->periodoYm <= 0) {
            return 0.0;
        }
        try {
            return (float) DB::table('liquidacion_detalle_sueldos as d')
                ->join('liquidacion_sueldos as l', 'l.id', '=', 'd.liquidacion_id')
                ->where('d.empleado_id', $this->empleadoId)
                ->where('d.concepto_codigo', $conceptoCodigo)
                ->where('l.periodo', (string) $this->periodoYm)
                ->where('l.estado', '!=', 'anulada')
                ->when($this->liquidacionId > 0, fn ($q) => $q->where('l.id', '!=', $this->liquidacionId))
                ->when($this->empresaId, fn ($q) => $q->where('l.empresa_id', $this->empresaId))
                ->sum('d.importe');
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    /**
     * Base de calculo numerica estilo Anita B(n).
     */
    private function baseNum(int $n): float
    {
        switch ($n) {
            case 1:
                return (float) ($this->vars['empleado.sueldo_basico'] ?? 0.0);
            case 2:
                return (float) ($this->vars['empleado.jornal_dia'] ?? 0.0);
            case 3:
                return (float) ($this->vars['empleado.jornal_hora'] ?? 0.0);
        }

        return $this->bases[(string) $n] ?? 0.0;
    }

    /**
     * Lee un valor ya calculado de la planilla de Ganancias (snapshot).
     */
    private function gananciaLineaResultado(string $codigo): float
    {
        if ($this->empleadoId <= 0 || $this->anio <= 0 || $this->mes <= 0) {
            return 0.0;
        }
        try {
            $v = DB::table('ganancia_resultado_sueldos')
                ->where('empleado_id', $this->empleadoId)
                ->where('anio', $this->anio)
                ->where('mes', $this->mes)
                ->where('linea_codigo', strtoupper($codigo))
                ->value('valor');

            return (float) ($v ?? 0);
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    // ---- calculo hacia atras ----

    /**
     * @return array{0: int, 1: int} [desde_yyyymm, hasta_yyyymm] del semestre en curso.
     */
    private function semestrePeriodos(): array
    {
        if ($this->mes <= 6) {
            return [$this->anio * 100 + 1, $this->anio * 100 + 6];
        }

        return [$this->anio * 100 + 7, $this->anio * 100 + 12];
    }

    /**
     * @return array{0: Carbon, 1: Carbon} [desde, hasta] fechas del semestre.
     */
    private function semestreFechas(): array
    {
        if ($this->mes <= 6) {
            return [Carbon::create($this->anio, 1, 1), Carbon::create($this->anio, 6, 30)];
        }

        return [Carbon::create($this->anio, 7, 1), Carbon::create($this->anio, 12, 31)];
    }

    /**
     * Suma/max/min/prom de un acumulador historico por periodo en un rango.
     */
    private function acumHist(string $codigo, int $desde, int $hasta, string $op): float
    {
        $cod = strtoupper($codigo);
        // Sumar por periodo (varias corridas de un mismo mes se suman).
        $porPeriodo = [];
        foreach ($this->historico as $h) {
            if ($h['cod'] !== $cod || $h['periodo'] < $desde || $h['periodo'] > $hasta) {
                continue;
            }
            $porPeriodo[$h['periodo']] = ($porPeriodo[$h['periodo']] ?? 0.0) + $h['valor'];
        }
        if (empty($porPeriodo)) {
            return 0.0;
        }

        return match (strtolower($op)) {
            'max' => (float) max($porPeriodo),
            'min' => (float) min($porPeriodo),
            'prom', 'avg' => array_sum($porPeriodo) / count($porPeriodo),
            'count' => (float) count($porPeriodo),
            default => (float) array_sum($porPeriodo),
        };
    }

    /**
     * Mejor remuneracion mensual del semestre (Ley 27.073). Toma corridas
     * mensuales; si no hay historico usa el acumulador corriente.
     */
    private function mejorRemSemestre(string $codigo): float
    {
        [$d, $h] = $this->semestrePeriodos();
        $cod = strtoupper($codigo);
        $porPeriodo = [];
        foreach ($this->historico as $reg) {
            if ($reg['cod'] !== $cod || $reg['periodo'] < $d || $reg['periodo'] > $h) {
                continue;
            }
            if (! in_array($reg['tipo'], ['mensual', 'quincena_1', 'quincena_2'], true)) {
                continue;
            }
            $porPeriodo[$reg['periodo']] = ($porPeriodo[$reg['periodo']] ?? 0.0) + $reg['valor'];
        }
        $mejorHist = empty($porPeriodo) ? 0.0 : (float) max($porPeriodo);
        // Considera tambien el mes corriente que aun no esta en el historico.
        $corriente = $this->acum[$cod] ?? 0.0;

        return max($mejorHist, $corriente);
    }

    private function promRemSemestre(string $codigo): float
    {
        [$d, $h] = $this->semestrePeriodos();

        return $this->acumHist($codigo, $d, $h, 'prom');
    }

    /**
     * Mejor remuneracion de los ultimos N meses (para art. 245 normal/habitual).
     */
    private function mejorRemMeses(int $meses, string $codigo): float
    {
        $meses = max(1, $meses);
        $ref = Carbon::create($this->anio, $this->mes, 1);
        $desdeC = (clone $ref)->subMonths($meses - 1);
        $desde = $desdeC->year * 100 + $desdeC->month;
        $hasta = $this->anio * 100 + $this->mes;
        $mejorHist = $this->acumHist($codigo, $desde, $hasta, 'max');
        $corriente = $this->acum[strtoupper($codigo)] ?? 0.0;

        return max($mejorHist, $corriente);
    }

    private function diasSemestre(): int
    {
        [$d, $h] = $this->semestreFechas();

        return (int) $d->diffInDays($h) + 1;
    }

    private function diasTrabajadosSemestre(): int
    {
        [$semD, $semH] = $this->semestreFechas();
        $ini = $this->fechaIngreso && $this->fechaIngreso->gt($semD) ? $this->fechaIngreso->copy() : $semD->copy();
        $fin = $semH->copy();
        if ($this->fechaEgreso && $this->fechaEgreso->lt($fin)) {
            $fin = $this->fechaEgreso->copy();
        }
        if ($fin->lt($ini)) {
            return 0;
        }

        return (int) $ini->diffInDays($fin) + 1;
    }

    private function diasMes(): int
    {
        return (int) Carbon::create($this->anio, $this->mes, 1)->daysInMonth;
    }

    private function diasTrabajadosMes(): int
    {
        $mesD = Carbon::create($this->anio, $this->mes, 1);
        $mesH = (clone $mesD)->endOfMonth();
        $ini = $this->fechaIngreso && $this->fechaIngreso->gt($mesD) ? $this->fechaIngreso->copy() : $mesD->copy();
        $fin = $mesH->copy();
        if ($this->fechaEgreso && $this->fechaEgreso->lt($fin)) {
            $fin = $this->fechaEgreso->copy();
        }
        if ($fin->lt($ini)) {
            return 0;
        }

        return (int) $ini->diffInDays($fin) + 1;
    }

    /**
     * Antiguedad en anios computando fraccion mayor a 3 meses como un anio mas
     * (art. 245 LCT). Usa fecha de egreso si existe, si no la fecha de referencia.
     */
    private function antiguedad245(): int
    {
        if (! $this->fechaIngreso) {
            return (int) ($this->vars['empleado.antiguedad_anios'] ?? 0);
        }
        $fin = $this->fechaEgreso ?: $this->fechaRef;
        $meses = $this->fechaIngreso->diffInMonths($fin);
        $anios = intdiv($meses, 12);
        $resto = $meses % 12;

        return $resto > 3 ? $anios + 1 : $anios;
    }
}
