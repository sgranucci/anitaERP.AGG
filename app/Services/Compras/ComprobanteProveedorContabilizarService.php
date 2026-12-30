<?php

namespace App\Services\Compras;

use App\Jobs\Compras\ComprobanteProveedorAnitaSyncJob;
use App\Models\Compras\Comprobante_Proveedor;
use App\Models\Compras\Comprobante_Proveedor_Concepto;
use App\Models\Compras\Comprobante_Proveedor_Estado;
use App\Models\Contable\Asiento;
use App\Models\Contable\Asiento_Movimiento;
use App\Models\Compras\Concepto_Ivacompra;
use App\Models\Compras\Ordencompra;
use App\Models\Compras\Proveedor_Cuentacorriente;
use App\Repositories\Contable\AsientoRepositoryInterface;
use App\Support\Compras\ComprobanteProveedorAnitaBridgeGate;
use App\Support\Compras\ComprobanteProveedorAnitaSyncEstado;
use App\Support\Compras\ComprobanteProveedorUnicidadSupport;
use App\Support\Compras\ComprobanteProveedorAsientoPreviewSupport;
use App\Support\Compras\ComprobanteProveedorConceptoCcRepetidoSupport;
use App\Support\Compras\ComprobanteProveedorConceptogastoResolverSupport;
use App\Support\Compras\ComprobanteProveedorCondicionPagoNcNdSupport;
use App\Support\Compras\ComprobanteProveedorCuotasTotalSupport;
use App\Support\Compras\ComprobanteProveedorEscrituraLock;
use App\Support\Compras\ComprobanteProveedorEstados;
use App\Support\Compras\ComprobanteProveedorFechaContableSupport;
use App\Support\Compras\ComprobanteProveedorIngresoEgresoEdicionSupport;
use App\Support\Compras\ComprobanteProveedorLegajoRetornoCxpSupport;
use App\Support\Compras\ComprobanteProveedorNetoCuentaIvaSupport;
use App\Support\Compras\ComprobanteProveedorPagoSupport;
use App\Support\Compras\ComprobanteProveedorPrecargaTotalSupport;
use App\Support\Compras\ComprobanteProveedorToleranciaImporteSupport;
use App\Support\Compras\OrdencompraEnvioCuentasAPagarGateSupport;
use App\Support\Compras\ProveedorSuspendidoOperacionSupport;
use App\Support\Compras\TipotransaccionCompraAsientoSupport;
use App\Support\Compras\PrecargaProveedor\PrecargaProveedorConceptosTipoImputadoSupport;
use App\Support\Compras\PrecargaProveedor\PrecargaProveedorIvaLineasDesdeOcSupport;
use App\Support\Compras\PrecargaProveedor\PrecargaProveedorProrrateoMultiCcSupport;
use App\Support\Contable\AsientoEloquentDeleteSupport;
use App\Support\Database\EloquentAuditDeleteSupport;
use App\Support\Database\TransaccionServidorSupport;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class ComprobanteProveedorContabilizarService
{
    /** @var list<string> */
    private const ESTADOS_PERMITIDOS = [
        ComprobanteProveedorEstados::BORRADOR,
        ComprobanteProveedorEstados::PENDIENTE_REVISION,
        ComprobanteProveedorEstados::PENDIENTE_APROBACION,
        ComprobanteProveedorEstados::PENDIENTE_DIFERENCIA,
        ComprobanteProveedorEstados::APROBADO,
    ];

    public function __construct(
        private ComprobanteProveedorAsientoService $asientoService,
        private ComprobanteProveedorCuentacorrienteService $cuentacorrienteService,
        private ComprobanteProveedorAnitaSyncService $anitaSyncService,
        private ComprobanteProveedorBloqueoPagoService $bloqueoPago,
        private AsientoRepositoryInterface $asientoRepository,
    ) {}

    /**
     * Camino único ERP → Anita tras asentar: compra/concmov/promov/aplicped + ctamov.
     * Lo usan el contabilizar en línea, la cola y el barrido.
     *
     * @param  array<string, mixed>|null  $payloadAnita  Si viene null se arma desde el asiento ERP.
     * @return array{anita_nro_interno: int}
     */
    public function sincronizarAnitaTrasContabilizado(
        Comprobante_Proveedor $comprobante,
        ?array $payloadAnita = null,
    ): array {
        if (! $this->anitaEscrituraHabilitada()) {
            throw new RuntimeException('Escritura Anita apagada.');
        }

        if ((string) ($comprobante->estado ?? '') !== ComprobanteProveedorEstados::CONTABILIZADO) {
            throw new RuntimeException('El comprobante no está contabilizado.');
        }

        // Limpia ctamov huérfanos de intentos previos (mismo patrón que la grabación en línea).
        $this->asientoService->eliminarCtamovAnitaDeComprobante($comprobante);

        $paraAnita = $comprobante->fresh([
            'comprobante_proveedor_conceptos.concepto_ivacompras',
            'comprobante_proveedor_cuotas',
            'empresas', 'proveedores.condicionivas', 'proveedores.provincias',
            'proveedor_condicioniva_eventual', 'condicionpagos',
            'tipotransaccion_compras', 'monedas', 'ordencompras',
        ]);
        if ($paraAnita === null) {
            throw new RuntimeException('Comprobante de proveedor inexistente al sincronizar Anita.');
        }

        if ((int) ($paraAnita->anita_nro_interno ?? 0) > 0) {
            $this->anitaSyncService->syncUpdate($paraAnita);
        } else {
            $this->anitaSyncService->syncCreate($paraAnita);
        }

        $anitaNroInterno = (int) ($paraAnita->fresh()->anita_nro_interno ?? 0);
        if ($anitaNroInterno <= 0) {
            throw new RuntimeException('Anita no devolvió nro interno para el comprobante '.$comprobante->id.'.');
        }

        $payload = $payloadAnita;
        if ($payload === null) {
            $payload = $this->payloadAnitaDesdeAsientoErp($comprobante);
        }

        $this->asientoService->sincronizarCtamovAnita($comprobante->fresh() ?? $comprobante, $payload);

        $comprobante->refresh();
        $comprobante->forceFill([
            'anita_nro_interno' => $anitaNroInterno,
            'anita_sync_estado' => ComprobanteProveedorAnitaSyncEstado::SYNC_OK,
            'anita_sync_error' => null,
            'anita_sync_at' => now(),
        ])->save();

        return ['anita_nro_interno' => $anitaNroInterno];
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadAnitaDesdeAsientoErp(Comprobante_Proveedor $comprobante): array
    {
        $asientoId = (int) ($comprobante->asiento_id ?? 0);
        if ($asientoId <= 0) {
            throw new RuntimeException('La factura '.$comprobante->id.' no tiene asiento para ctamov.');
        }

        $asiento = Asiento::query()->with('asiento_movimientos')->find($asientoId);
        if ($asiento === null) {
            throw new RuntimeException('La factura '.$comprobante->id.' no tiene asiento para ctamov.');
        }

        return $this->asientoRepository->armarPayloadAnitaDesdeModelo($asiento);
    }

    private function assertEstadoPermiteContabilizar(Comprobante_Proveedor $comprobante): void
    {
        if ($comprobante->estado === ComprobanteProveedorEstados::CONTABILIZADO) {
            throw new RuntimeException('El comprobante ya está contabilizado.');
        }

        if (! in_array($comprobante->estado, self::ESTADOS_PERMITIDOS, true)) {
            throw new RuntimeException('No se puede contabilizar en estado «'.$comprobante->estado.'».');
        }
    }

    /**
     * Último control antes de asentar: la COM asignada puede haber cambiado, haberla consumido otra
     * factura, o venir de un borrador donde la diferencia de importe solo dejó un aviso
     * ("Revise la COM asignada antes de contabilizar") que nadie hacía cumplir.
     *
     * Usa el verdicto sin efectos a propósito: validarYAplicar reescribe cotizaciones de la recepción
     * y puede devolver el legajo a COMPRAS, efectos que no corresponden a un control de lectura.
     */
    private function assertComAsignadaSigueValida(Comprobante_Proveedor $comprobante): void
    {
        $recepcionIds = $comprobante->comprobante_proveedor_recepciones()
            ->pluck('recepcion_proveedor_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        if ($recepcionIds === []) {
            return;
        }

        $detalle = app(ComprobanteProveedorControlesLegajoService::class)
            ->detalleDiferenciaImporteDeComprobante($comprobante, $recepcionIds);
        if ($detalle === null) {
            return;
        }

        // Con política SAP la diferencia no frena el asiento: se contabiliza y se retiene el pago.
        $oc = $comprobante->ordencompras ?? null;
        if ($oc !== null && ComprobanteProveedorToleranciaImporteSupport::bloqueaPagoEnLugarDeDevolver($oc)) {
            $this->bloqueoPago->bloquearPorControlAutomatico($comprobante, $detalle);

            return;
        }

        throw new RuntimeException(
            'No se puede contabilizar: '.$detalle
            .' Corrija la COM asignada en el legajo y vuelva a intentar.'
        );
    }

    /**
     * El IVA va a la cuenta del concepto: un concepto de otro tipo (311/503 en una FNS)
     * contabiliza crédito fiscal donde corresponde IVA no computable.
     */
    private function assertIvaDelTipo(Comprobante_Proveedor $comprobante): void
    {
        $tipoId = (int) ($comprobante->tipotransaccion_compra_id ?? 0);
        $ids = $comprobante->comprobante_proveedor_conceptos()
            ->where(function ($q) {
                $q->where('monto', '>', 0.0001)->orWhere('monto', '<', -0.0001);
            })
            ->pluck('concepto_ivacompra_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $abrev = PrecargaProveedorConceptosTipoImputadoSupport::abreviaturaTipo($tipoId);
        $fuera = PrecargaProveedorConceptosTipoImputadoSupport::ivaFueraDelTipo($ids, $tipoId, $abrev);
        if ($fuera->isEmpty()) {
            return;
        }

        throw new RuntimeException(
            ComprobanteProveedorPersistenciaService::mensajeIvaFueraDelTipo($fuera, $abrev)
            .' Abra el comprobante y vuelva a grabarlo: los conceptos con equivalente único se cambian solos.'
        );
    }

    /**
     * Tipos P (FPB/…): si la OC exige varios finos y el IVA quedó en un solo Indirecto
     * (típico alta LEGAJO), reparte antes de asentar.
     */
    private function alinearIvaProrrateoDesdeOcSiCorresponde(Comprobante_Proveedor $comprobante): void
    {
        $comprobante->loadMissing([
            'tipotransaccion_compras:id,abreviatura',
            'ordencompras.ordencompra_articulos.centrocostos_destino:id,codigo,tipoiva',
            'ordencompras.centrocostos:id,codigo,tipoiva',
            'comprobante_proveedor_conceptos.concepto_ivacompras',
        ]);

        $abrev = strtoupper(trim((string) ($comprobante->tipotransaccion_compras?->abreviatura ?? '')));
        if (! PrecargaProveedorProrrateoMultiCcSupport::esTipoProrrateado($abrev)) {
            return;
        }
        $oc = $comprobante->ordencompras;
        if ($oc === null) {
            return;
        }

        $lineas = [];
        foreach ($comprobante->comprobante_proveedor_conceptos as $c) {
            $ci = $c->concepto_ivacompras;
            if (! $ci) {
                continue;
            }
            $lineas[] = [
                'concepto_ivacompra_id' => (int) $ci->id,
                'codigo_concepto_anita' => (int) $ci->codigo,
                'monto' => round((float) $c->monto, 2),
                'centrocosto_id' => ((int) ($c->centrocosto_id ?? 0)) ?: null,
            ];
        }

        $corr = app(PrecargaProveedorIvaLineasDesdeOcSupport::class)->corregir($lineas, $oc, $abrev);
        if (! $corr['cambio']) {
            return;
        }

        $empresaId = (int) ($comprobante->empresa_id ?? 0);
        $idsI = [];
        foreach ($comprobante->comprobante_proveedor_conceptos as $c) {
            $ci = $c->concepto_ivacompras;
            if ($ci && strtoupper(trim((string) $ci->tipoconcepto)) === 'I') {
                $idsI[] = (int) $ci->id;
            }
        }
        $idsI = array_values(array_unique($idsI));
        if ($idsI !== []) {
            EloquentAuditDeleteSupport::each(
                Comprobante_Proveedor_Concepto::query()
                    ->where('comprobante_proveedor_id', $comprobante->id)
                    ->whereIn('concepto_ivacompra_id', $idsI)
            );
        }

        $orden = (int) Comprobante_Proveedor_Concepto::query()
            ->where('comprobante_proveedor_id', $comprobante->id)
            ->max('orden');

        $conceptosNuevos = Concepto_Ivacompra::query()
            ->whereIn('id', array_values(array_unique(array_map(
                static fn (array $l): int => (int) ($l['concepto_ivacompra_id'] ?? 0),
                $corr['lineas']
            ))))
            ->get()
            ->keyBy('id');

        foreach ($corr['lineas'] as $l) {
            $conceptoId = (int) ($l['concepto_ivacompra_id'] ?? 0);
            $concepto = $conceptosNuevos->get($conceptoId);
            if (! $concepto || strtoupper(trim((string) $concepto->tipoconcepto)) !== 'I') {
                continue;
            }
            $monto = round((float) ($l['monto'] ?? 0), 2);
            if (abs($monto) < 0.0001) {
                continue;
            }
            $orden++;
            Comprobante_Proveedor_Concepto::query()->create([
                'comprobante_proveedor_id' => $comprobante->id,
                'concepto_ivacompra_id' => $conceptoId,
                'orden' => $orden,
                'monto' => $monto,
                'cuentacontabledebe_id' => $concepto->cuentacontableDebeIdParaEmpresa(
                    $empresaId > 0 ? $empresaId : null
                ) ?: null,
                'centrocosto_id' => ((int) ($l['centrocosto_id'] ?? 0)) ?: null,
            ]);
        }

        $comprobante->unsetRelation('comprobante_proveedor_conceptos');
        Log::info('comprobante_proveedor.contabilizar.iva_prorrateo_alineado', [
            'comprobante_id' => $comprobante->id,
            'avisos' => $corr['avisos'],
        ]);
    }

    public function contabilizar(int $comprobanteId): Comprobante_Proveedor
    {
        // Candado Redis: cubre la ventana completa (MySQL + Anita). El lockForUpdate del TX
        // abajo cubre carreras entre código que no pase por este método.
        return ComprobanteProveedorEscrituraLock::ejecutar($comprobanteId, function () use ($comprobanteId) {
            return $this->contabilizarConCandado($comprobanteId);
        });
    }

    private function contabilizarConCandado(int $comprobanteId): Comprobante_Proveedor
    {
        $comprobante = Comprobante_Proveedor::query()->find($comprobanteId);
        if (! $comprobante) {
            throw new RuntimeException('Comprobante de proveedor inexistente.');
        }

        ComprobanteProveedorIngresoEgresoEdicionSupport::assertPuedeModificarDesdeComprobante($comprobante);
        $this->assertEstadoPermiteContabilizar($comprobante);
        ProveedorSuspendidoOperacionSupport::assertPorProveedorId((int) ($comprobante->proveedor_id ?? 0));

        app(\App\Services\Compras\ComprobanteProveedorDiferenciaCambioAvisoService::class)
            ->assertPuedeContabilizar($comprobante);
        app(\App\Services\Compras\ComprobanteProveedorAnticipoDesvioAvisoService::class)
            ->assertPuedeContabilizar($comprobante);

        app(ContratoValidacionAbonoService::class)->assertComprobanteContabilizable($comprobante);

        if ($comprobante->comprobante_proveedor_conceptos()->count() === 0) {
            throw new RuntimeException('Agregue al menos un concepto IVA antes de contabilizar.');
        }

        $this->assertIvaDelTipo($comprobante);
        ComprobanteProveedorNetoCuentaIvaSupport::assertComprobante($comprobante);
        ComprobanteProveedorConceptoCcRepetidoSupport::assertComprobante($comprobante);
        $this->alinearIvaProrrateoDesdeOcSiCorresponde($comprobante);

        // Total desfasado de conceptos (ej. solo EXENTO con total=1): alinear y persistir
        // antes de cuotas / asiento / CC.
        $comprobante->loadMissing('comprobante_proveedor_conceptos.concepto_ivacompras');
        $totalAntes = round(abs((float) ($comprobante->total ?? 0)), 2);
        $subtotalAntes = round(abs((float) ($comprobante->subtotal ?? 0)), 2);
        app(ComprobanteProveedorAsientoPreviewSupport::class)
            ->sincronizarTotalesDesdeConceptos($comprobante);
        $totalDespues = round(abs((float) ($comprobante->total ?? 0)), 2);
        $subtotalDespues = round(abs((float) ($comprobante->subtotal ?? 0)), 2);
        if (abs($totalDespues - $totalAntes) > 0.005 || abs($subtotalDespues - $subtotalAntes) > 0.005) {
            $comprobante->forceFill([
                'total' => $totalDespues,
                'subtotal' => $subtotalDespues,
            ])->save();
        }

        $comprobante->loadMissing('comprobante_proveedor_cuotas');
        ComprobanteProveedorCondicionPagoNcNdSupport::assertPermitida(
            (int) ($comprobante->tipotransaccion_compra_id ?? 0),
            isset($comprobante->condicionpago_id) ? (int) $comprobante->condicionpago_id : null,
            ComprobanteProveedorCondicionPagoNcNdSupport::cantidadCuotasPlan(
                $comprobante->comprobante_proveedor_cuotas
            ),
        );
        ComprobanteProveedorCuotasTotalSupport::assertCuadraConTotal(
            (float) ($comprobante->total ?? 0),
            $comprobante->comprobante_proveedor_cuotas,
        );
        ComprobanteProveedorPrecargaTotalSupport::assertCuadraConPrecarga(
            (int) ($comprobante->precarga_comprobante_proveedor_id ?? 0) ?: null,
            (float) ($comprobante->total ?? 0),
        );

        ComprobanteProveedorFechaContableSupport::assertPeriodoContablePermitido(
            (int) ($comprobante->empresa_id ?? 0),
            ComprobanteProveedorFechaContableSupport::fechaYmd($comprobante)
        );

        $this->assertComAsignadaSigueValida($comprobante);

        // Misma clave fiscal ya cargada en el ERP: no confirmar.
        ComprobanteProveedorUnicidadSupport::assertUnico(
            (int) ($comprobante->empresa_id ?? 0),
            (int) ($comprobante->tipotransaccion_compra_id ?? 0),
            (string) ($comprobante->letra ?? ''),
            (int) ($comprobante->sucursal ?? 0),
            (int) ($comprobante->numerocomprobante ?? 0),
            (int) ($comprobante->proveedor_id ?? 0) ?: null,
            $comprobante->proveedor_documento_eventual ?? null,
            (int) $comprobante->id,
            (int) ($comprobante->precarga_comprobante_proveedor_id ?? 0) ?: null,
            $comprobante->numerocae ?? null,
            $comprobante->tipo_autorizacion ?? null,
            (bool) ($comprobante->es_fce ?? false),
        );

        $generaAsiento = TipotransaccionCompraAsientoSupport::generaDesdeComprobante($comprobante);
        $escribeAnita = $generaAsiento
            && ComprobanteProveedorAnitaBridgeGate::grabacionEnLineaHabilitada();
        $diferirAnita = $generaAsiento
            && $this->anitaEscrituraHabilitada()
            && ! $escribeAnita;

        $numeroAsientoAnita = null;
        $anitaNroInternoEscrito = null;
        $ctamovEscrito = false;

        try {
            $resultadoErp = $this->ejecutarErpConReintento(function () use ($comprobanteId, $diferirAnita) {
                return DB::transaction(function () use ($comprobanteId, $diferirAnita) {
                    // Releer con candado de fila: el segundo request que llegó acá espera y,
                    // al despertar, ve CONTABILIZADO y aborta antes de generar otro asiento.
                    $comprobante = Comprobante_Proveedor::query()
                        ->whereKey($comprobanteId)
                        ->lockForUpdate()
                        ->first();
                    if (! $comprobante) {
                        throw new RuntimeException('Comprobante de proveedor inexistente.');
                    }
                    $this->assertEstadoPermiteContabilizar($comprobante);

                    $comprobante->load([
                        'comprobante_proveedor_recepciones.recepcion_proveedores',
                        'tipotransaccion_compras',
                    ]);

                    if (! TipotransaccionCompraAsientoSupport::generaDesdeComprobante($comprobante)) {
                        return $this->contabilizarSinAsientoEnTransaccion($comprobante);
                    }

                    // 1) Asiento + líneas + saldo, en esta misma transacción.
                    $asientoErp = $this->asientoService->generarAsientoErp($comprobante);
                    TransaccionServidorSupport::assertSigueAbierta();

                    $this->cuentacorrienteService->generarDesdeComprobante($comprobante);
                    TransaccionServidorSupport::assertSigueAbierta();

                    $comprobante->forceFill([
                        'asiento_id' => $asientoErp['asiento_id'],
                        'estado' => ComprobanteProveedorEstados::CONTABILIZADO,
                    ])->save();
                    TransaccionServidorSupport::assertSigueAbierta();

                    if ((int) $comprobante->asiento_id !== (int) $asientoErp['asiento_id']
                        || $comprobante->estado !== ComprobanteProveedorEstados::CONTABILIZADO) {
                        throw new RuntimeException(
                            'El comprobante no quedó vinculado al asiento. No se contabilizó.'
                        );
                    }

                    // Concepto cash-flow desde COM o desde la pierna de activo/resultado del asiento.
                    ComprobanteProveedorConceptogastoResolverSupport::resolverYPersistir($comprobante);

                    Comprobante_Proveedor_Estado::query()->create([
                        'comprobante_proveedor_id' => $comprobante->id,
                        'fecha' => now()->format('Y-m-d'),
                        'estado' => ComprobanteProveedorEstados::CONTABILIZADO,
                        'usuario_id' => Auth::id(),
                        'observacion' => 'Contabilizado en ERP (asiento #'.$asientoErp['asiento_id']
                            .' / Anita '.$asientoErp['numeroasiento'].')'
                            .($diferirAnita ? '. Anita en segundo plano (cola / barrido).' : ''),
                    ]);

                    return $asientoErp;
                });
            });

            if (! empty($resultadoErp['sin_asiento_por_tipo'])) {
                $this->assertContabilizacionSinAsientoPersistida($comprobanteId);

                $comprobante = Comprobante_Proveedor::query()->findOrFail($comprobanteId);
                $comprobante->forceFill([
                    'anita_sync_estado' => ComprobanteProveedorAnitaSyncEstado::OMITIDO,
                    'anita_sync_error' => null,
                    'anita_sync_at' => now(),
                ])->save();

                $this->enviarLegajoAPagosTrasContabilizar($comprobante);

                app(\App\Services\Compras\ComprobanteProveedorDiferenciaCambioAvisoService::class)
                    ->marcarContabilizado($comprobante, 0);
                app(\App\Services\Compras\ComprobanteProveedorAnticipoDesvioAvisoService::class)
                    ->marcarContabilizado($comprobante);

                $fresh = $comprobante->fresh();
                $this->emitEventoContabilizado($fresh);

                return $fresh;
            }

            $this->assertContabilizacionPersistida($comprobanteId, (int) $resultadoErp['asiento_id']);

            $comprobante = Comprobante_Proveedor::query()->findOrFail($comprobanteId);
            $numeroAsientoAnita = $resultadoErp['numeroasiento'];

            if (! $escribeAnita) {
                $comprobante->forceFill([
                    'anita_sync_estado' => $diferirAnita
                        ? ComprobanteProveedorAnitaSyncEstado::PENDIENTE
                        : ComprobanteProveedorAnitaSyncEstado::OMITIDO,
                    'anita_sync_error' => null,
                    'anita_sync_at' => now(),
                ])->save();

                if ($diferirAnita) {
                    $this->encolarAnitaTrasContabilizar((int) $comprobante->id);
                }

                $this->enviarLegajoAPagosTrasContabilizar($comprobante);

                app(\App\Services\Compras\ComprobanteProveedorDiferenciaCambioAvisoService::class)
                    ->marcarContabilizado($comprobante, (int) ($resultadoErp['asiento_id'] ?? 0));
                app(\App\Services\Compras\ComprobanteProveedorAnticipoDesvioAvisoService::class)
                    ->marcarContabilizado($comprobante);

                $fresh = $comprobante->fresh();
                $this->emitEventoContabilizado($fresh);

                return $fresh;
            }

            // 2-3) Anita compra/concmov/promov/aplicped + ctamov (mismo método que cola/barrido).
            $anitaEscrito = $this->sincronizarAnitaTrasContabilizado(
                $comprobante,
                $resultadoErp['payload_anita'] ?? null,
            );
            $anitaNroInternoEscrito = (int) ($anitaEscrito['anita_nro_interno'] ?? 0) ?: null;
            $ctamovEscrito = true;

            $this->enviarLegajoAPagosTrasContabilizar($comprobante);

            app(\App\Services\Compras\ComprobanteProveedorDiferenciaCambioAvisoService::class)
                ->marcarContabilizado($comprobante, (int) ($resultadoErp['asiento_id'] ?? 0));
            app(\App\Services\Compras\ComprobanteProveedorAnticipoDesvioAvisoService::class)
                ->marcarContabilizado($comprobante);

            $fresh = $comprobante->fresh(['tipotransaccion_compras']);
            $this->emitEventoContabilizado($fresh);

            return $fresh;
        } catch (Throwable $e) {
            // numeroAsientoAnita solo se setea tras commit ERP exitoso; si está null el
            // corte fue validación/asiento ERP (no Anita).
            $esFalloAnita = $numeroAsientoAnita !== null
                || $anitaNroInternoEscrito !== null
                || $ctamovEscrito;

            $this->compensarAnitaTrasFallo(
                $comprobante,
                $numeroAsientoAnita,
                $anitaNroInternoEscrito,
                $ctamovEscrito,
                $e,
            );

            // Si el ERP ya había commiteado, revertir estado/asiento locales.
            $this->revertirErpTrasFalloAnita($comprobante);

            // El modelo de este método se cargó antes de syncCreate, que graba el nro
            // en otra instancia. Sin refresh, anita_nro_interno vuelve a null en memoria
            // (el original) y Eloquent no lo persiste: el borrador queda con un interno
            // que Anita ya no tiene.
            $comprobante->refresh();
            $comprobante->forceFill([
                'anita_nro_interno' => null,
                'anita_sync_estado' => $esFalloAnita
                    ? ComprobanteProveedorAnitaSyncEstado::ERROR
                    : ComprobanteProveedorAnitaSyncEstado::ERROR_ERP,
                'anita_sync_error' => $e->getMessage(),
                'anita_sync_at' => now(),
            ])->save();

            $prefijoObs = $esFalloAnita
                ? 'Contabilización revertida (Anita): '
                : 'Contabilización rechazada (ERP): ';

            Comprobante_Proveedor_Estado::query()->create([
                'comprobante_proveedor_id' => $comprobante->id,
                'fecha' => now()->format('Y-m-d'),
                'estado' => ComprobanteProveedorEstados::BORRADOR,
                'usuario_id' => Auth::id(),
                'observacion' => $prefijoObs.mb_substr($e->getMessage(), 0, 450),
            ]);

            throw $e;
        }
    }

    /**
     * Tras contabilizar OK: si el comprobante está atado a un legajo en CxP,
     * lo manda a Pagos solo cuando no quedan otros documentos pendientes de carga.
     */
    /**
     * Reintenta el bloque MySQL completo. El 1020 aborta la transacción del
     * servidor: no se reintenta el statement, se vuelve a empezar el asiento.
     *
     * @template T
     * @param  callable(): T  $accion
     * @return T
     */
    private function ejecutarErpConReintento(callable $accion): mixed
    {
        $esperaMs = 80;
        $ultimo = null;
        for ($intento = 1; $intento <= 3; $intento++) {
            try {
                return $accion();
            } catch (Throwable $e) {
                $ultimo = $e;
                if ($intento >= 3 || ! TransaccionServidorSupport::esReintentoDeContencion($e)) {
                    throw $e;
                }
                Log::warning('comprobante_proveedor.contabilizar.reintento', [
                    'intento' => $intento,
                    'espera_ms' => $esperaMs,
                    'error' => $e->getMessage(),
                ]);
                usleep($esperaMs * 1000);
                $esperaMs = min(400, $esperaMs * 2);
            }
        }

        throw $ultimo ?? new RuntimeException('No se pudo contabilizar el comprobante.');
    }

    /**
     * Tipo con asientocontable = N: cuenta corriente sí, asiento/ctamov/Anita no.
     *
     * @return array{
     *     asiento_id: int,
     *     numeroasiento: string,
     *     payload_anita: null,
     *     sin_asiento_por_tipo: true
     * }
     */
    private function contabilizarSinAsientoEnTransaccion(Comprobante_Proveedor $comprobante): array
    {
        $this->cuentacorrienteService->generarDesdeComprobante($comprobante);
        TransaccionServidorSupport::assertSigueAbierta();

        $comprobante->forceFill([
            'asiento_id' => null,
            'estado' => ComprobanteProveedorEstados::CONTABILIZADO,
        ])->save();
        TransaccionServidorSupport::assertSigueAbierta();

        if ((int) ($comprobante->asiento_id ?? 0) > 0
            || $comprobante->estado !== ComprobanteProveedorEstados::CONTABILIZADO) {
            throw new RuntimeException(
                'El comprobante no quedó contabilizado sin asiento. No se confirmó.'
            );
        }

        ComprobanteProveedorConceptogastoResolverSupport::resolverYPersistir($comprobante);

        $abrev = strtoupper(trim((string) ($comprobante->tipotransaccion_compras?->abreviatura ?? '')));
        Comprobante_Proveedor_Estado::query()->create([
            'comprobante_proveedor_id' => $comprobante->id,
            'fecha' => now()->format('Y-m-d'),
            'estado' => ComprobanteProveedorEstados::CONTABILIZADO,
            'usuario_id' => Auth::id(),
            'observacion' => 'Contabilizado en ERP sin asiento (tipo '
                .($abrev !== '' ? $abrev : '#'.(int) $comprobante->tipotransaccion_compra_id)
                .' con Asiento contable = No).',
        ]);

        return [
            'asiento_id' => 0,
            'numeroasiento' => '',
            'payload_anita' => null,
            'sin_asiento_por_tipo' => true,
        ];
    }

    /**
     * Después del commit: comprobante, asiento y líneas tienen que existir juntos.
     * Si no, el catch revierte el ERP antes de tocar Anita.
     */
    private function assertContabilizacionPersistida(int $comprobanteId, int $asientoId): void
    {
        $comprobante = Comprobante_Proveedor::query()->find($comprobanteId);
        $lineas = $asientoId > 0
            ? (int) Asiento_Movimiento::query()->where('asiento_id', $asientoId)->count()
            : 0;
        $asientoOk = $asientoId > 0 && Asiento::query()->whereKey($asientoId)->exists();

        if (! $comprobante
            || (int) $comprobante->asiento_id !== $asientoId
            || $comprobante->estado !== ComprobanteProveedorEstados::CONTABILIZADO
            || ! $asientoOk
            || $lineas < 2
        ) {
            throw new RuntimeException(
                'La contabilización no quedó completa (comprobante, asiento y líneas). Se revierte para no dejar un desajuste.'
            );
        }
    }

    private function assertContabilizacionSinAsientoPersistida(int $comprobanteId): void
    {
        $comprobante = Comprobante_Proveedor::query()->find($comprobanteId);
        if (! $comprobante
            || (int) ($comprobante->asiento_id ?? 0) > 0
            || $comprobante->estado !== ComprobanteProveedorEstados::CONTABILIZADO
        ) {
            throw new RuntimeException(
                'La contabilización sin asiento no quedó completa. Se revierte para no dejar un desajuste.'
            );
        }
    }

    private function enviarLegajoAPagosTrasContabilizar(Comprobante_Proveedor $comprobante): void
    {
        $ordencompraId = (int) ($comprobante->ordencompra_id ?? 0);
        if ($ordencompraId <= 0) {
            return;
        }

        try {
            $oc = Ordencompra::query()->find($ordencompraId);
            if (! $oc) {
                return;
            }
            $pendientes = OrdencompraEnvioCuentasAPagarGateSupport::documentosPendientesCarga($oc);
            if ($pendientes !== []) {
                Log::info('comprobante_proveedor.envio_pagos_diferido_pendientes', [
                    'comprobante_id' => $comprobante->id,
                    'ordencompra_id' => $ordencompraId,
                    'pendientes' => count($pendientes),
                    'siguiente' => $pendientes[0]['etiqueta'] ?? null,
                ]);

                return;
            }

            /** @var OrdencompraGestionService $gestion */
            $gestion = app(OrdencompraGestionService::class);
            $ret = $gestion->enviarAPagos(
                $ordencompraId,
                'Envío automático a Pagos tras contabilizar la última factura del legajo #'.$comprobante->id,
                null
            );
            if (($ret['mensaje'] ?? '') !== 'ok' && ($ret['mensaje'] ?? '') !== 'success') {
                Log::info('comprobante_proveedor.envio_pagos_tras_contabilizar', [
                    'comprobante_id' => $comprobante->id,
                    'ordencompra_id' => $ordencompraId,
                    'resultado' => $ret,
                ]);
            }
        } catch (Throwable $e) {
            Log::warning('comprobante_proveedor.envio_pagos_tras_contabilizar_fallo', [
                'comprobante_id' => $comprobante->id,
                'ordencompra_id' => $ordencompraId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function compensarAnitaTrasFallo(
        Comprobante_Proveedor $comprobante,
        ?string $numeroAsientoAnita,
        ?int $anitaNroInternoEscrito,
        bool $ctamovEscrito,
        Throwable $original,
    ): void {
        try {
            // Siempre por clave del comprobante + número reservado (aunque ctamovEscrito sea false:
            // un intento viejo o un create sin omitir podría haber dejado líneas).
            $this->asientoService->eliminarCtamovAnitaDeComprobante($comprobante, $numeroAsientoAnita);
        } catch (Throwable $cleanupEx) {
            Log::error('comprobante_proveedor.ctamov_cleanup_fallo', [
                'comprobante_id' => $comprobante->id,
                'numeroasiento' => $numeroAsientoAnita,
                'error_original' => $original->getMessage(),
                'error_cleanup' => $cleanupEx->getMessage(),
                'ctamov_escrito' => $ctamovEscrito,
            ]);
        }

        if ($anitaNroInternoEscrito) {
            try {
                $comprobante->forceFill(['anita_nro_interno' => $anitaNroInternoEscrito]);
                $this->anitaSyncService->syncDelete($comprobante->loadMissing([
                    'proveedores', 'tipotransaccion_compras',
                ]));
            } catch (Throwable $cleanupEx) {
                Log::error('comprobante_proveedor.compra_cleanup_fallo', [
                    'comprobante_id' => $comprobante->id,
                    'anita_nro_interno' => $anitaNroInternoEscrito,
                    'error_original' => $original->getMessage(),
                    'error_cleanup' => $cleanupEx->getMessage(),
                ]);
            }
        }
    }

    /**
     * Revierte asiento ERP + CC + Anita de un CONTABILIZADO sin pagos,
     * dejando el comprobante en BORRADOR para reedición.
     */
    public function descontabilizarSinPagos(int $comprobanteId): Comprobante_Proveedor
    {
        return ComprobanteProveedorEscrituraLock::ejecutar($comprobanteId, function () use ($comprobanteId) {
            return $this->descontabilizarSinPagosConCandado($comprobanteId);
        });
    }

    private function descontabilizarSinPagosConCandado(int $comprobanteId): Comprobante_Proveedor
    {
        $comprobante = Comprobante_Proveedor::query()
            ->with(['asientos', 'proveedores', 'tipotransaccion_compras'])
            ->find($comprobanteId);

        if (! $comprobante) {
            throw new RuntimeException('Comprobante de proveedor inexistente.');
        }

        ComprobanteProveedorIngresoEgresoEdicionSupport::assertPuedeModificarDesdeComprobante($comprobante);
        ComprobanteProveedorPagoSupport::assertSinPagosAplicados($comprobanteId, 'descontabilizar');

        // Releer con candado de fila: si otro request ya descontabilizó, salimos sin tocar Anita.
        $sigueContabilizado = DB::transaction(function () use ($comprobanteId): bool {
            $actual = Comprobante_Proveedor::query()->whereKey($comprobanteId)->lockForUpdate()->first();
            if (! $actual) {
                throw new RuntimeException('Comprobante de proveedor inexistente.');
            }

            return $actual->estado === ComprobanteProveedorEstados::CONTABILIZADO
                || (bool) $actual->asiento_id
                || (bool) $actual->anita_nro_interno;
        });

        if (! $sigueContabilizado) {
            return $comprobante->fresh();
        }

        $comprobante->refresh();
        $comprobante->loadMissing(['asientos', 'proveedores', 'tipotransaccion_compras']);

        $numeroAsiento = $comprobante->asientos
            ? (string) ($comprobante->asientos->numeroasiento ?? '')
            : '';
        $anitaNro = (int) ($comprobante->anita_nro_interno ?? 0);

        // Sin nro interno la factura todavía no salió al bridge (pendiente del barrido).
        if ($this->anitaEscrituraHabilitada() && $anitaNro > 0) {
            try {
                $this->asientoService->eliminarCtamovAnitaDeComprobante(
                    $comprobante,
                    $numeroAsiento !== '' ? $numeroAsiento : null
                );
                $this->anitaSyncService->syncDelete($comprobante);
            } catch (Throwable $e) {
                Log::error('comprobante_proveedor.descontabilizar_anita_fallo', [
                    'comprobante_id' => $comprobanteId,
                    'anita_nro_interno' => $anitaNro,
                    'error' => $e->getMessage(),
                ]);
                throw new RuntimeException(
                    'No se pudo revertir en Anita antes de editar: '.$e->getMessage()
                );
            }
        }

        $this->revertirErpTrasFalloAnita($comprobante, true);

        $comprobante->refresh();
        $comprobante->forceFill([
            'anita_nro_interno' => null,
            'anita_sync_estado' => null,
            'anita_sync_error' => null,
            'anita_sync_at' => null,
            'estado' => ComprobanteProveedorEstados::BORRADOR,
            'asiento_id' => null,
        ])->save();

        Comprobante_Proveedor_Estado::query()->create([
            'comprobante_proveedor_id' => $comprobante->id,
            'fecha' => now()->format('Y-m-d'),
            'estado' => ComprobanteProveedorEstados::BORRADOR,
            'usuario_id' => Auth::id(),
            'observacion' => 'Descontabilizado para reedición (sin pagos aplicados).',
        ]);

        ComprobanteProveedorLegajoRetornoCxpSupport::devolverSiCorresponde(
            (int) ($comprobante->ordencompra_id ?? 0),
            (int) $comprobante->id,
            'Devolución automática a Cuentas a pagar tras descontabilizar el comprobante #'.$comprobante->id
                .' (el legajo ya no tiene esa factura lista para pagar).',
        );

        return $comprobante->fresh();
    }

    /**
     * Si falló el sync Anita después del commit MySQL, no dejar el CP “contabilizado” a medias.
     */
    private function revertirErpTrasFalloAnita(Comprobante_Proveedor $comprobante, bool $lanzarSiFalla = false): void
    {
        try {
            DB::transaction(function () use ($comprobante) {
                $actual = Comprobante_Proveedor::query()
                    ->whereKey((int) $comprobante->id)
                    ->lockForUpdate()
                    ->first();
                if (! $actual) {
                    return;
                }
                if ($actual->estado !== ComprobanteProveedorEstados::CONTABILIZADO
                    && ! $actual->asiento_id) {
                    return;
                }

                // OP revertida: neto cero. Se cierra OPP contra AOP antes de borrar la deuda.
                ComprobanteProveedorPagoSupport::liberarTrazasDePagosCompensados((int) $actual->id);

                $asientoId = (int) ($actual->asiento_id ?? 0);

                // Cuenta corriente generada en el intento.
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

                // Soltar FK antes de borrar asiento (RESTRICT).
                $actual->forceFill([
                    'asiento_id' => null,
                    'estado' => ComprobanteProveedorEstados::BORRADOR,
                ])->save();

                AsientoEloquentDeleteSupport::eliminarPorId($asientoId);

                Comprobante_Proveedor_Estado::query()
                    ->where('comprobante_proveedor_id', $actual->id)
                    ->where('estado', ComprobanteProveedorEstados::CONTABILIZADO)
                    ->orderByDesc('id')
                    ->limit(1)
                    ->delete();
            });
        } catch (Throwable $e) {
            Log::error('comprobante_proveedor.revertir_erp_tras_fallo_anita', [
                'comprobante_id' => (int) $comprobante->id,
                'error' => $e->getMessage(),
            ]);
            if ($lanzarSiFalla) {
                throw new RuntimeException(
                    'No se pudo revertir el asiento/CC en ERP: '.$e->getMessage()
                );
            }
        }
    }

    private function anitaEscrituraHabilitada(): bool
    {
        return ComprobanteProveedorAnitaBridgeGate::escrituraHabilitada();
    }

    private function encolarAnitaTrasContabilizar(int $comprobanteId): void
    {
        if ($comprobanteId <= 0 || ! ComprobanteProveedorAnitaBridgeGate::colaHabilitada()) {
            return;
        }

        ComprobanteProveedorAnitaSyncJob::dispatch($comprobanteId);

        Log::info('comprobante_proveedor.anita.cola.encolada', [
            'comprobante_id' => $comprobanteId,
        ]);
    }

    private function emitEventoContabilizado(?Comprobante_Proveedor $comprobante): void
    {
        if (! $comprobante) {
            return;
        }

        try {
            $comprobante->loadMissing('tipotransaccion_compras:id,abreviatura');
            $tipo = strtoupper(trim((string) ($comprobante->tipotransaccion_compras?->abreviatura ?? '')));
            app(\App\Services\Configuracion\ModuloAvisoEventBus::class)->emit('compras.comprobante.contabilizado', [
                'entity_id' => (int) $comprobante->id,
                'empresa_id' => (int) ($comprobante->empresa_id ?? 0),
                'monto' => round((float) ($comprobante->total ?? 0), 2),
                'moneda_id' => (int) ($comprobante->moneda_id ?? 0) ?: null,
                'proveedor_id' => (int) ($comprobante->proveedor_id ?? 0) ?: null,
                'tipo' => $tipo !== '' ? $tipo : 'CP',
                'url' => url('compras/comprobante-proveedor/'.$comprobante->id.'/editar'),
            ]);
        } catch (\Throwable $e) {
            Log::warning('ModuloAvisoEventBus emit falló', [
                'evento' => 'compras.comprobante.contabilizado',
                'error' => $e->getMessage(),
            ]);
        }
    }
}
