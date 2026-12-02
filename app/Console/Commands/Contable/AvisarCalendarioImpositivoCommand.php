<?php

declare(strict_types=1);

namespace App\Console\Commands\Contable;

use App\Models\Contable\Calendario_Impositivo_Colaboradora;
use App\Models\Contable\Calendario_Impositivo_Tarea;
use App\Models\Seguridad\Usuario;
use App\Services\Contable\CalendarioImpositivo\CalendarioImpositivoDiasHabilesService;
use App\Support\Contable\CalendarioImpositivoPeriodoSupport as Periodo;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Mail diario 9 h (días hábiles) a cada colaboradora: atrasadas + hoy + próximos 7 días.
 */
class AvisarCalendarioImpositivoCommand extends Command
{
    protected $signature = 'contable:avisar-calendario-impositivo {--dry-run : No envía mails}';

    protected $description = 'Alerta diaria de tareas del calendario impositivo';

    public function handle(CalendarioImpositivoDiasHabilesService $dias): int
    {
        $hoy = Carbon::today();
        $feriados = array_flip($dias->feriadosSector());
        if (! $hoy->isWeekday() || isset($feriados[$hoy->toDateString()])) {
            $this->info('Hoy no es hábil; no se envían alertas.');

            return self::SUCCESS;
        }

        $periodo = $hoy->format('m-Y');
        $hasta = $hoy->copy()->addDays(7)->toDateString();
        $hoyIso = $hoy->toDateString();
        $dry = (bool) $this->option('dry-run');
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

        $this->info($dry ? "Dry-run: {$enviados} destinatarios." : "Alertas enviadas: {$enviados}.");

        return self::SUCCESS;
    }
}
