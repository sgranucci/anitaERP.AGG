<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Caja\CompensacionAnitaSyncService;
use Illuminate\Console\Command;

class CompensacionReintentarSyncAnitaCommand extends Command
{
    protected $signature = 'compensacion:reintentar-sync-anita {--limite=50 : Máximo de CMP a procesar}';

    protected $description = 'Reintenta sync Anita (climov/promov/aplmov/aplmovp CMP) para compensaciones pendientes o con error';

    public function handle(CompensacionAnitaSyncService $sync): int
    {
        $limite = max(1, (int) $this->option('limite'));
        $ok = $sync->reintentarPendientes($limite);
        $this->info("Compensaciones sincronizadas con Anita: {$ok} (límite {$limite}).");

        return self::SUCCESS;
    }
}
