<?php

namespace App\Services\Compras;

use App\Models\Compras\Comprobante_Proveedor;
use App\Support\Compras\ComprobanteProveedorAnitaBridgeGate;
use App\Support\Compras\ComprobanteProveedorAnitaSyncEstado;
use App\Support\Compras\ComprobanteProveedorEscrituraLock;
use App\Support\Compras\ComprobanteProveedorEscrituraLockOcupadoException;
use App\Support\Compras\ComprobanteProveedorEstados;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Dispara la grabación Anita diferida (cola / barrido) por el mismo camino
 * que {@see ComprobanteProveedorContabilizarService::sincronizarAnitaTrasContabilizado()}.
 */
final class ComprobanteProveedorAnitaSyncBridgeService
{
    public function __construct(
        private readonly ComprobanteProveedorContabilizarService $contabilizarService,
    ) {}

    /**
     * @return array{estado: string, mensaje: ?string}
     */
    public function sincronizarId(int $comprobanteId): array
    {
        // Mismo candado que contabilizar / descontabilizar / editar / eliminar: sin él,
        // descontabilizar borra Anita mientras el job la está escribiendo.
        return ComprobanteProveedorEscrituraLock::ejecutar(
            $comprobanteId,
            fn () => $this->sincronizarIdBloqueado($comprobanteId),
        );
    }

    /**
     * @return array{estado: string, mensaje: ?string}
     */
    private function sincronizarIdBloqueado(int $comprobanteId): array
    {
        if (! ComprobanteProveedorAnitaBridgeGate::escrituraHabilitada()) {
            return ['estado' => 'omitido', 'mensaje' => 'Escritura Anita apagada.'];
        }

        $cp = Comprobante_Proveedor::query()
            ->with(['proveedores', 'tipotransaccion_compras'])
            ->find($comprobanteId);
        if ($cp === null) {
            return ['estado' => 'omitido', 'mensaje' => 'Comprobante inexistente.'];
        }

        if ((string) ($cp->estado ?? '') !== ComprobanteProveedorEstados::CONTABILIZADO) {
            return ['estado' => 'omitido', 'mensaje' => 'El comprobante no está contabilizado.'];
        }

        $estado = strtoupper(trim((string) ($cp->anita_sync_estado ?? '')));
        if ($estado === ComprobanteProveedorAnitaSyncEstado::SYNC_OK
            && (int) ($cp->anita_nro_interno ?? 0) > 0) {
            return ['estado' => ComprobanteProveedorAnitaSyncEstado::SYNC_OK, 'mensaje' => null];
        }

        if (! in_array($estado, [
            ComprobanteProveedorAnitaSyncEstado::PENDIENTE,
            ComprobanteProveedorAnitaSyncEstado::ERROR,
            '',
        ], true)) {
            return ['estado' => 'omitido', 'mensaje' => 'Estado Anita no pendiente: '.$estado];
        }

        try {
            $this->contabilizarService->sincronizarAnitaTrasContabilizado($cp);

            return ['estado' => ComprobanteProveedorAnitaSyncEstado::SYNC_OK, 'mensaje' => null];
        } catch (Throwable $e) {
            $mensaje = mb_substr($e->getMessage(), 0, 2000);
            $cp->refresh();
            $cp->forceFill([
                'anita_sync_estado' => ComprobanteProveedorAnitaSyncEstado::ERROR,
                'anita_sync_error' => $mensaje,
                'anita_sync_at' => now(),
            ])->save();
            Log::warning('comprobante_proveedor.anita.cola.sync_fallo', [
                'comprobante_id' => $comprobanteId,
                'error' => $mensaje,
            ]);

            throw $e;
        }
    }

    /**
     * @return array{
     *     omitida: bool,
     *     motivo: ?string,
     *     dry_run: bool,
     *     total: int,
     *     sincronizadas: int,
     *     errores: list<array{id: int, etiqueta: string, mensaje: string}>,
     *     filas: list<array{id: int, etiqueta: string, estado: string}>
     * }
     */
    public function barrer(bool $dryRun = false, ?int $limite = null, ?int $soloId = null): array
    {
        $vacio = [
            'omitida' => false,
            'motivo' => null,
            'dry_run' => $dryRun,
            'total' => 0,
            'sincronizadas' => 0,
            'errores' => [],
            'filas' => [],
        ];

        if (! ComprobanteProveedorAnitaBridgeGate::syncBridgeProgramadoHabilitado()) {
            $vacio['omitida'] = true;
            $vacio['motivo'] = 'El barrido al bridge está deshabilitado, o la escritura Anita está apagada.';

            return $vacio;
        }

        $query = Comprobante_Proveedor::query()
            ->where('estado', ComprobanteProveedorEstados::CONTABILIZADO)
            ->whereNotNull('asiento_id')
            ->whereIn('anita_sync_estado', [
                ComprobanteProveedorAnitaSyncEstado::PENDIENTE,
                ComprobanteProveedorAnitaSyncEstado::ERROR,
            ])
            ->orderBy('id');

        if ($soloId !== null && $soloId > 0) {
            $query->where('id', $soloId);
        }

        if ($limite !== null && $limite > 0) {
            $query->limit($limite);
        }

        $ids = $query->pluck('id');
        $vacio['total'] = $ids->count();

        foreach ($ids as $id) {
            $cp = Comprobante_Proveedor::query()
                ->with(['proveedores', 'tipotransaccion_compras'])
                ->find((int) $id);
            if ($cp === null) {
                continue;
            }

            $etiqueta = $this->etiqueta($cp);
            if ($dryRun) {
                $vacio['filas'][] = [
                    'id' => (int) $cp->id,
                    'etiqueta' => $etiqueta,
                    'estado' => (string) ($cp->anita_sync_estado ?? ''),
                ];

                continue;
            }

            try {
                $resultado = $this->sincronizarId((int) $cp->id);
                if (($resultado['estado'] ?? '') === ComprobanteProveedorAnitaSyncEstado::SYNC_OK) {
                    $vacio['sincronizadas']++;
                }
                $vacio['filas'][] = [
                    'id' => (int) $cp->id,
                    'etiqueta' => $etiqueta,
                    'estado' => (string) ($resultado['estado'] ?? ''),
                ];
            } catch (ComprobanteProveedorEscrituraLockOcupadoException) {
                $vacio['filas'][] = [
                    'id' => (int) $cp->id,
                    'etiqueta' => $etiqueta,
                    'estado' => 'en_curso',
                ];
            } catch (Throwable $e) {
                // sincronizarId ya dejó el comprobante en ERROR.
                $mensaje = mb_substr($e->getMessage(), 0, 2000);
                $vacio['errores'][] = [
                    'id' => (int) $cp->id,
                    'etiqueta' => $etiqueta,
                    'mensaje' => $mensaje,
                ];
                Log::warning('comprobante_proveedor.sync_bridge_fallo', [
                    'comprobante_id' => (int) $cp->id,
                    'error' => $mensaje,
                ]);
            }
        }

        return $vacio;
    }

    private function etiqueta(Comprobante_Proveedor $cp): string
    {
        $tipo = (string) ($cp->tipotransaccion_compras?->abreviatura ?? '???');
        $letra = strtoupper(substr((string) ($cp->letra ?? '?'), 0, 1));

        return sprintf('%s %s-%s-%s', $tipo, $letra, (int) $cp->sucursal, (int) $cp->numerocomprobante);
    }
}
