<?php

declare(strict_types=1);

namespace App\Support\Ventas\Ferli;

use App\Models\Ventas\MotivoDevolucion;
use App\Support\Configuracion\ParametroSistemaSupport;
use App\Support\Ventas\FacturacionLocal\MotivoDevolucionSupport;
use InvalidArgumentException;

/**
 * Ferli mostrador fábrica: motivo de devolución → depósito de reingreso y flags de emisión.
 * Se activa con Configuración general → Ventas → «NC fábrica: motivo de devolución…».
 */
final class NotaCreditoMotivoFabricaSupport
{
    public static function habilitado(): bool
    {
        return ParametroSistemaSupport::ncMotivoDevolucionFabricaHabilitado();
    }

    /**
     * Aplica motivo a opciones_emision del payload de NC mostrador (no Local/POS).
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $opcionesEmision
     * @return array{error?: string, opciones: array<string, mixed>, motivo: ?MotivoDevolucion}
     */
    public static function aplicarAOpciones(array $data, array $opcionesEmision, bool $esNotaCredito): array
    {
        if (! self::habilitado() || ! $esNotaCredito) {
            return ['opciones' => $opcionesEmision, 'motivo' => null];
        }

        // Facturación Local / marketplace ya manejan motivo por línea.
        if (! empty($opcionesEmision['origen_facturacion_local'])
            || ! empty($opcionesEmision['origen_tiendanube'])
            || ! empty($opcionesEmision['origen_mercadolibre'])) {
            return ['opciones' => $opcionesEmision, 'motivo' => null];
        }

        $motivoId = (int) ($data['motivo_devolucion_id'] ?? $opcionesEmision['motivo_devolucion_id'] ?? 0);
        try {
            $motivo = MotivoDevolucionSupport::exigirFabrica($motivoId);
        } catch (InvalidArgumentException $e) {
            return ['error' => $e->getMessage(), 'opciones' => $opcionesEmision, 'motivo' => null];
        }

        $opcionesEmision['motivo_devolucion_id'] = (int) $motivo->id;

        if (! $motivo->vuelve_stock) {
            $opcionesEmision['omitir_movimiento_stock'] = true;
        }

        $depositoForm = (int) ($opcionesEmision['deposito_id'] ?? $data['deposito_id'] ?? 0);
        $depositoReingreso = MotivoDevolucionSupport::depositoReingreso($motivo, $depositoForm);
        if ($depositoReingreso > 0) {
            $opcionesEmision['deposito_id'] = $depositoReingreso;
        }

        if (MotivoDevolucionSupport::fijaDeposito($motivo)) {
            $opcionesEmision['deposito_reingreso_fijo'] = (int) $motivo->deposito_id;
        }

        return ['opciones' => $opcionesEmision, 'motivo' => $motivo];
    }
}
