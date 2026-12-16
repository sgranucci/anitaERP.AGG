<?php

declare(strict_types=1);

namespace App\Support\Ventas\FacturacionLocal;

use App\Models\Ventas\RemitoInterno;
use App\Models\Ventas\TurnoOperativoLocal;
use Illuminate\Support\Carbon;

/**
 * Visibilidad y reglas para cambiar medio de pago en REX confirmados.
 */
final class RemitoInternoMedioPagoUiSupport
{
    public static function puedeCambiarMedioPago(RemitoInterno $remito): bool
    {
        if (! can('cambiar-medio-pago-facturacion-local', false)) {
            return false;
        }

        if (RemitoInternoTiposSupport::normalizar((string) $remito->tipo) !== RemitoInternoTiposSupport::REX) {
            return false;
        }

        if ($remito->estado !== RemitoInternoEstadosSupport::CONFIRMADO) {
            return false;
        }

        if ((int) ($remito->caja_movimiento_id ?: 0) <= 0) {
            return false;
        }

        return self::evaluarTurnoRemito($remito)['permite'];
    }

    /**
     * Bloquea el cambio si el REX ya entró en un turno cerrado del local
     * (misma ventana que RemitoInternoCierreSupport::resumenTurno).
     *
     * @return array{permite: bool, motivo: ?string}
     */
    public static function evaluarTurnoRemito(RemitoInterno $remito): array
    {
        $remito->loadMissing(['movimientoStock', 'cajaMovimiento']);

        $movCaja = $remito->cajaMovimiento;
        if ($movCaja && (int) ($movCaja->caja_movimiento_revertido_por_id ?? 0) > 0) {
            return [
                'permite' => false,
                'motivo' => 'El cobro del REX ya fue anulado/revertido. No se puede cambiar el medio de pago.',
            ];
        }

        $instante = $remito->movimientoStock?->created_at;
        if (! $instante instanceof \DateTimeInterface) {
            // Sin stock timestamp: no hay vínculo a cierre; se permite (caso raro).
            return ['permite' => true, 'motivo' => null];
        }

        $localId = (int) $remito->local_venta_id;
        if ($localId <= 0) {
            return ['permite' => true, 'motivo' => null];
        }

        $turnoCerrado = TurnoOperativoLocal::query()
            ->with('turnoLocal:id,nombre')
            ->where('local_venta_id', $localId)
            ->whereNotNull('apertura_en')
            ->whereNotNull('cierre_en')
            ->where('apertura_en', '<=', $instante)
            ->where('cierre_en', '>=', $instante)
            ->orderByDesc('cierre_en')
            ->first();

        if ($turnoCerrado === null) {
            return ['permite' => true, 'motivo' => null];
        }

        $etiquetaTurno = trim((string) ($turnoCerrado->turnoLocal?->nombre ?? ''));
        $sufijoTurno = $etiquetaTurno !== '' ? ' ('.$etiquetaTurno.')' : '';
        $cierreTxt = $turnoCerrado->cierre_en instanceof Carbon
            ? $turnoCerrado->cierre_en->format('d/m/Y H:i')
            : '';

        return [
            'permite' => false,
            'motivo' => 'El turno operativo #'.$turnoCerrado->id.$sufijoTurno
                .($cierreTxt !== '' ? ' cerrado el '.$cierreTxt : ' ya cerrado')
                .'. No puede alterar el medio de pago de un REX incluido en un cierre de turno.',
        ];
    }
}
