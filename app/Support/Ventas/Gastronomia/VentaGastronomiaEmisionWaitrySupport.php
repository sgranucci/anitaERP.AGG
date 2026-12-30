<?php

namespace App\Support\Ventas\Gastronomia;

use App\Models\Ventas\CuentaGastronomia;
use App\Models\Ventas\VentaGastronomiaEmision;
use App\Models\Ventas\WaitryComandaEnvio;
use Illuminate\Support\Collection;

/**
 * Resuelve el orderId Waitry asociado a una emisión gastronomía (emisión, cuenta o envío KDS).
 */
final class VentaGastronomiaEmisionWaitrySupport
{
    public static function resolverOrderId(?VentaGastronomiaEmision $emision): int
    {
        if ($emision === null) {
            return 0;
        }

        $desdeEmision = (int) ($emision->waitry_order_id ?? 0);
        if ($desdeEmision > 0) {
            return $desdeEmision;
        }

        $cuenta = $emision->relationLoaded('cuenta')
            ? $emision->cuenta
            : $emision->cuenta()->first();
        $desdeCuenta = (int) ($cuenta?->waitry_order_id ?? 0);
        if ($desdeCuenta > 0) {
            return $desdeCuenta;
        }

        $envio = $emision->relationLoaded('waitryComandaEnvio')
            ? $emision->waitryComandaEnvio
            : WaitryComandaEnvio::query()->where('venta_id', (int) $emision->venta_id)->first();

        return (int) ($envio?->waitry_order_id ?? 0);
    }

    /**
     * @return array{estado:?string,waitry_order_id:int,ultimo_error:?string}
     */
    public static function metaEnvioComanda(?VentaGastronomiaEmision $emision): array
    {
        if ($emision === null) {
            return ['estado' => null, 'waitry_order_id' => 0, 'ultimo_error' => null];
        }

        $envio = $emision->relationLoaded('waitryComandaEnvio')
            ? $emision->waitryComandaEnvio
            : WaitryComandaEnvio::query()->where('venta_id', (int) $emision->venta_id)->first();

        return [
            'estado' => $envio?->estado,
            'waitry_order_id' => (int) ($envio?->waitry_order_id ?? 0),
            'ultimo_error' => $envio?->ultimo_error ? mb_substr((string) $envio->ultimo_error, 0, 500) : null,
        ];
    }

    /**
     * Persiste waitry_order_id si no está asignado a otra venta (índice uq_vge_waitry_order_id).
     */
    public static function persistirOrderIdEnEmision(int $ventaId, int|string|null $orderId): bool
    {
        if ($ventaId <= 0 || ! is_numeric($orderId) || (int) $orderId <= 0) {
            return false;
        }

        $orderId = (int) $orderId;

        if (self::ventaIdConWaitryOrderId($orderId, $ventaId) !== null) {
            return false;
        }

        $actual = (int) (VentaGastronomiaEmision::query()
            ->where('venta_id', $ventaId)
            ->value('waitry_order_id') ?? 0);
        if ($actual === $orderId) {
            return true;
        }

        return VentaGastronomiaEmision::query()
            ->where('venta_id', $ventaId)
            ->update(['waitry_order_id' => $orderId]) > 0;
    }

    public static function ventaIdConWaitryOrderId(int $orderId, ?int $excluirVentaId = null): ?int
    {
        if ($orderId <= 0) {
            return null;
        }

        $q = VentaGastronomiaEmision::query()->where('waitry_order_id', $orderId);
        if ($excluirVentaId !== null && $excluirVentaId > 0) {
            $q->where('venta_id', '!=', $excluirVentaId);
        }

        $ventaId = (int) ($q->value('venta_id') ?? 0);

        return $ventaId > 0 ? $ventaId : null;
    }

    /**
     * order_id para grabar en una emisión nueva: null si ya lo tiene otra venta (uq_vge_waitry_order_id).
     * Pasa al refacturar en el cierre una comanda cuya factura anuló una nota de crédito.
     */
    public static function orderIdLibreParaVenta(int $orderId, int $ventaId): ?int
    {
        if ($orderId <= 0 || self::ventaIdConWaitryOrderId($orderId, $ventaId) !== null) {
            return null;
        }

        return $orderId;
    }

    /**
     * Una emisión por order_id. Si la comanda tiene factura y nota de crédito, vale la factura
     * (la más nueva): con la NC, el cierre no ve la anulación. Sin factura queda la NC.
     *
     * @param  iterable<VentaGastronomiaEmision>  $emisiones  ordenadas por venta_id descendente
     * @return array<int, VentaGastronomiaEmision>
     */
    public static function mapaPorOrderIdPriorizandoFactura(iterable $emisiones): array
    {
        $map = [];
        foreach ($emisiones as $emision) {
            $orderId = self::resolverOrderId($emision);
            if ($orderId <= 0) {
                continue;
            }
            if (! isset($map[$orderId])
                || (self::esNotaCredito($map[$orderId]) && ! self::esNotaCredito($emision))) {
                $map[$orderId] = $emision;
            }
        }

        return $map;
    }

    private static function esNotaCredito(VentaGastronomiaEmision $emision): bool
    {
        return (int) ($emision->venta_factura_origen_id ?? 0) > 0;
    }

    /**
     * Emisiones de la empresa para esos order_id. Tres lecturas por índice, sin OR
     * (el OR con subconsultas escaneaba cientos de miles de filas).
     *
     * @param  list<int>  $waitryIds
     * @param  list<string>  $with
     * @return Collection<int, VentaGastronomiaEmision>
     */
    public static function emisionesPorWaitryOrderIds(int $empresaId, array $waitryIds, array $with = []): Collection
    {
        $waitryIds = array_values(array_unique(array_filter(
            array_map(static fn ($id) => (int) $id, $waitryIds),
            static fn (int $id) => $id > 0,
        )));
        if ($empresaId <= 0 || $waitryIds === []) {
            return collect();
        }

        $ventaIds = [];
        foreach (VentaGastronomiaEmision::query()->whereIn('waitry_order_id', $waitryIds)->pluck('venta_id') as $ventaId) {
            $ventaIds[(int) $ventaId] = true;
        }

        $cuentaIds = CuentaGastronomia::query()->whereIn('waitry_order_id', $waitryIds)->pluck('id')->all();
        if ($cuentaIds !== []) {
            foreach (VentaGastronomiaEmision::query()->whereIn('cuenta_gastronomia_id', $cuentaIds)->pluck('venta_id') as $ventaId) {
                $ventaIds[(int) $ventaId] = true;
            }
        }

        foreach (WaitryComandaEnvio::query()->whereIn('waitry_order_id', $waitryIds)->pluck('venta_id') as $ventaId) {
            $ventaIds[(int) $ventaId] = true;
        }

        $ventaIds = array_keys($ventaIds);
        if ($ventaIds === []) {
            return collect();
        }

        $q = VentaGastronomiaEmision::query()
            ->select('venta_gastronomia_emision.*')
            ->join('venta as v_emp', 'v_emp.id', '=', 'venta_gastronomia_emision.venta_id')
            ->join('puntoventa as pv_emp', 'pv_emp.id', '=', 'v_emp.puntoventa_id')
            ->where('pv_emp.empresa_id', $empresaId)
            ->whereNull('pv_emp.deleted_at')
            ->whereIn('venta_gastronomia_emision.venta_id', $ventaIds)
            ->orderByDesc('venta_gastronomia_emision.venta_id');

        if ($with !== []) {
            $q->with($with);
        }

        return $q->get();
    }
}
