<?php

namespace App\Console\Commands;

use App\Services\Stock\CombinacionBusquedaFotoService;
use Illuminate\Console\Command;
use Throwable;

class StockIndexarCombinacionFotosCommand extends Command
{
    protected $signature = 'stock:indexar-combinacion-fotos
                            {--force : Regenera todas las huellas (ignora mtime)}
                            {--limit= : Solo las primeras N combinaciones con foto}';

    protected $description = 'Indexa fotos de combinaciones para búsqueda visual (dHash + histograma)';

    public function handle(CombinacionBusquedaFotoService $service): int
    {
        $force = (bool) $this->option('force');
        $limitRaw = $this->option('limit');
        $limit = ($limitRaw !== null && $limitRaw !== '') ? max(1, (int) $limitRaw) : null;

        $this->info('Indexando fotos de combinaciones…'.($force ? ' (force)' : ''));

        $bar = null;
        try {
            $res = $service->indexar($force, $limit, function (int $proc, int $total, ?string $msg) use (&$bar) {
                if ($bar === null && $total > 0) {
                    $bar = $this->output->createProgressBar($total);
                    $bar->start();
                }
                if ($bar) {
                    $bar->setProgress($proc);
                }
                if ($msg && $this->output->isVerbose()) {
                    $this->newLine();
                    $this->line($msg);
                }
            });
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($bar) {
            $bar->finish();
            $this->newLine(2);
        }

        $this->info('Listo.');
        $this->line('Procesados: '.$res['procesados']);
        $this->line('Indexados / actualizados: '.$res['indexados']);
        $this->line('Omitidos (sin cambio o sin archivo): '.$res['omitidos']);
        $this->line('Errores: '.$res['errores']);
        $this->line('Índice: '.$res['path']);

        return $res['errores'] > 0 && $res['indexados'] === 0 ? self::FAILURE : self::SUCCESS;
    }
}
