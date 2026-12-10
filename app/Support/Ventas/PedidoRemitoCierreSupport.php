<?php

namespace App\Support\Ventas;

use App\Models\Ventas\Pedido;
use App\Models\Ventas\Pedido_Articulo;

/**
 * Cierra el pedido al emitir remito desde pedido (Bierzo admin).
 * Etiqueta «Generó remito»: operativo como Facturado en la pantalla del pedido;
 * la factura posterior sale desde el remito y pasa a Facturado.
 */
final class PedidoRemitoCierreSupport
{
    /**
     * @param  list<int|string>  $pedidoArticuloIds  ítems incluidos en el remito
     */
    public static function marcarTrasRemitoDesdePedido(int $pedidoId, array $pedidoArticuloIds): void
    {
        if ($pedidoId <= 0) {
            return;
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $pedidoArticuloIds))));

        $items = Pedido_Articulo::query()
            ->where('pedido_id', $pedidoId)
            ->when($ids !== [], static fn ($q) => $q->whereIn('id', $ids))
            ->get();

        foreach ($items as $item) {
            if (! PedidoEstadoErpSupport::esItemPendienteFacturable($item->estado ?? null)) {
                continue;
            }
            if ((float) ($item->pesada ?? 0) <= 0) {
                continue;
            }
            $item->update(['estado' => PedidoEstadoErpSupport::ENTREGADO]);
        }

        PedidoItemCierreFaltaStockSupport::cerrarItemsSinPesadaDelPedido($pedidoId);

        $cabecera = PedidoEstadoErpSupport::cabeceraGeneroRemito();
        Pedido::query()->whereKey($pedidoId)->update([
            'estado' => $cabecera['estado'],
            'estadopedido' => $cabecera['estadopedido'],
        ]);
    }
}
