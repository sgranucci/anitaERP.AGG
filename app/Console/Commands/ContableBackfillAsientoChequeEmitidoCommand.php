<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Contable\AsientoChequeEmitidoBackfillService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

final class ContableBackfillAsientoChequeEmitidoCommand extends Command
{
    protected $signature = 'contable:backfill-asiento-cheque-emitido
                            {--dry-run : Solo analiza (default si no hay --ejecutar)}
                            {--ejecutar : Persiste cheque_id, Ch: y splits en asiento_movimiento}';

    protected $description = 'Vincula cheques emitidos ERP a la pata banco del asiento (cheque_id + Ch: N)';

    public function handle(AsientoChequeEmitidoBackfillService $service): int
    {
        $ejecutar = (bool) $this->option('ejecutar');
        $dryRun = ! $ejecutar || (bool) $this->option('dry-run');

        if ($ejecutar && (bool) $this->option('dry-run')) {
            $this->error('No combine --ejecutar con --dry-run.');

            return self::FAILURE;
        }

        $this->line($dryRun ? 'DRY-RUN (sin persistir)' : 'EJECUTAR (persiste)');

        try {
            $resultado = $service->ejecutar(! $dryRun);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(['Concepto', 'Valor'], [
            ['Asientos candidatos', (string) $resultado['asientos']],
            [$dryRun ? 'A setear cheque_id' : 'Set cheque_id', (string) $resultado['set_cheque_id']],
            [$dryRun ? 'A append Ch:' : 'Append Ch:', (string) $resultado['append_ch']],
            [$dryRun ? 'A normalizar Ch' : 'Normalizar Ch', (string) $resultado['normalizar_ch']],
            [$dryRun ? 'A partir (split)' : 'Splits', (string) $resultado['split']],
        ]);

        if ($resultado['muestra'] !== []) {
            $this->line('Muestra (hasta 40):');
            foreach ($resultado['muestra'] as $fila) {
                $this->line(sprintf(
                    '  asiento %s (#%s): %s',
                    $fila['numeroasiento'] ?? '?',
                    $fila['asiento_id'] ?? '?',
                    implode('; ', $fila['acciones'] ?? [])
                ));
            }
        }

        $path = storage_path(sprintf(
            'logs/asiento_cheque_emitido_%s_%s.json',
            $dryRun ? 'dryrun' : 'exec',
            date('Ymd_His')
        ));
        File::put($path, json_encode($resultado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->line('Reporte JSON: '.$path);

        return self::SUCCESS;
    }
}
