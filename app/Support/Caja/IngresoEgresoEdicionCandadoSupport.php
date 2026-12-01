<?php

namespace App\Support\Caja;

use App\Models\Caja\Caja_Movimiento;
use App\Models\Compras\Pagoproveedor;
use InvalidArgumentException;

/**
 * Impide editar IEs cerrados por reversión (el original revertido y su compensatorio)
 * y los generados por Pago a proveedores (OPP/OPA/AOP con cuenta corriente).
 */
final class IngresoEgresoEdicionCandadoSupport
{
    public static function esCompensatorio(Caja_Movimiento $movimiento): bool
    {
        return (int) ($movimiento->caja_movimiento_origen_id ?? 0) > 0;
    }

    public static function estaRevertido(Caja_Movimiento $movimiento): bool
    {
        return (int) ($movimiento->caja_movimiento_revertido_por_id ?? 0) > 0;
    }

    /**
     * Caja generada por una orden de pago de Pago a proveedores (OPP/OPA/AOP con cuenta corriente).
     * Ese módulo es dueño del asiento (asiento.pagoproveedor_id), las retenciones, las aplicaciones
     * y la cuenta corriente: editar el monto acá crearía un asiento duplicado sin tocar nada de eso.
     */
    public static function esGeneradoPorPagoProveedor(Caja_Movimiento $movimiento): bool
    {
        $pagoId = (int) ($movimiento->pagoproveedor_id ?? 0);
        if ($pagoId <= 0) {
            return false;
        }

        $pago = Pagoproveedor::query()->find($pagoId);
        if ($pago === null) {
            return false;
        }

        return ! IngresoEgresoSolicitudpagoOpaCuentacorrienteSupport::esPagoNacidoEnIngresoEgreso($pago);
    }

    public static function esEditable(Caja_Movimiento $movimiento): bool
    {
        return ! self::esCompensatorio($movimiento)
            && ! self::estaRevertido($movimiento)
            && ! self::esGeneradoPorPagoProveedor($movimiento);
    }

    /**
     * @throws InvalidArgumentException
     */
    public static function assertEditable(Caja_Movimiento $movimiento): void
    {
        if (self::esCompensatorio($movimiento)) {
            throw new InvalidArgumentException(
                'No se puede editar un movimiento de anulación (compensatorio).'
            );
        }

        if (self::estaRevertido($movimiento)) {
            throw new InvalidArgumentException(
                'No se puede editar un movimiento ya revertido.'
            );
        }

        if (self::esGeneradoPorPagoProveedor($movimiento)) {
            throw new InvalidArgumentException(
                'Este movimiento fue generado por una orden de pago de Pago a proveedores y no se modifica desde Ingresos/Egresos. '
                .'Si quedó mal, anulala desde ahí y volvé a cargarla.'
            );
        }
    }
}
