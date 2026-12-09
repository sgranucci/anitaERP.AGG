<?php

namespace App\Console\Commands\Compras;

use App\Services\Compras\PagoproveedorAnitaSyncBridgeService;
use App\Support\Compras\PagoproveedorAnitaBridgeGate;
use Illuminate\Console\Command;

class PagoproveedorSincronizarBridgeCommand extends Command
{
    protected $signature = 'pagoproveedor:sincronizar-bridge
                            {--dry-run : Lista las órdenes pendientes sin grabar en el bridge}
                            {--limite= : Máximo de órdenes a procesar}
                            {--id= : Solo este pagoproveedor.id}';

    protected $description = 'Sincroniza al bridge Anita las órdenes de pago ya grabadas en el ERP y todavía pendientes';

    public function handle(PagoproveedorAnitaSyncBridgeService $service): int
    {
        if (! PagoproveedorAnitaBridgeGate::syncBridgeProgramadoHabilitado()) {
            $this->warn('Barrido deshabilitado (sync_bridge.habilitada) o escritura Anita apagada.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $limite = trim((string) ($this->option('limite') ?? ''));
        $limiteInt = $limite !== '' ? max(1, (int) $limite) : null;

        $this->line(sprintf(
            'Barrido órdenes de pago ERP → bridge Anita%s%s',
            $dryRun ? ' · dry-run' : '',
            $limiteInt !== null ? ' · límite '.$limiteInt : '',
        ));

        $soloId = trim((string) ($this->option('id') ?? ''));
        $soloIdInt = $soloId !== '' ? (int) $soloId : null;

        $informe = $service->barrer($dryRun, $limiteInt, $soloIdInt);

        if ($informe['omitida']) {
            $this->warn((string) $informe['motivo']);

            return self::SUCCESS;
        }

        $this->table(
            ['Concepto', 'Cantidad'],
            [
                ['Pendientes', (string) $informe['total']],
                [$dryRun ? 'A sincronizar' : 'Sincronizadas', (string) ($dryRun ? $informe['total'] : $informe['sincronizadas'])],
                ['Errores', (string) count($informe['errores'])],
            ],
        );

        foreach ($informe['filas'] as $fila) {
            $this->info(sprintf(
                '#%d %s · %s',
                (int) $fila['id'],
                (string) $fila['etiqueta'],
                (string) $fila['estado'],
            ));
        }

        foreach ($informe['errores'] as $error) {
            $this->error(sprintf(
                '#%d %s: %s',
                (int) $error['id'],
                (string) $error['etiqueta'],
                (string) $error['mensaje'],
            ));
        }

        return $informe['errores'] !== [] ? self::FAILURE : self::SUCCESS;
    }
}
