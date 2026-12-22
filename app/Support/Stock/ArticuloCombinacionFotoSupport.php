<?php

namespace App\Support\Stock;

/**
 * Resuelve ruta absoluta de foto de combinación / artículo (calzado Ferli).
 */
final class ArticuloCombinacionFotoSupport
{
    /**
     * @return string|null path absoluto legible por PhpSpreadsheet Drawing
     */
    public static function rutaAbsoluta(?string $foto, ?string $sku = null, ?string $codigoCombinacion = null): ?string
    {
        $candidatos = [];

        $foto = self::nombreArchivoValido($foto);
        if ($foto !== null) {
            $candidatos[] = $foto;
            if (! str_contains($foto, '.')) {
                $candidatos[] = $foto.'.jpg';
            }
        }

        $sku = trim((string) $sku);
        $codigo = trim((string) $codigoCombinacion);
        if ($sku !== '' && $codigo !== '') {
            $candidatos[] = $sku.'-'.$codigo.'.jpg';
            $candidatos[] = $sku.'-'.$codigo.'.jpeg';
            $candidatos[] = $sku.'-'.$codigo.'.png';
        }

        $bases = [
            storage_path('app/public/imagenes/fotos_articulos'),
            public_path('storage/imagenes/fotos_articulos'),
        ];

        foreach ($candidatos as $nombre) {
            $nombre = ltrim(str_replace(['\\', '..'], ['/', ''], $nombre), '/');
            if ($nombre === '') {
                continue;
            }
            foreach ($bases as $base) {
                $path = $base.DIRECTORY_SEPARATOR.$nombre;
                if (is_file($path) && is_readable($path)) {
                    return $path;
                }
            }
        }

        return null;
    }

    /**
     * Igual que rutaAbsoluta() pero contra el listado del directorio en memoria:
     * el directorio de fotos es un recurso de red y un is_file() por fila no escala.
     */
    public static function nombreEnDisco(?string $foto, ?string $sku = null, ?string $codigoCombinacion = null): ?string
    {
        $listado = self::listadoDirectorio();
        $candidatos = [];
        $foto = self::nombreArchivoValido($foto);
        if ($foto !== null) {
            $foto = ltrim(str_replace(['\\', '..'], ['/', ''], $foto), '/');
            $candidatos[] = $foto;
            if (! str_contains($foto, '.')) {
                $candidatos[] = $foto.'.jpg';
            }
        }
        $sku = trim((string) $sku);
        $codigo = trim((string) $codigoCombinacion);
        if ($sku !== '' && $codigo !== '') {
            foreach (['jpg', 'jpeg', 'png'] as $ext) {
                $candidatos[] = $sku.'-'.$codigo.'.'.$ext;
            }
        }
        foreach ($candidatos as $nombre) {
            $real = $listado[mb_strtolower($nombre)] ?? null;
            if ($real !== null) {
                return $real;
            }
        }

        return null;
    }

    public static function rutaDesdeNombreEnDisco(string $nombre): string
    {
        return storage_path('app/public/imagenes/fotos_articulos').DIRECTORY_SEPARATOR.$nombre;
    }

    /**
     * Nombre de archivo usable. El maestro Ferli guarda el texto NULL cuando no hay foto.
     */
    public static function nombreArchivoValido(mixed $foto): ?string
    {
        $foto = trim((string) ($foto ?? ''));
        if ($foto === '' || strcasecmp($foto, 'NULL') === 0) {
            return null;
        }

        return $foto;
    }

    /**
     * URL para <img> en pantallas: archivo en disco, o el candidato sku-codigo.jpg.
     */
    public static function urlParaVista(?string $foto, ?string $sku = null, ?string $codigoCombinacion = null): string
    {
        $url = self::urlPublica($foto, $sku, $codigoCombinacion);
        if ($url !== null && $url !== '') {
            return $url;
        }

        $nombre = self::nombreArchivoValido($foto);
        if ($nombre !== null) {
            return asset('storage/imagenes/fotos_articulos/'.$nombre);
        }

        $sku = trim((string) $sku);
        $codigo = trim((string) $codigoCombinacion);
        if ($sku !== '' && $codigo !== '') {
            return asset('storage/imagenes/fotos_articulos/'.$sku.'-'.$codigo.'.jpg');
        }

        return '';
    }

    /**
     * URL pública para <img> (null si no hay archivo en disco).
     */
    public static function urlPublica(?string $foto, ?string $sku = null, ?string $codigoCombinacion = null): ?string
    {
        $nombre = self::nombreEnDisco($foto, $sku, $codigoCombinacion);
        if ($nombre === null || $nombre === '') {
            return null;
        }

        return asset('storage/imagenes/fotos_articulos/'.$nombre);
    }

    /**
     * @return array<string,string> nombre en minúsculas => nombre real
     */
    private static function listadoDirectorio(): array
    {
        static $listado = null;
        if ($listado !== null) {
            return $listado;
        }
        $listado = [];
        $dir = storage_path('app/public/imagenes/fotos_articulos');
        foreach (@scandir($dir) ?: [] as $f) {
            if ($f !== '' && $f[0] !== '.') {
                $listado[mb_strtolower($f)] = $f;
            }
        }

        return $listado;
    }
}
