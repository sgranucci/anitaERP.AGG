<?php

namespace App\Services\Sueldos;

use App\Models\Sueldos\Empleado_Ausencia_Sueldos;
use App\Models\Sueldos\Empleado_Sueldos;
use App\Models\Sueldos\Liquidacion_Sueldos;
use App\Models\Sueldos\Novedad_Sueldos;
use App\Support\Sueldos\NovedadSueldosCatalogo;
use App\Support\Sueldos\NovedadSueldosVigencia;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Al cerrar una corrida de vacaciones, los tramos que entraron pasan a Liquidada
 * y la novedad 420/422 queda amarrada a esa corrida (otra corrida no los vuelve a pagar).
 * Al reabrir o anular, el tramo vuelve a Tomada y la novedad queda suelta.
 *
 * No corre en el cálculo: la misma corrida se recalcula varias veces y el tramo
 * tiene que seguir visible. Una simulación no marca vacaciones reales.
 */
class VacacionLiquidacionCierreService
{
    public function __construct(private DevengamientoVacacionesService $devengamiento) {}

    public function confirmar(Liquidacion_Sueldos $liq): void
    {
        if (! $this->aplica($liq)) {
            return;
        }
        $ventana = $this->ventana($liq);
        $empleadoIds = $this->empleadoIds($liq);
        if ($ventana === null || $empleadoIds === []) {
            return;
        }
        [$ini, $fin] = $ventana;

        DB::transaction(function () use ($liq, $empleadoIds, $ini, $fin) {
            $ausenciaIds = $this->ausenciasQueEntraron($liq, $empleadoIds, $ini, $fin);
            $empleados = [];
            if ($ausenciaIds !== []) {
                $empleados = Empleado_Ausencia_Sueldos::query()
                    ->whereIn('id', $ausenciaIds)
                    ->pluck('empleado_id')
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->all();
                foreach (array_chunk($ausenciaIds, 500) as $lote) {
                    Empleado_Ausencia_Sueldos::query()->whereIn('id', $lote)->update([
                        'estado' => 'liquidada',
                        'liquidacion_id' => (int) $liq->id,
                        'updated_at' => now(),
                    ]);
                }
            }

            $this->amarrarNovedades($liq, $ausenciaIds, $empleadoIds, $ini, $fin);
            $this->regenerarSaldos($empleados);
        });
    }

    public function revertir(Liquidacion_Sueldos $liq): void
    {
        if (! $this->aplica($liq)) {
            return;
        }
        $ventana = $this->ventana($liq);
        $empleadoIds = $this->empleadoIds($liq);

        DB::transaction(function () use ($liq, $ventana, $empleadoIds) {
            $ausenciaIds = Empleado_Ausencia_Sueldos::query()
                ->where('liquidacion_id', (int) $liq->id)
                ->where('estado', 'liquidada')
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $empleados = [];
            if ($ausenciaIds !== []) {
                $empleados = Empleado_Ausencia_Sueldos::query()
                    ->whereIn('id', $ausenciaIds)
                    ->pluck('empleado_id')
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->all();
                foreach (array_chunk($ausenciaIds, 500) as $lote) {
                    Empleado_Ausencia_Sueldos::query()->whereIn('id', $lote)->update([
                        'estado' => 'tomada',
                        'liquidacion_id' => null,
                        'updated_at' => now(),
                    ]);
                }
            }

            if ($ventana !== null) {
                [$ini, $fin] = $ventana;
                $this->soltarNovedades($liq, $ausenciaIds, $empleadoIds, $ini, $fin);
            }
            $this->regenerarSaldos($empleados);
        });
    }

    private function aplica(Liquidacion_Sueldos $liq): bool
    {
        return (string) $liq->tipo === 'vacaciones'
            && empty($liq->simulacion)
            && Schema::hasTable('empleado_ausencia_sueldos')
            && Schema::hasTable('tipo_ausencia_sueldos');
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    private function ventana(Liquidacion_Sueldos $liq): ?array
    {
        try {
            if (! empty($liq->periodo_desde) && ! empty($liq->periodo_hasta)) {
                return [
                    Carbon::parse($liq->periodo_desde)->toDateString(),
                    Carbon::parse($liq->periodo_hasta)->toDateString(),
                ];
            }
        } catch (\Throwable $e) {
            return null;
        }

        $periodoYm = (int) ($liq->periodo ?: (((int) $liq->periodo_anio) * 100 + (int) $liq->periodo_mes));
        if ($periodoYm < 190001) {
            return null;
        }
        [$ini, $fin] = NovedadSueldosVigencia::limitesPeriodo($periodoYm);

        return [$ini->toDateString(), $fin->toDateString()];
    }

    /**
     * @return list<int>
     */
    private function empleadoIds(Liquidacion_Sueldos $liq): array
    {
        if (! Schema::hasTable('liquidacion_recibo_sueldos')) {
            return [];
        }

        return DB::table('liquidacion_recibo_sueldos')
            ->where('liquidacion_id', (int) $liq->id)
            ->pluck('empleado_id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Misma regla que la corrida: salida dentro de la ventana, estado aún pagable, modalidad de la corrida.
     *
     * @param  list<int>  $empleadoIds
     * @return list<int>
     */
    private function ausenciasQueEntraron(Liquidacion_Sueldos $liq, array $empleadoIds, string $ini, string $fin): array
    {
        $ids = [];
        foreach (array_chunk($empleadoIds, 500) as $lote) {
            $q = DB::table('empleado_ausencia_sueldos as a')
                ->join('tipo_ausencia_sueldos as t', 't.id', '=', 'a.tipo_ausencia_id')
                ->whereIn('a.empleado_id', $lote)
                ->whereIn('a.estado', ['planificada', 'aprobada', 'tomada'])
                ->where(function ($q) {
                    $q->where('t.categoria', 'vacaciones')
                        ->orWhere('t.afecta_saldo_vacaciones', true);
                })
                ->whereDate('a.fecha_desde', '>=', $ini)
                ->whereDate('a.fecha_desde', '<=', $fin);
            $this->filtrarModalidad($q, $liq);
            foreach ($q->pluck('a.id') as $id) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }

    private function filtrarModalidad($query, Liquidacion_Sueldos $liq): void
    {
        if (! Schema::hasColumn('empleado_ausencia_sueldos', 'modalidad_vacaciones')) {
            return;
        }
        $lvac = $liq->lvac();
        if ($lvac === Liquidacion_Sueldos::TIPO_VACACIONES_ADELANTO) {
            $query->where('a.modalidad_vacaciones', Liquidacion_Sueldos::TIPO_VACACIONES_ADELANTO);
        } elseif ($lvac === Liquidacion_Sueldos::TIPO_VACACIONES_PLUS) {
            $query->where(function ($q) {
                $q->whereNull('a.modalidad_vacaciones')
                    ->orWhere('a.modalidad_vacaciones', Liquidacion_Sueldos::TIPO_VACACIONES_PLUS);
            });
        }
    }

    /**
     * @param  list<int>  $ausenciaIds
     * @param  list<int>  $empleadoIds
     */
    private function amarrarNovedades(Liquidacion_Sueldos $liq, array $ausenciaIds, array $empleadoIds, string $ini, string $fin): void
    {
        if (! Schema::hasTable('novedad_sueldos') || ! Schema::hasColumn('novedad_sueldos', 'ausencia_id')) {
            return;
        }

        $suelta = function ($q) {
            $q->whereNull('liquidacion_id')->orWhere('liquidacion_id', 0);
        };

        if ($ausenciaIds !== []) {
            foreach (array_chunk($ausenciaIds, 500) as $lote) {
                Novedad_Sueldos::query()
                    ->whereIn('ausencia_id', $lote)
                    ->where('estado', '!=', NovedadSueldosCatalogo::ESTADO_ANULADA)
                    ->where($suelta)
                    ->update([
                        'liquidacion_id' => (int) $liq->id,
                        'updated_at' => now(),
                    ]);
            }
        }

        $conceptos = $liq->conceptosDiasVacaciones();
        if ($conceptos === [] || $empleadoIds === []) {
            return;
        }
        foreach (array_chunk($empleadoIds, 500) as $lote) {
            Novedad_Sueldos::query()
                ->whereIn('empleado_id', $lote)
                ->whereIn('concepto_codigo', $conceptos)
                ->where('estado', '!=', NovedadSueldosCatalogo::ESTADO_ANULADA)
                ->where($suelta)
                ->whereNotNull('fecha_desde')
                ->whereDate('fecha_desde', '>=', $ini)
                ->whereDate('fecha_desde', '<=', $fin)
                ->update([
                    'liquidacion_id' => (int) $liq->id,
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * Suelta lo que este cierre amarró. Una novedad ya atada a la corrida pero con
     * salida fuera de la ventana (cargada a mano) sigue amarrada.
     *
     * @param  list<int>  $ausenciaIds
     * @param  list<int>  $empleadoIds
     */
    private function soltarNovedades(Liquidacion_Sueldos $liq, array $ausenciaIds, array $empleadoIds, string $ini, string $fin): void
    {
        if (! Schema::hasTable('novedad_sueldos') || ! Schema::hasColumn('novedad_sueldos', 'ausencia_id')) {
            return;
        }

        if ($ausenciaIds !== []) {
            foreach (array_chunk($ausenciaIds, 500) as $lote) {
                Novedad_Sueldos::query()
                    ->where('liquidacion_id', (int) $liq->id)
                    ->whereIn('ausencia_id', $lote)
                    ->update([
                        'liquidacion_id' => null,
                        'updated_at' => now(),
                    ]);
            }
        }

        $conceptos = $liq->conceptosDiasVacaciones();
        if ($conceptos === [] || $empleadoIds === []) {
            return;
        }
        foreach (array_chunk($empleadoIds, 500) as $lote) {
            Novedad_Sueldos::query()
                ->where('liquidacion_id', (int) $liq->id)
                ->whereIn('empleado_id', $lote)
                ->whereIn('concepto_codigo', $conceptos)
                ->whereNotNull('fecha_desde')
                ->whereDate('fecha_desde', '>=', $ini)
                ->whereDate('fecha_desde', '<=', $fin)
                ->update([
                    'liquidacion_id' => null,
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * @param  list<int>  $empleadoIds
     */
    private function regenerarSaldos(array $empleadoIds): void
    {
        foreach (array_unique($empleadoIds) as $empleadoId) {
            if ($empleadoId <= 0) {
                continue;
            }
            $empleado = new Empleado_Sueldos;
            $empleado->id = $empleadoId;
            $this->devengamiento->regenerarConsumos($empleado);
        }
    }
}
