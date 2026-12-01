<?php

namespace App\Support\Ventas;

use App\Models\Ventas\Venta;
use App\Support\Configuracion\EntornoEmpresaSupport;

/**
 * El Bierzo: en el programa de impresión, el Pedido sale solo si la factura realmente se dividió
 * (hay FAC Villafranca del pedido). El coeficiente del cliente no alcanza: la división la decide el transporte.
 * Una impresión explícita del pedido (solo formulario PEDIDO) no se filtra.
 */
final class ComprobanteImpresionPedidoDivideSupport
{
    public static function debeIncluirPedido(
        ?object $programa,
        ?object $cliente,
        ?string $soloFormulario = null,
        ?int $pedidoId = null
    ): bool {
        if ($soloFormulario === ComprobanteImpresionFormulario::PEDIDO) {
            return true;
        }
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return true;
        }
        if ($programa === null || empty($programa->pedido_solo_si_cliente_divide)) {
            return true;
        }

        return self::pedidoSeDividio($pedidoId);
    }

    /**
     * @param  array<string, array<string, mixed>>  $docs
     * @return array<string, array<string, mixed>>
     */
    public static function filtrarDocumentos(
        array $docs,
        ?object $programa,
        ?object $cliente,
        ?string $soloFormulario = null
    ): array {
        if (! isset($docs[ComprobanteImpresionFormulario::PEDIDO])) {
            return $docs;
        }
        $pedidoId = (int) ($docs[ComprobanteImpresionFormulario::PEDIDO]['id'] ?? 0) ?: null;
        if (self::debeIncluirPedido($programa, $cliente, $soloFormulario, $pedidoId)) {
            return $docs;
        }
        unset($docs[ComprobanteImpresionFormulario::PEDIDO]);

        return $docs;
    }

    /**
     * Se dividió si el pedido tiene una factura Villafranca (la que no se muestra al operador).
     */
    private static function pedidoSeDividio(?int $pedidoId): bool
    {
        if ($pedidoId === null || $pedidoId <= 0) {
            return false;
        }

        return Venta::query()
            ->where('pedido_id', $pedidoId)
            ->pluck('id')
            ->contains(static fn ($ventaId) => ! PedidoFacturaAnitaArchivosSupport::esVentaIdVisible((int) $ventaId));
    }
}
