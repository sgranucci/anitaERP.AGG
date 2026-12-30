<?php

namespace App\Support\Ventas;

use App\Models\Ventas\Cliente;
use App\Models\Ventas\Transporte;
use App\Models\Ventas\Venta;
use App\Support\Configuracion\EntornoEmpresaSupport;
use InvalidArgumentException;

/**
 * El Bierzo: ningún comprobante de mostrador (FAC / NC / ND) sale sin reparto.
 *
 * Solo lo usan los endpoints de la pantalla. Los procesos automáticos (cheque rechazado,
 * descuento de cobranza, POS) no pasan por acá: ahí nadie puede elegir el reparto.
 */
final class RepartoObligatorioMostradorSupport
{
    public const MENSAJE = 'Debe indicar el reparto antes de generar el comprobante.';

    public static function aplica(): bool
    {
        return EntornoEmpresaSupport::esElBierzo();
    }

    /**
     * Devuelve el payload con `transporte_id` resuelto: el del formulario, el de la factura
     * de origen (NC / ND) o el del cliente. Si no hay ninguno, corta antes de pedir el CAE.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException
     */
    public static function completarOExigir(array $data): array
    {
        if (! self::aplica()) {
            return $data;
        }

        $transporteId = (int) ($data['transporte_id'] ?? 0);

        $ventaOrigenId = (int) ($data['venta_id'] ?? 0);
        if ($transporteId <= 0 && $ventaOrigenId > 0) {
            $transporteId = (int) Venta::query()->whereKey($ventaOrigenId)->value('transporte_id');
        }

        $clienteId = (int) ($data['cliente_id'] ?? 0);
        if ($transporteId <= 0 && $clienteId > 0) {
            $transporteId = (int) Cliente::query()->whereKey($clienteId)->value('transporte_id');
        }

        if ($transporteId <= 0 || ! Transporte::query()->whereKey($transporteId)->exists()) {
            throw new InvalidArgumentException(self::MENSAJE);
        }

        $data['transporte_id'] = $transporteId;

        return $data;
    }
}
