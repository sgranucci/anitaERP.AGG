<?php

declare(strict_types=1);

namespace App\Support\Ventas;

use App\Models\Ventas\Cliente;
use App\Models\Ventas\Venta;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Busca la factura que reemplazó a una recuperada de ARCA. Sin ese reemplazo no se
 * anula: la recuperada puede ser el único comprobante válido de la venta.
 */
final class FacturacionHuecoArcaRefacturacionSupport
{
    private const TOLERANCIA_TOTAL = 0.05;

    /** Días posteriores a la factura recuperada en los que se busca el reemplazo. */
    private const DIAS_POSTERIORES = 3;

    /** Parecidas (solo orientan al operador): otro cliente hasta este importe de diferencia. */
    private const PARECIDA_DIFERENCIA = 1.0;

    /** Parecidas (solo orientan al operador): mismo cliente hasta esta proporción de diferencia. */
    private const PARECIDA_PROPORCION = 0.01;

    private const MAX_PARECIDAS = 5;

    /**
     * Factura vigente del mismo cliente y moneda, por el mismo total.
     * El cliente genérico no alcanza para afirmar que es la misma venta.
     */
    public static function buscar(
        int $clienteId,
        int $monedaId,
        int $puntoventaId,
        int $codigoAfip,
        int $numero,
        string $fecha,
        float $total,
    ): ?Venta {
        if ($clienteId <= 0 || self::esClienteGenerico($clienteId)) {
            return null;
        }
        $total = round(abs($total), 2);

        return self::facturasVigentes($puntoventaId, $codigoAfip, $numero, $fecha)
            ->where('venta.cliente_id', $clienteId)
            ->where('venta.moneda_id', $monedaId)
            ->whereBetween('venta.total', [$total - self::TOLERANCIA_TOTAL, $total + self::TOLERANCIA_TOTAL])
            ->orderBy('venta.id')
            ->get()
            ->first(fn (Venta $venta): bool => self::esFactura($venta));
    }

    /**
     * Facturas que podrían ser la misma venta con otro cliente o con cantidades corregidas.
     *
     * @return list<string>
     */
    public static function parecidas(
        int $clienteId,
        int $monedaId,
        int $puntoventaId,
        int $codigoAfip,
        int $numero,
        string $fecha,
        float $total,
    ): array {
        $total = round(abs($total), 2);
        $margenCliente = max(self::PARECIDA_DIFERENCIA, round($total * self::PARECIDA_PROPORCION, 2));

        return self::facturasVigentes($puntoventaId, $codigoAfip, $numero, $fecha)
            ->where('venta.moneda_id', $monedaId)
            ->where(function ($q) use ($clienteId, $total, $margenCliente): void {
                $q->whereBetween('venta.total', [$total - self::PARECIDA_DIFERENCIA, $total + self::PARECIDA_DIFERENCIA])
                    ->orWhere(function ($q2) use ($clienteId, $total, $margenCliente): void {
                        $q2->where('venta.cliente_id', $clienteId)
                            ->whereBetween('venta.total', [$total - $margenCliente, $total + $margenCliente]);
                    });
            })
            ->orderBy('venta.id')
            ->get()
            ->filter(fn (Venta $venta): bool => self::esFactura($venta))
            ->sortBy(fn (Venta $venta): float => abs((float) $venta->total - $total))
            ->take(self::MAX_PARECIDAS)
            ->map(fn (Venta $venta): string => sprintf(
                '%s a %s por $ %s',
                $venta->codigo,
                trim((string) $venta->nombre),
                number_format((float) $venta->total, 2, ',', '.'),
            ))
            ->values()
            ->all();
    }

    /**
     * Facturas con CAE o CAEA desde la fecha de la recuperada, sin contar otras recuperadas
     * ni las que ya se anularon por el total. En la misma serie, solo números posteriores.
     *
     * @return Builder<Venta>
     */
    private static function facturasVigentes(int $puntoventaId, int $codigoAfip, int $numero, string $fecha): Builder
    {
        $desde = Carbon::parse($fecha)->toDateString();
        $hasta = Carbon::parse($fecha)->addDays(self::DIAS_POSTERIORES)->toDateString();

        return Venta::query()
            ->select('venta.*')
            ->whereBetween('venta.fecha', [$desde, $hasta])
            ->where('venta.total', '>', 0)
            ->whereNotNull('venta.cae')
            ->where('venta.cae', '<>', '')
            ->where(function ($q) use ($puntoventaId, $codigoAfip, $numero): void {
                $q->where('venta.puntoventa_id', '<>', $puntoventaId)
                    ->orWhere('venta.codigo_afip', '<>', $codigoAfip)
                    ->orWhere('venta.numerocomprobante', '>', $numero);
            })
            ->whereNotExists(function ($q): void {
                $q->select(DB::raw(1))
                    ->from('facturacion_hueco_arca as hueco')
                    ->whereColumn('hueco.venta_id', 'venta.id');
            })
            ->whereNotExists(function ($q): void {
                $q->select(DB::raw(1))
                    ->from('venta as nc')
                    ->whereColumn('nc.venta_origen_id', 'venta.id')
                    ->where('nc.total', '<', 0)
                    ->whereRaw('ABS(nc.total) >= venta.total - '.self::TOLERANCIA_TOTAL);
            });
    }

    private static function esFactura(Venta $venta): bool
    {
        $codigo = TipotransaccionCodigoAfipSupport::codigoAfipDesdeVentaGrabada(
            (int) $venta->codigo_afip,
            (string) $venta->codigo,
        );

        return in_array($codigo >= 200 && $codigo < 250 ? $codigo - 200 : $codigo, [1, 6, 11, 51], true);
    }

    private static function esClienteGenerico(int $clienteId): bool
    {
        $codigo = Cliente::query()->whereKey($clienteId)->value('codigo');

        return $codigo === null || trim((string) $codigo) === '' || ltrim(trim((string) $codigo), '0') === '';
    }
}
