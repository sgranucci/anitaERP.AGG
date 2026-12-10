<?php

declare(strict_types=1);

namespace App\Services\Contable\CalendarioImpositivo;

use App\Models\Contable\Calendario_Impositivo_Colaboradora;
use App\Models\Contable\Calendario_Impositivo_Motivo;
use App\Models\Contable\Calendario_Impositivo_Tarea;
use App\Support\Contable\CalendarioImpositivoPeriodoSupport;
use Carbon\Carbon;
use Illuminate\Support\Collection;

final class CalendarioImpositivoKpiService
{
    public function __construct(
        private readonly CalendarioImpositivoConfigService $config,
        private readonly CalendarioImpositivoDiasHabilesService $dias,
        private readonly CalendarioImpositivoSpService $spService,
    ) {}

    /** @return Collection<int, Calendario_Impositivo_Colaboradora> */
    public function colaboradoras(): Collection
    {
        return Calendario_Impositivo_Colaboradora::query()
            ->with('usuario:id,usuario,nombre')
            ->where('activo', true)
            ->orderBy('hoja_nombre')
            ->get();
    }

    /** @return Collection<int, Calendario_Impositivo_Tarea> */
    public function tareasPeriodo(string $periodo, ?int $usuarioId = null): Collection
    {
        $q = Calendario_Impositivo_Tarea::query()
            ->with(['usuario:id,usuario,nombre', 'motivoDemora'])
            ->where('periodo', $periodo)
            ->orderBy('dia_asignado')
            ->orderBy('id');

        if ($usuarioId) {
            $q->where('usuario_id', $usuarioId);
        }

        return $q->get();
    }

    /** Tareas que entran en la medición KPI (excluye anuladas). */
    public function tareasParaKpi(string $periodo, ?int $usuarioId = null): Collection
    {
        $medirDesde = $this->config->medirDesde();
        $tareas = $this->tareasPeriodo($periodo, $usuarioId)
            ->filter(fn (Calendario_Impositivo_Tarea $t) => ! $t->estaAnulada());
        if (! $medirDesde) {
            return $tareas->values();
        }

        return $tareas->filter(function (Calendario_Impositivo_Tarea $t) use ($medirDesde) {
            $dia = Carbon::parse($t->dia_asignado)->startOfDay();
            if ($dia->lt($medirDesde)) {
                return false;
            }
            if ($t->vencimiento) {
                $vto = Carbon::parse($t->vencimiento)->startOfDay();
                if ($vto->lt($medirDesde) && $dia->lt($medirDesde)) {
                    return false;
                }
            }

            return true;
        })->values();
    }

    public function fechaCumplimiento(Calendario_Impositivo_Tarea $t): ?string
    {
        if (! $t->estaHecha() || ! $t->cerrado_at) {
            return null;
        }

        return Carbon::parse($t->cerrado_at)->toDateString();
    }

    public function estaAbiertaVencida(Calendario_Impositivo_Tarea $t, ?string $hoy = null): bool
    {
        if ($t->estaAnulada() || $t->estaHecha()) {
            return false;
        }
        $hoy = $hoy ?? Carbon::today()->toDateString();
        $ef = $t->diaAsignadoEfectivo();

        return $ef !== null && $ef < $hoy;
    }

    /** Cerrada tarde o abierta con día asignado pasado. */
    public function esDemora(Calendario_Impositivo_Tarea $t, ?string $hoy = null): bool
    {
        if ($t->estaAnulada()) {
            return false;
        }
        $hoy = $hoy ?? Carbon::today()->toDateString();
        $ef = $t->diaAsignadoEfectivo();
        if ($ef === null) {
            return false;
        }
        if ($t->estaHecha()) {
            $f = $this->fechaCumplimiento($t);

            return $f !== null && $f > $ef;
        }

        return $ef < $hoy;
    }

    /** Demora sin motivo aprobado (pendiente, propia, rechazado o sin estado). */
    public function esFallo(Calendario_Impositivo_Tarea $t, ?string $hoy = null): bool
    {
        if (! $this->esDemora($t, $hoy)) {
            return false;
        }

        return $t->demora_estado !== Calendario_Impositivo_Tarea::DEMORA_APROBADO;
    }

    /**
     * @return array{
     *   fuera: Collection,
     *   con_vto: int,
     *   fuera_plan: Collection,
     *   hechas: int,
     *   total: int,
     *   sps: int,
     *   sp_dia: list,
     *   hs: float,
     *   cap: float,
     *   dias: int,
     *   libres_dia: float,
     *   fallos: int
     * }
     */
    public function indicadores(string $periodo, ?int $usuarioId = null): array
    {
        $hoy = Carbon::today()->toDateString();
        $corte = CalendarioImpositivoPeriodoSupport::corte($periodo)->toDateString();
        $tar = $this->tareasParaKpi($periodo, $usuarioId);

        $conVto = $tar->filter(fn (Calendario_Impositivo_Tarea $t) => $t->vencimiento
            && Carbon::parse($t->vencimiento)->toDateString() <= $corte);

        $fuera = $conVto->filter(function (Calendario_Impositivo_Tarea $t) use ($hoy) {
            $vto = Carbon::parse($t->vencimiento)->toDateString();
            $f = $this->fechaCumplimiento($t);
            if ($f) {
                return $f > $vto;
            }

            return $vto < $hoy;
        })->values();

        $hechas = $tar->filter(fn ($t) => $t->estaHecha());
        // Incluye cerradas tarde + abiertas con día pasado
        $fueraPlan = $tar->filter(fn (Calendario_Impositivo_Tarea $t) => $this->esDemora($t, $hoy))->values();
        $fallos = $tar->filter(fn (Calendario_Impositivo_Tarea $t) => $this->esFallo($t, $hoy))->count();

        $sps = $this->spService->evaluablesDelPeriodo($periodo);
        if ($usuarioId) {
            $sps = array_values(array_filter($sps, fn ($x) => (int) $x['usuario_id'] === $usuarioId));
        }
        $spDia = array_values(array_filter($sps, fn ($x) => $x['pedida_dia_vto']));

        $colabs = $usuarioId
            ? collect([(object) ['usuario_id' => $usuarioId]])
            : $this->colaboradoras();

        $dias = 0;
        foreach ($colabs as $c) {
            $dias += count($this->dias->diasTrabaja($periodo, (int) $c->usuario_id));
        }
        $hs = (float) $tar->sum(fn ($t) => (float) $t->horas);
        $cap = $dias * $this->config->horasDia();

        return [
            'fuera' => $fuera,
            'con_vto' => $conVto->count(),
            'fuera_plan' => $fueraPlan,
            'hechas' => $hechas->count(),
            'total' => $tar->count(),
            'sps' => count($sps),
            'sp_dia' => $spDia,
            'hs' => $hs,
            'cap' => $cap,
            'dias' => $dias,
            'libres_dia' => $dias > 0 ? ($cap - $hs) / $dias : 0.0,
            'fallos' => $fallos,
        ];
    }

    /**
     * @return array<string, array>
     */
    public function tablero(string $periodo): array
    {
        $out = ['Sector' => $this->indicadores($periodo, null)];
        foreach ($this->colaboradoras() as $c) {
            $out[(string) $c->usuario_id] = $this->indicadores($periodo, (int) $c->usuario_id);
            $out[(string) $c->usuario_id]['_colab'] = $c;
        }

        return $out;
    }

    /** @return array<string, string> key => motivo */
    public function motivosMap(string $periodo): array
    {
        $map = [];
        foreach (Calendario_Impositivo_Motivo::query()->where('periodo', $periodo)->get() as $m) {
            $map[$m->tipo_desvio.'|'.$m->caso_tipo.'|'.$m->caso_id] = (string) ($m->motivo ?? '');
        }

        return $map;
    }

    public function guardarMotivo(
        string $periodo,
        string $tipoDesvio,
        string $casoTipo,
        string $casoId,
        string $motivo,
        int $usuarioId,
    ): void {
        Calendario_Impositivo_Motivo::query()->updateOrCreate(
            [
                'periodo' => $periodo,
                'tipo_desvio' => $tipoDesvio,
                'caso_tipo' => $casoTipo,
                'caso_id' => $casoId,
            ],
            [
                'motivo' => $motivo,
                'usuario_id' => $usuarioId,
            ],
        );
    }

    public function estadoFuera(array $k): string
    {
        return $k['fuera']->count() > 0 ? 'mal' : 'ok';
    }

    public function estadoPlan(array $k): string
    {
        return $k['fuera_plan']->count() > 0 ? 'mal' : 'ok';
    }

    public function estadoSp(array $k): string
    {
        return count($k['sp_dia']) > 0 ? 'mal' : 'ok';
    }

    public function estadoAvance(array $k, bool $cerrado): string
    {
        if ($k['total'] === 0) {
            return 'inf';
        }
        if (! $cerrado) {
            return 'cur';
        }

        return $k['hechas'] >= $k['total'] ? 'ok' : 'mal';
    }

    public function pct(?float $a, ?float $b): ?float
    {
        if (! $b) {
            return null;
        }

        return $a / $b * 100;
    }

    public function atrasoHabilesTarea(Calendario_Impositivo_Tarea $t, ?string $hoy = null): int
    {
        $hoy = $hoy ?? Carbon::today()->toDateString();
        $ef = $t->diaAsignadoEfectivo();
        if ($ef === null) {
            return 0;
        }
        $hasta = $this->fechaCumplimiento($t) ?? $hoy;

        return $this->dias->atrasoHabiles($ef, $hasta);
    }
}
