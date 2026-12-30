<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Contable\LibroIvaDigital\LibroIvaConfigVerificacionSupport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class LibroIvaConfigCommand extends Command
{
    protected $signature = 'libro-iva:config
        {accion : exportar, verificar o importar}
        {--empresa= : Id de la empresa}
        {--archivo= : JSON a leer (importar, verificar) o a escribir (exportar; si falta, se muestra en pantalla)}
        {--activar : Al importar, deja la solapa activa. Sin este flag queda cargada pero inactiva.}
        {--ejecutar : Al importar, graba. Sin este flag solo verifica.}';

    protected $description = 'Configuración del Libro IVA Digital por empresa: exportar a JSON, verificar e importar.';

    public function handle(): int
    {
        $empresaId = (int) $this->option('empresa');
        if ($empresaId <= 0) {
            $this->error('Falta --empresa.');

            return self::FAILURE;
        }

        return match ((string) $this->argument('accion')) {
            'exportar' => $this->exportar($empresaId),
            'verificar' => $this->verificar($empresaId),
            'importar' => $this->importar($empresaId),
            default => $this->accionInvalida(),
        };
    }

    private function exportar(int $empresaId): int
    {
        $json = json_encode(
            LibroIvaConfigVerificacionSupport::exportar($empresaId),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
        $archivo = (string) $this->option('archivo');
        if ($archivo === '') {
            $this->line($json);

            return self::SUCCESS;
        }
        file_put_contents($archivo, $json."\n");
        $this->info("Configuración de la empresa {$empresaId} exportada a {$archivo}.");

        return self::SUCCESS;
    }

    private function verificar(int $empresaId): int
    {
        $datos = (string) $this->option('archivo') !== ''
            ? $this->leerArchivo()
            : LibroIvaConfigVerificacionSupport::exportar($empresaId);
        if ($datos === null) {
            return self::FAILURE;
        }

        return $this->mostrar(LibroIvaConfigVerificacionSupport::verificar($empresaId, $datos)) ? self::SUCCESS : self::FAILURE;
    }

    private function importar(int $empresaId): int
    {
        $datos = $this->leerArchivo();
        if ($datos === null) {
            return self::FAILURE;
        }
        if (! $this->mostrar(LibroIvaConfigVerificacionSupport::verificar($empresaId, $datos))) {
            $this->error('No se importó nada: corregí los errores del archivo.');

            return self::FAILURE;
        }
        $nombre = (string) DB::table('empresa')->where('id', $empresaId)->value('nombre');
        if (! $this->option('ejecutar')) {
            $this->comment("No se grabó nada. Para cargarla en {$nombre}: --ejecutar".($this->option('activar') ? '' : ' (y --activar para habilitar la solapa)'));

            return self::SUCCESS;
        }
        LibroIvaConfigVerificacionSupport::importar($empresaId, $datos, (bool) $this->option('activar'));
        $this->info("Configuración cargada en {$nombre} (".($this->option('activar') ? 'activa' : 'inactiva').').');

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function leerArchivo(): ?array
    {
        $archivo = (string) $this->option('archivo');
        if ($archivo === '' || ! is_readable($archivo)) {
            $this->error('Falta --archivo o no se puede leer.');

            return null;
        }
        $datos = json_decode((string) file_get_contents($archivo), true);
        if (! is_array($datos) || ! is_array($datos['config'] ?? null)) {
            $this->error('El archivo no es una configuración válida (falta "config").');

            return null;
        }

        return $datos;
    }

    /**
     * @param  list<array{nivel: string, texto: string}>  $items
     */
    private function mostrar(array $items): bool
    {
        $errores = 0;
        foreach ($items as $item) {
            if ($item['nivel'] === 'error') {
                $errores++;
                $this->error('ERROR  '.$item['texto']);
            } else {
                $this->warn('AVISO  '.$item['texto']);
            }
        }
        if ($items === []) {
            $this->info('Configuración correcta, sin avisos.');
        } elseif ($errores === 0) {
            $this->info('Sin errores.');
        }

        return $errores === 0;
    }

    private function accionInvalida(): int
    {
        $this->error('Acción no válida: exportar, verificar o importar.');

        return self::FAILURE;
    }
}
