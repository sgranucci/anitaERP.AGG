<?php

namespace App\Services\Ventas;

use App\Models\Ventas\Pedido;
use App\Models\Ventas\Transporte;
use App\Support\Ventas\PedidoEstadoErpSupport;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Edición en el ERP de un pedido nacido en Anita (El Bierzo).
 *
 * El pedido pertenece al sistema viejo: líneas, pesada y el resto de la cabecera se cambian allá
 * y se traen con «Traer pedidos de Anita». Acá solo se aceptan reparto, fecha de entrega y
 * cajas reales; cualquier otro dato del formulario se ignora.
 *
 * Reparto y fecha: si Anita falla, el ERP no graba (los dos sistemas no pueden quedar distintos
 * en lo que define el reparto). Cajas reales: se graban en el ERP aunque Anita falle, para no
 * frenar la facturación; vuelve un aviso.
 */
class PedidoOrigenAnitaEdicionService
{
    public function __construct(private PedidoBierzoAnitaBridgeService $bridge)
    {
    }

    /**
     * @return array{id: int, codigo: string, aviso?: string}|array{error: string}
     */
    public function guardar(Pedido $pedido, array $data): array
    {
        if (PedidoEstadoErpSupport::esTransferido($pedido->estado, $pedido->estadopedido)
            || PedidoEstadoErpSupport::esCerradoComoFacturado($pedido->estado, $pedido->estadopedido)
            || in_array((string) $pedido->estado, [PedidoEstadoErpSupport::FACTURADO, PedidoEstadoErpSupport::ANULADO], true)
            || (string) $pedido->estadopedido === 'Facturado') {
            return ['error' => 'El pedido '.$pedido->codigo.' ya está facturado, con remito, anulado o transferido: no se puede modificar.'];
        }

        $cambios = [];
        $anitaBloqueante = [];

        $transporteId = (int) ($data['transporte_id'] ?? 0);
        if ($transporteId <= 0) {
            return ['error' => 'Debe indicar el Reparto del pedido.'];
        }
        if ($transporteId !== (int) $pedido->transporte_id) {
            $transporte = Transporte::query()->find($transporteId);
            if ($transporte === null) {
                return ['error' => 'Reparto inexistente.'];
            }
            $cambios['transporte_id'] = $transporteId;
            $anitaBloqueante['expreso'] = (int) $transporte->codigo;
        }

        $fechaTexto = trim((string) ($data['fechaentrega'] ?? ''));
        if ($fechaTexto === '') {
            return ['error' => 'Debe indicar la fecha de entrega.'];
        }
        try {
            $fechaEntrega = Carbon::parse($fechaTexto)->startOfDay();
        } catch (\Throwable) {
            return ['error' => 'Fecha de entrega inválida.'];
        }
        if ($fechaEntrega->format('Y-m-d') !== ($pedido->fechaentrega?->format('Y-m-d') ?? '')) {
            $cambios['fechaentrega'] = $fechaEntrega->format('Y-m-d');
            $anitaBloqueante['fecha_entrega'] = (int) $fechaEntrega->format('Ymd');
        }

        $cajasNuevas = null;
        $cajasTexto = $data['caja_reales'] ?? null;
        if ($cajasTexto !== null && $cajasTexto !== '') {
            $cajas = max(0, (int) $cajasTexto);
            if ($cajas !== (int) ($pedido->caja_reales ?? 0)) {
                $cambios['caja_reales'] = $cajas;
                $cajasNuevas = $cajas;
            }
        }

        if ($cambios === []) {
            return ['id' => (int) $pedido->id, 'codigo' => (string) $pedido->codigo];
        }

        DB::beginTransaction();
        try {
            $pedido->fill($cambios);
            $pedido->save();

            if ($anitaBloqueante !== []) {
                $this->bridge->actualizarCamposPedidoAnita((string) $pedido->codigo, $anitaBloqueante);
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::warning('pedido.anita.origen_anita_edicion_fallo', [
                'pedido_id' => (int) $pedido->id,
                'codigo' => (string) $pedido->codigo,
                'cambios' => $cambios,
                'error' => $e->getMessage(),
            ]);

            return ['error' => 'No se pudo actualizar el pedido en Anita (reparto / fecha de entrega). '
                .'No se grabó ningún cambio. Detalle: '.$e->getMessage()];
        }

        $resultado = ['id' => (int) $pedido->id, 'codigo' => (string) $pedido->codigo];

        if ($cajasNuevas !== null) {
            try {
                $this->bridge->actualizarCamposPedidoAnita((string) $pedido->codigo, ['caja_reales' => $cajasNuevas]);
            } catch (\Throwable $e) {
                Log::warning('pedido.anita.cajas_reales_fallo', [
                    'pedido_id' => (int) $pedido->id,
                    'codigo' => (string) $pedido->codigo,
                    'caja_reales' => $cajasNuevas,
                    'error' => $e->getMessage(),
                ]);
                $resultado['aviso'] = 'Las cajas reales quedaron grabadas en el ERP pero no se pudieron pasar a Anita. '
                    .'Cargarlas también en el sistema viejo.';
            }
        }

        return $resultado;
    }
}
