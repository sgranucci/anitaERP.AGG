<?php

namespace App\Support\Stock;

use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

/**
 * Índice visual: atributos de visión (tipo, silueta, color, detalles) por foto.
 *
 * Claves: "c{combinacion_id}" = foto del catálogo; "r{token}" = foto de góndola
 * confirmada por un empleado con "Es este".
 */
final class CombinacionFotoIndiceVisualSupport
{
    public const VERSION = 1;

    private const CACHE_KEY = 'stock.combinacion_foto_indice_visual.v1';

    private const STOPWORDS = [
        'CON', 'SIN', 'PARA', 'TIPO', 'COLOR', 'ESTILO', 'MUJER', 'HOMBRE', 'NENA', 'NENE', 'CALZADO',
        'PAR', 'DEL', 'LAS', 'LOS', 'UNA', 'UNO', 'QUE', 'MUY', 'TONO', 'TONOS', 'PARTE', 'ZONA',
        'APARENTE', 'VISIBLE', 'DISENO', 'DETALLE', 'DETALLES', 'FOTO', 'IMAGEN',
    ];

    private const FAMILIAS_COLOR = [
        'NEGRO' => ['NEGRO', 'BLACK', 'NERO'],
        'BLANCO' => ['BLANCO', 'WHITE', 'OFF WHITE', 'OFFWHITE', 'MARFIL'],
        'ROSA' => ['ROSA', 'ROSADO', 'PINK', 'FUCSIA', 'FUCHSIA', 'MAGENTA'],
        'BEIGE' => ['BEIGE', 'NUDE', 'VISON', 'TAUPE', 'ARENA', 'CREMA', 'ECRU', 'CRUDO', 'CAMEL', 'HUESO'],
        'MARRON' => ['MARRON', 'CUOIO', 'CHOCOLATE', 'CAFE', 'SUELA', 'CANELA', 'TABACO', 'COGNAC', 'HAVANA'],
        'GRIS' => ['GRIS', 'GRAY', 'GREY', 'CINZA', 'PLOMO', 'TOPO'],
        'AZUL' => ['AZUL', 'BLUE', 'NAVY', 'MARINO', 'CELESTE', 'JEAN', 'DENIM'],
        'ROJO' => ['ROJO', 'RED', 'BORDO', 'VINO', 'CEREZA'],
        'VERDE' => ['VERDE', 'GREEN', 'OLIVA', 'MILITAR', 'MENTA'],
        'AMARILLO' => ['AMARILLO', 'YELLOW', 'MOSTAZA'],
        'NARANJA' => ['NARANJA', 'ORANGE', 'CORAL'],
        'VIOLETA' => ['VIOLETA', 'LILA', 'PURPURA', 'LAVANDA'],
        'DORADO' => ['DORADO', 'ORO', 'GOLD', 'COBRE', 'BRONCE'],
        'PLATEADO' => ['PLATEADO', 'PLATA', 'SILVER', 'METALIZADO'],
    ];

    public static function pathAbsoluto(): string
    {
        $rel = trim((string) config('combinacion_busqueda_foto.indice_visual_path', 'stock/combinacion_foto_indice_visual.json'), '/');

        return storage_path('app/'.$rel);
    }

    public static function directorioReferencias(): string
    {
        $rel = trim((string) config('combinacion_busqueda_foto.referencias_path', 'stock/combinacion_foto_referencias'), '/');

        return storage_path('app/'.$rel);
    }

    public static function rutaReferencia(int $combinacionId, string $token): string
    {
        return self::directorioReferencias().DIRECTORY_SEPARATOR.$combinacionId.DIRECTORY_SEPARATOR.$token.'.jpg';
    }

    /**
     * @return array{version:int,generado_en:?string,cantidad:int,items:array<string,array<string,mixed>>}
     */
    public static function leer(): array
    {
        $path = self::pathAbsoluto();
        $mtime = is_file($path) ? (int) filemtime($path) : 0;

        return Cache::remember(self::CACHE_KEY.'.'.$mtime, 600, static fn () => self::leerDeDisco());
    }

    /**
     * Read-modify-write con lock exclusivo (el comando de indexado y el botón "Es este" escriben el mismo archivo).
     *
     * @param  callable(array): array  $fn
     */
    public static function actualizar(callable $fn): array
    {
        $path = self::pathAbsoluto();
        $dir = dirname($path);
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException('No se pudo crear '.$dir);
        }

        $lock = fopen($path.'.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('No se pudo abrir el lock del índice visual.');
        }

        try {
            flock($lock, LOCK_EX);
            $indice = $fn(self::leerDeDisco());
            $indice['version'] = self::VERSION;
            $indice['generado_en'] = now()->toDateTimeString();
            $indice['cantidad'] = count($indice['items'] ?? []);

            $tmp = $path.'.tmp';
            file_put_contents($tmp, json_encode($indice, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            rename($tmp, $path);
            clearstatcache(true, $path);

            return $indice;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * @return array{catalogo:int,referencias:int,generado_en:?string}
     */
    public static function resumen(): array
    {
        $indice = self::leer();
        $catalogo = 0;
        $referencias = 0;
        foreach ($indice['items'] as $key => $_) {
            if (str_starts_with((string) $key, 'r')) {
                $referencias++;
            } else {
                $catalogo++;
            }
        }

        return [
            'catalogo' => $catalogo,
            'referencias' => $referencias,
            'generado_en' => $indice['generado_en'],
        ];
    }

    /**
     * Mejores combinaciones del universo por parecido de atributos (una entrada por combinación).
     *
     * @param  array<string,mixed>  $consulta  atributos de CombinacionFotoVisionSupport::describir()
     * @param  array<int,true>|null  $universo  ids de combinación permitidos (null = todos)
     * @return list<array{combinacion_id:int,score_visual:float,item:array<string,mixed>,key:string}>
     */
    public static function buscar(array $consulta, ?array $universo, int $limit): array
    {
        $indice = self::leer();
        if ($indice['items'] === []) {
            return [];
        }

        $perfilConsulta = self::perfil($consulta);
        $mejor = [];
        foreach ($indice['items'] as $key => $item) {
            $cid = (int) ($item['combinacion_id'] ?? 0);
            if ($cid <= 0 || ($universo !== null && ! isset($universo[$cid]))) {
                continue;
            }
            $attrs = is_array($item['atributos'] ?? null) ? $item['atributos'] : [];
            $score = self::similitudPerfiles($perfilConsulta, self::perfil($attrs));
            if (($item['origen'] ?? '') === 'referencia') {
                // Foto tomada en el local: mismo ángulo y luz que la consulta.
                $score = min(1.0, $score + 0.05);
            }
            if (! isset($mejor[$cid]) || $score > $mejor[$cid]['score_visual']) {
                $mejor[$cid] = ['combinacion_id' => $cid, 'score_visual' => $score, 'item' => $item, 'key' => (string) $key];
            }
        }

        usort($mejor, static fn ($a, $b) => $b['score_visual'] <=> $a['score_visual']);

        return array_slice(array_values($mejor), 0, max(1, $limit));
    }

    /**
     * @param  array<string,mixed>  $a
     * @param  array<string,mixed>  $b
     */
    public static function similitud(array $a, array $b): float
    {
        return self::similitudPerfiles(self::perfil($a), self::perfil($b));
    }

    /**
     * @param  array{tipo:string,silueta:string,genero:string,color:array<string,true>,color_sec:array<string,true>,tokens:array<string,true>}  $q
     * @param  array{tipo:string,silueta:string,genero:string,color:array<string,true>,color_sec:array<string,true>,tokens:array<string,true>}  $c
     */
    private static function similitudPerfiles(array $q, array $c): float
    {
        $max = 25.0;
        $s = 0.0;

        if ($q['tipo'] !== '' && $c['tipo'] !== '') {
            $s += $q['tipo'] === $c['tipo'] ? 3.0 : -4.0;
        }
        if ($q['silueta'] !== '' && $c['silueta'] !== '') {
            $s += $q['silueta'] === $c['silueta'] ? 4.0 : -3.0;
        }
        if ($q['genero'] !== '' && $c['genero'] !== '') {
            $infantilQ = in_array($q['genero'], ['nino', 'nina'], true);
            $infantilC = in_array($c['genero'], ['nino', 'nina'], true);
            if ($q['genero'] === $c['genero']) {
                $s += 1.0;
            } elseif ($infantilQ !== $infantilC) {
                $s -= 2.0;
            }
        }
        if ($q['color'] !== [] && $c['color'] !== []) {
            $s += array_intersect_key($q['color'], $c['color']) !== [] ? 3.0 : -1.5;
        }
        $sec = count(array_intersect_key($q['color_sec'], $c['color_sec'] + $c['color']));
        $s += min(2.0, (float) $sec);

        if ($q['tokens'] !== [] && $c['tokens'] !== []) {
            $inter = count(array_intersect_key($q['tokens'], $c['tokens']));
            $union = count($q['tokens'] + $c['tokens']);
            $s += $union > 0 ? 6.0 * ($inter / $union) * 2.0 : 0.0;
        }

        return max(0.0, min(1.0, $s / $max));
    }

    /**
     * @param  array<string,mixed>  $a
     * @return array{tipo:string,silueta:string,genero:string,color:array<string,true>,color_sec:array<string,true>,tokens:array<string,true>}
     */
    private static function perfil(array $a): array
    {
        $norm = static fn ($v) => ($t = mb_strtolower(trim((string) $v))) === 'otro' || $t === 'desconocido' ? '' : $t;

        $secundarios = is_array($a['colores_secundarios'] ?? null) ? implode(' ', $a['colores_secundarios']) : '';
        $detalles = is_array($a['detalles_distintivos'] ?? null) ? implode(' ', $a['detalles_distintivos']) : '';

        return [
            'tipo' => $norm($a['tipo'] ?? ''),
            'silueta' => $norm($a['silueta'] ?? ''),
            'genero' => $norm($a['genero'] ?? ''),
            'color' => self::familiasColor((string) ($a['color_principal'] ?? '')),
            'color_sec' => self::familiasColor($secundarios),
            'tokens' => self::tokens($detalles.' '.($a['estilo'] ?? '').' '.($a['material_aparente'] ?? '').' '.($a['descripcion_corta'] ?? '')),
        ];
    }

    /**
     * @return array<string,true>
     */
    private static function familiasColor(string $texto): array
    {
        $texto = ' '.self::plano($texto).' ';
        $out = [];
        foreach (self::FAMILIAS_COLOR as $familia => $sinonimos) {
            foreach ($sinonimos as $s) {
                if (str_contains($texto, $s)) {
                    $out[$familia] = true;
                    break;
                }
            }
        }

        return $out;
    }

    /**
     * @return array<string,true>
     */
    private static function tokens(string $texto): array
    {
        $out = [];
        foreach (preg_split('/[^A-Z0-9Ñ]+/u', self::plano($texto)) ?: [] as $tok) {
            if (mb_strlen($tok) < 4 || in_array($tok, self::STOPWORDS, true) || isset(self::FAMILIAS_COLOR[$tok])) {
                continue;
            }
            // Raíz corta: FLORES / FLORAL / FLOR, TACHAS / TACHA.
            $out[mb_substr($tok, 0, 4)] = true;
        }

        return $out;
    }

    private static function plano(string $texto): string
    {
        $texto = mb_strtoupper($texto);

        return strtr($texto, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U']);
    }

    /**
     * @return array{version:int,generado_en:?string,cantidad:int,items:array<string,array<string,mixed>>}
     */
    private static function leerDeDisco(): array
    {
        $vacio = ['version' => self::VERSION, 'generado_en' => null, 'cantidad' => 0, 'items' => []];
        $path = self::pathAbsoluto();
        if (! is_file($path) || ! is_readable($path)) {
            return $vacio;
        }
        try {
            $data = json_decode((string) file_get_contents($path), true);
        } catch (Throwable) {
            return $vacio;
        }
        if (! is_array($data) || ! is_array($data['items'] ?? null)) {
            return $vacio;
        }

        return [
            'version' => (int) ($data['version'] ?? self::VERSION),
            'generado_en' => isset($data['generado_en']) ? (string) $data['generado_en'] : null,
            'cantidad' => count($data['items']),
            'items' => $data['items'],
        ];
    }
}
