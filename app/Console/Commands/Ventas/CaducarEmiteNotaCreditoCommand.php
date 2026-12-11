<?php

declare(strict_types=1);

namespace App\Console\Commands\Ventas;

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\NotaCreditoClienteEmiteNcCaducidadSupport;
use Illuminate\Console\Command;

/**
 * El Bierzo: cada 2 horas apaga «Emite NC» si la habilitación ya superó la gracia.
 */
class CaducarEmiteNotaCreditoCommand extends Command
{
    protected $signature = 'ventas:caducar-emite-nc
                            {--dry-run : Lista vencidos y los que siguen en gracia, sin grabar}
                            {--ejecutar : Pasa a No Emite los que superaron la gracia}';

    protected $description = 'El Bierzo: pasa a No Emite NC los clientes habilitados hace más de 24 horas.';

    public function handle(NotaCreditoClienteEmiteNcCaducidadSupport $caducidad): int
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            $this->info('Solo aplica a El Bierzo.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $ejecutar = (bool) $this->option('ejecutar');
        if ($dryRun && $ejecutar) {
            $this->error('No combine --ejecutar con --dry-run.');

            return self::FAILURE;
        }

        if (! $dryRun && ! $ejecutar) {
            $this->warn('Sin --dry-run ni --ejecutar no se escribe. Use --dry-run para ver el impacto.');

            return self::SUCCESS;
        }

        if ($ejecutar) {
            $resultado = $caducidad->revocarVencidos();
        } else {
            $resultado = $caducidad->clasificar();
            $resultado['errores'] = [];
        }

        $this->info('Gracia: '.NotaCreditoClienteEmiteNcCaducidadSupport::HORAS_GRACIA.' horas desde la última habilitación.');
        $this->table(
            ['Código', 'Cliente', 'Habilitado', 'Horas', 'Fecha'],
            array_map(static fn (array $fila) => [
                $fila['codigo'],
                $fila['nombre'],
                $fila['habilitado_en'],
                $fila['horas'],
                $fila['origen_fecha'] === 'auditoria' ? 'auditoría' : 'alta del cliente',
            ], $resultado['vencidos'])
        );
        $this->info('A pasar a No Emite: '.count($resultado['vencidos']));

        if ($resultado['en_gracia'] !== []) {
            $this->info('En gracia (no se tocan):');
            $this->table(
                ['Código', 'Cliente', 'Habilitado', 'Horas'],
                array_map(static fn (array $fila) => [
                    $fila['codigo'],
                    $fila['nombre'],
                    $fila['habilitado_en'],
                    $fila['horas'],
                ], $resultado['en_gracia'])
            );
        }

        foreach ($resultado['errores'] as $error) {
            $this->error($error);
        }

        if ($dryRun) {
            $this->warn('Dry-run: no se grabó.');
        } else {
            $this->info('Grabado en el ERP. Anita se actualiza en el mismo paso; si un registro está bloqueado queda en el log.');
        }

        return $resultado['errores'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
