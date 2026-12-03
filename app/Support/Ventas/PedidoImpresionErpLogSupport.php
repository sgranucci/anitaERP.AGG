<?php

namespace App\Support\Ventas;

use App\Models\Ventas\ComprobanteImpresionLog;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Log y control de impresión ERP de pedidos (alta / ícono listado via imprimirPedido).
 * Reutiliza comprobante_impresion_log con copia_codigo = ERP (distinto de ORI/DUP de sesión).
 */
final class PedidoImpresionErpLogSupport
{
    public const COPIA_CODIGO = 'ERP';

    public const COPIA_LEYENDA = 'Impresión ERP (alta/listado)';

    public const MODO = 'ERP_LISTADO';

    public static function registrar(
        int $pedidoId,
        bool $ok,
        string $mensaje,
        ?int $salidaId = null,
        ?int $usuarioId = null,
    ): void {
        if ($pedidoId <= 0) {
            return;
        }

        try {
            ComprobanteImpresionLog::query()->create([
                'documento_tipo' => ComprobanteImpresionFormulario::PEDIDO,
                'documento_id' => $pedidoId,
                'formulario' => ComprobanteImpresionFormulario::PEDIDO,
                'copia_codigo' => self::COPIA_CODIGO,
                'copia_leyenda' => self::COPIA_LEYENDA,
                'salida_id' => $salidaId,
                'destino_path' => null,
                'estado' => $ok ? ComprobanteImpresionLog::ESTADO_OK : ComprobanteImpresionLog::ESTADO_ERROR,
                'mensaje' => mb_substr(trim($mensaje), 0, 2000),
                'intentos' => 1,
                'medio' => ComprobanteImpresionLog::MEDIO_IMPRESORA,
                'modo' => self::MODO,
                'usuario_id' => $usuarioId,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Pedidos dados de alta en la ventana sin ninguna impresión OK a impresora
     * (ni ERP_LISTADO ni sesión de programas).
     *
     * @return Collection<int, object{id:int,codigo:string,created_at:mixed,usuario_id:int,usuario:string,nombre_usuario:string,cliente:string}>
     */
    public static function pedidosSinImpresionOk(
        Carbon $desde,
        Carbon $hasta,
    ): Collection {
        $impresosOk = DB::table('comprobante_impresion_log')
            ->where('documento_tipo', ComprobanteImpresionFormulario::PEDIDO)
            ->where('formulario', ComprobanteImpresionFormulario::PEDIDO)
            ->where('medio', ComprobanteImpresionLog::MEDIO_IMPRESORA)
            ->where('estado', ComprobanteImpresionLog::ESTADO_OK)
            ->whereBetween('created_at', [$desde->copy()->subDay(), $hasta->copy()->addDay()])
            ->distinct()
            ->pluck('documento_id');

        return DB::table('pedido as p')
            ->join('usuario as u', 'u.id', '=', 'p.usuario_id')
            ->leftJoin('cliente as c', 'c.id', '=', 'p.cliente_id')
            ->whereBetween('p.created_at', [$desde, $hasta])
            ->where(function ($q) {
                $q->whereNull('p.estadopedido')
                    ->orWhereNotIn('p.estadopedido', ['Anulado']);
            })
            ->when($impresosOk->isNotEmpty(), function ($q) use ($impresosOk) {
                $q->whereNotIn('p.id', $impresosOk);
            })
            ->orderBy('p.created_at')
            ->get([
                'p.id',
                'p.codigo',
                'p.created_at',
                'p.usuario_id',
                'u.usuario',
                'u.nombre as nombre_usuario',
                'c.nombre as cliente',
            ]);
    }

    public static function tuvoImpresionErpOk(int $pedidoId): bool
    {
        return ComprobanteImpresionLog::query()
            ->where('documento_tipo', ComprobanteImpresionFormulario::PEDIDO)
            ->where('documento_id', $pedidoId)
            ->where('formulario', ComprobanteImpresionFormulario::PEDIDO)
            ->where('copia_codigo', self::COPIA_CODIGO)
            ->where('medio', ComprobanteImpresionLog::MEDIO_IMPRESORA)
            ->where('estado', ComprobanteImpresionLog::ESTADO_OK)
            ->exists();
    }
}
