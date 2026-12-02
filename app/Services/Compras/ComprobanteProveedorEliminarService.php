<?php

namespace App\Services\Compras;

use App\Models\Compras\Comprobante_Proveedor;
use App\Models\Compras\Comprobante_Proveedor_Archivo;
use App\Models\Compras\Comprobante_Proveedor_Articulo;
use App\Models\Compras\Comprobante_Proveedor_Concepto;
use App\Models\Compras\Comprobante_Proveedor_Cuota;
use App\Models\Compras\Comprobante_Proveedor_Debe_Gasto;
use App\Models\Compras\Comprobante_Proveedor_Estado;
use App\Models\Compras\Comprobante_Proveedor_Recepcion;
use App\Models\Compras\Precarga_Comprobante_Proveedor;
use App\Models\Compras\Proveedor_Cuentacorriente;
use App\Models\Contable\BienUso;
use App\Models\Contable\BienUsoAmortizacion;
use App\Models\Contable\BienUsoRevaluo;
use App\Models\Contable\BienUsoUbicacion;
use App\Models\Stock\Articulo_Movimiento;
use App\Models\Stock\Recepcion_Proveedor;
use App\Models\Stock\Transferencia_Mercaderia;
use App\Repositories\Compras\Precarga_Comprobante_ProveedorRepositoryInterface;
use App\Support\Compras\ComprobanteProveedorAnitaBridgeGate;
use App\Support\Compras\ComprobanteProveedorEscrituraLock;
use App\Support\Compras\ComprobanteProveedorFacturaAnticipadaSupport;
use App\Support\Compras\ComprobanteProveedorLegajoRetornoCxpSupport;
use App\Support\Compras\ComprobanteProveedorPagoSupport;
use App\Support\Compras\PrecargaComprobanteEstados;
use App\Support\Contable\AsientoEloquentDeleteSupport;
use App\Support\Database\EloquentAuditDeleteSupport;
use App\Support\Stock\RecepcionProveedorEstados;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * Borra físicamente el comprobante proveedor en ERP y Anita
 * (compra/concmov/promov/ctamov + asiento + CC + hijas).
 * Opcionalmente también la precarga asociada.
 */
class ComprobanteProveedorEliminarService
{
    public function __construct(
        private Precarga_Comprobante_ProveedorRepositoryInterface $precargaRepository,
        private ComprobanteProveedorAnitaSyncService $anitaSyncService,
        private ComprobanteProveedorAsientoService $asientoService,
    ) {}

    /**
     * @return array{mensaje: string, precarga_borrada: bool, bienes_uso_borrados: int}
     */
    public function eliminar(int $comprobanteId, bool $tambienPrecarga = false): array
    {
        return ComprobanteProveedorEscrituraLock::ejecutar($comprobanteId, function () use ($comprobanteId, $tambienPrecarga) {
            return $this->eliminarConCandado($comprobanteId, $tambienPrecarga);
        });
    }

    /**
     * @return array{mensaje: string, precarga_borrada: bool, bienes_uso_borrados: int}
     */
    private function eliminarConCandado(int $comprobanteId, bool $tambienPrecarga = false): array
    {
        $comprobante = Comprobante_Proveedor::query()
            ->with([
                'tipotransaccion_compras',
                'proveedores',
                'comprobante_proveedor_cuotas',
                'asientos',
            ])
            ->find($comprobanteId);

        if (! $comprobante) {
            throw new RuntimeException('Comprobante no encontrado.');
        }

        $this->assertPuedeBorrar($comprobante);

        $precargaId = (int) ($comprobante->precarga_comprobante_proveedor_id ?? 0);
        $ordencompraId = (int) ($comprobante->ordencompra_id ?? 0);
        $asientoId = (int) ($comprobante->asiento_id ?? 0);
        $numeroAsiento = $comprobante->asientos
            ? (string) ($comprobante->asientos->numeroasiento ?? '')
            : '';
        $anitaNro = (int) ($comprobante->anita_nro_interno ?? 0);

        // 1) Anita contable + compra (fuera del TX MySQL: API Informix).
        if (ComprobanteProveedorAnitaBridgeGate::escrituraHabilitada()) {
        try {
            if ($asientoId > 0 || $anitaNro > 0) {
                $this->asientoService->eliminarCtamovAnitaDeComprobante(
                    $comprobante,
                    $numeroAsiento !== '' ? $numeroAsiento : null
                );
            }
            if ($anitaNro > 0) {
                $this->anitaSyncService->syncDelete($comprobante);
            }
        } catch (Throwable $e) {
            Log::error('comprobante_proveedor.eliminar_anita_fallo', [
                'comprobante_id' => $comprobanteId,
                'anita_nro_interno' => $anitaNro,
                'error' => $e->getMessage(),
            ]);
            throw new RuntimeException(
                'No se pudo borrar en Anita: '.$e->getMessage()
            );
        }
        }

        // 2) ERP: CC, asiento, hijas y hard-delete cabecera.
        $bienesBorrados = (int) DB::transaction(function () use ($comprobante, $asientoId, $tambienPrecarga) {
            $actual = Comprobante_Proveedor::query()
                ->whereKey((int) $comprobante->id)
                ->lockForUpdate()
                ->first();
            if (! $actual) {
                throw new RuntimeException('Comprobante no encontrado.');
            }

            ComprobanteProveedorPagoSupport::liberarTrazasDePagosCompensados((int) $actual->id);

            $ccIds = DB::table('comprobante_proveedor_cuota')
                ->where('comprobante_proveedor_id', $actual->id)
                ->whereNotNull('proveedor_cuentacorriente_id')
                ->pluck('proveedor_cuentacorriente_id')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->all();

            DB::table('comprobante_proveedor_cuota')
                ->where('comprobante_proveedor_id', $actual->id)
                ->update(['proveedor_cuentacorriente_id' => null]);

            if ($ccIds !== []) {
                EloquentAuditDeleteSupport::each(
                    Proveedor_Cuentacorriente::query()->whereIn('id', $ccIds)
                );
            }

            // Soltar FKs RESTRICT antes de borrar asiento / precarga.
            $actual->forceFill([
                'asiento_id' => null,
                'anita_nro_interno' => null,
                'precarga_comprobante_proveedor_id' => $tambienPrecarga
                    ? $actual->precarga_comprobante_proveedor_id
                    : null,
            ])->save();

            AsientoEloquentDeleteSupport::eliminarPorId($asientoId);

            // Bienes de uso generados desde esta factura (antes de la cabecera: FK RESTRICT).
            $bienesBorrados = $this->eliminarBienesUsoDelComprobante((int) $actual->id);

            // Hijas (también CASCADE en MySQL; se borran explícitas por claridad).
            EloquentAuditDeleteSupport::each(
                Comprobante_Proveedor_Recepcion::query()->where('comprobante_proveedor_id', $actual->id)
            );
            EloquentAuditDeleteSupport::each(
                Comprobante_Proveedor_Concepto::query()->where('comprobante_proveedor_id', $comprobante->id)
            );
            EloquentAuditDeleteSupport::each(
                Comprobante_Proveedor_Debe_Gasto::query()->where('comprobante_proveedor_id', $comprobante->id)
            );
            EloquentAuditDeleteSupport::each(
                Comprobante_Proveedor_Articulo::query()->where('comprobante_proveedor_id', $comprobante->id)
            );
            EloquentAuditDeleteSupport::each(
                Comprobante_Proveedor_Cuota::query()->where('comprobante_proveedor_id', $comprobante->id)
            );
            EloquentAuditDeleteSupport::each(
                Comprobante_Proveedor_Estado::query()->where('comprobante_proveedor_id', $comprobante->id)
            );
            // Filas de adjuntos en BD (el PDF en disco de Facturas_scan no se toca acá:
            // suele pertenecer a la precarga / montaje compartido).
            EloquentAuditDeleteSupport::each(
                Comprobante_Proveedor_Archivo::query()->where('comprobante_proveedor_id', $comprobante->id)
            );

            app(ContratoValidacionAbonoService::class)
                ->eliminarDeComprobante((int) $comprobante->id);

            if ($tambienPrecarga) {
                $comprobante->forceFill(['precarga_comprobante_proveedor_id' => null])->save();
            }

            $comprobante->delete();

            return $bienesBorrados;
        });

        $precargaBorrada = false;
        if ($tambienPrecarga && $precargaId > 0) {
            $this->eliminarPrecargaSiCorresponde($precargaId);
            $precargaBorrada = true;
        } elseif (! $tambienPrecarga && $precargaId > 0) {
            Precarga_Comprobante_Proveedor::query()
                ->whereKey($precargaId)
                ->where('estado', PrecargaComprobanteEstados::GENERADA)
                ->update(['estado' => PrecargaComprobanteEstados::PENDIENTE]);
        }

        // Si el envío automático a Pagos ya había corrido y esta era la última FC,
        // al borrar hay que devolver el legajo a CxP (no deja el sector huérfano).
        ComprobanteProveedorLegajoRetornoCxpSupport::devolverSiCorresponde(
            $ordencompraId,
            $comprobanteId,
            'Devolución automática a Cuentas a pagar tras eliminar el comprobante #'.$comprobanteId
                .' (el legajo ya no tiene esa factura contabilizada).',
        );

        $mensaje = 'Comprobante #'.$comprobanteId.' borrado físicamente en anitaERP'
            .($anitaNro > 0 || $asientoId > 0 ? ' y Anita' : '')
            .'.';
        if ($bienesBorrados > 0) {
            $mensaje .= ' También se eliminaron '.$bienesBorrados.' bien(es) de uso vinculados.';
        }
        if ($precargaBorrada) {
            $mensaje .= ' También se eliminó la precarga #'.$precargaId.'.';
        }

        return [
            'mensaje' => $mensaje,
            'precarga_borrada' => $precargaBorrada,
            'bienes_uso_borrados' => $bienesBorrados,
        ];
    }

    /**
     * Borra los bienes cargados desde la factura (comprobante_proveedor_id).
     * No usa ON DELETE CASCADE: hay que auditar y cortar si el bien ya tiene movimientos.
     */
    private function eliminarBienesUsoDelComprobante(int $comprobanteId): int
    {
        if (! Schema::hasTable('bien_uso') || ! Schema::hasColumn('bien_uso', 'comprobante_proveedor_id')) {
            return 0;
        }

        $ids = BienUso::query()
            ->where('comprobante_proveedor_id', $comprobanteId)
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($ids === []) {
            return 0;
        }

        $conMovimientos = Articulo_Movimiento::query()
            ->whereIn('bien_uso_id', $ids)
            ->distinct()
            ->pluck('bien_uso_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $conTransferencias = Transferencia_Mercaderia::query()
            ->where(function ($q) use ($ids) {
                $q->whereIn('bien_uso_origen_id', $ids)
                    ->orWhereIn('bien_uso_destino_id', $ids);
            })
            ->get(['id', 'bien_uso_origen_id', 'bien_uso_destino_id']);

        $bloqueados = $conMovimientos;
        foreach ($conTransferencias as $tm) {
            foreach ([(int) ($tm->bien_uso_origen_id ?? 0), (int) ($tm->bien_uso_destino_id ?? 0)] as $bienId) {
                if ($bienId > 0 && in_array($bienId, $ids, true)) {
                    $bloqueados[] = $bienId;
                }
            }
        }
        $bloqueados = array_values(array_unique($bloqueados));

        if ($bloqueados !== []) {
            throw new RuntimeException(
                'No se puede borrar la factura: el/los bien(es) de uso #'
                .implode(', #', $bloqueados)
                .' tienen movimientos de stock o transferencias. '
                .'Revierta esas operaciones antes de eliminar el comprobante.'
            );
        }

        if (Schema::hasTable('bien_uso_amortizacion')) {
            EloquentAuditDeleteSupport::each(
                BienUsoAmortizacion::query()->whereIn('bien_uso_id', $ids)
            );
        }
        if (Schema::hasTable('bien_uso_revaluo')) {
            EloquentAuditDeleteSupport::each(
                BienUsoRevaluo::query()->whereIn('bien_uso_id', $ids)
            );
        }
        if (Schema::hasTable('bien_uso_ubicacion')) {
            EloquentAuditDeleteSupport::each(
                BienUsoUbicacion::query()->whereIn('bien_uso_id', $ids)
            );
        }

        // Otros bienes que apuntan a estos como reemplazo: la FK es SET NULL, pero
        // al borrar por Eloquent conviene limpiar antes por claridad.
        BienUso::query()
            ->whereIn('bien_reemplazo_id', $ids)
            ->update(['bien_reemplazo_id' => null]);

        EloquentAuditDeleteSupport::each(
            BienUso::query()->whereIn('id', $ids)
        );

        return count($ids);
    }

    private function assertPuedeBorrar(Comprobante_Proveedor $comprobante): void
    {
        ComprobanteProveedorPagoSupport::assertSinPagosAplicados((int) $comprobante->id, 'borrar');
        $this->assertFacturaAnticipadaSinComConfirmada($comprobante);
    }

    /**
     * La COM confirmada de una OC anticipada ya acreditó anticipos contra esta factura:
     * borrarla deja el haber de la recepción sin su debe (exceso en la cuenta de anticipos).
     */
    private function assertFacturaAnticipadaSinComConfirmada(Comprobante_Proveedor $comprobante): void
    {
        $comprobante->loadMissing('ordencompras');
        $oc = $comprobante->ordencompras;
        if ($oc === null || ! ComprobanteProveedorFacturaAnticipadaSupport::aplica($comprobante)) {
            return;
        }

        $hayComConfirmada = Recepcion_Proveedor::query()
            ->where('ordencompra_id', (int) $oc->id)
            ->where('estado', RecepcionProveedorEstados::CONFIRMADA)
            ->exists();
        if (! $hayComConfirmada) {
            return;
        }

        throw new RuntimeException(
            'No se puede borrar la factura anticipada: la OC #'.(int) ($oc->numeroordencompra ?? 0)
            .' ya tiene una recepción confirmada que aplicó el anticipo. '
            .'Revierta la recepción primero, o descontabilice la factura para corregirla.'
        );
    }

    private function eliminarPrecargaSiCorresponde(int $precargaId): void
    {
        $otros = Comprobante_Proveedor::query()
            ->where('precarga_comprobante_proveedor_id', $precargaId)
            ->exists();

        if ($otros) {
            throw new RuntimeException(
                'No se pudo borrar la precarga #'.$precargaId
                .': hay otros comprobantes vinculados. El comprobante sí fue eliminado.'
            );
        }

        if (! Precarga_Comprobante_Proveedor::query()->find($precargaId)) {
            return;
        }

        $this->precargaRepository->delete($precargaId);
    }
}
