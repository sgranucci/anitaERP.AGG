<?php

declare(strict_types=1);

namespace App\Support\Ventas\Ferli;

use App\Models\Ventas\Ordentrabajo_Tarea;
use App\Models\Ventas\Pedido_Combinacion;
use App\Models\Ventas\Pedido_Combinacion_Talle;
use App\Models\Ventas\Venta;
use App\Models\Ventas\Venta_Emision;

/**
 * Ferli: pares que una NC devuelve, repartidos entre las líneas de pedido que la
 * factura de origen realmente facturó (tareas FACTURADA, picking y emisión).
 *
 * Hasta el 7/12/2026 la factura de OT agrupaba en un renglón las OT del mismo
 * artículo, combinación y precio, y `venta_emision` quedaba con la línea de pedido
 * y la OT del primero (FAC 84165: 35019 = 55, 35035 = 111, 35045 = nada).
 * La NC copia esas emisiones: leerlas tal cual devuelve todo a la primera línea.
 */
final class NotaCreditoLineasFacturadasFerliSupport
{
    /**
     * La NC total borra las tareas FACTURADA del origen después de devolver: para una NC ya
     * grabada, `$lineasFacturadasExtra` trae esas líneas desde la auditoría.
     *
     * @param  list<int>  $lineasFacturadasExtra
     * @return array<int, array{cantidad: float, deposito_id: int, talles: list<array{pedido_combinacion_talle_id: int|null, talle_id: int, cantidad: float, precio: mixed}>}>
     */
    public static function gruposDevolucion(int $ventaNcId, array $lineasFacturadasExtra = []): array
    {
        if ($ventaNcId <= 0) {
            return [];
        }

        $emisiones = Venta_Emision::query()
            ->where('venta_id', $ventaNcId)
            ->where('pedido_combinacion_id', '>', 0)
            ->orderBy('id')
            ->get(['pedido_combinacion_id', 'articulo_id', 'combinacion_id', 'talle_id', 'cantidad', 'precio', 'deposito_id']);
        if ($emisiones->isEmpty()) {
            return [];
        }

        $etiquetadas = $emisiones->pluck('pedido_combinacion_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $ventaOrigenId = (int) (Venta::query()->whereKey($ventaNcId)->value('venta_origen_id') ?? 0);
        $candidatas = self::lineasFacturadas($ventaOrigenId, array_merge($etiquetadas, $lineasFacturadasExtra));

        $lineas = Pedido_Combinacion::query()
            ->whereIn('id', $candidatas)
            ->orderBy('id')
            ->get(['id', 'articulo_id', 'combinacion_id']);

        $capacidad = [];
        $pctId = [];
        foreach (Pedido_Combinacion_Talle::query()
            ->whereIn('pedido_combinacion_id', $candidatas)
            ->get(['id', 'pedido_combinacion_id', 'talle_id', 'cantidad']) as $pct) {
            $pc = (int) $pct->pedido_combinacion_id;
            $talle = (int) $pct->talle_id;
            $capacidad[$pc][$talle] = ($capacidad[$pc][$talle] ?? 0.0) + abs((float) $pct->cantidad);
            $pctId[$pc][$talle] ??= (int) $pct->id;
        }

        $grupos = [];
        foreach ($emisiones as $emision) {
            $cant = abs((float) $emision->cantidad);
            if ($cant <= 0.0001) {
                continue;
            }
            $pcEtiqueta = (int) $emision->pedido_combinacion_id;
            $talleId = (int) ($emision->talle_id ?? 0);
            $deposito = (int) ($emision->deposito_id ?? 0);

            $restante = $cant;
            if ($talleId > 0) {
                foreach (self::ordenReparto($lineas, $pcEtiqueta, (int) $emision->articulo_id, (int) $emision->combinacion_id) as $pc) {
                    $libre = (float) ($capacidad[$pc][$talleId] ?? 0);
                    if ($libre <= 0.0001) {
                        continue;
                    }
                    $toma = min($libre, $restante);
                    $capacidad[$pc][$talleId] = $libre - $toma;
                    self::sumar($grupos, $pc, $talleId, $pctId[$pc][$talleId] ?? null, $toma, $emision->precio, $deposito);
                    $restante -= $toma;
                    if ($restante <= 0.0001) {
                        break;
                    }
                }
            }
            if ($restante > 0.0001) {
                // Sin línea facturada con ese talle libre: queda en la línea etiquetada.
                self::sumar($grupos, $pcEtiqueta, $talleId, $pctId[$pcEtiqueta][$talleId] ?? null, $restante, $emision->precio, $deposito);
            }
        }

        return $grupos;
    }

    /**
     * @param  list<int>  $etiquetadas
     * @return list<int>
     */
    private static function lineasFacturadas(int $ventaOrigenId, array $etiquetadas): array
    {
        $ids = $etiquetadas;
        if ($ventaOrigenId > 0) {
            $ids = array_merge(
                $ids,
                Ordentrabajo_Tarea::query()
                    ->where('venta_id', $ventaOrigenId)
                    ->where('tarea_id', (int) config('consprod.TAREA_FACTURADA'))
                    ->where('pedido_combinacion_id', '>', 0)
                    ->pluck('pedido_combinacion_id')
                    ->all(),
                Pedido_Combinacion::query()
                    ->where('picking_venta_id', $ventaOrigenId)
                    ->pluck('id')
                    ->all(),
                Venta_Emision::query()
                    ->where('venta_id', $ventaOrigenId)
                    ->where('pedido_combinacion_id', '>', 0)
                    ->pluck('pedido_combinacion_id')
                    ->all(),
            );
        }

        return array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
    }

    /**
     * Primero la línea etiquetada; después las de igual artículo y combinación.
     *
     * @param  iterable<int, Pedido_Combinacion>  $lineas
     * @return list<int>
     */
    private static function ordenReparto(iterable $lineas, int $pcEtiqueta, int $articuloId, int $combinacionId): array
    {
        $orden = [$pcEtiqueta];
        foreach ($lineas as $linea) {
            $id = (int) $linea->id;
            if ($id === $pcEtiqueta) {
                continue;
            }
            if ((int) $linea->articulo_id === $articuloId && (int) $linea->combinacion_id === $combinacionId) {
                $orden[] = $id;
            }
        }

        return $orden;
    }

    /**
     * @param  array<int, array{cantidad: float, deposito_id: int, talles: list<array<string, mixed>>}>  $grupos
     */
    private static function sumar(array &$grupos, int $pc, int $talleId, ?int $pctId, float $cantidad, mixed $precio, int $deposito): void
    {
        if (! isset($grupos[$pc])) {
            $grupos[$pc] = ['cantidad' => 0.0, 'deposito_id' => $deposito, 'talles' => []];
        }
        $grupos[$pc]['cantidad'] += $cantidad;
        if ($grupos[$pc]['deposito_id'] <= 0) {
            $grupos[$pc]['deposito_id'] = $deposito;
        }
        if ($talleId > 0) {
            $grupos[$pc]['talles'][] = [
                'pedido_combinacion_talle_id' => $pctId,
                'talle_id' => $talleId,
                'cantidad' => $cantidad,
                'precio' => $precio,
            ];
        }
    }

    /**
     * Pares acreditados por línea (para decidir si la NC cubre la línea entera).
     *
     * @return array<int, float>
     */
    public static function paresPorLinea(int $ventaNcId): array
    {
        $out = [];
        foreach (self::gruposDevolucion($ventaNcId) as $pc => $grupo) {
            $out[(int) $pc] = (float) $grupo['cantidad'];
        }

        return $out;
    }
}
