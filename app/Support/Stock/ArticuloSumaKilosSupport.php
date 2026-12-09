<?php

declare(strict_types=1);

namespace App\Support\Stock;

use App\Models\Stock\Articulo;
use Illuminate\Support\Facades\Schema;

/**
 * Artículos que no suman kilos (p. ej. flete 903 en El Bierzo).
 *
 * Remito, COT, certificado, abasto, Villafranca F5 y el total de kilos
 * de la factura (renglón, subtotal de reparto y total del listado).
 * El importe de la factura no cambia. Los reportes de kilos de pedidos
 * siguen sumando lo cargado en el pedido.
 */
final class ArticuloSumaKilosSupport
{
    /** @var array<string, bool>|null sku normalizado => suma */
    private static ?array $cachePorSku = null;

    /** @var array<int, bool>|null */
    private static ?array $cachePorId = null;

    public static function columnaDisponible(): bool
    {
        try {
            return Schema::hasColumn('articulo', 'suma_kilos');
        } catch (\Throwable) {
            return false;
        }
    }

    public static function flushCache(): void
    {
        self::$cachePorSku = null;
        self::$cachePorId = null;
    }

    public static function articuloSuma(?Articulo $articulo): bool
    {
        if ($articulo === null || ! self::columnaDisponible()) {
            return true;
        }

        return (bool) ($articulo->suma_kilos ?? true);
    }

    /**
     * ¿Excluir este SKU de totales de kilos? (vacío, texto*, o suma_kilos=false).
     */
    public static function excluyeSkuDeKilos(string $sku): bool
    {
        $sku = trim($sku);
        if ($sku === '' || str_starts_with(strtolower($sku), 'texto')) {
            return true;
        }

        return ! self::skuSuma($sku);
    }

    public static function skuSuma(string $sku): bool
    {
        $sku = trim($sku);
        if ($sku === '') {
            return true;
        }
        if (! self::columnaDisponible()) {
            return true;
        }

        self::ensureCache();
        $norm = self::skuNormalizado($sku);
        if (isset(self::$cachePorSku[$norm])) {
            return self::$cachePorSku[$norm];
        }

        return true;
    }

    public static function articuloIdSuma(?int $articuloId): bool
    {
        if ($articuloId === null || $articuloId <= 0 || ! self::columnaDisponible()) {
            return true;
        }

        self::ensureCache();

        return self::$cachePorId[$articuloId] ?? true;
    }

    public static function kilosSiSuma(?Articulo $articulo, float $kilos): float
    {
        return self::articuloSuma($articulo) ? $kilos : 0.0;
    }

    public static function kilosSiSumaPorId(?int $articuloId, float $kilos): float
    {
        return self::articuloIdSuma($articuloId) ? $kilos : 0.0;
    }

    /**
     * ¿El renglón de impresión (factura/remito) suma en TOTALES de kilos?
     *
     * @param  array<string, mixed>  $item
     * @param  array<int, Articulo>  $articulosPorId
     */
    public static function itemSumaKilos(array $item, array $articulosPorId = []): bool
    {
        if (array_key_exists('suma_kilos', $item)) {
            return (bool) $item['suma_kilos'];
        }

        $articuloId = (int) ($item['articulo_id'] ?? 0);
        if ($articuloId > 0 && isset($articulosPorId[$articuloId])) {
            return self::articuloSuma($articulosPorId[$articuloId]);
        }

        $sku = trim((string) ($item['sku'] ?? ''));
        if ($sku !== '') {
            return ! self::excluyeSkuDeKilos($sku);
        }

        return true;
    }

    private static function ensureCache(): void
    {
        if (self::$cachePorSku !== null) {
            return;
        }

        self::$cachePorSku = [];
        self::$cachePorId = [];

        if (! self::columnaDisponible()) {
            return;
        }

        foreach (Articulo::query()->select(['id', 'sku', 'suma_kilos'])->get() as $art) {
            $suma = (bool) ($art->suma_kilos ?? true);
            self::$cachePorId[(int) $art->id] = $suma;
            $norm = self::skuNormalizado((string) $art->sku);
            if ($norm !== '') {
                self::$cachePorSku[$norm] = $suma;
            }
        }
    }

    public static function skuNormalizado(string $sku): string
    {
        $sku = trim($sku);
        $sin = ltrim($sku, '0');

        return $sin !== '' ? $sin : $sku;
    }
}
