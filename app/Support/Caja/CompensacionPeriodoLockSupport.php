<?php

declare(strict_types=1);

namespace App\Support\Caja;

use App\Support\Contable\PeriodoContableCierreSupport;

/**
 * Candado de período para compensación cliente↔proveedor.
 * Usa el alcance {@see PeriodoContableCierreSupport::ALCANCE_COMPENSACION}
 * (cierres manuales/programados y aperturas temporales).
 */
final class CompensacionPeriodoLockSupport
{
    public static function assertFechaOperable(int $empresaId, string $fechaYmd, ?int $usuarioId = null): void
    {
        PeriodoContableCierreSupport::assertOperacionPermitida(
            $empresaId,
            $fechaYmd,
            PeriodoContableCierreSupport::ALCANCE_COMPENSACION,
            $usuarioId,
        );
    }
}
