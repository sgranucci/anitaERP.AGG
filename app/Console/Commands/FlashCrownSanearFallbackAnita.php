<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Configuracion\Sala;
use App\Services\Caja\Flash\FlashCrownService;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Recupera huecos de flash_crown (días no validados con att/mesas en cero).
 * Incluye CIP. Pensado para cron diario tras el cálculo / imports de tesorería.
 */
class FlashCrownSanearFallbackAnita extends Command
{
    protected $signature = 'flash-crown:sanear-fallback-anita
                            {--desde= : Fecha inicial Y-m-d (default: hoy − dias_atras)}
                            {--hasta= : Fecha final Y-m-d (default: ayer)}
                            {--dias= : Días hacia atrás desde ayer (pisa --desde si no hay --desde)}
                            {--sala= : Código o ID de sala (default: todas)}
                            {--ejecutar : Graba. Sin este flag solo lista candidatos}';

    protected $description = 'Sanea flash_crown incompletos: reintenta Anita (incl. CIP) en días no validados anteriores al corte ERP.';

    public function handle(FlashCrownService $service): int
    {
        if (! EntornoEmpresaSupport::esCrown()) {
            $this->line('Flash Crown solo aplica en entorno CROWN.');

            return self::SUCCESS;
        }
        if (! (bool) config('caja.flash_crown_sanear_fallback_anita.habilitado', true)) {
            $this->line('Saneamiento fallback Anita Flash Crown deshabilitado.');

            return self::SUCCESS;
        }

        $hasta = trim((string) $this->option('hasta'));
        $hastaYmd = $hasta !== ''
            ? Carbon::parse($hasta)->toDateString()
            : now()->subDay()->toDateString();

        $desdeOpt = trim((string) $this->option('desde'));
        $diasOpt = $this->option('dias');
        $diasDefault = (int) config('caja.flash_crown_sanear_fallback_anita.dias_atras', 7);
        $dias = $diasOpt !== null && $diasOpt !== ''
            ? max(1, (int) $diasOpt)
            : $diasDefault;

        $desdeYmd = $desdeOpt !== ''
            ? Carbon::parse($desdeOpt)->toDateString()
            : Carbon::parse($hastaYmd)->subDays($dias - 1)->toDateString();

        $salaIds = null;
        $salaOpt = trim((string) $this->option('sala'));
        if ($salaOpt !== '') {
            $sala = ctype_digit($salaOpt)
                ? Sala::query()->find((int) $salaOpt)
                : Sala::query()->where('codigo', strtoupper($salaOpt))->first();
            if ($sala === null) {
                $this->error('Sala no encontrada: '.$salaOpt);

                return self::FAILURE;
            }
            $salaIds = [(int) $sala->id];
        }

        $ejecutar = (bool) $this->option('ejecutar');
        $this->info(sprintf(
            'Flash Crown sanear fallback Anita | %s → %s | %s',
            $desdeYmd,
            $hastaYmd,
            $ejecutar ? 'EJECUTAR' : 'DRY-RUN'
        ));

        try {
            $res = $service->sanearFallbackAnitaRango($desdeYmd, $hastaYmd, $ejecutar, $salaIds);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $tabla = [];
        foreach ($res['filas'] as $fila) {
            $tabla[] = [
                $fila['codigo'],
                $fila['fecha'],
                $fila['flash_id'],
                $fila['accion'],
                $fila['detalle'],
            ];
        }
        if ($tabla !== []) {
            $this->table(['Sala', 'Fecha', 'Flash', 'Acción', 'Detalle'], $tabla);
        } else {
            $this->line('Sin candidatos en el rango.');
        }

        $this->info(sprintf(
            'Candidatos=%d actualizados=%d sin_cambio=%d errores=%d',
            $res['candidatos'],
            $res['actualizados'],
            $res['sin_cambio'],
            count($res['errores'])
        ));
        foreach ($res['errores'] as $err) {
            $this->warn($err);
        }

        if (! $ejecutar) {
            $this->warn('Sin --ejecutar no se grabó nada.');
            $this->comment(
                'Para grabar: php artisan flash-crown:sanear-fallback-anita'
                .' --desde='.$desdeYmd.' --hasta='.$hastaYmd.' --ejecutar'
            );
        }

        return self::SUCCESS;
    }
}
