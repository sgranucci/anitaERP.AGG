<?php

declare(strict_types=1);

namespace App\Console\Commands\Contable;

use App\Models\Contable\Calendario_Impositivo_Colaboradora;
use App\Models\Contable\Calendario_Impositivo_Tarea;
use App\Models\Seguridad\Usuario;
use App\Services\Contable\CalendarioImpositivo\CalendarioImpositivoConfigService;
use App\Services\Contable\CalendarioImpositivo\CalendarioImpositivoDiasHabilesService;
use App\Services\Contable\CalendarioImpositivo\CalendarioImpositivoKpiService;
use App\Support\Contable\CalendarioImpositivoPeriodoSupport as Periodo;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Mail diario 9 h (días hábiles):
 * - colaboradoras: atrasadas + hoy + próximos 7 días
 * - referentes: tareas cuyo día hábil siguiente al asignado es hoy y siguen abiertas / demora pendiente
 */
class AvisarCalendarioImpositivoCommand extends Command
{
    protected $signature = 'contable:avisar-calendario-impositivo {--dry-run : No envía mails}';

    protected $description = 'Alerta diaria de tareas del calendario impositivo';

    public function handle(
        CalendarioImpositivoDiasHabilesService $dias,
        CalendarioImpositivoConfigService $config,
        CalendarioImpositivoKpiService $kpi,
    ): int {
        $hoy = Carbon::today();
        $feriados = array_flip($dias->feriadosSector());
        if (! $hoy->isWeekday() || isset($feriados[$hoy->toDateString()])) {
            $this->info('Hoy no es hábil; no se envían alertas.');

            return self::SUCCESS;
        }

        $periodo = $hoy->format('m-Y');
        $dry = (bool) $this->option('dry-run');
        $enviados = 0;

        $enviados += $this->avisarColaboradoras($periodo, $hoy, $dry);
        $enviados += $this->avisarReferentes($periodo, $hoy, $dry, $dias, $config, $kpi);

        $this->info($dry ? "Dry-run: {$enviados} destinatarios." : "Alertas enviadas: {$enviados}.");

        return self::SUCCESS;
    }

    private function avisarColaboradoras(string $periodo, Carbon $hoy, bool $dry): int
    {
        $hasta = $hoy->copy()->addDays(7)->toDateString();
        $hoyIso = $hoy->toDateString();
        $enviados = 0;

        $colabs = Calendario_Impositivo_Colaboradora::query()
            ->with('usuario:id,usuario,nombre,email')
            ->where('activo', true)
            ->get();

        foreach ($colabs as $col) {
            /** @var Usuario|null $user */
            $user = $col->usuario;
            if (! $user || ! filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }

            $tareas = Calendario_Impositivo_Tarea::query()
                ->where('periodo', $periodo)
                ->where('usuario_id', $col->usuario_id)
                ->where('estado', Calendario_Impositivo_Tarea::ESTADO_PENDING)
                ->where(function ($q) {
                    $q->where('anulada', false)->orWhereNull('anulada');
                })
                ->whereDate('dia_asignado', '<=', $hasta)
                ->orderBy('dia_asignado')
                ->get();

            if ($tareas->isEmpty()) {
                continue;
            }

            $lineas = [];
            foreach ($tareas as $t) {
                $dia = $t->dia_asignado?->toDateString();
                $etiqueta = match (true) {
                    $dia < $hoyIso => 'Atrasada',
                    $dia === $hoyIso => 'Hoy',
                    default => 'Próxima',
                };
                $lineas[] = sprintf(
                    '- [%s] %s · asignada %s%s',
                    $etiqueta,
                    $t->nombre,
                    $t->dia_asignado?->format('d/m') ?? '—',
                    $t->vencimiento ? ' · vto '.$t->vencimiento->format('d/m') : '',
                );
            }

            $cuerpo = "Hola ".trim((string) ($user->nombre ?: $user->usuario)).",\n\n"
                ."Tus tareas del calendario impositivo (".Periodo::etiqueta($periodo)."):\n\n"
                .implode("\n", $lineas)."\n\n"
                ."Podés marcarlas en el ERP → Contable → Calendario impositivo → Mis tareas.\n";

            $asunto = 'Calendario impositivo · tareas al '.$hoy->format('d/m');

            if ($dry) {
                $this->line('[dry-run] '.$user->email.' · '.count($lineas).' tareas');
            } else {
                Mail::raw($cuerpo, function ($message) use ($user, $asunto) {
                    $message->to($user->email)->subject($asunto);
                });
                $this->info('Enviado a '.$user->email);
            }
            $enviados++;
        }

        return $enviados;
    }

    private function avisarReferentes(
        string $periodo,
        Carbon $hoy,
        bool $dry,
        CalendarioImpositivoDiasHabilesService $dias,
        CalendarioImpositivoConfigService $config,
        CalendarioImpositivoKpiService $kpi,
    ): int {
        $emails = $config->alertasReferenteEmails();
        if ($emails === []) {
            $this->line('Sin emails de referentes configurados (alertas_referente_emails); se omite.');

            return 0;
        }

        $hoyIso = $hoy->toDateString();
        $feriados = array_flip($dias->feriadosSector());

        $tareas = Calendario_Impositivo_Tarea::query()
            ->with('usuario:id,usuario,nombre')
            ->where('periodo', $periodo)
            ->where('anulada', false)
            ->where('estado', Calendario_Impositivo_Tarea::ESTADO_PENDING)
            ->whereDate('dia_asignado', '<', $hoyIso)
            ->orderBy('dia_asignado')
            ->get();

        $lineas = [];
        $pendMotivos = 0;
        foreach ($tareas as $t) {
            $ef = $t->diaAsignadoEfectivo() ?? $t->dia_asignado?->toDateString();
            if (! $ef) {
                continue;
            }
            // Día hábil siguiente al asignado = hoy
            if ($this->siguienteHabil($ef, $feriados) !== $hoyIso) {
                continue;
            }
            $fallos = $kpi->tareasParaKpi($periodo, (int) $t->usuario_id)
                ->filter(fn ($x) => $kpi->esFallo($x))
                ->count();
            $lineas[] = sprintf(
                '- %s · %s · asignada %s · vto %s · fallos del mes: %d',
                trim((string) ($t->usuario->nombre ?? $t->usuario->usuario ?? '—')),
                $t->nombre,
                Carbon::parse($t->dia_asignado)->format('d/m'),
                $t->vencimiento ? $t->vencimiento->format('d/m') : '—',
                $fallos,
            );
        }

        $pendMotivos = Calendario_Impositivo_Tarea::query()
            ->where('periodo', $periodo)
            ->where('anulada', false)
            ->where('demora_estado', Calendario_Impositivo_Tarea::DEMORA_PENDIENTE)
            ->count();

        if ($lineas === [] && $pendMotivos === 0) {
            $this->line('Referentes: sin tareas para avisar hoy.');

            return 0;
        }

        $cuerpo = "Calendario impositivo – tareas no cumplidas el día asignado (".$hoy->format('d/m/Y').")\n\n"
            .($lineas !== [] ? implode("\n", $lineas)."\n\n" : "Ninguna tarea vence el aviso de hoy.\n\n")
            ."Motivos pendientes de aprobar: {$pendMotivos}. Se aprueban desde Tablero KPI.\n";

        $asunto = 'Calendario impositivo – tareas no cumplidas el día asignado ('.$hoy->format('d/m/Y').')';

        if ($dry) {
            $this->line('[dry-run] referentes '.implode(', ', $emails).' · '.count($lineas).' líneas');
        } else {
            Mail::raw($cuerpo, function ($message) use ($emails, $asunto) {
                $message->to($emails)->subject($asunto);
            });
            $this->info('Enviado a referentes: '.implode(', ', $emails));
        }

        return 1;
    }

    /** @param array<string, mixed> $feriados */
    private function siguienteHabil(string $desdeIso, array $feriados): string
    {
        $d = Carbon::parse($desdeIso)->startOfDay()->addDay();
        for ($i = 0; $i < 14; $i++) {
            $iso = $d->toDateString();
            if ($d->isWeekday() && ! isset($feriados[$iso])) {
                return $iso;
            }
            $d->addDay();
        }

        return Carbon::parse($desdeIso)->addDay()->toDateString();
    }
}
