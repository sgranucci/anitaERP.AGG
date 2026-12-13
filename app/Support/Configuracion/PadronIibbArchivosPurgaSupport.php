<?php

declare(strict_types=1);

namespace App\Support\Configuracion;

use App\Models\Configuracion\Padron_Iibb_Carga;
use FilesystemIterator;
use Illuminate\Support\Facades\DB;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;

/**
 * Candidatos a borrar en disco una vez importados (bandeja ok/error, temp, storage/app/padrones).
 *
 * No toca entrada ni procesando de la bandeja, ni homes del operador (PADRON_IIBB_DIRS).
 */
final class PadronIibbArchivosPurgaSupport
{
    public static function diasRetencion(): int
    {
        return max(1, (int) config('padrones_iibb.archivos_purga.dias', 5));
    }

    public static function habilitada(): bool
    {
        return (bool) config('padrones_iibb.archivos_purga.habilitada', true);
    }

    /**
     * @return list<array{ruta: string, bytes: int, origen: string, mtime: int}>
     */
    public static function candidatos(?int $dias = null): array
    {
        $dias = max(1, $dias ?? self::diasRetencion());
        $limiteTs = now()->subDays($dias)->getTimestamp();
        $protegidos = self::rutasEnProceso();

        $salida = [];
        $vistos = [];

        foreach (self::archivosBandejaArchivados($limiteTs) as $item) {
            self::agregar($salida, $vistos, $item, $protegidos);
        }
        foreach (self::archivosTemp($limiteTs) as $item) {
            self::agregar($salida, $vistos, $item, $protegidos);
        }
        foreach (self::archivosStorageImportados($limiteTs) as $item) {
            self::agregar($salida, $vistos, $item, $protegidos);
        }

        usort($salida, static fn (array $a, array $b): int => $b['bytes'] <=> $a['bytes']);

        return $salida;
    }

    /**
     * @param  list<array{ruta: string, bytes: int, origen: string, mtime: int}>  $candidatos
     * @return array{borrados: int, bytes: int, rechazados: int, errores: list<string>}
     */
    public static function borrar(array $candidatos): array
    {
        $borrados = 0;
        $bytes = 0;
        $rechazados = 0;
        $errores = [];

        foreach ($candidatos as $item) {
            $ruta = $item['ruta'];
            if (! is_file($ruta)) {
                continue;
            }
            if (@unlink($ruta)) {
                $borrados++;
                $bytes += (int) $item['bytes'];
            } else {
                $rechazados++;
                $errores[] = $ruta;
            }
        }

        return compact('borrados', 'bytes', 'rechazados', 'errores');
    }

    /**
     * @return list<array{ruta: string, bytes: int, origen: string, mtime: int}>
     */
    private static function archivosBandejaArchivados(int $limiteTs): array
    {
        $raiz = realpath(PadronIibbBandejaSupport::directorio());
        if ($raiz === false) {
            return [];
        }

        $salida = [];
        foreach (['ok', 'error'] as $estado) {
            $dir = $raiz.DIRECTORY_SEPARATOR.$estado;
            if (! is_dir($dir)) {
                continue;
            }
            foreach (self::archivosBajo($dir) as $archivo) {
                if ($archivo->getMTime() >= $limiteTs) {
                    continue;
                }
                if ($archivo->getFilename() === 'LEEME.txt') {
                    continue;
                }
                $salida[] = [
                    'ruta' => $archivo->getPathname(),
                    'bytes' => (int) $archivo->getSize(),
                    'origen' => 'bandeja/'.$estado,
                    'mtime' => (int) $archivo->getMTime(),
                ];
            }
        }

        return $salida;
    }

    /**
     * @return list<array{ruta: string, bytes: int, origen: string, mtime: int}>
     */
    private static function archivosTemp(int $limiteTs): array
    {
        $dir = storage_path('app/temp/padrones');
        if (! is_dir($dir)) {
            return [];
        }

        $salida = [];
        foreach (self::archivosBajo($dir) as $archivo) {
            if ($archivo->getMTime() >= $limiteTs) {
                continue;
            }
            $salida[] = [
                'ruta' => $archivo->getPathname(),
                'bytes' => (int) $archivo->getSize(),
                'origen' => 'temp/padrones',
                'mtime' => (int) $archivo->getMTime(),
            ];
        }

        return $salida;
    }

    /**
     * Archivos bajo storage/app/padrones (ARBA y sueltos) ya cargados con éxito hace ≥ N días.
     *
     * @return list<array{ruta: string, bytes: int, origen: string, mtime: int}>
     */
    private static function archivosStorageImportados(int $limiteTs): array
    {
        $raiz = realpath(storage_path('app/padrones'));
        if ($raiz === false) {
            return [];
        }

        $corte = date('Y-m-d H:i:s', $limiteTs);
        $rutasOk = [];
        try {
            $filas = DB::table('padron_iibb_carga')
                ->where('estado', Padron_Iibb_Carga::ESTADO_OK)
                ->where('updated_at', '<', $corte)
                ->whereNotNull('archivo')
                ->where('archivo', '!=', '')
                ->orderByDesc('id')
                ->limit(500)
                ->get(['archivo']);
        } catch (Throwable) {
            return [];
        }

        foreach ($filas as $fila) {
            $archivo = (string) $fila->archivo;
            if ($archivo === '') {
                continue;
            }
            $rutasOk[] = $archivo;
            // La bandeja guarda la ruta en procesando/; al archivar queda en ok/ con el mismo basename.
            $base = basename($archivo);
            if ($base !== '') {
                $rutasOk[] = $raiz.DIRECTORY_SEPARATOR.$base;
            }
            // ZIP ARBA → TXT Per/Ret del mismo período (PadronRGS112026.zip → PadronRGSPer112026.TXT).
            if (preg_match('/PadronRGS(\d{6})\.zip$/i', $base, $m) === 1) {
                $periodo = $m[1];
                $dirZip = is_file($archivo) ? dirname($archivo) : (string) config('padrones_iibb.arba.directorio', $raiz.'/arba');
                foreach (['PadronRGSPer', 'PadronRGSRet'] as $prefijo) {
                    foreach (['.TXT', '.txt', '.CSV', '.csv'] as $ext) {
                        $rutasOk[] = rtrim($dirZip, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$prefijo.$periodo.$ext;
                    }
                }
            }
        }

        $salida = [];
        $unicos = [];
        foreach ($rutasOk as $ruta) {
            $real = realpath($ruta) ?: (is_file($ruta) ? $ruta : null);
            if ($real === null || ! is_file($real) || isset($unicos[$real])) {
                continue;
            }
            // Solo storage/app/padrones (no homes ni bandeja: esa va por mtime en ok/).
            $realNorm = str_replace('\\', '/', $real);
            $raizNorm = str_replace('\\', '/', $raiz);
            if (! str_starts_with($realNorm, $raizNorm.'/')) {
                continue;
            }
            $mtime = (int) filemtime($real);
            if ($mtime >= $limiteTs) {
                // Carga vieja pero archivo recién tocado (re-descarga): no borrar.
                continue;
            }
            $unicos[$real] = true;
            $salida[] = [
                'ruta' => $real,
                'bytes' => (int) filesize($real),
                'origen' => 'storage/padrones',
                'mtime' => $mtime,
            ];
        }

        // Sueltos comprimidos / restos en la raíz de padrones con mtime viejo (ej. ARDJU….gz).
        foreach (self::archivosBajo($raiz) as $archivo) {
            $path = $archivo->getPathname();
            if (isset($unicos[$path]) || $archivo->getMTime() >= $limiteTs) {
                continue;
            }
            // En arba/ solo borramos si hubo carga OK (arriba). Acá, solo raíz de padrones.
            if (dirname($path) !== $raiz) {
                continue;
            }
            $unicos[$path] = true;
            $salida[] = [
                'ruta' => $path,
                'bytes' => (int) $archivo->getSize(),
                'origen' => 'storage/padrones',
                'mtime' => (int) $archivo->getMTime(),
            ];
        }

        return $salida;
    }

    /**
     * @return array<string, true> rutas absolutas referenciadas por cargas en_proceso
     */
    private static function rutasEnProceso(): array
    {
        $protegidos = [];
        try {
            $filas = DB::table('padron_iibb_carga')
                ->where('estado', Padron_Iibb_Carga::ESTADO_EN_PROCESO)
                ->whereNotNull('archivo')
                ->get(['archivo']);
        } catch (Throwable) {
            return [];
        }

        foreach ($filas as $fila) {
            $archivo = (string) $fila->archivo;
            if ($archivo === '') {
                continue;
            }
            $real = realpath($archivo);
            if ($real !== false) {
                $protegidos[$real] = true;
            }
            $protegidos[$archivo] = true;
        }

        return $protegidos;
    }

    /**
     * @param  list<array{ruta: string, bytes: int, origen: string, mtime: int}>  $salida
     * @param  array<string, true>  $vistos
     * @param  array{ruta: string, bytes: int, origen: string, mtime: int}  $item
     * @param  array<string, true>  $protegidos
     */
    private static function agregar(array &$salida, array &$vistos, array $item, array $protegidos): void
    {
        $ruta = $item['ruta'];
        if (isset($vistos[$ruta]) || isset($protegidos[$ruta])) {
            return;
        }
        $vistos[$ruta] = true;
        $salida[] = $item;
    }

    /**
     * @return iterable<SplFileInfo>
     */
    private static function archivosBajo(string $dir): iterable
    {
        if (! is_dir($dir)) {
            return [];
        }

        return new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
    }
}
