<?php

declare(strict_types=1);

namespace App\Support\Ventas\Ferli;

use App\Models\Ventas\Ordentrabajo_Tarea;
use App\Models\Ventas\Pedido_Combinacion;
use App\Models\Ventas\Venta;
use App\Models\Ventas\Venta_Emision;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Database\EloquentAuditDeleteSupport;
use App\Support\Ventas\PedidoEstadoCabeceraSupport;
use App\Support\Ventas\PedidoPickingFerliSupport;
use Illuminate\Support\Facades\Log;

/**
 * Ferli: NC sobre FAC de OT/picking → libera la línea del pedido para refacturar.
 * La NC total quita la tarea FACTURADA, restaura todo el stock que esa factura había sacado y desmarca el picking.
 * La NC parcial devuelve los pares acreditados (la curva completa o una parte), con el mismo lote/OT.
 * Si el artículo se descontó, la nota lo repone. Si la OT se fabricó para el cliente y nunca
 * pasó por stock, los pares acreditados entran igual: la mercadería vuelve.
 * Si la línea quedó acreditada por completo y estaba en un picking, vuelve a pendiente en el mismo.
 */
final class NotaCreditoReabrePedidoOtFerliSupport
{
    /**
     * @param  array<string, mixed>|null  $opcionesEmision
     * @return array{aplicado: bool, tareas_borradas: int, picking_reabiertos: int, movimientos_revertidos: int, motivo?: string}
     */
    public static function alGrabarNc(
        int $ventaOrigenId,
        float $totalNcAbsoluto,
        $tipotransaccion,
        ?array $opcionesEmision = null,
        int $ventaNcId = 0,
        ?string $fechaNc = null
    ): array {
        $vacio = ['aplicado' => false, 'tareas_borradas' => 0, 'picking_reabiertos' => 0, 'movimientos_revertidos' => 0];

        if (! EntornoEmpresaSupport::esFerli()) {
            return $vacio + ['motivo' => 'no_ferli'];
        }

        if (! is_object($tipotransaccion) || ! method_exists($tipotransaccion, 'esNotaCredito') || ! $tipotransaccion->esNotaCredito()) {
            return $vacio + ['motivo' => 'no_nc'];
        }

        // NCP de descuento: no devuelve mercadería ni reabre la OT de la factura.
        if (! empty($opcionesEmision['omitir_movimiento_stock'])) {
            return $vacio + ['motivo' => 'sin_mercaderia'];
        }

        $ventaOrigen = $ventaOrigenId > 0 ? Venta::query()->find($ventaOrigenId) : null;
        if (! $ventaOrigen || ! self::esNcTotal($ventaOrigen, $totalNcAbsoluto, $opcionesEmision)) {
            return self::reabrirLineasPickingDeNcParcial($ventaNcId, $vacio);
        }

        $tareaFacturadaId = (int) config('consprod.TAREA_FACTURADA');

        $depositoFijo = (int) ($opcionesEmision['deposito_reingreso_fijo'] ?? 0);
        $movimientosRevertidos = PedidoPickingFerliSupport::revertirConsumoStockPorVenta(
            $ventaOrigenId,
            $ventaNcId,
            $fechaNc,
            $depositoFijo
        );
        $movimientosRevertidos += PedidoPickingFerliSupport::ingresarMercaderiaDevuelta(
            $ventaNcId,
            $fechaNc,
            $depositoFijo
        );

        $tareasBorradas = EloquentAuditDeleteSupport::each(
            Ordentrabajo_Tarea::query()
                ->where('venta_id', $ventaOrigenId)
                ->where('tarea_id', $tareaFacturadaId)
        );

        $pickingReabiertos = PedidoPickingFerliSupport::reabrirFacturadoPorVenta($ventaOrigenId);

        if ($tareasBorradas > 0 || $pickingReabiertos > 0) {
            $pedidoId = (int) ($ventaOrigen->pedido_id ?? 0);
            if ($pedidoId > 0) {
                PedidoEstadoCabeceraSupport::refrescar($pedidoId);
            }
        }

        try {
            Log::info('ferli.nc.reabre_pedido_ot', [
                'venta_origen_id' => $ventaOrigenId,
                'venta_nc_id' => $ventaNcId,
                'tareas_borradas' => $tareasBorradas,
                'picking_reabiertos' => $pickingReabiertos,
                'movimientos_revertidos' => $movimientosRevertidos,
            ]);
        } catch (\Throwable) {
            // No tumbar la NC por fallo de log (permisos storage).
        }

        return [
            'aplicado' => $tareasBorradas > 0 || $pickingReabiertos > 0 || $movimientosRevertidos > 0,
            'tareas_borradas' => $tareasBorradas,
            'picking_reabiertos' => $pickingReabiertos,
            'movimientos_revertidos' => $movimientosRevertidos,
        ];
    }

    /**
     * ND de mostrador que cancela una NC: saca del stock lo que esa NC había reingresado.
     *
     * @return array{aplicado: bool, movimientos_revertidos: int, motivo?: string}
     */
    public static function alGrabarNdReversion(
        int $ventaNcId,
        int $ventaNdId,
        ?string $fechaNd = null
    ): array {
        $vacio = ['aplicado' => false, 'movimientos_revertidos' => 0];

        if (! EntornoEmpresaSupport::esFerli()) {
            return $vacio + ['motivo' => 'no_ferli'];
        }
        if ($ventaNcId <= 0 || $ventaNdId <= 0) {
            return $vacio + ['motivo' => 'ids'];
        }

        $revertidos = PedidoPickingFerliSupport::revertirEntradasDevolucionNcAlGrabarNd(
            $ventaNcId,
            $ventaNdId,
            $fechaNd
        );

        if ($revertidos > 0) {
            try {
                Log::info('ferli.nd.reverso_devolucion_nc', [
                    'venta_nc_id' => $ventaNcId,
                    'venta_nd_id' => $ventaNdId,
                    'movimientos_revertidos' => $revertidos,
                ]);
            } catch (\Throwable) {
                // No tumbar la ND por fallo de log.
            }
        }

        return [
            'aplicado' => $revertidos > 0,
            'movimientos_revertidos' => $revertidos,
        ];
    }

    /**
     * NC parcial: devuelve los pares acreditados, aunque sea una parte de la curva.
     * Si la línea quedó cubierta por completo y estaba en un picking, vuelve a pendiente.
     * No se desarma el picking ni se tocan las líneas que siguen facturadas.
     *
     * @param  array{aplicado: bool, tareas_borradas: int, picking_reabiertos: int, movimientos_revertidos: int}  $vacio
     * @return array{aplicado: bool, tareas_borradas: int, picking_reabiertos: int, movimientos_revertidos: int, motivo?: string}
     */
    private static function reabrirLineasPickingDeNcParcial(int $ventaNcId, array $vacio): array
    {
        $ids = self::idsLineasPickingAcreditadasPorCompleto($ventaNcId);
        $fechaNc = $ventaNcId > 0
            ? Venta::query()->whereKey($ventaNcId)->value('fecha')
            : null;
        $fecha = $fechaNc !== null ? (string) $fechaNc : null;
        $depositoFijo = 0;
        if ($ventaNcId > 0 && \Illuminate\Support\Facades\Schema::hasColumn('venta', 'motivo_devolucion_id')) {
            $motivoId = (int) (Venta::query()->whereKey($ventaNcId)->value('motivo_devolucion_id') ?? 0);
            if ($motivoId > 0) {
                $depMotivo = (int) (\App\Models\Ventas\MotivoDevolucion::query()->whereKey($motivoId)->value('deposito_id') ?? 0);
                if ($depMotivo > 0) {
                    $depositoFijo = $depMotivo;
                }
            }
        }
        $revertidos = PedidoPickingFerliSupport::devolverParesAcreditados($ventaNcId, $fecha, $depositoFijo);
        $revertidos += PedidoPickingFerliSupport::ingresarMercaderiaDevuelta($ventaNcId, $fecha, $depositoFijo);
        $reabiertos = PedidoPickingFerliSupport::reabrirFacturadoDeLineas($ids);
        $aplicado = $reabiertos > 0 || $revertidos > 0;

        return [
            'aplicado' => $aplicado,
            'tareas_borradas' => 0,
            'picking_reabiertos' => $reabiertos,
            'movimientos_revertidos' => $revertidos,
            'motivo' => $aplicado ? 'nc_parcial_linea' : 'nc_parcial',
        ] + $vacio;
    }

    /**
     * Líneas de pedido (picking u OT) cuya cantidad facturada quedó cubierta por esta NC.
     *
     * @return list<int>
     */
    public static function idsLineasPickingAcreditadasPorCompleto(int $ventaNcId): array
    {
        if ($ventaNcId <= 0) {
            return [];
        }

        $cantidadesNc = [];
        $emisionesNc = Venta_Emision::query()
            ->where('venta_id', $ventaNcId)
            ->where('pedido_combinacion_id', '>', 0)
            ->get(['pedido_combinacion_id', 'cantidad']);

        foreach ($emisionesNc as $emision) {
            $id = (int) $emision->pedido_combinacion_id;
            $cantidadesNc[$id] = ($cantidadesNc[$id] ?? 0) + abs((float) $emision->cantidad);
        }

        if ($cantidadesNc === []) {
            return [];
        }

        $lineas = Pedido_Combinacion::query()
            ->whereIn('id', array_keys($cantidadesNc))
            ->get(['id', 'picking_venta_id', 'cantidad']);

        $ids = [];
        foreach ($lineas as $linea) {
            $facturada = self::cantidadFacturadaLinea($linea);
            if (self::cantidadCubierta((float) ($cantidadesNc[(int) $linea->id] ?? 0), $facturada)) {
                $ids[] = (int) $linea->id;
            }
        }

        return $ids;
    }

    /**
     * @param  Pedido_Combinacion  $linea
     */
    private static function cantidadFacturadaLinea($linea): float
    {
        $ventaId = (int) ($linea->picking_venta_id ?? 0);
        if ($ventaId > 0) {
            $cantidad = (float) Venta_Emision::query()
                ->where('venta_id', $ventaId)
                ->where('pedido_combinacion_id', (int) $linea->id)
                ->sum('cantidad');
            if (abs($cantidad) > 0.0001) {
                return abs($cantidad);
            }
        }

        return abs((float) ($linea->cantidad ?? 0));
    }

    public static function cantidadCubierta(float $acreditada, float $facturada): bool
    {
        return $facturada > 0.0001 && ($acreditada + 0.0001) >= $facturada;
    }

    /**
     * @param  array<string, mixed>|null  $opcionesEmision
     */
    private static function esNcTotal(Venta $ventaOrigen, float $totalNcAbsoluto, ?array $opcionesEmision): bool
    {
        $anul = strtoupper(trim((string) (
            $opcionesEmision['fce_anulacion']
            ?? $opcionesEmision['fceAnulacion']
            ?? ''
        )));
        if ($anul === 'S') {
            return true;
        }

        $totalFac = abs((float) $ventaOrigen->total);
        if ($totalFac <= 0.0) {
            return $totalNcAbsoluto > 0.0;
        }

        return ($totalNcAbsoluto / $totalFac) >= 0.999;
    }
}
