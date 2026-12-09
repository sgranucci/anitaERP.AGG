<?php

namespace App\Console\Commands\Compras;

use Illuminate\Console\Command;

/**
 * Un solo barrido: las facturas de proveedor pendientes entran a Anita
 * antes que las órdenes de pago, porque la OP aplica esas facturas.
 */
class ComprasSincronizarBridgeAnitaCommand extends Command
{
    protected $signature = 'compras:sincronizar-bridge-anita
                            {--dry-run : Lista facturas y órdenes pendientes sin grabar en el bridge}
                            {--limite= : Máximo de comprobantes y de órdenes a procesar}';

    protected $description = 'Barrido Anita: primero facturas de proveedor pendientes, después órdenes de pago';

    public function handle(): int
    {
        $opciones = [];
        if ($this->option('dry-run')) {
            $opciones['--dry-run'] = true;
        }
        $limite = trim((string) ($this->option('limite') ?? ''));
        if ($limite !== '') {
            $opciones['--limite'] = $limite;
        }

        $this->info('1/2 Facturas de proveedor que todavía no están en Anita');
        $facturas = $this->call('comprobante-proveedor:sincronizar-bridge', $opciones);

        $this->newLine();
        $this->info('2/2 Órdenes de pago que todavía no están en Anita');
        $ordenes = $this->call('pagoproveedor:sincronizar-bridge', $opciones);

        return ($facturas !== self::SUCCESS || $ordenes !== self::SUCCESS)
            ? self::FAILURE
            : self::SUCCESS;
    }
}
