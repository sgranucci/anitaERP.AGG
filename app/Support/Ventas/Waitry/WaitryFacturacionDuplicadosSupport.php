<?php

namespace App\Support\Ventas\Waitry;

use App\Models\Ventas\CuentaGastronomia;
use App\Models\Ventas\VentaGastronomiaEmision;
use App\Support\Ventas\Gastronomia\CierreJornadaFacturadoAnitaSupport;

/**
 * Evita facturar dos veces la misma orden Waitry (tótem ya cobrado o reimportación).
 */
final class WaitryFacturacionDuplicadosSupport
{
    public static function waitryOrderIdYaFacturado(int $waitryOrderId, ?int $excluirCuentaId = null): bool
    {
        if ($waitryOrderId <= 0) {
            return false;
        }

        if (VentaGastronomiaEmision::query()->where('waitry_order_id', $waitryOrderId)->exists()) {
            return true;
        }

        // Factura CF del proceso: waitry_order_id queda null; los IDs viven en waitry_comandas_json.
        if (VentaGastronomiaEmision::query()
            ->whereNotNull('waitry_comandas_json')
            ->whereJsonContains('waitry_comandas_json', ['waitry_order_id' => $waitryOrderId])
            ->exists()) {
            return true;
        }

        $q = CuentaGastronomia::query()
            ->where('waitry_order_id', $waitryOrderId)
            ->where('estado', CuentaGastronomia::ESTADO_FACTURADA)
            ->whereNotNull('venta_id');

        if ($excluirCuentaId !== null && $excluirCuentaId > 0) {
            $q->where('id', '!=', $excluirCuentaId);
        }

        return $q->exists();
    }

    /**
     * Cierre de jornada: la comanda tiene una factura que ninguna nota de crédito anuló.
     * La anulada vuelve a «sin facturar» y el proceso la tiene que poder emitir.
     * El POS sigue con {@see waitryOrderIdYaFacturado()}.
     */
    public static function waitryOrderIdConFacturaVigente(int $waitryOrderId): bool
    {
        if ($waitryOrderId <= 0) {
            return false;
        }

        $cuentas = CuentaGastronomia::query()
            ->where('waitry_order_id', $waitryOrderId)
            ->get(['id', 'estado', 'venta_id']);

        $emisiones = VentaGastronomiaEmision::query()
            ->where('waitry_order_id', $waitryOrderId)
            ->with('venta:id,total')
            ->get()
            ->concat(VentaGastronomiaEmision::query()
                ->whereNotNull('waitry_comandas_json')
                ->whereJsonContains('waitry_comandas_json', ['waitry_order_id' => $waitryOrderId])
                ->with('venta:id,total')
                ->get());
        if ($cuentas->isNotEmpty()) {
            $emisiones = $emisiones->concat(VentaGastronomiaEmision::query()
                ->whereIn('cuenta_gastronomia_id', $cuentas->pluck('id')->all())
                ->with('venta:id,total')
                ->get());
        }

        $facturas = $emisiones
            ->filter(static fn (VentaGastronomiaEmision $e) => (int) ($e->venta_factura_origen_id ?? 0) <= 0)
            ->unique('venta_id');

        foreach ($facturas as $emision) {
            if (! CierreJornadaFacturadoAnitaSupport::emisionAnuladaPorNotaCredito($emision)) {
                return true;
            }
        }

        // Cuenta facturada cuya venta no tiene emisión: no se puede saber si está anulada.
        $ventasConEmision = $emisiones->pluck('venta_id')->map(static fn ($id) => (int) $id)->all();

        return $cuentas->contains(
            static fn (CuentaGastronomia $c) => $c->estado === CuentaGastronomia::ESTADO_FACTURADA
                && (int) ($c->venta_id ?? 0) > 0
                && ! in_array((int) $c->venta_id, $ventasConEmision, true),
        );
    }

    public static function mensajeOrdenYaFacturada(int $waitryOrderId): string
    {
        return 'La orden Waitry #'.$waitryOrderId.' ya fue facturada en el sistema.';
    }
}
