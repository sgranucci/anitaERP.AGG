<?php

namespace App\Services\Caja;

use App\Models\Ai\AiDecision;
use App\Models\Caja\Caja_Movimiento_Cuentacaja;
use App\Models\Compras\Comprobante_Proveedor;
use App\Models\Compras\Comprobante_Proveedor_Concepto;
use App\Models\Compras\Comprobante_Proveedor_Debe_Gasto;
use App\Models\Compras\Comprobante_Proveedor_Estado;
use App\Models\Compras\Concepto_Ivacompra;
use App\Models\Compras\Tipotransaccion_Compra;
use App\Repositories\Compras\Comprobante_Proveedor_ConceptoRepositoryInterface;
use App\Repositories\Compras\Comprobante_ProveedorRepositoryInterface;
use App\Repositories\Contable\CuentacontableRepositoryInterface;
use App\Services\Ai\AiDecisionLogger;
use App\Support\Caja\IngresoEgresoAsientoComprobanteRefSupport;
use App\Support\Caja\IngresoEgresoComprobanteIvaAiHashSupport;
use App\Support\Caja\IngresoEgresoCotizacionMonedaSupport;
use App\Support\Caja\IngresoEgresoDtcNumeracionSupport;
use App\Support\Caja\IngresoEgresoConfiguracionSupport;
use App\Support\Caja\IngresoEgresoComprobanteIvaAsientoSupport;
use App\Support\Caja\IngresoEgresoComprobanteIvaNumeracionSupport;
use App\Support\Caja\IngresoEgresoComprobanteIvaValidacionSupport;
use App\Support\Caja\IngresoEgresoGastoBancoSupport;
use App\Support\Caja\IngresoEgresoLiquidacionTarjetaSupport;
use App\Support\Caja\IngresoEgresoOperacionVariaSupport;
use App\Support\Compras\ComprobanteProveedorArchivoTipos;
use App\Support\Compras\ComprobanteProveedorConceptoCcRepetidoSupport;
use App\Support\Compras\ComprobanteProveedorFechaContableSupport;
use App\Support\Compras\ComprobanteProveedorMonedaMotor;
use App\Support\Contable\PeriodoContableCierreSupport;
use App\Support\Compras\ComprobanteProveedorEstados;
use App\Support\Compras\ComprobanteProveedorModoCarga;
use App\Support\Compras\ComprobanteProveedorOrigenEntrada;
use App\Support\Compras\ComprobanteProveedorTipoTesoreria;
use App\Support\Compras\ComprobanteProveedorTipoAutorizacion;
use App\Support\Compras\ComprobanteProveedorUnicidadSupport;
use App\Support\Database\EloquentAuditDeleteSupport;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class IngresoEgresoComprobanteIvaService
{
    /** @var array<int, string> */
    private array $abreviaturaTipoCache = [];

    public function __construct(
        private Comprobante_ProveedorRepositoryInterface $comprobanteRepository,
        private Comprobante_Proveedor_ConceptoRepositoryInterface $conceptoRepository,
        private CuentacontableRepositoryInterface $cuentacontableRepository,
        private IngresoEgresoComprobanteIvaArchivoService $archivoService,
        private IngresoEgresoComprobanteIvaAsientoVinculoService $asientoVinculoService,
        private AiDecisionLogger $aiDecisionLogger,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function listarPorCajaMovimiento(int $cajaMovimientoId): array
    {
        return Comprobante_Proveedor::query()
            ->where('caja_movimiento_id', $cajaMovimientoId)
            ->where('origen_entrada', ComprobanteProveedorOrigenEntrada::INGRESO_EGRESO)
            ->with([
                'proveedores',
                'tipotransaccion_compras',
                'comprobante_proveedor_conceptos.concepto_ivacompras',
                'comprobante_proveedor_debe_gastos.cuentacontables',
                'comprobante_proveedor_archivos',
            ])
            ->orderBy('id')
            ->get()
            ->map(fn (Comprobante_Proveedor $cp) => $this->serializarComprobante($cp))
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $comprobantesJson
     * @param  list<object|array<string, mixed>>  $lineasCaja
     * @param  list<mixed>  $debesAsiento
     * @param  list<mixed>  $haberesAsiento
     * @param  list<mixed>  $monedaAsientoIds
     * @param  list<mixed>  $cotizacionesAsiento
     */
    /**
     * @param  array<string, mixed>  $contextoOpv  hints tipo_abreviatura / tipo_operacion / tipotransaccion_caja_id
     */
    public function validarTotalesContraCaja(
        array $comprobantesJson,
        array $lineasCaja,
        int $monedaReferenciaId = 1,
        int $conceptoGastoId = 0,
        array $debesAsiento = [],
        array $haberesAsiento = [],
        array $monedaAsientoIds = [],
        array $cotizacionesAsiento = [],
        array $contextoOpv = [],
        ?string $fechaMovimiento = null,
    ): void {
        if ($fechaMovimiento !== null && $fechaMovimiento !== '') {
            IngresoEgresoComprobanteIvaValidacionSupport::validarFechasContabilizacion(
                $comprobantesJson,
                $fechaMovimiento
            );
        }

        if (IngresoEgresoLiquidacionTarjetaSupport::hay($comprobantesJson)) {
            IngresoEgresoConfiguracionSupport::assertPuedeGrabarCobranzaTarjeta($comprobantesJson);
            IngresoEgresoLiquidacionTarjetaSupport::validarCierre(
                $comprobantesJson,
                $lineasCaja,
                $monedaReferenciaId,
            );

            return;
        }

        if (IngresoEgresoOperacionVariaSupport::esOpvDesdeData($contextoOpv)) {
            throw new \InvalidArgumentException(
                'La operación varia (OPV) no admite comprobantes. Quitá los comprobantes y dejá solo el asiento contable.'
            );
        }

        IngresoEgresoComprobanteIvaValidacionSupport::validarTotales(
            $comprobantesJson,
            $lineasCaja,
            $monedaReferenciaId,
            null,
        );

        $totalPago = IngresoEgresoComprobanteIvaValidacionSupport::totalPagoCaja($lineasCaja, $monedaReferenciaId);

        IngresoEgresoComprobanteIvaValidacionSupport::validarDiferenciaConConceptoGasto(
            IngresoEgresoComprobanteIvaValidacionSupport::totalComprobantes($comprobantesJson, $monedaReferenciaId),
            $totalPago,
            $conceptoGastoId,
            IngresoEgresoComprobanteIvaValidacionSupport::asientoCubrePago(
                $debesAsiento,
                $haberesAsiento,
                $monedaAsientoIds,
                $cotizacionesAsiento,
                $totalPago,
                $monedaReferenciaId,
            ),
        );
    }

    /**
     * Gasto bancario: el emisor sale de la cuenta de caja, no de un proveedor cargado a mano.
     *
     * @param  list<array<string, mixed>>  $comprobantes
     * @param  list<array<string, mixed>>  $lineasCaja
     * @return list<array<string, mixed>>
     */
    public function completarGastosBancarios(array $comprobantes, array $lineasCaja): array
    {
        foreach ($comprobantes as $indice => $payload) {
            if (! is_array($payload) || ! IngresoEgresoGastoBancoSupport::esGastoBanco($payload['tipo_tesoreria'] ?? null)) {
                continue;
            }

            $elegida = (int) ($payload['cuentacaja_id'] ?? 0);
            $resolucion = IngresoEgresoGastoBancoSupport::resolver($lineasCaja, $elegida > 0 ? $elegida : null);
            if (! ($resolucion['ok'] ?? false)) {
                if (($resolucion['ambiguo'] ?? false) && IngresoEgresoGastoBancoSupport::payloadYaIdentificaBanco($payload)) {
                    continue;
                }

                throw new RuntimeException((string) ($resolucion['mensaje'] ?? 'No se pudo tomar el banco de la cuenta de caja.'));
            }

            $comprobantes[$indice] = IngresoEgresoGastoBancoSupport::volcarEnPayload($payload, $resolucion);
        }

        return $comprobantes;
    }

    /**
     * @param  list<array<string, mixed>>  $comprobantesJson
     */
    /**
     * Ata las filas del asiento a sus facturas sin tocar los comprobantes (el formulario
     * no mandó cambios en la grilla de facturas, pero el asiento sí se reescribió).
     *
     * @param  array<int, string>  $refsPorFilaId  asiento_movimiento.id → referencia (`id:N`)
     */
    public function vincularAsientoPorReferencias(int $cajaMovimientoId, array $refsPorFilaId): void
    {
        $this->asientoVinculoService->vincularPorCajaMovimiento($cajaMovimientoId, $refsPorFilaId, []);
    }

    /**
     * @param  array<int, string>  $refsPorFilaId  asiento_movimiento.id → referencia de factura (`id:N` / `n:…`)
     * @return array<string, int> referencia de factura nueva (`n:…`) → comprobante_proveedor.id
     */
    public function sincronizarDesdeJson(
        int $cajaMovimientoId,
        int $empresaId,
        array $comprobantesJson,
        bool $vincularAsiento = true,
        array $refsPorFilaId = [],
    ): array {
        $this->assertPeriodoComprobantesJson($comprobantesJson, $empresaId, $cajaMovimientoId);

        $existentes = Comprobante_Proveedor::query()
            ->where('caja_movimiento_id', $cajaMovimientoId)
            ->where('origen_entrada', ComprobanteProveedorOrigenEntrada::INGRESO_EGRESO)
            ->pluck('id')
            ->all();

        $conservados = [];
        $idPorRef = [];

        DB::transaction(function () use ($comprobantesJson, $cajaMovimientoId, $empresaId, &$conservados, &$idPorRef): void {
            foreach ($comprobantesJson as $payload) {
                if (! is_array($payload)) {
                    continue;
                }

                $id = (int) ($payload['id'] ?? 0);
                if ($id > 0) {
                    $comprobante = Comprobante_Proveedor::query()->find($id);
                    if (! $comprobante || (int) $comprobante->caja_movimiento_id !== $cajaMovimientoId) {
                        throw new RuntimeException('Comprobante IVA #'.$id.' no pertenece al movimiento de caja.');
                    }
                    $this->actualizarComprobante($comprobante, $payload, $empresaId);
                    $this->archivoService->persistirDesdePayload($comprobante->fresh(), $payload);
                    $this->resolverDecisionIa($payload, (int) $comprobante->id);
                    $conservados[] = $id;

                    continue;
                }

                $nuevo = $this->crearComprobante($payload, $cajaMovimientoId, $empresaId);
                $this->archivoService->persistirDesdePayload($nuevo, $payload);
                $this->resolverDecisionIa($payload, (int) $nuevo->id);
                $conservados[] = (int) $nuevo->id;

                $refNueva = IngresoEgresoAsientoComprobanteRefSupport::refDesdePayload($payload);
                if ($refNueva !== '') {
                    $idPorRef[$refNueva] = (int) $nuevo->id;
                }
            }
        });

        $aEliminar = array_diff($existentes, $conservados);
        if ($aEliminar !== []) {
            Comprobante_Proveedor::query()->whereIn('id', $aEliminar)->update([
                'asiento_id' => null,
            ]);
            EloquentAuditDeleteSupport::each(
                Comprobante_Proveedor_Debe_Gasto::query()->whereIn('comprobante_proveedor_id', $aEliminar)
            );
            EloquentAuditDeleteSupport::each(
                Comprobante_Proveedor::query()->whereIn('id', $aEliminar)
            );
        }

        if ($vincularAsiento) {
            $this->asientoVinculoService->vincularPorCajaMovimiento($cajaMovimientoId, $refsPorFilaId, $idPorRef);
        }

        return $idPorRef;
    }

    /**
     * Cierre de Caja sobre los comprobantes IVA del I/E. No usan Cuentas a pagar: el I/E
     * no graba cuenta corriente de proveedores (salvo OPA, que se valida aparte).
     * fechaiva es la de contabilización y debe alinearse con la del movimiento.
     * Se valida lo que se graba y la fecha ya grabada al sacar un comprobante.
     *
     * @param  list<mixed>  $comprobantesJson
     */
    public function assertPeriodoComprobantesJson(array $comprobantesJson, int $empresaId, int $cajaMovimientoId): void
    {
        $grabados = $cajaMovimientoId > 0
            ? Comprobante_Proveedor::query()
                ->where('caja_movimiento_id', $cajaMovimientoId)
                ->where('origen_entrada', ComprobanteProveedorOrigenEntrada::INGRESO_EGRESO)
                ->get()
            : collect();
        $grabadosPorId = $grabados->keyBy('id');
        $conservados = [];

        foreach ($comprobantesJson as $payload) {
            if (! is_array($payload)) {
                continue;
            }

            $id = (int) ($payload['id'] ?? 0);
            $fechaNueva = ComprobanteProveedorFechaContableSupport::fechaYmdDesdePayload([
                'fechaiva' => $payload['fechaiva'] ?? $payload['fechacomprobante'] ?? null,
            ]);
            $this->assertPeriodoCajaComprobante($empresaId, $fechaNueva);

            if ($id > 0 && $grabadosPorId->has($id)) {
                $conservados[] = $id;
                $fechaGrabada = ComprobanteProveedorFechaContableSupport::fechaYmd($grabadosPorId->get($id));
                if ($fechaGrabada !== $fechaNueva) {
                    $this->assertPeriodoCajaComprobante($empresaId, $fechaGrabada);
                }
            }
        }

        foreach ($grabados as $grabado) {
            if (! in_array((int) $grabado->id, $conservados, true)) {
                $this->assertPeriodoCajaComprobante(
                    $empresaId,
                    ComprobanteProveedorFechaContableSupport::fechaYmd($grabado)
                );
            }
        }
    }

    private function assertPeriodoCajaComprobante(int $empresaId, string $fechaContabilizacion): void
    {
        if ($empresaId <= 0) {
            return;
        }

        PeriodoContableCierreSupport::assertOperacionPermitida(
            $empresaId,
            $fechaContabilizacion,
            PeriodoContableCierreSupport::ALCANCE_CAJA
        );
    }

    /**
     * ¿El movimiento ya tiene comprobantes IVA de I/E grabados?
     */
    public function tieneComprobantesIngresoEgreso(int $cajaMovimientoId): bool
    {
        return $cajaMovimientoId > 0 && Comprobante_Proveedor::query()
            ->where('caja_movimiento_id', $cajaMovimientoId)
            ->where('origen_entrada', ComprobanteProveedorOrigenEntrada::INGRESO_EGRESO)
            ->exists();
    }

    /**
     * Marca confirmada o editada la sugerencia que originó el comprobante.
     *
     * @param  array<string, mixed>  $payload
     */
    private function resolverDecisionIa(array $payload, int $comprobanteId): void
    {
        $decisionId = $payload['ai_decision_id'] ?? null;
        if (! is_numeric($decisionId)) {
            return;
        }

        $hashSugerencia = trim((string) ($payload['ai_sugerencia_hash'] ?? ''));
        $hashFinal = IngresoEgresoComprobanteIvaAiHashSupport::calcular($payload);
        $accion = $hashSugerencia !== '' && hash_equals($hashSugerencia, $hashFinal)
            ? AiDecision::ACCION_CONFIRMADA
            : AiDecision::ACCION_EDITADA;

        $this->aiDecisionLogger->resolver((int) $decisionId, $accion, null, [
            'entidad_id' => $comprobanteId,
            'entidad_tipo' => 'comprobante_proveedor',
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function previewAsientoComprobante(array $payload, int $empresaId): array
    {
        $conceptos = $payload['conceptos'] ?? [];
        if (! is_array($conceptos)) {
            $conceptos = [];
        }

        $debitos = $payload['debitos_gasto'] ?? [];
        if (! is_array($debitos)) {
            $debitos = [];
        }
        $totalComprobante = round(abs((float) ($payload['total'] ?? 0)), 2);

        try {
            $armado = IngresoEgresoComprobanteIvaAsientoSupport::armar(
                $conceptos,
                $debitos,
                1,
                $empresaId > 0 ? $empresaId : null,
                false,
            );
            $totalDebe = round(array_sum(array_column($armado['lineas'], 'importe')), 2);

            $detalle = IngresoEgresoComprobanteIvaAsientoSupport::detalleLibreLeyenda(
                (string) ($payload['leyenda'] ?? '')
            );
            $lineas = [];
            foreach ($armado['lineas'] as $linea) {
                $cuentaId = (int) ($linea['cuentacontable_id'] ?? 0);
                $cuenta = $cuentaId > 0 ? $this->cuentacontableRepository->find($cuentaId) : null;
                $observacion = (string) ($linea['observacion'] ?? '');
                if ($detalle !== '' && (string) ($linea['origen'] ?? '') !== 'impuesto') {
                    $observacion = $observacion === '' || $observacion === $detalle
                        ? $detalle
                        : trim($observacion.' — '.$detalle);
                }
                $lineas[] = [
                    'cuentacontable_id' => $cuentaId,
                    'codigo' => $cuenta?->codigo ?? '',
                    'nombre' => $cuenta?->nombre ?? '',
                    'centrocosto_id' => (int) ($linea['centrocosto_id'] ?? 0),
                    'debe' => $linea['importe'],
                    'haber' => 0,
                    'observacion' => $observacion,
                    'origen' => $linea['origen'],
                    'editable_cuenta' => (bool) $linea['editable_cuenta'],
                    'editable_importe' => (bool) $linea['editable_importe'],
                    'concepto_ivacompra_id' => $linea['concepto_ivacompra_id'],
                    'automatico' => false,
                ];
            }

            $error = $armado['error'];
            $totalHaberPreview = $totalComprobante;
            $avisos = $armado['avisos'];
            if ($error === null && $totalComprobante > 0 && $totalDebe > 0) {
                $diferencia = round($totalComprobante - $totalDebe, 2);
                if ($diferencia < -0.05) {
                    $error = 'Los conceptos ('.number_format($totalDebe, 2, ',', '.')
                        .') superan el total de la factura ('.number_format($totalComprobante, 2, ',', '.').').';
                } elseif ($diferencia > 0.05) {
                    $totalHaberPreview = $totalDebe;
                    $avisos[] = [
                        'tipo' => 'factura_menor_que_monto',
                        'mensaje' => 'La factura ('.number_format($totalDebe, 2, ',', '.')
                            .') es menor que el monto indicado ('.number_format($totalComprobante, 2, ',', '.')
                            .'). Al aceptar, el comprobante queda en '
                            .number_format($totalDebe, 2, ',', '.')
                            .' y la diferencia ('.number_format($diferencia, 2, ',', '.')
                            .') se imputa al concepto de gasto del pago.',
                    ];
                }
            }

            return [
                'activo' => true,
                'es_preview' => true,
                'error' => $error,
                'avisos' => $avisos,
                'permite_reparto_gasto' => $armado['permite_reparto_gasto'],
                'neto_imputable_gasto' => $armado['neto_imputable'],
                'total_comprobante' => $totalHaberPreview,
                'total_debe' => $totalDebe,
                'total_haber' => $totalHaberPreview,
                'lineas' => $lineas,
                'nota' => 'Esta vista previa cierra la factura. Si es menor que el pago, la diferencia se imputa al concepto de gasto del movimiento. El neto sin COM es gasto abierto: puede repartirlo en varias cuentas.',
            ];
        } catch (RuntimeException $e) {
            return [
                'activo' => true,
                'es_preview' => true,
                'error' => $e->getMessage(),
                'avisos' => [],
                'permite_reparto_gasto' => false,
                'neto_imputable_gasto' => 0,
                'total_comprobante' => $totalComprobante,
                'lineas' => [],
            ];
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function crearComprobante(array $payload, int $cajaMovimientoId, int $empresaId): Comprobante_Proveedor
    {
        $payload = $this->aplicarNumeracion($payload, null, $empresaId);
        $cabecera = $this->aplicarFechasCarga(
            $this->armarCabecera($payload, $cajaMovimientoId, $empresaId),
            null
        );
        $this->assertUnicoComprobante($cabecera, null);

        $cabecera['creousuario_id'] = Auth::id();
        $cabecera['estado'] = ComprobanteProveedorEstados::CONTABILIZADO;

        $comprobante = $this->comprobanteRepository->create($cabecera);
        $this->sincronizarConceptos($comprobante, $payload);
        $this->sincronizarDebitosGasto($comprobante, $payload);
        ComprobanteProveedorConceptoCcRepetidoSupport::assertComprobante(
            $comprobante->fresh(['comprobante_proveedor_conceptos', 'comprobante_proveedor_debe_gastos']) ?? $comprobante
        );
        $this->registrarEstado($comprobante, 'Alta desde ingresos y egresos');

        return $comprobante;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function actualizarComprobante(Comprobante_Proveedor $comprobante, array $payload, int $empresaId): void
    {
        $payload = $this->aplicarNumeracion($payload, $comprobante, $empresaId);
        $cabecera = $this->aplicarFechasCarga(
            $this->armarCabecera($payload, (int) $comprobante->caja_movimiento_id, $empresaId),
            $comprobante
        );
        $this->assertUnicoComprobante($cabecera, (int) $comprobante->id);
        unset($cabecera['creousuario_id'], $cabecera['estado']);

        $this->comprobanteRepository->update($cabecera, (int) $comprobante->id);
        $this->conceptoRepository->deletePorComprobanteProveedor((int) $comprobante->id);
        $fresco = $comprobante->fresh();
        if (! $fresco) {
            throw new RuntimeException('No se pudo releer el comprobante de proveedor.');
        }
        $this->sincronizarConceptos($fresco, $payload);
        $this->sincronizarDebitosGasto($fresco, $payload);
        ComprobanteProveedorConceptoCcRepetidoSupport::assertComprobante(
            $fresco->fresh(['comprobante_proveedor_conceptos', 'comprobante_proveedor_debe_gastos']) ?? $fresco
        );
    }

    /**
     * Moneda/cotización de la cabecera = las de la cuenta de caja del movimiento.
     * El payload puede traer pesos por default del modal; la caja manda.
     *
     * @return array{moneda_id: int, cotizacion: float}
     */
    private function monedaCotizacionParaCabecera(int $cajaMovimientoId, array $payload): array
    {
        $op = IngresoEgresoCotizacionMonedaSupport::monedaOperacionDesdeCajaMovimiento($cajaMovimientoId);
        if ($op !== null) {
            return $op;
        }

        $monedaId = (int) ($payload['moneda_id'] ?? 1);
        if ($monedaId <= 0) {
            $monedaId = 1;
        }
        $cotizacionPayload = (float) ($payload['cotizacion'] ?? 1);
        if (! ComprobanteProveedorMonedaMotor::esMonedaExtranjera($monedaId)) {
            return ['moneda_id' => $monedaId, 'cotizacion' => $cotizacionPayload > 0 ? $cotizacionPayload : 1.0];
        }
        if ($cotizacionPayload > ComprobanteProveedorMonedaMotor::COTIZACION_MINIMA) {
            return ['moneda_id' => $monedaId, 'cotizacion' => $cotizacionPayload];
        }

        $cotizacion = Caja_Movimiento_Cuentacaja::query()
            ->where('caja_movimiento_id', $cajaMovimientoId)
            ->where('moneda_id', $monedaId)
            ->where('cotizacion', '>', ComprobanteProveedorMonedaMotor::COTIZACION_MINIMA)
            ->orderByDesc('id')
            ->value('cotizacion');

        return [
            'moneda_id' => $monedaId,
            'cotizacion' => $cotizacion !== null ? (float) $cotizacion : $cotizacionPayload,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function armarCabecera(array $payload, int $cajaMovimientoId, int $empresaId): array
    {
        $proveedorId = (int) ($payload['proveedor_id'] ?? 0);
        $tipoTesoreria = (string) ($payload['tipo_tesoreria'] ?? ComprobanteProveedorTipoTesoreria::FONDO_FIJO);
        if (! in_array($tipoTesoreria, ComprobanteProveedorTipoTesoreria::todos(), true)) {
            $tipoTesoreria = ComprobanteProveedorTipoTesoreria::FONDO_FIJO;
        }

        // En I/E el proveedor del maestro no es obligatorio: el ABM formal vive en Compras.
        // Eventual (razón social / CUIT) es opcional; si hay CUIT se usa para unicidad fiscal.
        $documentoEventual = $proveedorId > 0
            ? null
            : ComprobanteProveedorUnicidadSupport::normalizarCuitDigitos((string) ($payload['proveedor_documento_eventual'] ?? ''));
        if ($documentoEventual === '') {
            $documentoEventual = null;
        }

        $abreviatura = $this->abreviaturaTipo((int) ($payload['tipotransaccion_compra_id'] ?? 0));
        $numeracionAutomatica = IngresoEgresoComprobanteIvaNumeracionSupport::esAutomatico($abreviatura);
        $sucursal = (int) ($payload['sucursal'] ?? 0);
        if (! $numeracionAutomatica && $sucursal <= 0) {
            throw new RuntimeException('El punto de venta debe ser distinto de 0. ARCA rechaza la sucursal 0.');
        }
        if ($numeracionAutomatica && (int) ($payload['numerocomprobante'] ?? 0) <= 0) {
            throw new RuntimeException('No se pudo asignar el número del comprobante '.$abreviatura.'.');
        }

        $cuitNormalizado = ComprobanteProveedorUnicidadSupport::resolverCuitDigitos(
            $proveedorId > 0 ? $proveedorId : null,
            $documentoEventual,
        );
        $nombreEventual = $proveedorId > 0
            ? null
            : (trim((string) ($payload['proveedor_nombre_eventual'] ?? '')) ?: null);

        $monedaCabecera = $this->monedaCotizacionParaCabecera($cajaMovimientoId, $payload);

        return [
            'empresa_id' => $empresaId,
            'proveedor_id' => $proveedorId > 0 ? $proveedorId : null,
            'proveedor_nombre_eventual' => $nombreEventual,
            'proveedor_documento_eventual' => $proveedorId > 0 ? null : $documentoEventual,
            'identificacion_proveedor_cuit' => $cuitNormalizado !== '' ? $cuitNormalizado : null,
            'proveedor_condicioniva_id_eventual' => $proveedorId > 0 ? null : ((int) ($payload['proveedor_condicioniva_id_eventual'] ?? 0) ?: null),
            'tipotransaccion_compra_id' => (int) ($payload['tipotransaccion_compra_id'] ?? 0),
            'letra' => $numeracionAutomatica
                ? IngresoEgresoComprobanteIvaNumeracionSupport::LETRA
                : strtoupper(substr((string) ($payload['letra'] ?? 'B'), 0, 1)),
            'sucursal' => $sucursal,
            'numerocomprobante' => (int) ($payload['numerocomprobante'] ?? 0),
            'fechacomprobante' => $payload['fechacomprobante'] ?? now()->format('Y-m-d'),
            'fechaiva' => $payload['fechaiva'] ?? ($payload['fechacomprobante'] ?? now()->format('Y-m-d')),
            'subtotal' => (float) ($payload['subtotal'] ?? $payload['total'] ?? 0),
            'total' => (float) ($payload['total'] ?? 0),
            'moneda_id' => $monedaCabecera['moneda_id'],
            'cotizacion' => $monedaCabecera['cotizacion'],
            'numerocae' => $payload['numerocae'] ?? null,
            'tipo_autorizacion' => ComprobanteProveedorTipoAutorizacion::resolverAlGrabar(
                $payload['tipo_autorizacion'] ?? null,
                $payload['numerocae'] ?? null,
            ),
            'fechavencimientocae' => $payload['fechavencimientocae'] ?? null,
            'modo_carga' => ComprobanteProveedorModoCarga::SIN_RECEPCION,
            'origen_entrada' => ComprobanteProveedorOrigenEntrada::INGRESO_EGRESO,
            'tipo_tesoreria' => $tipoTesoreria,
            'caja_movimiento_id' => $cajaMovimientoId,
            'leyenda' => $tipoTesoreria === ComprobanteProveedorTipoTesoreria::LIQUIDACION_TARJETA
                ? IngresoEgresoLiquidacionTarjetaSupport::leyenda(
                    IngresoEgresoLiquidacionTarjetaSupport::cuentacajaTarjetaId($payload),
                    IngresoEgresoLiquidacionTarjetaSupport::bruto($payload),
                    (string) ($payload['leyenda'] ?? ''),
                )
                : ($payload['leyenda'] ?? null),
        ];
    }

    /**
     * Fecha de contabilización: nunca posterior a hoy. En edición el tope sube hasta la
     * fecha del comprobante (y al primer día operable si la grabada está en período cerrado).
     *
     * @param  array<string, mixed>  $cabecera
     * @return array<string, mixed>
     */
    private function aplicarFechasCarga(array $cabecera, ?Comprobante_Proveedor $existente): array
    {
        $cabecera['fechaiva'] = ComprobanteProveedorFechaContableSupport::resolverEnCarga(
            $cabecera['fechaiva'] ?? null,
            $existente,
            $cabecera['fechacomprobante'] ?? null,
        );
        ComprobanteProveedorFechaContableSupport::assertFechasCargaCoherentes(
            $cabecera['fechacomprobante'] ?? null,
            $cabecera['fechaiva']
        );

        return $cabecera;
    }

    /**
     * ICO/IDO: letra A, sucursal 0 y el próximo número de Anita.
     * DTC: letra A, punto de venta 1 y el próximo número del numerador ERP.
     * En una edición se conserva el número ya asignado.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function aplicarNumeracion(array $payload, ?Comprobante_Proveedor $existente = null, int $empresaId = 0): array
    {
        $abreviatura = $this->abreviaturaTipo((int) ($payload['tipotransaccion_compra_id'] ?? 0));
        if (! IngresoEgresoComprobanteIvaNumeracionSupport::esAutomatico($abreviatura)) {
            return $payload;
        }

        $esDtc = IngresoEgresoComprobanteIvaNumeracionSupport::esDtc($abreviatura);
        $payload['letra'] = $esDtc
            ? IngresoEgresoDtcNumeracionSupport::LETRA
            : IngresoEgresoComprobanteIvaNumeracionSupport::LETRA;
        $payload['sucursal'] = $esDtc
            ? IngresoEgresoDtcNumeracionSupport::SUCURSAL
            : IngresoEgresoComprobanteIvaNumeracionSupport::SUCURSAL;

        $tipoActual = (int) ($payload['tipotransaccion_compra_id'] ?? 0);
        $mismoTipo = $existente && (int) $existente->tipotransaccion_compra_id === $tipoActual;
        $numeroExistente = $mismoTipo ? (int) $existente->numerocomprobante : 0;
        if ($numeroExistente > 0) {
            $payload['numerocomprobante'] = $numeroExistente;

            return $payload;
        }

        if ($esDtc) {
            $payload['numerocomprobante'] = IngresoEgresoDtcNumeracionSupport::reservarSiguiente($empresaId);

            return $payload;
        }

        $payload['numerocomprobante'] = IngresoEgresoComprobanteIvaNumeracionSupport::siguienteNumero($abreviatura);

        return $payload;
    }

    private function abreviaturaTipo(int $tipoId): string
    {
        if ($tipoId <= 0) {
            return '';
        }

        if (! array_key_exists($tipoId, $this->abreviaturaTipoCache)) {
            $this->abreviaturaTipoCache[$tipoId] = strtoupper(trim((string) Tipotransaccion_Compra::query()
                ->whereKey($tipoId)
                ->value('abreviatura')));
        }

        return $this->abreviaturaTipoCache[$tipoId];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sincronizarConceptos(Comprobante_Proveedor $comprobante, array $payload): void
    {
        $conceptos = $payload['conceptos'] ?? [];
        if (! is_array($conceptos)) {
            return;
        }

        $conceptos = array_values(array_filter($conceptos, 'is_array'));
        if ($conceptos === []) {
            return;
        }

        $orden = 1;
        foreach ($conceptos as $concepto) {
            $conceptoId = (int) ($concepto['concepto_ivacompra_id'] ?? 0);
            $monto = (float) ($concepto['monto'] ?? 0);
            if ($conceptoId <= 0 || abs($monto) < 0.0001) {
                continue;
            }

            if (! Concepto_Ivacompra::query()->whereKey($conceptoId)->exists()) {
                throw new RuntimeException('Concepto IVA compra id «'.$conceptoId.'» inexistente.');
            }

            $cuentaOverride = (int) ($concepto['cuentacontabledebe_id'] ?? 0) ?: null;

            $this->conceptoRepository->create([
                'comprobante_proveedor_id' => $comprobante->id,
                'concepto_ivacompra_id' => $conceptoId,
                'orden' => $orden++,
                'monto' => $monto,
                'cuentacontabledebe_id' => $cuentaOverride,
                'centrocosto_id' => ((int) ($concepto['centrocosto_id'] ?? 0)) ?: null,
            ]);
        }
    }

    /**
     * Reparto del neto (gasto abierto) en una o más cuentas de débito.
     *
     * @param  array<string, mixed>  $payload
     */
    private function sincronizarDebitosGasto(Comprobante_Proveedor $comprobante, array $payload): void
    {
        EloquentAuditDeleteSupport::each(
            Comprobante_Proveedor_Debe_Gasto::query()->where('comprobante_proveedor_id', $comprobante->id)
        );

        $debitos = $payload['debitos_gasto'] ?? [];
        if (! is_array($debitos)) {
            return;
        }

        $orden = 1;
        foreach ($debitos as $linea) {
            if (! is_array($linea)) {
                continue;
            }
            $cuentaId = (int) ($linea['cuentacontable_id'] ?? 0);
            $importe = round(abs((float) ($linea['importe'] ?? 0)), 2);
            if ($cuentaId <= 0 || $importe < 0.0001) {
                continue;
            }

            Comprobante_Proveedor_Debe_Gasto::query()->create([
                'comprobante_proveedor_id' => $comprobante->id,
                'orden' => $orden++,
                'cuentacontable_id' => $cuentaId,
                'importe' => $importe,
                'centrocosto_id' => ((int) ($linea['centrocosto_id'] ?? 0)) ?: null,
            ]);
        }
    }

    /** @param  array<string, mixed>  $payload */
    public function verificarDuplicadoDesdePayload(array $payload, int $empresaId, ?int $excluirId = null): ?string
    {
        $proveedorId = (int) ($payload['proveedor_id'] ?? 0);
        $documentoEventual = $proveedorId > 0
            ? null
            : ComprobanteProveedorUnicidadSupport::normalizarCuitDigitos((string) ($payload['proveedor_documento_eventual'] ?? ''));
        $tipoId = (int) ($payload['tipotransaccion_compra_id'] ?? 0);
        $numero = (int) ($payload['numerocomprobante'] ?? 0);

        if ($empresaId <= 0 || $tipoId <= 0 || $numero <= 0) {
            return null;
        }

        $cuit = ComprobanteProveedorUnicidadSupport::resolverCuitDigitos(
            $proveedorId > 0 ? $proveedorId : null,
            $documentoEventual,
        );
        if ($cuit === '') {
            return null;
        }

        $tipoAutorizacion = ComprobanteProveedorTipoAutorizacion::resolverAlGrabar(
            $payload['tipo_autorizacion'] ?? null,
            $payload['numerocae'] ?? null,
        );

        try {
            ComprobanteProveedorUnicidadSupport::assertUnico(
                $empresaId,
                $tipoId,
                (string) ($payload['letra'] ?? 'B'),
                (int) ($payload['sucursal'] ?? 0),
                $numero,
                $proveedorId > 0 ? $proveedorId : null,
                $documentoEventual,
                $excluirId,
                null,
                $payload['numerocae'] ?? null,
                $tipoAutorizacion,
                (bool) ($payload['es_fce'] ?? false),
            );
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $cabecera
     */
    private function assertUnicoComprobante(array $cabecera, ?int $excluirId): void
    {
        $cuit = ComprobanteProveedorUnicidadSupport::resolverCuitDigitos(
            isset($cabecera['proveedor_id']) ? (int) $cabecera['proveedor_id'] : null,
            isset($cabecera['proveedor_documento_eventual'])
                ? (string) $cabecera['proveedor_documento_eventual']
                : null,
        );
        // Sin CUIT (I/E sin proveedor): no hay clave fiscal; el unique de BD permite NULL.
        if ($cuit === '') {
            return;
        }

        ComprobanteProveedorUnicidadSupport::assertUnico(
            (int) $cabecera['empresa_id'],
            (int) $cabecera['tipotransaccion_compra_id'],
            (string) $cabecera['letra'],
            (int) $cabecera['sucursal'],
            (int) $cabecera['numerocomprobante'],
            isset($cabecera['proveedor_id']) ? (int) $cabecera['proveedor_id'] : null,
            $cabecera['proveedor_documento_eventual'] ?? null,
            $excluirId,
            null,
            $cabecera['numerocae'] ?? null,
            $cabecera['tipo_autorizacion'] ?? null,
            (bool) ($cabecera['es_fce'] ?? false),
        );
    }

    private function registrarEstado(Comprobante_Proveedor $comprobante, string $observacion): void
    {
        Comprobante_Proveedor_Estado::query()->create([
            'comprobante_proveedor_id' => $comprobante->id,
            'fecha' => now()->format('Y-m-d'),
            'estado' => $comprobante->estado,
            'usuario_id' => Auth::id(),
            'observacion' => $observacion,
        ]);
    }

    /** @return array<string, mixed> */
    private function serializarComprobante(Comprobante_Proveedor $cp): array
    {
        $marca = IngresoEgresoLiquidacionTarjetaSupport::parsearLeyenda((string) $cp->leyenda);
        $esLiquidacion = (string) $cp->tipo_tesoreria === ComprobanteProveedorTipoTesoreria::LIQUIDACION_TARJETA
            || $marca['cuentacaja_tarjeta_id'] > 0;

        return [
            'id' => (int) $cp->id,
            'proveedor_id' => (int) ($cp->proveedor_id ?? 0),
            'proveedor_codigo' => $cp->proveedores?->codigo ?? '',
            'proveedor_nombre' => $cp->proveedores?->nombre ?? $cp->proveedor_nombre_eventual,
            'proveedor_nombre_eventual' => $cp->proveedor_nombre_eventual,
            'proveedor_documento_eventual' => $cp->proveedor_documento_eventual,
            'proveedor_condicioniva_id_eventual' => $cp->proveedor_condicioniva_id_eventual,
            'tipotransaccion_compra_id' => (int) $cp->tipotransaccion_compra_id,
            'tipo_tesoreria' => $cp->tipo_tesoreria,
            'liquidacion_tarjeta' => $esLiquidacion,
            'bruto_cupones' => $marca['bruto_cupones'],
            'cuentacaja_tarjeta_id' => $marca['cuentacaja_tarjeta_id'],
            'letra' => $cp->letra,
            'sucursal' => (int) $cp->sucursal,
            'numerocomprobante' => (int) $cp->numerocomprobante,
            'fechacomprobante' => $cp->fechacomprobante?->format('Y-m-d'),
            'fechaiva' => $cp->fechaiva?->format('Y-m-d'),
            'moneda_id' => (int) $cp->moneda_id,
            'cotizacion' => (float) $cp->cotizacion,
            'total' => (float) $cp->total,
            'numerocae' => $cp->numerocae,
            'tipo_autorizacion' => $cp->tipo_autorizacion,
            'fechavencimientocae' => $cp->fechavencimientocae?->format('Y-m-d'),
            'leyenda' => $cp->leyenda,
            'debitos_gasto' => $cp->comprobante_proveedor_debe_gastos->map(function ($fila) {
                return [
                    'cuentacontable_id' => (int) $fila->cuentacontable_id,
                    'importe' => (float) $fila->importe,
                    'centrocosto_id' => (int) ($fila->centrocosto_id ?? 0),
                    'codigo' => $fila->cuentacontables?->codigo ?? '',
                    'nombre' => $fila->cuentacontables?->nombre ?? '',
                ];
            })->values()->all(),
            'tiene_pdf' => $cp->comprobante_proveedor_archivos
                ->whereIn('tipo', [ComprobanteProveedorArchivoTipos::ORIGEN_IA, ComprobanteProveedorArchivoTipos::ADJUNTO])
                ->isNotEmpty(),
            'pdf_temp_id' => null,
            'conceptos' => $cp->comprobante_proveedor_conceptos->map(function (Comprobante_Proveedor_Concepto $linea) use ($cp) {
                $empresaId = (int) ($cp->empresa_id ?? 0);
                $cuentaFallback = $linea->concepto_ivacompras
                    ? $linea->concepto_ivacompras->cuentacontableDebeIdParaEmpresa($empresaId)
                    : 0;

                return [
                    'concepto_ivacompra_id' => (int) $linea->concepto_ivacompra_id,
                    'concepto_codigo' => $linea->concepto_ivacompras?->codigo,
                    'concepto_nombre' => $linea->concepto_ivacompras?->nombre,
                    'monto' => (float) $linea->monto,
                    'cuentacontabledebe_id' => $linea->cuentacontabledebe_id,
                    'cuenta_debe_id' => (int) ($linea->cuentacontabledebe_id ?? $cuentaFallback),
                    'centrocosto_id' => (int) ($linea->centrocosto_id ?? 0),
                ];
            })->values()->all(),
        ];
    }
}
