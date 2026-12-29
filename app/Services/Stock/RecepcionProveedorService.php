<?php

namespace App\Services\Stock;

use App\Jobs\Stock\RecepcionProveedorAnitaTrasConfirmacionJob;
use App\Models\Compras\Ordencompra;
use App\Models\Compras\Ordencompra_Articulo;
use App\Models\Stock\Articulo;
use App\Models\Stock\Articulo_Movimiento;
use App\Models\Stock\Depmae;
use App\Models\Stock\MovimientoStock;
use App\Models\Stock\Recepcion_Proveedor;
use App\Models\Stock\Recepcion_Proveedor_Articulo;
use App\Models\Stock\Recepcion_Proveedor_Estado;
use App\Models\Stock\Tipotransaccion_Stock;
use App\Repositories\Stock\Recepcion_ProveedorRepositoryInterface;
use App\Support\Compras\ComprobanteProveedorCotizacionSupport;
use App\Support\Compras\OrdencompraLineaEstados;
use App\Support\Stock\ArticuloMovimientoCantidadSignoSupport;
use App\Support\Stock\ArticuloStockColorTalleSupport;
use App\Support\Stock\MovimientoStockColorTalleExclusividadSupport;
use App\Support\Stock\RecepcionProveedorDiferenciaSupport;
use App\Support\Stock\RecepcionProveedorConversionSupport;
use App\Support\Stock\RecepcionProveedorDepositoSupport;
use App\Support\Stock\RecepcionProveedorDevolucionDisponibleSupport;
use App\Support\Stock\RecepcionProveedorImpuestoInternoSupport;
use App\Support\Stock\RecepcionProveedorImportacionSupport;
use App\Support\Stock\RecepcionProveedorIntercompanySupport;
use App\Support\Stock\RecepcionProveedorOcPendienteSupport;
use App\Support\Stock\RecepcionProveedorVisibilidadSupport;
use App\Support\Stock\RecepcionProveedorAccionLineaOc;
use App\Support\Stock\RecepcionProveedorAnitaColisionSupport;
use App\Support\Stock\RecepcionProveedorArticuloExtraSupport;
use App\Support\Stock\RecepcionProveedorAnitaLoteSupport;
use App\Support\Stock\RecepcionProveedorAnitaNumeracionSupport;
use App\Support\Stock\RecepcionProveedorAnitaOrdenLineaSupport;
use App\Support\Stock\RecepcionProveedorArchivoSupport;
use App\Support\Stock\RecepcionProveedorArticuloProveedorSyncSupport;
use App\Support\Contable\PeriodoContableCierreSupport;
use App\Support\Stock\RecepcionProveedorEstados;
use App\Support\Stock\TipoarticuloMueveStockSupport;
use App\Support\Stock\RecepcionProveedorLineaEstados;
use App\Support\Stock\RecepcionProveedorParteUnicaSupport;
use App\Support\Stock\RecepcionProveedorPrecioPendienteSupport;
use App\Services\Configuracion\ModuloAvisoService;
use App\Services\Compras\ComprobanteProveedorReligarComVigenteService;
use App\Services\Compras\OrdencompraRecepcionCumplimientoService;
use App\Services\Compras\OrdencompraRecepcionPrecioSyncService;
use App\Services\Ai\AiDecisionLogger;
use App\Services\Compras\ContratoValidacionAbonoService;
use App\Models\Ai\AiDecision;
use Illuminate\Support\Facades\Schema;
use App\Support\Stock\RecepcionProveedorOcr\RecepcionProveedorOcrAiHashSupport;
use Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RecepcionProveedorService
{
    public function __construct(
        private readonly Recepcion_ProveedorRepositoryInterface $repository,
        private readonly RecepcionProveedorOrdencompraResolverService $ocResolver,
        private readonly RecepcionProveedorAsientoService $asientoService,
        private readonly RecepcionProveedorAnitaBridgeService $anitaBridge,
        private readonly RecepcionProveedorParteUnicaService $parteUnicaService,
        private readonly ModuloAvisoService $moduloAvisoService,
        private readonly MovimientoStockService $movimientoStockService,
        private readonly OrdencompraRecepcionPrecioSyncService $ordencompraRecepcionPrecioSyncService,
        private readonly OrdencompraRecepcionCumplimientoService $ordencompraRecepcionCumplimientoService,
        private readonly RecepcionProveedorPrecioPendienteService $precioPendienteService,
        private readonly AiDecisionLogger $aiDecisionLogger,
        private readonly ContratoValidacionAbonoService $contratoValidacionAbonoService,
        private readonly ComprobanteProveedorReligarComVigenteService $religarComVigenteService,
    ) {
    }

    public function listar(array $filtros = [])
    {
        return $this->repository->leeRecepciones($filtros, true);
    }

    public function buscar(int $id, bool $soloFiltroEmpresa = false): Recepcion_Proveedor
    {
        $recepcion = $this->repository->find($id);

        if ($soloFiltroEmpresa) {
            if (! RecepcionProveedorVisibilidadSupport::empresaIdPermitida((int) $recepcion->empresa_id)) {
                throw new \Illuminate\Database\Eloquent\ModelNotFoundException('Recepción de proveedor no encontrada');
            }

            return $recepcion;
        }

        if (! RecepcionProveedorVisibilidadSupport::recepcionAccesible($recepcion)) {
            throw new \Illuminate\Database\Eloquent\ModelNotFoundException('Recepción de proveedor no encontrada');
        }

        return $recepcion;
    }

    /** @param array<string, mixed> $data */
    public function guardar(array $data): Recepcion_Proveedor
    {
        return DB::transaction(function () use ($data) {
            $tipo = $data['tipo'] ?? Recepcion_Proveedor::TIPO_RECEPCION;
            if ($tipo === Recepcion_Proveedor::TIPO_DEVOLUCION) {
                $origenId = (int) ($data['recepcion_referencia_id'] ?? 0);
                if ($origenId > 0) {
                    $origen = Recepcion_Proveedor::query()->find($origenId);
                    if ($origen instanceof Recepcion_Proveedor) {
                        RecepcionProveedorDevolucionDisponibleSupport::assertOrigenSinFacturasCargadas($origen);
                        if ((int) $origen->ordencompra_id > 0) {
                            $data['ordencompra_id'] = (int) $origen->ordencompra_id;
                        }
                    }
                }
            }
            $ocData = $this->ocResolver->resolverPorId(
                (int) $data['ordencompra_id'],
                $tipo === Recepcion_Proveedor::TIPO_RECEPCION
            );
            $this->assertPeriodoContableRecepcion((int) $ocData['cabecera']->empresa_id, (string) ($data['fecha'] ?? ''));
            $oc = $ocData['cabecera'];

            $items = $data['items'] ?? [];

            $items = RecepcionProveedorPrecioPendienteSupport::normalizarItemsSegunPermiso(
                $items,
                RecepcionProveedorPrecioPendienteSupport::puedeModificarPrecioEnRecepcion()
            );
            RecepcionProveedorArticuloExtraSupport::assertItemsPermitidos($items);
            $this->validarExclusividadColorTalleItems($items);

            $analisis = $this->procesarItems(
                $oc,
                $items,
                $tipo === Recepcion_Proveedor::TIPO_DEVOLUCION,
                $this->resolverDepositoCabecera($data['deposito_id'] ?? null),
                $tipo === Recepcion_Proveedor::TIPO_DEVOLUCION
            );
            $items = $this->aplicarCotizacionParaGrabar(
                $analisis['items'],
                (string) ($data['fecha'] ?? '')
            );

            $primerItem = $items[0] ?? null;
            $requiereImpuestoInterno = RecepcionProveedorImpuestoInternoSupport::itemsRequierenImpuestoInterno($items);
            $impuestoInterno = $this->resolverImpuestoInternoParaGuardar(
                $tipo,
                $items,
                $data,
                isset($data['recepcion_referencia_id']) ? (int) $data['recepcion_referencia_id'] : null,
                $requiereImpuestoInterno
            );

            $payload = [
                'ordencompra_id' => $oc->id,
                'tipo' => $tipo,
                'recepcion_referencia_id' => $data['recepcion_referencia_id'] ?? null,
                'empresa_id' => $oc->empresa_id,
                'proveedor_id' => $oc->proveedor_id,
                'deposito_id' => $this->resolverDepositoCabecera($data['deposito_id'] ?? null),
                'fecha' => $data['fecha'],
                'numerofactura' => $data['numerofactura'] ?? '',
                'moneda_id' => $primerItem['moneda_id'] ?? null,
                'cotizacion' => (float) ($primerItem['cotizacion'] ?? 1),
                'estado' => RecepcionProveedorEstados::BORRADOR,
                'fl_precio_diferencia' => $analisis['fl_precio_diferencia'],
                'fl_diferencia_cantidad' => $analisis['fl_diferencia_cantidad'],
                'fl_articulo_extra' => $analisis['fl_articulo_extra'],
                'fl_faltante_oc' => $analisis['fl_faltante_oc'],
                'fl_laboratorio' => $analisis['fl_laboratorio'],
                'fl_linea_rechazada' => $analisis['fl_linea_rechazada'],
                'comentario_precio' => $this->extraerComentariosPrecio($items),
                'resumen_diferencias' => $analisis['resumen_diferencias'] ?: null,
                'resumen_rechazos' => $analisis['resumen_rechazos'] ?: null,
                'observacion' => $data['observacion'] ?? null,
                'impuesto_interno' => $impuestoInterno,
                'origen_carga' => $data['origen_carga']
                    ?? (! empty($data['ai_decision_id']) ? 'OCR' : 'MANUAL'),
                'creousuario_id' => Auth::id(),
                'centrocosto_id' => RecepcionProveedorVisibilidadSupport::resolverCentrocostoCarga(),
                'importacion_id' => RecepcionProveedorImportacionSupport::importacionIdDesdeOrdencompra($oc),
            ];

            // Recuperación / forzado de COM (p. ej. reclamar hueco tras confirmación fallida).
            if (isset($data['numerorecepcion']) && (int) $data['numerorecepcion'] > 0) {
                $payload['numerorecepcion'] = (int) $data['numerorecepcion'];
                $payload['anita_nro'] = (int) ($data['anita_nro'] ?? $data['numerorecepcion']);
                if (isset($data['anita_tipo'])) {
                    $payload['anita_tipo'] = $data['anita_tipo'];
                }
                if (isset($data['anita_letra'])) {
                    $payload['anita_letra'] = $data['anita_letra'];
                }
                if (isset($data['anita_sucursal'])) {
                    $payload['anita_sucursal'] = (int) $data['anita_sucursal'];
                }
            }

            $recepcion = $this->repository->create($payload);

            $this->reemplazarItems($recepcion, $items);
            $this->logEstado($recepcion, null, RecepcionProveedorEstados::BORRADOR, 'Alta de recepción');
            $recepcion = $recepcion->fresh(['recepcion_proveedor_articulos.articulos']);
            RecepcionProveedorArticuloProveedorSyncSupport::sincronizarDesdeRecepcion($recepcion, $items);
            $this->resolverDecisionIaOcr($data, $recepcion, $items);

            $recepcion = $this->precioPendienteService->evaluarTrasGuardarBorrador($recepcion, true);
            $this->contratoValidacionAbonoService->asegurarParaRecepcion($recepcion);

            return $recepcion;
        });
    }

    /** @param array<string, mixed> $data */
    public function actualizar(int $id, array $data, ?Request $request = null): Recepcion_Proveedor
    {
        $recepcion = $this->repository->find($id);
        if ($recepcion->estado !== RecepcionProveedorEstados::BORRADOR) {
            throw new \RuntimeException('Solo se puede editar una recepción en BORRADOR.');
        }

        $data['ordencompra_id'] = $recepcion->ordencompra_id;

        return DB::transaction(function () use ($recepcion, $data, $request) {
            $this->assertPeriodoContableRecepcion(
                (int) $recepcion->empresa_id,
                (string) ($data['fecha'] ?? $recepcion->fecha?->format('Y-m-d') ?? '')
            );

            $ocData = $this->ocResolver->resolverPorId((int) $data['ordencompra_id']);
            $oc = $ocData['cabecera'];
            $items = $data['items'] ?? [];
            $items = RecepcionProveedorPrecioPendienteSupport::normalizarItemsSegunPermiso(
                $items,
                RecepcionProveedorPrecioPendienteSupport::puedeModificarPrecioEnRecepcion()
            );
            RecepcionProveedorArticuloExtraSupport::assertItemsPermitidos($items);
            $this->validarExclusividadColorTalleItems($items);
            $analisis = $this->procesarItems(
                $oc,
                $items,
                $recepcion->tipo === Recepcion_Proveedor::TIPO_DEVOLUCION,
                $this->resolverDepositoCabecera($data['deposito_id'] ?? null),
                $recepcion->tipo === Recepcion_Proveedor::TIPO_DEVOLUCION
            );
            $items = $this->aplicarCotizacionParaGrabar(
                $analisis['items'],
                (string) ($data['fecha'] ?? $recepcion->fecha?->format('Y-m-d') ?? '')
            );
            $primerItem = $items[0] ?? null;
            $requiereImpuestoInterno = RecepcionProveedorImpuestoInternoSupport::itemsRequierenImpuestoInterno($items);
            $impuestoInterno = $this->resolverImpuestoInternoParaGuardar(
                (string) $recepcion->tipo,
                $items,
                $data,
                (int) ($recepcion->recepcion_referencia_id ?? 0) ?: null,
                $requiereImpuestoInterno
            );

            $recepcion->update([
                'fecha' => $data['fecha'],
                'deposito_id' => $this->resolverDepositoCabecera($data['deposito_id'] ?? null),
                'numerofactura' => $data['numerofactura'] ?? '',
                'moneda_id' => $primerItem['moneda_id'] ?? $recepcion->moneda_id,
                'cotizacion' => (float) ($primerItem['cotizacion'] ?? 1),
                'fl_precio_diferencia' => $analisis['fl_precio_diferencia'],
                'fl_diferencia_cantidad' => $analisis['fl_diferencia_cantidad'],
                'fl_articulo_extra' => $analisis['fl_articulo_extra'],
                'fl_faltante_oc' => $analisis['fl_faltante_oc'],
                'fl_laboratorio' => $analisis['fl_laboratorio'],
                'fl_linea_rechazada' => $analisis['fl_linea_rechazada'],
                'comentario_precio' => $this->extraerComentariosPrecio($items),
                'resumen_diferencias' => $analisis['resumen_diferencias'] ?: null,
                'resumen_rechazos' => $analisis['resumen_rechazos'] ?: null,
                'observacion' => $data['observacion'] ?? null,
                'origen_carga' => ! empty($data['ai_decision_id'])
                    ? 'OCR'
                    : ($data['origen_carga'] ?? $recepcion->origen_carga),
                'impuesto_interno' => $impuestoInterno,
                'importacion_id' => RecepcionProveedorImportacionSupport::importacionIdDesdeOrdencompra($oc),
            ]);

            $this->reemplazarItems($recepcion, $items);

            $recepcion = $recepcion->fresh(['recepcion_proveedor_articulos.articulos']);
            RecepcionProveedorArticuloProveedorSyncSupport::sincronizarDesdeRecepcion($recepcion, $items);

            if ($request !== null) {
                RecepcionProveedorArchivoSupport::sincronizarAdjuntosDesdeRequest((int) $recepcion->id, $request);
            }

            $this->resolverDecisionIaOcr($data, $recepcion, $items);

            $recepcion = $this->precioPendienteService->evaluarTrasGuardarBorrador($recepcion->fresh(), true);
            $this->contratoValidacionAbonoService->asegurarParaRecepcion($recepcion);

            return $recepcion;
        });
    }

    /**
     * Cierra el ciclo de gobernanza del OCR de remito al grabar la recepción.
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $items
     */
    private function resolverDecisionIaOcr(array $data, Recepcion_Proveedor $recepcion, array $items): void
    {
        $decisionId = $data['ai_decision_id'] ?? null;
        if (! is_numeric($decisionId)) {
            return;
        }

        $hashSugerencia = trim((string) ($data['ai_sugerencia_hash'] ?? ''));
        $recepcion->loadMissing('ordencompras');
        $hashFinal = RecepcionProveedorOcrAiHashSupport::calcularDesdeItemsForm(
            $items,
            (int) $recepcion->ordencompra_id,
            (int) (optional($recepcion->ordencompras)->numeroordencompra ?? 0),
        );
        $accion = $hashSugerencia !== '' && hash_equals($hashSugerencia, $hashFinal)
            ? AiDecision::ACCION_CONFIRMADA
            : AiDecision::ACCION_EDITADA;

        $this->aiDecisionLogger->resolver((int) $decisionId, $accion, Auth::id() ? (int) Auth::id() : null, [
            'entidad_id' => (int) $recepcion->id,
            'entidad_tipo' => 'recepcion_proveedor',
        ]);
    }

    public function confirmar(int $id): Recepcion_Proveedor
    {
        $pre = $this->repository->find($id);
        $this->precioPendienteService->assertPuedeConfirmar($pre);
        RecepcionProveedorImpuestoInternoSupport::assertImpuestoInternoCumplido($pre);
        $this->contratoValidacionAbonoService->assertRecepcionConfirmable($pre);
        if ($pre->recepcion_proveedor_articulos->isEmpty()) {
            throw new \RuntimeException('La recepción no tiene ítems.');
        }

        $tieneAccion = $pre->recepcion_proveedor_articulos->contains(
            static fn ($linea) => (float) $linea->cantidad > 0.000001
                || (float) ($linea->cantidad_rechazada ?? 0) > 0.000001
                || (bool) ($linea->fl_cerrar_linea_oc ?? false)
        );
        if (! $tieneAccion) {
            throw new \RuntimeException('Indique cantidades recibidas/rechazadas o marque al menos una línea para cerrar.');
        }

        $recepcion = DB::transaction(function () use ($id) {
            $recepcion = Recepcion_Proveedor::query()
                ->with(['recepcion_proveedor_articulos'])
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($recepcion->estado !== RecepcionProveedorEstados::BORRADOR) {
                throw new \RuntimeException('Solo se puede confirmar una recepción en BORRADOR.');
            }

            $this->repository->renumerarBorradorSiColisionaGlobal($id);
            $recepcion = $this->repository->find($id);

            $this->assertPeriodoContableRecepcion(
                (int) $recepcion->empresa_id,
                (string) ($recepcion->fecha?->format('Y-m-d') ?? '')
            );

            if ($recepcion->tipo === Recepcion_Proveedor::TIPO_RECEPCION) {
                $recepcion->loadMissing('ordencompras');
                $oc = $recepcion->ordencompras;
                if ($oc !== null) {
                    RecepcionProveedorOcPendienteSupport::assertRemitoDentroSaldoOc(
                        $oc,
                        $recepcion->recepcion_proveedor_articulos
                    );
                }
            }

            if ($recepcion->tipo === Recepcion_Proveedor::TIPO_DEVOLUCION) {
                $this->validarCantidadesDevolucionSobreReferencia(
                    $recepcion,
                    $recepcion->recepcion_proveedor_articulos
                        ->map(static fn ($linea): array => [
                            'articulo_id' => (int) $linea->articulo_id,
                            'ordencompra_articulo_id' => $linea->ordencompra_articulo_id,
                            'cantidad' => (float) $linea->cantidad,
                        ])
                        ->all()
                );
            }

            $movId = null;
            $asientoId = null;
            $anitaIntentada = false;
            $estadoAnita = ['cabecera_nueva' => false, 'pendmov_aplicado' => false];
            $relacionesAnita = [
                'proveedores', 'empresas', 'ordencompras',
                'recepcion_proveedor_articulos.articulos',
                'recepcion_proveedor_articulos.centrocostos',
                'recepcion_proveedor_partes_unicas.recepcion_proveedor_articulos.articulos',
            ];

            try {
                $this->asientoService->assertCuadreRecepcion($recepcion);
                RecepcionProveedorAnitaColisionSupport::assertConfirmacionSegura($recepcion);
                $movId = $this->generarMovimientoStock($recepcion);
                $asientoId = $this->asientoService->generarAsiento($recepcion);

                $recepcionAnita = $recepcion->fresh($relacionesAnita);
                if ($asientoId !== null && (int) $asientoId > 0) {
                    $recepcionAnita->asiento_id = (int) $asientoId;
                    $recepcionAnita->load('asientos');
                    $this->asientoService->sincronizarCtamovAnitaRecepcion($recepcionAnita);
                }

                $anitaIntentada = true;
                $recepcionAnita = $recepcionAnita->fresh($relacionesAnita);
                $estadoAnita = $this->anitaBridge->sincronizarRecepcion($recepcionAnita);
                $this->parteUnicaService->generarYSincronizar($recepcionAnita->fresh($relacionesAnita));

                $estadoAnterior = $recepcion->estado;
                $recepcion->update([
                    'estado' => RecepcionProveedorEstados::CONFIRMADA,
                    'movimientostock_id' => $movId,
                    'asiento_id' => $asientoId,
                    'fl_precio_pendiente_aprobacion' => false,
                ]);

                if ($asientoId !== null && (int) $asientoId > 0) {
                    $this->asientoService->eliminarAsientosHuerfanosDeRecepcion((int) $recepcion->id, (int) $asientoId);
                }

                $this->logEstado($recepcion, $estadoAnterior, RecepcionProveedorEstados::CONFIRMADA, 'Confirmación de recepción');

                RecepcionProveedorAnitaNumeracionSupport::registrarNumeroAsignadoEnNumerador(
                    (int) $recepcion->fresh()->numerorecepcion,
                    (int) ($recepcion->empresa_id ?? 0)
                );

                $recepcionConfirmada = $recepcion->fresh(['recepcion_proveedor_articulos', 'ordencompras']);

                try {
                    $this->ordencompraRecepcionPrecioSyncService->actualizarPreciosDesdeRecepcion(
                        $recepcionConfirmada,
                        soloPendientes: false
                    );
                } catch (\Throwable $syncPrecioOc) {
                    Log::warning('RecepcionProveedor: no se actualizaron precios OC desde recepción', [
                        'recepcion_id' => $recepcionConfirmada->id,
                        'exception' => $syncPrecioOc->getMessage(),
                    ]);
                }

                RecepcionProveedorArticuloProveedorSyncSupport::sincronizarDesdeRecepcion(
                    $recepcionConfirmada->fresh(['recepcion_proveedor_articulos.articulos'])
                );

                $this->aplicarCierreLineasOcEnErp($recepcionConfirmada);

                $this->ordencompraRecepcionCumplimientoService->sincronizarEstadoCabecera(
                    (int) $recepcionConfirmada->ordencompra_id,
                    (int) (Auth::id() ?? 0),
                    'Recepción COM '.(int) $recepcionConfirmada->numerorecepcion.' confirmada'
                );

                return $recepcion->fresh();
            } catch (\Throwable $e) {
                // Soltar FK recepcion_proveedor_articulo → articulo_movimiento antes de borrar el MS.
                try {
                    $recepcion->recepcion_proveedor_articulos()->update(['articulo_movimiento_id' => null]);
                } catch (\Throwable $rollbackFk) {
                    report($rollbackFk);
                }

                if ($movId) {
                    try {
                        $this->movimientoStockService->borraMovimientoStock($movId);
                    } catch (\Throwable $rollbackMov) {
                        report($rollbackMov);
                    }
                }

                try {
                    $this->asientoService->revertirTodosAsientosDeRecepcion($recepcion->fresh($relacionesAnita));
                } catch (\Throwable $rollbackAsiento) {
                    report($rollbackAsiento);
                }

                try {
                    $this->parteUnicaService->revertirSincronizacionAnita($recepcion->fresh($relacionesAnita));
                } catch (\Throwable $rollbackNpu) {
                    report($rollbackNpu);
                }

                if ($anitaIntentada) {
                    try {
                        $this->anitaBridge->revertirSincronizacionConfirmacion(
                            $recepcion->fresh($relacionesAnita),
                            $estadoAnita
                        );
                    } catch (\Throwable $rollbackAnita) {
                        report($rollbackAnita);
                    }
                }

                throw $e;
            }
        });

        $this->encolarVerificacionAnitaTrasConfirmacion((int) $recepcion->id);
        $this->enviarAvisosConfirmacion($recepcion);

        return $recepcion;
    }

    /**
     * Tras commit MySQL: verifica recepmae + ctamov Anita y repara discrepancias en cola.
     */
    private function encolarVerificacionAnitaTrasConfirmacion(int $recepcionId): void
    {
        if ($recepcionId <= 0) {
            return;
        }

        if (! filter_var(
            config('recepcion_proveedor.anita_tras_confirmacion.habilitada', true),
            FILTER_VALIDATE_BOOLEAN
        )) {
            return;
        }

        DB::afterCommit(function () use ($recepcionId): void {
            RecepcionProveedorAnitaTrasConfirmacionJob::dispatch($recepcionId);
        });
    }

    /**
     * Vuelve a BORRADOR revirtiendo stock y asiento en ERP. No llama Anita.
     * Uso: COM borrada o inconsistente en Anita; numerador/replicación pendiente de corrección.
     */
    public function revertirConfirmacionSoloErp(int $id, ?string $motivo = null): Recepcion_Proveedor
    {
        $recepcion = $this->repository->find($id);

        if ($recepcion->estado !== RecepcionProveedorEstados::CONFIRMADA) {
            throw new \RuntimeException('Solo se puede revertir a borrador una recepción CONFIRMADA.');
        }

        $tieneDevoluciones = Recepcion_Proveedor::query()
            ->where('recepcion_referencia_id', $recepcion->id)
            ->where('estado', RecepcionProveedorEstados::CONFIRMADA)
            ->exists();

        if ($tieneDevoluciones) {
            throw new \RuntimeException('No se puede revertir: existen devoluciones confirmadas contra esta recepción.');
        }

        return DB::transaction(function () use ($recepcion, $motivo) {
            $this->assertPeriodoContableRecepcion(
                (int) $recepcion->empresa_id,
                (string) ($recepcion->fecha?->format('Y-m-d') ?? '')
            );

            $estadoAnterior = $recepcion->estado;

            $recepcion->recepcion_proveedor_articulos()->update(['articulo_movimiento_id' => null]);

            $movId = (int) ($recepcion->movimientostock_id ?? 0);
            if ($movId > 0) {
                // La recepción referencia el movimiento. Hay que soltar la FK antes de borrarlo.
                $recepcion->update(['movimientostock_id' => null]);
                $recepcion->movimientostock_id = null;
                $this->movimientoStockService->borraMovimientoStock($movId);
            }

            $asientoId = (int) ($recepcion->asiento_id ?? 0);
            if ($asientoId > 0) {
                $this->asientoService->anularAsiento($recepcion);
                $recepcion->update(['asiento_id' => null]);
                $recepcion->asiento_id = null;
            }

            $recepcion->update([
                'estado' => RecepcionProveedorEstados::BORRADOR,
                'movimientostock_id' => null,
                'asiento_id' => null,
            ]);

            $this->logEstado(
                $recepcion,
                $estadoAnterior,
                RecepcionProveedorEstados::BORRADOR,
                $motivo ?: 'Revertida a borrador (solo ERP, sin Anita)'
            );

            return $recepcion->fresh();
        });
    }

    public function eliminarBorrador(int $id): void
    {
        $recepcion = $this->repository->find($id);

        if ($recepcion->estado !== RecepcionProveedorEstados::BORRADOR) {
            throw new \RuntimeException('Solo se puede eliminar una recepción en BORRADOR.');
        }

        if (DB::table('comprobante_proveedor_recepcion')->where('recepcion_proveedor_id', $id)->exists()) {
            throw new \RuntimeException('No se puede eliminar: la recepción está vinculada a un comprobante de proveedor.');
        }

        DB::transaction(function () use ($recepcion) {
            $this->contratoValidacionAbonoService->eliminarDeRecepcion((int) $recepcion->id);
            foreach ($recepcion->recepcion_proveedor_archivos as $archivo) {
                RecepcionProveedorArchivoSupport::eliminarFisico($archivo);
            }

            $recepcion->delete();
        });
    }

    public function anular(int $id, ?string $motivo = null): Recepcion_Proveedor
    {
        $recepcion = $this->repository->find($id);

        throw new \RuntimeException(
            $recepcion->estado === RecepcionProveedorEstados::CONFIRMADA
                ? 'No se permite anular una recepción confirmada. Registre una devolución a proveedor.'
                : 'No se permite anular recepciones. Los borradores se eliminan desde la acción correspondiente.'
        );
    }

    /** @param array<string, mixed> $data */
    public function crearDevolucion(int $recepcionOrigenId, array $data): Recepcion_Proveedor
    {
        $origen = $this->repository->find($recepcionOrigenId);
        if ($origen->estado !== RecepcionProveedorEstados::CONFIRMADA) {
            throw new \RuntimeException('Solo se puede devolver contra una recepción confirmada.');
        }
        if ($origen->tipo !== Recepcion_Proveedor::TIPO_RECEPCION) {
            throw new \RuntimeException('Solo se puede devolver contra una recepción (COM), no contra otra devolución.');
        }

        RecepcionProveedorDevolucionDisponibleSupport::assertOrigenSinFacturasCargadas($origen);
        RecepcionProveedorDevolucionDisponibleSupport::assertOrigenTieneDisponible($origen);
        $this->validarCantidadesDevolucion($origen, $data['items'] ?? []);

        $data['tipo'] = Recepcion_Proveedor::TIPO_DEVOLUCION;
        $data['recepcion_referencia_id'] = $origen->id;
        $data['ordencompra_id'] = $origen->ordencompra_id;
        $data['empresa_id'] = $origen->empresa_id;
        $data['proveedor_id'] = $origen->proveedor_id;
        $data['centrocosto_id'] = $origen->centrocosto_id
            ?? RecepcionProveedorVisibilidadSupport::resolverCentrocostoCarga();
        $data['moneda_id'] = $origen->moneda_id;
        // Siempre fecha del día: no heredar la de la recepción origen (puede estar en período cerrado).
        $data['fecha'] = now()->toDateString();
        if (! isset($data['deposito_id']) && $origen->deposito_id) {
            $data['deposito_id'] = $origen->deposito_id;
        }

        // II de la recepción origen prorrateado por cigarrillos devueltos (asiento + recepmov).
        if (! isset($data['impuesto_interno']) || $data['impuesto_interno'] === '' || $data['impuesto_interno'] === null) {
            $iiDev = RecepcionProveedorImpuestoInternoSupport::calcularImpuestoInternoProporcionalDesdeOrigen(
                $origen,
                $data['items'] ?? []
            );
            if ($iiDev !== null) {
                $data['impuesto_interno'] = $iiDev;
            }
        }

        $devolucion = $this->guardar($data);

        return $this->confirmar($devolucion->id);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $data
     */
    private function resolverImpuestoInternoParaGuardar(
        string $tipo,
        array $items,
        array $data,
        ?int $recepcionReferenciaId,
        bool $requiereImpuestoInterno,
    ): ?float {
        $input = array_key_exists('impuesto_interno', $data) && $data['impuesto_interno'] !== '' && $data['impuesto_interno'] !== null
            ? (float) $data['impuesto_interno']
            : null;

        if (
            $tipo === Recepcion_Proveedor::TIPO_DEVOLUCION
            && $requiereImpuestoInterno
            && ($input === null || $input <= 0.000001)
            && $recepcionReferenciaId !== null
            && $recepcionReferenciaId > 0
        ) {
            $origen = Recepcion_Proveedor::query()
                ->with(['recepcion_proveedor_articulos.articulos'])
                ->find($recepcionReferenciaId);
            if ($origen instanceof Recepcion_Proveedor) {
                $input = RecepcionProveedorImpuestoInternoSupport::calcularImpuestoInternoProporcionalDesdeOrigen(
                    $origen,
                    $items
                );
            }
        }

        return RecepcionProveedorImpuestoInternoSupport::normalizarImpuestoInternoGuardado(
            $input,
            $requiereImpuestoInterno
        );
    }

    /** @param list<array<string, mixed>> $items */
    private function validarCantidadesDevolucion(
        Recepcion_Proveedor $origen,
        array $items,
        ?int $excluirRecepcionId = null
    ): void {
        RecepcionProveedorDevolucionDisponibleSupport::assertCantidadesDentroDisponible(
            RecepcionProveedorDevolucionDisponibleSupport::disponiblesDesdeOrigen($origen, $excluirRecepcionId),
            $items
        );
    }

    /**
     * Validación al confirmar DEP (cubre borradores o caminos que no pasaron por crearDevolucion).
     *
     * @param  list<array<string, mixed>>  $items
     */
    private function validarCantidadesDevolucionSobreReferencia(
        Recepcion_Proveedor $devolucion,
        array $items
    ): void {
        $origenId = (int) ($devolucion->recepcion_referencia_id ?? 0);
        if ($origenId <= 0) {
            throw new \RuntimeException('La devolución no tiene recepción de origen (COM).');
        }

        $origen = Recepcion_Proveedor::query()
            ->with('recepcion_proveedor_articulos')
            ->find($origenId);
        if (! $origen instanceof Recepcion_Proveedor) {
            throw new \RuntimeException('No se encontró la recepción de origen de la devolución.');
        }
        if ($origen->tipo !== Recepcion_Proveedor::TIPO_RECEPCION) {
            throw new \RuntimeException('La devolución debe referenciar una recepción (COM).');
        }
        if ($origen->estado !== RecepcionProveedorEstados::CONFIRMADA) {
            throw new \RuntimeException('Solo se puede devolver contra una recepción confirmada.');
        }

        RecepcionProveedorDevolucionDisponibleSupport::assertOrigenSinFacturasCargadas($origen);
        $this->validarCantidadesDevolucion($origen, $items, (int) $devolucion->id);
    }

    public function precargaDesdeOc(int $numeroOc, ?string $fechaRecepcion = null): array
    {
        return $this->ocResolver->resolverPorNumeroOc(
            $numeroOc,
            (int) (Auth::id() ?? 0),
            $fechaRecepcion
        );
    }

    /** @param list<array<string, mixed>> $items */
    private function procesarItems(
        Ordencompra $oc,
        array $items,
        bool $omitirFaltantes = false,
        ?int $depositoCabeceraId = null,
        bool $esDevolucion = false
    ): array {
        $items = array_values(array_filter(
            $items,
            static fn ($item): bool => is_array($item) && ! RecepcionProveedorArticuloExtraSupport::itemExtraVacio($item)
        ));

        if ($items === []) {
            throw new \RuntimeException('Debe cargar al menos un ítem.');
        }

        $empresaId = (int) $oc->empresa_id;
        $proveedorId = (int) $oc->proveedor_id;

        RecepcionProveedorDepositoSupport::reiniciarCache();

        if ($depositoCabeceraId !== null) {
            $this->validarDepositoAutorizado($depositoCabeceraId, $empresaId, 'Depósito general de entrada');
        }

        $articuloIds = array_values(array_unique(array_map(
            static fn (array $item): int => (int) ($item['articulo_id'] ?? 0),
            $items
        )));
        $articulos = Articulo::query()->whereIn('id', $articuloIds)->get()->keyBy('id');

        $depositoIds = [];
        if ($depositoCabeceraId !== null) {
            $depositoIds[] = $depositoCabeceraId;
        }
        foreach ($articulos as $articulo) {
            $depArt = (int) ($articulo->depositoentrega_id ?? 0);
            if ($depArt > 0) {
                $depositoIds[] = $depArt;
            }
        }
        $depositos = Depmae::query()
            ->whereIn('id', array_unique($depositoIds))
            ->paraUsuarioAutorizado()
            ->get()
            ->keyBy('id');

        foreach ($items as $idx => &$item) {
            $accion = RecepcionProveedorAccionLineaOc::resolver($item);
            $item['accion_linea_oc'] = $accion;
            $item['fl_cerrar_linea_oc'] = $accion === RecepcionProveedorAccionLineaOc::CERRAR;

            if ($accion === RecepcionProveedorAccionLineaOc::PENDIENTE) {
                continue;
            }

            $cantidad = (float) ($item['cantidad'] ?? 0);
            $cantRechazada = (float) ($item['cantidad_rechazada'] ?? 0);

            if ($accion === RecepcionProveedorAccionLineaOc::RECIBIR
                && $cantidad <= 0 && $cantRechazada <= 0) {
                throw new \RuntimeException('Línea '.($idx + 1).': indique cantidad recibida o rechazada.');
            }
            if ($cantRechazada > 0 && trim((string) ($item['motivorechazo'] ?? '')) === '') {
                throw new \RuntimeException('Línea '.($idx + 1).': indique motivo de rechazo.');
            }
            if ($cantidad < 0 || $cantRechazada < 0) {
                throw new \RuntimeException('Línea '.($idx + 1).': cantidades inválidas.');
            }

            $articuloId = (int) ($item['articulo_id'] ?? 0);
            $articulo = $articulos->get($articuloId);
            if ($articulo === null) {
                throw new \RuntimeException('Línea '.($idx + 1).': artículo inexistente.');
            }

            $depositoLineaId = RecepcionProveedorDepositoSupport::resolverDepositoLinea($depositoCabeceraId, $articulo);
            $usaDepositoArticulo = $depositoCabeceraId === null;

            $this->validarDepositoAutorizado($depositoLineaId, $empresaId, 'Línea '.($idx + 1));

            $deposito = $depositos->get($depositoLineaId);
            if ($deposito === null) {
                $deposito = Depmae::query()->find($depositoLineaId);
                if ($deposito === null) {
                    throw new \RuntimeException('Línea '.($idx + 1).': depósito destino inexistente.');
                }
                $depositos->put($depositoLineaId, $deposito);
            }

            $coefProveedor = RecepcionProveedorDepositoSupport::coeficienteProveedor($articuloId, $proveedorId);

            if ($accion === RecepcionProveedorAccionLineaOc::CERRAR
                && $cantidad <= 0.000001
                && $cantRechazada <= 0.000001) {
                $item['deposito_id'] = $depositoLineaId;
                $item['coeficiente_proveedor'] = $coefProveedor;
                $item['coeficienteconversion'] = $coefProveedor;
                $item['cantidad_stock'] = 0;
                $item['precio_stock'] = (float) ($item['precio'] ?? 0);
                $item['deposito_nombre'] = $deposito->nombre ?? '';
                $item['unidadmedida_id'] = (int) ($item['unidadmedida_id'] ?? $articulo->unidadmedida_id ?? 1) ?: 1;

                continue;
            }

            $conversion = RecepcionProveedorDepositoSupport::calcularConversionStock(
                $articulo,
                $deposito,
                $cantidad,
                (float) $item['precio'],
                $coefProveedor,
                $usaDepositoArticulo,
                $empresaId
            );

            $item['deposito_id'] = $depositoLineaId;
            $item['coeficiente_proveedor'] = $coefProveedor;
            $item['coeficienteconversion'] = $conversion['coeficienteconversion'];
            $item['cantidad_stock'] = $conversion['cantidad_stock'];
            $item['precio_stock'] = $conversion['precio_stock'];
            $pesoBulto = (float) ($item['peso_bulto'] ?? 0);
            if ($pesoBulto > 0 && empty($conversion['fl_conversion_formula'])) {
                $item['precio_stock'] = round(
                    (float) $item['precio'] * RecepcionProveedorConversionSupport::factorPesoBulto($pesoBulto),
                    6
                );
            }
            $item['fl_conversion_formula'] = $conversion['fl_conversion_formula'];
            $item['articulo_stock_id'] = $conversion['articulo_stock_id'];
            $item['articulo_stock_sku'] = $conversion['articulo_stock_sku'];
            $item['deposito_nombre'] = $deposito->nombre ?? '';
            $item['unidadmedida_id'] = (int) ($item['unidadmedida_id'] ?? $articulo->unidadmedida_id ?? 1) ?: 1;
        }
        unset($item);

        $accionables = array_values(array_filter(
            $items,
            static fn (array $item): bool => ! RecepcionProveedorAccionLineaOc::esPendiente($item)
        ));
        if ($accionables === []) {
            throw new \RuntimeException('Indique al menos una línea a recibir, rechazar o cerrar en la OC.');
        }

        $oc->loadMissing('ordencompra_articulos.articulos');

        return RecepcionProveedorDiferenciaSupport::analizar($oc, $items, $omitirFaltantes, $esDevolucion);
    }

    private function resolverDepositoCabecera(mixed $depositoId): ?int
    {
        $id = (int) $depositoId;

        return $id > 0 ? $id : null;
    }

    private function validarDepositoAutorizado(int $depositoId, int $empresaId, string $contexto): void
    {
        if (! RecepcionProveedorIntercompanySupport::puedeUsar()
            && ! Depmae::existeParaEmpresa($depositoId, $empresaId)) {
            throw new \RuntimeException("{$contexto}: depósito no autorizado para la empresa de la orden de compra.");
        }

        if (! Depmae::autorizadoParaUsuario($depositoId)) {
            throw new \RuntimeException("{$contexto}: no tiene permiso para operar sobre este depósito.");
        }
    }

    /** @param list<array<string, mixed>> $items */
    private function extraerComentariosPrecio(array $items): ?string
    {
        $comentarios = [];
        foreach ($items as $item) {
            $tieneDiffEstricta = ! empty($item['fl_precio_diferencia']);
            $coment = trim((string) ($item['comentario_precio'] ?? ''));
            if ($tieneDiffEstricta && $coment !== '') {
                $comentarios[] = $coment;
            }
        }

        return $comentarios !== [] ? implode("\n", $comentarios) : null;
    }

    /** @param list<array<string, mixed>> $items */
    /**
     * Pesos: 0 ó 1 se reemplaza por el dólar del día. Una tasa ya cargada se conserva.
     * No modifica cantidades ni precios.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function aplicarCotizacionParaGrabar(array $items, string $fecha): array
    {
        foreach ($items as $i => $item) {
            if (! is_array($item)) {
                continue;
            }
            $items[$i]['cotizacion'] = ComprobanteProveedorCotizacionSupport::cotizacionParaGrabar(
                (int) ($item['moneda_id'] ?? 1),
                $item['cotizacion'] ?? 1,
                $fecha
            );
        }

        return $items;
    }

    private function reemplazarItems(Recepcion_Proveedor $recepcion, array $items): void
    {
        Recepcion_Proveedor_Articulo::where('recepcion_proveedor_id', $recepcion->id)->delete();

        $penvpPorOcArticulo = $this->datosAnitaLineaPorOcArticuloIds($items);
        $items = RecepcionProveedorAnitaOrdenLineaSupport::normalizarPenvpOrdenEnItems($items, $penvpPorOcArticulo);

        $orden = 1;
        foreach ($items as $item) {
            if (RecepcionProveedorAccionLineaOc::esPendiente($item)) {
                $explicito = strtoupper(trim((string) ($item['accion_linea_oc'] ?? '')));
                $ocArtId = (int) ($item['ordencompra_articulo_id'] ?? 0);
                $tipoLinea = (string) ($item['tipo_linea'] ?? RecepcionProveedorDiferenciaSupport::TIPO_OC);
                if ($explicito === RecepcionProveedorAccionLineaOc::PENDIENTE
                    && $ocArtId > 0
                    && $tipoLinea !== RecepcionProveedorDiferenciaSupport::TIPO_EXTRA) {
                    $this->crearLineaMarcadorPendienteOc($recepcion, $item, $orden, $penvpPorOcArticulo);
                    $orden++;
                }

                continue;
            }

            $cantidad = (float) ($item['cantidad'] ?? 0);
            $cantRechazada = (float) ($item['cantidad_rechazada'] ?? 0);
            $cerrarLinea = ! empty($item['fl_cerrar_linea_oc']);
            if ($cantidad <= 0 && $cantRechazada <= 0 && ! $cerrarLinea) {
                continue;
            }

            $ocArtId = (int) ($item['ordencompra_articulo_id'] ?? 0);
            $datosOc = is_array($penvpPorOcArticulo[$ocArtId] ?? null)
                ? $penvpPorOcArticulo[$ocArtId]
                : ['penvp_orden' => (int) ($penvpPorOcArticulo[$ocArtId] ?? 0), 'penvp_nro_interno' => 0];
            $penvpOrden = (int) ($item['penvp_orden'] ?? 0);
            if ($penvpOrden <= 0 && $ocArtId > 0) {
                $penvpOrden = (int) ($datosOc['penvp_orden'] ?? 0);
            }
            if ($penvpOrden <= 0) {
                $penvpOrden = $orden;
            }
            $penvpNroInterno = (int) ($item['penvp_nro_interno'] ?? 0);
            if ($penvpNroInterno <= 0 && $ocArtId > 0) {
                $penvpNroInterno = (int) ($datosOc['penvp_nro_interno'] ?? 0);
            }

            $ccId = $this->centrocostoIdItemOError($item, $orden);
            [$colorId, $talleId] = $this->colorTalleDesdeItem($item);

            Recepcion_Proveedor_Articulo::create([
                'recepcion_proveedor_id' => $recepcion->id,
                'ordencompra_articulo_id' => $item['ordencompra_articulo_id'] ?? null,
                'ordencompra_articulo_sustituido_id' => $item['ordencompra_articulo_sustituido_id'] ?? null,
                'tipo_linea' => $item['tipo_linea'] ?? RecepcionProveedorDiferenciaSupport::TIPO_OC,
                'orden' => $orden,
                'penvp_orden' => $penvpOrden,
                'penvp_nro_interno' => $penvpNroInterno > 0 ? $penvpNroInterno : null,
                'articulo_id' => $item['articulo_id'],
                'color_id' => $colorId,
                'talle_id' => $talleId,
                'articulo_stock_id' => $item['articulo_stock_id'] ?? null,
                'cantidad' => $cantidad,
                'cantidad_oc' => $item['cantidad_oc'] ?? null,
                'cantidad_stock' => $item['cantidad_stock'] ?? $cantidad,
                'cantidad_rechazada' => $cantRechazada,
                'unidadmedida_id' => $item['unidadmedida_id'] ?? 1,
                'coeficienteconversion' => $item['coeficienteconversion'] ?? 1,
                'precio' => $item['precio'],
                'precio_ordencompra' => $item['precio_ordencompra'] ?? $item['precio'],
                'precio_solicitado' => $item['precio_solicitado'] ?? null,
                'precio_stock' => $item['precio_stock'] ?? $item['precio'],
                'fl_precio_diferencia' => ! empty($item['fl_precio_diferencia']),
                'fl_cantidad_diferencia' => ! empty($item['fl_cantidad_diferencia']),
                'fl_articulo_distinto' => ! empty($item['fl_articulo_distinto']),
                'fl_cerrar_linea_oc' => ! empty($item['fl_cerrar_linea_oc']),
                'comentario_precio' => $item['comentario_precio'] ?? null,
                'comentario_diferencia' => $item['comentario_diferencia'] ?? null,
                'precio_lista_proveedor' => $item['precio_lista_proveedor'] ?? null,
                'moneda_id' => $item['moneda_id'],
                'cotizacion' => $item['cotizacion'] ?? 1,
                'descuento' => $item['descuento'] ?? 0,
                'deposito_id' => $item['deposito_id'],
                'detalle' => $item['detalle'] ?? null,
                'motivorechazo' => $item['motivorechazo'] ?? null,
                'estado' => RecepcionProveedorLineaEstados::resolverDesdeCantidades($item),
                'impuesto_id' => $item['impuesto_id'] ?? null,
                'incluyeimpuesto' => 'N',
                'centrocosto_id' => $ccId,
                'lote_id' => $item['lote_id'] ?? null,
            ] + $this->datosLoteProveedor($item) + $this->datosPesoBulto($item));
            $orden++;
        }
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{lote_proveedor: ?string, fecha_vto: ?string}
     */
    private function datosLoteProveedor(array $item): array
    {
        if (! Schema::hasColumn('recepcion_proveedor_articulo', 'lote_proveedor')) {
            return [];
        }

        $lote = RecepcionProveedorAnitaLoteSupport::loteTexto($item['lote_proveedor'] ?? '');
        $fecha = trim((string) ($item['fecha_vto'] ?? ''));
        if ($fecha !== '' && RecepcionProveedorAnitaLoteSupport::fechaAnita($fecha) <= 0) {
            $fecha = '';
        }

        return [
            'lote_proveedor' => $lote !== '' ? $lote : null,
            'fecha_vto' => $fecha !== '' ? substr($fecha, 0, 10) : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{peso_bulto?: float|null}
     */
    private function datosPesoBulto(array $item): array
    {
        if (! \App\Support\Configuracion\EntornoEmpresaSupport::esElBierzo()) {
            return [];
        }
        if (! Schema::hasColumn('recepcion_proveedor_articulo', 'peso_bulto')) {
            return [];
        }

        $peso = (float) str_replace(',', '.', trim((string) ($item['peso_bulto'] ?? '')));

        return [
            'peso_bulto' => $peso > 0 ? round($peso, 6) : null,
        ];
    }

    /** @param array<string, mixed> $item */
    private function centrocostoIdItemOError(array $item, int $orden): int
    {
        $ccId = (int) ($item['centrocosto_id'] ?? 0);
        if ($ccId <= 0) {
            throw new \RuntimeException(
                'Línea '.$orden.': falta centro de costo destino. Vuelva a cargar la orden de compra.'
            );
        }

        return $ccId;
    }

    /**
     * Persiste en borrador que el usuario declaró la línea OC como pendiente (sin cantidad en este remito).
     *
     * @param  array<string, mixed>  $item
     * @param  array<int, array{penvp_orden: int, penvp_nro_interno: int}>  $penvpPorOcArticulo
     */
    private function crearLineaMarcadorPendienteOc(
        Recepcion_Proveedor $recepcion,
        array $item,
        int $orden,
        array $penvpPorOcArticulo
    ): void {
        $ocArtId = (int) ($item['ordencompra_articulo_id'] ?? 0);
        $datosOc = is_array($penvpPorOcArticulo[$ocArtId] ?? null)
            ? $penvpPorOcArticulo[$ocArtId]
            : ['penvp_orden' => (int) ($penvpPorOcArticulo[$ocArtId] ?? 0), 'penvp_nro_interno' => 0];
        $penvpOrden = (int) ($item['penvp_orden'] ?? 0);
        if ($penvpOrden <= 0 && $ocArtId > 0) {
            $penvpOrden = (int) ($datosOc['penvp_orden'] ?? 0);
        }
        if ($penvpOrden <= 0) {
            $penvpOrden = $orden;
        }
        $penvpNroInterno = (int) ($item['penvp_nro_interno'] ?? 0);
        if ($penvpNroInterno <= 0 && $ocArtId > 0) {
            $penvpNroInterno = (int) ($datosOc['penvp_nro_interno'] ?? 0);
        }

        [$colorId, $talleId] = $this->colorTalleDesdeItem($item);

        Recepcion_Proveedor_Articulo::create([
            'recepcion_proveedor_id' => $recepcion->id,
            'ordencompra_articulo_id' => $ocArtId,
            'ordencompra_articulo_sustituido_id' => null,
            'tipo_linea' => RecepcionProveedorDiferenciaSupport::TIPO_OC,
            'orden' => $orden,
            'penvp_orden' => $penvpOrden,
            'penvp_nro_interno' => $penvpNroInterno > 0 ? $penvpNroInterno : null,
            'articulo_id' => (int) ($item['articulo_id'] ?? 0),
            'color_id' => $colorId,
            'talle_id' => $talleId,
            'articulo_stock_id' => $item['articulo_stock_id'] ?? null,
            'cantidad' => 0,
            'cantidad_oc' => $item['cantidad_oc'] ?? null,
            'cantidad_stock' => 0,
            'cantidad_rechazada' => 0,
            'unidadmedida_id' => (int) ($item['unidadmedida_id'] ?? 1) ?: 1,
            'coeficienteconversion' => (float) ($item['coeficienteconversion'] ?? 1) ?: 1,
            'precio' => (float) ($item['precio'] ?? 0),
            'precio_ordencompra' => $item['precio_ordencompra'] ?? ($item['precio'] ?? 0),
            'precio_stock' => (float) ($item['precio'] ?? 0),
            'fl_precio_diferencia' => false,
            'fl_cantidad_diferencia' => false,
            'fl_articulo_distinto' => false,
            'fl_cerrar_linea_oc' => false,
            'comentario_precio' => null,
            'comentario_diferencia' => null,
            'precio_lista_proveedor' => $item['precio_lista_proveedor'] ?? null,
            'moneda_id' => (int) ($item['moneda_id'] ?? 1) ?: 1,
            'cotizacion' => (float) ($item['cotizacion'] ?? 1) ?: 1,
            'descuento' => (float) ($item['descuento'] ?? 0),
            'deposito_id' => (int) ($item['deposito_id'] ?? 0),
            'detalle' => $item['detalle'] ?? null,
            'motivorechazo' => null,
            'estado' => RecepcionProveedorLineaEstados::resolverDesdeCantidades($item),
            'impuesto_id' => $item['impuesto_id'] ?? null,
            'incluyeimpuesto' => 'N',
            'centrocosto_id' => $this->centrocostoIdItemOError($item, $orden),
            'lote_id' => null,
        ] + $this->datosLoteProveedor($item) + $this->datosPesoBulto($item));
    }

    /** @param array<string, mixed> $item
     * @return array{0: int|null, 1: int|null}
     */
    private function colorTalleDesdeItem(array $item): array
    {
        $colorId = (int) ($item['color_id'] ?? 0);
        $talleId = (int) ($item['talle_id'] ?? 0);

        return ArticuloStockColorTalleSupport::valoresMovimiento(
            $colorId > 0 ? $colorId : null,
            $talleId > 0 ? $talleId : null,
        );
    }

    /** @param list<array<string, mixed>> $items */
    private function validarExclusividadColorTalleItems(array $items): void
    {
        $articulosId = [];
        $coloresId = [];
        $tallesId = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            if ((float) ($item['cantidad'] ?? 0) <= 0.000001) {
                continue;
            }
            $articuloId = (int) ($item['articulo_id'] ?? 0);
            if ($articuloId <= 0) {
                continue;
            }
            $articulosId[] = $articuloId;
            $coloresId[] = (int) ($item['color_id'] ?? 0) ?: null;
            $tallesId[] = (int) ($item['talle_id'] ?? 0) ?: null;
        }

        MovimientoStockColorTalleExclusividadSupport::validarLineas($articulosId, $coloresId, $tallesId);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<int, array{penvp_orden: int, penvp_nro_interno: int}>
     */
    private function datosAnitaLineaPorOcArticuloIds(array $items): array
    {
        $ids = [];
        foreach ($items as $item) {
            $id = (int) ($item['ordencompra_articulo_id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
            $sust = (int) ($item['ordencompra_articulo_sustituido_id'] ?? 0);
            if ($sust > 0) {
                $ids[] = $sust;
            }
        }

        if ($ids === []) {
            return [];
        }

        $out = [];
        foreach (Ordencompra_Articulo::query()->whereIn('id', array_unique($ids))->get(['id', 'penvp_orden', 'penvp_nro_interno']) as $row) {
            $out[(int) $row->id] = [
                'penvp_orden' => (int) ($row->penvp_orden ?? 0),
                'penvp_nro_interno' => (int) ($row->penvp_nro_interno ?? 0),
            ];
        }

        return $out;
    }

    private function generarMovimientoStock(Recepcion_Proveedor $recepcion): int
    {
        $abrev = $recepcion->tipo === Recepcion_Proveedor::TIPO_DEVOLUCION ? 'RCDEV' : 'RCING';
        $tipoStock = Tipotransaccion_Stock::where('abreviatura', $abrev)->first();
        if (! $tipoStock) {
            throw new \RuntimeException("Tipo transacción stock {$abrev} no configurado.");
        }

        $signoDb = (int) $tipoStock->getRawOriginal('signo');
        $concepto = $recepcion->tipo === Recepcion_Proveedor::TIPO_DEVOLUCION
            ? 'Devolución a proveedor '.$recepcion->numerorecepcion
            : 'Recepción proveedor '.$recepcion->numerorecepcion;

        $mov = MovimientoStock::create([
            'fecha' => $recepcion->fecha->format('Y-m-d'),
            'fechajornada' => $recepcion->fecha->format('Y-m-d'),
            'tipotransaccion_stock_id' => $tipoStock->id,
            'codigo' => substr($recepcion->numerorecepcion, 0, 10),
            'leyenda' => $concepto,
            'estado' => 'A',
            'usuario_id' => Auth::id(),
        ]);

        $sinStock = TipoarticuloMueveStockSupport::articulosSinStock(
            $recepcion->recepcion_proveedor_articulos
                ->map(static fn ($linea): int => (int) ($linea->articulo_stock_id ?: $linea->articulo_id))
                ->all()
        );

        foreach ($recepcion->recepcion_proveedor_articulos as $linea) {
            $cantidad = (float) $linea->cantidad;
            if ($cantidad <= 0.000001) {
                continue;
            }
            // Un servicio se recibe y se contabiliza, pero no es mercadería del depósito.
            if (isset($sinStock[(int) ($linea->articulo_stock_id ?: $linea->articulo_id)])) {
                continue;
            }

            $cantidadStock = (float) ($linea->cantidad_stock ?: $cantidad);
            $cantidadFirmada = ArticuloMovimientoCantidadSignoSupport::cantidadFirmadaSignoStock(
                $cantidadStock,
                $signoDb
            );

            $precioMovimiento = (float) ($linea->precio_stock ?? 0);
            if ($precioMovimiento <= 0) {
                $precioMovimiento = (float) $linea->precio;
            }

            $articuloMovimientoId = (int) ($linea->articulo_stock_id ?? 0) > 0
                ? (int) $linea->articulo_stock_id
                : (int) $linea->articulo_id;

            [$colorMov, $talleMov] = ArticuloStockColorTalleSupport::valoresMovimiento(
                $linea->color_id ? (int) $linea->color_id : null,
                $linea->talle_id ? (int) $linea->talle_id : null,
            );

            $am = Articulo_Movimiento::create([
                'fecha' => $recepcion->fecha->format('Y-m-d'),
                'fechajornada' => $recepcion->fecha->format('Y-m-d'),
                'tipotransaccion_stock_id' => $tipoStock->id,
                'movimientostock_id' => $mov->id,
                'articulo_id' => $articuloMovimientoId,
                'color_id' => $colorMov,
                'talle_id' => $talleMov,
                'concepto' => $concepto,
                'cantidad' => $cantidadFirmada,
                'precio' => $precioMovimiento,
                'costo' => $precioMovimiento,
                'descuento' => $linea->descuento,
                'moneda_id' => $linea->moneda_id,
                'incluyeimpuesto' => 'N',
                'deposito_id' => $linea->deposito_id,
                'lote' => 0,
            ]);

            $linea->update(['articulo_movimiento_id' => $am->id]);
        }

        return (int) $mov->id;
    }

    private function recepcionTienePartesUnicas(Recepcion_Proveedor $recepcion): bool
    {
        $recepcion->loadMissing('recepcion_proveedor_articulos.articulos');

        foreach ($recepcion->recepcion_proveedor_articulos as $linea) {
            if ((float) $linea->cantidad <= 0) {
                continue;
            }
            if (RecepcionProveedorParteUnicaSupport::articuloManejaParteUnica($linea->articulos)) {
                return true;
            }
        }

        return false;
    }

    private function aplicarCierreLineasOcEnErp(Recepcion_Proveedor $recepcion): void
    {
        $recepcion->loadMissing('recepcion_proveedor_articulos');

        foreach ($recepcion->recepcion_proveedor_articulos as $linea) {
            if (! (bool) ($linea->fl_cerrar_linea_oc ?? false)) {
                continue;
            }

            $ocArtId = (int) ($linea->ordencompra_articulo_id ?? 0);
            if ($ocArtId <= 0) {
                $ocArtId = (int) ($linea->ordencompra_articulo_sustituido_id ?? 0);
            }
            if ($ocArtId <= 0) {
                continue;
            }

            Ordencompra_Articulo::query()
                ->whereKey($ocArtId)
                ->update(['estado_linea_oc' => OrdencompraLineaEstados::CERRADA]);
        }
    }

    /** Avisos por email/módulo: post-commit; no deben revertir confirmación si fallan. */
    private function enviarAvisosConfirmacion(Recepcion_Proveedor $recepcion): void
    {
        $recepcion->loadMissing(['recepcion_proveedor_articulos', 'ordencompras']);

        // Un correo por destinatario con todas sus novedades, en vez de hasta diez por recepción.
        // Si el consolidado está apagado o falla, sigue el camino histórico por novedad.
        if (app(RecepcionProveedorAvisoConfirmacionConsolidadoService::class)->enviar($recepcion)) {
            return;
        }

        if ($recepcion->fl_precio_diferencia
            || RecepcionProveedorDiferenciaSupport::recepcionTieneDiferenciaPrecioEstricta($recepcion)) {
            $this->moduloAvisoService->enviar('stock', 'recepcion_proveedor_precio_diferencia', $recepcion->id);
        }
        if ($recepcion->fl_diferencia_cantidad) {
            $this->moduloAvisoService->enviar('stock', 'recepcion_proveedor_cantidad_diferencia', $recepcion->id);
        }
        if ($recepcion->fl_articulo_extra) {
            $this->moduloAvisoService->enviar('stock', 'recepcion_proveedor_articulo_extra', $recepcion->id);
        }
        if ($recepcion->fl_faltante_oc) {
            $this->moduloAvisoService->enviar('stock', 'recepcion_proveedor_faltante_oc', $recepcion->id);
        }
        if ($recepcion->fl_laboratorio) {
            $this->moduloAvisoService->enviar('stock', 'recepcion_proveedor_laboratorio', $recepcion->id);
        }
        if ($recepcion->fl_linea_rechazada) {
            $this->moduloAvisoService->enviar('stock', 'recepcion_proveedor_linea_rechazada', $recepcion->id);
        }
        if ($this->recepcionTienePartesUnicas($recepcion)) {
            $this->moduloAvisoService->enviar('stock', 'recepcion_proveedor_parte_unica', $recepcion->id);
        }
        if ($recepcion->tipo === Recepcion_Proveedor::TIPO_RECEPCION) {
            $this->moduloAvisoService->enviar('stock', 'recepcion_proveedor_ingresada', $recepcion->id);
            $this->moduloAvisoService->enviar('stock', 'recepcion_proveedor_encuesta', $recepcion->id);
        }

        // Event bus: suscripciones extra + motor de reglas (contexto rico para IF monto/tipo).
        try {
            $monto = 0.0;
            if ($recepcion->relationLoaded('recepcion_proveedor_articulos')) {
                $lineas = $recepcion->recepcion_proveedor_articulos;
            } else {
                $lineas = $recepcion->recepcion_proveedor_articulos()->get(['cantidad', 'precio']);
            }
            foreach ($lineas as $lin) {
                $monto += (float) ($lin->cantidad ?? 0) * (float) ($lin->precio ?? 0);
            }
            app(\App\Services\Configuracion\ModuloAvisoEventBus::class)->emit('stock.recepcion.confirmada', [
                'entity_id' => (int) $recepcion->id,
                'empresa_id' => (int) ($recepcion->empresa_id ?? 0),
                'moneda_id' => (int) ($recepcion->moneda_id ?? 0) ?: null,
                'monto' => round($monto, 2),
                'tipo' => (string) ($recepcion->tipo ?? ''),
                'proveedor_id' => (int) ($recepcion->proveedor_id ?? 0) ?: null,
                'centrocosto_id' => (int) ($recepcion->centrocosto_id ?? 0) ?: null,
                'url' => url('stock/recepcion-proveedor/'.$recepcion->id.'/editar'),
            ]);
        } catch (\Throwable) {
        }
    }

    private function assertPeriodoContableRecepcion(int $empresaId, string $fecha): void
    {
        if ($empresaId <= 0 || $fecha === '') {
            return;
        }

        PeriodoContableCierreSupport::assertOperacionPermitida(
            $empresaId,
            $fecha,
            PeriodoContableCierreSupport::ALCANCE_RECEPCION_PROVEEDOR
        );
    }

    private function logEstado(
        Recepcion_Proveedor $recepcion,
        ?string $estadoAnterior,
        string $estadoNuevo,
        string $observacion
    ): void {
        Recepcion_Proveedor_Estado::create([
            'recepcion_proveedor_id' => $recepcion->id,
            'estado' => $estadoNuevo,
            'fecha' => now(),
            'usuario_id' => Auth::id(),
            'observacion' => $observacion,
        ]);
    }

}
