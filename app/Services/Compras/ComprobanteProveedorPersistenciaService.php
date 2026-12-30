<?php

namespace App\Services\Compras;

use App\Models\Compras\Comprobante_Proveedor;
use App\Models\Compras\Comprobante_Proveedor_Archivo;
use App\Models\Compras\Comprobante_Proveedor_Concepto;
use App\Models\Compras\Comprobante_Proveedor_Articulo;
use App\Models\Compras\Comprobante_Proveedor_Cuota;
use App\Models\Compras\Comprobante_Proveedor_Debe_Gasto;
use App\Models\Compras\Comprobante_Proveedor_Estado;
use App\Models\Compras\Comprobante_Proveedor_Recepcion;
use App\Models\Compras\Ordencompra;
use App\Models\Compras\Ordencompra_Comprobante;
use App\Models\Compras\Precarga_Comprobante_Proveedor;
use App\Models\Compras\Proveedor;
use App\Repositories\Compras\Comprobante_Proveedor_ArchivoRepositoryInterface;
use App\Repositories\Compras\Comprobante_Proveedor_ConceptoRepositoryInterface;
use App\Repositories\Compras\Comprobante_ProveedorRepositoryInterface;
use App\Repositories\Compras\Concepto_IvacompraRepositoryInterface;
use App\Support\Compras\AnitaImport\ComprobanteProveedorAnitaImportFormapagoSupport;
use App\Support\Compras\ComprobanteProveedorAnitaBridgeGate;
use App\Support\Compras\ComprobanteProveedorArchivoTipos;
use App\Support\Compras\ComprobanteProveedorConceptogastoResolverSupport;
use App\Support\Compras\ComprobanteProveedorConceptoIvaTipos;
use App\Support\Compras\ComprobanteProveedorConceptoCcRepetidoSupport;
use App\Support\Compras\ComprobanteProveedorConceptosIvaCoherenciaSupport;
use App\Support\Compras\ComprobanteProveedorCondicionPagoNcNdSupport;
use App\Support\Compras\ComprobanteProveedorCuotasTotalSupport;
use App\Support\Compras\ComprobanteProveedorDebeGastoSupport;
use App\Support\Compras\ComprobanteProveedorNetoCuentaIvaSupport;
use App\Support\Compras\ConceptoIvacompraFormulaSupport;
use App\Support\Compras\ComprobanteProveedorVencimientoCondicionSupport;
use App\Support\Compras\ComprobanteProveedorEstados;
use App\Support\Compras\ComprobanteProveedorEscrituraLock;
use App\Support\Compras\ComprobanteProveedorFechaContableSupport;
use App\Support\Compras\ComprobanteProveedorFlujoOcComFacSupport;
use App\Support\Compras\OrdencompraLegajoDocumentoTipoSupport;
use App\Support\Compras\ComprobanteProveedorImporteComparacionComSupport;
use App\Support\Compras\ComprobanteProveedorLineasFacturaSupport;
use App\Support\Compras\ComprobanteProveedorModoCarga;
use App\Support\Compras\ComprobanteProveedorCotizacionSupport;
use App\Support\Compras\ComprobanteProveedorMonedaMotor;
use App\Support\Compras\ComprobanteProveedorIngresoEgresoEdicionSupport;
use App\Support\Compras\ComprobanteProveedorOrigenEntrada;
use App\Support\Compras\ComprobanteProveedorPrecargaTotalSupport;
use App\Support\Compras\ComprobanteProveedorProvinciaDestinoSupport;
use App\Support\Compras\ComprobanteProveedorServicioSupport;
use App\Support\Compras\ComprobanteProveedorPagoSupport;
use App\Support\Compras\ComprobanteProveedorReversoAsientoEspejoSupport;
use App\Support\Compras\ComprobanteProveedorTipoAutorizacion;
use App\Support\Compras\ComprobanteProveedorAnitaSyncEstado;
use App\Support\Compras\ComprobanteProveedorUnicidadSupport;
use App\Support\Compras\ProveedorSuspendidoOperacionSupport;
use App\Support\Compras\TipotransaccionCompraAsientoSupport;
use App\Support\Compras\OrdencompraComprobanteEstados;
use App\Support\Compras\OrdencompraContratoRutaFacturaSupport;
use App\Support\Compras\PrecargaComprobanteEstados;
use App\Support\Compras\PrecargaComprobanteOrigenEntrada;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Compras\PrecargaProveedor\PrecargaProveedorConceptosTipoImputadoSupport;
use App\Support\Compras\PrecargaProveedor\PrecargaProveedorIvaLineasDesdeOcSupport;
use App\Support\Compras\PrecargaProveedor\PrecargaProveedorProrrateoMultiCcSupport;
use App\Support\Contable\MontoEsArSupport;
use App\Support\Database\EloquentAuditDeleteSupport;
use App\Support\Stock\ArticuloSkuMatchSupport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class ComprobanteProveedorPersistenciaService
{
    /** @var list<string> */
    private array $ultimosAvisosControles = [];

    /**
     * Vencimiento de cabecera y de la única cuota, antes de este guardado.
     * Null en el alta: ahí sigue mandando la condición de pago.
     *
     * @var array{cabecera:?string, cuota:?string, cantidad:int}|null
     */
    private ?array $vencimientoEdicionPrevio = null;

    /** El alta no traía vencimiento: se usó el día de contabilización y no se pisa con la cuota. */
    private bool $vencimientoCabeceraEsFallback = false;

    public function __construct(
        private Comprobante_ProveedorRepositoryInterface $comprobanteRepository,
        private Comprobante_Proveedor_ConceptoRepositoryInterface $conceptoRepository,
        private Concepto_IvacompraRepositoryInterface $conceptoIvacompraRepository,
        private ComprobanteProveedorPrefillService $prefillService,
        private ComprobanteProveedorCondicionPagoDesdeOcService $condicionPagoDesdeOc,
        private ComprobanteProveedorRecepcionesSupport $recepcionesSupport,
        private Comprobante_Proveedor_ArchivoRepositoryInterface $archivoRepository,
        private ComprobanteProveedorControlesLegajoService $controlesLegajo,
        private ComprobanteProveedorComplianceValidacionService $complianceValidacion,
        private ComprobanteProveedorContabilizarService $contabilizarService,
        private ComprobanteProveedorAsientoService $asientoService,
    ) {}

    /**
     * CC inválido no puede quedar en borrador: el operador lo ve al guardar.
     */
    private function assertCentrosCostoHabilitadosAlGrabar(Comprobante_Proveedor $comprobante): void
    {
        $comprobante->loadMissing([
            'tipotransaccion_compras',
            'comprobante_proveedor_conceptos.concepto_ivacompras',
            'comprobante_proveedor_debe_gastos',
            'ordencompras.ordencompra_articulos.articulos.articulo_cuentacontables',
            'comprobante_proveedor_recepciones.recepcion_proveedores',
            'proveedores',
        ]);

        if (! TipotransaccionCompraAsientoSupport::generaDesdeComprobante($comprobante)) {
            return;
        }

        $this->asientoService->assertCentrosCostoHabilitados($comprobante);

        // Si había un rechazo ERP previo y ahora el asiento cierra, limpiar el aviso.
        if (ComprobanteProveedorAnitaSyncEstado::esErrorErp($comprobante->anita_sync_estado ?? null)) {
            $comprobante->forceFill([
                'anita_sync_estado' => null,
                'anita_sync_error' => null,
                'anita_sync_at' => null,
            ])->save();
        }
    }

    /** @var list<string> */
    private array $avisosConceptosTipo = [];

    /** @return list<string> */
    public function ultimosAvisosControles(): array
    {
        return array_values(array_unique(array_merge($this->avisosConceptosTipo, $this->ultimosAvisosControles)));
    }

    private function assertTipoProrrateadoContraOc(Request $request): void
    {
        $tipoId = (int) $request->input('tipotransaccion_compra_id', 0);
        if ($tipoId <= 0) {
            return;
        }
        $abrev = PrecargaProveedorConceptosTipoImputadoSupport::abreviaturaTipo($tipoId);
        $ocId = (int) $request->input('ordencompra_id', 0);
        $oc = $ocId > 0 ? Ordencompra::query()->find($ocId) : null;
        if ($oc === null) {
            $numero = trim((string) $request->input('numeroordencompra', ''));
            if ($numero !== '') {
                $oc = PrecargaProveedorProrrateoMultiCcSupport::ordencompraDesdeNumero($numero);
            }
        }
        $motivo = PrecargaProveedorProrrateoMultiCcSupport::motivoRechazoAsignacionManual($abrev, $oc);
        if ($motivo !== null) {
            throw new RuntimeException($motivo);
        }
    }

    /**
     * Los conceptos tienen que ser del tipo que se graba (FNS con 421, no con 311/503).
     * Los que tienen un único equivalente (misma clase y alícuota) se cambian; si queda
     * IVA de otro tipo, no se graba.
     * Tipos P (FPB/FPS/…): si la OC tiene ≥2 finos, prorratea el IVA por CC destino
     * (mismo criterio que recibe_comprobante / PDF-IA; cubre el alta LEGAJO).
     */
    private function alinearConceptosAlTipo(Request $request): void
    {
        $this->avisosConceptosTipo = [];
        $tipoId = (int) $request->input('tipotransaccion_compra_id', 0);
        $ids = $request->input('concepto_ivacompra_ids', []);
        if ($tipoId <= 0 || ! is_array($ids) || $ids === []) {
            return;
        }

        $abrev = PrecargaProveedorConceptosTipoImputadoSupport::abreviaturaTipo($tipoId);
        $montos = $request->input('montos', []);
        $lineas = [];
        foreach (array_values($ids) as $i => $id) {
            $lineas[$i] = [
                'concepto_ivacompra_id' => (int) $id,
                'monto' => MontoEsArSupport::parse($montos[$i] ?? 0),
            ];
        }

        if (PrecargaProveedorProrrateoMultiCcSupport::esTipoProrrateado($abrev)) {
            $this->prorratearConceptosDesdeOcEnRequest($request, $lineas, $abrev);
        } else {
            $res = PrecargaProveedorConceptosTipoImputadoSupport::reubicar($lineas, $tipoId, $abrev);
            if ($res['reubico']) {
                $request->merge([
                    'concepto_ivacompra_ids' => array_map(
                        static fn (array $l): ?int => (int) $l['concepto_ivacompra_id'] > 0
                            ? (int) $l['concepto_ivacompra_id']
                            : null,
                        $res['lineas']
                    ),
                ]);
                $this->avisosConceptosTipo = array_values(array_filter(
                    $res['avisos'],
                    static fn (string $a): bool => str_contains($a, 'Se imputó')
                ));
            }
        }

        $montos = $request->input('montos', []);
        $idsConMonto = [];
        foreach ((array) $request->input('concepto_ivacompra_ids', []) as $i => $id) {
            if ((int) $id > 0 && abs(MontoEsArSupport::parse($montos[$i] ?? 0)) >= 0.0001) {
                $idsConMonto[] = (int) $id;
            }
        }

        $fuera = PrecargaProveedorConceptosTipoImputadoSupport::ivaFueraDelTipo($idsConMonto, $tipoId, $abrev);
        if ($fuera->isNotEmpty()) {
            throw new RuntimeException(self::mensajeIvaFueraDelTipo($fuera, $abrev));
        }
    }

    /**
     * @param  list<array{concepto_ivacompra_id:int, monto:float}>  $lineas
     */
    private function prorratearConceptosDesdeOcEnRequest(Request $request, array $lineas, string $abrev): void
    {
        $ocId = (int) $request->input('ordencompra_id', 0);
        $oc = $ocId > 0 ? Ordencompra::query()->find($ocId) : null;
        if ($oc === null) {
            return;
        }

        $corr = app(PrecargaProveedorIvaLineasDesdeOcSupport::class)->corregir($lineas, $oc, $abrev);
        if (! $corr['cambio']) {
            return;
        }

        $idsOut = [];
        $montosOut = [];
        $cuentasOut = [];
        $ccOut = [];
        $centrosReq = $request->input('concepto_centrocosto_ids', []);
        $cuentasReq = $request->input('cuentacontabledebe_ids', []);
        // Conserva CC/cuenta de la 1ª línea original como fallback de renglón no-I.
        $ccFallback = is_array($centrosReq) ? ($centrosReq[0] ?? null) : null;
        $ctaFallback = is_array($cuentasReq) ? ($cuentasReq[0] ?? null) : null;

        foreach ($corr['lineas'] as $l) {
            $id = (int) ($l['concepto_ivacompra_id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $idsOut[] = $id;
            $montosOut[] = round((float) ($l['monto'] ?? 0), 2);
            $cuentasOut[] = $l['cuentacontabledebe_id'] ?? $ctaFallback;
            $ccOut[] = $l['centrocosto_id'] ?? $ccFallback;
        }

        $request->merge([
            'concepto_ivacompra_ids' => $idsOut,
            'montos' => $montosOut,
            'cuentacontabledebe_ids' => $cuentasOut,
            'concepto_centrocosto_ids' => $ccOut,
        ]);
        $this->avisosConceptosTipo = array_values($corr['avisos']);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, \App\Models\Compras\Concepto_Ivacompra>  $fuera
     */
    public static function mensajeIvaFueraDelTipo(\Illuminate\Support\Collection $fuera, string $abrev): string
    {
        $lista = $fuera->map(fn ($c) => (string) $c->codigo.' '.$c->nombre)->implode(', ');

        return 'El IVA '.$lista.' no corresponde al tipo '.$abrev
            .' y no tiene un equivalente único en ese tipo. Use los conceptos de IVA del tipo '.$abrev
            .' o agregue el concepto al tipo de transacción de compra.';
    }

    /**
     * Cierre de período: solo fecha de contabilización (fechaiva).
     * fechacomprobante es informativa y no entra al control.
     *
     * @param  array<string, mixed>  $payload
     */
    private function assertPeriodoContablePermitido(array $payload): void
    {
        ComprobanteProveedorFechaContableSupport::assertPeriodoContablePermitido(
            (int) ($payload['empresa_id'] ?? 0),
            ComprobanteProveedorFechaContableSupport::fechaYmdDesdePayload($payload)
        );
    }

    /** @param  array<string, mixed>  $payload */
    private function assertFechaComprobanteCarga(array $payload): void
    {
        ComprobanteProveedorFechaContableSupport::assertFechasCargaCoherentes(
            $payload['fechacomprobante'] ?? null,
            $payload['fechaiva'] ?? null,
        );
        ComprobanteProveedorFechaContableSupport::assertFechaComprobanteNoExcesivamenteFutura(
            $payload['fechacomprobante'] ?? null
        );
    }

    /**
     * Tope: hoy en el alta. En edición, la fecha ya grabada, elevada a la del comprobante
     * o al primer día operable si quedó en un período cerrado. Nunca posterior a hoy.
     * El cierre de período se controla aparte, con la fecha ya resuelta.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function fijarFechaContabilizacion(array $payload, ?Comprobante_Proveedor $existente): array
    {
        $vencimientoEnviado = ComprobanteProveedorFechaContableSupport::formatear(
            $payload['fechavencimiento'] ?? null
        );
        $payload['fechaiva'] = ComprobanteProveedorFechaContableSupport::resolverEnCarga(
            $payload['fechaiva'] ?? null,
            $existente,
            $payload['fechacomprobante'] ?? null,
        );

        $precargaId = (int) ($payload['precarga_comprobante_proveedor_id'] ?? 0);
        $vencimientoLeido = null;
        if ($precargaId > 0) {
            $vencimientoLeido = ComprobanteProveedorFechaContableSupport::formatear(
                Precarga_Comprobante_Proveedor::query()->whereKey($precargaId)->value('fechavencimiento')
            );
        }
        $this->vencimientoCabeceraEsFallback = $vencimientoLeido === null
            && ($vencimientoEnviado === null || $vencimientoEnviado === $payload['fechaiva']);
        if ($vencimientoEnviado === null) {
            $payload['fechavencimiento'] = ComprobanteProveedorFechaContableSupport::vencimientoOContabilizacion(
                null,
                $payload['fechaiva'],
            );
        }

        return $payload;
    }

    /**
     * Un contabilizado se descontabiliza y se vuelve a asentar. Sin un concepto con monto
     * esa segunda pasada falla, después de haber borrado asiento y Anita.
     */
    private function assertHayConceptoConMonto(Request $request): void
    {
        $conceptoIds = $request->input('concepto_ivacompra_ids', []);
        $montos = $request->input('montos', []);
        $cuentas = $request->input('cuentacontabledebe_ids', []);
        $lineas = ComprobanteProveedorConceptosIvaCoherenciaSupport::lineasDesdeArrays(
            is_array($conceptoIds) ? $conceptoIds : [],
            is_array($montos) ? $montos : [],
            is_array($cuentas) ? $cuentas : [],
        );
        foreach ($lineas as $linea) {
            if ((int) ($linea['concepto_ivacompra_id'] ?? 0) > 0
                && abs((float) ($linea['monto'] ?? 0)) >= 0.0001) {
                return;
            }
        }

        throw new RuntimeException(
            'No se guardó. Esta factura está contabilizada y no tiene conceptos de IVA con monto. '
            .'Cargue los conceptos en la solapa Conceptos IVA y vuelva a actualizar. '
            .'El asiento y Anita siguen como estaban.'
        );
    }

    private static function contarCuotasVencimientoRequest(Request $request): int
    {
        $vencimientos = $request->input('cuota_fechavencimiento', []);
        if (! is_array($vencimientos)) {
            return 0;
        }

        $n = 0;
        foreach ($vencimientos as $vto) {
            if (trim((string) $vto) !== '') {
                $n++;
            }
        }

        return $n;
    }

    public function crearDesdeRequest(Request $request): Comprobante_Proveedor
    {
        $this->vencimientoEdicionPrevio = null;
        $this->assertTipoProrrateadoContraOc($request);
        $this->alinearConceptosAlTipo($request);
        $payload = $this->fijarFechaContabilizacion($this->armarPayloadCabecera($request), null);
        $payload['creousuario_id'] = Auth::id();
        $payload['estado'] = ComprobanteProveedorEstados::BORRADOR;

        $this->assertPeriodoContablePermitido($payload);
        $this->assertFechaComprobanteCarga($payload);
        $this->assertProveedorSuspendidoPermitido($payload);
        $this->assertProveedorServicioAsignado($payload);

        ComprobanteProveedorCondicionPagoNcNdSupport::assertPermitida(
            (int) ($payload['tipotransaccion_compra_id'] ?? 0),
            isset($payload['condicionpago_id']) ? (int) $payload['condicionpago_id'] : null,
            self::contarCuotasVencimientoRequest($request),
        );

        $precargaIdRequest = (int) ($request->input('precarga_comprobante_proveedor_id', 0) ?: 0);
        if ($precargaIdRequest > 0) {
            $estadoPrecarga = (string) Precarga_Comprobante_Proveedor::query()
                ->whereKey($precargaIdRequest)
                ->value('estado');
            if ($estadoPrecarga === PrecargaComprobanteEstados::CARGADA_ANITA) {
                throw new RuntimeException(
                    'La precarga #'.$precargaIdRequest.' ya está marcada como cargada en Anita '
                    .'y no se puede generar el comprobante desde el ERP.'
                );
            }
        }

        if (\App\Support\Compras\TipotransaccionCompraNumeracionAutomaticaSupport::esAutomaticaDesdeTipoId(
            (int) $payload['tipotransaccion_compra_id']
        )) {
            if (trim((string) ($payload['letra'] ?? '')) === '') {
                $payload['letra'] = \App\Support\Compras\TipotransaccionCompraNumeracionAutomaticaSupport::LETRA_DEFAULT;
            }
            if ($request->input('sucursal') === null || $request->input('sucursal') === '') {
                $payload['sucursal'] = \App\Support\Compras\TipotransaccionCompraNumeracionAutomaticaSupport::SUCURSAL_DEFAULT;
            }
            if ((int) ($payload['numerocomprobante'] ?? 0) <= 0) {
                $payload['numerocomprobante'] = \App\Support\Compras\TipotransaccionCompraNumeracionAutomaticaSupport::siguienteNumero(
                    (int) $payload['empresa_id'],
                    (int) $payload['tipotransaccion_compra_id'],
                    (int) $payload['sucursal'],
                );
            }
        }

        ComprobanteProveedorUnicidadSupport::assertUnico(
            (int) $payload['empresa_id'],
            (int) $payload['tipotransaccion_compra_id'],
            (string) $payload['letra'],
            (int) $payload['sucursal'],
            (int) $payload['numerocomprobante'],
            (int) $payload['proveedor_id'],
            null,
            null,
            (int) ($request->input('precarga_comprobante_proveedor_id', 0) ?: 0) ?: null,
            $payload['numerocae'] ?? null,
            $payload['tipo_autorizacion'] ?? null,
            (bool) ($payload['es_fce'] ?? false),
        );

        $this->ejecutarControlesDesdeRequest($request, $payload, null);

        ComprobanteProveedorPrecargaTotalSupport::assertCuadraConPrecarga(
            isset($payload['precarga_comprobante_proveedor_id'])
                ? (int) $payload['precarga_comprobante_proveedor_id']
                : null,
            (float) ($payload['total'] ?? 0),
        );

        // Conceptos + debe_gasto en la misma transacción: si el assert del reparto falla,
        // no dejar borrador huérfano sin cuenta del neto (incidente 31658).
        $comprobante = DB::transaction(function () use ($request, $payload) {
            try {
                $comprobante = $this->comprobanteRepository->create($payload);
            } catch (Throwable $e) {
                ComprobanteProveedorUnicidadSupport::relevarViolacionUnicidad(
                    $e,
                    (int) $payload['empresa_id'],
                    (int) $payload['tipotransaccion_compra_id'],
                    (string) $payload['letra'],
                    (int) $payload['sucursal'],
                    (int) $payload['numerocomprobante'],
                    (int) $payload['proveedor_id'],
                    null,
                    null,
                    (bool) ($payload['es_fce'] ?? false),
                );
                throw $e;
            }

            $this->sincronizarConceptos($request, $comprobante);
            $this->sincronizarDebeGastos($request, $comprobante);
            $this->sincronizarArticulos($request, $comprobante);
            $this->sincronizarCuotas($request, $comprobante);
            $this->sincronizarRecepciones($request, $comprobante);
            ComprobanteProveedorConceptogastoResolverSupport::resolverYPersistir($comprobante);
            $this->assertCentrosCostoHabilitadosAlGrabar($comprobante->fresh() ?? $comprobante);
            $this->registrarEstadoInicial($comprobante);
            $this->vincularArchivoPrecarga($comprobante);
            $this->marcarPrecargaGenerada(
                isset($payload['precarga_comprobante_proveedor_id'])
                    ? (int) $payload['precarga_comprobante_proveedor_id']
                    : null
            );
            $this->sincronizarServicioEnPrecarga($comprobante);
            $this->archivoRepository->sincronizarDesdeRequest($request, (int) $comprobante->id);
            app(ComprobanteProveedorScanManualService::class)->publicarPrimerAdjunto($comprobante, $request);
            $this->marcarOrdencompraComprobanteCargado($comprobante);

            return $comprobante;
        });

        $comprobante = $comprobante->fresh([
            'comprobante_proveedor_conceptos',
            'comprobante_proveedor_cuotas',
            'comprobante_proveedor_archivos',
            'ordencompras',
        ]);
        app(ContratoValidacionAbonoService::class)->asegurarParaComprobante($comprobante);
        app(ComprobanteProveedorDiferenciaCambioAvisoService::class)->sincronizarBorrador($comprobante);
        app(ComprobanteProveedorAnticipoDesvioAvisoService::class)->sincronizarBorrador($comprobante);
        $this->anexarAvisoRepartoCentros($comprobante);

        return $comprobante;
    }

    public function actualizarDesdeRequest(Request $request, int $id): Comprobante_Proveedor
    {
        // Mismo candado que contabilizar/descontabilizar: editar un contabilizado los
        // encadena y sin exclusión mutua dos «Guardar» en paralelo descontabilizan dos veces.
        return ComprobanteProveedorEscrituraLock::ejecutar($id, function () use ($request, $id) {
            return $this->actualizarDesdeRequestConCandado($request, $id);
        });
    }

    private function actualizarDesdeRequestConCandado(Request $request, int $id): Comprobante_Proveedor
    {
        $this->ultimosAvisosControles = [];
        $this->vencimientoEdicionPrevio = null;

        $comprobante = $this->comprobanteRepository->find($id);
        if (! $comprobante) {
            throw new RuntimeException('Comprobante de proveedor inexistente.');
        }

        ComprobanteProveedorIngresoEgresoEdicionSupport::assertPuedeModificarDesdeComprobante($comprobante);
        if (ComprobanteProveedorPagoSupport::tienePagosAplicados($id)) {
            return $this->reimputarCuentasConservandoPagos($request, $comprobante);
        }
        $this->assertTipoProrrateadoContraOc($request);
        $this->alinearConceptosAlTipo($request);

        $payloadPeriodo = $this->fijarFechaContabilizacion(
            $this->armarPayloadCabecera($request),
            $comprobante
        );
        $this->assertPeriodoContablePermitido([
            'empresa_id' => $comprobante->empresa_id,
            'fechaiva' => ComprobanteProveedorFechaContableSupport::fechaYmd($comprobante),
        ]);
        $this->assertPeriodoContablePermitido($payloadPeriodo);
        $this->assertFechaComprobanteCarga($payloadPeriodo);
        $this->assertProveedorSuspendidoPermitido($payloadPeriodo);

        ComprobanteProveedorCondicionPagoNcNdSupport::assertPermitida(
            (int) ($payloadPeriodo['tipotransaccion_compra_id'] ?? 0),
            isset($payloadPeriodo['condicionpago_id']) ? (int) $payloadPeriodo['condicionpago_id'] : null,
            self::contarCuotasVencimientoRequest($request),
        );

        $estadosEditables = [
            ComprobanteProveedorEstados::BORRADOR,
            ComprobanteProveedorEstados::PENDIENTE_REVISION,
            ComprobanteProveedorEstados::PENDIENTE_APROBACION,
            ComprobanteProveedorEstados::PENDIENTE_DIFERENCIA,
            ComprobanteProveedorEstados::APROBADO,
            ComprobanteProveedorEstados::CONTABILIZADO,
        ];
        if (! in_array($comprobante->estado, $estadosEditables, true)) {
            throw new RuntimeException('El comprobante no admite edición en estado «'.$comprobante->estado.'».');
        }

        $estabaContabilizado = $comprobante->estado === ComprobanteProveedorEstados::CONTABILIZADO;
        if ($estabaContabilizado) {
            // Sin conceptos con monto el formulario no se puede recontabilizar. Cortar acá:
            // descontabilizar primero llama a Anita (varios minutos) y deja el comprobante en borrador.
            $this->assertHayConceptoConMonto($request);
            $this->contabilizarService->descontabilizarSinPagos($id);
            $comprobante = $this->comprobanteRepository->find($id);
            if (! $comprobante) {
                throw new RuntimeException('Comprobante de proveedor inexistente tras descontabilizar.');
            }
        }

        $payload = $this->armarPayloadCabecera($request);
        $payload['fechaiva'] = $payloadPeriodo['fechaiva'];
        $this->assertProveedorServicioAsignado($payload);
        ComprobanteProveedorUnicidadSupport::assertUnico(
            (int) $payload['empresa_id'],
            (int) $payload['tipotransaccion_compra_id'],
            (string) $payload['letra'],
            (int) $payload['sucursal'],
            (int) $payload['numerocomprobante'],
            (int) $payload['proveedor_id'],
            null,
            $id,
            (int) ($request->input('precarga_comprobante_proveedor_id', 0) ?: 0) ?: null,
            $payload['numerocae'] ?? null,
            $payload['tipo_autorizacion'] ?? null,
            (bool) ($payload['es_fce'] ?? false),
        );

        $this->ejecutarControlesDesdeRequest($request, $payload, $id);

        ComprobanteProveedorPrecargaTotalSupport::assertCuadraConPrecarga(
            isset($payload['precarga_comprobante_proveedor_id'])
                ? (int) $payload['precarga_comprobante_proveedor_id']
                : null,
            (float) ($payload['total'] ?? 0),
        );

        $this->vencimientoEdicionPrevio = $this->snapshotVencimientoUnicaCuota($comprobante);

        DB::transaction(function () use ($request, $payload, $id) {
            try {
                $this->comprobanteRepository->update($payload, $id);
            } catch (Throwable $e) {
                ComprobanteProveedorUnicidadSupport::relevarViolacionUnicidad(
                    $e,
                    (int) $payload['empresa_id'],
                    (int) $payload['tipotransaccion_compra_id'],
                    (string) $payload['letra'],
                    (int) $payload['sucursal'],
                    (int) $payload['numerocomprobante'],
                    (int) $payload['proveedor_id'],
                    null,
                    $id,
                    (bool) ($payload['es_fce'] ?? false),
                );
                throw $e;
            }

            $comprobante = $this->comprobanteRepository->find($id);
            $this->conceptoRepository->deletePorComprobanteProveedor($id);
            $this->sincronizarConceptos($request, $comprobante);
            $this->sincronizarDebeGastos($request, $comprobante);
            $this->sincronizarArticulos($request, $comprobante);
            Comprobante_Proveedor_Cuota::query()->where('comprobante_proveedor_id', $id)->delete();
            $this->sincronizarCuotas($request, $comprobante);
            $this->sincronizarRecepciones($request, $comprobante);
            ComprobanteProveedorConceptogastoResolverSupport::resolverYPersistir($comprobante);
            $this->assertCentrosCostoHabilitadosAlGrabar($comprobante->fresh() ?? $comprobante);
            $this->archivoRepository->sincronizarDesdeRequest($request, $id);
            app(ComprobanteProveedorScanManualService::class)->publicarPrimerAdjunto($comprobante, $request);
            $this->marcarPrecargaGenerada(
                isset($payload['precarga_comprobante_proveedor_id'])
                    ? (int) $payload['precarga_comprobante_proveedor_id']
                    : null
            );
            $this->sincronizarServicioEnPrecarga($comprobante);
            $this->marcarOrdencompraComprobanteCargado($comprobante);
        });

        if ($estabaContabilizado) {
            try {
                $this->contabilizarService->contabilizar($id);
                $this->ultimosAvisosControles[] = 'Se regeneró el asiento, la cuenta corriente y el sync Anita.';
            } catch (Throwable $e) {
                $this->ultimosAvisosControles[] = 'Quedó en borrador: no se pudo re-contabilizar ('.$e->getMessage().'). Contabilice manualmente.';
            }
        }

        $comprobante = $this->comprobanteRepository->find($id);
        $comprobante = $comprobante->fresh([
            'comprobante_proveedor_conceptos',
            'comprobante_proveedor_cuotas',
            'comprobante_proveedor_archivos',
            'ordencompras',
        ]);
        app(ContratoValidacionAbonoService::class)->asegurarParaComprobante($comprobante);
        app(ComprobanteProveedorDiferenciaCambioAvisoService::class)->sincronizarBorrador($comprobante);
        app(ComprobanteProveedorAnticipoDesvioAvisoService::class)->sincronizarBorrador($comprobante);
        $this->anexarAvisoRepartoCentros($comprobante);

        return $comprobante;
    }

    public function generarBorradorDesdePrecarga(int $precargaId): Comprobante_Proveedor
    {
        return ComprobanteProveedorEscrituraLock::ejecutarSobrePrecarga($precargaId, function () use ($precargaId) {
            return $this->generarBorradorDesdePrecargaConCandado($precargaId);
        });
    }

    private function generarBorradorDesdePrecargaConCandado(int $precargaId): Comprobante_Proveedor
    {
        // Lock de fila sobre la precarga + rechequeo: el unique de precarga_id es la red de
        // seguridad; esto evita el error confuso al operador cuando el segundo clic llega tarde.
        $existente = DB::transaction(function () use ($precargaId) {
            Precarga_Comprobante_Proveedor::query()->whereKey($precargaId)->lockForUpdate()->first();

            return Comprobante_Proveedor::query()
                ->where('precarga_comprobante_proveedor_id', $precargaId)
                ->lockForUpdate()
                ->first();
        });

        if ($existente) {
            throw new RuntimeException(
                'Ya existe un comprobante (#'.$existente->id.') vinculado a esta precarga.'
            );
        }

        $prefill = $this->prefillService->desdePrecarga($precargaId);
        $data = $prefill['data'];

        $payload = $this->payloadCabeceraDesdeModelo($data);
        $payload['origen_entrada'] = $this->origenComprobanteDesdePrecarga($precargaId);
        $payload['identificacion_proveedor_cuit'] = ComprobanteProveedorUnicidadSupport::resolverCuitDigitos(
            isset($payload['proveedor_id']) ? (int) $payload['proveedor_id'] : null,
            $payload['proveedor_documento_eventual'] ?? null,
        );
        $payload['creousuario_id'] = Auth::id();
        $payload['estado'] = ComprobanteProveedorEstados::BORRADOR;
        // Respeta la fecha que armó el prefill (en Ferli + IA, la de la factura).
        // Vacía o posterior a hoy queda en el tope del alta.
        $payload['fechaiva'] = ComprobanteProveedorFechaContableSupport::resolverEnCarga(
            $data->fechaiva ?? null,
            null,
        );

        $this->assertPeriodoContablePermitido($payload);
        $this->assertFechaComprobanteCarga($payload);
        $this->assertProveedorSuspendidoPermitido($payload);

        ComprobanteProveedorCondicionPagoNcNdSupport::assertPermitida(
            (int) ($payload['tipotransaccion_compra_id'] ?? 0),
            isset($payload['condicionpago_id']) ? (int) $payload['condicionpago_id'] : null,
            ComprobanteProveedorCondicionPagoNcNdSupport::cantidadCuotasPlan($prefill['cuotas'] ?? []),
        );

        ComprobanteProveedorUnicidadSupport::assertUnico(
            (int) $payload['empresa_id'],
            (int) $payload['tipotransaccion_compra_id'],
            (string) $payload['letra'],
            (int) $payload['sucursal'],
            (int) $payload['numerocomprobante'],
            isset($payload['proveedor_id']) ? (int) $payload['proveedor_id'] : null,
            $payload['proveedor_documento_eventual'] ?? null,
            null,
            $precargaId,
            $payload['numerocae'] ?? null,
            $payload['tipo_autorizacion'] ?? null,
            (bool) ($payload['es_fce'] ?? false),
        );

        $seleccionCom = $prefill['recepciones_seleccionadas'] ?? [];
        if (! is_array($seleccionCom)) {
            $seleccionCom = [];
        }
        $ordencompra = $data->ordencompras
            ?? (($payload['ordencompra_id'] ?? null)
                ? Ordencompra::query()->find((int) $payload['ordencompra_id'])
                : null);
        $modoCarga = (string) ($payload['modo_carga'] ?? '');
        if ($ordencompra) {
            $tieneCom = $this->recepcionesSupport
                ->listarDisponibles((int) $ordencompra->id, null, false)
                ->isNotEmpty();
            $tipoDoc = OrdencompraLegajoDocumentoTipoSupport::desdeTipotransaccionId(
                (int) ($payload['tipotransaccion_compra_id'] ?? 0)
            );
            $politica = ComprobanteProveedorFlujoOcComFacSupport::resolverPolitica(
                $ordencompra,
                $tieneCom,
                (string) ($payload['fechacomprobante'] ?? now()->format('Y-m-d')),
                $tipoDoc
            );
            $modoCarga = ComprobanteProveedorFlujoOcComFacSupport::modoCargaSugerido($politica, $modoCarga);
            $payload['modo_carga'] = $modoCarga;

            $condicionivaId = Proveedor::query()->whereKey((int) ($payload['proveedor_id'] ?? 0))->value('condicioniva_id');
            $conceptos = collect($prefill['conceptos'] ?? [])->map(function ($linea) {
                $conceptoId = (int) ($linea->concepto_ivacompra_id ?? 0);
                if ($conceptoId > 0 && empty($linea->concepto_ivacompras)) {
                    $linea->setRelation(
                        'concepto_ivacompras',
                        $this->conceptoIvacompraRepository->find($conceptoId)
                    );
                }

                return $linea;
            });
            $resultadoControles = $this->controlesLegajo->validarYAplicar(
                $ordencompra,
                $modoCarga,
                $seleccionCom,
                (float) ($payload['cotizacion'] ?? 1),
                (int) ($payload['moneda_id'] ?? 1),
                (string) ($payload['fechacomprobante'] ?? now()->format('Y-m-d')),
                (string) ($payload['letra'] ?? ''),
                $condicionivaId !== null ? (int) $condicionivaId : null,
                (float) ($payload['total'] ?? 0),
                (float) ($payload['subtotal'] ?? 0),
                $conceptos,
                null,
                false, // borrador desde precarga: no bloquear por diferencia COM
                $prefill['articulos'] ?? collect(),
                $tipoDoc,
                isset($payload['precarga_comprobante_proveedor_id'])
                    ? ((int) $payload['precarga_comprobante_proveedor_id'] ?: null)
                    : null,
            );
            $this->aplicarResultadoControles($resultadoControles);
            $idsEfectivos = $resultadoControles['recepcion_ids_efectivos'] ?? [];
            if (is_array($idsEfectivos) && $idsEfectivos !== []) {
                $prefill['recepciones_seleccionadas'] = $idsEfectivos;
            }
        }

        $lineasCompliance = ComprobanteProveedorConceptosIvaCoherenciaSupport::lineasDesdeArrays(
            collect($prefill['conceptos'] ?? [])->pluck('concepto_ivacompra_id')->all(),
            collect($prefill['conceptos'] ?? [])->pluck('monto')->all(),
        );
        $resultadoCompliance = $this->complianceValidacion->validarAlGrabar($payload, $lineasCompliance);
        // Borrador desde precarga/PDF+IA: no bloquear por ARCA; marcar para revisar.
        if (! ($resultadoCompliance['ok'] ?? true)) {
            $payload['pararevisar'] = true;
            $this->ultimosAvisosControles = array_values(array_unique(array_merge(
                $this->ultimosAvisosControles,
                $resultadoCompliance['errores'] ?? [],
                $resultadoCompliance['avisos'] ?? [],
                ['Comprobante dejado en borrador para revisar (constatación ARCA u otros controles).'],
            )));
        } else {
            $this->aplicarResultadoCompliance($resultadoCompliance);
        }
        $this->anexarAvisoProveedorSuspendido($payload);

        ComprobanteProveedorPrecargaTotalSupport::assertCuadraConPrecarga(
            $precargaId > 0 ? $precargaId : null,
            (float) ($payload['total'] ?? 0),
        );

        try {
            $comprobante = $this->comprobanteRepository->create($payload);
        } catch (Throwable $e) {
            ComprobanteProveedorUnicidadSupport::relevarViolacionUnicidad(
                $e,
                (int) $payload['empresa_id'],
                (int) $payload['tipotransaccion_compra_id'],
                (string) $payload['letra'],
                (int) $payload['sucursal'],
                (int) $payload['numerocomprobante'],
                isset($payload['proveedor_id']) ? (int) $payload['proveedor_id'] : null,
                $payload['proveedor_documento_eventual'] ?? null,
                null,
                (bool) ($payload['es_fce'] ?? false),
            );
            throw $e;
        }

        foreach ($prefill['conceptos'] as $i => $concepto) {
            $this->conceptoRepository->create([
                'comprobante_proveedor_id' => $comprobante->id,
                'concepto_ivacompra_id' => $concepto->concepto_ivacompra_id,
                'orden' => $i + 1,
                'monto' => $concepto->monto,
            ]);
        }
        ComprobanteProveedorConceptoCcRepetidoSupport::assertComprobante($comprobante->fresh([
            'comprobante_proveedor_conceptos',
            'comprobante_proveedor_debe_gastos',
        ]) ?? $comprobante);

        foreach ($prefill['articulos'] ?? [] as $i => $articulo) {
            Comprobante_Proveedor_Articulo::query()->create([
                'comprobante_proveedor_id' => $comprobante->id,
                'orden' => $i + 1,
                'articulo_id' => $articulo->articulo_id ?: null,
                'sku' => $articulo->sku ?: null,
                'codigo_proveedor' => $articulo->codigo_proveedor ?: null,
                'descripcion' => $articulo->descripcion ?: null,
                'cantidad' => (float) ($articulo->cantidad ?? 0),
                'precio_unitario' => (float) ($articulo->precio_unitario ?? 0),
            ]);
        }

        $this->vencimientoCabeceraEsFallback = ComprobanteProveedorFechaContableSupport::formatear(
            Precarga_Comprobante_Proveedor::query()->whereKey($precargaId)->value('fechavencimiento')
        ) === null;

        $this->persistirCuotasDesdeArray($comprobante, $prefill['cuotas']);
        $this->vincularRecepcionesDesdePrefill($comprobante, $prefill);
        $this->assertCentrosCostoHabilitadosAlGrabar($comprobante->fresh() ?? $comprobante);
        $this->registrarEstadoInicial($comprobante);
        $this->vincularArchivoPrecarga($comprobante);
        $this->marcarPrecargaGenerada($precargaId);
        $this->marcarOrdencompraComprobanteCargado($comprobante);

        return $comprobante->fresh([
            'comprobante_proveedor_recepciones',
            'comprobante_proveedor_conceptos',
            'comprobante_proveedor_articulos',
        ]);
    }

    /** @param array<string, mixed> $prefill */
    private function vincularRecepcionesDesdePrefill(Comprobante_Proveedor $comprobante, array $prefill): void
    {
        $seleccionadas = $prefill['recepciones_seleccionadas'] ?? [];
        if ($seleccionadas === [] || $comprobante->modo_carga !== ComprobanteProveedorModoCarga::ASIGNA_RECEPCION) {
            return;
        }

        $ordencompraId = (int) ($comprobante->ordencompra_id ?? 0);
        if ($ordencompraId <= 0) {
            return;
        }

        $this->recepcionesSupport->sincronizar(
            (int) $comprobante->id,
            $ordencompraId,
            $seleccionadas,
            $this->contextoLegajoDesdeComprobante($comprobante),
        );
    }

    /** @return array{proveedor_id: int, empresa_id: int, sector_legajocompra_id: int|null}|null */
    private function contextoLegajoDesdeComprobante(Comprobante_Proveedor $comprobante): ?array
    {
        $proveedorId = (int) ($comprobante->proveedor_id ?? 0);
        $empresaId = (int) ($comprobante->empresa_id ?? 0);
        if ($proveedorId <= 0 || $empresaId <= 0) {
            return null;
        }

        $comprobante->loadMissing('ordencompras');
        $sectorId = $comprobante->ordencompras?->sector_legajocompra_id;

        return [
            'proveedor_id' => $proveedorId,
            'empresa_id' => $empresaId,
            'sector_legajocompra_id' => $sectorId ? (int) $sectorId : null,
        ];
    }

    /** @return array<string, mixed> */
    private function payloadCabeceraDesdeModelo(Comprobante_Proveedor $data): array
    {
        $payload = $data->only($data->getFillable());
        $payload['es_fce'] = (bool) ($payload['es_fce'] ?? false);
        $payload['pararevisar'] = (bool) ($payload['pararevisar'] ?? false);

        return $payload;
    }

    /** @return array<string, mixed> */
    private function armarPayloadCabecera(Request $request): array
    {
        $precargaId = (int) $request->input('precarga_comprobante_proveedor_id', 0);
        $ordencompraId = (int) $request->input('ordencompra_id', 0);

        $origen = (string) $request->input(
            'origen_entrada',
            ComprobanteProveedorOrigenEntrada::resolver(
                $precargaId ?: null,
                $ordencompraId ?: null,
            ),
        );

        $modoCarga = (string) $request->input('modo_carga', ComprobanteProveedorModoCarga::SIN_RECEPCION);
        if (! in_array($modoCarga, ComprobanteProveedorModoCarga::todos(), true)) {
            $modoCarga = ComprobanteProveedorModoCarga::SIN_RECEPCION;
        }

        $asigServicio = ComprobanteProveedorServicioSupport::resolverAsignacion(
            $request->input('proveedor_servicio_id'),
            (int) $request->input('proveedor_id'),
            $request->input('servicio_cliente')
        );

        return [
            'empresa_id' => (int) $request->input('empresa_id'),
            'proveedor_id' => (int) $request->input('proveedor_id'),
            'proveedor_servicio_id' => $asigServicio['proveedor_servicio_id'],
            'servicio_cliente' => $asigServicio['servicio_cliente'],
            'identificacion_proveedor_cuit' => ComprobanteProveedorUnicidadSupport::resolverCuitDigitos(
                (int) $request->input('proveedor_id'),
                null,
            ),
            'tipotransaccion_compra_id' => (int) $request->input('tipotransaccion_compra_id'),
            'ordencompra_id' => $ordencompraId > 0 ? $ordencompraId : null,
            'ordencompra_comprobante_id' => (int) $request->input('ordencompra_comprobante_id', 0) ?: null,
            'precarga_comprobante_proveedor_id' => $precargaId > 0 ? $precargaId : null,
            'condicionpago_id' => (int) $request->input('condicionpago_id', 0) ?: null,
            'provincia_destino_id' => ComprobanteProveedorProvinciaDestinoSupport::idDesdeRequest(
                $request->input('provincia_destino_id')
            ),
            'letra' => strtoupper(substr((string) $request->input('letra'), 0, 1)),
            'sucursal' => (int) $request->input('sucursal'),
            'numerocomprobante' => (int) $request->input('numerocomprobante'),
            'fechacomprobante' => $request->input('fechacomprobante'),
            'fechaiva' => $request->input('fechaiva'),
            'fechavencimiento' => $request->input('fechavencimiento'),
            'fecharecepcion' => $request->input('fecharecepcion'),
            ...$this->totalesCabeceraDesdeRequest($request),
            'moneda_id' => (int) $request->input('moneda_id', 1),
            'cotizacion' => ComprobanteProveedorCotizacionSupport::cotizacionParaGrabar(
                (int) $request->input('moneda_id', 1),
                MontoEsArSupport::parse($request->input('cotizacion', 1)) ?: 1.0,
                substr((string) $request->input('fechacomprobante'), 0, 10),
            ),
            'numerocae' => $request->input('numerocae'),
            'tipo_autorizacion' => ComprobanteProveedorTipoAutorizacion::resolverAlGrabar(
                $request->input('tipo_autorizacion'),
                $request->input('numerocae'),
            ),
            'fechavencimientocae' => $request->input('fechavencimientocae'),
            'es_fce' => $request->boolean('es_fce'),
            'leyenda' => $this->leyendaConServicioSiVacia(
                $request->input('leyenda'),
                $asigServicio
            ),
            'modo_carga' => $modoCarga,
            'origen_entrada' => $origen,
            'pararevisar' => $request->boolean('pararevisar'),
        ];
    }

    /**
     * El total y el subtotal de pantalla son readonly. Si llegan en 0 y hay conceptos con importe,
     * se toma la suma de los renglones para no grabar una cabecera vacía.
     *
     * @return array{subtotal: float, total: float}
     */
    private function totalesCabeceraDesdeRequest(Request $request): array
    {
        $subtotal = MontoEsArSupport::parse($request->input('subtotal', 0));
        $total = MontoEsArSupport::parse($request->input('total', 0));
        $ids = array_values((array) $request->input('concepto_ivacompra_ids', []));
        $montos = array_values((array) $request->input('montos', []));
        $suma = 0.0;
        $sumaNeto = 0.0;
        $idsConsulta = [];
        foreach ($ids as $id) {
            if ((int) $id > 0) {
                $idsConsulta[] = (int) $id;
            }
        }
        $tipos = $idsConsulta === []
            ? []
            : DB::table('concepto_ivacompra')->whereIn('id', array_unique($idsConsulta))->pluck('tipoconcepto', 'id')->all();
        foreach ($ids as $i => $id) {
            $id = (int) $id;
            if ($id <= 0) {
                continue;
            }
            $monto = MontoEsArSupport::parse($montos[$i] ?? 0);
            $suma += $monto;
            if (ComprobanteProveedorConceptoIvaTipos::esNeto((string) ($tipos[$id] ?? ''))) {
                $sumaNeto += $monto;
            }
        }
        $suma = round($suma, 2);
        $sumaNeto = round($sumaNeto, 2);
        if (abs($total) < 0.005 && abs($suma) >= 0.005) {
            $total = $suma;
        }
        if (abs($subtotal) < 0.005 && abs($sumaNeto) >= 0.005) {
            $subtotal = $sumaNeto;
        }

        return ['subtotal' => $subtotal, 'total' => $total];
    }

    /**
     * @param  array{proveedor_servicio_id: ?int, servicio_cliente: ?string}  $asigServicio
     */
    private function leyendaConServicioSiVacia(mixed $leyenda, array $asigServicio): ?string
    {
        $texto = trim((string) ($leyenda ?? ''));
        if ($texto !== '') {
            return $texto;
        }

        $id = $asigServicio['proveedor_servicio_id'] ?? null;
        if ($id) {
            $serv = \App\Models\Compras\Proveedor_Servicio::query()->find($id);
            if ($serv) {
                return ComprobanteProveedorServicioSupport::leyendaSugerida($serv);
            }
        }

        return ComprobanteProveedorServicioSupport::leyendaDesdeCliente($asigServicio['servicio_cliente'] ?? null)
            ?? ($leyenda !== null ? $texto : null);
    }

    private function sincronizarServicioEnPrecarga(Comprobante_Proveedor $comprobante): void
    {
        $precargaId = (int) ($comprobante->precarga_comprobante_proveedor_id ?? 0);
        if ($precargaId <= 0) {
            return;
        }

        Precarga_Comprobante_Proveedor::query()
            ->whereKey($precargaId)
            ->update([
                'proveedor_servicio_id' => $comprobante->proveedor_servicio_id
                    ? (int) $comprobante->proveedor_servicio_id
                    : null,
                'servicio_cliente' => filled($comprobante->servicio_cliente ?? null)
                    ? (string) $comprobante->servicio_cliente
                    : null,
            ]);
    }

    /** @param  array<string, mixed>  $payload */
    private function assertProveedorServicioAsignado(array $payload): void
    {
        $errores = ComprobanteProveedorServicioSupport::erroresAsignacion(
            $payload['proveedor_servicio_id'] ?? null,
            isset($payload['proveedor_id']) ? (int) $payload['proveedor_id'] : null,
            $payload['servicio_cliente'] ?? null
        );
        if ($errores !== []) {
            throw new RuntimeException($errores[0]);
        }
    }

    /**
     * Factura con pagos: se cambian cuentas, centros de costo y el desglose de conceptos.
     * El total, la deuda con el proveedor, las cuotas y las aplicaciones quedan.
     */
    private function reimputarCuentasConservandoPagos(Request $request, Comprobante_Proveedor $comprobante): Comprobante_Proveedor
    {
        if ((string) ($comprobante->origen_entrada ?? '') === ComprobanteProveedorOrigenEntrada::ANITA_IMPORT) {
            throw new RuntimeException(
                'No se puede cambiar la imputación: el comprobante entró por importación Anita.'
            );
        }
        if (ComprobanteProveedorReversoAsientoEspejoSupport::aplica($comprobante)) {
            throw new RuntimeException(
                'No se puede cambiar la imputación de un reverso: el asiento copia el de la factura de origen.'
            );
        }
        if ($comprobante->estado !== ComprobanteProveedorEstados::CONTABILIZADO
            || (int) ($comprobante->asiento_id ?? 0) <= 0) {
            throw new RuntimeException(
                'No se puede cambiar la imputación: el comprobante tiene pagos y no está contabilizado.'
            );
        }
        if (! TipotransaccionCompraAsientoSupport::generaDesdeComprobante($comprobante)) {
            throw new RuntimeException('Este tipo de comprobante no lleva asiento contable.');
        }

        // Reimputar reemplaza el asiento: el cierre de cuentas a pagar aplica igual.
        $this->assertPeriodoContablePermitido([
            'empresa_id' => $comprobante->empresa_id,
            'fechaiva' => ComprobanteProveedorFechaContableSupport::fechaYmd($comprobante),
        ]);

        $comprobante->loadMissing([
            'comprobante_proveedor_conceptos.concepto_ivacompras',
            'comprobante_proveedor_debe_gastos',
        ]);

        $totalGuardado = round(abs((float) ($comprobante->total ?? 0)), 2);
        $lineas = $this->lineasConceptosConservandoTotal($request, $totalGuardado);
        $cambiaConceptos = $this->conceptosCambian($comprobante, $lineas);
        if ($cambiaConceptos) {
            // El tipo y la OC son los grabados: con pagos la cabecera no se modifica.
            $request->merge([
                'tipotransaccion_compra_id' => (int) $comprobante->tipotransaccion_compra_id,
                'ordencompra_id' => (int) ($comprobante->ordencompra_id ?? 0) ?: null,
            ]);
            $this->alinearConceptosAlTipo($request);
            $lineas = $this->lineasConceptosConservandoTotal($request, $totalGuardado);
        }
        ComprobanteProveedorConceptoCcRepetidoSupport::assertLineasConcepto($lineas, null, $comprobante);

        $snapshotConceptos = [];
        foreach ($comprobante->comprobante_proveedor_conceptos as $fila) {
            $snapshotConceptos[(int) $fila->id] = [
                'concepto_ivacompra_id' => (int) $fila->concepto_ivacompra_id,
                'orden' => (int) ($fila->orden ?? 0),
                'monto' => $fila->monto,
                'cuentacontabledebe_id' => $fila->cuentacontabledebe_id,
                'centrocosto_id' => $fila->centrocosto_id,
            ];
        }
        $subtotalAnterior = $comprobante->subtotal;
        $concmovAnterior = $this->lineasConcmov($comprobante);
        if ($cambiaConceptos) {
            app(ComprobanteProveedorAnitaSyncService::class)->assertConceptosCoinciden($comprobante, $concmovAnterior);
        }
        $snapshotGastos = $comprobante->comprobante_proveedor_debe_gastos
            ->map(static fn ($fila) => [
                'orden' => (int) ($fila->orden ?? 0),
                'cuentacontable_id' => (int) ($fila->cuentacontable_id ?? 0),
                'importe' => (float) ($fila->importe ?? 0),
                'centrocosto_id' => (int) ($fila->centrocosto_id ?? 0) ?: null,
            ])
            ->values()
            ->all();

        $payloadAnterior = [];
        $payloadNuevo = [];
        $totalTexto = number_format($totalGuardado, 2, ',', '.');

        DB::transaction(function () use ($request, $comprobante, $lineas, $cambiaConceptos, $totalGuardado, &$payloadAnterior, &$payloadNuevo) {
            if ($cambiaConceptos) {
                $comprobante = $this->reemplazarConceptosConMismoTotal($request, $comprobante, $lineas);
            } else {
                $this->aplicarCuentasYCentrosSinCambiarMontos($comprobante, $lineas);
            }
            if ($request->exists('debe_gasto_cuenta_ids') || $request->exists('debe_gasto_importes')) {
                $this->sincronizarDebeGastos($request, $comprobante);
            } elseif ($cambiaConceptos) {
                $this->assertRepartoGuardadoCuadraConNeto($comprobante);
            }

            $fresco = $this->comprobanteRepository->find((int) $comprobante->id);
            if (! $fresco) {
                throw new RuntimeException('Comprobante de proveedor inexistente.');
            }
            $this->assertCentrosCostoHabilitadosAlGrabar($fresco);

            $preview = $this->asientoService->armarPreview($fresco);
            $totalTras = round(abs((float) ($fresco->total ?? 0)), 2);
            if (abs($totalTras - $totalGuardado) > 0.01) {
                throw new RuntimeException(
                    'No se puede actualizar: el comprobante tiene pagos y el monto total pasaría de '
                    .number_format($totalGuardado, 2, ',', '.')
                    .' a '.number_format($totalTras, 2, ',', '.')
                    .'. Puede cambiar conceptos, cuentas y centros de costo mientras el total quede igual.'
                );
            }
            if (! empty($preview['cuentas_pendientes'])) {
                throw new RuntimeException(
                    'Falta indicar la cuenta contable del neto en la solapa Asiento contable.'
                );
            }

            $payloadAnterior = $this->asientoService->reemplazarLineasAsientoErp(
                $fresco,
                $preview['payload_asiento']
            );
            $payloadNuevo = $preview['payload_asiento'];
            if ($cambiaConceptos) {
                $this->assertDeudaProveedorSinCambios($payloadAnterior, $payloadNuevo);
            }
        });

        $fresco = $this->comprobanteRepository->find((int) $comprobante->id);
        if (! $fresco) {
            throw new RuntimeException('Comprobante de proveedor inexistente.');
        }

        if (ComprobanteProveedorAnitaBridgeGate::escrituraHabilitada()) {
            try {
                $this->asientoService->empujarCtamovAsientoGrabado($fresco, $payloadNuevo);
                if ($cambiaConceptos) {
                    app(ComprobanteProveedorAnitaSyncService::class)->resyncConceptos($fresco, $concmovAnterior);
                }
            } catch (Throwable $e) {
                $this->restaurarImputacionTrasFalloAnita(
                    (int) $comprobante->id,
                    $snapshotConceptos,
                    $snapshotGastos,
                    $payloadAnterior,
                    $cambiaConceptos,
                    $subtotalAnterior,
                );
                throw new RuntimeException(
                    'No se pudo actualizar Anita ('.$e->getMessage()
                    .'). La imputación volvió a la anterior. El total sigue en '.$totalTexto.'.'
                );
            }
        } else {
            $this->ultimosAvisosControles[] = 'El asiento del ERP quedó actualizado. Anita no se regrabó: la escritura del bridge está apagada.';
        }

        Comprobante_Proveedor_Estado::query()->create([
            'comprobante_proveedor_id' => (int) $comprobante->id,
            'fecha' => now()->format('Y-m-d'),
            'estado' => ComprobanteProveedorEstados::CONTABILIZADO,
            'usuario_id' => Auth::id(),
            'observacion' => ($cambiaConceptos ? 'Conceptos e imputación actualizados' : 'Imputación actualizada')
                .' con pagos aplicados. El total '.$totalTexto
                .' y la cuenta corriente no se modificaron.',
        ]);

        if ($cambiaConceptos) {
            $this->ultimosAvisosControles = array_merge($this->ultimosAvisosControles, $this->avisosConceptosTipo);
        }
        $this->ultimosAvisosControles[] = ($cambiaConceptos
            ? 'Se actualizaron los conceptos y el asiento. El monto total ('
            : 'Se actualizaron las cuentas del asiento. El monto total (')
            .$totalTexto.') y los pagos quedaron igual.';
        $this->anexarAvisoRepartoCentros($fresco);

        return $fresco->fresh([
            'comprobante_proveedor_conceptos',
            'comprobante_proveedor_cuotas',
            'comprobante_proveedor_archivos',
            'ordencompras',
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lineasConceptosConservandoTotal(Request $request, float $totalGuardado): array
    {
        $lineas = ComprobanteProveedorConceptosIvaCoherenciaSupport::lineasDesdeArrays(
            $request->input('concepto_ivacompra_ids', []),
            $request->input('montos', []),
            $request->input('cuentacontabledebe_ids', []),
            $request->input('concepto_centrocosto_ids', []),
        );
        if ($lineas === []) {
            throw new RuntimeException(
                'No se puede actualizar: no llegaron los conceptos de la factura.'
            );
        }

        $suma = round(array_sum(array_map(static fn (array $l) => (float) ($l['monto'] ?? 0), $lineas)), 2);
        if (abs($suma - $totalGuardado) > 0.01) {
            throw new RuntimeException(
                'No se puede actualizar: el comprobante tiene pagos y el monto total pasaría de '
                .number_format($totalGuardado, 2, ',', '.')
                .' a '.number_format($suma, 2, ',', '.')
                .'. Puede cambiar conceptos, cuentas y centros de costo mientras el total quede igual.'
            );
        }

        return $lineas;
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     */
    private function conceptosCambian(Comprobante_Proveedor $comprobante, array $lineas): bool
    {
        $guardados = $comprobante->comprobante_proveedor_conceptos
            ->filter(static fn ($fila) => abs((float) ($fila->monto ?? 0)) >= 0.0001)
            ->sortBy(static fn ($fila) => sprintf('%08d-%08d', (int) ($fila->orden ?? 0), (int) $fila->id))
            ->values();

        if ($guardados->count() !== count($lineas)) {
            return true;
        }
        foreach ($guardados as $i => $fila) {
            if ((int) ($fila->concepto_ivacompra_id ?? 0) !== (int) ($lineas[$i]['concepto_ivacompra_id'] ?? 0)
                || abs((float) ($fila->monto ?? 0) - (float) ($lineas[$i]['monto'] ?? 0)) >= 0.005) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     */
    private function reemplazarConceptosConMismoTotal(
        Request $request,
        Comprobante_Proveedor $comprobante,
        array $lineas,
    ): Comprobante_Proveedor {
        EloquentAuditDeleteSupport::each(
            Comprobante_Proveedor_Concepto::query()->where('comprobante_proveedor_id', (int) $comprobante->id)
        );
        $this->sincronizarConceptos($request, $comprobante);

        // Sin las relaciones viejas: el reparto de gasto y el asiento se calculan con los conceptos nuevos.
        $fresco = $this->comprobanteRepository->find((int) $comprobante->id)?->fresh();
        if (! $fresco) {
            throw new RuntimeException('Comprobante de proveedor inexistente.');
        }
        $totales = ComprobanteProveedorConceptosIvaCoherenciaSupport::totalesCabeceraDesdeLineas($lineas);
        if ($totales !== null) {
            $fresco->subtotal = $totales['subtotal'];
            $fresco->save();
        }

        return $fresco;
    }

    /**
     * El formulario no mandó el reparto de gasto: el que está grabado tiene que sumar el neto nuevo.
     */
    private function assertRepartoGuardadoCuadraConNeto(Comprobante_Proveedor $comprobante): void
    {
        $reparto = ComprobanteProveedorDebeGastoSupport::lineasDesdeComprobante($comprobante);
        if ($reparto === [] || ! $this->modoPermiteRepartoGasto($comprobante)) {
            return;
        }

        $comprobante->loadMissing('comprobante_proveedor_conceptos.concepto_ivacompras');
        ConceptoIvacompraFormulaSupport::inferirTiposYTasasEnColeccion(
            $comprobante->comprobante_proveedor_conceptos
                ->map(static fn ($l) => $l->concepto_ivacompras)
                ->filter()
                ->keyBy('id')
        );
        ComprobanteProveedorDebeGastoSupport::assertSumaCuadraConNeto(
            $reparto,
            ComprobanteProveedorDebeGastoSupport::totalNetoImputable($comprobante)
        );
    }

    /**
     * Los pagos están aplicados contra esa deuda: el asiento nuevo tiene que dejarla igual.
     *
     * @param  array<string, mixed>  $anterior
     * @param  array<string, mixed>  $nuevo
     */
    private function assertDeudaProveedorSinCambios(array $anterior, array $nuevo): void
    {
        $cuentas = [];
        foreach ($nuevo['origenes'] ?? [] as $i => $origen) {
            if ($origen === 'proveedor') {
                $cuentas[(int) ($nuevo['cuentacontable_ids'][$i] ?? 0)] = true;
            }
        }
        $saldo = static function (array $payload) use ($cuentas): float {
            $suma = 0.0;
            foreach ($payload['cuentacontable_ids'] ?? [] as $i => $cuentaId) {
                if (isset($cuentas[(int) $cuentaId])) {
                    $suma += (float) ($payload['debes'][$i] ?? 0) - (float) ($payload['haberes'][$i] ?? 0);
                }
            }

            return round($suma, 2);
        };

        if ($cuentas === [] || abs($saldo($anterior) - $saldo($nuevo)) > 0.01) {
            throw new RuntimeException(
                'No se puede actualizar: el comprobante tiene pagos y el asiento nuevo cambiaría la deuda con el proveedor.'
            );
        }
    }

    /**
     * @return list<array{concepto: int, importe: float}>  código Anita e importe
     */
    private function lineasConcmov(Comprobante_Proveedor $comprobante): array
    {
        $comprobante->loadMissing('comprobante_proveedor_conceptos.concepto_ivacompras');

        return $comprobante->comprobante_proveedor_conceptos
            ->map(static fn ($fila): array => [
                'concepto' => (int) ($fila->concepto_ivacompras?->codigo ?? 0),
                'importe' => (float) $fila->monto,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     */
    private function aplicarCuentasYCentrosSinCambiarMontos(Comprobante_Proveedor $comprobante, array $lineas): void
    {
        $comprobante->loadMissing(['comprobante_proveedor_conceptos.concepto_ivacompras']);
        $filas = $comprobante->comprobante_proveedor_conceptos
            ->filter(static fn ($fila) => abs((float) ($fila->monto ?? 0)) >= 0.0001)
            ->sortBy(static fn ($fila) => sprintf('%08d-%08d', (int) ($fila->orden ?? 0), (int) $fila->id))
            ->values();

        foreach ($filas as $i => $fila) {
            $linea = $lineas[$i] ?? null;
            if (! is_array($linea)) {
                continue;
            }
            $concepto = $fila->concepto_ivacompras;
            if (! $concepto) {
                throw new RuntimeException('Concepto IVA compra del renglón '.$fila->id.' inexistente.');
            }

            $cuentaDebeId = ! empty($linea['cuentacontabledebe_id'])
                ? (int) $linea['cuentacontabledebe_id']
                : null;
            if (ComprobanteProveedorConceptoIvaTipos::esImpuesto((string) ($concepto->tipoconcepto ?? ''))) {
                $empresaId = (int) ($comprobante->empresa_id ?? 0);
                $maestro = (int) $concepto->cuentacontableDebeIdParaEmpresa(
                    $empresaId > 0 ? $empresaId : null
                );
                if ($maestro > 0) {
                    $cuentaDebeId = $maestro;
                }
            }
            if ($cuentaDebeId > 0 && ComprobanteProveedorNetoCuentaIvaSupport::aplicaAConcepto(
                (string) ($concepto->tipoconcepto ?? ''),
                (string) ($concepto->codigo ?? '')
            )) {
                ComprobanteProveedorNetoCuentaIvaSupport::assertCuentaIdPermitidaParaNeto(
                    $cuentaDebeId,
                    'el neto «'.$concepto->nombre.'»'
                );
            }

            $fila->cuentacontabledebe_id = $cuentaDebeId;
            $fila->centrocosto_id = ! empty($linea['centrocosto_id'])
                ? (int) $linea['centrocosto_id']
                : null;
            $fila->save();
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $snapshotConceptos  fila completa por id
     * @param  list<array{orden: int, cuentacontable_id: int, importe: float, centrocosto_id: ?int}>  $snapshotGastos
     * @param  array<string, mixed>  $payloadAnterior
     */
    private function restaurarImputacionTrasFalloAnita(
        int $comprobanteId,
        array $snapshotConceptos,
        array $snapshotGastos,
        array $payloadAnterior,
        bool $cambiaConceptos = false,
        mixed $subtotalAnterior = null,
    ): void {
        $comprobante = $this->comprobanteRepository->find($comprobanteId);
        if (! $comprobante) {
            return;
        }
        $concmovNuevo = $cambiaConceptos ? $this->lineasConcmov($comprobante) : [];

        DB::transaction(function () use ($comprobante, $snapshotConceptos, $snapshotGastos, $payloadAnterior, $cambiaConceptos, $subtotalAnterior) {
            if ($cambiaConceptos) {
                EloquentAuditDeleteSupport::each(
                    Comprobante_Proveedor_Concepto::query()->where('comprobante_proveedor_id', (int) $comprobante->id)
                );
                foreach ($snapshotConceptos as $previo) {
                    Comprobante_Proveedor_Concepto::query()->create(
                        ['comprobante_proveedor_id' => (int) $comprobante->id] + $previo
                    );
                }
                $comprobante->subtotal = $subtotalAnterior;
                $comprobante->save();
            }
            foreach ($cambiaConceptos ? [] : $snapshotConceptos as $conceptoFilaId => $previo) {
                $filaConcepto = Comprobante_Proveedor_Concepto::query()->find((int) $conceptoFilaId);
                if (! $filaConcepto) {
                    continue;
                }
                $filaConcepto->cuentacontabledebe_id = $previo['cuentacontabledebe_id'];
                $filaConcepto->centrocosto_id = $previo['centrocosto_id'];
                $filaConcepto->save();
            }

            EloquentAuditDeleteSupport::each(
                Comprobante_Proveedor_Debe_Gasto::query()
                    ->where('comprobante_proveedor_id', (int) $comprobante->id)
            );
            foreach ($snapshotGastos as $fila) {
                Comprobante_Proveedor_Debe_Gasto::query()->create([
                    'comprobante_proveedor_id' => (int) $comprobante->id,
                    'orden' => (int) $fila['orden'],
                    'cuentacontable_id' => (int) $fila['cuentacontable_id'],
                    'importe' => (float) $fila['importe'],
                    'centrocosto_id' => $fila['centrocosto_id'],
                ]);
            }

            if ($payloadAnterior !== []) {
                $this->asientoService->reemplazarLineasAsientoErp($comprobante, $payloadAnterior);
            }
        });

        if ($payloadAnterior !== [] && ComprobanteProveedorAnitaBridgeGate::escrituraHabilitada()) {
            try {
                $this->asientoService->empujarCtamovAsientoGrabado($comprobante, $payloadAnterior);
            } catch (Throwable $e) {
                $this->ultimosAvisosControles[] = 'Anita no pudo volver al asiento anterior: '.$e->getMessage();
            }
            if ($cambiaConceptos) {
                try {
                    // Pudo quedar a mitad de camino: se sacan los renglones nuevos y los viejos, y se graban los viejos.
                    $restaurado = $comprobante->fresh();
                    app(ComprobanteProveedorAnitaSyncService::class)->resyncConceptos(
                        $restaurado,
                        array_merge($concmovNuevo, $this->lineasConcmov($restaurado)),
                    );
                } catch (Throwable $e) {
                    $this->ultimosAvisosControles[] = 'Anita no pudo volver a los conceptos anteriores: '.$e->getMessage();
                }
            }
        }
    }

    private function sincronizarConceptos(Request $request, Comprobante_Proveedor $comprobante): void
    {
        $lineas = ComprobanteProveedorConceptosIvaCoherenciaSupport::lineasDesdeArrays(
            $request->input('concepto_ivacompra_ids', []),
            $request->input('montos', []),
            $request->input('cuentacontabledebe_ids', []),
            $request->input('concepto_centrocosto_ids', []),
        );
        // Importes del formulario: no recalcular el gravado desde el IVA.
        $lineas = ComprobanteProveedorConceptosIvaCoherenciaSupport::normalizarYValidar($lineas, [], true);
        $fechaYmd = null;
        if ($comprobante->fechacomprobante instanceof \DateTimeInterface) {
            $fechaYmd = $comprobante->fechacomprobante->format('Y-m-d');
        } elseif (filled($comprobante->fechacomprobante ?? null)) {
            $fechaYmd = substr((string) $comprobante->fechacomprobante, 0, 10);
        }
        $oc = $comprobante->ordencompras
            ?? ((int) ($comprobante->ordencompra_id ?? 0) > 0
                ? Ordencompra::query()->find((int) $comprobante->ordencompra_id)
                : null);
        $lineas = OrdencompraContratoRutaFacturaSupport::rellenarCuentaManualEnLineas($oc, $lineas, $fechaYmd);
        ComprobanteProveedorConceptoCcRepetidoSupport::assertLineasConcepto($lineas, null, $comprobante);

        foreach ($lineas as $i => $linea) {
            $conceptoId = (int) ($linea['concepto_ivacompra_id'] ?? 0);
            if ($conceptoId <= 0) {
                continue;
            }

            $concepto = $this->conceptoIvacompraRepository->find($conceptoId);
            if (! $concepto) {
                throw new RuntimeException('Concepto IVA compra id «'.$conceptoId.'» inexistente.');
            }

            $cuentaDebeId = ! empty($linea['cuentacontabledebe_id'])
                ? (int) $linea['cuentacontabledebe_id']
                : null;
            // Impuestos con cuenta en el maestro: no persistir override del contrato.
            if (ComprobanteProveedorConceptoIvaTipos::esImpuesto((string) ($concepto->tipoconcepto ?? ''))) {
                $empresaId = (int) ($comprobante->empresa_id ?? 0);
                $maestro = (int) $concepto->cuentacontableDebeIdParaEmpresa(
                    $empresaId > 0 ? $empresaId : null
                );
                if ($maestro > 0) {
                    $cuentaDebeId = $maestro;
                }
            }

            if ($cuentaDebeId > 0 && ComprobanteProveedorNetoCuentaIvaSupport::aplicaAConcepto(
                (string) ($concepto->tipoconcepto ?? ''),
                (string) ($concepto->codigo ?? '')
            )) {
                ComprobanteProveedorNetoCuentaIvaSupport::assertCuentaIdPermitidaParaNeto(
                    $cuentaDebeId,
                    'el neto «'.$concepto->nombre.'»'
                );
            }

            $this->conceptoRepository->create([
                'comprobante_proveedor_id' => $comprobante->id,
                'concepto_ivacompra_id' => $concepto->id,
                'orden' => $i + 1,
                'monto' => $linea['monto'] ?? 0,
                'cuentacontabledebe_id' => $cuentaDebeId,
                'centrocosto_id' => ! empty($linea['centrocosto_id'])
                    ? (int) $linea['centrocosto_id']
                    : null,
            ]);
        }
    }

    private function sincronizarDebeGastos(Request $request, Comprobante_Proveedor $comprobante): void
    {
        EloquentAuditDeleteSupport::each(
            Comprobante_Proveedor_Debe_Gasto::query()->where('comprobante_proveedor_id', $comprobante->id)
        );

        $comprobante->loadMissing([
            'comprobante_proveedor_conceptos.concepto_ivacompras',
            'ordencompras',
            'comprobante_proveedor_recepciones.recepcion_proveedores',
            'tipotransaccion_compras',
        ]);

        if (! $this->modoPermiteRepartoGasto($comprobante)) {
            return;
        }

        // Sin campos en el form → sin reparto (queda 1:1 con conceptos).
        if (! $request->exists('debe_gasto_cuenta_ids') && ! $request->exists('debe_gasto_importes')) {
            return;
        }

        $lineas = ComprobanteProveedorDebeGastoSupport::lineasDesdeRequest($request);
        if ($lineas === []) {
            return;
        }

        // Anita suele dejar tipoconcepto N en gravado e IVA: sin inferir, el "neto"
        // suma también la alícuota (ej. 832.700 + 174.867 = 1.007.567) y el assert falla.
        $conceptosParaInferir = ($comprobante->comprobante_proveedor_conceptos ?? collect())
            ->map(static fn ($l) => $l->concepto_ivacompras)
            ->filter()
            ->keyBy('id');
        ConceptoIvacompraFormulaSupport::inferirTiposYTasasEnColeccion($conceptosParaInferir);

        $neto = ComprobanteProveedorDebeGastoSupport::totalNetoImputable($comprobante);
        $lineas = ComprobanteProveedorDebeGastoSupport::depurarDuplicadoPanelClonado($lineas, $neto);
        if ($lineas === []) {
            return;
        }
        ComprobanteProveedorDebeGastoSupport::assertSumaCuadraConNeto($lineas, $neto);
        ComprobanteProveedorConceptoCcRepetidoSupport::assertLineasDebeGasto($lineas, null, $comprobante);
        ComprobanteProveedorNetoCuentaIvaSupport::assertCuentasDebeGasto(
            array_map(static fn (array $l): int => (int) ($l['cuentacontable_id'] ?? 0), $lineas)
        );

        foreach ($lineas as $linea) {
            Comprobante_Proveedor_Debe_Gasto::query()->create([
                'comprobante_proveedor_id' => $comprobante->id,
                'orden' => (int) $linea['orden'],
                'cuentacontable_id' => (int) $linea['cuentacontable_id'],
                'importe' => (float) $linea['importe'],
                'centrocosto_id' => ((int) ($linea['centrocosto_id'] ?? 0)) ?: null,
            ]);
        }

        // Una sola cuenta de gasto: dejarla también en el neto del concepto para Contabilizar
        // (si el assert fallaba antes, el borrador quedaba sin cuentacontabledebe_id).
        $this->aplicarPrimeraCuentaDebeGastoANetosSinCuenta($comprobante, $lineas);
    }

    /**
     * @param  list<array{cuentacontable_id:int, importe:float, centrocosto_id?:int, orden?:int}>  $lineas
     */
    private function aplicarPrimeraCuentaDebeGastoANetosSinCuenta(Comprobante_Proveedor $comprobante, array $lineas): void
    {
        $cuentaId = 0;
        foreach ($lineas as $linea) {
            $cid = (int) ($linea['cuentacontable_id'] ?? 0);
            if ($cid > 0) {
                $cuentaId = $cid;
                break;
            }
        }
        if ($cuentaId <= 0) {
            return;
        }

        $comprobante->loadMissing(['comprobante_proveedor_conceptos.concepto_ivacompras']);
        foreach ($comprobante->comprobante_proveedor_conceptos ?? [] as $filaConcepto) {
            if ((int) ($filaConcepto->cuentacontabledebe_id ?? 0) > 0) {
                continue;
            }
            $concepto = $filaConcepto->concepto_ivacompras;
            $tipo = (string) ($concepto?->tipoconcepto ?? '');
            $codigo = (string) ($concepto?->codigo ?? '');
            if (! ComprobanteProveedorConceptoIvaTipos::esNetoMercaderia($tipo, $codigo)
                && ! ComprobanteProveedorConceptoIvaTipos::esExento($tipo, $codigo)) {
                continue;
            }
            if (ComprobanteProveedorConceptoIvaTipos::esImpuesto($tipo)) {
                continue;
            }
            $filaConcepto->cuentacontabledebe_id = $cuentaId;
            $filaConcepto->save();
        }
    }

    private function modoPermiteRepartoGasto(Comprobante_Proveedor $comprobante): bool
    {
        return ComprobanteProveedorDebeGastoSupport::permiteParaComprobante($comprobante);
    }

    private function sincronizarArticulos(Request $request, Comprobante_Proveedor $comprobante): void
    {
        $input = $request->all();
        if (! ComprobanteProveedorLineasFacturaSupport::requestTraeLineas($input)) {
            return;
        }

        Comprobante_Proveedor_Articulo::query()
            ->where('comprobante_proveedor_id', $comprobante->id)
            ->delete();

        $lineas = ComprobanteProveedorLineasFacturaSupport::desdeArraysRequest($input);
        foreach ($lineas as $i => $linea) {
            $sku = (string) ($linea['sku'] ?? '');
            $articuloId = (int) ($linea['articulo_id'] ?? 0) ?: null;
            if ($articuloId === null && $sku !== '') {
                $articuloId = ArticuloSkuMatchSupport::resolverCanonico($sku)?->id;
            }

            Comprobante_Proveedor_Articulo::query()->create([
                'comprobante_proveedor_id' => $comprobante->id,
                'orden' => $i + 1,
                'articulo_id' => $articuloId,
                'sku' => $sku !== '' ? $sku : null,
                'codigo_proveedor' => filled($linea['codigo_proveedor'] ?? null) ? $linea['codigo_proveedor'] : null,
                'descripcion' => filled($linea['descripcion'] ?? null) ? $linea['descripcion'] : null,
                'cantidad' => (float) ($linea['cantidad'] ?? 0),
                'precio_unitario' => (float) ($linea['precio_unitario'] ?? 0),
            ]);
        }
    }

    private function sincronizarCuotas(Request $request, Comprobante_Proveedor $comprobante): void
    {
        $numeros = $request->input('cuota_numero', []);
        $vencimientos = $request->input('cuota_fechavencimiento', []);
        $montos = $request->input('cuota_monto', []);
        $monedaIds = $request->input('cuota_moneda_id', []);
        $cotizaciones = $request->input('cuota_cotizacion', []);
        $formapagoIds = $request->input('cuota_formapago_id', []);
        $detalles = $request->input('cuota_detalle', []);
        $ocCuotaIds = $request->input('cuota_ordencompra_comprobante_cuota_id', []);

        $fechaContabilizacion = ComprobanteProveedorFechaContableSupport::fechaYmd($comprobante);
        $cuotas = [];
        for ($i = 0; $i < count($numeros); $i++) {
            $vencimiento = trim((string) ($vencimientos[$i] ?? ''));
            $monto = (float) ($montos[$i] ?? 0);
            if ($vencimiento === '') {
                if (abs($monto) < 0.0001) {
                    continue;
                }
                $vencimiento = $fechaContabilizacion;
            }
            $cuotas[] = [
                'numero_cuota' => (int) ($numeros[$i] ?? ($i + 1)),
                'fechavencimiento' => $vencimiento,
                'monto' => (float) ($montos[$i] ?? 0),
                'moneda_id' => (int) ($monedaIds[$i] ?? $comprobante->moneda_id ?? 1),
                'cotizacion' => isset($cotizaciones[$i]) ? (float) $cotizaciones[$i] : null,
                'formapago_id' => ComprobanteProveedorAnitaImportFormapagoSupport::normalizarId(
                    (int) ($formapagoIds[$i] ?? 0),
                    isset($comprobante->proveedor_id) ? (int) $comprobante->proveedor_id : null,
                    isset($comprobante->ordencompra_id) ? (int) $comprobante->ordencompra_id : null,
                ),
                'detalle' => $detalles[$i] ?? null,
                'ordencompra_comprobante_cuota_id' => (int) ($ocCuotaIds[$i] ?? 0) ?: null,
            ];
        }

        if ($cuotas === [] && $comprobante->ordencompra_id) {
            $ordencompra = $comprobante->ordencompras ?? $comprobante->ordencompras()->first();
            if ($ordencompra) {
                $meta = $this->condicionPagoDesdeOc->resolverDesdeOrdencompra(
                    $ordencompra,
                    $comprobante->ordencompra_comprobante_id,
                    (float) $comprobante->total,
                    $comprobante->fechacomprobante?->format('Y-m-d') ?? now()->format('Y-m-d'),
                    (int) ($comprobante->moneda_id ?: 1),
                    (float) ($comprobante->cotizacion ?: 1),
                );
                $meta = ComprobanteProveedorCondicionPagoNcNdSupport::sanitizarMetaCuotasParaNcNd(
                    (int) ($comprobante->tipotransaccion_compra_id ?? 0),
                    $meta,
                );
                $cuotas = $meta['cuotas'];
            }
        }

        $this->persistirCuotasDesdeArray($comprobante, $cuotas);
    }

    /** @param list<array<string, mixed>> $cuotas */
    private function persistirCuotasDesdeArray(Comprobante_Proveedor $comprobante, array $cuotas): void
    {
        ComprobanteProveedorCondicionPagoNcNdSupport::assertPermitida(
            (int) ($comprobante->tipotransaccion_compra_id ?? 0),
            isset($comprobante->condicionpago_id) ? (int) $comprobante->condicionpago_id : null,
            ComprobanteProveedorCondicionPagoNcNdSupport::cantidadCuotasPlan($cuotas),
        );

        $monedaFacturaId = (int) ($comprobante->moneda_id ?: 1);
        $fechaFactura = $comprobante->fechacomprobante?->format('Y-m-d') ?? now()->format('Y-m-d');
        $cotizacionFactura = ComprobanteProveedorMonedaMotor::cotizacionValida(
            $monedaFacturaId,
            $comprobante->cotizacion,
            $fechaFactura,
            'la factura del proveedor',
        );

        $cuotasNormalizadas = [];
        foreach ($cuotas as $cuota) {
            $monedaCuotaId = (int) ($cuota['moneda_id'] ?? $monedaFacturaId);
            $cotizacionCuota = isset($cuota['cotizacion']) ? (float) $cuota['cotizacion'] : $cotizacionFactura;
            $monto = (float) ($cuota['monto'] ?? 0);
            if ($monto > 0 && $monedaCuotaId !== $monedaFacturaId) {
                $monto = ComprobanteProveedorImporteComparacionComSupport::desdeRecepcionAFactura(
                    $monto,
                    $monedaCuotaId,
                    $cotizacionCuota,
                    $monedaFacturaId,
                    $cotizacionFactura,
                    $fechaFactura,
                    $fechaFactura,
                );
            }

            $cuotasNormalizadas[] = array_merge($cuota, [
                'monto' => $monto,
                'moneda_id' => $monedaFacturaId,
                'cotizacion' => $cotizacionFactura,
            ]);
        }

        // Si el total cambió (conceptos) y las cuotas quedaron viejas, reescalarlas al total.
        $cuotasNormalizadas = ComprobanteProveedorCuotasTotalSupport::alinearConTotalSiHaceFalta(
            $cuotasNormalizadas,
            (float) ($comprobante->total ?? 0),
        );

        $cuotaFormulario = count($cuotasNormalizadas) === 1
            ? ($cuotasNormalizadas[0]['fechavencimiento'] ?? null)
            : null;

        // Vencimientos desde condición de pago (F.Comp. + plazo), no fechas absolutas de la OC.
        $cuotasNormalizadas = ComprobanteProveedorVencimientoCondicionSupport::aplicarACuotas(
            $cuotasNormalizadas,
            isset($comprobante->condicionpago_id) ? (int) $comprobante->condicionpago_id : null,
            $fechaFactura,
        );
        $cuotasNormalizadas = $this->vencimientoUnicoEnFechaFacturaFerliIa($comprobante, $cuotasNormalizadas, $fechaFactura);

        $previo = $this->vencimientoEdicionPrevio;
        if (is_array($previo) && (int) ($previo['cantidad'] ?? 0) === 1) {
            $cuotasNormalizadas = ComprobanteProveedorVencimientoCondicionSupport::conservarVencimientoEditado(
                $cuotasNormalizadas,
                $comprobante->fechavencimiento,
                $previo['cabecera'] ?? null,
                $cuotaFormulario,
                $previo['cuota'] ?? null,
            );
        }

        // Candado final: no persistir cuotas desalineadas del total (CC/promov ≠ asiento/compra).
        ComprobanteProveedorCuotasTotalSupport::assertCuadraConTotal(
            (float) ($comprobante->total ?? 0),
            $cuotasNormalizadas,
        );

        $primerVto = $cuotasNormalizadas[0]['fechavencimiento'] ?? null;
        if ($primerVto && ! $this->vencimientoCabeceraEsFallback) {
            $comprobante->forceFill(['fechavencimiento' => $primerVto])->save();
        }

        foreach ($cuotasNormalizadas as $cuota) {
            Comprobante_Proveedor_Cuota::query()->create([
                'comprobante_proveedor_id' => $comprobante->id,
                'numero_cuota' => (int) ($cuota['numero_cuota'] ?? 1),
                'fechavencimiento' => $cuota['fechavencimiento'],
                'monto' => (float) ($cuota['monto'] ?? 0),
                'moneda_id' => $monedaFacturaId,
                'cotizacion' => $cotizacionFactura,
                'formapago_id' => ComprobanteProveedorAnitaImportFormapagoSupport::normalizarId(
                    (int) ($cuota['formapago_id'] ?? 0),
                    isset($comprobante->proveedor_id) ? (int) $comprobante->proveedor_id : null,
                    isset($comprobante->ordencompra_id) ? (int) $comprobante->ordencompra_id : null,
                ),
                'detalle' => $cuota['detalle'] ?? null,
                'ordencompra_comprobante_cuota_id' => $cuota['ordencompra_comprobante_cuota_id'] ?? null,
            ]);
        }
    }

    /**
     * Ferli, factura leída por IA y sin vencimiento en la lectura: la única cuota
     * vence el día de la factura. Un plan de varias cuotas sigue la condición de pago.
     * Una edición posterior del operador se conserva en el paso siguiente.
     *
     * @param  list<array<string, mixed>>  $cuotas
     * @return list<array<string, mixed>>
     */
    private function vencimientoUnicoEnFechaFacturaFerliIa(
        Comprobante_Proveedor $comprobante,
        array $cuotas,
        string $fechaFactura,
    ): array {
        if (count($cuotas) !== 1 || ! EntornoEmpresaSupport::esFerli()) {
            return $cuotas;
        }

        $precargaId = (int) ($comprobante->precarga_comprobante_proveedor_id ?? 0);
        if ($precargaId <= 0) {
            return $cuotas;
        }

        $precarga = Precarga_Comprobante_Proveedor::query()
            ->whereKey($precargaId)
            ->first(['origen_entrada', 'fechavencimiento']);
        if ($precarga === null
            || ! PrecargaComprobanteOrigenEntrada::esLecturaIa($precarga->origen_entrada ?? null)
            || ComprobanteProveedorFechaContableSupport::formatear($precarga->fechavencimiento) !== null) {
            return $cuotas;
        }

        $fecha = ComprobanteProveedorFechaContableSupport::formatear($fechaFactura);
        if ($fecha === null) {
            return $cuotas;
        }

        $cuotas[0]['fechavencimiento'] = $fecha;

        return $cuotas;
    }

    /**
     * @return array{cabecera:?string, cuota:?string, cantidad:int}
     */
    private function snapshotVencimientoUnicaCuota(Comprobante_Proveedor $comprobante): array
    {
        $cuotas = Comprobante_Proveedor_Cuota::query()
            ->where('comprobante_proveedor_id', $comprobante->id)
            ->orderBy('numero_cuota')
            ->orderBy('id')
            ->get(['fechavencimiento']);

        $cuota = null;
        if ($cuotas->count() === 1) {
            $cuota = ComprobanteProveedorVencimientoCondicionSupport::fechaYmd(
                $cuotas->first()->fechavencimiento
            );
        }

        return [
            'cabecera' => ComprobanteProveedorVencimientoCondicionSupport::fechaYmd(
                $comprobante->fechavencimiento
            ),
            'cuota' => $cuota,
            'cantidad' => $cuotas->count(),
        ];
    }

    private function registrarEstadoInicial(Comprobante_Proveedor $comprobante): void
    {
        Comprobante_Proveedor_Estado::query()->create([
            'comprobante_proveedor_id' => $comprobante->id,
            'fecha' => now()->format('Y-m-d'),
            'estado' => $comprobante->estado,
            'usuario_id' => Auth::id(),
            'observacion' => 'Alta en ERP',
        ]);
    }

    private function sincronizarRecepciones(Request $request, Comprobante_Proveedor $comprobante): void
    {
        // El modo ya corregido vive en el comprobante (payload post-controles).
        // No usar el request crudo: FIS→FNS podía dejar ASIGNA en el form y SIN en DB,
        // y se vinculaba COM con modo «gasto sin recepción».
        $modoCarga = (string) ($comprobante->modo_carga ?? '');
        if ($modoCarga !== ComprobanteProveedorModoCarga::ASIGNA_RECEPCION) {
            Comprobante_Proveedor_Recepcion::query()
                ->where('comprobante_proveedor_id', $comprobante->id)
                ->delete();

            return;
        }

        $ordencompraId = (int) ($comprobante->ordencompra_id ?? 0);
        if ($ordencompraId <= 0) {
            throw new RuntimeException('Modo factura contra recepción requiere una orden de compra vinculada.');
        }

        $ids = $request->input('recepcion_proveedor_ids', []);
        if (! is_array($ids) || $ids === []) {
            throw new RuntimeException('Debe seleccionar al menos una recepción COM para asociar a la factura del legajo.');
        }

        $this->recepcionesSupport->sincronizar(
            (int) $comprobante->id,
            $ordencompraId,
            $ids,
            $this->contextoLegajoDesdeComprobante($comprobante),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    /**
     * La factura de una empresa contra la OC de otra deja libre la del receptor real para
     * cargarse de nuevo. La precarga trae la empresa receptora leída del comprobante.
     */
    private function assertEmpresaCoincideConOcYPrecarga(array $payload, ?Ordencompra $ordencompra): void
    {
        $empresaId = (int) ($payload['empresa_id'] ?? 0);
        $nombre = static fn (int $id) => (string) (\App\Models\Configuracion\Empresa::query()->whereKey($id)->value('nombre')
            ?: 'empresa #'.$id);

        if ($ordencompra && (int) $ordencompra->empresa_id !== $empresaId) {
            throw new RuntimeException(sprintf(
                'El comprobante es de %s pero la OC %s es de %s: elija la OC de la empresa receptora de la factura.',
                $nombre($empresaId),
                (string) $ordencompra->numeroordencompra,
                $nombre((int) $ordencompra->empresa_id),
            ));
        }

        $precargaId = (int) ($payload['precarga_comprobante_proveedor_id'] ?? 0);
        if ($precargaId <= 0) {
            return;
        }
        $empresaPrecarga = (int) Precarga_Comprobante_Proveedor::query()->whereKey($precargaId)->value('empresa_id');
        if ($empresaPrecarga > 0 && $empresaPrecarga !== $empresaId) {
            throw new RuntimeException(sprintf(
                'La precarga #%d es de %s y el comprobante se está grabando en %s.',
                $precargaId,
                $nombre($empresaPrecarga),
                $nombre($empresaId),
            ));
        }
    }

    private function ejecutarControlesDesdeRequest(Request $request, array &$payload, ?int $excluirComprobanteId): void
    {
        $ordencompraId = (int) ($payload['ordencompra_id'] ?? 0);
        $ordencompra = $ordencompraId > 0 ? Ordencompra::query()->find($ordencompraId) : null;
        $this->assertEmpresaCoincideConOcYPrecarga($payload, $ordencompra);

        $lineas = ComprobanteProveedorConceptosIvaCoherenciaSupport::lineasDesdeArrays(
            $request->input('concepto_ivacompra_ids', []),
            $request->input('montos', []),
            $request->input('cuentacontabledebe_ids', []),
        );
        $fechaYmd = substr((string) ($payload['fechacomprobante'] ?? ''), 0, 10) ?: null;
        $lineas = OrdencompraContratoRutaFacturaSupport::rellenarCuentaManualEnLineas($ordencompra, $lineas, $fechaYmd);
        $conceptos = collect($lineas)->map(function (array $linea) {
            $concepto = $this->conceptoIvacompraRepository->find((int) ($linea['concepto_ivacompra_id'] ?? 0));

            return (object) [
                'concepto_ivacompra_id' => (int) ($linea['concepto_ivacompra_id'] ?? 0),
                'monto' => $linea['monto'] ?? 0,
                'cuentacontabledebe_id' => (int) ($linea['cuentacontabledebe_id'] ?? 0) ?: null,
                'concepto_ivacompras' => $concepto,
            ];
        });

        $condicionivaId = Proveedor::query()
            ->whereKey((int) ($payload['proveedor_id'] ?? 0))
            ->value('condicioniva_id');

        $modo = (string) ($payload['modo_carga'] ?? '');
        if ($ordencompra) {
            $tieneCom = $this->recepcionesSupport
                ->listarDisponibles($ordencompraId, $excluirComprobanteId, false)
                ->isNotEmpty();
            $tipoDoc = OrdencompraLegajoDocumentoTipoSupport::desdeTipotransaccionId(
                (int) ($payload['tipotransaccion_compra_id'] ?? 0)
            );
            $politica = ComprobanteProveedorFlujoOcComFacSupport::resolverPolitica(
                $ordencompra,
                $tieneCom,
                (string) ($payload['fechacomprobante'] ?? now()->format('Y-m-d')),
                $tipoDoc
            );
            $modo = ComprobanteProveedorFlujoOcComFacSupport::modoCargaSugerido($politica, $modo);
            $payload['modo_carga'] = $modo;
        }

        $resultadoControles = $this->controlesLegajo->validarYAplicar(
            $ordencompra,
            $modo,
            $request->input('recepcion_proveedor_ids', []),
            (float) ($payload['cotizacion'] ?? 1),
            (int) ($payload['moneda_id'] ?? 1),
            (string) ($payload['fechacomprobante'] ?? now()->format('Y-m-d')),
            (string) ($payload['letra'] ?? ''),
            $condicionivaId !== null ? (int) $condicionivaId : null,
            (float) ($payload['total'] ?? 0),
            (float) ($payload['subtotal'] ?? 0),
            $conceptos,
            $excluirComprobanteId,
            true,
            ComprobanteProveedorLineasFacturaSupport::requestTraeLineas($request->all())
                ? ComprobanteProveedorLineasFacturaSupport::desdeArraysRequest($request->all())
                : ($excluirComprobanteId
                    ? ComprobanteProveedorLineasFacturaSupport::desdeComprobante(
                        $this->comprobanteRepository->find($excluirComprobanteId)
                    )
                    : collect()),
            OrdencompraLegajoDocumentoTipoSupport::desdeTipotransaccionId(
                (int) ($payload['tipotransaccion_compra_id'] ?? 0)
            ),
            (int) ($request->input('precarga_comprobante_proveedor_id', 0) ?: ($payload['precarga_comprobante_proveedor_id'] ?? 0)) ?: null,
        );
        $this->aplicarResultadoControles($resultadoControles);

        // Alinear request con el modo ya corregido en payload (evita sync/preview con form viejo).
        $request->merge(['modo_carga' => $modo]);

        $idsEfectivos = $resultadoControles['recepcion_ids_efectivos'] ?? [];
        if ($modo !== ComprobanteProveedorModoCarga::ASIGNA_RECEPCION) {
            $request->merge(['recepcion_proveedor_ids' => []]);
        } elseif (is_array($idsEfectivos) && $idsEfectivos !== []) {
            $request->merge(['recepcion_proveedor_ids' => $idsEfectivos]);
        }

        $payload['wscdc_async_token'] = trim((string) $request->input('wscdc_async_token', ''));
        $this->aplicarResultadoCompliance(
            $this->complianceValidacion->validarAlGrabar($payload, $lineas)
        );
        unset($payload['wscdc_async_token']);
        $this->anexarAvisoProveedorSuspendido($payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function assertProveedorSuspendidoPermitido(array $payload): void
    {
        ProveedorSuspendidoOperacionSupport::assertPorProveedorId(
            (int) ($payload['proveedor_id'] ?? 0)
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function anexarAvisoProveedorSuspendido(array $payload): void
    {
        if (! ProveedorSuspendidoOperacionSupport::permiteCargaConAviso()) {
            return;
        }

        $eval = ProveedorSuspendidoOperacionSupport::evaluar(
            Proveedor::query()->find((int) ($payload['proveedor_id'] ?? 0))
        );
        if (($eval['aviso'] ?? null) === null || $eval['aviso'] === '') {
            return;
        }

        $this->ultimosAvisosControles = array_values(array_unique(array_merge(
            $this->ultimosAvisosControles,
            [(string) $eval['aviso']]
        )));
    }

    private function anexarAvisoRepartoCentros(Comprobante_Proveedor $comprobante): void
    {
        $this->ultimosAvisosControles = array_values(array_unique(array_merge(
            $this->ultimosAvisosControles,
            $this->asientoService->avisosRepartoCentros($comprobante->fresh() ?? $comprobante)
        )));
    }

    /** @param array{ok: bool, avisos: list<string>, errores: list<string>} $resultado */
    private function aplicarResultadoControles(array $resultado): void
    {
        $this->ultimosAvisosControles = array_values(array_filter(
            array_map('strval', $resultado['avisos'] ?? [])
        ));
        if (! ($resultado['ok'] ?? false)) {
            throw new RuntimeException(implode(' ', $resultado['errores'] ?? ['Control de legajo rechazado.']));
        }
    }

    /** @param array{ok: bool, avisos: list<string>, errores: list<string>} $resultado */
    private function aplicarResultadoCompliance(array $resultado): void
    {
        $avisos = array_values(array_filter(array_map('strval', $resultado['avisos'] ?? [])));
        if ($avisos !== []) {
            $this->ultimosAvisosControles = array_values(array_unique(array_merge(
                $this->ultimosAvisosControles,
                $avisos
            )));
        }

        if (! ($resultado['ok'] ?? false)) {
            throw new RuntimeException(implode(' ', $resultado['errores'] ?? ['Validación de compliance rechazada.']));
        }
    }

    private function vincularArchivoPrecarga(Comprobante_Proveedor $comprobante): void
    {
        if (! $comprobante->precarga_comprobante_proveedor_id) {
            return;
        }

        $precarga = $comprobante->precarga_comprobante_proveedores
            ?? $comprobante->precarga_comprobante_proveedores()->first();

        if (! $precarga || ! filled($precarga->rutaalmacenamiento)) {
            return;
        }

        $yaExiste = Comprobante_Proveedor_Archivo::query()
            ->where('comprobante_proveedor_id', $comprobante->id)
            ->where('tipo', ComprobanteProveedorArchivoTipos::ORIGEN_IA)
            ->exists();

        if ($yaExiste) {
            return;
        }

        Comprobante_Proveedor_Archivo::query()->create([
            'comprobante_proveedor_id' => $comprobante->id,
            'tipo' => ComprobanteProveedorArchivoTipos::ORIGEN_IA,
            'nombrearchivo' => basename($precarga->rutaalmacenamiento),
            'origen_externo' => true,
            'ruta_externa' => $precarga->rutaalmacenamiento,
            'precarga_comprobante_proveedor_id' => $precarga->id,
        ]);
    }

    /**
     * Al vincular una factura a un comprobante a venir de la OC, lo marca como ya cargado
     * para que no se vuelva a ofrecer en el prefill.
     */
    private function marcarOrdencompraComprobanteCargado(Comprobante_Proveedor $comprobante): void
    {
        $ocCompId = (int) ($comprobante->ordencompra_comprobante_id ?? 0);
        if ($ocCompId <= 0) {
            return;
        }

        Ordencompra_Comprobante::query()
            ->whereKey($ocCompId)
            ->where('estado', '!=', OrdencompraComprobanteEstados::CARGADO)
            ->update(['estado' => OrdencompraComprobanteEstados::CARGADO]);
    }

    private function marcarPrecargaGenerada(?int $precargaId): void
    {
        if (! $precargaId || $precargaId <= 0) {
            return;
        }

        DB::transaction(function () use ($precargaId) {
            Precarga_Comprobante_Proveedor::query()
                ->whereKey($precargaId)
                ->lockForUpdate()
                ->first();

            Precarga_Comprobante_Proveedor::query()
                ->whereKey($precargaId)
                ->where('estado', PrecargaComprobanteEstados::PENDIENTE)
                ->update(['estado' => PrecargaComprobanteEstados::GENERADA]);
        });
    }

    private function origenComprobanteDesdePrecarga(int $precargaId): string
    {
        $origen = Precarga_Comprobante_Proveedor::query()
            ->where('id', $precargaId)
            ->value('origen_entrada');

        return PrecargaComprobanteOrigenEntrada::origenComprobanteDesdePrecarga(
            is_string($origen) ? $origen : null
        );
    }
}
