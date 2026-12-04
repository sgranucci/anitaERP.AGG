<?php

namespace App\Services\Stock;

use App\Models\Stock\Combinacion;
use App\Support\Stock\ArticuloCombinacionFotoSupport;
use App\Support\Stock\CombinacionFotoHuellaSupport;
use App\Support\Stock\CombinacionFotoIndiceSupport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Throwable;

final class CombinacionBusquedaFotoService
{
    /**
     * Reindexa combinaciones con foto. Devuelve métricas de corrida.
     *
     * @param  callable(int $procesados, int $total, ?string $msg): void|null  $onProgress
     * @return array{procesados:int,indexados:int,omitidos:int,errores:int,total:int,path:string}
     */
    public function indexar(bool $force = false, ?int $limit = null, ?callable $onProgress = null): array
    {
        $query = Combinacion::query()
            ->select(['id', 'articulo_id', 'codigo', 'nombre', 'foto'])
            ->with(['articulos:id,sku,descripcion'])
            ->whereNotNull('foto')
            ->where('foto', '!=', '')
            ->orderBy('id');

        if ($limit !== null && $limit > 0) {
            $query->limit($limit);
        }

        $filas = $query->get();
        $total = $filas->count();
        $indice = $force ? [
            'version' => CombinacionFotoHuellaSupport::VERSION,
            'generado_en' => null,
            'cantidad' => 0,
            'items' => [],
        ] : CombinacionFotoIndiceSupport::leer();

        $procesados = 0;
        $indexados = 0;
        $omitidos = 0;
        $errores = 0;

        foreach ($filas as $combo) {
            $procesados++;
            $key = (string) $combo->id;
            $sku = (string) ($combo->articulos->sku ?? '');
            $path = ArticuloCombinacionFotoSupport::rutaAbsoluta(
                (string) ($combo->foto ?? ''),
                $sku,
                (string) ($combo->codigo ?? '')
            );

            if ($path === null) {
                $omitidos++;
                if (isset($indice['items'][$key])) {
                    unset($indice['items'][$key]);
                }
                if ($onProgress) {
                    $onProgress($procesados, $total, 'sin archivo id='.$combo->id);
                }
                continue;
            }

            $mtime = (int) (@filemtime($path) ?: 0);
            $bytes = (int) (@filesize($path) ?: 0);
            $prev = $indice['items'][$key] ?? null;
            if (
                ! $force
                && is_array($prev)
                && (int) ($prev['mtime'] ?? 0) === $mtime
                && (int) ($prev['bytes'] ?? 0) === $bytes
                && ! empty($prev['dhash'])
                && is_array($prev['hist'] ?? null)
            ) {
                $omitidos++;
                if ($onProgress) {
                    $onProgress($procesados, $total, null);
                }
                continue;
            }

            try {
                $huella = CombinacionFotoHuellaSupport::desdeArchivo($path);
                if ($huella === null) {
                    $errores++;
                    if ($onProgress) {
                        $onProgress($procesados, $total, 'huella null id='.$combo->id);
                    }
                    continue;
                }
                $indice['items'][$key] = [
                    'combinacion_id' => (int) $combo->id,
                    'articulo_id' => (int) $combo->articulo_id,
                    'sku' => $sku,
                    'codigo' => (string) ($combo->codigo ?? ''),
                    'nombre' => (string) ($combo->nombre ?? ''),
                    'foto' => basename($path),
                    'dhash' => $huella['dhash'],
                    'hist' => $huella['hist'],
                    'mtime' => $huella['mtime'] ?? $mtime,
                    'bytes' => $huella['bytes'] ?? $bytes,
                ];
                $indexados++;
            } catch (Throwable $e) {
                $errores++;
                Log::warning('combinacion_busqueda_foto.indexar_error', [
                    'combinacion_id' => $combo->id,
                    'error' => $e->getMessage(),
                ]);
            }

            if ($onProgress) {
                $onProgress($procesados, $total, null);
            }

            // Checkpoint poco frecuente: el JSON crece y escribir seguido se pone lento.
            if ($indexados > 0 && ($indexados % 1500) === 0) {
                CombinacionFotoIndiceSupport::escribir($indice);
            }
        }

        CombinacionFotoIndiceSupport::escribir($indice);

        return [
            'procesados' => $procesados,
            'indexados' => $indexados,
            'omitidos' => $omitidos,
            'errores' => $errores,
            'total' => $total,
            'path' => CombinacionFotoIndiceSupport::pathAbsoluto(),
        ];
    }

    /**
     * @return array{ok:bool,mensaje?:string,indice_cantidad:int,resultados:list<array<string,mixed>>}
     */
    public function buscarDesdeUpload(UploadedFile $foto, ?int $topK = null): array
    {
        if (! CombinacionFotoIndiceSupport::habilitado()) {
            return [
                'ok' => false,
                'mensaje' => 'La búsqueda por foto está deshabilitada.',
                'indice_cantidad' => 0,
                'resultados' => [],
            ];
        }

        $indice = CombinacionFotoIndiceSupport::leer();
        if (($indice['cantidad'] ?? 0) < 1) {
            return [
                'ok' => false,
                'mensaje' => 'No hay índice de fotos. Ejecutá: php artisan stock:indexar-combinacion-fotos',
                'indice_cantidad' => 0,
                'resultados' => [],
            ];
        }

        $bin = @file_get_contents($foto->getRealPath() ?: '');
        if ($bin === false || $bin === '') {
            return [
                'ok' => false,
                'mensaje' => 'No se pudo leer la foto subida.',
                'indice_cantidad' => (int) $indice['cantidad'],
                'resultados' => [],
            ];
        }

        $query = CombinacionFotoHuellaSupport::desdeBinario($bin);
        if ($query === null) {
            return [
                'ok' => false,
                'mensaje' => 'Formato de imagen no soportado.',
                'indice_cantidad' => (int) $indice['cantidad'],
                'resultados' => [],
            ];
        }

        $topK = $topK ?? (int) config('combinacion_busqueda_foto.top_k', 12);
        $scoreMin = (float) config('combinacion_busqueda_foto.score_minimo', 0.42);
        $peso = (float) config('combinacion_busqueda_foto.peso_dhash', 0.40);

        $candidatos = [];
        foreach ($indice['items'] as $item) {
            if (! is_array($item)) {
                continue;
            }
            $score = CombinacionFotoHuellaSupport::similitud($query, $item, $peso);
            if ($score < $scoreMin) {
                continue;
            }
            $candidatos[] = [
                'combinacion_id' => (int) ($item['combinacion_id'] ?? 0),
                'articulo_id' => (int) ($item['articulo_id'] ?? 0),
                'sku' => (string) ($item['sku'] ?? ''),
                'codigo' => (string) ($item['codigo'] ?? ''),
                'nombre' => (string) ($item['nombre'] ?? ''),
                'foto' => (string) ($item['foto'] ?? ''),
                'foto_url' => $this->urlFotoPublica((string) ($item['foto'] ?? '')),
                'score' => round($score, 4),
            ];
        }

        usort($candidatos, static fn ($a, $b) => $b['score'] <=> $a['score']);
        $candidatos = array_slice($candidatos, 0, max(1, $topK));

        return [
            'ok' => true,
            'indice_cantidad' => (int) $indice['cantidad'],
            'resultados' => $candidatos,
        ];
    }

    /**
     * @return array{habilitado:bool,cantidad:int,generado_en:?string,path:string}
     */
    public function estado(): array
    {
        $indice = CombinacionFotoIndiceSupport::leer();

        return [
            'habilitado' => CombinacionFotoIndiceSupport::habilitado(),
            'cantidad' => (int) ($indice['cantidad'] ?? 0),
            'generado_en' => $indice['generado_en'] ?? null,
            'path' => CombinacionFotoIndiceSupport::pathAbsoluto(),
        ];
    }

    private function urlFotoPublica(string $foto): ?string
    {
        $foto = ltrim(str_replace(['\\', '..'], ['/', ''], trim($foto)), '/');
        if ($foto === '') {
            return null;
        }
        $public = public_path('storage/imagenes/fotos_articulos/'.$foto);
        if (! is_file($public)) {
            $storage = storage_path('app/public/imagenes/fotos_articulos/'.$foto);
            if (! is_file($storage)) {
                return null;
            }
        }

        return asset('storage/imagenes/fotos_articulos/'.$foto);
    }
}
