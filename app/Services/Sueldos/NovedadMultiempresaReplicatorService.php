<?php

namespace App\Services\Sueldos;

use App\Models\Sueldos\Concepto_Sueldos;
use App\Models\Sueldos\Empleado_Ausencia_Sueldos;
use App\Models\Sueldos\Empleado_Sueldos;
use App\Models\Sueldos\Novedad_Sueldos;
use App\Support\Sueldos\EmpleadoEstados;
use App\Support\Sueldos\NovedadSueldosCatalogo;
use Illuminate\Support\Collection;

/**
 * Replica novedades y ausencias de vacaciones al mismo legajo en otras empresas.
 * No replica conceptos ajenos (p. ej. 196 guardería): solo vacaciones.
 * Evita recursión con el flag estático $replicando.
 */
class NovedadMultiempresaReplicatorService
{
    private static bool $replicando = false;

    /**
     * Códigos de vacaciones que se propagan multiempresa aunque el momento
     * no sea vacaciones* (p. ej. 430 descuento en mensual).
     *
     * @var list<int>
     */
    public const CONCEPTOS_VACACIONES = [420, 422, 423, 430];

    private AusenciaNovedadSyncService $novedadSync;

    private DevengamientoVacacionesService $devengamiento;

    public function __construct(
        AusenciaNovedadSyncService $novedadSync,
        DevengamientoVacacionesService $devengamiento
    ) {
        $this->novedadSync = $novedadSync;
        $this->devengamiento = $devengamiento;
    }

    /**
     * ¿Esta novedad es de vacaciones y debe copiarse a otras empresas?
     * Incluye 420/422/423/430 y cualquier concepto con momento vacaciones*.
     */
    public static function esNovedadVacacionesReplicable(Novedad_Sueldos $novedad): bool
    {
        $codigo = (int) ($novedad->concepto_codigo ?? 0);
        if (in_array($codigo, self::CONCEPTOS_VACACIONES, true)) {
            return true;
        }

        $momento = null;
        if ($novedad->relationLoaded('concepto') && $novedad->concepto) {
            $momento = (string) ($novedad->concepto->momento ?? '');
        } elseif ($codigo > 0) {
            $momento = (string) (Concepto_Sueldos::query()
                ->where('codigo', $codigo)
                ->value('momento') ?? '');
        } elseif ((int) ($novedad->concepto_id ?? 0) > 0) {
            $momento = (string) (Concepto_Sueldos::query()
                ->where('id', (int) $novedad->concepto_id)
                ->value('momento') ?? '');
        }

        return $momento !== '' && str_starts_with($momento, 'vacaciones');
    }

    /**
     * @return Collection<int, Empleado_Sueldos>
     */
    public function hermanos(Empleado_Sueldos $empleado): Collection
    {
        $legajo = (int) ($empleado->legajo ?? 0);
        if ($legajo <= 0) {
            return collect();
        }

        return Empleado_Sueldos::query()
            ->where('legajo', $legajo)
            ->where('id', '!=', (int) $empleado->id)
            ->where('estado', EmpleadoEstados::ACTIVO)
            ->get();
    }

    /**
     * Replica novedades de vacaciones del empleado a legajos activos del mismo legajo en otras empresas.
     * Ignora conceptos ajenos (guardería, horas, etc.).
     *
     * @param  list<int>|null  $novedadIds  null/vacío = todas las no anuladas de vacaciones
     * @return array{hermanos: int, replicadas: int, empresas: list<string>}
     */
    public function replicarNovedadesEmpleado(Empleado_Sueldos $empleado, ?array $novedadIds = null): array
    {
        $hermanos = $this->hermanos($empleado)->loadMissing('empresa:id,nombre,codigo');
        $empresas = $hermanos
            ->map(function (Empleado_Sueldos $h) {
                $emp = $h->empresa;
                if (! $emp) {
                    return 'Empresa #'.$h->empresa_id;
                }
                $codigo = trim((string) ($emp->codigo ?? ''));

                return $codigo !== '' ? $codigo.' — '.$emp->nombre : (string) $emp->nombre;
            })
            ->values()
            ->all();

        if ($hermanos->isEmpty()) {
            return ['hermanos' => 0, 'replicadas' => 0, 'empresas' => []];
        }

        $query = Novedad_Sueldos::query()
            ->with('concepto:id,codigo,momento')
            ->where('empleado_id', (int) $empleado->id)
            ->where('estado', '!=', NovedadSueldosCatalogo::ESTADO_ANULADA);

        $ids = array_values(array_filter(array_map('intval', $novedadIds ?? [])));
        if ($ids !== []) {
            $query->whereIn('id', $ids);
        }

        $novedades = $query->orderBy('id')->get()
            ->filter(fn (Novedad_Sueldos $n) => self::esNovedadVacacionesReplicable($n))
            ->values();

        foreach ($novedades as $novedad) {
            $this->replicarNovedad($novedad);
        }

        return [
            'hermanos' => $hermanos->count(),
            'replicadas' => $novedades->count(),
            'empresas' => $empresas,
        ];
    }

    /**
     * @param  list<int>|null  $empresaIds  null = todas las empresas con el mismo legajo activo
     * @return int legajos destino escritos
     */
    public function replicarNovedad(Novedad_Sueldos $origen, ?array $empresaIds = null): int
    {
        if (self::$replicando) {
            return 0;
        }

        if (! self::esNovedadVacacionesReplicable($origen)) {
            return 0;
        }

        $empleado = Empleado_Sueldos::find($origen->empleado_id);
        if (! $empleado) {
            return 0;
        }

        $hermanos = $this->hermanos($empleado);
        if ($empresaIds !== null) {
            $permitidas = array_fill_keys(array_map('intval', $empresaIds), true);
            $hermanos = $hermanos
                ->filter(fn (Empleado_Sueldos $h) => isset($permitidas[(int) $h->empresa_id]))
                ->values();
        }
        if ($hermanos->isEmpty()) {
            return 0;
        }

        self::$replicando = true;
        try {
            foreach ($hermanos as $hermano) {
                $existente = $this->buscarNovedadHermana($origen, $hermano);
                $payload = [
                    'empresa_id' => (int) $hermano->empresa_id,
                    'liquidacion_id' => null,
                    'empleado_id' => (int) $hermano->id,
                    'concepto_id' => (int) $origen->concepto_id,
                    'concepto_codigo' => (int) $origen->concepto_codigo,
                    'valor1' => $origen->valor1,
                    'valor2' => $origen->valor2,
                    'estado' => (string) $origen->estado,
                    'fecha_vto' => $origen->fecha_vto,
                    'fecha_desde' => $origen->fecha_desde,
                    'fecha_hasta' => $origen->fecha_hasta,
                    'nro_interno' => $origen->nro_interno,
                    'periodo' => $origen->periodo,
                    'origen' => NovedadSueldosCatalogo::ORIGEN_MANUAL,
                    'ausencia_id' => null,
                    'usuario_id' => $origen->usuario_id,
                    'observacion' => $this->marcaReplica(
                        (string) ($origen->observacion ?? ''),
                        (int) $origen->id
                    ),
                ];

                if ($existente) {
                    $existente->update($payload);
                } else {
                    Novedad_Sueldos::create($payload);
                }
            }
        } finally {
            self::$replicando = false;
        }

        return $hermanos->count();
    }

    public function anularNovedadHermanas(Novedad_Sueldos $origen): void
    {
        if (self::$replicando) {
            return;
        }

        $empleado = Empleado_Sueldos::find($origen->empleado_id);
        if (! $empleado) {
            return;
        }

        self::$replicando = true;
        try {
            foreach ($this->hermanos($empleado) as $hermano) {
                $hermana = $this->buscarNovedadHermana($origen, $hermano);
                if ($hermana) {
                    $hermana->update([
                        'estado' => NovedadSueldosCatalogo::ESTADO_ANULADA,
                        'observacion' => $this->marcaReplica(
                            'Anulada por réplica multiempresa de novedad #'.$origen->id,
                            (int) $origen->id
                        ),
                    ]);
                }
            }
        } finally {
            self::$replicando = false;
        }
    }

    public function replicarAusencia(Empleado_Ausencia_Sueldos $origen): void
    {
        if (self::$replicando) {
            return;
        }

        $origen->loadMissing('tipo');
        if (! optional($origen->tipo)->esVacaciones()) {
            return;
        }

        $empleado = Empleado_Sueldos::find($origen->empleado_id);
        if (! $empleado) {
            return;
        }

        $hermanos = $this->hermanos($empleado);
        if ($hermanos->isEmpty()) {
            return;
        }

        self::$replicando = true;
        try {
            foreach ($hermanos as $hermano) {
                $existente = $this->buscarAusenciaHermana($origen, $hermano);
                $payload = [
                    'empleado_id' => (int) $hermano->id,
                    'tipo_ausencia_id' => (int) $origen->tipo_ausencia_id,
                    'anio_imputacion' => $origen->anio_imputacion,
                    'fecha_desde' => $origen->fecha_desde,
                    'fecha_hasta' => $origen->fecha_hasta,
                    'fecha_programada' => $origen->fecha_programada,
                    'fecha_real' => $origen->fecha_real,
                    'dias' => $origen->dias,
                    'tipo_dias' => $origen->tipo_dias,
                    'estado' => (string) $origen->estado,
                    'liquidacion_id' => null,
                    'observacion' => $this->marcaReplica(
                        (string) ($origen->observacion ?? ''),
                        (int) $origen->id
                    ),
                    'usuario_id' => $origen->usuario_id,
                ];

                if ($existente) {
                    $existente->update($payload);
                    $ausencia = $existente->fresh(['tipo.concepto', 'empleado']);
                } else {
                    $ausencia = Empleado_Ausencia_Sueldos::create($payload);
                    $ausencia->load(['tipo.concepto', 'empleado']);
                }

                $this->devengamiento->recalcularEmpleado($hermano, $origen->usuario_id ? (int) $origen->usuario_id : null);
                $this->novedadSync->sincronizar($ausencia);
            }
        } finally {
            self::$replicando = false;
        }
    }

    public function eliminarAusenciaHermanas(Empleado_Ausencia_Sueldos $origen): void
    {
        if (self::$replicando) {
            return;
        }

        $empleado = Empleado_Sueldos::find($origen->empleado_id);
        if (! $empleado) {
            return;
        }

        self::$replicando = true;
        try {
            foreach ($this->hermanos($empleado) as $hermano) {
                $hermana = $this->buscarAusenciaHermana($origen, $hermano);
                if (! $hermana) {
                    continue;
                }
                $ausenciaId = (int) $hermana->id;
                $hermana->delete();
                $this->novedadSync->anularPorAusencia($ausenciaId);
                $this->devengamiento->recalcularEmpleado($hermano, $origen->usuario_id ? (int) $origen->usuario_id : null);
            }
        } finally {
            self::$replicando = false;
        }
    }

    private function buscarNovedadHermana(Novedad_Sueldos $origen, Empleado_Sueldos $hermano): ?Novedad_Sueldos
    {
        $q = Novedad_Sueldos::query()
            ->where('empleado_id', (int) $hermano->id)
            ->where('concepto_id', (int) $origen->concepto_id)
            ->where('estado', '!=', NovedadSueldosCatalogo::ESTADO_ANULADA);

        if ($origen->periodo) {
            $q->where('periodo', (int) $origen->periodo);
        }
        if ($origen->fecha_desde) {
            $q->whereDate('fecha_desde', $origen->fecha_desde->toDateString());
        }
        if ($origen->fecha_hasta) {
            $q->whereDate('fecha_hasta', $origen->fecha_hasta->toDateString());
        }

        $marca = 'replica_de:#'.$origen->id;
        $porMarca = Novedad_Sueldos::query()
            ->where('empleado_id', (int) $hermano->id)
            ->where('observacion', 'like', '%'.$marca.'%')
            ->first();

        return $porMarca ?: $q->orderByDesc('id')->first();
    }

    private function buscarAusenciaHermana(Empleado_Ausencia_Sueldos $origen, Empleado_Sueldos $hermano): ?Empleado_Ausencia_Sueldos
    {
        $marca = 'replica_de:#'.$origen->id;
        $porMarca = Empleado_Ausencia_Sueldos::query()
            ->where('empleado_id', (int) $hermano->id)
            ->where('observacion', 'like', '%'.$marca.'%')
            ->first();
        if ($porMarca) {
            return $porMarca;
        }

        return Empleado_Ausencia_Sueldos::query()
            ->where('empleado_id', (int) $hermano->id)
            ->where('tipo_ausencia_id', (int) $origen->tipo_ausencia_id)
            ->whereDate('fecha_desde', $origen->fecha_desde->toDateString())
            ->whereDate('fecha_hasta', $origen->fecha_hasta->toDateString())
            ->where('estado', '!=', 'anulada')
            ->orderByDesc('id')
            ->first();
    }

    private function marcaReplica(string $observacion, int $origenId): string
    {
        $marca = 'replica_de:#'.$origenId;
        $base = trim(preg_replace('/\s*·?\s*replica_de:#\d+/', '', $observacion) ?? '');

        return $base === '' ? $marca : $base.' · '.$marca;
    }
}
