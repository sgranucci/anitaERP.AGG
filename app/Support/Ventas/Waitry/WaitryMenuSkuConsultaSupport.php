<?php

namespace App\Support\Ventas\Waitry;

/**
 * Busca un SKU en la carta pública de getMenu (menus → categories → items).
 * Los menús deshabilitados (SIN MENU, NO-PREPARAR) no vienen en deep=true.
 */
final class WaitryMenuSkuConsultaSupport
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, true>
     */
    public static function skusDeRespuesta(array $data): array
    {
        $menus = $data['response'] ?? $data;
        if (! is_array($menus)) {
            return [];
        }

        $skus = [];
        foreach ($menus as $menu) {
            if (! is_array($menu)) {
                continue;
            }
            foreach ($menu['categories'] ?? [] as $categoria) {
                if (! is_array($categoria)) {
                    continue;
                }
                foreach ($categoria['items'] ?? [] as $item) {
                    if (! is_array($item)) {
                        continue;
                    }
                    foreach (['externalId', 'externalCode', 'external_id'] as $clave) {
                        $sku = mb_strtoupper(trim((string) ($item[$clave] ?? '')), 'UTF-8');
                        if ($sku !== '') {
                            $skus[$sku] = true;
                        }
                    }
                }
            }
        }

        return $skus;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function skuEnMenu(array $data, string $sku): bool
    {
        $sku = mb_strtoupper(trim($sku), 'UTF-8');

        return $sku !== '' && isset(self::skusDeRespuesta($data)[$sku]);
    }
}
