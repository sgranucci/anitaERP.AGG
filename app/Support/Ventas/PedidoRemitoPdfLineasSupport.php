<?php

namespace App\Support\Ventas;

use App\Support\Stock\ArticuloSumaKilosSupport;

/**
 * Filas de PDF de pedido / remito de depósito.
 *
 * Modo remito / default (`mostrar_p_bonif` true):
 * - Renglón sin cargo del mismo artículo: no se imprime; su pesada/kilo va a P.BONIF.
 * - Renglón sin cargo de otro artículo: se imprime con kilos en Bonificación.
 * - Con % de descuento: parte pesada neta y P.BONIF.
 *
 * Modo orden de pedido (`mostrar_p_bonif` false, `regalo_renglon_propio` true):
 * - Todo renglón (también precio 0) se imprime igual: Unid / Kg / Cajas / Precio.
 * - Sin columna P.BONIF. en el PDF (los regalos van como segundo renglón a precio 0).
 * - `pieza_sin_bonif`: piezas a cobrar (0 en regalos; con % NxM resta la fracción bonificada).
 */
final class PedidoRemitoPdfLineasSupport
{
    /**
     * @param  iterable<int, object>  $articulos
     * @param  array{mostrar_p_bonif?: bool, regalo_renglon_propio?: bool}  $opciones
     * @return array{filas: list<array<string, mixed>>, totales: array<string, float>}
     */
    public static function armar($articulos, array $opciones = []): array
    {
        $mostrarPBonif = (bool) ($opciones['mostrar_p_bonif'] ?? true);
        $regaloRenglonPropio = (bool) ($opciones['regalo_renglon_propio'] ?? false);

        $filas = [];
        $totales = ['pieza' => 0., 'kilo' => 0., 'caja' => 0., 'pesada' => 0., 'bonificacion' => 0.];

        foreach ($articulos as $item) {
            $precio = (float) ($item->precio ?? 0);
            $kilo = (float) ($item->kilo ?? 0);
            $pesadaBruta = self::pesadaBruta($item, $kilo);
            $articuloId = (int) ($item->articulo_id ?? 0);
            $pieza = (float) ($item->pieza ?? 0);
            $caja = (float) ($item->caja ?? 0);
            // Pedido: kilo ya está en kg. Remito: kilo/pesada vienen en unidad de venta (UN/CAJ).
            $esPedidoConPesada = self::tieneAtributoPesada($item);
            $articuloModelo = $item->articulos ?? null;
            $sumaEnTotales = ArticuloSumaKilosSupport::articuloSuma($articuloModelo);
            $kiloParaTotal = $esPedidoConPesada
                ? $kilo
                : ArticuloCantidadAKilosSupport::aKilos($kilo, $articuloModelo);

            if ($precio <= 0.00001) {
                if ($regaloRenglonPropio) {
                    // Pedido: renglón propio a precio 0 (mismo u otro SKU), P.BONIF. vacío.
                    $filas[] = self::filaBase($item, $articuloId, $pieza, $kilo, $caja, 0.0, $pesadaBruta, 0.0, 0.0);
                    if ($sumaEnTotales) {
                        $totales['pieza'] += $pieza;
                        $totales['kilo'] += $kiloParaTotal;
                        $totales['caja'] += $caja;
                        if ($pesadaBruta > 0.00001) {
                            $totales['pesada'] += $esPedidoConPesada
                                ? $pesadaBruta
                                : ArticuloCantidadAKilosSupport::aKilos($pesadaBruta, $articuloModelo);
                        }
                    }
                    continue;
                }

                $extra = $pesadaBruta > 0 ? $pesadaBruta : $kilo;
                $extraParaTotal = $esPedidoConPesada
                    ? $extra
                    : ArticuloCantidadAKilosSupport::aKilos($extra, $articuloModelo);
                if ($filas !== []) {
                    $ultimo = count($filas) - 1;
                    if ((int) $filas[$ultimo]['articulo_id'] === $articuloId) {
                        if ($mostrarPBonif && $extra > 0.00001) {
                            $filas[$ultimo]['bonificacion'] += $extra;
                            if ($sumaEnTotales) {
                                $totales['bonificacion'] += $extraParaTotal;
                            }
                        }
                        continue;
                    }
                }

                // Regalo de otro artículo (remito): kilos en Bonificación.
                $filas[] = self::filaBase($item, $articuloId, $pieza, $kilo, $caja, 0.0, 0.0, $mostrarPBonif ? $extra : 0.0, 0.0);
                if ($sumaEnTotales) {
                    $totales['pieza'] += $pieza;
                    $totales['kilo'] += $kiloParaTotal;
                    $totales['caja'] += $caja;
                    if ($mostrarPBonif) {
                        $totales['bonificacion'] += $extraParaTotal;
                    }
                }
                continue;
            }

            $bonificacion = 0.;
            $pesadaNeta = $pesadaBruta;
            $pctBonificacion = self::porcentajeBonificacion($item);
            if ($mostrarPBonif) {
                if ($pctBonificacion > 0 && $pesadaBruta > 0) {
                    $bonificacion = round($pesadaBruta * $pctBonificacion / 100, 1);
                    $pesadaNeta = $pesadaBruta - $bonificacion;
                }
            }

            $filas[] = self::filaBase(
                $item,
                $articuloId,
                $pieza,
                $kilo,
                $caja,
                $precio,
                $pesadaNeta,
                $mostrarPBonif ? $bonificacion : 0.0,
                self::piezasSinBonificacion($pieza, $precio, $pctBonificacion)
            );
            if ($sumaEnTotales) {
                $totales['pieza'] += $pieza;
                $totales['kilo'] += $kiloParaTotal;
                $totales['caja'] += $caja;
                $totales['pesada'] += $esPedidoConPesada
                    ? $pesadaNeta
                    : ArticuloCantidadAKilosSupport::aKilos($pesadaNeta, $articuloModelo);
                if ($mostrarPBonif) {
                    $totales['bonificacion'] += $esPedidoConPesada
                        ? $bonificacion
                        : ArticuloCantidadAKilosSupport::aKilos($bonificacion, $articuloModelo);
                }
            }
        }

        return ['filas' => $filas, 'totales' => $totales];
    }

    /**
     * @param  object  $item
     * @return array<string, mixed>
     */
    private static function filaBase(
        $item,
        int $articuloId,
        float $pieza,
        float $kilo,
        float $caja,
        float $precio,
        float $pesada,
        float $bonificacion,
        float $piezaSinBonif
    ): array {
        return [
            'articulo_id' => $articuloId,
            'sku' => $item->articulos->sku ?? '',
            'pieza' => $pieza,
            'pieza_sin_bonif' => $piezaSinBonif,
            'kilo' => $kilo,
            'descuento' => $item->descuentoventa_ids->nombre ?? '',
            'descripcion' => $item->articulos->descripcion ?? '',
            'umd' => optional($item->unidadesdemedidas)->abreviatura
                ?? optional(optional($item->articulos)->unidadesdemedidas)->abreviatura
                ?? '',
            'caja' => $caja,
            'precio' => $precio,
            'pesada' => $pesada,
            'bonificacion' => $bonificacion,
        ];
    }

    /**
     * Piezas a cobrar: regalo → 0; con % de bonificación (10x1, etc.) resta esa fracción.
     */
    public static function piezasSinBonificacion(float $pieza, float $precio, float $pctBonificacion): float
    {
        if ($precio <= 0.00001) {
            return 0.;
        }
        if ($pctBonificacion <= 0) {
            return $pieza;
        }

        $bonifPiezas = round($pieza * $pctBonificacion / 100, 2);

        return max(0., round($pieza - $bonifPiezas, 2));
    }

    /**
     * @param  object  $item
     */
    private static function pesadaBruta($item, float $kilo): float
    {
        if (self::tieneAtributoPesada($item)) {
            if ($item instanceof \Illuminate\Database\Eloquent\Model) {
                return (float) $item->getAttribute('pesada');
            }

            return (float) $item->pesada;
        }

        // Remito: el kilo es la pesada bruta (en unidad de venta).
        return $kilo;
    }

    /**
     * @param  object  $item
     */
    private static function tieneAtributoPesada($item): bool
    {
        if ($item instanceof \Illuminate\Database\Eloquent\Model
            && array_key_exists('pesada', $item->getAttributes())) {
            return true;
        }

        return is_object($item) && property_exists($item, 'pesada');
    }

    /**
     * @param  object  $item
     */
    public static function porcentajeBonificacion($item): float
    {
        $pct = (float) (optional($item->descuentoventa_ids)->porcentajedescuento ?? 0);
        if ($pct > 0) {
            return $pct;
        }

        return (float) ($item->descuento ?? 0);
    }
}
