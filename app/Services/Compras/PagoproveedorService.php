<?php

namespace App\Services\Compras;

use App\Models\Caja\Caja_Movimiento;
use App\Models\Caja\Caja_Movimiento_Estado;
use App\Models\Caja\Cheque;
use App\Models\Compras\Comprobante_Proveedor;
use App\Models\Compras\Pagoproveedor;
use App\Models\Compras\Pagoproveedor_Estado;
use App\Models\Compras\Pagoproveedor_Retencion;
use App\Models\Compras\Proveedor;
use App\Models\Compras\Proveedor_Cuentacorriente;
use App\Models\Compras\Proveedor_Cuentacorriente_Aplicacion;
use App\Repositories\Caja\Caja_Movimiento_CuentacajaRepositoryInterface;
use App\Repositories\Caja\Caja_Movimiento_EstadoRepositoryInterface;
use App\Repositories\Caja\Caja_MovimientoRepositoryInterface;
use App\Repositories\Caja\ChequeRepositoryInterface;
use App\Repositories\Caja\CuentacajaRepositoryInterface;
use App\Repositories\Compras\PagoproveedorRepositoryInterface;
use App\Repositories\Contable\Asiento_MovimientoRepositoryInterface;
use App\Repositories\Contable\AsientoRepositoryInterface;
use App\Repositories\Contable\CuentacontableRepositoryInterface;
use App\Repositories\Contable\TipoasientoRepositoryInterface;
use App\Support\Caja\AsientoMonedaDesdeOperacionSupport;
use App\Support\Caja\ChequeOperacionActivaSupport;
use App\Support\Caja\ChequePropioInstrumentoSupport;
use App\Support\Caja\ChequeConsultaChequeraSupport;
use App\Support\Caja\ChequeTerceroEndosoAnitaSupport;
use App\Support\Caja\IngresoEgresoAnitaNumeracionSupport;
use App\Support\Caja\IngresoEgresoAnitaTesmovSupport;
use App\Support\Caja\IngresoEgresoSolicitudpagoSupport;
use App\Support\Compras\AnitaSync\Pagoproveedor\PagoproveedorAnitaCrownClaveSupport;
use App\Support\Compras\AnitaSync\Pagoproveedor\PagoproveedorAnitaNumeracionSupport;
use App\Support\Compras\AnitaSync\Pagoproveedor\PagoproveedorAnitaRetencionEscrituraSupport;
use App\Support\Compras\AnitaSync\Pagoproveedor\PagoproveedorAnitaRetencionNumeracionSupport;
use App\Jobs\Compras\PagoproveedorAnitaSyncJob;
use App\Support\Compras\PagoproveedorAnitaBridgeGate;
use App\Support\Compras\PagoproveedorAnitaSyncEstado;
use App\Support\Compras\PagoproveedorAnitaSyncLock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use App\Support\Compras\PagoproveedorAplicacionCuentacorrienteSupport;
use App\Support\Compras\PagoproveedorAsientoArmadoSupport;
use App\Support\Compras\PagoproveedorLiquidacionSupport;
use App\Support\Compras\PagoproveedorEdicionCandadoSupport;
use App\Support\Compras\PagoproveedorMedioCajaTesoreriaSupport;
use App\Support\Compras\PagoproveedorOpaSobranteSupport;
use App\Support\Compras\ProveedorAnticipoCuentaContableSupport;
use App\Support\Compras\ProveedorCbuPagoSupport;
use App\Support\Compras\Retencion\PagoproveedorCuentaSinRetencionesSupport;
use App\Support\Compras\Retencion\PagoproveedorOpaRetencionBaseSupport;
use App\Support\Compras\Retencion\PagoproveedorRetencionPersistenciaSupport;
use App\Support\Compras\Retencion\RetencionGananciasPagoCorteSupport;
use App\Support\Compras\Retencion\RetencionesPagoResultado;
use App\Support\Database\EloquentAuditDeleteSupport;
use App\Support\Database\TransaccionServidorSupport;
use App\Models\Compras\RetencionIIBB;
use App\Support\Contable\AsientoBalanceSupport;
use App\Support\Contable\AsientoCargaManualSupport;
use App\Support\Contable\CuentaAutomaticaClaves;
use App\Support\Contable\CuentaAutomaticaResolver;
use App\Support\Contable\CuentacontableEmpresaHomologacionSupport;
use App\Support\Configuracion\SistemaNumeradorSupport;
use App\Support\Contable\PeriodoContableCierreSupport;
use App\Support\Numerico\NumeroDecimalLocalSupport;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class PagoproveedorService
{
    public function __construct(
        private PagoproveedorRepositoryInterface $pagoproveedorRepository,
        private Caja_MovimientoRepositoryInterface $cajaMovimientoRepository,
        private Caja_Movimiento_CuentacajaRepositoryInterface $cajaMovimientoCuentacajaRepository,
        private Caja_Movimiento_EstadoRepositoryInterface $cajaMovimientoEstadoRepository,
        private ChequeRepositoryInterface $chequeRepository,
        private AsientoRepositoryInterface $asientoRepository,
        private Asiento_MovimientoRepositoryInterface $asientoMovimientoRepository,
        private TipoasientoRepositoryInterface $tipoasientoRepository,
        private RetencionesPagoCalculator $retencionesPagoCalculator,
        private RetencionesPagoContextoBuilder $retencionesPagoContextoBuilder,
        private CuentacajaRepositoryInterface $cuentacajaRepository,
        private CuentacontableRepositoryInterface $cuentacontableRepository,
        private ProveedorCuentacorrienteAplicacionAnitaSyncService $cuentacorrienteAnitaSyncService,
    ) {}

    /** @var list<Pagoproveedor> OPA de sobrante borrada en esta petición; Anita se limpia después del commit. */
    private array $opasSobranteBorradas = [];

    /**
     * Preview AJAX del asiento TES (no graba).
     *
     * @param  array<string, mixed>  $data
     * @return array{mensaje: string, asiento: list<array<string, mixed>>}
     */
    public function generaAsientoContable(array $data): array
    {
        try {
            $decode = static function ($raw): array {
                if (is_array($raw)) {
                    return $raw;
                }
                $decoded = json_decode((string) ($raw ?? '[]'));

                return is_array($decoded) ? $decoded : [];
            };

            $empresaId = (int) ($data['empresa_id'] ?? 0);
            if ($empresaId <= 0) {
                $empresaId = (int) session('empresa_id');
            }
            if ($empresaId <= 0) {
                throw new \RuntimeException('Falta la empresa para armar el asiento de la orden de pago.');
            }

            $asiento = PagoproveedorAsientoArmadoSupport::armar(
                $decode($data['datoscaja'] ?? []),
                $decode($data['datoscontables'] ?? []),
                $decode($data['datoscheques_emitidos'] ?? []),
                $decode($data['datoscheques_recibidos'] ?? []),
                $decode($data['datoscomprobantes'] ?? []),
                $decode($data['datosretenciones'] ?? []),
                $empresaId,
                (int) ($data['proveedor_id'] ?? 0),
                (string) ($data['fecha'] ?? date('Y-m-d')),
                $this->cuentacajaRepository,
                $this->cuentacontableRepository,
                (string) ($data['proveedor_nombre'] ?? ''),
                (string) ($data['numerotransaccion'] ?? $data['numero_op'] ?? ''),
                (int) ($data['moneda_id'] ?? 1),
                NumeroDecimalLocalSupport::aFloat($data['cotizacion'] ?? 1, 1.0),
            );

            return ['mensaje' => 'ok', 'asiento' => $asiento];
        } catch (\Throwable $e) {
            Log::warning('pagoproveedor.genera_asiento.fallo', [
                'mensaje' => $e->getMessage(),
                'empresa_id' => (int) ($data['empresa_id'] ?? 0),
            ]);

            return ['mensaje' => 'error', 'errores' => $e->getMessage()];
        }
    }

    /**
     * @return array{mensaje?:string,errores?:string,pagoproveedor_id?:int}
     */
    public function guardaPago(Request $request): array
    {
        $data = $request->all();
        $empresaId = (int) ($data['empresa_id'] ?? 0);

        PeriodoContableCierreSupport::assertOperacionPermitida(
            $empresaId,
            (string) ($data['fecha'] ?? date('Y-m-d')),
            PeriodoContableCierreSupport::ALCANCE_CAJA
        );

        try {
            $estado = (string) ($data['estado'] ?? 'CONFIRMADA');
            if (! in_array($estado, ['PRE CARGA', 'CONFIRMADA'], true)) {
                $estado = 'CONFIRMADA';
            }
            // Validar asiento ANTES de abrir TX / numerar OP / tocar Anita.
            $this->assertAsientoBalanceadoAntesDeGrabar($data, $estado);
            PagoproveedorCuentaSinRetencionesSupport::assertMediosValidos($data);
            // Preflight numeradores Anita (solo lectura): evita quemar correlativos si falta retención/OPP.
            $tipoComprobante = $this->resolverTipoComprobanteAlta($data);
            $this->assertNumeradoresAnitaAntesDeGrabar($empresaId, $data, $estado, $tipoComprobante);

            $cbuElegido = ProveedorCbuPagoSupport::resolverDesdeRequest(
                (int) $data['proveedor_id'],
                $data['proveedor_formapago_id'] ?? null,
                $data['cbu_pago'] ?? null
            );
            $reservaNumero = $this->nuevaReservaNumeroOp($empresaId, $tipoComprobante);
            $this->reservarNumeroOpUnaVez($reservaNumero);

            $pago = $this->enTransaccionConReintento(fn () => DB::transaction(function () use ($data, $request, $empresaId, $estado, $tipoComprobante, $cbuElegido, $reservaNumero) {
                $numero = (int) $reservaNumero->numero;
                $sucursal = PagoproveedorAnitaNumeracionSupport::sucursalParaOp($empresaId);

                $monedaId = (int) ($data['moneda_id'] ?? 1);
                $cotizacion = PagoproveedorAsientoArmadoSupport::cotizacionUnicaDelPago(
                    $monedaId,
                    NumeroDecimalLocalSupport::aFloat($data['cotizacion'] ?? 1, 1.0),
                    (string) ($data['fecha'] ?? date('Y-m-d'))
                );

                $pago = $this->pagoproveedorRepository->create([
                    'empresa_id' => $empresaId,
                    'tipotransaccion_caja_id' => $this->tipotransaccionCajaIdParaComprobante(
                        $tipoComprobante,
                        $data['tipotransaccion_caja_id'] ?? null
                    ),
                    'tipocomprobante' => $tipoComprobante,
                    'letra' => PagoproveedorAnitaCrownClaveSupport::letraDocumento(),
                    'sucursal' => $sucursal,
                    'numerotransaccion' => (string) $numero,
                    'fecha' => $data['fecha'],
                    'caja_id' => ($data['caja_id'] ?? null) ?: null,
                    'proveedor_id' => (int) $data['proveedor_id'],
                    'proveedor_formapago_id' => $cbuElegido['proveedor_formapago_id'] ?? null,
                    'cbu_pago' => $cbuElegido['cbu_pago'] ?? null,
                    'detalle' => (string) ($data['detalle'] ?? ('Orden de pago Nro. '.$numero)),
                    'estado' => $estado,
                    'monto' => (float) ($data['monto'] ?? $data['totalfinalpago'] ?? 0),
                    'cotizacion' => $cotizacion,
                    'moneda_id' => $monedaId,
                    'modo_cotizacion' => (string) ($data['modo_cotizacion'] ?? config('pagoproveedor.modo_cotizacion_default', 'factura')),
                    'usuario_id' => Auth::id(),
                ] + $this->columnasRetencionOpaAlta($data));

                $this->registrarEstado($pago, $estado, 'Alta de orden de pago');
                $this->persistirDetalle($pago, $data, $request, true);

                return $pago;
            }));

            $this->programarDevolucionNumeroSiRollbackExterno($reservaNumero);
            $reservaNumero->confirmado = true;
            $this->alinearNumeradorAnitaSiNumeroErp($reservaNumero);

            $replica = $this->replicarAnitaTrasCommit($pago->fresh(), false, 'grabar');

            $out = [
                'mensaje' => 'ok',
                'pagoproveedor_id' => $pago->id,
                'numerotransaccion' => (string) $pago->numerotransaccion,
            ];
            $out = $this->aplicarReplicaEnResultado($out, $replica);

            return $this->agregarAvisoSinRetenciones($out, $data);
        } catch (\Throwable $e) {
            if (isset($reservaNumero) && empty($reservaNumero->confirmado)) {
                $this->devolverNumeroOpSiNoUsado($reservaNumero);
            }
            $nivel = $e instanceof \InvalidArgumentException ? 'warning' : 'error';
            Log::{$nivel}('pagoproveedor.guardar.fallo', [
                'mensaje' => $e->getMessage(),
                'archivo' => $e->getFile(),
                'linea' => $e->getLine(),
                'proveedor_id' => (int) ($data['proveedor_id'] ?? 0),
                'cbu_pago' => (string) ($data['cbu_pago'] ?? ''),
            ]);

            return ['errores' => $e->getMessage()];
        }
    }

    /**
     * @return array{mensaje?:string,errores?:string}
     */
    public function actualizaPago(Request $request, int $id): array
    {
        $data = $request->all();
        $empresaId = (int) ($data['empresa_id'] ?? 0);

        PeriodoContableCierreSupport::assertOperacionPermitida(
            $empresaId,
            (string) ($data['fecha'] ?? date('Y-m-d')),
            PeriodoContableCierreSupport::ALCANCE_CAJA
        );

        try {
            $pagoCandado = $this->pagoproveedorRepository->findOrFail($id);
            PagoproveedorEdicionCandadoSupport::assertEditable($pagoCandado);
            if (! empty($pagoCandado->caja_movimiento_id)) {
                // OPA de solicitud de pago: no recalcular retenciones desde el formulario.
                unset($data['retencion_activa']);
            }

            $estado = (string) ($data['estado'] ?? 'CONFIRMADA');
            if (! in_array($estado, ['PRE CARGA', 'CONFIRMADA'], true)) {
                $estado = (string) ($pagoCandado->estado ?? 'CONFIRMADA');
            }
            $this->assertAsientoBalanceadoAntesDeGrabar($data, $estado);
            PagoproveedorCuentaSinRetencionesSupport::assertMediosValidos($data);

            $this->enTransaccionConReintento(fn () => DB::transaction(function () use ($data, $request, $id) {
                $pago = $this->pagoproveedorRepository->findOrFail($id);
                PagoproveedorEdicionCandadoSupport::assertEditable($pago);
                if (in_array($pago->estado, Pagoproveedor::estadosFinalesBloqueados(), true)) {
                    throw new Exception('No se puede modificar una OP en estado '.$pago->estado.'.');
                }

                $cbuElegido = ProveedorCbuPagoSupport::resolverDesdeRequest(
                    (int) $data['proveedor_id'],
                    $data['proveedor_formapago_id'] ?? null,
                    $data['cbu_pago'] ?? null
                );

                $monedaId = (int) ($data['moneda_id'] ?? $pago->moneda_id ?? 1);
                $cotizacion = PagoproveedorAsientoArmadoSupport::cotizacionUnicaDelPago(
                    $monedaId,
                    NumeroDecimalLocalSupport::aFloat(
                        $data['cotizacion'] ?? $pago->cotizacion ?? 1,
                        1.0
                    ),
                    (string) ($data['fecha'] ?? $pago->fecha?->format('Y-m-d') ?? date('Y-m-d'))
                );

                $this->pagoproveedorRepository->update([
                    'fecha' => $data['fecha'],
                    'caja_id' => ($data['caja_id'] ?? null) ?: null,
                    'proveedor_id' => (int) $data['proveedor_id'],
                    'proveedor_formapago_id' => $cbuElegido['proveedor_formapago_id'] ?? null,
                    'cbu_pago' => $cbuElegido['cbu_pago'] ?? null,
                    'detalle' => (string) ($data['detalle'] ?? $pago->detalle),
                    'estado' => (string) ($data['estado'] ?? $pago->estado),
                    'monto' => (float) ($data['monto'] ?? $data['totalfinalpago'] ?? $pago->monto),
                    'cotizacion' => $cotizacion,
                    'moneda_id' => $monedaId,
                    'modo_cotizacion' => (string) ($data['modo_cotizacion'] ?? $pago->modo_cotizacion),
                    'tipotransaccion_caja_id' => $this->resolverTipoCajaActualizacion($data, $pago),
                    'tipocomprobante' => $this->resolverTipoComprobanteActualizacion($data, $pago),
                ] + $this->columnasRetencionOpaActualizacion($data, $id), $id);

                $pago = $this->pagoproveedorRepository->findOrFail($id);
                $this->registrarEstado($pago, (string) $pago->estado, 'Actualización de orden de pago');
                $this->persistirDetalle($pago, $data, $request, false);
            }));

            $pago = $this->pagoproveedorRepository->findOrFail($id);
            $replica = $this->replicarAnitaTrasCommit($pago, true, 'actualizar');

            $out = ['mensaje' => 'ok'];
            $out = $this->aplicarReplicaEnResultado($out, $replica);

            return $this->agregarAvisoSinRetenciones($out, $data);
        } catch (\Throwable $e) {
            $nivel = $e instanceof \InvalidArgumentException ? 'warning' : 'error';
            Log::{$nivel}('pagoproveedor.actualizar.fallo', [
                'id' => $id,
                'mensaje' => $e->getMessage(),
                'archivo' => $e->getFile(),
                'linea' => $e->getLine(),
                'proveedor_id' => (int) ($data['proveedor_id'] ?? 0),
                'cbu_pago' => (string) ($data['cbu_pago'] ?? ''),
            ]);

            return ['errores' => $e->getMessage()];
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function persistirDetalle(Pagoproveedor $pago, array $data, Request $request, bool $esAlta): void
    {
        $aplicaciones = $this->resolverAplicacionesDesdeRequest($data);
        PagoproveedorAplicacionCuentacorrienteSupport::reemplazarAplicaciones($pago, $aplicaciones);

        $hayAplicaciones = $this->hayAplicacionConMonto($aplicaciones);
        $anticipo = $this->resolverImporteAnticipo($pago, $data, $aplicaciones, $hayAplicaciones);

        // Retenciones antes que la OPA: el asiento sale de las grabadas, y la OPA tiene
        // que ser el mismo sobrante que el asiento debita a anticipos.
        $this->persistirRetenciones($pago, $data);

        $asientoOperacion = null;
        if ($pago->estado !== 'PRE CARGA') {
            $asientoOperacion = $this->construirArraysAsientoDesdeOperacion($pago, $data);
            if ($hayAplicaciones) {
                $this->assertSobranteNoEsRetencionSinDescontar($pago, (float) $asientoOperacion['sobrante_asiento']);
            }
            $anticipo = $this->alinearSobranteConAsiento($pago, $anticipo, $asientoOperacion['sobrante_asiento']);
        }

        if ($hayAplicaciones) {
            if ($pago->estado !== 'PRE CARGA') {
                $this->sincronizarOpaDeSobrante($pago, $anticipo);
            }
        } elseif ($anticipo > 0.01) {
            PagoproveedorAplicacionCuentacorrienteSupport::crearAnticipo(
                $pago,
                $anticipo,
                (int) ($pago->moneda_id ?: ($data['moneda_id'] ?? 1)),
                (float) ($pago->cotizacion ?: 1),
            );
            $this->marcarComoOpa($pago);
        }

        $cajaMovimientoId = $this->persistirCajaMovimiento($pago, $data, $esAlta);
        $data['pagoproveedor_id'] = $pago->id;
        $data['proveedor_emitido_ids'] = $data['proveedor_emitido_ids']
            ?? array_fill(0, count($data['numerocheque_emitidos'] ?? []), $pago->proveedor_id);

        if ($cajaMovimientoId > 0) {
            $this->chequeRepository->guardarChequeIngresoEgreso(
                $data,
                $esAlta ? 'create' : 'update',
                $cajaMovimientoId
            );
            Cheque::query()
                ->where('caja_movimiento_id', $cajaMovimientoId)
                ->whereNull('pagoproveedor_id')
                ->update(['pagoproveedor_id' => $pago->id]);
        }

        if ($pago->estado !== 'PRE CARGA' && $asientoOperacion !== null) {
            $data = $this->resolverAsientoAGrabar($pago, $data, $asientoOperacion);
            $this->assertAsientoSinRetencionesSiCorresponde($pago, $data);
            $this->assertHayMedioSiAsientoAcreditaTesoreria($pago, $data, $cajaMovimientoId);
            if (empty($data['cuentacontable_ids'])) {
                throw new Exception('No se pudo armar el asiento contable de la OP (sin líneas).');
            }
            $this->persistirAsiento($pago, $data);
        }
    }

    /**
     * Un asiento editado a mano no puede llevar retenciones si el pago es con una cuenta sin retenciones.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertAsientoSinRetencionesSiCorresponde(Pagoproveedor $pago, array $data): void
    {
        $cuenta = PagoproveedorCuentaSinRetencionesSupport::cuentaDelPago($data);
        if ($cuenta === null) {
            return;
        }

        $idsRetencion = $this->idsCuentasRetencion((int) $pago->empresa_id);
        foreach ($data['cuentacontable_ids'] ?? [] as $i => $cuentaId) {
            if (! isset($idsRetencion[(int) $cuentaId])) {
                continue;
            }
            $monto = NumeroDecimalLocalSupport::aFloat($data['debeasientos'][$i] ?? 0)
                - NumeroDecimalLocalSupport::aFloat($data['haberasientos'][$i] ?? 0);
            if (abs($monto) >= 0.005) {
                throw new Exception(
                    PagoproveedorCuentaSinRetencionesSupport::mensaje($cuenta)
                    .' El asiento tiene líneas en cuentas de retención: vacíe la grilla del asiento para que se rearme.'
                );
            }
        }
    }

    /**
     * @param  array<string, mixed>  $out
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function agregarAvisoSinRetenciones(array $out, array $data): array
    {
        $cuenta = PagoproveedorCuentaSinRetencionesSupport::cuentaDelPago($data);
        if ($cuenta === null) {
            return $out;
        }

        $out['aviso'] = trim(PagoproveedorCuentaSinRetencionesSupport::mensaje($cuenta).' '.($out['aviso'] ?? ''));

        return $out;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function asientoFueEditadoManual(array $data): bool
    {
        return AsientoCargaManualSupport::fueEditadoManual(
            $data['carga_cuentacontable_manuales'] ?? []
        );
    }

    /**
     * Un sobrante igual a las retenciones (total o una sola) es casi siempre el medio cargado
     * por el total de la factura sin descontar lo retenido: terminaría como anticipo + OPA.
     */
    private function assertSobranteNoEsRetencionSinDescontar(Pagoproveedor $pago, float $sobrante): void
    {
        $sobrante = round(max(0.0, $sobrante), 2);
        if ($sobrante < 0.01) {
            return;
        }

        $monedaPagoId = (int) ($pago->moneda_id ?: 1);
        $cotizacionPago = (float) ($pago->cotizacion ?: 1);
        $importes = [];
        foreach (Pagoproveedor_Retencion::query()->where('pagoproveedor_id', $pago->id)->get() as $ret) {
            $importe = abs((float) ($ret->importe ?? 0));
            if ($importe <= 0) {
                continue;
            }
            $importes[] = round(PagoproveedorAsientoArmadoSupport::convertirMontoRetencionAMonedaPago(
                $importe,
                $monedaPagoId,
                $cotizacionPago
            ), 2);
        }
        if ($importes === []) {
            return;
        }

        $candidatos = array_merge([round(array_sum($importes), 2)], $importes);
        foreach ($candidatos as $retenido) {
            if (abs($sobrante - $retenido) < 0.01) {
                $fmt = static fn (float $n): string => number_format($n, 2, ',', '.');
                throw new Exception(
                    'Los medios de pago superan lo que hay que desembolsar en '.$fmt($sobrante)
                    .', que es justo el importe retenido. Descuente las retenciones del efectivo/transferencia/cheque'
                    .' (a desembolsar = aplicado − retenciones); si no, ese importe queda como anticipo y OPA.'
                );
            }
        }
    }

    /**
     * La OPA es el sobrante que contabiliza el asiento (medios + retenciones grabadas − aplicado).
     * El form lo calcula con las retenciones de pantalla; si el servidor las recalculó distinto,
     * manda el asiento y el monto de la OP se corre la misma diferencia.
     */
    private function alinearSobranteConAsiento(Pagoproveedor $pago, float $anticipoForm, float $sobranteAsiento): float
    {
        $anticipoForm = round(max(0.0, $anticipoForm), 2);
        $sobranteAsiento = round(max(0.0, $sobranteAsiento), 2);
        $diferencia = round($sobranteAsiento - $anticipoForm, 2);
        if (abs($diferencia) < 0.01) {
            return $anticipoForm;
        }

        $monto = round(abs((float) $pago->monto) + $diferencia, 2);
        Log::info('pagoproveedor.sobrante.alineado_al_asiento', [
            'pagoproveedor_id' => $pago->id,
            'numero' => $pago->numerotransaccion,
            'anticipo_form' => $anticipoForm,
            'sobrante_asiento' => $sobranteAsiento,
            'monto_anterior' => (float) $pago->monto,
            'monto' => $monto,
        ]);
        $this->pagoproveedorRepository->update(['monto' => $monto], $pago->id);
        $pago->monto = $monto;

        return $sobranteAsiento;
    }

    /**
     * Asiento que se graba. El armado de la operación, salvo edición manual real.
     * La grilla de una OP ya grabada vuelve con las líneas marcadas manuales aunque nadie
     * las toque: si son las mismas del asiento grabado y la operación cambió, se rearma.
     * Una edición manual tiene que seguir contabilizando el sobrante en anticipos.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $asientoOperacion
     * @return array<string, mixed>
     */
    private function resolverAsientoAGrabar(Pagoproveedor $pago, array $data, array $asientoOperacion): array
    {
        if (! $this->asientoFueEditadoManual($data)) {
            return array_merge($data, $asientoOperacion);
        }

        $cuentaAnticipoId = (int) (ProveedorAnticipoCuentaContableSupport::cuentaAnticipoId((int) $pago->empresa_id) ?? 0);

        if ($this->asientoFormIgualAlGrabado($pago, $data)) {
            $mismoTotal = abs($this->totalDebePayload($data) - $this->totalDebePayload($asientoOperacion)) < 0.05;
            $mismoAnticipo = $cuentaAnticipoId <= 0
                || abs($this->netoCuentaPayload($data, $cuentaAnticipoId) - $this->netoCuentaPayload($asientoOperacion, $cuentaAnticipoId)) < 0.05;
            if ($mismoTotal && $mismoAnticipo) {
                return $data;
            }

            Log::info('pagoproveedor.asiento.rearmado_por_cambio_operacion', [
                'pagoproveedor_id' => $pago->id,
                'numero' => $pago->numerotransaccion,
                'asiento_id' => $pago->asiento_id,
            ]);

            return array_merge($data, $asientoOperacion);
        }

        $this->assertSobranteContabilizado($pago, $data, $asientoOperacion, $cuentaAnticipoId);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $asientoOperacion
     */
    private function assertSobranteContabilizado(
        Pagoproveedor $pago,
        array $data,
        array $asientoOperacion,
        int $cuentaAnticipoId,
    ): void {
        if ($cuentaAnticipoId <= 0) {
            return;
        }

        $esperado = round($this->netoCuentaPayload($asientoOperacion, $cuentaAnticipoId), 2);
        $cargado = round($this->netoCuentaPayload($data, $cuentaAnticipoId), 2);
        if (abs($esperado - $cargado) < 0.05) {
            return;
        }

        $cuenta = $this->cuentacontableRepository->find($cuentaAnticipoId);
        $nombreCuenta = trim(($cuenta->codigo ?? '').' '.($cuenta->nombre ?? ''));
        $fmt = static fn (float $n): string => number_format($n, 2, ',', '.');

        throw new Exception(
            'El asiento tiene que dejar '.$fmt($esperado).' neto al Debe de '.$nombreCuenta
            .' (sobrante de '.$fmt((float) $asientoOperacion['sobrante_asiento'])
            .' que queda como OPA a favor del proveedor). La grilla deja '.$fmt($cargado)
            .'. Corrija el asiento o vacíe la grilla para que se rearme.'
        );
    }

    /**
     * Las líneas del form son las del asiento grabado, sin cambios.
     *
     * @param  array<string, mixed>  $data
     */
    private function asientoFormIgualAlGrabado(Pagoproveedor $pago, array $data): bool
    {
        $asientoId = (int) ($pago->asiento_id ?? 0);
        if ($asientoId <= 0) {
            return false;
        }

        $grabado = [];
        foreach ($this->asientoMovimientoRepository->leeAsientoMovimiento($asientoId) as $mov) {
            $grabado[] = (int) $mov->cuentacontable_id.'|'.number_format(round((float) $mov->monto, 2), 2, '.', '');
        }

        $form = [];
        foreach ($data['cuentacontable_ids'] ?? [] as $i => $cuentaId) {
            $monto = round(
                NumeroDecimalLocalSupport::aFloat($data['debeasientos'][$i] ?? 0)
                - NumeroDecimalLocalSupport::aFloat($data['haberasientos'][$i] ?? 0),
                2
            );
            if ((int) $cuentaId <= 0 || abs($monto) < 0.005) {
                continue;
            }
            $form[] = (int) $cuentaId.'|'.number_format($monto, 2, '.', '');
        }

        sort($grabado);
        sort($form);

        return $grabado !== [] && $grabado === $form;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function netoCuentaPayload(array $payload, int $cuentaId): float
    {
        $neto = 0.0;
        foreach ($payload['cuentacontable_ids'] ?? [] as $i => $id) {
            if ((int) $id !== $cuentaId) {
                continue;
            }
            $neto += NumeroDecimalLocalSupport::aFloat($payload['debeasientos'][$i] ?? 0)
                - NumeroDecimalLocalSupport::aFloat($payload['haberasientos'][$i] ?? 0);
        }

        return $neto;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function totalDebePayload(array $payload): float
    {
        $total = 0.0;
        foreach ($payload['debeasientos'] ?? [] as $debe) {
            $total += NumeroDecimalLocalSupport::aFloat($debe);
        }

        return round($total, 2);
    }

    /**
     * Un haber contra fondo fijo / banco no reemplaza el medio de caja.
     * Sin ese medio no se escribe pago/auxpag/tesmov en Anita.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertHayMedioSiAsientoAcreditaTesoreria(
        Pagoproveedor $pago,
        array $data,
        int $cajaMovimientoId,
    ): void {
        if ((string) $pago->estado === 'PRE CARGA' || $cajaMovimientoId > 0) {
            return;
        }

        $haberIds = [];
        $cuentas = $data['cuentacontable_ids'] ?? [];
        $haberes = $data['haberasientos'] ?? $data['haberes'] ?? [];
        foreach ($cuentas as $i => $cuentaId) {
            $haber = NumeroDecimalLocalSupport::aFloat($haberes[$i] ?? 0);
            if ((int) $cuentaId > 0 && $haber > 0.009) {
                $haberIds[] = (int) $cuentaId;
            }
        }

        $tesoreria = PagoproveedorMedioCajaTesoreriaSupport::tesoreriaEnHaber(
            (int) $pago->empresa_id,
            $haberIds,
        );
        if ($tesoreria === []) {
            return;
        }

        throw new Exception(PagoproveedorMedioCajaTesoreriaSupport::mensajeFaltaMedio($tesoreria));
    }

    /**
     * Arma el movimiento de caja que faltó cuando el asiento acredita una sola
     * cuenta de tesorería por haber. No toca aplicaciones ni el asiento.
     * La réplica a Anita la hace el llamador, después del commit.
     */
    public function completarMedioCajaDesdeAsiento(Pagoproveedor $pago): int
    {
        $existente = (int) ($pago->caja_movimiento_id ?? 0);
        if ($existente > 0) {
            return $existente;
        }

        $asiento = null;
        if ((int) ($pago->asiento_id ?? 0) > 0) {
            $asiento = \App\Models\Contable\Asiento::query()
                ->with('asiento_movimientos')
                ->find((int) $pago->asiento_id);
        }
        if ($asiento === null) {
            throw new Exception(
                'La OP '.$pago->numerotransaccion.' no tiene asiento para armar el medio de caja.'
            );
        }

        $cuentasRetencion = $this->idsCuentasRetencion((int) $pago->empresa_id);
        $cotCabecera = (float) ($pago->cotizacion ?: 0);
        if ($cotCabecera <= 0) {
            $cotCabecera = 1.0;
        }
        $lineas = [];
        foreach ($asiento->asiento_movimientos as $mov) {
            $monto = (float) $mov->monto;
            if ($monto >= -0.009) {
                continue;
            }
            $cuentaId = (int) $mov->cuentacontable_id;
            // La retención ya tiene certificado y auxpag propio. No es un medio de caja.
            if (isset($cuentasRetencion[$cuentaId])) {
                continue;
            }
            $cotMov = (float) ($mov->cotizacion ?? 0);
            $lineas[] = [
                'cuentacontable_id' => $cuentaId,
                'importe' => round(abs($monto), 2),
                'moneda_id' => (int) ($mov->moneda_id ?: $pago->moneda_id ?: 1),
                'cotizacion' => $cotMov > 0 ? $cotMov : $cotCabecera,
            ];
        }

        $tesoreria = PagoproveedorMedioCajaTesoreriaSupport::tesoreriaEnHaber(
            (int) $pago->empresa_id,
            array_map(static fn (array $lin): int => $lin['cuentacontable_id'], $lineas),
        );
        $porCuenta = [];
        foreach ($tesoreria as $item) {
            if (count($item['cuentas']) !== 1) {
                $opciones = array_map(
                    static fn (array $caja): string => trim($caja['codigo'].' '.$caja['nombre']),
                    $item['cuentas'],
                );
                throw new Exception(
                    'OP '.$pago->numerotransaccion
                    .': el haber de tesorería coincide con más de una cuenta de caja ('
                    .implode(', ', $opciones).'). Hay que elegir el medio a mano.'
                );
            }
            $porCuenta[$item['cuentacontable_id']] = $item['cuentas'][0];
        }

        $data = [
            'cuentacaja_ids' => [],
            'montos' => [],
            'moneda_ids' => [],
            'cotizaciones' => [],
            'observaciones' => [],
            'numerocheque_emitidos' => [],
            'numerocheque_recibidos' => [],
        ];
        $nombres = [];
        foreach ($lineas as $lin) {
            $caja = $porCuenta[$lin['cuentacontable_id']] ?? null;
            if ($caja === null) {
                continue;
            }
            $data['cuentacaja_ids'][] = $caja['id'];
            $data['montos'][] = $lin['importe'];
            $data['moneda_ids'][] = $lin['moneda_id'];
            $data['cotizaciones'][] = $lin['cotizacion'];
            $data['observaciones'][] = 'OP '.$pago->numerotransaccion;
            $nombres[] = trim($caja['codigo'].' '.$caja['nombre']);
        }
        if ($data['cuentacaja_ids'] === []) {
            throw new Exception(
                'OP '.$pago->numerotransaccion.': el asiento no acredita una cuenta de tesorería.'
            );
        }

        $cajaMovimientoId = $this->persistirCajaMovimiento($pago, $data, true, true);
        $this->registrarEstado(
            $pago->fresh(),
            (string) $pago->estado,
            'Se generó el movimiento de caja ('.implode(', ', array_unique($nombres))
            .') que faltaba: el asiento acreditaba esa tesorería sin medio de pago.',
        );

        return $cajaMovimientoId;
    }

    /**
     * Solo lectura: OP + certificados de retención que se van a emitir.
     * Debe correr ANTES de cualquier siguienteNumeroConLock (Anita no revierte al rollback MySQL).
     *
     * @param  array<string, mixed>  $data
     */
    private function assertNumeradoresAnitaAntesDeGrabar(
        int $empresaId,
        array $data,
        string $estado,
        ?string $tipoComprobante = null
    ): void {
        if ($estado === 'PRE CARGA') {
            return;
        }

        $tipo = PagoproveedorAnitaNumeracionSupport::normalizarTipoComprobante($tipoComprobante);
        $opEnErp = SistemaNumeradorSupport::numeraDocumentoCajaEnErp($empresaId, $tipo);
        if (! $opEnErp && ! PagoproveedorAnitaNumeracionSupport::estaHabilitada()) {
            return;
        }
        if (! $opEnErp) {
            PagoproveedorAnitaNumeracionSupport::assertNumeradorDisponible($empresaId, $tipoComprobante);
        }
        if (! PagoproveedorAnitaNumeracionSupport::estaHabilitada()) {
            return;
        }
        if (PagoproveedorCuentaSinRetencionesSupport::cuentaDelPago($data) !== null) {
            return;
        }

        $tipos = $this->tiposRetencionConImporteDesdeRequest($data);
        if ($tipos === []) {
            $tipos = $this->tiposRetencionPrevistosPorCalculo($empresaId, $data);
        }
        foreach ($tipos as $tipoRetencion) {
            PagoproveedorAnitaRetencionNumeracionSupport::assertNumeradorDisponible($tipoRetencion, $empresaId);
        }
    }

    /**
     * Misma lógica que persistirRetenciones, sin escribir: qué tipos saldrían con importe.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private function tiposRetencionPrevistosPorCalculo(int $empresaId, array $data): array
    {
        $proveedorId = (int) ($data['proveedor_id'] ?? 0);
        if ($proveedorId <= 0) {
            return [];
        }
        $proveedor = Proveedor::query()->with(['condicionivas', 'condicionIIBBs'])->find($proveedorId);
        if ($proveedor === null) {
            return [];
        }

        $aplicaciones = $this->aplicacionesDesdeData($data);
        $opaBase = PagoproveedorOpaRetencionBaseSupport::activa($data, $aplicaciones)
            ? PagoproveedorOpaRetencionBaseSupport::bases($data)
            : null;
        $ctx = $this->retencionesPagoContextoBuilder->armarInput(
            proveedor: $proveedor,
            aplicaciones: $aplicaciones,
            fecha: (string) ($data['fecha'] ?? date('Y-m-d')),
            empresaId: $empresaId ?: null,
            monedaPagoId: (int) ($data['moneda_id'] ?? 1),
            cotizacionPago: NumeroDecimalLocalSupport::aFloat($data['cotizacion'] ?? 0) ?: null,
            excluirPagoproveedorId: null,
            overrides: PagoproveedorCuentaSinRetencionesSupport::aplicarAOverrides([
                'retencionganancia_id' => $data['retencionganancia_id'] ?? null,
                'retencioniva_id' => $data['retencioniva_id'] ?? null,
                'retencionsuss_id' => $data['retencionsuss_id'] ?? null,
                'iibb_provincia_id' => $data['iibb_provincia_id'] ?? null,
                'iibb_tasa' => $data['iibb_tasa'] ?? null,
                'calcular_ganancias' => $data['calcular_ganancias'] ?? true,
                'calcular_iva' => $data['calcular_iva'] ?? true,
                'calcular_suss' => $data['calcular_suss'] ?? true,
                'calcular_iibb' => $data['calcular_iibb'] ?? true,
            ], $data),
            importeNetoFallback: $opaBase['neto_gravado'] ?? (float) ($data['importe_neto_retencion'] ?? $data['monto'] ?? $data['totalfinalpago'] ?? 0),
            importeIvaFallback: $opaBase['importe_iva'] ?? (float) ($data['importe_iva_retencion'] ?? 0),
            iibbSobreNetoInformado: $opaBase !== null,
        );
        $resultado = $this->retencionesPagoCalculator->calcular($ctx['input']);
        RetencionGananciasPagoCorteSupport::cortarSiCorresponde($resultado->ganancias, $proveedor);

        $tipos = [];
        if ($resultado->ganancias->aplica && $resultado->ganancias->importeRetencion > 0) {
            $tipos[] = Pagoproveedor_Retencion::TIPO_GANANCIAS;
        }
        if ($resultado->iva->aplica && $resultado->iva->importeRetencion > 0) {
            $tipos[] = Pagoproveedor_Retencion::TIPO_IVA;
        }
        if ($resultado->suss->aplica && $resultado->suss->importeRetencion > 0) {
            $tipos[] = Pagoproveedor_Retencion::TIPO_SUSS;
        }
        if ($resultado->iibb->aplica && $resultado->iibb->importeRetencion > 0) {
            $tipos[] = Pagoproveedor_Retencion::TIPO_IIBB;
        }

        return $tipos;
    }

    /**
     * Tipos de retención con importe > 0 según el JSON de pantalla o flags de cálculo.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private function tiposRetencionConImporteDesdeRequest(array $data): array
    {
        $tipos = [];
        $raw = $data['pp_retenciones_json'] ?? $data['retenciones_json'] ?? null;
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $mapa = [
                    'ganancias' => Pagoproveedor_Retencion::TIPO_GANANCIAS,
                    'iva' => Pagoproveedor_Retencion::TIPO_IVA,
                    'suss' => Pagoproveedor_Retencion::TIPO_SUSS,
                    'iibb' => Pagoproveedor_Retencion::TIPO_IIBB,
                ];
                foreach ($mapa as $clave => $tipo) {
                    $fila = $decoded[$clave] ?? null;
                    if (! is_array($fila)) {
                        continue;
                    }
                    if (! empty($fila['aplica']) && (float) ($fila['importe'] ?? 0) > 0) {
                        $tipos[] = $tipo;
                    }
                }

                return $tipos;
            }
        }

        // Fallback: si la pantalla mandó importes sueltos.
        if (NumeroDecimalLocalSupport::aFloat($data['retencion_ganancias'] ?? 0) > 0) {
            $tipos[] = Pagoproveedor_Retencion::TIPO_GANANCIAS;
        }
        if (NumeroDecimalLocalSupport::aFloat($data['retencion_iva'] ?? 0) > 0) {
            $tipos[] = Pagoproveedor_Retencion::TIPO_IVA;
        }
        if (NumeroDecimalLocalSupport::aFloat($data['retencion_suss'] ?? 0) > 0) {
            $tipos[] = Pagoproveedor_Retencion::TIPO_SUSS;
        }
        if (NumeroDecimalLocalSupport::aFloat($data['retencion_iibb'] ?? 0) > 0) {
            $tipos[] = Pagoproveedor_Retencion::TIPO_IIBB;
        }

        return $tipos;
    }

    /**
     * Rechaza OP CONFIRMADA con asiento desbalanceado antes de abrir TX / numerar / tocar Anita.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertAsientoBalanceadoAntesDeGrabar(array $data, string $estado): void
    {
        if ($estado === 'PRE CARGA') {
            return;
        }

        $cuentas = $data['cuentacontable_ids'] ?? [];
        if (! is_array($cuentas) || $cuentas === []) {
            throw new Exception(
                'Falta el asiento contable. Abra la pestaña Asiento Contable (o revise medios/deuda) antes de grabar.'
            );
        }

        AsientoBalanceSupport::assertBalanceadoDesdePayload([
            'debes' => $data['debeasientos'] ?? $data['debes'] ?? [],
            'haberes' => $data['haberasientos'] ?? $data['haberes'] ?? [],
        ], 'asiento de la orden de pago');
    }

    /**
     * Rearma arrays de asiento (cuentacontable_ids / debe / haber) desde la operación.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function construirArraysAsientoDesdeOperacion(Pagoproveedor $pago, array $data): array
    {
        $datosCaja = [];
        foreach ($data['cuentacaja_ids'] ?? [] as $i => $cid) {
            $cid = (int) $cid;
            $monto = NumeroDecimalLocalSupport::aFloat($data['montos'][$i] ?? 0);
            if ($cid <= 0 || $monto <= 0) {
                continue;
            }
            $datosCaja[] = [
                'cuentacaja_ids' => $cid,
                'moneda_ids' => (int) ($data['moneda_ids'][$i] ?? $pago->moneda_id ?? 1),
                'montos' => $monto,
                'cotizaciones' => NumeroDecimalLocalSupport::aFloat(
                    $data['cotizaciones'][$i] ?? $pago->cotizacion ?? 1,
                    1.0
                ),
                'observaciones' => (string) ($data['observaciones'][$i] ?? ''),
            ];
        }

        $datosChequesEmitidos = [];
        foreach ($data['montocheque_emitidos'] ?? [] as $i => $montoRaw) {
            $monto = NumeroDecimalLocalSupport::aFloat($montoRaw);
            if ($monto <= 0) {
                continue;
            }
            $datosChequesEmitidos[] = [
                'cuentacaja_ids' => (int) ($data['cuentacaja_emitido_ids'][$i] ?? 0),
                'moneda_ids' => (int) ($data['moneda_emitido_ids'][$i] ?? $pago->moneda_id ?? 1),
                'montos' => $monto,
                'cotizaciones' => NumeroDecimalLocalSupport::aFloat(
                    $data['cotizacioncheque_emitidos'][$i] ?? 1,
                    1.0
                ),
                'fechapagos' => (string) ($data['fechapago_emitidos'][$i] ?? $pago->fecha?->format('Y-m-d') ?? ''),
                'numerocheques' => (string) ($data['numerocheque_emitidos'][$i] ?? ''),
            ];
        }

        $datosChequesRecibidos = [];
        foreach ($data['montocheque_recibidos'] ?? [] as $i => $montoRaw) {
            $monto = NumeroDecimalLocalSupport::aFloat($montoRaw);
            if ($monto <= 0) {
                continue;
            }
            $datosChequesRecibidos[] = [
                'moneda_ids' => (int) ($data['monedacheque_recibido_ids'][$i] ?? $pago->moneda_id ?? 1),
                'montos' => $monto,
                'cotizaciones' => NumeroDecimalLocalSupport::aFloat(
                    $data['cotizacioncheque_recibidos'][$i] ?? 1,
                    1.0
                ),
            ];
        }

        $datosComprobantes = [];
        foreach ($data['idcuentacorrientes'] ?? [] as $i => $ccId) {
            $ccId = (int) $ccId;
            $monto = NumeroDecimalLocalSupport::aFloat($data['montoaplicadocomprobantes'][$i] ?? 0);
            if ($ccId <= 0 || $monto <= 0) {
                continue;
            }
            $datosComprobantes[] = [
                'proveedor_cuentacorriente_ids' => $ccId,
                'montos' => $monto,
                'moneda_ids' => (int) ($data['monedacomprobante_ids'][$i] ?? $pago->moneda_id ?? 1),
                'cotizaciones' => NumeroDecimalLocalSupport::aFloat(
                    $data['cotizacioncomprobantes'][$i] ?? $pago->cotizacion ?? 1,
                    1.0
                ),
                'cotizacion_aplicadas' => NumeroDecimalLocalSupport::aFloat(
                    $data['cotizacion_aplicada_dia'][$i] ?? $data['cotizacioncomprobantes'][$i] ?? 1,
                    1.0
                ),
                'diferencias_cambio' => NumeroDecimalLocalSupport::aFloat($data['diferencias_cambio'][$i] ?? 0),
            ];
        }

        $datosRetenciones = [];
        foreach (
            Pagoproveedor_Retencion::query()->where('pagoproveedor_id', $pago->id)->get() as $ret
        ) {
            $importe = abs((float) ($ret->importe ?? 0));
            if ($importe <= 0) {
                continue;
            }
            $datosRetenciones[] = [
                'tiporetencion' => (string) $ret->tiporetencion,
                'montos' => $importe,
                'moneda_ids' => (int) ($ret->moneda_id ?: $pago->moneda_id ?: 1),
                'cotizaciones' => (float) ($ret->cotizacion ?: $pago->cotizacion ?: 1),
                'provincia_id' => $ret->provincia_id,
            ];
        }

        $proveedorNombre = (string) (
            $pago->proveedores->nombre
            ?? Proveedor::query()->find((int) $pago->proveedor_id)?->nombre
            ?? ''
        );

        $sobrante = null;
        $lineas = PagoproveedorAsientoArmadoSupport::armar(
            $datosCaja,
            [],
            $datosChequesEmitidos,
            $datosChequesRecibidos,
            $datosComprobantes,
            $datosRetenciones,
            (int) $pago->empresa_id,
            (int) $pago->proveedor_id,
            $pago->fecha?->format('Y-m-d') ?? date('Y-m-d'),
            $this->cuentacajaRepository,
            $this->cuentacontableRepository,
            $proveedorNombre,
            (string) ($pago->numerotransaccion ?? ''),
            (int) ($pago->moneda_id ?: 1),
            (float) ($pago->cotizacion ?: 1),
            $sobrante,
        );

        $out = [
            'sobrante_asiento' => (float) ($sobrante ?? 0),
            'cuentacontable_ids' => [],
            'centrocostoasiento_ids' => [],
            'monedaasiento_ids' => [],
            'debeasientos' => [],
            'haberasientos' => [],
            'cotizacionasientos' => [],
            'observacionasientos' => [],
            'cheque_ids' => [],
            'carga_cuentacontable_manuales' => [],
        ];

        foreach ($lineas as $linea) {
            $out['cuentacontable_ids'][] = $linea['cuentacontable_id'];
            $out['centrocostoasiento_ids'][] = $linea['centrocosto_id'] ?? 0;
            $out['monedaasiento_ids'][] = $linea['moneda_id'] ?? 1;
            $out['debeasientos'][] = $linea['debe'] === '' || $linea['debe'] === null ? '' : $linea['debe'];
            $out['haberasientos'][] = $linea['haber'] === '' || $linea['haber'] === null ? '' : $linea['haber'];
            $out['cotizacionasientos'][] = $linea['cotizacion'] ?? 1;
            $out['observacionasientos'][] = $linea['observacion'] ?? '';
            $out['cheque_ids'][] = (int) ($linea['cheque_id'] ?? 0) > 0 ? (int) $linea['cheque_id'] : null;
            $out['carga_cuentacontable_manuales'][] = $linea['carga_cuentacontable_manual'] ?? 'N';
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function resolverAplicacionesDesdeRequest(array $data): array
    {
        $out = $this->aplicacionesFormularioDesdeData($data);

        $ccIds = array_map(static fn (array $a) => (int) $a['proveedor_cuentacorriente_id'], $out);

        // La propuesta ya filtra las retenidas, pero acá también llega el armado manual de la OP
        // con ids de cuenta corriente elegidos a mano: el bloqueo tiene que valer igual.
        // assertNingunaBloqueada también levanta bloqueos automáticos por CAE vacío.
        app(ComprobanteProveedorBloqueoPagoService::class)->assertNingunaBloqueada($ccIds);
        $this->assertWscdcAntesDePagar($ccIds);

        return $out;
    }

    /**
     * Propuestas y programas informan el error por proveedor y siguen con los demás:
     * no pueden dejar escapar la excepción.
     *
     * @param  list<int>  $cuentacorrienteIds
     */
    private function motivoNoPagable(array $cuentacorrienteIds): ?string
    {
        try {
            $bloqueoPago = app(ComprobanteProveedorBloqueoPagoService::class);
            $bloqueoPago->levantarBloqueosCaeAusente($cuentacorrienteIds);
            $bloqueoPago->assertNingunaBloqueada($cuentacorrienteIds);
            $this->assertWscdcAntesDePagar($cuentacorrienteIds);
        } catch (ValidationException $e) {
            return implode(' ', \Illuminate\Support\Arr::flatten($e->errors()));
        }

        return null;
    }

    /**
     * Revalida WSCDC sobre las facturas aplicadas. Si ARCA rechaza o el total no cierra,
     * marca bloqueado_pago y corta la OP. WS caído también corta (no emitir a ciegas).
     *
     * @param  list<int>  $cuentacorrienteIds
     */
    private function assertWscdcAntesDePagar(array $cuentacorrienteIds): void
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $cuentacorrienteIds),
            static fn (int $id) => $id > 0
        )));
        if ($ids === []) {
            return;
        }

        $filas = DB::table('proveedor_cuentacorriente as cc')
            ->join('comprobante_proveedor as cp', 'cp.id', '=', 'cc.comprobante_proveedor_id')
            ->whereIn('cc.id', $ids)
            ->whereNotNull('cc.comprobante_proveedor_id')
            ->select('cp.id')
            ->distinct()
            ->get();

        if ($filas->isEmpty()) {
            return;
        }

        $compliance = app(ComprobanteProveedorComplianceValidacionService::class);
        $bloqueo = app(ComprobanteProveedorBloqueoPagoService::class);
        $detalle = [];

        foreach ($filas as $fila) {
            $cpId = (int) ($fila->id ?? 0);
            if ($cpId <= 0) {
                continue;
            }
            $comprobante = Comprobante_Proveedor::query()->find($cpId);
            if (! $comprobante) {
                continue;
            }

            $resultado = $compliance->validarWscdcDesdeComprobante($comprobante);
            if (! ($resultado['aplica'] ?? false) || ($resultado['ok'] ?? true)) {
                continue;
            }

            $motivo = trim((string) ($resultado['mensaje'] ?? 'Constatación ARCA (WSCDC) rechazada al pagar.'));
            $bloqueo->bloquearPorControlAutomatico($comprobante, $motivo);

            $nro = trim(implode('-', array_filter([
                strtoupper((string) ($comprobante->letra ?? '')),
                (string) ($comprobante->sucursal ?? ''),
                (string) ($comprobante->numerocomprobante ?? ''),
            ], static fn ($v) => (string) $v !== '')));

            $detalle[] = ($nro !== '' ? $nro : '#'.$cpId).' ('.$motivo.')';
        }

        if ($detalle === []) {
            return;
        }

        throw ValidationException::withMessages([
            'idcuentacorrientes' => 'No se puede pagar: constatación ARCA (WSCDC) falló en '
                .count($detalle).' comprobante(s): '.implode('; ', $detalle)
                .'. Se marcó bloqueado_pago. Corrija los datos o libere el bloqueo con motivo.',
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function aplicacionesFormularioDesdeData(array $data): array
    {
        $ids = $data['idcuentacorrientes'] ?? $data['proveedor_cuentacorriente_ids'] ?? [];
        $montos = $data['montoaplicadocomprobantes'] ?? $data['montos_aplicados'] ?? [];
        $monedas = $data['monedacomprobante_ids'] ?? $data['moneda_aplicada_ids'] ?? [];
        $cotizaciones = $data['cotizacioncomprobantes'] ?? $data['cotizaciones_aplicadas'] ?? [];
        $cotDia = $data['cotizacion_aplicada_dia'] ?? [];
        $dcs = $data['diferencias_cambio'] ?? [];

        $out = [];
        foreach ($ids as $i => $ccId) {
            $out[] = [
                'proveedor_cuentacorriente_id' => (int) $ccId,
                'montoaplicado' => (float) ($montos[$i] ?? 0),
                'moneda_id' => (int) ($monedas[$i] ?? ($data['moneda_id'] ?? 1)),
                'cotizacion' => (float) ($cotizaciones[$i] ?? ($data['cotizacion'] ?? 1)),
                'cotizacion_aplicada' => isset($cotDia[$i]) ? (float) $cotDia[$i] : null,
                'diferencia_cambio' => isset($dcs[$i]) ? (float) $dcs[$i] : null,
            ];
        }

        return $out;
    }

    /**
     * pago.c: ADELANTO fija in_tcomp=OPA antes de nro_op(). Hay que numerar con ese
     * comprobante (Ferli t_comp OPA; MultiEmpresa sigue en O{n}).
     *
     * @param  array<string, mixed>  $data
     */
    private function resolverTipoComprobanteAlta(array $data): string
    {
        $tipoCajaId = (int) ($data['tipotransaccion_caja_id'] ?? 0);
        $abrevCaja = $tipoCajaId > 0
            ? IngresoEgresoAnitaNumeracionSupport::abreviaturaTipo($tipoCajaId)
            : '';

        return PagoproveedorAnitaNumeracionSupport::normalizarTipoComprobante(
            $abrevCaja === 'OPA' ? 'OPA' : (string) ($data['tipocomprobante'] ?? ''),
            $this->esAnticipoSinAplicaciones($data)
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function esAnticipoSinAplicaciones(array $data): bool
    {
        $aplicaciones = $this->resolverAplicacionesDesdeRequest($data);
        if ($this->hayAplicacionConMonto($aplicaciones)) {
            return false;
        }

        $anticipo = (float) ($data['anticipo'] ?? $data['totalanticipo'] ?? 0);
        if ($anticipo <= 0) {
            $anticipo = abs((float) ($data['monto'] ?? $data['totalfinalpago'] ?? 0));
        }

        return $anticipo > 0.01;
    }

    /**
     * OPP/OPA: si la empresa tiene el numerador en el ERP, el correlativo sale de ahí.
     * Si no, sigue el numerador de Anita (pago.c).
     */
    private function siguienteNumeroComprobante(int $empresaId, string $tipoComprobante): int
    {
        $tipo = PagoproveedorAnitaNumeracionSupport::normalizarTipoComprobante($tipoComprobante);
        if (SistemaNumeradorSupport::numeraDocumentoCajaEnErp($empresaId, $tipo)) {
            $tipoId = (int) $this->tipotransaccionCajaIdParaComprobante($tipo, null);
            if ($tipoId <= 0) {
                throw new Exception('No hay tipo de transacción de caja '.$tipo.' para numerar la orden de pago en el ERP.');
            }

            return (int) SistemaNumeradorSupport::reservarSiguienteCaja($empresaId, $tipoId, 0);
        }

        return PagoproveedorAnitaNumeracionSupport::siguienteNumeroConLock($empresaId, $tipo);
    }

    private function nuevaReservaNumeroOp(int $empresaId, string $tipoComprobante): object
    {
        return (object) [
            'empresa_id' => $empresaId,
            'tipo' => PagoproveedorAnitaNumeracionSupport::normalizarTipoComprobante($tipoComprobante),
            'numero' => null,
            'confirmado' => false,
        ];
    }

    private function reservarNumeroOpUnaVez(object $reserva): int
    {
        if ($reserva->numero === null) {
            $reserva->numero = $this->siguienteNumeroComprobante(
                (int) $reserva->empresa_id,
                (string) $reserva->tipo
            );
        }

        return (int) $reserva->numero;
    }

    /**
     * Si el alta no persistió, devuelve el correlativo cuando todavía es el último.
     */
    private function devolverNumeroOpSiNoUsado(object $reserva): void
    {
        $numero = (int) ($reserva->numero ?? 0);
        $empresaId = (int) ($reserva->empresa_id ?? 0);
        $tipo = (string) ($reserva->tipo ?? 'OPP');
        if ($numero <= 0 || $empresaId <= 0) {
            return;
        }

        $enErp = Pagoproveedor::query()
            ->where('empresa_id', $empresaId)
            ->where('tipocomprobante', $tipo)
            ->where('numerotransaccion', (string) $numero)
            ->exists();
        if ($enErp) {
            return;
        }

        try {
            if (SistemaNumeradorSupport::numeraDocumentoCajaEnErp($empresaId, $tipo)) {
                SistemaNumeradorSupport::devolverCajaSiUltimo($empresaId, $tipo, $numero);
                PagoproveedorAnitaNumeracionSupport::devolverNumeroSiUltimo($empresaId, $tipo, $numero);
            } else {
                PagoproveedorAnitaNumeracionSupport::devolverNumeroSiUltimo($empresaId, $tipo, $numero);
            }
        } catch (\Throwable $e) {
            Log::warning('pagoproveedor.numeracion.devolucion_fallo', [
                'empresa_id' => $empresaId,
                'tipo' => $tipo,
                'numero' => $numero,
                'error' => $e->getMessage(),
            ]);
        }

        $reserva->numero = null;
    }

    /**
     * El numerador ERP no mueve Anita al reservar. Tras grabar, Anita queda
     * al menos en ese número. Si falla, la OP ya está grabada: se avisa y sigue.
     */
    private function alinearNumeradorAnitaSiNumeroErp(object $reserva): void
    {
        $numero = (int) ($reserva->numero ?? 0);
        $empresaId = (int) ($reserva->empresa_id ?? 0);
        $tipo = (string) ($reserva->tipo ?? 'OPP');
        if ($numero <= 0 || $empresaId <= 0) {
            return;
        }
        if (! SistemaNumeradorSupport::numeraDocumentoCajaEnErp($empresaId, $tipo)) {
            return;
        }

        try {
            PagoproveedorAnitaNumeracionSupport::alinearNumeradorSiMenor($empresaId, $tipo, $numero);
        } catch (\Throwable $e) {
            Log::warning('pagoproveedor.numeracion.anita_alineado_fallo', [
                'empresa_id' => $empresaId,
                'tipo' => $tipo,
                'numero' => $numero,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function programarDevolucionNumeroSiRollbackExterno(object $reserva): void
    {
        if (DB::transactionLevel() <= 0 || (int) ($reserva->numero ?? 0) <= 0) {
            return;
        }

        $copia = clone $reserva;
        DB::afterRollBack(function () use ($copia) {
            $this->devolverNumeroOpSiNoUsado($copia);
        });
    }

    private function tipotransaccionCajaIdParaComprobante(string $tipoComprobante, mixed $tipoCajaIdRequest): ?int
    {
        if (PagoproveedorAnitaNumeracionSupport::esTipoOpa($tipoComprobante)) {
            $tipoOpaId = IngresoEgresoSolicitudpagoSupport::tipotransaccionCajaIdPorAbreviaturaPublica('OPA');
            if ($tipoOpaId <= 0) {
                throw new Exception('No hay tipo de transacción de caja OPA. No se puede grabar un pago sin comprobantes aplicados.');
            }

            return $tipoOpaId;
        }

        $tipoCajaId = (int) ($tipoCajaIdRequest ?: 0);
        if ($tipoCajaId > 0) {
            return $tipoCajaId;
        }

        $porConfig = IngresoEgresoSolicitudpagoSupport::tipotransaccionCajaIdPorConfig();

        return $porConfig ?: null;
    }

    /**
     * @param  list<array<string, mixed>>  $aplicaciones
     */
    private function hayAplicacionConMonto(array $aplicaciones): bool
    {
        foreach ($aplicaciones as $apl) {
            if ((int) ($apl['proveedor_cuentacorriente_id'] ?? 0) > 0
                && abs((float) ($apl['montoaplicado'] ?? 0)) > 0.01) {
                return true;
            }
        }

        return false;
    }

    /**
     * Sin comprobantes aplicados el pago es OPA. Si se le aplican facturas, vuelve a OPP.
     */
    private function resolverTipoCajaActualizacion(array $data, Pagoproveedor $pago): int
    {
        if ($this->esAnticipoSinAplicaciones($data)) {
            $tipoOpaId = IngresoEgresoSolicitudpagoSupport::tipotransaccionCajaIdPorAbreviaturaPublica('OPA');
            if ($tipoOpaId <= 0) {
                throw new Exception('No hay tipo de transacción de caja OPA. No se puede grabar un pago sin comprobantes aplicados.');
            }

            return $tipoOpaId;
        }

        $tipoOpaId = IngresoEgresoSolicitudpagoSupport::tipotransaccionCajaIdPorAbreviaturaPublica('OPA');
        $actual = (int) ($data['tipotransaccion_caja_id'] ?? 0);
        if ($actual <= 0) {
            $actual = (int) $pago->tipotransaccion_caja_id;
        }
        if ($tipoOpaId > 0 && ($actual === $tipoOpaId || strtoupper((string) $pago->tipocomprobante) === 'OPA')) {
            $tipoOppId = IngresoEgresoSolicitudpagoSupport::tipotransaccionCajaIdPorAbreviaturaPublica('OPP');
            if ($tipoOppId > 0) {
                return $tipoOppId;
            }
        }

        return $actual;
    }

    private function resolverTipoComprobanteActualizacion(array $data, Pagoproveedor $pago): string
    {
        if ($this->esAnticipoSinAplicaciones($data)) {
            return 'OPA';
        }

        $tipo = strtoupper(trim((string) ($pago->tipocomprobante ?: 'OPP')));

        return $tipo === 'OPA' ? 'OPP' : ($tipo !== '' ? $tipo : 'OPP');
    }

    private function marcarComoOpa(Pagoproveedor $pago): void
    {
        $tipoOpaId = IngresoEgresoSolicitudpagoSupport::tipotransaccionCajaIdPorAbreviaturaPublica('OPA');
        $upd = ['tipocomprobante' => 'OPA'];
        if ($tipoOpaId > 0) {
            $upd['tipotransaccion_caja_id'] = $tipoOpaId;
        }
        $this->pagoproveedorRepository->update($upd, $pago->id);
        $pago->tipocomprobante = 'OPA';
        if ($tipoOpaId > 0) {
            $pago->tipotransaccion_caja_id = $tipoOpaId;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function persistirRetenciones(Pagoproveedor $pago, array $data): void
    {
        $proveedor = Proveedor::query()->with(['condicionivas', 'condicionIIBBs'])->find((int) $pago->proveedor_id);
        if ($proveedor === null) {
            return;
        }

        $aplicaciones = $this->aplicacionesDesdeData($data);
        // OPA sin facturas con base informada (neto o tasa de IVA): la base es la de la OPA,
        // no el importe del request.
        $opaBase = PagoproveedorOpaRetencionBaseSupport::activa($data, $aplicaciones)
            ? PagoproveedorOpaRetencionBaseSupport::bases($data)
            : null;
        $ctx = $this->retencionesPagoContextoBuilder->armarInput(
            proveedor: $proveedor,
            aplicaciones: $aplicaciones,
            fecha: $pago->fecha?->format('Y-m-d'),
            empresaId: (int) $pago->empresa_id ?: null,
            monedaPagoId: (int) ($pago->moneda_id ?: 1),
            cotizacionPago: (float) ($pago->cotizacion ?: 0) ?: null,
            excluirPagoproveedorId: (int) $pago->id ?: null,
            overrides: PagoproveedorCuentaSinRetencionesSupport::aplicarAOverrides([
                'retencionganancia_id' => $data['retencionganancia_id'] ?? null,
                'retencioniva_id' => $data['retencioniva_id'] ?? null,
                'retencionsuss_id' => $data['retencionsuss_id'] ?? null,
                'iibb_provincia_id' => $data['iibb_provincia_id'] ?? null,
                'iibb_tasa' => $data['iibb_tasa'] ?? null,
                'calcular_ganancias' => $data['calcular_ganancias'] ?? true,
                'calcular_iva' => $data['calcular_iva'] ?? true,
                'calcular_suss' => $data['calcular_suss'] ?? true,
                'calcular_iibb' => $data['calcular_iibb'] ?? true,
            ], $data),
            importeNetoFallback: $opaBase['neto_gravado']
                ?? (float) ($data['importe_neto_retencion'] ?? $data['monto'] ?? $pago->monto),
            importeIvaFallback: $opaBase['importe_iva']
                ?? (float) ($data['importe_iva_retencion'] ?? 0),
            iibbSobreNetoInformado: $opaBase !== null,
        );

        $resultado = $this->retencionesPagoCalculator->calcular($ctx['input']);
        RetencionGananciasPagoCorteSupport::cortarSiCorresponde($resultado->ganancias, $proveedor);

        if ($opaBase !== null) {
            $this->assertRetencionesNoCubrenTotalOpa($resultado, $opaBase['total']);
        }

        PagoproveedorRetencionPersistenciaSupport::reemplazarDesdeResultado(
            $pago,
            $resultado,
            (int) $pago->moneda_id,
            (float) $pago->cotizacion,
            $pago->estado !== 'PRE CARGA',
        );
    }

    /**
     * Alta: base de retención de la OPA sin facturas (solo si está activa).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function columnasRetencionOpaAlta(array $data): array
    {
        if (! PagoproveedorOpaRetencionBaseSupport::activa($data, $this->aplicacionesDesdeData($data))) {
            return [];
        }

        return PagoproveedorOpaRetencionBaseSupport::columnas($data);
    }

    /**
     * Edición: si la base aplica se regraba; si ya no aplica (hay facturas o se desactivó)
     * se apaga solo cuando estaba grabada.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function columnasRetencionOpaActualizacion(array $data, int $id): array
    {
        if (PagoproveedorOpaRetencionBaseSupport::activa($data, $this->aplicacionesDesdeData($data))) {
            return PagoproveedorOpaRetencionBaseSupport::columnas($data);
        }

        $previo = $this->pagoproveedorRepository->findOrFail($id);
        if ((bool) $previo->retencion_activa) {
            return PagoproveedorOpaRetencionBaseSupport::columnasDesactivadas();
        }

        return [];
    }

    /**
     * La OPA sin facturas queda por el total: si las retenciones lo cubren, no hay desembolso.
     */
    private function assertRetencionesNoCubrenTotalOpa(RetencionesPagoResultado $resultado, float $total): void
    {
        $retenido = 0.0;
        foreach ([$resultado->ganancias, $resultado->iva, $resultado->suss, $resultado->iibb] as $tipo) {
            if ($tipo->aplica && $tipo->importeRetencion > 0) {
                $retenido += $tipo->importeRetencion;
            }
        }
        $retenido = round($retenido, 2);

        if ($retenido > 0.009 && $retenido >= round($total, 2) - 0.009) {
            throw new Exception(
                'Las retenciones ('.number_format($retenido, 2, ',', '.').') cubren el total de la OPA ('
                .number_format($total, 2, ',', '.').'). Revise el neto gravado o la tasa de IVA.'
            );
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function aplicacionesDesdeData(array $data): array
    {
        $ids = $data['idcuentacorrientes'] ?? [];
        $montos = $data['montoaplicadocomprobantes'] ?? [];
        $cots = $data['cotizacion_aplicada_dia'] ?? ($data['cotizacioncomprobantes'] ?? []);
        $monedas = $data['monedacomprobante_ids'] ?? [];
        $out = [];
        foreach ($ids as $i => $ccId) {
            $ccId = (int) $ccId;
            if ($ccId <= 0) {
                continue;
            }
            $out[] = [
                'proveedor_cuentacorriente_id' => $ccId,
                'montoaplicado' => (float) ($montos[$i] ?? 0),
                'cotizacion_aplicada' => (float) ($cots[$i] ?? 0),
                'moneda_id' => isset($monedas[$i]) ? (int) $monedas[$i] : null,
            ];
        }

        return $out;
    }

    /**
     * Cuentas de retención (Ganancias, IVA, SUSS, IIBB). El haber de esas cuentas
     * no es un desembolso de caja: el certificado se replica aparte.
     *
     * @return array<int, true>
     */
    private function idsCuentasRetencion(int $empresaId): array
    {
        $ids = [];
        $claves = [
            CuentaAutomaticaClaves::PAGO_RETENCION_GANANCIAS,
            CuentaAutomaticaClaves::PAGO_RETENCION_IVA,
            CuentaAutomaticaClaves::PAGO_RETENCION_SUSS,
            CuentaAutomaticaClaves::PAGO_RETENCION_IIBB,
        ];
        foreach ($claves as $clave) {
            $cuentaId = (int) (CuentaAutomaticaResolver::resolverId($empresaId, $clave) ?? 0);
            if ($cuentaId > 0) {
                $ids[$cuentaId] = true;
                $ids[CuentacontableEmpresaHomologacionSupport::idParaEmpresa($cuentaId, $empresaId)] = true;
            }
        }
        foreach (RetencionIIBB::query()->where('cuentacontable_id', '>', 0)->pluck('cuentacontable_id') as $cuentaId) {
            $cuentaId = (int) $cuentaId;
            $ids[$cuentaId] = true;
            $ids[CuentacontableEmpresaHomologacionSupport::idParaEmpresa($cuentaId, $empresaId)] = true;
        }

        return $ids;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function persistirCajaMovimiento(
        Pagoproveedor $pago,
        array $data,
        bool $esAlta,
        bool $respetarCotizacion = false,
    ): int
    {
        $cuentacajaIds = array_values(array_filter(
            $data['cuentacaja_ids'] ?? [],
            static fn ($id) => (int) $id > 0
        ));
        $data['cuentacaja_ids'] = $cuentacajaIds;

        if (
            $cuentacajaIds === []
            && empty($data['numerocheque_emitidos'])
            && empty($data['numerocheque_recibidos'])
        ) {
            return (int) ($pago->caja_movimiento_id ?? 0);
        }

        $payload = $data;
        $payload['moneda_ids'] = array_values($payload['moneda_ids'] ?? []);
        $payload['montos'] = array_values($payload['montos'] ?? []);
        $payload['observaciones'] = array_values($payload['observaciones'] ?? []);
        $tipoOppId = (int) ($pago->tipotransaccion_caja_id ?: IngresoEgresoSolicitudpagoSupport::tipotransaccionCajaIdPorConfig());
        if ($tipoOppId <= 0) {
            throw new Exception('No hay tipo de transacción OPP configurado para el movimiento de caja de la OP.');
        }

        // Una sola TC del pago (pago.c in_cotizacion) en medios de caja.
        $fechaPago = $pago->fecha?->format('Y-m-d') ?? date('Y-m-d');
        if ($respetarCotizacion) {
            $cotPago = (float) ($pago->cotizacion ?: 1);
            if ($cotPago <= 0) {
                $cotPago = 1.0;
            }
        } else {
            $cotPago = PagoproveedorAsientoArmadoSupport::cotizacionUnicaDelPago(
                (int) ($pago->moneda_id ?: 1),
                (float) ($pago->cotizacion ?: 1),
                $fechaPago
            );
            if (abs((float) $pago->cotizacion - $cotPago) > 0.0001) {
                $pago->cotizacion = $cotPago;
                $pago->save();
            }
        }
        $monedasCaja = array_values($payload['moneda_ids'] ?? []);
        $cotizacionesPedidas = array_values($payload['cotizaciones'] ?? []);
        $cotsCaja = [];
        foreach (array_values($payload['cuentacaja_ids'] ?? []) as $i => $_cid) {
            if ($respetarCotizacion) {
                $cotLin = (float) ($cotizacionesPedidas[$i] ?? 0);
                $cotsCaja[] = $cotLin > 0 ? $cotLin : $cotPago;

                continue;
            }
            $monLin = (int) ($monedasCaja[$i] ?? $pago->moneda_id ?? 1);
            $cotsCaja[] = PagoproveedorAsientoArmadoSupport::cotizacionParaLinea($monLin, $cotPago);
        }
        if ($cotsCaja !== []) {
            $payload['cotizaciones'] = $cotsCaja;
        }

        $payload['empresa_id'] = $pago->empresa_id;
        $payload['fecha'] = $pago->fecha?->format('Y-m-d');
        $payload['caja_id'] = $pago->caja_id;
        $payload['detalle'] = $pago->detalle;
        $payload['pagoproveedor_id'] = $pago->id;
        $payload['proveedor_id'] = $pago->proveedor_id;
        $payload['monto'] = $pago->monto;
        $usuarioId = (int) (Auth::id() ?: 0);
        if ($usuarioId <= 0) {
            $usuarioId = (int) ($pago->usuario_id ?: 0);
        }
        $payload['usuario_id'] = $usuarioId > 0 ? $usuarioId : null;
        $payload['tipotransaccion_caja_id'] = $tipoOppId;
        $payload['numerotransaccion'] = (string) $pago->numerotransaccion;
        $payload['proveedor_formapago_id'] = $pago->proveedor_formapago_id;
        $payload['observaciones'] = $payload['observaciones'] ?? [];

        if (! $esAlta && $pago->caja_movimiento_id) {
            $this->cajaMovimientoRepository->update($payload, $pago->caja_movimiento_id);
            $cajaMovimientoId = (int) $pago->caja_movimiento_id;
            // Igual que Ingreso/Egreso: update sincroniza; create solo INSERTABA y duplicaba.
            $this->cajaMovimientoCuentacajaRepository->update($payload, $cajaMovimientoId);
        } else {
            $cajaMovimiento = $this->cajaMovimientoRepository->create($payload);
            if (! $cajaMovimiento instanceof Caja_Movimiento) {
                throw new Exception('No se pudo grabar el movimiento de caja de la OP.');
            }
            $cajaMovimientoId = (int) $cajaMovimiento->id;
            $this->cajaMovimientoCuentacajaRepository->create($payload, $cajaMovimientoId);
            $this->pagoproveedorRepository->update([
                'caja_movimiento_id' => $cajaMovimientoId,
                'tipotransaccion_caja_id' => $tipoOppId,
            ], $pago->id);

            if (Schema::hasColumn('caja_movimiento', 'pagoproveedor_id')) {
                Caja_Movimiento::query()->where('id', $cajaMovimientoId)->update(['pagoproveedor_id' => $pago->id]);
            }
        }

        // Solo en alta: create en cada update apilaba estados ACTIVO.
        if ($esAlta) {
            $estadoData = [
                'fechas' => [Carbon::now()],
                'estados' => [Caja_Movimiento_Estado::$enumEstado[0]['valor'] ?? 'ACTIVO'],
                'observacionestados' => ['Movimiento de caja OP '.$pago->numerotransaccion],
                'usuario_ids' => [Auth::id()],
            ];
            $this->cajaMovimientoEstadoRepository->create($estadoData, $cajaMovimientoId);
        }

        return $cajaMovimientoId;
    }

    /**
     * Sobrante de una OPP ya grabada: OPA con el mismo número y crédito en cuenta corriente.
     * No mueve caja ni asiento: eso ya está en la OPP.
     */
    public function generarOpaSobrante(int $pagoproveedorId, float $anticipo): Pagoproveedor
    {
        $pago = $this->pagoproveedorRepository->findOrFail($pagoproveedorId);
        if (strtoupper((string) $pago->tipocomprobante) !== 'OPP') {
            throw new Exception('Solo una OPP con facturas aplicadas genera la OPA del sobrante.');
        }

        $opa = $this->sincronizarOpaDeSobrante($pago, round($anticipo, 2));
        if ($opa === null) {
            throw new Exception('No quedó OPA de sobrante para la OPP '.$pago->numerotransaccion.'.');
        }

        return $opa;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $aplicaciones
     */
    private function resolverImporteAnticipo(
        Pagoproveedor $pago,
        array $data,
        array $aplicaciones,
        bool $hayAplicaciones,
    ): float {
        $anticipo = round((float) ($data['anticipo'] ?? $data['totalanticipo'] ?? 0), 2);
        if ($anticipo > 0.01) {
            return $anticipo;
        }
        if (! $hayAplicaciones) {
            return round(abs((float) ($pago->monto ?? $data['monto'] ?? 0)), 2);
        }

        $monedaPago = (int) ($pago->moneda_id ?: 1);
        $cotPago = (float) ($pago->cotizacion ?: 1);
        $aplicado = 0.0;
        foreach ($aplicaciones as $apl) {
            $monto = abs((float) ($apl['montoaplicado'] ?? 0));
            if ($monto <= 0) {
                continue;
            }
            $monedaDeuda = (int) ($apl['moneda_id'] ?? $monedaPago);
            $cotDeuda = (float) ($apl['cotizacion'] ?? $cotPago);
            $cotApl = (float) ($apl['cotizacion_aplicada'] ?? 0);
            if ($cotApl <= 0) {
                $cotApl = $cotPago;
            }
            $liq = PagoproveedorLiquidacionSupport::calcular($monto, $monedaDeuda, $cotDeuda, $monedaPago, $cotApl);
            $aplicado += (float) $liq['equivalente_pago'];
        }

        return round(abs((float) $pago->monto) - $aplicado, 2);
    }

    /**
     * Con facturas aplicadas, el sobrante es una OPA hermana (mismo número, sin caja ni asiento).
     * Anita la toma como crédito abierto. Sin sobrante, se borra la OPA generada si nadie la aplicó.
     */
    private function sincronizarOpaDeSobrante(Pagoproveedor $opp, float $anticipo): ?Pagoproveedor
    {
        $anticipo = round($anticipo, 2);
        $hija = PagoproveedorOpaSobranteSupport::hija($opp);

        if ($anticipo <= 0.01) {
            if ($hija !== null) {
                $this->borrarOpaSobranteLocal($hija);
            }

            return null;
        }

        if ($hija === null) {
            $tipoOpaId = IngresoEgresoSolicitudpagoSupport::tipotransaccionCajaIdPorAbreviaturaPublica('OPA');
            if ($tipoOpaId <= 0) {
                throw new Exception('No hay tipo de transacción de caja OPA. No se puede grabar el sobrante.');
            }
            $hija = $this->pagoproveedorRepository->create([
                'empresa_id' => $opp->empresa_id,
                'tipotransaccion_caja_id' => $tipoOpaId,
                'tipocomprobante' => 'OPA',
                'letra' => (string) ($opp->letra ?? ' '),
                'sucursal' => (int) $opp->sucursal,
                'numerotransaccion' => (string) $opp->numerotransaccion,
                'fecha' => $opp->fecha?->format('Y-m-d'),
                'caja_id' => null,
                'proveedor_id' => $opp->proveedor_id,
                'detalle' => 'Sobrante de OPP '.$opp->sucursal.'-'.$opp->numerotransaccion,
                'estado' => 'CONFIRMADA',
                'monto' => $anticipo,
                'cotizacion' => (float) ($opp->cotizacion ?: 1),
                'moneda_id' => (int) ($opp->moneda_id ?: 1),
                'modo_cotizacion' => (string) ($opp->modo_cotizacion ?: 'factura'),
                'usuario_id' => $opp->usuario_id ?: Auth::id(),
                'asiento_id' => null,
                'caja_movimiento_id' => null,
                'pagoproveedor_origen_id' => $opp->id,
            ]);
            $this->registrarEstado($hija, 'CONFIRMADA', 'OPA por sobrante de OPP '.$opp->numerotransaccion);
        } else {
            PagoproveedorOpaSobranteSupport::assertSinAplicar($hija);
            $this->pagoproveedorRepository->update([
                'fecha' => $opp->fecha?->format('Y-m-d'),
                'proveedor_id' => $opp->proveedor_id,
                'monto' => $anticipo,
                'cotizacion' => (float) ($opp->cotizacion ?: 1),
                'moneda_id' => (int) ($opp->moneda_id ?: 1),
                'detalle' => 'Sobrante de OPP '.$opp->sucursal.'-'.$opp->numerotransaccion,
            ], $hija->id);
            $hija = $this->pagoproveedorRepository->findOrFail($hija->id);
        }

        EloquentAuditDeleteSupport::each(
            Proveedor_Cuentacorriente::query()->where('pagoproveedor_id', $hija->id)
        );
        PagoproveedorAplicacionCuentacorrienteSupport::crearAnticipo(
            $hija,
            $anticipo,
            (int) ($hija->moneda_id ?: 1),
            (float) ($hija->cotizacion ?: 1),
        );

        return $hija;
    }

    private function borrarOpaSobranteLocal(Pagoproveedor $opa): void
    {
        PagoproveedorOpaSobranteSupport::borrarLocal($opa);
        $this->opasSobranteBorradas[] = $opa;
    }

    private function espejarOpaSobranteEnAnita(Pagoproveedor $pago): void
    {
        foreach ($this->opasSobranteBorradas as $opa) {
            try {
                $this->cuentacorrienteAnitaSyncService->eliminarPromovCabeceraPorPago($opa, false);
            } catch (\Throwable $e) {
                Log::warning('pagoproveedor.opa_sobrante.anita_delete', [
                    'pagoproveedor_id' => $opa->id,
                    'numero' => $opa->numerotransaccion,
                    'mensaje' => $e->getMessage(),
                ]);
            }
        }
        $this->opasSobranteBorradas = [];

        if (strtoupper((string) $pago->tipocomprobante) !== 'OPP') {
            return;
        }

        $hija = PagoproveedorOpaSobranteSupport::hija($pago);
        if ($hija === null || (string) $hija->estado === 'PRE CARGA') {
            return;
        }

        $this->cuentacorrienteAnitaSyncService->syncPorPagoproveedor((int) $hija->id);
    }

    /**
     * Réplica Anita después del commit ERP.
     * En línea: escribe ahora y devuelve aviso si falla (la OP ya está en el ERP).
     * Diferida: marca PENDIENTE y encola. El barrido horario es el respaldo.
     *
     * @return array{aviso: ?string, anita_diferida: bool}
     */
    public function replicarAnitaTrasCommit(Pagoproveedor $pago, bool $reemplazar, string $contexto = 'grabar'): array
    {
        $vacio = ['aviso' => null, 'anita_diferida' => false];

        if ((string) $pago->estado === 'PRE CARGA') {
            return $vacio;
        }

        if (! PagoproveedorAnitaBridgeGate::escrituraHabilitada()) {
            $this->marcarReplicaAnitaDirecta($pago, PagoproveedorAnitaSyncEstado::OMITIDO, null);

            return $vacio;
        }

        if (PagoproveedorAnitaBridgeGate::grabacionEnLineaHabilitada()) {
            try {
                // La marca nueva deja "superado" cualquier job anterior todavía en cola.
                PagoproveedorAnitaSyncLock::conLock((int) $pago->id, 30, function () use ($pago, $reemplazar) {
                    $this->marcarPendienteAnita($pago);
                    $this->sincronizarAnitaTesoreria($pago->fresh() ?? $pago, $reemplazar);
                });
                $this->marcarReplicaAnitaDirecta(
                    $pago->fresh() ?? $pago,
                    PagoproveedorAnitaSyncEstado::SYNC_OK,
                    null
                );

                return $vacio;
            } catch (LockTimeoutException) {
                // Otro proceso está escribiendo esta OP en Anita: se difiere a la cola.
                $marca = $this->marcarPendienteAnita($pago);
                $this->encolarAnita((int) $pago->id, $reemplazar, $marca);

                return ['aviso' => null, 'anita_diferida' => true];
            } catch (\Throwable $e) {
                $this->marcarReplicaAnitaDirecta(
                    $pago->fresh() ?? $pago,
                    PagoproveedorAnitaSyncEstado::ERROR,
                    $e->getMessage()
                );
                Log::error('pagoproveedor.anita.sync_post_commit.fallo', [
                    'contexto' => $contexto,
                    'pagoproveedor_id' => $pago->id,
                    'numero' => $pago->numerotransaccion,
                    'mensaje' => $e->getMessage(),
                ]);

                return [
                    'aviso' => $this->avisoFalloReplicaAnita($pago, $contexto, $e->getMessage()),
                    'anita_diferida' => false,
                ];
            }
        }

        $marca = $this->marcarPendienteAnita($pago);
        $this->encolarAnita((int) $pago->id, $reemplazar, $marca);

        return ['aviso' => null, 'anita_diferida' => true];
    }

    /**
     * Cierra el estado de réplica solo si nadie grabó la OP de nuevo (misma marca).
     * Lo usa la auditoría diaria después de reescribir Anita.
     */
    public function cerrarReplicaAnita(int $id, int $marca, bool $ok, ?string $error): void
    {
        Pagoproveedor::query()
            ->whereKey($id)
            ->where('anita_sync_marca', $marca)
            ->update([
                'anita_sync_estado' => $ok
                    ? PagoproveedorAnitaSyncEstado::SYNC_OK
                    : PagoproveedorAnitaSyncEstado::ERROR,
                'anita_sync_error' => $ok ? null : mb_substr((string) $error, 0, 2000),
                'anita_sync_at' => now(),
            ]);
    }

    /**
     * @param  array<string, mixed>  $out
     * @param  array{aviso: ?string, anita_diferida: bool}  $replica
     * @return array<string, mixed>
     */
    private function aplicarReplicaEnResultado(array $out, array $replica): array
    {
        if ($replica['aviso'] !== null) {
            $out['aviso'] = $replica['aviso'];
        }
        if ($replica['anita_diferida']) {
            $out['anita_diferida'] = true;
        }

        return $out;
    }

    private function marcarReplicaAnitaDirecta(Pagoproveedor $pago, string $estado, ?string $error): void
    {
        $pago->forceFill([
            'anita_sync_estado' => $estado,
            'anita_sync_error' => $error === null ? null : mb_substr($error, 0, 2000),
            'anita_sync_at' => now(),
        ])->save();
    }

    private function marcarPendienteAnita(Pagoproveedor $pago): int
    {
        Pagoproveedor::query()->whereKey((int) $pago->id)->update([
            'anita_sync_marca' => DB::raw('COALESCE(anita_sync_marca, 0) + 1'),
            'anita_sync_estado' => PagoproveedorAnitaSyncEstado::PENDIENTE,
            'anita_sync_error' => null,
            'anita_sync_at' => now(),
        ]);
        $marca = (int) Pagoproveedor::query()->whereKey((int) $pago->id)->value('anita_sync_marca');
        $pago->forceFill([
            'anita_sync_marca' => $marca,
            'anita_sync_estado' => PagoproveedorAnitaSyncEstado::PENDIENTE,
            'anita_sync_error' => null,
        ])->syncOriginal();

        return $marca;
    }

    private function encolarAnita(int $pagoproveedorId, bool $reemplazar, int $marca): void
    {
        if ($pagoproveedorId <= 0 || ! PagoproveedorAnitaBridgeGate::colaHabilitada()) {
            return;
        }

        PagoproveedorAnitaSyncJob::dispatch($pagoproveedorId, $reemplazar, $marca);

        Log::info('pagoproveedor.anita.cola.encolada', [
            'pagoproveedor_id' => $pagoproveedorId,
            'reemplazar' => $reemplazar,
            'marca' => $marca,
        ]);
    }

    private function avisoFalloReplicaAnita(Pagoproveedor $pago, string $contexto, string $mensaje): string
    {
        $cierre = match ($contexto) {
            'confirmar' => 'No vuelva a confirmar; revise sincronización/auditoría.',
            'propuesta' => 'No reejecute la propuesta; revise sincronización/auditoría.',
            'programa' => 'No vuelva a generarla; revise sincronización/auditoría.',
            default => 'No vuelva a grabar la misma OP; revise sincronización/auditoría.',
        };
        $verbo = match ($contexto) {
            'actualizar' => 'actualizada',
            'confirmar' => 'confirmada',
            default => 'grabada',
        };

        return 'OP '.$verbo.' en ERP (#'.$pago->numerotransaccion
            .') pero falló la réplica Anita: '.$mensaje.'. '.$cierre;
    }

    /**
     * Replica pago/auxpag/tesmov en Anita (mismo camino que Ingreso/Egreso OPP).
     */
    public function sincronizarAnitaTesoreria(Pagoproveedor $pago, bool $reemplazar): void
    {
        if ((string) $pago->estado === 'PRE CARGA') {
            return;
        }

        try {
            $this->sincronizarAnitaTesoreriaCuerpo($pago, $reemplazar);
        } finally {
            $this->espejarOpaSobranteEnAnita($pago);
        }
    }

    private function sincronizarAnitaTesoreriaCuerpo(Pagoproveedor $pago, bool $reemplazar): void
    {

        $cajaId = (int) ($pago->caja_movimiento_id ?? 0);
        if ($cajaId <= 0) {
            Log::warning('pagoproveedor.anita.sin_movimiento_caja', [
                'pagoproveedor_id' => $pago->id,
                'numero' => $pago->numerotransaccion,
            ]);
            // Sin caja local (neto 0 / solo aplicación de anticipos): igual espeja pago + auxpag FAC,
            // CC (promov/aplmovp) y retenciones. No hay tesmov de banco.
            IngresoEgresoAnitaTesmovSupport::grabarCabeceraDesdePagoproveedor($pago, $reemplazar);
            $this->sincronizarCcYRetencionesAnita($pago, $reemplazar);

            return;
        }

        $movimiento = Caja_Movimiento::query()->find($cajaId);
        if ($movimiento === null) {
            PagoproveedorAnitaRetencionEscrituraSupport::sincronizarDesdePago($pago->fresh(), $reemplazar);

            return;
        }

        if ($reemplazar) {
            IngresoEgresoAnitaTesmovSupport::eliminarDesdeMovimiento($movimiento);
        }

        IngresoEgresoAnitaTesmovSupport::grabarDesdeMovimiento($movimiento->fresh());
        $this->sincronizarCcYRetencionesAnita($pago, $reemplazar);
        $this->endosarChequesTercerosAnita($pago->fresh());
    }

    /**
     * CC (aplmovp/promov) y retenciones son independientes: si falla una FAC, igual
     * se escriben cabecera OP (dentro del sync CC) y certificados de retención.
     */
    private function sincronizarCcYRetencionesAnita(Pagoproveedor $pago, bool $reemplazar): void
    {
        $errorCc = null;
        try {
            $this->cuentacorrienteAnitaSyncService->syncPorPagoproveedor((int) $pago->id);
        } catch (\Throwable $e) {
            $errorCc = $e;
            Log::error('pagoproveedor.anita.cc_sync.fallo', [
                'pagoproveedor_id' => $pago->id,
                'numero' => $pago->numerotransaccion,
                'mensaje' => $e->getMessage(),
            ]);
        }

        PagoproveedorAnitaRetencionEscrituraSupport::sincronizarDesdePago($pago->fresh(), $reemplazar);

        if ($errorCc !== null) {
            throw $errorCc;
        }
    }

    /**
     * Marca en Anita (ctermae) los CHT entregados con esta OP.
     */
    private function endosarChequesTercerosAnita(Pagoproveedor $pago): void
    {
        $cheques = Cheque::query()
            ->where('pagoproveedor_id', $pago->id)
            ->where('origen', 'R')
            ->whereNotNull('nro_interno_anita')
            ->get();
        if ($cheques->isEmpty()) {
            return;
        }

        $proveedor = $pago->proveedor_id
            ? Proveedor::query()->find($pago->proveedor_id)
            : null;
        $codigoProv = $proveedor ? (string) ($proveedor->codigo ?? '0') : '0';
        $nombreProv = $proveedor ? (string) ($proveedor->nombre ?? '') : '';

        ChequeTerceroEndosoAnitaSupport::marcarEndosoColeccion($cheques, [
            'fecha_acreed' => $pago->fecha ? (string) $pago->fecha : date('Y-m-d'),
            'nro_op' => (string) ($pago->numerotransaccion ?? ''),
            'proveedor_codigo' => $codigoProv,
            'cedio_a' => $codigoProv,
            'entregado_a' => $nombreProv,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function persistirAsiento(Pagoproveedor $pago, array $data): void
    {
        $tipoasiento = $this->tipoasientoRepository->findPorAbreviatura('TES');
        if (! $tipoasiento) {
            throw new Exception('No existe tipo de asiento TES.');
        }

        $payload = $data;
        $payload['tipoasiento_id'] = $tipoasiento->id;
        $payload['empresa_id'] = $pago->empresa_id;
        $payload['fecha'] = $pago->fecha?->format('Y-m-d');
        $payload['observacion'] = $pago->detalle;
        $payload['pagoproveedor_id'] = $pago->id;
        $origenesMoneda = AsientoMonedaDesdeOperacionSupport::origenesDesdeMedios($data);
        $monedaPago = (int) ($pago->moneda_id ?: 1);
        $cotizacionPago = (float) ($pago->cotizacion ?: 0);
        if ($monedaPago > 1 && $cotizacionPago > 1.0001) {
            $origenesMoneda[] = [
                'moneda_id' => $monedaPago,
                'monto' => abs((float) ($pago->monto ?? 0)),
                'cotizacion' => $cotizacionPago,
            ];
        }
        $payload['moneda_ids'] = $data['monedaasiento_ids'] ?? $data['moneda_ids'] ?? [];
        $payload['centrocosto_ids'] = $data['centrocostoasiento_ids'] ?? $data['centrocosto_ids'] ?? [];
        $payload['debes'] = $data['debeasientos'] ?? $data['debes'] ?? [];
        $payload['haberes'] = $data['haberasientos'] ?? $data['haberes'] ?? [];
        $payload['cotizaciones'] = $data['cotizacionasientos'] ?? $data['cotizaciones'] ?? [];
        $payload = AsientoMonedaDesdeOperacionSupport::aplicarEnPayload($payload, $origenesMoneda);
        $payload['observaciones'] = $data['observacionasientos'] ?? $data['observaciones'] ?? [];
        $payload['cheque_ids'] = $data['cheque_ids'] ?? [];
        // Clave comprobante Anita (igual que IE OPP / a-movim MultiEmpresa): sin letra.
        $payload = array_merge($payload, $this->referenciaComprobanteCtamov($pago));

        $asientoId = (int) ($pago->asiento_id ?? 0);
        if ($asientoId <= 0) {
            $porPago = $this->asientoRepository->leeAsientoPorClave($pago->id, 'pagoproveedor_id');
            $ultimo = $porPago->sortByDesc('id')->first();
            if ($ultimo) {
                $asientoId = (int) $ultimo->id;
            }
        }
        if ($asientoId > 0) {
            try {
                $existente = $this->asientoRepository->find($asientoId);
            } catch (\Throwable $e) {
                $existente = null;
            }
            if ($existente) {
                $payload['tipoasiento_id'] = $existente->tipoasiento_id ?: $payload['tipoasiento_id'];
                $payload['numeroasiento'] = $existente->numeroasiento;
                $this->asientoRepository->update($payload, $asientoId);
                $this->asientoMovimientoRepository->update($payload, $asientoId);
                if ((int) ($pago->asiento_id ?? 0) !== $asientoId) {
                    $this->pagoproveedorRepository->update(['asiento_id' => $asientoId], $pago->id);
                }
                \App\Support\Contable\AsientoMovimientoChequeVinculoSupport::vincularDesdeAsiento($asientoId);

                return;
            }
        }

        $asiento = $this->asientoRepository->create($payload);
        if ($asiento === 'Error' || ! $asiento) {
            throw new Exception('Error al grabar asiento de la OP.');
        }
        $this->asientoMovimientoRepository->create($payload, $asiento->id);
        $this->pagoproveedorRepository->update(['asiento_id' => $asiento->id], $pago->id);
        \App\Support\Contable\AsientoMovimientoChequeVinculoSupport::vincularDesdeAsiento((int) $asiento->id);
    }

    /**
     * tipo/letra/sucursal/nro para ctamov (tesmov/pago usan la misma clave).
     *
     * @return array{tipo: string, letra: string, sucursal: int, nro: int}
     */
    private function referenciaComprobanteCtamov(Pagoproveedor $pago): array
    {
        $tipo = strtoupper(substr(trim((string) ($pago->tipocomprobante ?: 'OPP')), 0, 3));
        if ($tipo === '') {
            $tipo = 'OPP';
        }

        if (PagoproveedorAnitaCrownClaveSupport::aplica()) {
            return [
                'tipo' => $tipo,
                'letra' => PagoproveedorAnitaCrownClaveSupport::letra(),
                'sucursal' => PagoproveedorAnitaCrownClaveSupport::sucursal(),
                'nro' => (int) $pago->numerotransaccion,
            ];
        }

        $letra = (string) config('caja.ingresoegreso_anita_tesmov_letra', ' ');
        if ($letra === '') {
            $letra = ' ';
        }

        $empresaAnita = PagoproveedorAnitaNumeracionSupport::codigoEmpresaAnita((int) $pago->empresa_id);
        if ($empresaAnita <= 0) {
            $empresaAnita = (int) $pago->empresa_id;
        }

        $sucursalCfg = config('caja.ingresoegreso_anita_tesmov_sucursal');
        $sucursal = $sucursalCfg === null || $sucursalCfg === ''
            ? $empresaAnita
            : (int) $sucursalCfg;

        return [
            'tipo' => $tipo,
            'letra' => $letra,
            'sucursal' => $sucursal,
            'nro' => (int) $pago->numerotransaccion,
        ];
    }

    private function registrarEstado(Pagoproveedor $pago, string $estado, string $observacion): void
    {
        Pagoproveedor_Estado::query()->create([
            'pagoproveedor_id' => $pago->id,
            'fecha' => now(),
            'estado' => $estado,
            'usuario_id' => Auth::id(),
            'observacion' => $observacion,
        ]);
    }

    /**
     * Baja de OP en PRE CARGA.
     *
     * No usa anularFisicamente: PRE CARGA no replica Anita. Pero sí tiene que
     * revertirAplicacionesExistentes: el destroy solo deja ON DELETE SET NULL y el
     * saldo de la factura queda “aplicado” sin OP.
     *
     * @return array{mensaje?:string,errores?:string}
     */
    public function eliminarPreCarga(int $id): array
    {
        try {
            $this->enTransaccionConReintento(fn () => DB::transaction(function () use ($id) {
                $pago = Pagoproveedor::query()->whereKey($id)->lockForUpdate()->first();
                if ($pago === null) {
                    throw new Exception('Orden de pago no encontrada.');
                }
                if ((string) $pago->estado !== 'PRE CARGA') {
                    throw new Exception('Solo se pueden eliminar OP en PRE CARGA. Use anular o revertir.');
                }

                PagoproveedorAplicacionCuentacorrienteSupport::revertirAplicacionesExistentes($pago);

                Pagoproveedor_Retencion::query()->where('pagoproveedor_id', $id)->get()
                    ->each(fn (Pagoproveedor_Retencion $r) => $r->delete());

                ChequeOperacionActivaSupport::devolverTercerosACartera((int) $id);
                Cheque::query()->where('pagoproveedor_id', $id)->get()
                    ->each(fn (Cheque $c) => $c->delete());

                $cajaIds = Caja_Movimiento::query()
                    ->where('pagoproveedor_id', $id)
                    ->pluck('id')
                    ->map(fn ($cid) => (int) $cid)
                    ->all();
                if ((int) ($pago->caja_movimiento_id ?? 0) > 0) {
                    $cajaIds[] = (int) $pago->caja_movimiento_id;
                }
                \App\Support\Caja\CajaMovimientoEloquentDeleteSupport::eliminarPorQuery(
                    Caja_Movimiento::query()->whereIn('id', array_unique(array_filter($cajaIds)))
                );

                // Si salió de una propuesta, liberar la línea para poder reejecutar.
                \App\Models\Compras\PropuestaPagoLinea::query()
                    ->where('pagoproveedor_id', $id)
                    ->update([
                        'pagoproveedor_id' => null,
                        'estado_linea' => 'PENDIENTE',
                    ]);

                $this->pagoproveedorRepository->delete($id);
            }));

            return ['mensaje' => 'ok'];
        } catch (\Throwable $e) {
            return ['errores' => $e->getMessage()];
        }
    }

    /**
     * PRE CARGA → CONFIRMADA; re-persiste retenciones y arma asiento si falta.
     *
     * @return array{mensaje?:string,errores?:string,aviso?:string}
     */
    public function confirmar(int $id): array
    {
        try {
            $this->enTransaccionConReintento(fn () => DB::transaction(function () use ($id) {
                $pago = Pagoproveedor::query()->whereKey($id)->lockForUpdate()->first();
                if ($pago === null) {
                    throw new Exception('Orden de pago no encontrada.');
                }
                if ((string) $pago->estado !== 'PRE CARGA') {
                    throw new Exception('Solo se puede confirmar una OP en PRE CARGA.');
                }

                PeriodoContableCierreSupport::assertOperacionPermitida(
                    (int) $pago->empresa_id,
                    $pago->fecha?->format('Y-m-d') ?? date('Y-m-d'),
                    PeriodoContableCierreSupport::ALCANCE_CAJA
                );

                $ccIdsConfirmacion = Proveedor_Cuentacorriente_Aplicacion::query()
                    ->where('pagoproveedor_id', (int) $pago->id)
                    ->pluck('proveedor_cuentacorriente_id')
                    ->map(static fn ($id) => (int) $id)
                    ->all();
                // assertNingunaBloqueada también levanta bloqueos automáticos por CAE vacío.
                app(ComprobanteProveedorBloqueoPagoService::class)->assertNingunaBloqueada($ccIdsConfirmacion);
                $this->assertWscdcAntesDePagar($ccIdsConfirmacion);

                $data = $this->armarDataDesdePagoPersistido($pago);
                PagoproveedorCuentaSinRetencionesSupport::assertMediosValidos($data);
                $tipoComprobante = PagoproveedorAnitaNumeracionSupport::normalizarTipoComprobante(
                    (string) ($pago->tipocomprobante ?: 'OPP'),
                    strtoupper((string) ($pago->tipocomprobante ?? '')) === 'OPA'
                );
                $this->assertNumeradoresAnitaAntesDeGrabar(
                    (int) $pago->empresa_id,
                    $data,
                    'CONFIRMADA',
                    $tipoComprobante
                );

                $this->pagoproveedorRepository->update(['estado' => 'CONFIRMADA'], $id);
                $pago = $this->pagoproveedorRepository->findOrFail($id);
                $this->registrarEstado($pago, 'CONFIRMADA', 'Confirmación de orden de pago');

                // No pasar el monto de la OP como neto IIBB: un anticipo sin factura
                // no tiene destino BA y eso inventaba retención CABA.
                $this->persistirRetenciones($pago, array_merge($data, [
                    'calcular_ganancias' => true,
                    'calcular_iva' => true,
                    'calcular_suss' => true,
                    'calcular_iibb' => true,
                ]));

                $pago = $pago->fresh();
                $asientoOperacion = $this->construirArraysAsientoDesdeOperacion($pago, $data);

                // En PRE CARGA no se arma la OPA del sobrante: se arma al confirmar,
                // con el sobrante que contabiliza el asiento.
                $aplicaciones = $this->aplicacionesFormularioDesdeData($data);
                if (strtoupper((string) $pago->tipocomprobante) === 'OPP' && $this->hayAplicacionConMonto($aplicaciones)) {
                    $this->assertSobranteNoEsRetencionSinDescontar($pago, (float) $asientoOperacion['sobrante_asiento']);
                    $this->sincronizarOpaDeSobrante(
                        $pago,
                        $this->alinearSobranteConAsiento(
                            $pago,
                            $this->resolverImporteAnticipo($pago, $data, $aplicaciones, true),
                            $asientoOperacion['sobrante_asiento']
                        )
                    );
                }

                if (! $pago->asiento_id) {
                    $data = array_merge($data, $asientoOperacion);
                    if (empty($data['cuentacontable_ids'])) {
                        throw new Exception(
                            'No se pudo armar el asiento contable al confirmar la OP #'
                            .$pago->numerotransaccion
                            .' (faltan medios de pago o aplicaciones). Edite la OP y complete caja/cheque.'
                        );
                    }
                    AsientoBalanceSupport::assertBalanceadoDesdePayload([
                        'debes' => $data['debeasientos'] ?? [],
                        'haberes' => $data['haberasientos'] ?? [],
                    ], 'asiento al confirmar OP #'.$pago->numerotransaccion);
                    $this->persistirAsiento($pago, $data);
                }
            }));

            $pago = $this->pagoproveedorRepository->findOrFail($id);
            $replica = $this->replicarAnitaTrasCommit($pago, true, 'confirmar');

            $out = ['mensaje' => 'ok'];
            $out = $this->aplicarReplicaEnResultado($out, $replica);

            return $out;
        } catch (\Throwable $e) {
            return ['errores' => $e->getMessage()];
        }
    }

    /**
     * Reconstruye el payload de medios/aplicaciones desde lo ya grabado (para confirmar).
     *
     * @return array<string, mixed>
     */
    private function armarDataDesdePagoPersistido(Pagoproveedor $pago): array
    {
        $pago->loadMissing([
            'pagoproveedor_comprobantes',
            'cheques',
            'caja_movimientos.caja_movimiento_cuentacajas',
        ]);

        $data = [
            'monto' => $pago->monto,
            'moneda_id' => $pago->moneda_id,
            'cotizacion' => $pago->cotizacion,
            'fecha' => $pago->fecha?->format('Y-m-d'),
            'proveedor_id' => $pago->proveedor_id,
            'empresa_id' => $pago->empresa_id,
            'idcuentacorrientes' => [],
            'montoaplicadocomprobantes' => [],
            'monedacomprobante_ids' => [],
            'cotizacioncomprobantes' => [],
            'cotizacion_aplicada_dia' => [],
            'diferencias_cambio' => [],
            'cuentacaja_ids' => [],
            'montos' => [],
            'moneda_ids' => [],
            'cotizaciones' => [],
            'observaciones' => [],
            'numerocheque_emitidos' => [],
            'montocheque_emitidos' => [],
            'chequera_emitido_ids' => [],
            'cuentacaja_emitido_ids' => [],
            'fechapago_emitidos' => [],
            'moneda_emitido_ids' => [],
            'cotizacioncheque_emitidos' => [],
        ];

        foreach ($pago->pagoproveedor_comprobantes as $pc) {
            $data['idcuentacorrientes'][] = (int) $pc->proveedor_cuentacorriente_id;
            $data['montoaplicadocomprobantes'][] = (float) $pc->montoaplicado;
            $data['monedacomprobante_ids'][] = (int) ($pc->moneda_id ?: $pago->moneda_id);
            $data['cotizacioncomprobantes'][] = (float) ($pc->cotizacion ?: $pago->cotizacion ?: 1);
            $data['cotizacion_aplicada_dia'][] = (float) ($pc->cotizacion_aplicada ?: $pc->cotizacion ?: 0);
            $data['diferencias_cambio'][] = (float) ($pc->diferencia_cambio ?? 0);
        }

        foreach ($pago->caja_movimientos as $mov) {
            foreach ($mov->caja_movimiento_cuentacajas ?? [] as $lin) {
                $cid = (int) ($lin->cuentacaja_id ?? 0);
                $monto = abs((float) ($lin->monto ?? 0));
                if ($cid <= 0 || $monto <= 0) {
                    continue;
                }
                $data['cuentacaja_ids'][] = $cid;
                $data['montos'][] = $monto;
                $data['moneda_ids'][] = (int) ($lin->moneda_id ?: $pago->moneda_id ?: 1);
                $data['cotizaciones'][] = (float) ($lin->cotizacion ?: $pago->cotizacion ?: 1);
                $data['observaciones'][] = (string) ($lin->observacion ?? '');
            }
        }

        foreach ($pago->cheques as $ch) {
            $monto = abs((float) ($ch->monto ?? 0));
            if ($monto <= 0) {
                continue;
            }
            $data['numerocheque_emitidos'][] = (string) ($ch->numerocheque ?? '');
            $data['montocheque_emitidos'][] = $monto;
            $data['chequera_emitido_ids'][] = (int) ($ch->chequera_id ?: 0);
            $data['cuentacaja_emitido_ids'][] = (int) ($ch->cuentacaja_id ?: 0);
            $data['fechapago_emitidos'][] = $ch->fechapago
                ? (string) $ch->fechapago
                : ($pago->fecha?->format('Y-m-d') ?? date('Y-m-d'));
            $data['moneda_emitido_ids'][] = (int) ($ch->moneda_id ?: $pago->moneda_id ?: 1);
            $data['cotizacioncheque_emitidos'][] = (float) ($ch->cotizacion ?: $pago->cotizacion ?: 1);
        }

        return $data;
    }

    /**
     * @return array{mensaje?:string,errores?:string}
     */
    public function marcarPagada(int $id): array
    {
        try {
            $this->enTransaccionConReintento(fn () => DB::transaction(function () use ($id) {
                $pago = $this->pagoproveedorConLock($id);
                PagoproveedorEdicionCandadoSupport::assertEditable($pago);
                if ((string) $pago->estado !== 'CONFIRMADA') {
                    throw new Exception('Solo se puede marcar PAGADA una OP CONFIRMADA.');
                }
                $this->pagoproveedorRepository->update(['estado' => 'PAGADA'], $id);
                $this->registrarEstado($pago, 'PAGADA', 'Marcada como pagada (bridge bancario manual / Interbanking pendiente)');
            }));

            return ['mensaje' => 'ok'];
        } catch (\Throwable $e) {
            return ['errores' => $e->getMessage()];
        }
    }

    /**
     * @return array{mensaje?:string,errores?:string}
     */
    public function marcarConciliada(int $id): array
    {
        try {
            $this->enTransaccionConReintento(fn () => DB::transaction(function () use ($id) {
                $pago = $this->pagoproveedorConLock($id);
                PagoproveedorEdicionCandadoSupport::assertEditable($pago);
                if (! in_array((string) $pago->estado, ['CONFIRMADA', 'PAGADA'], true)) {
                    throw new Exception('Solo se puede marcar CONCILIADA una OP CONFIRMADA o PAGADA.');
                }
                // Enganche futuro: ConciliacionBancaria ↔ caja_movimiento_id de la OP.
                $this->pagoproveedorRepository->update(['estado' => 'CONCILIADA'], $id);
                $this->registrarEstado($pago, 'CONCILIADA', 'Marcada como conciliada (manual; FK caja_movimiento pendiente de Interbanking)');
            }));

            return ['mensaje' => 'ok'];
        } catch (\Throwable $e) {
            return ['errores' => $e->getMessage()];
        }
    }

    /**
     * OP con la fila tomada. Las transiciones de estado leían y escribían sin lock: dos
     * pedidos simultáneos pasaban los dos controles y aplicaban ambos.
     */
    private function pagoproveedorConLock(int $id): Pagoproveedor
    {
        $pago = Pagoproveedor::query()->whereKey($id)->lockForUpdate()->first();
        if ($pago === null) {
            throw new Exception('No existe la OP #'.$id.'.');
        }

        return $pago;
    }

    /**
     * Vincula OP a transferencia Interbanking y marca PAGADA + CONCILIADA.
     *
     * @return array{mensaje?:string,errores?:string}
     */
    public function vincularTransferenciaInterbanking(int $pagoproveedorId, int $interbankingTransferenciaId): array
    {
        try {
            $this->enTransaccionConReintento(fn () => DB::transaction(function () use ($pagoproveedorId, $interbankingTransferenciaId) {
                $pago = $this->pagoproveedorConLock($pagoproveedorId);
                $estado = (string) $pago->estado;
                if (! in_array($estado, ['CONFIRMADA', 'PAGADA'], true)) {
                    throw new Exception('La OP debe estar CONFIRMADA o PAGADA para conciliar con Interbanking.');
                }

                // Control dentro de la TX; el índice único de la columna es la garantía final.
                $ya = Pagoproveedor::query()
                    ->where('interbanking_transferencia_id', $interbankingTransferenciaId)
                    ->where('id', '!=', $pagoproveedorId)
                    ->exists();
                if ($ya) {
                    throw new Exception('La transferencia IB #'.$interbankingTransferenciaId.' ya está vinculada a otra OP.');
                }

                if ($estado === 'CONFIRMADA') {
                    $this->registrarEstado($pago, 'PAGADA', 'Bridge IB: transferencia #'.$interbankingTransferenciaId);
                }

                $this->pagoproveedorRepository->update([
                    'interbanking_transferencia_id' => $interbankingTransferenciaId,
                    'estado' => 'CONCILIADA',
                ], $pagoproveedorId);

                $this->registrarEstado(
                    $pago,
                    'CONCILIADA',
                    'Bridge IB: conciliada con transferencia #'.$interbankingTransferenciaId
                );
            }));

            return ['mensaje' => 'ok'];
        } catch (\Throwable $e) {
            return ['errores' => $e->getMessage()];
        }
    }

    /**
     * Vincula OP a movimiento de extracto Interbanking (clearing statement).
     *
     * @return array{mensaje?:string,errores?:string}
     */
    public function vincularMovimientoInterbanking(int $pagoproveedorId, int $interbankingMovimientoId): array
    {
        try {
            if (! Schema::hasColumn('pagoproveedor', 'interbanking_movimiento_id')) {
                throw new Exception('Columna interbanking_movimiento_id no disponible.');
            }

            $this->enTransaccionConReintento(fn () => DB::transaction(function () use ($pagoproveedorId, $interbankingMovimientoId) {
                $pago = $this->pagoproveedorConLock($pagoproveedorId);
                $estado = (string) $pago->estado;
                if (! in_array($estado, ['CONFIRMADA', 'PAGADA'], true)) {
                    throw new Exception('La OP debe estar CONFIRMADA o PAGADA para conciliar con extracto.');
                }

                // Control dentro de la TX; el índice único de la columna es la garantía final.
                $ya = Pagoproveedor::query()
                    ->where('interbanking_movimiento_id', $interbankingMovimientoId)
                    ->where('id', '!=', $pagoproveedorId)
                    ->exists();
                if ($ya) {
                    throw new Exception('El movimiento IB #'.$interbankingMovimientoId.' ya está vinculado a otra OP.');
                }

                if ($estado === 'CONFIRMADA') {
                    $this->registrarEstado($pago, 'PAGADA', 'Clearing IB: movimiento #'.$interbankingMovimientoId);
                }

                $this->pagoproveedorRepository->update([
                    'interbanking_movimiento_id' => $interbankingMovimientoId,
                    'estado' => 'CONCILIADA',
                ], $pagoproveedorId);

                $this->registrarEstado(
                    $pago,
                    'CONCILIADA',
                    'Clearing IB: conciliada con movimiento extracto #'.$interbankingMovimientoId
                );
            }));

            return ['mensaje' => 'ok'];
        } catch (\Throwable $e) {
            return ['errores' => $e->getMessage()];
        }
    }

    /**
     * Alta de OP desde propuesta de pagos (por proveedor + forma de pago + aplicaciones).
     *
     * Graba con la misma integridad que una OP común: aplicaciones, retenciones, medio de
     * pago y asiento contable balanceado, todo dentro de la misma transacción. Si el asiento
     * no cierra, se cae toda la OP en lugar de quedar una OP confirmada sin contabilizar.
     *
     * @param  list<array{proveedor_cuentacorriente_id:int,montoaplicado:float,moneda_id?:int,cotizacion?:float}>  $aplicaciones
     * @param  bool  $sincronizarAnita  false si el caller tiene TX externa (p.ej. ejecutar propuesta)
     * @return array{mensaje?:string,errores?:string,pagoproveedor_id?:int,aviso?:string}
     */
    public function crearDesdePropuesta(
        int $empresaId,
        int $proveedorId,
        float $monto,
        int $monedaId,
        string $fecha,
        int $propuestaPagoId,
        array $aplicaciones,
        ?string $detalle = null,
        ?bool $confirmada = null,
        ?int $cajaId = null,
        ?int $cuentacajaId = null,
        bool $calcularRetenciones = true,
        ?string $observacionCuentacaja = null,
        ?int $chequeraId = null,
        ?string $nombreProveedorCheque = null,
        ?float $cotizacion = null,
        bool $sincronizarAnita = true,
    ): array {
        $estado = ($confirmada ?? (bool) config('propuesta_pago.ejecutar_confirmada', true))
            ? 'CONFIRMADA'
            : 'PRE CARGA';

        // Sin instrumento (cuenta ni chequera): preferir PRE CARGA
        if ($estado === 'CONFIRMADA' && (! $cuentacajaId || $cuentacajaId <= 0) && (! $chequeraId || $chequeraId <= 0)) {
            $estado = 'PRE CARGA';
        }

        PeriodoContableCierreSupport::assertOperacionPermitida(
            $empresaId,
            $fecha,
            PeriodoContableCierreSupport::ALCANCE_CAJA
        );

        $esOpa = ! $this->hayAplicacionConMonto($aplicaciones) && abs((float) $monto) > 0;
        $tipoComprobante = PagoproveedorAnitaNumeracionSupport::normalizarTipoComprobante(
            'OPP',
            $esOpa
        );
        try {
            PagoproveedorCuentaSinRetencionesSupport::assertMedios(
                [$cuentacajaId],
                $chequeraId !== null && $chequeraId > 0
            );
        } catch (\InvalidArgumentException $e) {
            return ['errores' => $e->getMessage()];
        }

        $dataPreflight = [
            'proveedor_id' => $proveedorId,
            'fecha' => $fecha,
            'moneda_id' => $monedaId,
            'cotizacion' => $cotizacion ?? 1,
            'monto' => $monto,
            'cuentacaja_ids' => [$cuentacajaId],
            'idcuentacorrientes' => [],
            'montoaplicadocomprobantes' => [],
            'monedacomprobante_ids' => [],
            'cotizacioncomprobantes' => [],
            'cotizacion_aplicada_dia' => [],
        ];
        foreach ($aplicaciones as $apl) {
            $dataPreflight['idcuentacorrientes'][] = (int) ($apl['proveedor_cuentacorriente_id'] ?? 0);
            $dataPreflight['montoaplicadocomprobantes'][] = (float) ($apl['montoaplicado'] ?? 0);
            $dataPreflight['monedacomprobante_ids'][] = (int) ($apl['moneda_id'] ?? 0) ?: $monedaId;
            $cotApl = (float) ($apl['cotizacion'] ?? 0) ?: 1;
            $dataPreflight['cotizacioncomprobantes'][] = $cotApl;
            $dataPreflight['cotizacion_aplicada_dia'][] = (float) ($apl['cotizacion_aplicada'] ?? 0) ?: $cotApl;
        }
        $noPagable = $this->motivoNoPagable($dataPreflight['idcuentacorrientes']);
        if ($noPagable !== null) {
            return ['errores' => $noPagable];
        }
        // Antes de abrir TX / quemar correlativos: Anita no revierte al rollback MySQL.
        $this->assertNumeradoresAnitaAntesDeGrabar(
            $empresaId,
            $dataPreflight,
            $estado,
            $tipoComprobante
        );

        try {
            $reservaNumero = $this->nuevaReservaNumeroOp($empresaId, $tipoComprobante);
            $this->reservarNumeroOpUnaVez($reservaNumero);
            $pago = $this->enTransaccionConReintento(fn () => DB::transaction(function () use (
                $empresaId,
                $proveedorId,
                $monto,
                $monedaId,
                $fecha,
                $propuestaPagoId,
                $aplicaciones,
                $detalle,
                $estado,
                $cajaId,
                $cuentacajaId,
                $calcularRetenciones,
                $observacionCuentacaja,
                $chequeraId,
                $nombreProveedorCheque,
                $cotizacion,
                $tipoComprobante,
                $reservaNumero
            ) {
                $numero = (int) $reservaNumero->numero;
                $sucursal = PagoproveedorAnitaNumeracionSupport::sucursalParaOp($empresaId);

                // Misma TC que una OP común: fijar 1 dejaba las OP en ME al cambio 1.
                $cotizacionPago = PagoproveedorAsientoArmadoSupport::cotizacionUnicaDelPago(
                    $monedaId,
                    NumeroDecimalLocalSupport::aFloat($cotizacion ?? 1, 1.0),
                    $fecha
                );

                $chequera = null;
                if ($chequeraId && $chequeraId > 0) {
                    $chequera = \App\Models\Caja\Chequera::query()->with('cuentacajas')->find($chequeraId);
                    if ($chequera && (! $cuentacajaId || $cuentacajaId <= 0)) {
                        $cuentacajaId = (int) ($chequera->cuentacaja_id ?: 0) ?: null;
                    }
                }

                $pago = $this->pagoproveedorRepository->create([
                    'empresa_id' => $empresaId,
                    'tipotransaccion_caja_id' => $this->tipotransaccionCajaIdParaComprobante($tipoComprobante, null),
                    'tipocomprobante' => $tipoComprobante,
                    'letra' => PagoproveedorAnitaCrownClaveSupport::letraDocumento(),
                    'sucursal' => $sucursal,
                    'numerotransaccion' => (string) $numero,
                    'fecha' => $fecha,
                    'caja_id' => ($cajaId && $cajaId > 0) ? $cajaId : null,
                    'proveedor_id' => $proveedorId,
                    'detalle' => $detalle ?: ('OP desde propuesta #'.$propuestaPagoId.' Nro. '.$numero),
                    'estado' => $estado,
                    'monto' => $monto,
                    'cotizacion' => $cotizacionPago,
                    'moneda_id' => $monedaId,
                    'modo_cotizacion' => (string) config('pagoproveedor.modo_cotizacion_default', 'factura'),
                    'usuario_id' => Auth::id(),
                    'propuesta_pago_id' => $propuestaPagoId,
                ]);

                $this->registrarEstado($pago, $estado, 'Alta desde propuesta de pagos #'.$propuestaPagoId);
                PagoproveedorAplicacionCuentacorrienteSupport::reemplazarAplicaciones($pago, $aplicaciones);
                if (! $this->hayAplicacionConMonto($aplicaciones) && abs((float) $monto) > 0) {
                    PagoproveedorAplicacionCuentacorrienteSupport::crearAnticipo(
                        $pago,
                        abs((float) $monto),
                        (int) $monedaId,
                        $cotizacionPago,
                    );
                    $this->marcarComoOpa($pago);
                }

                // Aplicaciones en el formato del formulario: lo consumen retenciones y asiento.
                $data = [
                    'empresa_id' => $empresaId,
                    'caja_id' => $cajaId,
                    'fecha' => $fecha,
                    'monto' => $monto,
                    'moneda_id' => $monedaId,
                    'cotizacion' => $cotizacionPago,
                    'idcuentacorrientes' => [],
                    'montoaplicadocomprobantes' => [],
                    'monedacomprobante_ids' => [],
                    'cotizacioncomprobantes' => [],
                    'cotizacion_aplicada_dia' => [],
                    'diferencias_cambio' => [],
                ];
                foreach ($aplicaciones as $apl) {
                    $cotApl = (float) ($apl['cotizacion'] ?? 0) ?: $cotizacionPago;
                    $data['idcuentacorrientes'][] = (int) ($apl['proveedor_cuentacorriente_id'] ?? 0);
                    $data['montoaplicadocomprobantes'][] = (float) ($apl['montoaplicado'] ?? 0);
                    $data['monedacomprobante_ids'][] = (int) ($apl['moneda_id'] ?? 0) ?: $monedaId;
                    $data['cotizacioncomprobantes'][] = $cotApl;
                    $data['cotizacion_aplicada_dia'][] = (float) ($apl['cotizacion_aplicada'] ?? 0) ?: $cotApl;
                    $data['diferencias_cambio'][] = 0;
                }

                if ($calcularRetenciones && (bool) config('propuesta_pago.calcular_retenciones_al_ejecutar', true)) {
                    $this->persistirRetenciones($pago, array_merge($data, [
                        'cuentacaja_ids' => [$cuentacajaId],
                        'importe_neto_retencion' => $monto,
                        'importe_iva_retencion' => 0,
                        'calcular_ganancias' => true,
                        'calcular_iva' => true,
                        'calcular_suss' => true,
                        'calcular_iibb' => true,
                    ]));
                }

                // Neto real al proveedor. La columna de retenciones es `importe`: pedir `monto`
                // devolvía null y se giraba el bruto (la retención se le pagaba al proveedor).
                $pago = $pago->fresh();
                $neto = $pago->netoAPagar(4);

                // Un solo medio por OP: con cheque no va línea de cuentacaja, si no el asiento
                // acredita dos veces el mismo egreso y no cierra.
                $pagaConCheque = $chequera !== null && $neto > 0;

                if ($pagaConCheque) {
                    $data = array_merge($data, [
                        'numerocheque_emitidos' => [ChequeConsultaChequeraSupport::siguienteNumero(
                            (int) $chequera->id,
                            $chequera,
                            true
                        )],
                        'montocheque_emitidos' => [$neto],
                        'chequera_emitido_ids' => [(int) $chequera->id],
                        'cuentacaja_emitido_ids' => [$cuentacajaId],
                        'fechapago_emitidos' => [$fecha],
                        'moneda_emitido_ids' => [$monedaId],
                        'cotizacioncheque_emitidos' => [
                            PagoproveedorAsientoArmadoSupport::cotizacionParaLinea($monedaId, $cotizacionPago),
                        ],
                        'caracter_emitidos' => [ChequePropioInstrumentoSupport::caracterDefault()],
                        'para_dep_emitidos' => [ChequePropioInstrumentoSupport::paraDepDefault()],
                        'negociable_emitidos' => [ChequePropioInstrumentoSupport::negociableDesdeChequera(
                            (string) ($chequera->tipochequera
                                ?: ChequePropioInstrumentoSupport::negociableDefault())
                        )],
                        'anombrede_emitidos' => [$nombreProveedorCheque ?: ('Proveedor #'.$proveedorId)],
                        'proveedor_emitido_ids' => [$proveedorId],
                        'pagoproveedor_id' => $pago->id,
                    ]);
                } elseif ($cuentacajaId && $cuentacajaId > 0 && $neto > 0) {
                    $data = array_merge($data, [
                        'cuentacaja_ids' => [$cuentacajaId],
                        'montos' => [$neto],
                        'moneda_ids' => [$monedaId],
                        'cotizaciones' => [
                            PagoproveedorAsientoArmadoSupport::cotizacionParaLinea($monedaId, $cotizacionPago),
                        ],
                        'observaciones' => [$observacionCuentacaja ?: ('Egreso OP propuesta #'.$propuestaPagoId)],
                    ]);
                }

                $cajaMovId = $this->persistirCajaMovimiento($pago, $data, true);

                if ($pagaConCheque && $cajaMovId > 0) {
                    $this->chequeRepository->guardarChequeIngresoEgreso($data, 'create', $cajaMovId);
                    Cheque::query()
                        ->where('caja_movimiento_id', $cajaMovId)
                        ->whereNull('pagoproveedor_id')
                        ->update(['pagoproveedor_id' => $pago->id]);
                }

                // Asiento por la misma vía que una OP común (se rearma desde deuda/medios/retenciones).
                if ((string) $pago->estado !== 'PRE CARGA') {
                    $pago = $pago->fresh();
                    $data = array_merge($data, $this->construirArraysAsientoDesdeOperacion($pago, $data));
                    if (empty($data['cuentacontable_ids'])) {
                        throw new Exception(
                            'No se pudo armar el asiento contable de la OP de la propuesta #'
                            .$propuestaPagoId.' (sin líneas).'
                        );
                    }
                    AsientoBalanceSupport::assertBalanceadoDesdePayload([
                        'debes' => $data['debeasientos'] ?? [],
                        'haberes' => $data['haberasientos'] ?? [],
                    ], 'asiento de la OP de la propuesta #'.$propuestaPagoId);
                    $this->persistirAsiento($pago, $data);
                }

                return $pago->fresh();
            }));

            $this->programarDevolucionNumeroSiRollbackExterno($reservaNumero);
            $reservaNumero->confirmado = true;
            $this->alinearNumeradorAnitaSiNumeroErp($reservaNumero);

            $out = [
                'mensaje' => 'ok',
                'pagoproveedor_id' => (int) $pago->id,
            ];

            // Si se llama desde PropuestaPagoService::ejecutar (TX externa), Anita va
            // DESPUÉS del commit de esa TX. Acá solo sincroniza cuando no hay TX padre.
            if (! $sincronizarAnita) {
                return $out;
            }

            $replica = $this->replicarAnitaTrasCommit($pago->fresh(), false, 'propuesta');
            $out = $this->aplicarReplicaEnResultado($out, $replica);

            return $out;
        } catch (\Throwable $e) {
            if (isset($reservaNumero) && empty($reservaNumero->confirmado)) {
                $this->devolverNumeroOpSiNoUsado($reservaNumero);
            }

            return ['errores' => $e->getMessage()];
        }
    }

    /**
     * OP completa desde una celda del programa de pagos.
     *
     * Aplica facturas en orden, calcula retenciones, entrega los cheques de
     * terceros ya elegidos y transfiere la diferencia (neto menos cheques).
     * Si los cheques superan el neto, no hay transferencia: el sobrante queda
     * como anticipo. Anita se replica después del commit.
     *
     * @param  list<array{proveedor_cuentacorriente_id:int,montoaplicado:float,moneda_id?:int,cotizacion?:float,cotizacion_aplicada?:float}>  $aplicaciones
     * @param  list<int>  $chequeIds
     * @return array{mensaje?:string,errores?:string,pagoproveedor_id?:int,numerotransaccion?:string,aviso?:string,transferencia?:float,anticipo?:float}
     */
    public function crearDesdeProgramaPago(
        int $empresaId,
        int $proveedorId,
        string $fecha,
        float $programado,
        array $aplicaciones,
        array $chequeIds,
        ?int $cuentacajaId,
        string $detalle,
        bool $sincronizarAnita = true,
    ): array {
        $programado = round($programado, 2);
        $chequeIds = array_values(array_unique(array_filter(array_map('intval', $chequeIds))));
        $cuentacajaId = ($cuentacajaId && $cuentacajaId > 0) ? $cuentacajaId : null;

        PeriodoContableCierreSupport::assertOperacionPermitida(
            $empresaId,
            $fecha,
            PeriodoContableCierreSupport::ALCANCE_CAJA
        );

        try {
            PagoproveedorCuentaSinRetencionesSupport::assertMedios([$cuentacajaId], $chequeIds !== []);
        } catch (\InvalidArgumentException $e) {
            return ['errores' => $e->getMessage()];
        }

        $monedaId = max(1, (int) config('cotizacion.ID_MONEDA_DEFAULT', 1));
        $tipoComprobante = 'OPP';
        $dataPreflight = [
            'proveedor_id' => $proveedorId,
            'fecha' => $fecha,
            'moneda_id' => $monedaId,
            'cotizacion' => 1,
            'monto' => $programado,
            'cuentacaja_ids' => [$cuentacajaId],
            'idcuentacorrientes' => [],
            'montoaplicadocomprobantes' => [],
            'monedacomprobante_ids' => [],
            'cotizacioncomprobantes' => [],
            'cotizacion_aplicada_dia' => [],
            'calcular_ganancias' => true,
            'calcular_iva' => true,
            'calcular_suss' => true,
            'calcular_iibb' => true,
        ];
        foreach ($aplicaciones as $apl) {
            $dataPreflight['idcuentacorrientes'][] = (int) ($apl['proveedor_cuentacorriente_id'] ?? 0);
            $dataPreflight['montoaplicadocomprobantes'][] = (float) ($apl['montoaplicado'] ?? 0);
            $dataPreflight['monedacomprobante_ids'][] = (int) ($apl['moneda_id'] ?? 0) ?: $monedaId;
            $cotApl = (float) ($apl['cotizacion'] ?? 0) ?: 1;
            $dataPreflight['cotizacioncomprobantes'][] = $cotApl;
            $dataPreflight['cotizacion_aplicada_dia'][] = (float) ($apl['cotizacion_aplicada'] ?? 0) ?: $cotApl;
        }
        $noPagable = $this->motivoNoPagable($dataPreflight['idcuentacorrientes']);
        if ($noPagable !== null) {
            return ['errores' => $noPagable];
        }
        $this->assertNumeradoresAnitaAntesDeGrabar($empresaId, $dataPreflight, 'CONFIRMADA', $tipoComprobante);

        try {
            $reservaNumero = $this->nuevaReservaNumeroOp($empresaId, $tipoComprobante);
            $this->reservarNumeroOpUnaVez($reservaNumero);
            $pago = $this->enTransaccionConReintento(fn () => DB::transaction(function () use (
                $empresaId,
                $proveedorId,
                $fecha,
                $programado,
                $aplicaciones,
                $chequeIds,
                $cuentacajaId,
                $detalle,
                $monedaId,
                $tipoComprobante,
                $dataPreflight,
                $reservaNumero
            ) {
                $cheques = $this->chequesProgramaBloqueados($chequeIds, $empresaId);
                $sumaCheques = round($cheques->sum(fn (Cheque $ch) => (float) $ch->monto), 2);

                $numero = (int) $reservaNumero->numero;
                $sucursal = PagoproveedorAnitaNumeracionSupport::sucursalParaOp($empresaId);
                $cotizacionPago = PagoproveedorAsientoArmadoSupport::cotizacionUnicaDelPago($monedaId, 1.0, $fecha);

                $pago = $this->pagoproveedorRepository->create([
                    'empresa_id' => $empresaId,
                    'tipotransaccion_caja_id' => $this->tipotransaccionCajaIdParaComprobante($tipoComprobante, null),
                    'tipocomprobante' => $tipoComprobante,
                    'letra' => PagoproveedorAnitaCrownClaveSupport::letraDocumento(),
                    'sucursal' => $sucursal,
                    'numerotransaccion' => (string) $numero,
                    'fecha' => $fecha,
                    'proveedor_id' => $proveedorId,
                    'detalle' => $detalle !== '' ? $detalle : ('OP programa de pagos Nro. '.$numero),
                    'estado' => 'CONFIRMADA',
                    'monto' => $programado > 0 ? $programado : $sumaCheques,
                    'cotizacion' => $cotizacionPago,
                    'moneda_id' => $monedaId,
                    'modo_cotizacion' => (string) config('pagoproveedor.modo_cotizacion_default', 'factura'),
                    'usuario_id' => Auth::id(),
                ]);

                $this->registrarEstado($pago, 'CONFIRMADA', 'Alta desde programa de pagos');
                PagoproveedorAplicacionCuentacorrienteSupport::reemplazarAplicaciones($pago, $aplicaciones);

                $hayAplicaciones = $this->hayAplicacionConMonto($aplicaciones);
                if ($hayAplicaciones) {
                    $this->persistirRetenciones($pago, array_merge($dataPreflight, [
                        'importe_neto_retencion' => $programado,
                        'importe_iva_retencion' => 0,
                    ]));
                }

                $pago = $pago->fresh(['pagoproveedor_retenciones']);
                $retenciones = round($pago->totalRetenciones(), 2);
                $aplicado = 0.0;
                foreach ($aplicaciones as $apl) {
                    $aplicado += abs((float) ($apl['montoaplicado'] ?? 0));
                }
                $aplicado = round($aplicado, 2);

                $transferencia = 0.0;
                $anticipo = 0.0;
                if ($hayAplicaciones) {
                    $neto = round(max(0, $aplicado - $retenciones), 2);
                    if ($sumaCheques <= $neto + 0.009) {
                        $transferencia = round($neto - $sumaCheques, 2);
                        $montoFinal = $aplicado;
                    } else {
                        $montoFinal = round($sumaCheques + $retenciones, 2);
                        $anticipo = round(max(0, $montoFinal - $aplicado), 2);
                    }
                } else {
                    $desembolso = $sumaCheques > 0.009 ? $sumaCheques : $programado;
                    $transferencia = $sumaCheques > 0.009 ? 0.0 : $desembolso;
                    $montoFinal = $desembolso;
                    $anticipo = $desembolso;
                }

                if ($transferencia > 0.009 && ! $cuentacajaId) {
                    throw new Exception(
                        'Falta la cuenta de caja para transferir '
                        .number_format($transferencia, 2, ',', '.')
                        .' (diferencia después de cheques y retenciones).'
                    );
                }
                if ($transferencia < 0.009 && $sumaCheques < 0.01) {
                    throw new Exception('No hay cheques ni transferencia para esta orden de pago.');
                }

                $this->pagoproveedorRepository->update(['monto' => $montoFinal], $pago->id);
                $pago->monto = $montoFinal;

                if ($hayAplicaciones && $anticipo > 0.01) {
                    $this->sincronizarOpaDeSobrante($pago, $anticipo);
                } elseif (! $hayAplicaciones && $anticipo > 0.01) {
                    PagoproveedorAplicacionCuentacorrienteSupport::crearAnticipo(
                        $pago,
                        $anticipo,
                        $monedaId,
                        $cotizacionPago,
                    );
                    $this->marcarComoOpa($pago);
                }

                $data = [
                    'empresa_id' => $empresaId,
                    'fecha' => $fecha,
                    'proveedor_id' => $proveedorId,
                    'moneda_id' => $monedaId,
                    'cotizacion' => $cotizacionPago,
                    'monto' => $montoFinal,
                    'idcuentacorrientes' => $dataPreflight['idcuentacorrientes'],
                    'montoaplicadocomprobantes' => $dataPreflight['montoaplicadocomprobantes'],
                    'monedacomprobante_ids' => $dataPreflight['monedacomprobante_ids'],
                    'cotizacioncomprobantes' => $dataPreflight['cotizacioncomprobantes'],
                    'cotizacion_aplicada_dia' => $dataPreflight['cotizacion_aplicada_dia'],
                    'diferencias_cambio' => array_fill(0, count($aplicaciones), 0),
                ];
                if ($transferencia > 0.009 && $cuentacajaId) {
                    $data['cuentacaja_ids'] = [$cuentacajaId];
                    $data['montos'] = [$transferencia];
                    $data['moneda_ids'] = [$monedaId];
                    $data['cotizaciones'] = [
                        PagoproveedorAsientoArmadoSupport::cotizacionParaLinea($monedaId, $cotizacionPago),
                    ];
                    $data['observaciones'] = [$detalle !== '' ? $detalle : 'Transferencia programa de pagos'];
                }
                foreach ($cheques as $ch) {
                    $data['cheque_recibido_ids'][] = (int) $ch->id;
                    $data['nro_interno_anita_recibidos'][] = $ch->nro_interno_anita;
                    $data['fechapago_recibidos'][] = (string) $ch->fechapago;
                    $data['banco_recibido_ids'][] = (int) $ch->banco_id;
                    $data['numerocheque_recibidos'][] = (string) $ch->numerocheque;
                    $data['sucursalpago_recibidos'][] = (string) ($ch->sucursalpago ?? '');
                    $data['cuentalibradora_recibidos'][] = (string) ($ch->cuentalibradora ?? '');
                    $data['monedacheque_recibido_ids'][] = (int) ($ch->moneda_id ?: $monedaId);
                    $data['montocheque_recibidos'][] = (float) $ch->monto;
                    $cotCh = (float) ($ch->cotizacion ?? 0);
                    $data['cotizacioncheque_recibidos'][] = $cotCh > 0 ? $cotCh : 1;
                }

                $cajaMovId = $this->persistirCajaMovimiento($pago, $data, true);
                if ($cheques->isNotEmpty()) {
                    if ($cajaMovId <= 0) {
                        throw new Exception('No se pudo grabar el movimiento de caja para entregar los cheques.');
                    }
                    $this->chequeRepository->guardarChequeIngresoEgreso($data, 'create', $cajaMovId);
                    Cheque::query()
                        ->where('caja_movimiento_id', $cajaMovId)
                        ->whereNull('pagoproveedor_id')
                        ->update(['pagoproveedor_id' => $pago->id]);
                }

                $pago = $pago->fresh();
                $data = array_merge($data, $this->construirArraysAsientoDesdeOperacion($pago, $data));
                if (empty($data['cuentacontable_ids'])) {
                    throw new Exception('No se pudo armar el asiento contable de la OP del programa de pagos.');
                }
                AsientoBalanceSupport::assertBalanceadoDesdePayload([
                    'debes' => $data['debeasientos'] ?? [],
                    'haberes' => $data['haberasientos'] ?? [],
                ], 'asiento de la OP del programa de pagos');
                $this->persistirAsiento($pago, $data);

                return [
                    'pago' => $pago->fresh(),
                    'transferencia' => $transferencia,
                    'anticipo' => $anticipo,
                ];
            }));

            $this->programarDevolucionNumeroSiRollbackExterno($reservaNumero);
            $reservaNumero->confirmado = true;
            $this->alinearNumeradorAnitaSiNumeroErp($reservaNumero);

            $out = [
                'mensaje' => 'ok',
                'pagoproveedor_id' => (int) $pago['pago']->id,
                'numerotransaccion' => (string) $pago['pago']->numerotransaccion,
                'transferencia' => round((float) $pago['transferencia'], 2),
                'anticipo' => round((float) $pago['anticipo'], 2),
            ];

            if (! $sincronizarAnita) {
                return $out;
            }

            $replica = $this->replicarAnitaTrasCommit($pago['pago']->fresh(), false, 'programa');
            $out = $this->aplicarReplicaEnResultado($out, $replica);

            return $out;
        } catch (\Throwable $e) {
            if (isset($reservaNumero) && empty($reservaNumero->confirmado)) {
                $this->devolverNumeroOpSiNoUsado($reservaNumero);
            }

            return ['errores' => $e->getMessage()];
        }
    }

    /**
     * @param  list<int>  $chequeIds
     * @return \Illuminate\Support\Collection<int, Cheque>
     */
    private function chequesProgramaBloqueados(array $chequeIds, int $empresaId)
    {
        if ($chequeIds === []) {
            return collect();
        }

        $cheques = Cheque::query()
            ->whereIn('id', $chequeIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $ordenados = collect();
        foreach ($chequeIds as $id) {
            $ch = $cheques->get($id);
            if ($ch === null) {
                throw new Exception('El cheque #'.$id.' ya no está en cartera.');
            }
            if ((string) $ch->origen !== 'R') {
                throw new Exception('El cheque '.$ch->numerocheque.' no es de terceros.');
            }
            if ((int) ($ch->pagoproveedor_id ?? 0) > 0) {
                throw new Exception('El cheque '.$ch->numerocheque.' (interno '.$ch->nro_interno_anita.') ya está en otra orden de pago.');
            }
            if ($empresaId > 0 && (int) $ch->empresa_id !== $empresaId) {
                throw new Exception('El cheque '.$ch->numerocheque.' es de otra empresa.');
            }
            if ((int) ($ch->banco_id ?? 0) <= 0) {
                throw new Exception('El cheque '.$ch->numerocheque.' no tiene banco. No se puede entregar.');
            }
            $ordenados->push($ch);
        }

        return $ordenados;
    }

    /**
     * El 1020 de MariaDB aborta la TX del asiento/saldo. Se reintenta el bloque entero.
     *
     * @template T
     * @param  callable(): T  $accion
     * @return T
     */
    private function enTransaccionConReintento(callable $accion): mixed
    {
        return TransaccionServidorSupport::ejecutarConReintento($accion, [
            'contexto' => 'pagoproveedor.tx',
            'max_intentos' => 3,
            'espera_inicial_ms' => 80,
        ]);
    }
}
