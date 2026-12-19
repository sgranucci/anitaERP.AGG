<?php

namespace App\Console\Commands;

use App\Services\Ventas\Mercadolibre\MercadolibrePedidoSyncService;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Carbon\Carbon;
use Illuminate\Console\Command;

class MercadolibreSincronizarPedidosCommand extends Command
{
    protected $signature = 'mercadolibre:sincronizar-pedidos
                            {--dias= : Ventana hacia atrás (default config)}
                            {--desde= : Fecha Y-m-d}
                            {--hasta= : Fecha Y-m-d}';

    protected $description = 'Sincroniza órdenes pagadas de Mercado Libre (Ferli).';

    public function handle(MercadolibrePedidoSyncService $sync): int
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            $this->warn('Solo aplica en entorno Ferli.');

            return self::SUCCESS;
        }

        $dias = (int) ($this->option('dias') ?: config('mercadolibre.sync_cron_dias', 7));
        $dias = max(1, min(60, $dias));
        $desde = trim((string) ($this->option('desde') ?: ''));
        $hasta = trim((string) ($this->option('hasta') ?: ''));
        if ($desde === '') {
            $desde = Carbon::now()->subDays($dias)->format('Y-m-d');
        }
        if ($hasta === '') {
            $hasta = Carbon::now()->format('Y-m-d');
        }

        $this->info("Sincronizando Mercado Libre {$desde} → {$hasta}…");
        $creados = 0;
        $actualizados = 0;
        $paginas = 0;
        $offset = 0;
        $vueltas = 0;
        do {
            $resultado = $sync->sincronizarRango($desde, $hasta, null, $offset);
            if (! ($resultado['ok'] ?? false)) {
                $this->error($resultado['error'] ?? 'Error');

                return self::FAILURE;
            }
            $creados += (int) $resultado['creados'];
            $actualizados += (int) $resultado['actualizados'];
            $paginas += (int) $resultado['paginas'];
            $siguiente = (int) ($resultado['offset'] ?? 0);
            if (! empty($resultado['incompleto']) && $siguiente <= $offset) {
                $this->error('La sincronización no avanzó de offset '.$offset.'.');

                return self::FAILURE;
            }
            $offset = $siguiente;
            $vueltas++;
        } while (! empty($resultado['incompleto']) && $vueltas < 50);

        if (! empty($resultado['incompleto'])) {
            $this->error('Quedó incompleto en offset '.$offset.'.');

            return self::FAILURE;
        }

        $this->info(sprintf(
            'OK: %d nuevos, %d actualizados, %d páginas.',
            $creados,
            $actualizados,
            $paginas
        ));

        return self::SUCCESS;
    }
}
