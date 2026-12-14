<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Sueldos\VacacionFechasAnitaService;
use Illuminate\Console\Command;

class SueldosCompletarFechasVacacionesAnitaCommand extends Command
{
    protected $signature = 'sueldos:completar-fechas-vacaciones-anita
        {--ejecutar : Persiste. Sin este flag solo informa}';

    protected $description = 'Copia al legajo la salida programada (vacempl) y la real (vacreal) sin mover el tramo.';

    public function handle(VacacionFechasAnitaService $fechas): int
    {
        $ejecutar = (bool) $this->option('ejecutar');
        if (! $ejecutar) {
            $this->warn('Modo dry-run (no escribe). Agregá --ejecutar para persistir.');
        }
        $r = $fechas->completar(! $ejecutar);
        foreach ($r['errores'] as $error) {
            $this->error((string) $error);
        }
        if ($r['errores'] !== []) {
            return self::FAILURE;
        }
        $this->info(sprintf(
            '%s Filas: %d — a actualizar: %d — con fechas distintas: %d — sin par en Anita: %d',
            $ejecutar ? 'OK' : '[DRY-RUN]',
            $r['filas'],
            $r['actualizadas'],
            $r['distintas'],
            $r['sin_par']
        ));

        return self::SUCCESS;
    }
}
