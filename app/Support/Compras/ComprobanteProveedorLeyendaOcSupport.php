<?php

namespace App\Support\Compras;

use App\Models\Compras\Ordencompra;
use App\Support\Contable\MayorPlanoCuenta\MayorPlanoCuentaOcCompraResumenSupport;

/**
 * Ítems de la OC y leyenda de factura (tope 255) a partir de lo comprado.
 */
final class ComprobanteProveedorLeyendaOcSupport
{
    public const MAX_CARACTERES = 255;

    public const CACHE_PREFIJO = 'cp_leyenda_oc_v3_';

    public const CACHE_SEGUNDOS = 86400;

    /**
     * @return list<array{sku:string,descripcion:string,detalle:string,cantidad:float,partida:string}>
     */
    public static function itemsDesdeOrdencompra(Ordencompra $oc): array
    {
        $oc->loadMissing([
            'ordencompra_articulos.articulos:id,sku,descripcion',
            'ordencompra_articulos.partidagastos:id,codigo,detalle,articulo_id',
            'ordencompra_articulos.partidagastos.articulos:id,descripcion',
        ]);

        $items = [];
        foreach ($oc->ordencompra_articulos as $linea) {
            $articulo = $linea->articulos;
            $partida = $linea->partidagastos;
            $partidaTxt = '';
            if ($partida) {
                $partidaTxt = trim((string) (optional($partida->articulos)->descripcion ?? ''));
                if ($partidaTxt === '') {
                    $partidaTxt = trim((string) ($partida->detalle ?? ''));
                }
                if ($partidaTxt === '' && trim((string) ($partida->codigo ?? '')) !== '') {
                    $partidaTxt = 'Partida '.$partida->codigo;
                }
            }

            $items[] = [
                'sku' => trim((string) ($articulo->sku ?? '')),
                'descripcion' => trim((string) ($articulo->descripcion ?? '')),
                'detalle' => trim((string) ($linea->detalle ?? '')),
                'cantidad' => (float) ($linea->cantidad ?? 0),
                'partida' => $partidaTxt,
            ];
        }

        return $items;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    public static function leyendaDeterministica(array $items, ?string $detalleOc = null): string
    {
        $texto = MayorPlanoCuentaOcCompraResumenSupport::resumenDeterministico($items);
        if ($texto === '') {
            $texto = trim((string) $detalleOc);
        }

        return self::recortar($texto);
    }

    /**
     * La IA no puede meter palabras que no estén en los ítems (salvo conectores de compra).
     *
     * @param  list<array<string, mixed>>  $items
     */
    public static function leyendaAncladaAItems(string $leyenda, array $items): bool
    {
        $leyenda = trim($leyenda);
        if ($leyenda === '') {
            return false;
        }

        $fuente = '';
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $fuente .= ' '.MayorPlanoCuentaOcCompraResumenSupport::nombreItem($item);
            $fuente .= ' '.trim((string) ($item['descripcion'] ?? ''));
            $fuente .= ' '.trim((string) ($item['detalle'] ?? ''));
            $fuente .= ' '.trim((string) ($item['sku'] ?? ''));
            $fuente .= ' '.trim((string) ($item['partida'] ?? ''));
        }
        $fuenteN = self::normalizarParaAncla($fuente);
        if ($fuenteN === '') {
            return false;
        }

        $permitidas = [
            'compra', 'compras', 'servicio', 'servicios', 'varios', 'varias',
            'articulo', 'articulos', 'incluye', 'pedido', 'para', 'con',
        ];
        preg_match_all('/[\p{L}\p{N}]{4,}/u', self::normalizarParaAncla($leyenda), $tokens);
        foreach ($tokens[0] ?? [] as $token) {
            if (in_array($token, $permitidas, true)) {
                continue;
            }
            if (! str_contains($fuenteN, $token)) {
                return false;
            }
        }

        return true;
    }

    private static function normalizarParaAncla(string $texto): string
    {
        $texto = mb_strtolower($texto);
        $texto = strtr($texto, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        ]);

        return trim(preg_replace('/\s+/u', ' ', $texto) ?? $texto);
    }

    public static function recortar(string $texto): string
    {
        $texto = trim(preg_replace('/\s+/u', ' ', $texto) ?? $texto);
        if ($texto === '') {
            return '';
        }
        if (mb_strlen($texto) <= self::MAX_CARACTERES) {
            return $texto;
        }

        return rtrim(mb_substr($texto, 0, self::MAX_CARACTERES - 1)).'…';
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    public static function claveCache(int $ordencompraId, array $items, bool $iaHabilitada): string
    {
        $firma = MayorPlanoCuentaOcCompraResumenSupport::firmaItems($items);

        return self::CACHE_PREFIJO.$ordencompraId.'_'.($iaHabilitada ? 'ia' : 'reg').'_'
            .substr(sha1(json_encode($firma) ?: ''), 0, 16);
    }
}
