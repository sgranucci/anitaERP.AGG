<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Configuracion\PadronIibbArchivosPurgaSupport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Libera disco borrando archivos de padrón ya importados (bandeja ok/error, temp, storage).
 *
 * Scheduler: diario. En consola preferir --dry-run primero.
 */
class PurgarPadronIibbArchivosCommand extends Command
{
    protected $signature = 'padron-iibb:purge-archivos
                            {--dry-run : Solo lista qué borraría, sin borrar}
                            {--dias= : Antigüedad mínima en días (default config padrones_iibb.archivos_purga.dias)}';

    protected $description = 'Borra archivos de padrones IIBB ya importados con más de N días (bandeja ok/error + storage)';

    public function handle(): int
    {
        if (! PadronIibbArchivosPurgaSupport::habilitada() && ! $this->option('dry-run')) {
            $this->warn('Purga de archivos deshabilitada (padrones_iibb.archivos_purga.habilitada=false). Use --dry-run para listar igual.');

            return self::SUCCESS;
        }

        $dias = max(1, (int) ($this->option('dias') ?: PadronIibbArchivosPurgaSupport::diasRetencion()));
        $simulacion = (bool) $this->option('dry-run');
        $candidatos = PadronIibbArchivosPurgaSupport::candidatos($dias);

        if ($candidatos === []) {
            $this->info("Nada que borrar con más de {$dias} día(s).");

            return self::SUCCESS;
        }

        $bytes = array_sum(array_column($candidatos, 'bytes'));
        $this->info(sprintf(
            '%s %d archivo(s) (%.1f MB) con más de %d día(s):',
            $simulacion ? 'Simulado:' : 'A borrar:',
            count($candidatos),
            $bytes / 1048576,
            $dias
        ));

        $filas = [];
        foreach ($candidatos as $item) {
            $filas[] = [
                $item['origen'],
                number_format($item['bytes'] / 1048576, 2).' MB',
                date('Y-m-d H:i', $item['mtime']),
                $item['ruta'],
            ];
        }
        $this->table(['Origen', 'Tamaño', 'mtime', 'Ruta'], $filas);

        if ($simulacion) {
            return self::SUCCESS;
        }

        $resultado = PadronIibbArchivosPurgaSupport::borrar($candidatos);

        Log::info('padron_iibb:purge_archivos', [
            'dias' => $dias,
            'borrados' => $resultado['borrados'],
            'bytes' => $resultado['bytes'],
            'rechazados' => $resultado['rechazados'],
        ]);

        $this->info(sprintf(
            'Borrados %d archivo(s) (%.1f MB).',
            $resultado['borrados'],
            $resultado['bytes'] / 1048576
        ));

        if ($resultado['rechazados'] > 0) {
            $this->error(sprintf(
                'No se pudieron borrar %d archivo(s) por permisos. Correr como www-data si hace falta.',
                $resultado['rechazados']
            ));
            foreach (array_slice($resultado['errores'], 0, 10) as $ruta) {
                $this->line('  '.$ruta);
            }

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
