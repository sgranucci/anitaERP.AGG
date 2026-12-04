<?php

namespace App\Support\Stock;

use GdImage;
use RuntimeException;

/**
 * Huella visual liviana (dHash 64-bit + histograma RGB) para matching de fotos de combinación.
 * Pensado para catálogo Ferli sin dependencias ML externas.
 */
final class CombinacionFotoHuellaSupport
{
    public const VERSION = 1;

    private const DHASH_W = 9;

    private const DHASH_H = 8;

    private const HIST_BINS = 8;

    /**
     * @return array{version:int,dhash:string,hist:list<float>,mtime:int,bytes:int}|null
     */
    public static function desdeArchivo(string $path): ?array
    {
        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $bin = @file_get_contents($path);
        if ($bin === false || $bin === '') {
            return null;
        }

        $huella = self::desdeBinario($bin);
        if ($huella === null) {
            return null;
        }

        $huella['mtime'] = (int) (@filemtime($path) ?: 0);
        $huella['bytes'] = (int) (@filesize($path) ?: strlen($bin));

        return $huella;
    }

    /**
     * @return array{version:int,dhash:string,hist:list<float>}|null
     */
    public static function desdeBinario(string $binario): ?array
    {
        if ($binario === '') {
            return null;
        }

        $img = @imagecreatefromstring($binario);
        if (! ($img instanceof GdImage)) {
            return null;
        }

        try {
            return [
                'version' => self::VERSION,
                'dhash' => self::dHashHex($img),
                'hist' => self::histogramaRgb($img),
            ];
        } finally {
            imagedestroy($img);
        }
    }

    /**
     * Score [0..1]: mezcla similitud dHash + coseno de histograma.
     *
     * @param  array{dhash?:string,hist?:list<float>}  $a
     * @param  array{dhash?:string,hist?:list<float>}  $b
     */
    public static function similitud(array $a, array $b, float $pesoDhash = 0.40): float
    {
        $pesoDhash = max(0.0, min(1.0, $pesoDhash));
        $simHash = self::similitudDhash((string) ($a['dhash'] ?? ''), (string) ($b['dhash'] ?? ''));
        $simHist = self::coseno(
            is_array($a['hist'] ?? null) ? $a['hist'] : [],
            is_array($b['hist'] ?? null) ? $b['hist'] : []
        );

        return ($pesoDhash * $simHash) + ((1.0 - $pesoDhash) * $simHist);
    }

    public static function similitudDhash(string $hexA, string $hexB): float
    {
        $hexA = strtolower(trim($hexA));
        $hexB = strtolower(trim($hexB));
        if ($hexA === '' || $hexB === '' || strlen($hexA) !== 16 || strlen($hexB) !== 16) {
            return 0.0;
        }
        if (! ctype_xdigit($hexA) || ! ctype_xdigit($hexB)) {
            return 0.0;
        }

        $dist = 0;
        for ($i = 0; $i < 16; $i += 2) {
            $ba = hexdec(substr($hexA, $i, 2));
            $bb = hexdec(substr($hexB, $i, 2));
            $xor = $ba ^ $bb;
            $dist += self::popcount8($xor);
        }

        return max(0.0, 1.0 - ($dist / 64.0));
    }

    /**
     * @param  list<float>  $a
     * @param  list<float>  $b
     */
    public static function coseno(array $a, array $b): float
    {
        $n = min(count($a), count($b));
        if ($n === 0) {
            return 0.0;
        }
        $dot = 0.0;
        $na = 0.0;
        $nb = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $va = (float) $a[$i];
            $vb = (float) $b[$i];
            $dot += $va * $vb;
            $na += $va * $va;
            $nb += $vb * $vb;
        }
        if ($na <= 0.0 || $nb <= 0.0) {
            return 0.0;
        }

        return $dot / (sqrt($na) * sqrt($nb));
    }

    private static function dHashHex(GdImage $src): string
    {
        $gray = self::redimensionarGris($src, self::DHASH_W, self::DHASH_H);
        $bits = '';
        for ($y = 0; $y < self::DHASH_H; $y++) {
            for ($x = 0; $x < self::DHASH_W - 1; $x++) {
                $rgbL = imagecolorat($gray, $x, $y);
                $rgbR = imagecolorat($gray, $x + 1, $y);
                $l = ($rgbL >> 16) & 0xFF;
                $r = ($rgbR >> 16) & 0xFF;
                $bits .= $l > $r ? '1' : '0';
            }
        }
        imagedestroy($gray);

        $hex = '';
        for ($i = 0; $i < 64; $i += 8) {
            $hex .= sprintf('%02x', bindec(substr($bits, $i, 8)));
        }

        return $hex;
    }

    /**
     * @return list<float>
     */
    private static function histogramaRgb(GdImage $src): array
    {
        $w = 64;
        $h = 64;
        $small = imagecreatetruecolor($w, $h);
        if ($small === false) {
            throw new RuntimeException('No se pudo crear canvas para histograma.');
        }
        imagecopyresampled(
            $small,
            $src,
            0,
            0,
            0,
            0,
            $w,
            $h,
            imagesx($src),
            imagesy($src)
        );

        $bins = self::HIST_BINS;
        $hist = array_fill(0, $bins * 3, 0.0);
        $total = (float) ($w * $h);
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $rgb = imagecolorat($small, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $br = min($bins - 1, intdiv($r * $bins, 256));
                $bg = min($bins - 1, intdiv($g * $bins, 256));
                $bb = min($bins - 1, intdiv($b * $bins, 256));
                $hist[$br] += 1.0;
                $hist[$bins + $bg] += 1.0;
                $hist[(2 * $bins) + $bb] += 1.0;
            }
        }
        imagedestroy($small);

        if ($total > 0) {
            for ($i = 0, $c = count($hist); $i < $c; $i++) {
                $hist[$i] = round($hist[$i] / $total, 6);
            }
        }

        return $hist;
    }

    private static function redimensionarGris(GdImage $src, int $w, int $h): GdImage
    {
        $dst = imagecreatetruecolor($w, $h);
        if ($dst === false) {
            throw new RuntimeException('No se pudo crear canvas dHash.');
        }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $w, $h, imagesx($src), imagesy($src));
        imagefilter($dst, IMG_FILTER_GRAYSCALE);

        return $dst;
    }

    private static function popcount8(int $v): int
    {
        $v &= 0xFF;
        $v = $v - (($v >> 1) & 0x55);
        $v = ($v & 0x33) + (($v >> 2) & 0x33);

        return (($v + ($v >> 4)) & 0x0F);
    }
}
