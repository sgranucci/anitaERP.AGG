<?php

namespace App\Support\Ventas\FacturacionLocal;

use App\Models\Ventas\RemitoInterno;
use Illuminate\Support\Collection;

/**
 * Textos de líneas / artículos para el listado de remitos internos.
 */
class RemitoInternoListadoPresentacionSupport
{
    /**
     * @return list<string>
     */
    public static function textosLineas(RemitoInterno $remito): array
    {
        /** @var Collection<int, \App\Models\Ventas\RemitoInternoLinea> $lineas */
        $lineas = $remito->relationLoaded('lineas')
            ? $remito->lineas
            : $remito->lineas()->with(['articulo:id,sku,descripcion'])->orderBy('orden')->get();

        $out = [];
        foreach ($lineas as $linea) {
            $sku = trim((string) ($linea->articulo->sku ?? ''));
            $desc = trim((string) ($linea->descripcion ?: ($linea->articulo->descripcion ?? '')));
            $cant = (float) ($linea->cantidad ?? 0);
            $importe = (float) ($linea->importe ?? 0);
            $partes = array_values(array_filter([
                $sku !== '' ? $sku : null,
                $desc !== '' ? $desc : null,
                'Cant. '.self::formatoCantidad($cant),
                'Imp. '.number_format($importe, 2, ',', '.'),
            ]));
            if ($partes !== []) {
                $out[] = implode(' · ', $partes);
            }
        }

        return $out;
    }

    public static function formatoCantidad(float $cantidad): string
    {
        if (abs($cantidad - round($cantidad)) < 0.00001) {
            return (string) (int) round($cantidad);
        }

        return rtrim(rtrim(number_format($cantidad, 3, ',', '.'), '0'), ',');
    }
}
