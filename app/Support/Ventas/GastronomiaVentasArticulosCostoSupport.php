<?php

namespace App\Support\Ventas;

/**
 * Costo de venta interna y externa del informe de ventas de artículos.
 *
 * Descuentos porcentuales parciales (ej. comedor 20%):
 * - La parte interna (20%) queda en venta interna al costo.
 * - La parte externa (80%) pasa a venta externa al costo.
 *
 * Las cantidades no se prorratean: la línea sigue entera en invitación o staff.
 * Solo el costo se reasigna. Por eso `cantExternaParcial` se resta de la interna y se suma a la externa.
 */
final class GastronomiaVentasArticulosCostoSupport
{
    /** Hasta el 30/11/2026 la línea entera queda al costo interno, como en los reportes ya presentados. */
    public const VIGENCIA_REPARTO_PARCIAL_DESDE = '2026-12-01';

    public static function ventaInternaCosto(
        float $cantInvitacion,
        float $cantStaff,
        float $cantExternaParcial,
        float $costoUnitario,
    ): float {
        $cantInterna = round($cantInvitacion + $cantStaff - $cantExternaParcial, 4);

        return round($cantInterna * $costoUnitario, 2);
    }

    public static function ventaExternaCosto(
        float $cantExterna,
        float $cantExternaParcial,
        float $costoUnitario,
    ): float {
        $cantExterna = round($cantExterna + $cantExternaParcial, 4);

        return round($cantExterna * $costoUnitario, 2);
    }
}
