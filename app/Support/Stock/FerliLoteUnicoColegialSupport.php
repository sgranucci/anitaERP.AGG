<?php

namespace App\Support\Stock;

use App\Models\Stock\Articulo;
use App\Models\Stock\Combinacion;
use App\Models\Stock\Subcategoria;
use App\Models\Ventas\Ordentrabajo;
use App\Support\Configuracion\EntornoEmpresaSupport;
use RuntimeException;

/**
 * Ferli: artículos de subcategoría COLEGIAL consolidan el alta de producción
 * (fin de empaque / tarea 32) en un lote único por artículo + combinación.
 *
 * Código de lote = SKU × 100 + código de combinación (ej. FIORELLA 06 / C.NEGRO
 * → 1100070601). El bucket queda `L:{lote}` y el picking lo consume como lote.
 */
final class FerliLoteUnicoColegialSupport
{
    private const NOMBRE_SUBCATEGORIA = 'COLEGIAL';

    /** Factor para embebber el código de combinación (1–99) tras el SKU. */
    private const FACTOR_COMBINACION = 100;

    /** @var array<int, bool> */
    private static array $cacheArticulo = [];

    /** @var array<string, int> clave articulo|combinacion => lote */
    private static array $cacheLote = [];

    private static ?int $subcategoriaId = null;

    private static bool $subcategoriaResuelta = false;

    public static function olvidarCache(): void
    {
        self::$cacheArticulo = [];
        self::$cacheLote = [];
        self::$subcategoriaId = null;
        self::$subcategoriaResuelta = false;
    }

    public static function esArticuloColegial(int $articuloId): bool
    {
        if ($articuloId <= 0 || ! EntornoEmpresaSupport::esFerli()) {
            return false;
        }
        if (array_key_exists($articuloId, self::$cacheArticulo)) {
            return self::$cacheArticulo[$articuloId];
        }

        $subcategoriaId = self::subcategoriaColegialId();
        if ($subcategoriaId <= 0) {
            return self::$cacheArticulo[$articuloId] = false;
        }

        $artSub = (int) (Articulo::query()->whereKey($articuloId)->value('subcategoria_id') ?? 0);

        return self::$cacheArticulo[$articuloId] = $artSub === $subcategoriaId;
    }

    /**
     * Lote único estable de ese artículo + combinación.
     */
    public static function loteUnicoDeArticuloCombinacion(int $articuloId, int $combinacionId): int
    {
        if ($articuloId <= 0 || $combinacionId <= 0) {
            throw new RuntimeException('Artículo/combinación inválidos para lote único colegial.');
        }

        $clave = $articuloId.'|'.$combinacionId;
        if (array_key_exists($clave, self::$cacheLote)) {
            return self::$cacheLote[$clave];
        }

        $sku = trim((string) (Articulo::query()->whereKey($articuloId)->value('sku') ?? ''));
        if ($sku === '' || ! ctype_digit($sku) || (int) $sku <= 0) {
            throw new RuntimeException(
                'Artículo '.$articuloId.' colegial sin SKU numérico para lote único (sku='.$sku.').'
            );
        }

        $comb = Combinacion::query()
            ->whereKey($combinacionId)
            ->where('articulo_id', $articuloId)
            ->first(['id', 'codigo']);
        if (! $comb) {
            throw new RuntimeException(
                'Combinación '.$combinacionId.' no pertenece al artículo '.$articuloId.' (lote colegial).'
            );
        }

        $codigoComb = trim((string) ($comb->codigo ?? ''));
        if ($codigoComb === '' || ! ctype_digit($codigoComb)) {
            throw new RuntimeException(
                'Combinación '.$combinacionId.' sin código numérico para lote colegial (codigo='.$codigoComb.').'
            );
        }
        $codigoCombInt = (int) $codigoComb;
        if ($codigoCombInt < 1 || $codigoCombInt >= self::FACTOR_COMBINACION) {
            throw new RuntimeException(
                'Código de combinación '.$codigoComb.' fuera de rango 1–99 para lote colegial.'
            );
        }

        $lote = ((int) $sku) * self::FACTOR_COMBINACION + $codigoCombInt;

        // Si existiera una OT con ese código, otIdDeLote podría fusionar el bucket.
        if (Ordentrabajo::query()->where('codigo', (string) $lote)->exists()) {
            throw new RuntimeException(
                'No se puede usar el lote colegial '.$lote.': ya existe una OT con ese código.'
            );
        }

        return self::$cacheLote[$clave] = $lote;
    }

    public static function subcategoriaColegialId(): int
    {
        if (self::$subcategoriaResuelta) {
            return self::$subcategoriaId ?? 0;
        }
        self::$subcategoriaResuelta = true;

        $codigoConfig = trim((string) config('consprod.SUBCATEGORIA_COLEGIAL_CODIGO', ''));
        if ($codigoConfig !== '') {
            $id = (int) (Subcategoria::query()->where('codigo', $codigoConfig)->value('id') ?? 0);
            if ($id > 0) {
                return self::$subcategoriaId = $id;
            }
        }

        $id = (int) (Subcategoria::query()
            ->whereRaw('UPPER(TRIM(nombre)) = ?', [self::NOMBRE_SUBCATEGORIA])
            ->value('id') ?? 0);

        return self::$subcategoriaId = $id;
    }
}
