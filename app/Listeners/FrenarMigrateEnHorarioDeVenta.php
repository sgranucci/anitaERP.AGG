<?php

namespace App\Listeners;

use App\Console\Commands\MigracionesAplicarCommand;
use App\Support\Database\MigracionFacturacionSupport;
use Illuminate\Console\Events\CommandStarting;
use RuntimeException;

/**
 * Cubre el `php artisan migrate` a mano: post-pull.sh no es el único camino.
 */
class FrenarMigrateEnHorarioDeVenta
{
    public function handle(CommandStarting $event): void
    {
        if (
            $event->command !== 'migrate'
            || ! app()->environment('production')
            || MigracionFacturacionSupport::$filtroAplicado
            || $event->input->hasParameterOption('--pretend')
            || ! MigracionFacturacionSupport::frenoActivo(now())
        ) {
            return;
        }

        $frenadas = MigracionesAplicarCommand::frenadas(MigracionesAplicarCommand::pendientes());
        if ($frenadas === []) {
            return;
        }

        throw new RuntimeException(
            'Hay migraciones pendientes que afectan a la facturación: '.implode(', ', array_keys($frenadas))
            .'. Use php artisan migraciones:aplicar, que corre el resto y deja estas para después'
            .' (con --ya aplica todo ahora).'
        );
    }
}
