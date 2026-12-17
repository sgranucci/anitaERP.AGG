<?php

declare(strict_types=1);

namespace App\Support\Ventas\Ferli;

use App\Models\Ventas\MotivoDevolucion;
use App\Support\Configuracion\ParametroSistemaSupport;
use App\Support\Ventas\FacturacionLocal\MotivoDevolucionSupport;
use App\Support\Ventas\NotaCreditoPercepcionIibbSupport;
use InvalidArgumentException;

/**
 * NC mostrador con devolución de stock: motivo → depósito de reingreso y flags de emisión.
 * Se activa con Configuración general → Ventas → «NC: motivo de devolución…».
 *
 * No aplica a NCP/NCL de descuento de cobranza (FLAG_NCP): son crédito financiero,
 * sin mercadería ni motivo de devolución.
 */
final class NotaCreditoMotivoFabricaSupport
{
    public static function habilitado(): bool
    {
        return ParametroSistemaSupport::ncMotivoDevolucionFabricaHabilitado();
    }

    /**
     * ¿Esta NC debe exigir motivo de devolución?
     * Solo NC de stock de mostrador; no Local/POS/marketplace ni NCP de cobranza.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $opcionesEmision
     */
    public static function correspondeExigirMotivo(array $data, array $opcionesEmision, bool $esNotaCredito): bool
    {
        if (! self::habilitado() || ! $esNotaCredito) {
            return false;
        }

        // NCP/NCL de descuento en cobranza: sin stock ni motivo.
        if (! empty($data[NotaCreditoPercepcionIibbSupport::FLAG_NCP])
            || ! empty($opcionesEmision[NotaCreditoPercepcionIibbSupport::FLAG_NCP])) {
            return false;
        }

        // Facturación Local / marketplace ya manejan motivo por línea.
        if (! empty($opcionesEmision['origen_facturacion_local'])
            || ! empty($opcionesEmision['origen_tiendanube'])
            || ! empty($opcionesEmision['origen_mercadolibre'])) {
            return false;
        }

        return true;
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
        if (! self::correspondeExigirMotivo($data, $opcionesEmision, $esNotaCredito)) {
            return ['opciones' => $opcionesEmision, 'motivo' => null];
        }

        $motivoId = (int) ($data['motivo_devolucion_id'] ?? $opcionesEmision['motivo_devolucion_id'] ?? 0);
        if ($motivoId <= 0 && ! empty($opcionesEmision['origen_hueco_arca'])) {
            $default = MotivoDevolucionSupport::defaultParaRecuperacionArca(soloFabrica: true);
            $motivoId = $default !== null ? (int) $default->id : 0;
        }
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
