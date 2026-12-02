<?php

declare(strict_types=1);

namespace App\Services\Contable\CalendarioImpositivo;

use App\Models\Contable\Calendario_Impositivo_Dia_No_Laborable;
use App\Support\Contable\CalendarioImpositivoPeriodoSupport;
use Carbon\Carbon;
use Illuminate\Support\Collection;

final class CalendarioImpositivoDiasHabilesService
{
    /** @return list<string> Y-m-d */
    public function feriadosSector(): array
    {
        return Calendario_Impositivo_Dia_No_Laborable::query()
            ->whereNull('usuario_id')
            ->whereIn('tipo', [
                Calendario_Impositivo_Dia_No_Laborable::FERIADO,
                Calendario_Impositivo_Dia_No_Laborable::EMPRESA_CERRADA,
            ])
            ->pluck('fecha')
            ->map(fn ($f) => Carbon::parse($f)->toDateString())
            ->unique()
            ->values()
            ->all();
    }

    /** @return list<string> Y-m-d */
    public function noTrabajaUsuario(int $usuarioId): array
    {
        return Calendario_Impositivo_Dia_No_Laborable::query()
            ->where('usuario_id', $usuarioId)
            ->where('tipo', Calendario_Impositivo_Dia_No_Laborable::NO_TRABAJA)
            ->pluck('fecha')
            ->map(fn ($f) => Carbon::parse($f)->toDateString())
            ->all();
    }

    /** @return list<string> Y-m-d hábiles del período (lun-vie sin feriados sector) */
    public function habilesPeriodo(string $periodo): array
    {
        $feriados = array_flip($this->feriadosSector());
        $out = [];
        $d = CalendarioImpositivoPeriodoSupport::primerDia($periodo);
        $fin = CalendarioImpositivoPeriodoSupport::ultimoDia($periodo);
        while ($d->lte($fin)) {
            $iso = $d->toDateString();
            if ($d->isWeekday() && ! isset($feriados[$iso])) {
                $out[] = $iso;
            }
            $d->addDay();
        }

        return $out;
    }

    /** @return list<string> */
    public function diasTrabaja(string $periodo, int $usuarioId): array
    {
        $no = array_flip($this->noTrabajaUsuario($usuarioId));

        return array_values(array_filter(
            $this->habilesPeriodo($periodo),
            fn (string $d) => ! isset($no[$d]),
        ));
    }

    public function atrasoHabiles(string $desde, string $hasta): int
    {
        if ($hasta <= $desde) {
            return 0;
        }
        $feriados = array_flip($this->feriadosSector());
        $n = 0;
        $d = Carbon::parse($desde)->startOfDay()->addDay();
        $fin = Carbon::parse($hasta)->startOfDay();
        while ($d->lte($fin)) {
            $iso = $d->toDateString();
            if ($d->isWeekday() && ! isset($feriados[$iso])) {
                $n++;
            }
            $d->addDay();
        }

        return $n;
    }

    /** @return Collection<int, Calendario_Impositivo_Dia_No_Laborable> */
    public function listado(): Collection
    {
        return Calendario_Impositivo_Dia_No_Laborable::query()
            ->with('usuario:id,usuario,nombre')
            ->orderBy('fecha')
            ->orderBy('tipo')
            ->get();
    }
}
