<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Repositories\Sueldos\Empleado_SueldosRepositoryInterface;
use Illuminate\Console\Command;

/**
 * Alta y actualización de legajos desde Anita. No corre desde el listado.
 */
class SueldosSincronizarEmpleadosAnitaCommand extends Command
{
    protected $signature = 'sueldos:sincronizar-empleados-anita
        {--ejecutar : Persiste altas y actualizaciones. Sin este flag no escribe}';

    protected $description = 'Sincroniza empleados de sueldos desde Anita (legajos, egreso/estado y datos organizativos).';

    public function handle(Empleado_SueldosRepositoryInterface $repository): int
    {
        if (! $this->option('ejecutar')) {
            $enErp = \App\Models\Sueldos\Empleado_Sueldos::query()->count();
            $this->warn('Dry-run: no se escribió nada. Empleados en ERP: '.$enErp.'.');
            $this->line('Agregá --ejecutar para importar legajos faltantes y actualizar egreso, estado y datos organizativos.');

            return self::SUCCESS;
        }

        $this->info('Sincronizando empleados desde Anita…');
        $r = $repository->sincronizarConAnita();

        if (! empty($r['errores'])) {
            foreach ($r['errores'] as $error) {
                $this->error((string) $error);
            }

            return self::FAILURE;
        }

        $this->info(
            'En Anita: '.($r['en_anita'] ?? 0)
            .'; nuevos: '.($r['importados'] ?? 0)
            .'; ya existentes: '.($r['ya_existia'] ?? 0)
            .'; egreso/estado: '.($r['actualizados_egreso'] ?? 0)
            .'; datos organizativos: '.($r['actualizados_datos'] ?? 0)
            .'; CBU: '.($r['actualizados_banco'] ?? 0)
            .'; código vacaciones: '.($r['actualizados_vacacion'] ?? 0)
            .'; cuenta en: '.($r['actualizados_cuenta'] ?? 0)
            .'; sin empresa ERP: '.($r['sin_empresa'] ?? 0)
            .'. Historia: '.($r['historia'] ?? 0)
            .' · Leyendas: '.($r['leyendas'] ?? 0)
            .' · Bases: '.($r['bases'] ?? 0).'.'
        );

        return self::SUCCESS;
    }
}
