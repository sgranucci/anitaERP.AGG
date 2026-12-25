<?php

namespace App\Console\Commands;

use App\Support\Database\MigracionFacturacionSupport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Aplica las migraciones pendientes. Fuera de la ventana tranquila deja para después
 * solo las que tocan la facturación, y las que dependen de ellas.
 */
class MigracionesAplicarCommand extends Command
{
    protected $signature = 'migraciones:aplicar
                            {--ver : Solo muestra qué aplicaría y qué frenaría}
                            {--ya : Aplica todo aunque haya cajas facturando}
                            {--revisar-pull= : Revisa migraciones entrantes de una ref git (ej. origin/main) sin bajar el código}';

    protected $description = 'Migra lo pendiente; frena en horario de venta lo que afecta a la facturación';

    public function handle(): int
    {
        $ref = trim((string) $this->option('revisar-pull'));
        if ($ref !== '') {
            return $this->revisarPull($ref);
        }

        $pendientes = self::pendientes();
        if ($pendientes === []) {
            $this->info('No hay migraciones pendientes.');

            return self::SUCCESS;
        }

        $frenadas = MigracionFacturacionSupport::frenoActivo(now()) && ! $this->option('ya')
            ? self::frenadas($pendientes)
            : [];
        $aplicar = array_diff_key($pendientes, $frenadas);

        foreach ($aplicar as $nombre => $ruta) {
            $this->line('  aplica  '.$nombre);
        }
        foreach ($frenadas as $nombre => $motivo) {
            $this->warn('  frenada '.$nombre.' ('.$motivo.')');
        }

        $codigo = self::SUCCESS;
        if ($aplicar !== [] && ! $this->option('ver')) {
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                DB::statement('SET SESSION lock_wait_timeout = '.(int) config('migraciones_facturacion.espera_lock_segundos', 10));
            }

            MigracionFacturacionSupport::$filtroAplicado = true;
            try {
                $codigo = $this->call('migrate', [
                    '--force' => true,
                    '--realpath' => true,
                    '--path' => array_values($aplicar),
                ]);
            } finally {
                MigracionFacturacionSupport::$filtroAplicado = false;
            }
        }

        if ($frenadas !== []) {
            $this->warn(sprintf(
                'Quedan %d sin aplicar porque afectan a la facturación. Hasta entonces, lo que dependa de ellas puede fallar.',
                count($frenadas),
            ));
            $this->line(sprintf(
                'Entre las %s y las %s: php artisan migraciones:aplicar. Si no puede esperar: php artisan migraciones:aplicar --ya',
                config('migraciones_facturacion.desde'),
                config('migraciones_facturacion.hasta'),
            ));
        }

        return $codigo;
    }

    /** @return array<string, string> nombre => ruta */
    public static function pendientes(): array
    {
        $migrator = app('migrator');
        $archivos = $migrator->getMigrationFiles(array_merge($migrator->paths(), [database_path('migrations')]));
        $corridas = $migrator->repositoryExists() ? $migrator->getRepository()->getRan() : [];

        return array_diff_key($archivos, array_flip($corridas));
    }

    /**
     * @param  array<string, string>  $pendientes
     * @return array<string, string> nombre => motivo
     */
    public static function frenadas(array $pendientes): array
    {
        $nucleo = MigracionFacturacionSupport::tablasNucleo();
        $referenciadas = MigracionFacturacionSupport::tablasReferenciadas();
        $frenadas = [];
        $tablasFrenadas = [];

        foreach ($pendientes as $nombre => $ruta) {
            $codigo = (string) file_get_contents($ruta);
            $usadas = MigracionFacturacionSupport::tablasUsadas($codigo);
            $afectadas = MigracionFacturacionSupport::tablasAfectadas($codigo, $nucleo, $referenciadas);
            $dependencia = array_intersect($usadas, $tablasFrenadas);

            if ($afectadas !== []) {
                $frenadas[$nombre] = 'toca '.implode(', ', $afectadas);
            } elseif ($dependencia !== []) {
                $frenadas[$nombre] = 'depende de una frenada: '.implode(', ', $dependencia);
            } else {
                continue;
            }

            $tablasFrenadas = array_unique(array_merge($tablasFrenadas, $usadas));
        }

        return $frenadas;
    }

    private function revisarPull(string $ref): int
    {
        if (! MigracionFacturacionSupport::frenoActivo(now()) || $this->option('ya')) {
            return self::SUCCESS;
        }

        $salida = [];
        $codigo = 0;
        exec('git diff --name-only --diff-filter=AM HEAD..'.escapeshellarg($ref).' -- database/migrations/', $salida, $codigo);
        if ($codigo !== 0) {
            $this->error('No pude comparar HEAD contra '.$ref.'.');

            return self::FAILURE;
        }

        $entrantes = [];
        foreach ($salida as $ruta) {
            $ruta = trim($ruta);
            if ($ruta === '' || ! str_ends_with($ruta, '.php')) {
                continue;
            }
            $contenido = shell_exec('git show '.escapeshellarg($ref.':'.$ruta));
            if (is_string($contenido)) {
                $entrantes[basename($ruta, '.php')] = $contenido;
            }
        }

        if ($entrantes === []) {
            return self::SUCCESS;
        }

        $nucleo = MigracionFacturacionSupport::tablasNucleo();
        $referenciadas = MigracionFacturacionSupport::tablasReferenciadas();
        $frenadas = [];

        foreach ($entrantes as $nombre => $contenido) {
            $afectadas = MigracionFacturacionSupport::tablasAfectadas($contenido, $nucleo, $referenciadas);
            if ($afectadas !== []) {
                $frenadas[$nombre] = 'toca '.implode(', ', $afectadas);
            }
        }

        if ($frenadas === []) {
            return self::SUCCESS;
        }

        $this->error('Deploy frenado antes del git pull: hay migraciones entrantes que afectan a la facturación.');
        foreach ($frenadas as $nombre => $motivo) {
            $this->warn('  '.$nombre.' ('.$motivo.')');
        }
        $this->line(sprintf(
            'Hacer el deploy entre las %s y las %s. Si es urgente: ./deploy/pull.sh --ya',
            config('migraciones_facturacion.desde'),
            config('migraciones_facturacion.hasta'),
        ));

        return 2;
    }
}
