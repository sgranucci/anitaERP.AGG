<?php

namespace App\Support\Stock;

use App\Models\Stock\Combinacion;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Índice en disco de huellas visuales de combinaciones.
 */
final class CombinacionFotoIndiceSupport
{
    private const CACHE_KEY = 'stock.combinacion_foto_indice.v1';

    public static function pathAbsoluto(): string
    {
        $rel = trim((string) config('combinacion_busqueda_foto.indice_path', 'stock/combinacion_foto_indice.json'), '/');

        return storage_path('app/'.$rel);
    }

    public static function habilitado(): bool
    {
        return filter_var(config('combinacion_busqueda_foto.habilitado', true), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @return array{version:int,generado_en:?string,cantidad:int,items:array<string,array<string,mixed>>}
     */
    public static function leer(): array
    {
        $path = self::pathAbsoluto();
        $mtime = is_file($path) ? (int) filemtime($path) : 0;
        $cacheKey = self::CACHE_KEY.'.'.$mtime;

        return Cache::remember($cacheKey, 600, static function () use ($path) {
            if (! is_file($path) || ! is_readable($path)) {
                return self::indiceVacio();
            }
            try {
                $json = file_get_contents($path);
                $data = is_string($json) ? json_decode($json, true) : null;
            } catch (Throwable) {
                return self::indiceVacio();
            }
            if (! is_array($data) || ! isset($data['items']) || ! is_array($data['items'])) {
                return self::indiceVacio();
            }

            return [
                'version' => (int) ($data['version'] ?? CombinacionFotoHuellaSupport::VERSION),
                'generado_en' => isset($data['generado_en']) ? (string) $data['generado_en'] : null,
                'cantidad' => (int) ($data['cantidad'] ?? count($data['items'])),
                'items' => $data['items'],
            ];
        });
    }

    /**
     * @param  array{version:int,generado_en:?string,cantidad:int,items:array<string,array<string,mixed>>}  $indice
     */
    public static function escribir(array $indice): void
    {
        $path = self::pathAbsoluto();
        $dir = dirname($path);
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $indice['cantidad'] = count($indice['items'] ?? []);
        $indice['generado_en'] = now()->toDateTimeString();
        $indice['version'] = CombinacionFotoHuellaSupport::VERSION;

        $tmp = $path.'.tmp';
        file_put_contents(
            $tmp,
            json_encode($indice, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );
        rename($tmp, $path);
        self::olvidarCache();
    }

    public static function olvidarCache(): void
    {
        $path = self::pathAbsoluto();
        $mtime = is_file($path) ? (int) filemtime($path) : 0;
        Cache::forget(self::CACHE_KEY.'.'.$mtime);
        // También limpia claves viejas cercanas (best-effort).
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Upsert de una combinación (tras guardar foto técnica).
     */
    public static function upsertCombinacion(Combinacion $combinacion): bool
    {
        if (! self::habilitado()) {
            return false;
        }

        $combinacion->loadMissing('articulos:id,sku,descripcion');
        $sku = (string) ($combinacion->articulos->sku ?? '');
        $path = ArticuloCombinacionFotoSupport::rutaAbsoluta(
            (string) ($combinacion->foto ?? ''),
            $sku,
            (string) ($combinacion->codigo ?? '')
        );
        if ($path === null) {
            return self::quitar((int) $combinacion->id);
        }

        $huella = CombinacionFotoHuellaSupport::desdeArchivo($path);
        if ($huella === null) {
            return false;
        }

        $indice = self::leer();
        $indice['items'][(string) $combinacion->id] = [
            'combinacion_id' => (int) $combinacion->id,
            'articulo_id' => (int) $combinacion->articulo_id,
            'sku' => $sku,
            'codigo' => (string) ($combinacion->codigo ?? ''),
            'nombre' => (string) ($combinacion->nombre ?? ''),
            'foto' => basename($path),
            'dhash' => $huella['dhash'],
            'hist' => $huella['hist'],
            'mtime' => $huella['mtime'] ?? 0,
            'bytes' => $huella['bytes'] ?? 0,
        ];
        self::escribir($indice);

        return true;
    }

    public static function quitar(int $combinacionId): bool
    {
        if ($combinacionId <= 0) {
            return false;
        }
        $indice = self::leer();
        $key = (string) $combinacionId;
        if (! isset($indice['items'][$key])) {
            return false;
        }
        unset($indice['items'][$key]);
        self::escribir($indice);

        return true;
    }

    /**
     * @return array{version:int,generado_en:?string,cantidad:int,items:array<string,array<string,mixed>>}
     */
    private static function indiceVacio(): array
    {
        return [
            'version' => CombinacionFotoHuellaSupport::VERSION,
            'generado_en' => null,
            'cantidad' => 0,
            'items' => [],
        ];
    }
}
