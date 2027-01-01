<?php

namespace App\Services\Compras;

use App\Models\Compras\Comprobante_Proveedor;
use App\Models\Compras\Concepto_Ivacompra;
use App\Models\Contable\Asiento_Movimiento;
use App\Models\Contable\Tipoasiento;
use App\Repositories\Contable\Asiento_MovimientoRepositoryInterface;
use App\Repositories\Contable\AsientoRepositoryInterface;
use App\Repositories\Contable\CentrocostoRepositoryInterface;
use App\Repositories\Contable\CuentacontableRepositoryInterface;
use App\Repositories\Contable\TipoasientoRepositoryInterface;
use App\Services\Stock\RecepcionProveedorAsientoService;
use App\Support\Compras\ComprobanteProveedorAnitaBridgeGate;
use App\Support\Compras\ComprobanteProveedorAsientoCuadreSupport;
use App\Support\Compras\ComprobanteProveedorToleranciaImporteSupport;
use App\Support\Compras\ComprobanteProveedorAsientoDescripcionSupport;
use App\Support\Compras\ComprobanteProveedorCentrocostoSupport;
use App\Support\Contable\AsientoBalanceSupport;
use App\Support\Contable\CuentaCentrocostoAsignadosSupport;
use App\Support\Contable\CuentaCentrocostoHabilitadoSupport;
use App\Support\Compras\ComprobanteProveedorConceptoIvaTipos;
use App\Support\Compras\ComprobanteProveedorCotizacionSupport;
use App\Support\Compras\ComprobanteProveedorCuentaDebeNetoSupport;
use App\Support\Compras\ComprobanteProveedorAsientoPreviewSupport;
use App\Support\Compras\ComprobanteProveedorCupoNcLegajoSupport;
use App\Support\Compras\ComprobanteProveedorDiferenciaCambioSupport;
use App\Support\Compras\ComprobanteProveedorDebeGastoSupport;
use App\Support\Compras\ComprobanteProveedorNetoCuentaIvaSupport;
use App\Support\Compras\ConceptoIvacompraFormulaSupport;
use App\Support\Compras\ComprobanteProveedorComContabilidadSupport;
use App\Support\Compras\ComprobanteProveedorFacturaAnticipadaSupport;
use App\Support\Compras\ComprobanteProveedorImporteComparacionComSupport;
use App\Support\Compras\ComprobanteProveedorImporteYaFacturadoLegajoSupport;
use App\Support\Compras\ComprobanteProveedorMonedaMotor;
use App\Support\Compras\ComprobanteProveedorModoCarga;
use App\Support\Compras\ComprobanteProveedorOrigenEntrada;
use App\Support\Compras\ComprobanteProveedorPagoSupport;
use App\Support\Compras\ComprobanteProveedorIngresoEgresoEdicionSupport;
use App\Support\Compras\ComprobanteProveedorEstados;
use App\Support\Compras\ComprobanteProveedorFechaContableSupport;
use App\Models\Contable\Asiento;
use App\Support\Compras\ComprobanteProveedorFlujoOcComFacSupport;
use App\Support\Compras\ComprobanteProveedorConceptoCcRepetidoSupport;
use App\Support\Compras\ComprobanteProveedorRepartoHistoricoSupport;
use App\Support\Compras\ComprobanteProveedorReversoAsientoEspejoSupport;
use App\Support\Compras\TipotransaccionCompraAsientoSupport;
use App\Support\Compras\OrdencompraContratoRutaFacturaSupport;
use App\Support\Compras\ProveedorCuentaContableMonedaSupport;
use App\Support\Contable\CuentaAutomaticaClaves;
use App\Support\Contable\CuentaAutomaticaResolver;
use App\Support\Contable\NotaCreditoIvaCuentaSupport;
use App\Support\Contable\PeriodoContableCierreSupport;
use App\Support\Database\TransaccionServidorSupport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class ComprobanteProveedorAsientoService
{
    public function __construct(
        private AsientoRepositoryInterface $asientoRepository,
        private Asiento_MovimientoRepositoryInterface $asientoMovimientoRepository,
        private TipoasientoRepositoryInterface $tipoasientoRepository,
        private CuentacontableRepositoryInterface $cuentacontableRepository,
        private CentrocostoRepositoryInterface $centrocostoRepository,
        private RecepcionProveedorAsientoService $recepcionAsientoService,
        private ComprobanteProveedorAsientoPreviewSupport $previewSupport,
    ) {}

    /**
     * Graba asiento ERP + ctamov Anita (compat). Preferir generarAsientoErp + sincronizarCtamovAnita
     * desde ContabilizarService para poder compensar ctamov si falla el sync de compra.
     */
    public function generarAsiento(Comprobante_Proveedor $comprobante): int
    {
        $resultado = $this->generarAsientoErp($comprobante);
        $this->sincronizarCtamovAnita($comprobante, $resultado['payload_anita']);

        return $resultado['asiento_id'];
    }

    /**
     * Solo MySQL: no escribe ctamov (omitir_anita). El caller sincroniza Anita al final.
     *
     * @return array{
     *     asiento_id: int,
     *     numeroasiento: string,
     *     payload_anita: array<string, mixed>
     * }
     */
    /**
     * Valida la matriz cuenta↔CC del asiento previsto.
     * Se usa al guardar borrador: otros errores de preview (COM faltante, etc.)
     * no bloquean el alta; el CC inválido sí.
     */
    public function assertCentrosCostoHabilitados(Comprobante_Proveedor $comprobante): void
    {
        if (! TipotransaccionCompraAsientoSupport::generaDesdeComprobante($comprobante)) {
            return;
        }

        try {
            $preview = $this->armarPreview($comprobante, true);
        } catch (\InvalidArgumentException $e) {
            throw $e;
        } catch (Throwable $e) {
            // Borrador incompleto u otras validaciones: no frenar el guardado acá.
            return;
        }

        $mensajes = [];
        foreach ($preview['avisos'] ?? [] as $aviso) {
            if (($aviso['tipo'] ?? '') !== 'centrocosto_no_habilitado') {
                continue;
            }
            $texto = trim((string) ($aviso['mensaje'] ?? ''));
            if ($texto !== '') {
                $mensajes[] = $texto;
            }
        }
        if ($mensajes !== []) {
            throw new \InvalidArgumentException(
                'No se puede grabar el comprobante. '.implode(' ', $mensajes)
            );
        }
    }

    public function generarAsientoErp(Comprobante_Proveedor $comprobante): array
    {
        if (! \App\Support\Compras\TipotransaccionCompraAsientoSupport::generaDesdeComprobante($comprobante)) {
            $abrev = strtoupper(trim((string) ($comprobante->tipotransaccion_compras?->abreviatura ?? '')));
            throw new RuntimeException(
                'El tipo de comprobante'
                .($abrev !== '' ? ' '.$abrev : '')
                .' tiene Asiento contable = No: no se genera asiento.'
            );
        }

        $preview = $this->armarPreview($comprobante);
        $payload = array_merge($preview['payload_asiento'], ['omitir_anita' => true]);
        unset(
            $payload['editable_cuentas'],
            $payload['editable_importes'],
            $payload['concepto_ivacompra_ids'],
            $payload['origenes'],
        );

        $asiento = $this->asientoRepository->create($payload);
        if ($asiento === 'Error' || ! $asiento) {
            throw new RuntimeException('No se pudo grabar el asiento contable del comprobante de proveedor.');
        }

        $asientoId = (int) $asiento->id;
        $this->asientoMovimientoRepository->create($payload, $asientoId);

        // Si MariaDB abortó la transacción al actualizar el saldo, el id en memoria
        // ya no existe. No se devuelve: el llamador no debe crear cuotas ni
        // marcar el comprobante.
        TransaccionServidorSupport::assertSigueAbierta();
        $asientoModel = $asiento->fresh();
        if (! $asientoModel) {
            throw new RuntimeException('El asiento ERP no quedó grabado. No se continúa la contabilización.');
        }
        // Reverso con espejo: el balance del original ya lo validó invertir() en pesos, y el
        // reverso se verifica línea por línea contra el original (assertEsEspejo). Sumar montos
        // crudos de monedas distintas daría un falso descuadre (diferencia de cambio en pesos).
        if (! ComprobanteProveedorReversoAsientoEspejoSupport::aplica($comprobante)) {
            $this->assertAsientoBalanceado($asientoId);
        }

        $numeroAsiento = trim((string) ($asientoModel->numeroasiento ?? ''));
        if ($numeroAsiento === '') {
            throw new RuntimeException('El asiento ERP no obtuvo número para sincronizar Anita.');
        }

        $fechaAsiento = $asientoModel->fecha instanceof \DateTimeInterface
            ? $asientoModel->fecha->format('Y-m-d')
            : (string) $asientoModel->fecha;

        $payloadAnita = array_merge($preview['payload_asiento'], [
            'numeroasiento' => $numeroAsiento,
            'empresa_id' => (int) $comprobante->empresa_id,
            'tipoasiento_id' => (int) $preview['payload_asiento']['tipoasiento_id'],
            'fecha' => $fechaAsiento,
        ]);
        unset(
            $payloadAnita['editable_cuentas'],
            $payloadAnita['editable_importes'],
            $payloadAnita['concepto_ivacompra_ids'],
            $payloadAnita['origenes'],
        );

        return [
            'asiento_id' => $asientoId,
            'numeroasiento' => $numeroAsiento,
            'payload_anita' => $payloadAnita,
        ];
    }

    /**
     * Reescribe las líneas del asiento ya grabado (mismo id y número).
     * No crea otro asiento ni toca la cuenta corriente.
     *
     * @param  array<string, mixed>  $payloadNuevo
     * @return array<string, mixed> payload anterior, para restaurar si Anita no graba el ctamov
     */
    public function reemplazarLineasAsientoErp(Comprobante_Proveedor $comprobante, array $payloadNuevo): array
    {
        $asiento = $this->asientoGrabadoDelComprobante($comprobante);
        $anterior = $this->payloadLineasDesdeAsiento((int) $asiento->id);

        $payload = $payloadNuevo;
        unset(
            $payload['editable_cuentas'],
            $payload['editable_importes'],
            $payload['concepto_ivacompra_ids'],
            $payload['origenes'],
        );
        $payload['omitir_anita'] = true;

        $this->asientoMovimientoRepository->update($payload, (int) $asiento->id);
        TransaccionServidorSupport::assertSigueAbierta();
        if (! ComprobanteProveedorReversoAsientoEspejoSupport::aplica($comprobante)) {
            $this->assertAsientoBalanceado((int) $asiento->id);
        }

        return $anterior;
    }

    /**
     * ctamov Anita del asiento que ya tiene número. Borra e inserta por esa clave.
     *
     * @param  array<string, mixed>  $payloadAsiento
     */
    public function empujarCtamovAsientoGrabado(Comprobante_Proveedor $comprobante, array $payloadAsiento): void
    {
        $asiento = $this->asientoGrabadoDelComprobante($comprobante);
        $numero = trim((string) ($asiento->numeroasiento ?? ''));
        $fecha = $asiento->fecha instanceof \DateTimeInterface
            ? $asiento->fecha->format('Y-m-d')
            : (string) $asiento->fecha;

        $payloadAnita = array_merge($payloadAsiento, [
            'numeroasiento' => $numero,
            'empresa_id' => (int) $comprobante->empresa_id,
            'tipoasiento_id' => (int) ($payloadAsiento['tipoasiento_id'] ?? $asiento->tipoasiento_id),
            'fecha' => $fecha,
        ]);
        unset(
            $payloadAnita['editable_cuentas'],
            $payloadAnita['editable_importes'],
            $payloadAnita['concepto_ivacompra_ids'],
            $payloadAnita['origenes'],
        );

        $this->sincronizarCtamovAnita($comprobante, $payloadAnita);
    }

    private function asientoGrabadoDelComprobante(Comprobante_Proveedor $comprobante): Asiento
    {
        $asientoId = (int) ($comprobante->asiento_id ?? 0);
        if ($asientoId <= 0) {
            throw new RuntimeException('El comprobante no tiene asiento para actualizar la imputación.');
        }

        $asiento = Asiento::query()->find($asientoId);
        if (! $asiento) {
            throw new RuntimeException('No se encontró el asiento #'.$asientoId.'.');
        }
        if (trim((string) ($asiento->numeroasiento ?? '')) === '') {
            throw new RuntimeException('El asiento #'.$asientoId.' no tiene número.');
        }

        return $asiento;
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadLineasDesdeAsiento(int $asientoId): array
    {
        $movimientos = Asiento_Movimiento::query()
            ->where('asiento_id', $asientoId)
            ->orderBy('id')
            ->get();

        $payload = [
            'cuentacontable_ids' => [],
            'moneda_ids' => [],
            'centrocosto_ids' => [],
            'debes' => [],
            'haberes' => [],
            'cotizaciones' => [],
            'observaciones' => [],
            'omitir_anita' => true,
        ];

        foreach ($movimientos as $movimiento) {
            $monto = (float) ($movimiento->monto ?? 0);
            $payload['cuentacontable_ids'][] = (int) ($movimiento->cuentacontable_id ?? 0);
            $payload['moneda_ids'][] = (int) ($movimiento->moneda_id ?? 0);
            $payload['centrocosto_ids'][] = (int) ($movimiento->centrocosto_id ?? 0);
            $payload['debes'][] = $monto > 0 ? $monto : 0;
            $payload['haberes'][] = $monto < 0 ? abs($monto) : 0;
            $payload['cotizaciones'][] = (float) ($movimiento->cotizacion ?? 0);
            $payload['observaciones'][] = (string) ($movimiento->observacion ?? '');
        }

        return $payload;
    }

    private function assertAsientoBalanceado(int $asientoId): void
    {
        $lineas = Asiento_Movimiento::query()
            ->where('asiento_id', $asientoId)
            ->with([
                'cuentacontables:id,codigo,nombre',
                'centrocostos:id,codigo,nombre',
            ])
            ->get([
                'id',
                'monto',
                'moneda_id',
                'cotizacion',
                'cuentacontable_id',
                'centrocosto_id',
            ]);
        if ($lineas->count() < 2) {
            throw new RuntimeException(
                'El asiento del comprobante no tiene las líneas de debe y haber. No se contabilizó.'
            );
        }

        // En pesos: ME × cotización de la línea. Sumar montos crudos con monedas
        // distintas da un falso descuadre (p. ej. diferencia de cambio en pesos
        // contra provisiones/proveedor en dólares — comprobante #36256).
        $neto = AsientoBalanceSupport::netoFirmadoEnPesos($lineas);
        if (abs($neto) > 0.05) {
            throw new RuntimeException(
                'El asiento del comprobante no balancea (diferencia '
                .number_format($neto, 2, ',', '.')
                .').'
                .AsientoBalanceSupport::detalleCuentasYCentrosParaMensaje($lineas)
                .' No se contabilizó.'
            );
        }
    }

    /**
     * Empuja ctamov (delete+insert por numeroasiento). Antes limpia solo el asiento de esta factura.
     *
     * @param  array<string, mixed>  $payloadAnita
     */
    public function sincronizarCtamovAnita(Comprobante_Proveedor $comprobante, array $payloadAnita): void
    {
        if (! ComprobanteProveedorAnitaBridgeGate::escrituraHabilitada()) {
            return;
        }

        $this->eliminarCtamovAnitaDeComprobante($comprobante);

        // armarPayloadAnitaDesdeModelo no trae la clave fiscal: sin esto el resync
        // (bridge / auditoría) graba ctamov con tipo/letra/nro en blanco.
        $payloadAnita = $this->enriquecerPayloadCtamovDesdeComprobante($comprobante, $payloadAnita);

        // ERP guarda la descripción completa; ctamov Informix solo admite 30 (a-compprov.c).
        if (isset($payloadAnita['observaciones']) && is_array($payloadAnita['observaciones'])) {
            $payloadAnita['observaciones'] = array_map(
                static fn ($obs) => ComprobanteProveedorAsientoDescripcionSupport::aCtamovDesdeErp((string) $obs),
                $payloadAnita['observaciones']
            );
        }

        $this->asientoRepository->sincronizarCtamovAnita($payloadAnita);
    }

    /**
     * Completa tipo/letra/sucursal/nro/sistema_ctav desde la factura cuando el payload
     * salió solo del asiento ERP (resync bridge/auditoría).
     *
     * @param  array<string, mixed>  $payloadAnita
     * @return array<string, mixed>
     */
    public function enriquecerPayloadCtamovDesdeComprobante(
        Comprobante_Proveedor $comprobante,
        array $payloadAnita,
    ): array {
        $comprobante->loadMissing('tipotransaccion_compras');

        $tipoAbrev = substr((string) ($comprobante->tipotransaccion_compras?->abreviatura ?? ''), 0, 3);
        if (trim((string) ($payloadAnita['tipo'] ?? '')) === '' && $tipoAbrev !== '') {
            $payloadAnita['tipo'] = $tipoAbrev;
        }
        if (trim((string) ($payloadAnita['letra'] ?? '')) === '') {
            $payloadAnita['letra'] = (string) ($comprobante->letra ?? '');
        }
        if (! isset($payloadAnita['sucursal']) || (int) $payloadAnita['sucursal'] <= 0) {
            $payloadAnita['sucursal'] = (int) ($comprobante->sucursal ?? 0);
        }
        if (! isset($payloadAnita['nro']) || (int) $payloadAnita['nro'] <= 0) {
            $payloadAnita['nro'] = (int) ($comprobante->numerocomprobante ?? 0);
        }
        if (trim((string) ($payloadAnita['sistema_ctav'] ?? '')) === '') {
            $payloadAnita['sistema_ctav'] = 'C';
        }
        if (! isset($payloadAnita['comprobante_proveedor_id']) || (int) $payloadAnita['comprobante_proveedor_id'] <= 0) {
            $payloadAnita['comprobante_proveedor_id'] = (int) $comprobante->id;
        }

        return $payloadAnita;
    }

    /**
     * Borra en Anita solo el asiento de esta factura.
     *
     * El número de la factura lo pone el proveedor y se repite entre proveedores.
     * Borrar por tipo, letra, sucursal, número y fecha se llevó el ctamov de otra
     * factura con la misma numeración (FIS C 1-20, asiento 824662).
     */
    public function eliminarCtamovAnitaDeComprobante(
        Comprobante_Proveedor $comprobante,
        ?string $numeroAsiento = null,
    ): void {
        if (! ComprobanteProveedorAnitaBridgeGate::escrituraHabilitada()) {
            return;
        }

        $empresaId = (int) ($comprobante->empresa_id ?? 0);
        if ($empresaId <= 0) {
            return;
        }

        $numeros = [];
        $propio = $this->numeroAsientoDelComprobante($comprobante);
        if ($propio !== '') {
            $numeros[$propio] = true;
        }
        $pedido = trim((string) ($numeroAsiento ?? ''));
        if ($pedido !== '') {
            $numeros[$pedido] = true;
        }

        foreach (array_keys($numeros) as $numero) {
            if ($this->numeroAsientoDeOtraFactura($empresaId, (string) $numero, (int) $comprobante->id)) {
                Log::warning('comprobante_proveedor.ctamov_numero_de_otra_factura', [
                    'comprobante_id' => (int) $comprobante->id,
                    'numeroasiento' => (string) $numero,
                ]);

                continue;
            }

            $this->asientoRepository->eliminarCtamovAnitaPorNumero($empresaId, (string) $numero);
        }
    }

    private function numeroAsientoDelComprobante(Comprobante_Proveedor $comprobante): string
    {
        $asientoId = (int) ($comprobante->asiento_id ?? 0);
        if ($asientoId <= 0) {
            return '';
        }

        return trim((string) (Asiento::query()->whereKey($asientoId)->value('numeroasiento') ?? ''));
    }

    private function numeroAsientoDeOtraFactura(int $empresaId, string $numeroAsiento, int $comprobanteId): bool
    {
        if ($numeroAsiento === '' || ! ctype_digit($numeroAsiento)) {
            return false;
        }

        return Asiento::query()
            ->where('empresa_id', $empresaId)
            ->where('numeroasiento', $numeroAsiento)
            ->where('comprobante_proveedor_id', '>', 0)
            ->where('comprobante_proveedor_id', '!=', $comprobanteId)
            ->exists();
    }

    /**
     * @return array{
     *     total_debe: float,
     *     total_haber: float,
     *     payload_asiento: array<string, mixed>,
     *     cuentas_pendientes?: bool
     * }
     */
    public function armarPreview(Comprobante_Proveedor $comprobante, bool $permitirCuentasPendientes = false): array
    {
        // Reverso contable: el asiento es el espejo del de la factura, no se arma desde conceptos.
        if (ComprobanteProveedorReversoAsientoEspejoSupport::aplica($comprobante)) {
            return $this->armarPreviewEspejoReverso($comprobante);
        }

        $comprobante->loadMissing([
            'comprobante_proveedor_conceptos.concepto_ivacompras.impuestos',
            'comprobante_proveedor_conceptos.concepto_ivacompras.concepto_ivacompra_empresas',
            'comprobante_proveedor_debe_gastos.cuentacontables',
            'proveedores',
            'tipotransaccion_compras',
            'ordencompras.ordencompra_articulos.articulos.articulo_cuentacontables',
            'comprobante_proveedor_recepciones.recepcion_proveedores',
        ]);
        $this->asegurarConceptosIvaCargados($comprobante);

        $conceptosParaInferir = $comprobante->comprobante_proveedor_conceptos
            ->map(static fn ($l) => $l->concepto_ivacompras)
            ->filter()
            ->keyBy('id');
        ConceptoIvacompraFormulaSupport::inferirTiposYTasasEnColeccion($conceptosParaInferir);

        // Borradores con total desfasado (ej. solo EXENTO y total=1 por falso positivo):
        // alinear Haber / exentoIntegra con la suma real de conceptos antes de armar el asiento.
        $this->previewSupport->sincronizarTotalesDesdeConceptos($comprobante);

        $politicaFlujo = $this->previewSupport->politicaFlujo($comprobante);
        if ($politicaFlujo['bloquea_sin_com'] ?? false) {
            throw new RuntimeException(
                ComprobanteProveedorFlujoOcComFacSupport::mensajeBloqueaSinCom($politicaFlujo)
            );
        }
        if (($politicaFlujo['debe_asignar_com'] ?? false)
            && ! $this->previewSupport->tieneRecepcionAsignada($comprobante)) {
            throw new RuntimeException(
                ComprobanteProveedorFlujoOcComFacSupport::mensajeDebeAsignarCom($politicaFlujo)
            );
        }

        // La moneda de la factura manda: todo el asiento se arma en ella y con su cotización.
        $monedaFactura = $this->monedaFactura($comprobante);

        $esNotaCredito = (string) ($comprobante->tipotransaccion_compras?->signo ?? 'S') === 'R';
        // CC destino de la OC (no el default de compras del proveedor).
        $centrocostoId = ComprobanteProveedorCentrocostoSupport::resolverDesdeComprobante($comprobante);

        $modoAsignaRecepcion = $comprobante->modo_carga === ComprobanteProveedorModoCarga::ASIGNA_RECEPCION;
        // Provisión FAR solo si la empresa genera asiento en la COM (GR valuado).
        $usaProvisionCom = $modoAsignaRecepcion
            && ComprobanteProveedorComContabilidadSupport::generaAsientoCom((int) ($comprobante->empresa_id ?? 0));
        $fechaFacturaYmd = $this->fechaDocumento($comprobante->fechacomprobante ?? null);
        $contratoImputacionManual = OrdencompraContratoRutaFacturaSupport::imputacionManual(
            $comprobante->ordencompras,
            $fechaFacturaYmd
        ) && ! $modoAsignaRecepcion;
        $facturaAnticipada = ComprobanteProveedorFacturaAnticipadaSupport::aplica($comprobante);
        // Sin FAR/anticipo/contrato manual: el neto se prorratea a cuentas COMPRAS/GASTOS de la OC.
        $netoDesdeArticulosOc = ! $usaProvisionCom
            && ! $facturaAnticipada
            && ! $contratoImputacionManual
            && (int) ($comprobante->ordencompra_id ?? 0) > 0
            && $comprobante->ordencompras !== null;
        $tieneCapexAnticipo = $facturaAnticipada
            ? ComprobanteProveedorFacturaAnticipadaSupport::ocTieneCapex($comprobante->ordencompras)
            : false;
        $cuentaAnticipoId = $facturaAnticipada
            ? ComprobanteProveedorFacturaAnticipadaSupport::resolverCuentaAnticipoId(
                (int) $comprobante->empresa_id,
                $tieneCapexAnticipo
            )
            : 0;

        $permiteRepartoGasto = ComprobanteProveedorDebeGastoSupport::permiteParaComprobante($comprobante);
        $lineasRepartoGasto = $permiteRepartoGasto
            ? ComprobanteProveedorDebeGastoSupport::lineasDesdeComprobante(
                $comprobante,
                $permitirCuentasPendientes
            )
            : [];
        if ($permiteRepartoGasto && $lineasRepartoGasto !== []) {
            $netoParaDepurar = ComprobanteProveedorDebeGastoSupport::totalNetoImputable($comprobante);
            $lineasRepartoGasto = ComprobanteProveedorDebeGastoSupport::depurarDuplicadoPanelClonado(
                $lineasRepartoGasto,
                $netoParaDepurar
            );
        }
        $hayRepartoDebeGasto = ComprobanteProveedorDebeGastoSupport::tieneReparto($lineasRepartoGasto);
        $pesosGastoIva = $this->pesosGastoParaIva($comprobante, $hayRepartoDebeGasto, $lineasRepartoGasto);

        $lineasDebe = [];
        $lineasHaberExtra = [];
        $cuentaProvisionId = 0;
        $tramosDifcambio = [];
        $totalNetoConceptos = 0.0;
        /** @var list<array{concepto_ivacompra_id:int, monto:float, cuentacontabledebe_id:int}> */
        $netoConceptosDetalle = [];
        // Con recepción vinculada: "COM: nro codigo nombre"; si no, "codigo nombre".
        $varianteLinea = $modoAsignaRecepcion ? 'com' : 'normal';
        $descLineaErp = ComprobanteProveedorAsientoDescripcionSupport::descripcionLineaErp(
            $comprobante,
            $varianteLinea
        );
        $descDiferenciaErp = ComprobanteProveedorAsientoDescripcionSupport::descripcionLineaErp(
            $comprobante,
            'diferencia'
        );

        $comIncluyeIi = $usaProvisionCom
            && ComprobanteProveedorImporteComparacionComSupport::provisionIncluyeImpuestoInterno(
                ($comprobante->comprobante_proveedor_recepciones ?? collect())->map(
                    static fn ($vinculo) => $vinculo->recepcion_proveedores ?? null
                )
            );
        $exentoIntegraTotal = ComprobanteProveedorImporteComparacionComSupport::exentoDeConceptosIntegraTotal(
            (float) ($comprobante->total ?? 0),
            $comprobante->comprobante_proveedor_conceptos ?? [],
        );
        $ajusteDescuentoNeto = 0.0;
        // Mismo concepto ya abierto en varios centros (tipo prorrateado): no volver a partir.
        $conceptosCcDistintos = [];
        foreach ($comprobante->comprobante_proveedor_conceptos as $lineaCc) {
            $conceptoCcId = (int) ($lineaCc->concepto_ivacompra_id ?? 0);
            $ccLineaId = (int) ($lineaCc->centrocosto_id ?? 0);
            if ($conceptoCcId > 0 && $ccLineaId > 0 && abs((float) ($lineaCc->monto ?? 0)) >= 0.0001) {
                $conceptosCcDistintos[$conceptoCcId][$ccLineaId] = true;
            }
        }

        foreach ($comprobante->comprobante_proveedor_conceptos as $linea) {
            $concepto = $linea->concepto_ivacompras;
            $tipoConcepto = (string) ($concepto?->tipoconcepto ?? '');
            $codigoConcepto = (string) ($concepto?->codigo ?? '');
            $montoRaw = round((float) $linea->monto, 2);
            $permiteNegativo = ComprobanteProveedorConceptoIvaTipos::permiteMontoNegativo(
                $tipoConcepto,
                $codigoConcepto
            );
            // Conceptos con permiteMontoNegativo conservan signo; el resto opera en absoluto.
            $monto = $permiteNegativo ? $montoRaw : round(abs($montoRaw), 2);
            if (abs($monto) < 0.0001) {
                continue;
            }

            // «No gravado» que no está en el total: duplicado del IVA, no mercadería.
            if (ComprobanteProveedorConceptoIvaTipos::esExento($tipoConcepto, $codigoConcepto)
                && ! $exentoIntegraTotal) {
                continue;
            }
            // Inferencia G/I ya aplicada sobre la colección al inicio de armarPreview.

            // Reparto multi-cuenta en Asiento: el neto no arma Debe 1:1 (lo reemplaza debe_gasto).
            // Criterio: con reparto, solo los impuestos/percepciones/retenciones (I/P/B/M/S/A/V) siguen 1:1.
            // N/G/E, EXENTO codigo 1, impuesto interno y tipoconcepto vacío no se postean aparte:
            // el II es neto y entra en la cuenta de gasto.
            // Solo corre con $hayRepartoDebeGasto (sin COM/FAR/OC artículos/anticipo/contrato).
            if ($hayRepartoDebeGasto
                && (ComprobanteProveedorConceptoIvaTipos::esNetoDeGasto($tipoConcepto, $codigoConcepto)
                    || ! ComprobanteProveedorConceptoIvaTipos::esImpuesto($tipoConcepto))) {
                continue;
            }

            // Negativo de neto/descuento/exento: se netea al Debe de gasto (no Haber aparte).
            // Negativo de impuesto/percepción: sigue al Debe con signo y luego pasa a Haber.
            if ($monto < 0
                && ComprobanteProveedorConceptoIvaTipos::negativoAjustaNetoGasto($tipoConcepto, $codigoConcepto)) {
                $ajusteDescuentoNeto = round($ajusteDescuentoNeto + $monto, 2);

                continue;
            }

            // Mercadería (y II solo si la COM ya lo provisionó) cierra FAR.
            if ($usaProvisionCom && ComprobanteProveedorConceptoIvaTipos::revierteProvisionCom(
                $tipoConcepto,
                $codigoConcepto,
                $comIncluyeIi
            )) {
                $totalNetoConceptos += $monto;

                continue;
            }

            // II no provisionado en la COM: no cierra FAR y no exige cuenta del concepto.
            // Va a las cuentas de gasto de los artículos; si no hay, a la cuenta de gasto de la factura.
            if ($usaProvisionCom && ComprobanteProveedorConceptoIvaTipos::esImpuestoInterno(
                $tipoConcepto,
                $codigoConcepto
            )) {
                $lineasIi = $this->lineasDebeDiferenciaArticulosProrrateada(
                    $comprobante,
                    $monto,
                    $centrocostoId
                );
                if ($lineasIi === []) {
                    $cuentaIi = ComprobanteProveedorCuentaDebeNetoSupport::cuentaGastoDeFactura(
                        $comprobante,
                        (int) ($linea->concepto_ivacompra_id ?? 0)
                    );
                    if ($cuentaIi <= 0) {
                        $cuentaIi = (int) ($linea->cuentacontabledebe_id ?? 0);
                    }
                    if ($cuentaIi <= 0) {
                        $cuentaIi = (int) ($concepto?->cuentacontableDebeIdParaEmpresa(
                            (int) ($comprobante->empresa_id ?? 0) ?: null
                        ) ?? 0);
                    }
                    if ($cuentaIi <= 0) {
                        throw new RuntimeException(
                            'El impuesto interno «'.($concepto?->nombre ?? $linea->concepto_ivacompra_id)
                            .'» es neto y va a la cuenta de gasto de la factura. '
                            .'No hay renglones de COM/OC ni cuenta de gasto para imputarlo.'
                        );
                    }
                    $lineasIi = [[
                        'cuentacontable_id' => $cuentaIi,
                        'importe' => $monto,
                        'centrocosto_id' => $centrocostoId,
                    ]];
                }
                foreach ($lineasIi as &$lineaIi) {
                    $lineaIi['observacion'] = $descLineaErp;
                    $lineaIi['origen'] = 'impuesto_interno';
                    $lineaIi['editable_cuenta'] = false;
                    $lineaIi['concepto_ivacompra_id'] = (int) ($linea->concepto_ivacompra_id ?? 0);
                }
                unset($lineaIi);
                $lineasDebe = array_merge($lineasDebe, $lineasIi);

                continue;
            }

            if ($modoAsignaRecepcion && ! ComprobanteProveedorConceptoIvaTipos::esImpuesto($tipoConcepto)
                && ! ComprobanteProveedorConceptoIvaTipos::esNeto($tipoConcepto)) {
                throw new RuntimeException(
                    'Concepto IVA «'.($concepto?->nombre ?? $linea->concepto_ivacompra_id).'» con tipo «'.$tipoConcepto.'» no admite factura contra COM.'
                );
            }

            // Con OC asociada (NC/ND/FAC sin COM valuada): neto → cuentas de artículos de la OC
            // (o override del renglón si el usuario cambió la cuenta en la solapa Asiento).
            if ($netoDesdeArticulosOc && ComprobanteProveedorConceptoIvaTipos::esNetoDeGasto(
                $tipoConcepto,
                $codigoConcepto
            )) {
                $totalNetoConceptos += $monto;
                $netoConceptosDetalle[] = [
                    'concepto_ivacompra_id' => (int) ($linea->concepto_ivacompra_id ?? 0),
                    'monto' => $monto,
                    'cuentacontabledebe_id' => (int) ($linea->cuentacontabledebe_id ?? 0),
                ];

                continue;
            }

            // Contrato sin recepción: neto → cuenta del contrato (o override del renglón).
            if ($contratoImputacionManual && ComprobanteProveedorConceptoIvaTipos::esNetoDeGasto(
                $tipoConcepto,
                $codigoConcepto
            )) {
                $cuentaManualId = OrdencompraContratoRutaFacturaSupport::cuentaDebeNetoManual(
                    $comprobante->ordencompras,
                    (int) ($linea->cuentacontabledebe_id ?? 0),
                    $fechaFacturaYmd
                );
                if ($cuentaManualId <= 0) {
                    throw new RuntimeException(
                        'El contrato imputa el neto con una cuenta del contrato. '
                        .'Indique la cuenta en el contrato o en la solapa Asiento contable para el concepto «'
                        .($concepto?->nombre ?? $linea->concepto_ivacompra_id).'».'
                    );
                }
                $lineasDebe[] = [
                    'cuentacontable_id' => $cuentaManualId,
                    'importe' => $monto,
                    'centrocosto_id' => $centrocostoId,
                    'observacion' => $descLineaErp,
                    'origen' => 'contrato_manual',
                    'editable_cuenta' => false,
                    'concepto_ivacompra_id' => (int) ($linea->concepto_ivacompra_id ?? 0),
                ];

                continue;
            }

            // OC anticipada sin COM: neto → anticipo (Capex / sin Capex); impuestos siguen por concepto.
            if ($facturaAnticipada && ComprobanteProveedorConceptoIvaTipos::esNetoDeGasto(
                $tipoConcepto,
                $codigoConcepto
            )) {
                $lineasDebe[] = [
                    'cuentacontable_id' => $cuentaAnticipoId,
                    'importe' => $monto,
                    'centrocosto_id' => $centrocostoId,
                    'observacion' => $descLineaErp,
                    'origen' => 'anticipo',
                    'editable_cuenta' => false,
                    'concepto_ivacompra_id' => (int) ($linea->concepto_ivacompra_id ?? 0),
                ];

                continue;
            }

            $empresaId = (int) ($comprobante->empresa_id ?? 0);
            $esImpuestoInterno = ComprobanteProveedorConceptoIvaTipos::esImpuestoInterno(
                $tipoConcepto,
                $codigoConcepto
            );
            $esNetoSinReferencia = ComprobanteProveedorConceptoIvaTipos::esNetoDeGasto(
                $tipoConcepto,
                $codigoConcepto
            );
            // Sin OC/COM: renglón, maestro, o la cuenta de gasto ya cargada en otro neto.
            // El impuesto interno usa esa cuenta de gasto; no exige la del concepto.
            $cuentaId = ComprobanteProveedorCuentaDebeNetoSupport::resolverParaLinea($comprobante, $linea, $concepto);
            if ($esNotaCredito && $concepto !== null) {
                $cuentaId = NotaCreditoIvaCuentaSupport::cuentaHaberNotaCreditoCompra(
                    $cuentaId,
                    (int) $concepto->cuentacontableDebeIdParaEmpresa($empresaId > 0 ? $empresaId : null),
                    (int) $concepto->cuentacontableHaberIdParaEmpresa($empresaId > 0 ? $empresaId : null),
                );
            }
            if ($cuentaId > 0 && $esNetoSinReferencia && ! $permitirCuentasPendientes) {
                ComprobanteProveedorNetoCuentaIvaSupport::assertCuentaIdPermitidaParaNeto(
                    $cuentaId,
                    'el neto «'.($concepto?->nombre ?? $linea->concepto_ivacompra_id).'»'
                );
            }
            if ($cuentaId <= 0 && ! ($permitirCuentasPendientes && $esNetoSinReferencia)) {
                if ($esImpuestoInterno) {
                    throw new RuntimeException(
                        'El impuesto interno «'.($concepto?->nombre ?? $linea->concepto_ivacompra_id)
                        .'» es neto y va a la cuenta de gasto de la factura. '
                        .'Indíquela en la solapa Asiento contable.'
                    );
                }
                throw new RuntimeException(
                    'Falta cuenta contable DEBE en concepto IVA «'.($concepto?->nombre ?? $linea->concepto_ivacompra_id).'»'
                    .($empresaId > 0 ? ' para la empresa del comprobante.' : '.')
                    .($esNetoSinReferencia
                        ? ' Indíquela en la solapa Asiento contable (no hay OC ni COM de referencia).'
                        : ' Configúrela en el maestro Conceptos IVA compra.')
                );
            }

            // Impuesto / IVA: si la cuenta maneja centro, el de la OC (partido si está prorrateada).
            // Sin OC, el IVA sigue las cuentas de gasto: una sola hereda ese centro; varias
            // (Agregar cuenta) lo abren en la misma proporción. Si el concepto ya vino abierto
            // en ≥2 centros (herramienta «Prorratear CC» o precarga multi-CC), se respeta
            // cada renglón aunque el neto no tenga centro. Si la cuenta no maneja centro,
            // solo el único de la matriz.
            $conceptoIdLinea = (int) ($linea->concepto_ivacompra_id ?? 0);
            if ($esNetoSinReferencia && $cuentaId > 0) {
                $ccElegido = (int) ($linea->centrocosto_id ?? 0);
                if ($ccElegido > 0) {
                    CuentaCentrocostoHabilitadoSupport::assertPares([[
                        'cuentacontable_id' => $cuentaId,
                        'centrocosto_id' => $ccElegido,
                        'etiqueta' => 'concepto',
                    ]], 'No se puede grabar el comprobante.');
                }
                $trozosCc = [[
                    'centrocosto_id' => CuentaCentrocostoAsignadosSupport::resolver(
                        $cuentaId,
                        (int) ($linea->centrocosto_id ?? 0),
                        $centrocostoId
                    ),
                    'importe' => $monto,
                ]];
            } else {
                $ccLinea = (int) ($linea->centrocosto_id ?? 0);
                $yaRepartido = $conceptoIdLinea > 0 && count($conceptosCcDistintos[$conceptoIdLinea] ?? []) >= 2;
                $pesosIva = [];
                $inicialTipoIva = null;
                if (strtoupper($tipoConcepto) === 'I' && ! $yaRepartido) {
                    $pesosIva = ComprobanteProveedorCentrocostoSupport::pesosIvaSinOc(
                        $pesosGastoIva,
                        $ccLinea,
                    );
                    if (count($pesosIva) >= 2) {
                        $ccLinea = 0;
                    }
                    $inicialTipoIva = ComprobanteProveedorCentrocostoSupport::inicialTipoIvaConceptoIva(
                        $comprobante,
                        $conceptoIdLinea
                    );
                }
                $trozosCc = ComprobanteProveedorCentrocostoSupport::repartirImpuesto(
                    $cuentaId,
                    $monto,
                    $comprobante,
                    $ccLinea,
                    $yaRepartido,
                    $pesosIva,
                    $inicialTipoIva,
                );
            }
            foreach ($trozosCc as $trozoCc) {
                if (abs((float) ($trozoCc['importe'] ?? 0)) < 0.0001) {
                    continue;
                }
                $lineasDebe[] = [
                    'cuentacontable_id' => $cuentaId,
                    'importe' => (float) $trozoCc['importe'],
                    'centrocosto_id' => (int) ($trozoCc['centrocosto_id'] ?? 0),
                    'observacion' => $descLineaErp,
                    'origen' => $esImpuestoInterno ? 'impuesto_interno' : ($esNetoSinReferencia ? 'neto_manual' : 'impuesto'),
                    'editable_cuenta' => $esNetoSinReferencia && ! $esImpuestoInterno,
                    'editable_importe' => false,
                    'concepto_ivacompra_id' => $conceptoIdLinea,
                ];
            }
        }

        // Descuentos E/80/81: contra COM u OC se restan del neto agregado; si no, del Debe de neto.
        if (abs($ajusteDescuentoNeto) > 0.0001 && ($usaProvisionCom || $netoDesdeArticulosOc)) {
            $totalNetoConceptos = round($totalNetoConceptos + $ajusteDescuentoNeto, 2);
            $ajusteDescuentoNeto = 0.0;
        }

        if ($netoDesdeArticulosOc && $totalNetoConceptos > 0) {
            $oc = $comprobante->ordencompras;
            if (! $oc) {
                throw new RuntimeException(
                    'El comprobante tiene orden de compra pero no se pudo cargar para imputar el neto.'
                );
            }

            $conceptoSyncId = (int) ($netoConceptosDetalle[0]['concepto_ivacompra_id'] ?? 0);
            $overrideCuentaId = 0;
            foreach ($netoConceptosDetalle as $detNeto) {
                if ((int) ($detNeto['cuentacontabledebe_id'] ?? 0) > 0) {
                    $overrideCuentaId = (int) $detNeto['cuentacontabledebe_id'];
                    $conceptoSyncId = (int) ($detNeto['concepto_ivacompra_id'] ?? $conceptoSyncId);
                    break;
                }
            }

            // Una sola cuenta y un solo centro solo si la OC no prorratea (p. ej. ND/NC
            // de diferencia de cambio). Con varios centros destino el gasto se abre
            // en cada uno, tenga o no cuenta el neto.
            $prorrateaCentros = OrdencompraContratoRutaFacturaSupport::prorrateaGastoPorCentrocosto($oc);
            if ($overrideCuentaId > 0 && ! $prorrateaCentros) {
                $lineasDebe[] = [
                    'cuentacontable_id' => $overrideCuentaId,
                    'importe' => $totalNetoConceptos,
                    'centrocosto_id' => $centrocostoId,
                    'observacion' => $descLineaErp,
                    'origen' => 'oc_articulo_override',
                    'editable_cuenta' => true,
                    'concepto_ivacompra_id' => $conceptoSyncId,
                ];
            } else {
                $lineasOc = OrdencompraContratoRutaFacturaSupport::lineasDebeNetoDesdeArticulosOc(
                    $oc,
                    $totalNetoConceptos,
                    (int) ($comprobante->empresa_id ?? 0),
                    $centrocostoId,
                    $descLineaErp,
                    $prorrateaCentros ? $overrideCuentaId : 0,
                );
                foreach ($lineasOc as $lineaOc) {
                    $lineaOc['origen'] = 'oc_articulo';
                    // NC/ND (y FAC sin COM): default OC, editable si el usuario necesita otra cuenta.
                    $lineaOc['editable_cuenta'] = true;
                    $lineaOc['concepto_ivacompra_id'] = $conceptoSyncId;
                    $lineasDebe[] = $lineaOc;
                }
            }
        }

        if ($usaProvisionCom) {
            $totalProvisionBruta = $this->totalProvisionRecepcionesVinculadas($comprobante);
            // Disponible = COM − FC en esas COM; OC anticipada también resta anticipadas sin COM.
            $recepcionIdsVinculadas = $comprobante->comprobante_proveedor_recepciones
                ->pluck('recepcion_proveedor_id')
                ->map(static fn ($id) => (int) $id)
                ->filter(static fn (int $id) => $id > 0)
                ->unique()
                ->values()
                ->all();
            $yaFacturado = ComprobanteProveedorImporteYaFacturadoLegajoSupport::sumarComparableParaProvisionCom(
                $recepcionIdsVinculadas,
                (int) ($comprobante->ordencompra_id ?? 0),
                ComprobanteProveedorFlujoOcComFacSupport::esOcAnticipada($comprobante->ordencompras),
                (int) ($comprobante->id ?? 0) > 0 ? (int) $comprobante->id : null,
                $monedaFactura['moneda_id'],
                $monedaFactura['cotizacion'],
                $monedaFactura['fecha'],
            );
            $totalProvision = ComprobanteProveedorImporteYaFacturadoLegajoSupport::provisionDisponible(
                $totalProvisionBruta,
                (float) $yaFacturado['importe'],
            );

            // Ambos importes ya están en moneda de la factura: un cociente del orden de la
            // cotización solo puede venir de una moneda mal declarada, no de una diferencia
            // de precio. Cortar acá evita el asiento inflado por el factor de cambio.
            ComprobanteProveedorMonedaMotor::assertImportesCoherentes(
                $totalNetoConceptos,
                $totalProvision,
                $monedaFactura['moneda_id'],
                $this->cotizacionEscala($comprobante, $monedaFactura['cotizacion']),
                'la provisión disponible de las recepciones COM',
                $monedaFactura['nombre'],
            );

            $diferenciaNeto = round($totalNetoConceptos - $totalProvision, 2);

            if ($totalProvision > 0) {
                $cuentaProvisionId = $this->resolverCuentaProvision((int) $comprobante->empresa_id);
                $analisisDc = ComprobanteProveedorDiferenciaCambioSupport::analizar($comprobante);
                $tramosDc = array_values(array_filter(
                    $analisisDc['tramos'] ?? [],
                    static fn (array $tramo) => (float) ($tramo['nominal_me'] ?? 0) > 0.0001
                ));
                $sumaTramos = round(array_sum(array_column($tramosDc, 'nominal_me')), 2);
                if (($analisisDc['aplica'] ?? false) && $tramosDc !== [] && abs($sumaTramos - $totalProvision) <= 0.05) {
                    $tramosDifcambio = $tramosDc;
                    foreach ($tramosDc as $tramo) {
                        $lineasDebe[] = [
                            'cuentacontable_id' => $cuentaProvisionId,
                            'importe' => (float) $tramo['nominal_me'],
                            'centrocosto_id' => $centrocostoId,
                            'observacion' => $descLineaErp,
                            'origen' => 'far',
                            'editable_cuenta' => false,
                            'concepto_ivacompra_id' => 0,
                            'cotizacion' => (float) $tramo['cotizacion_linea'],
                        ];
                    }
                } else {
                    $lineasDebe[] = [
                        'cuentacontable_id' => $cuentaProvisionId,
                        'importe' => $totalProvision,
                        'centrocosto_id' => $centrocostoId,
                        'observacion' => $descLineaErp,
                        'origen' => 'far',
                        'editable_cuenta' => false,
                        'concepto_ivacompra_id' => 0,
                    ];
                }
            }

            // Hasta el % configurado (empresa/CC de la OC) sobre la COM disponible: prorrateo
            // a cuentas de artículos (no cortar la grabación). Si el % supera el tope pero hay
            // NC en el legajo que cubre la parte fuera de banda, también se prorratea.
            if (ComprobanteProveedorAsientoCuadreSupport::hayDiferenciaAImputar($diferenciaNeto)) {
                $cupoNc = 0.0;
                $ncSinImporte = false;
                $ocAsiento = $comprobante->ordencompras;
                $toleranciaPctAsiento = ComprobanteProveedorAsientoCuadreSupport::TOLERANCIA_PCT;
                if ($ocAsiento) {
                    $resumenNc = ComprobanteProveedorCupoNcLegajoSupport::resumenNcDelLegajo($ocAsiento);
                    $cupoNc = (float) $resumenNc['cupo'];
                    $ncSinImporte = (int) $resumenNc['nc_sin_importe'] > 0;
                    $toleranciaPctAsiento = ComprobanteProveedorToleranciaImporteSupport::porcentajeAsientoDesdeOc(
                        $ocAsiento,
                        $diferenciaNeto
                    );
                }
                if (! ComprobanteProveedorCupoNcLegajoSupport::diferenciaAsientoPermitidaConCupoNc(
                    $diferenciaNeto,
                    $totalProvision,
                    $cupoNc,
                    $toleranciaPctAsiento,
                    $ncSinImporte
                )) {
                    $pct = ComprobanteProveedorAsientoCuadreSupport::porcentajeDiferencia(
                        $diferenciaNeto,
                        $totalProvision
                    );
                    $detalleYa = ((int) $yaFacturado['cantidad'] > 0)
                        ? ' (COM '.number_format($totalProvisionBruta, 2, ',', '.')
                            .' − ya facturado '.number_format((float) $yaFacturado['importe'], 2, ',', '.').')'
                        : '';
                    throw new RuntimeException(
                        'La diferencia entre el neto de la factura ('
                        .number_format($totalNetoConceptos, 2, ',', '.')
                        .') y la provisión COM disponible ('.number_format($totalProvision, 2, ',', '.')
                        .')'.$detalleYa
                        .' es del '.number_format($pct, 2, ',', '.')
                        .'%, mayor al '.number_format($toleranciaPctAsiento, 2, ',', '.')
                        .'%. El comparable es el gravado'
                        .($comIncluyeIi
                            ? ' más impuesto interno (la COM ya lo provisionó)'
                            : ' (el impuesto interno no entra si la COM no lo provisionó)')
                        .'. Revise precios o cantidades; no se puede imputar automáticamente.'
                    );
                }

                $lineasDiff = $this->lineasDebeDiferenciaArticulosProrrateada(
                    $comprobante,
                    abs($diferenciaNeto),
                    $centrocostoId
                );
                foreach ($lineasDiff as &$lineaDiff) {
                    $lineaDiff['observacion'] = $descDiferenciaErp;
                    $lineaDiff['origen'] = 'far_diferencia';
                    $lineaDiff['editable_cuenta'] = false;
                    $lineaDiff['concepto_ivacompra_id'] = 0;
                }
                unset($lineaDiff);
                if ($diferenciaNeto > 0) {
                    $lineasDebe = array_merge($lineasDebe, $lineasDiff);
                } else {
                    $lineasHaberExtra = $lineasDiff;
                }
            }
        }

        if ($ajusteDescuentoNeto < -0.0001) {
            $lineasDebe = ComprobanteProveedorAsientoCuadreSupport::aplicarDescuentoNetoEnDebe(
                $lineasDebe,
                $ajusteDescuentoNeto
            );
        }

        if ($hayRepartoDebeGasto) {
            $netoImputable = ComprobanteProveedorDebeGastoSupport::totalNetoImputable($comprobante);
            if (! $permitirCuentasPendientes) {
                ComprobanteProveedorDebeGastoSupport::assertSumaCuadraConNeto(
                    $lineasRepartoGasto,
                    $netoImputable
                );
                ComprobanteProveedorNetoCuentaIvaSupport::assertCuentasDebeGasto(
                    array_map(
                        static fn (array $l): int => (int) ($l['cuentacontable_id'] ?? 0),
                        $lineasRepartoGasto
                    )
                );
            }
            $lineasDebeGasto = ComprobanteProveedorDebeGastoSupport::aLineasDebeAsiento(
                $lineasRepartoGasto,
                $centrocostoId,
                $descLineaErp
            );
            $lineasDebe = array_merge($lineasDebeGasto, $lineasDebe);
        }

        // IVA/percepciones en negativo: Debe < 0 → Haber en la cuenta del concepto.
        [$lineasDebe, $lineasHaberExtra] = ComprobanteProveedorAsientoCuadreSupport::moverImportesNegativosAHaber(
            $lineasDebe,
            $lineasHaberExtra,
            $permitirCuentasPendientes && $hayRepartoDebeGasto
        );

        if ($lineasDebe === []) {
            throw new RuntimeException('No hay conceptos con monto para contabilizar.');
        }

        // II sin CC propio: hereda el único centro del gasto de la misma cuenta
        // (neto / debe_gasto). Sin selector o sin grabarlo en el concepto II, Contabilizar
        // cortaba en «línea 1» aunque el neto ya tuviera centro.
        $this->heredarCentrocostoImpuestoInternoDesdeGasto($lineasDebe);

        // La moneda de la OC solo elige la cuenta (proveedores MN vs ME), nunca los importes:
        // esos ya están en moneda de la factura (Anita filtra_moneda_oc).
        $resMoneda = ProveedorCuentaContableMonedaSupport::resolverMonedaParaCuentaProveedor($comprobante);
        $monedaCuentaId = (int) $resMoneda['moneda_id'];
        $origenMoneda = ProveedorCuentaContableMonedaSupport::etiquetaOrigenMoneda($resMoneda['origen']);
        $cuentaProveedor = ProveedorCuentaContableMonedaSupport::cuentaProveedorId(
            $comprobante->proveedores,
            $monedaCuentaId,
            (int) ($comprobante->empresa_id ?? 0)
        );
        if ((int) ($comprobante->proveedor_id ?? 0) <= 0) {
            throw new RuntimeException('Seleccione un proveedor.');
        }
        if ($cuentaProveedor <= 0) {
            throw new RuntimeException(
                'El proveedor no tiene cuenta contable de '
                .ProveedorCuentaContableMonedaSupport::etiquetaCuentaEsperada($monedaCuentaId)
                .' (según '.$origenMoneda.').'
            );
        }
        if (ProveedorCuentaContableMonedaSupport::esMonedaExtranjera($monedaCuentaId)
            && (int) ($comprobante->proveedores?->cuentacontableme_id ?? 0) <= 0) {
            throw new RuntimeException(
                'El proveedor no tiene cuenta contable de proveedores moneda extranjera (m/e) configurada ('.$origenMoneda.').'
            );
        }

        $totalDebe = round(array_sum(array_column($lineasDebe, 'importe')), 2);
        $totalComprobante = round(abs((float) $comprobante->total), 2);
        if ($totalComprobante <= 0) {
            throw new RuntimeException('El total del comprobante debe ser mayor a cero para contabilizar.');
        }

        $lineasHaber = array_merge([[
            'cuentacontable_id' => $cuentaProveedor,
            'importe' => $totalComprobante,
            'centrocosto_id' => ComprobanteProveedorCentrocostoSupport::paraCuentaSinGasto($cuentaProveedor),
            'observacion' => $descLineaErp,
            'origen' => 'proveedor',
            'editable_cuenta' => false,
            'concepto_ivacompra_id' => 0,
        ]], $lineasHaberExtra);

        $totalHaber = round(array_sum(array_column($lineasHaber, 'importe')), 2);
        $diferencia = round($totalDebe - $totalHaber, 2);
        $avisosPreview = [];
        if (abs($diferencia) > ComprobanteProveedorAsientoCuadreSupport::TOLERANCIA) {
            // Preview: permitir editar importes del reparto sin tumbar la tabla (el JS
            // avisa la suma; al contabilizar sí se exige cuadre).
            if ($permitirCuentasPendientes && $hayRepartoDebeGasto) {
                $avisosPreview[] = [
                    'tipo' => 'warning',
                    'mensaje' => 'Los importes de gasto ('.number_format($totalDebe, 2, ',', '.')
                        .') aún no cuadran con el total del comprobante ('
                        .number_format($totalComprobante, 2, ',', '.')
                        .'). Ajustá las cuentas de gasto hasta que la suma coincida con el neto.',
                ];
            } else {
                throw new RuntimeException(
                    'Los conceptos ('.number_format($totalDebe, 2).') no coinciden con el total del comprobante ('.number_format($totalComprobante, 2).').'
                );
            }
        }

        if ($avisosPreview === []
            && ComprobanteProveedorAsientoCuadreSupport::hayDiferenciaAImputar($diferencia)) {
            $lineasDebe = ComprobanteProveedorAsientoCuadreSupport::absorberCentavosEnDebe(
                $lineasDebe,
                round($totalHaber - $totalDebe, 2),
                $cuentaProvisionId
            );
            $totalDebe = round(array_sum(array_column($lineasDebe, 'importe')), 2);
        }

        if ($tramosDifcambio !== []) {
            $cuentaDcId = ComprobanteProveedorDiferenciaCambioSupport::cuentaDiferenciaCambioId($comprobante);
            $numeroOc = (int) ($comprobante->ordencompras?->numeroordencompra ?? 0);
            foreach ($tramosDifcambio as $tramo) {
                if (! ($tramo['ajusta'] ?? false)) {
                    continue;
                }
                $pesos = round((float) $tramo['importe_pesos'], 2);
                if (abs($pesos) < 0.01) {
                    continue;
                }
                if ($cuentaDcId <= 0) {
                    throw new RuntimeException(
                        'Hay diferencia de cambio contra una recepción de período cerrado pero falta la cuenta '
                        .'532020-001 DIFERENCIAS DE CAMBIO (o la cuenta de dif. de cambio del proveedor).'
                    );
                }
                $lineaDc = [
                    'cuentacontable_id' => $cuentaDcId,
                    'importe' => abs($pesos),
                    'centrocosto_id' => $centrocostoId,
                    'observacion' => 'Dif. cambio OC '.$numeroOc.' COM '.$tramo['recepcion_id'].' FAC '.$comprobante->numerocomprobante,
                    'origen' => 'difcambio',
                    'editable_cuenta' => false,
                    'concepto_ivacompra_id' => 0,
                    'moneda_id' => 1,
                    'cotizacion' => 1.0,
                ];
                if ($pesos > 0) {
                    $lineasHaber[] = $lineaDc;
                } else {
                    $lineasDebe[] = $lineaDc;
                }
            }
        }

        if ($esNotaCredito) {
            [$lineasDebe, $lineasHaber] = [$lineasHaber, $lineasDebe];
        }

        $cuentasPendientes = false;
        foreach (array_merge($lineasDebe, $lineasHaber) as $lineaChk) {
            if ((int) ($lineaChk['cuentacontable_id'] ?? 0) <= 0) {
                $cuentasPendientes = true;
                break;
            }
        }
        if ($cuentasPendientes && ! $permitirCuentasPendientes) {
            throw new RuntimeException(
                'Falta indicar la cuenta contable del neto. '
                .'Complétela en la solapa Asiento contable (comprobante sin OC ni COM de referencia).'
            );
        }

        $tipoAsiento = $this->resolverTipoAsiento();
        $tipoAbrev = (string) ($comprobante->tipotransaccion_compras?->abreviatura ?? 'FAC');
        $numeroOc = (int) ($comprobante->ordencompras?->numeroordencompra ?? 0);

        $payloadAsiento = [
            'empresa_id' => $comprobante->empresa_id,
            'tipoasiento_id' => $tipoAsiento->id,
            'fecha' => ComprobanteProveedorFechaContableSupport::fechaYmd($comprobante),
            'alcance_cierre_contable' => PeriodoContableCierreSupport::ALCANCE_CUENTAS_PAGAR,
            'comprobante_proveedor_id' => $comprobante->id,
            'ordencompra_id' => $comprobante->ordencompra_id,
            'observacion' => ComprobanteProveedorAsientoDescripcionSupport::descripcionAsientoErp($comprobante),
            'tipo' => substr($tipoAbrev, 0, 3),
            'letra' => $comprobante->letra,
            'sucursal' => $comprobante->sucursal,
            'nro' => $comprobante->numerocomprobante,
            'ctav_o_compra' => $numeroOc,
            'sistema_ctav' => 'C',
            'moneda_ids' => [],
            'centrocosto_ids' => [],
            'cuentacontable_ids' => [],
            'debes' => [],
            'haberes' => [],
            'cotizaciones' => [],
            'observaciones' => [],
            'editable_cuentas' => [],
            'editable_importes' => [],
            'concepto_ivacompra_ids' => [],
            'origenes' => [],
        ];

        foreach ($lineasDebe as $linea) {
            $payloadAsiento['cuentacontable_ids'][] = $linea['cuentacontable_id'];
            $payloadAsiento['moneda_ids'][] = (int) ($linea['moneda_id'] ?? $monedaFactura['moneda_id']);
            $payloadAsiento['centrocosto_ids'][] = $linea['centrocosto_id'] ?? $centrocostoId;
            $payloadAsiento['debes'][] = $linea['importe'];
            $payloadAsiento['haberes'][] = 0;
            $payloadAsiento['cotizaciones'][] = (float) ($linea['cotizacion'] ?? $this->cotizacionLineaAsiento($comprobante, $monedaFactura));
            $payloadAsiento['observaciones'][] = $linea['observacion'] ?? '';
            $payloadAsiento['editable_cuentas'][] = ! empty($linea['editable_cuenta']);
            $payloadAsiento['editable_importes'][] = ! empty($linea['editable_importe']);
            $payloadAsiento['concepto_ivacompra_ids'][] = (int) ($linea['concepto_ivacompra_id'] ?? 0);
            $payloadAsiento['origenes'][] = (string) ($linea['origen'] ?? '');
        }

        foreach ($lineasHaber as $linea) {
            $payloadAsiento['cuentacontable_ids'][] = $linea['cuentacontable_id'];
            $payloadAsiento['moneda_ids'][] = (int) ($linea['moneda_id'] ?? $monedaFactura['moneda_id']);
            $payloadAsiento['centrocosto_ids'][] = $linea['centrocosto_id'] ?? $centrocostoId;
            $payloadAsiento['debes'][] = 0;
            $payloadAsiento['haberes'][] = $linea['importe'];
            $payloadAsiento['cotizaciones'][] = (float) ($linea['cotizacion'] ?? $this->cotizacionLineaAsiento($comprobante, $monedaFactura));
            $payloadAsiento['observaciones'][] = $linea['observacion'] ?? '';
            $payloadAsiento['editable_cuentas'][] = ! empty($linea['editable_cuenta']);
            $payloadAsiento['editable_importes'][] = ! empty($linea['editable_importe']);
            $payloadAsiento['concepto_ivacompra_ids'][] = (int) ($linea['concepto_ivacompra_id'] ?? 0);
            $payloadAsiento['origenes'][] = (string) ($linea['origen'] ?? '');
        }

        $totalHaber = round(array_sum(array_column($lineasHaber, 'importe')), 2);

        $mensajesCentro = CuentaCentrocostoHabilitadoSupport::mensajesPayload($payloadAsiento);
        if ($mensajesCentro !== []) {
            $textoCentro = 'No se puede grabar el comprobante. '.implode(' ', $mensajesCentro);
            if (! $permitirCuentasPendientes) {
                throw new \InvalidArgumentException($textoCentro);
            }
            // Vista previa sin OC: el neto todavía no tiene cuenta ni centro.
            // Si se corta acá, la solapa no muestra las líneas y no pueden elegirlos.
            // El guardado sigue rechazando el centro faltante o no habilitado.
            foreach ($mensajesCentro as $mensajeCentro) {
                $avisosPreview[] = [
                    'tipo' => 'centrocosto_no_habilitado',
                    'mensaje' => $mensajeCentro
                        .' Elija el centro en esa línea del preview. Si el neto ya tiene centro, el IVA lo hereda.',
                ];
            }
        }

        return [
            'total_debe' => $totalDebe,
            'total_haber' => $totalHaber,
            'payload_asiento' => $payloadAsiento,
            'cuentas_pendientes' => $cuentasPendientes,
            'permite_reparto_gasto' => $permiteRepartoGasto,
            'neto_imputable_gasto' => $permiteRepartoGasto
                ? ComprobanteProveedorDebeGastoSupport::totalNetoImputable($comprobante)
                : 0.0,
            'tiene_reparto_gasto' => $hayRepartoDebeGasto,
            'avisos' => $avisosPreview,
        ];
    }

    /**
     * Asiento de una NC de reverso contable: cada línea del asiento de la factura origen,
     * con el signo opuesto (misma cuenta, centro, moneda y cotización).
     *
     * No pasa por la validación de matriz cuenta↔centro de costo: son las mismas
     * cuentas y centros con los que se grabó la factura.
     *
     * @return array{
     *     total_debe: float,
     *     total_haber: float,
     *     payload_asiento: array<string, mixed>,
     *     cuentas_pendientes: bool,
     *     permite_reparto_gasto: bool,
     *     neto_imputable_gasto: float,
     *     tiene_reparto_gasto: bool,
     *     avisos: list<array<string, mixed>>
     * }
     */
    private function armarPreviewEspejoReverso(Comprobante_Proveedor $comprobante): array
    {
        $origenId = (int) ComprobanteProveedorReversoAsientoEspejoSupport::origenId($comprobante);
        $origen = Comprobante_Proveedor::query()->find($origenId);
        if (! $origen || (int) ($origen->asiento_id ?? 0) <= 0) {
            throw new RuntimeException(
                'No se encontró el asiento de la factura origen (CP#'.$origenId.') para dar vuelta.'
            );
        }

        $lineas = ComprobanteProveedorReversoAsientoEspejoSupport::lineasEspejoDesdeAsiento(
            (int) $origen->asiento_id
        );
        $armado = ComprobanteProveedorReversoAsientoEspejoSupport::armarCamposPayload($lineas);

        $comprobante->loadMissing(['tipotransaccion_compras', 'ordencompras']);
        $tipoAsiento = $this->resolverTipoAsiento();
        $tipoAbrev = (string) ($comprobante->tipotransaccion_compras?->abreviatura ?? 'NCJ');
        $numeroOc = (int) ($comprobante->ordencompras?->numeroordencompra ?? 0);

        $payloadAsiento = array_merge([
            'empresa_id' => $comprobante->empresa_id,
            'tipoasiento_id' => $tipoAsiento->id,
            'fecha' => ComprobanteProveedorFechaContableSupport::fechaYmd($comprobante),
            'alcance_cierre_contable' => PeriodoContableCierreSupport::ALCANCE_CUENTAS_PAGAR,
            'comprobante_proveedor_id' => $comprobante->id,
            'ordencompra_id' => $comprobante->ordencompra_id,
            'observacion' => ComprobanteProveedorAsientoDescripcionSupport::descripcionAsientoErp($comprobante),
            'tipo' => substr($tipoAbrev, 0, 3),
            'letra' => $comprobante->letra,
            'sucursal' => $comprobante->sucursal,
            'nro' => $comprobante->numerocomprobante,
            'ctav_o_compra' => $numeroOc,
            'sistema_ctav' => 'C',
        ], $armado['campos']);

        return [
            'total_debe' => $armado['total_debe'],
            'total_haber' => $armado['total_haber'],
            'payload_asiento' => $payloadAsiento,
            'cuentas_pendientes' => false,
            'permite_reparto_gasto' => false,
            'neto_imputable_gasto' => 0.0,
            'tiene_reparto_gasto' => false,
            'avisos' => [],
        ];
    }

    /**
     * Vista previa para solapa del formulario (patrón recepción proveedor).
     *
     * @return array{
     *   activo: bool,
     *   error?: string|null,
     *   es_preview?: bool,
     *   total_comprobante?: float,
     *   total_debe?: float,
     *   total_haber?: float,
     *   asiento_id?: int,
     *   numeroasiento?: string,
     *   fecha?: string,
     *   tipo_asiento?: string,
     *   lineas?: list<array<string, mixed>>
     * }
     */
    public function previewParaVista(Comprobante_Proveedor $comprobante): array
    {
        if ((int) ($comprobante->asiento_id ?? 0) > 0) {
            return $this->previewAsientoGrabado($comprobante);
        }

        // Factura nacida en I/E: el asiento vive en el movimiento de caja, no en asiento_id.
        // No regenerar borrador COM (falla con proveedor eventual y muestra avisos falsos).
        if (ComprobanteProveedorIngresoEgresoEdicionSupport::es($comprobante)) {
            return $this->previewAsientoDesdeIngresoEgreso($comprobante);
        }

        if (! \App\Support\Compras\TipotransaccionCompraAsientoSupport::generaDesdeComprobante($comprobante)) {
            return [
                'activo' => false,
                'es_preview' => true,
                'sin_asiento_por_tipo' => true,
                'avisos' => [],
                'lineas' => [],
            ];
        }

        return $this->previewBorrador($comprobante);
    }

    /**
     * Preview regenerable de un contabilizado editable (sin pagos): parte de los conceptos
     * actuales y habilita Prorratear CC / selectores. Al Actualizar se regenera el asiento.
     *
     * @return array<string, mixed>
     */
    public function previewRegenerableParaEdicion(Comprobante_Proveedor $comprobante): array
    {
        if (! \App\Support\Compras\TipotransaccionCompraAsientoSupport::generaDesdeComprobante($comprobante)) {
            return [
                'activo' => false,
                'es_preview' => true,
                'sin_asiento_por_tipo' => true,
                'avisos' => [],
                'lineas' => [],
            ];
        }

        $preview = $this->previewBorrador($comprobante);
        $preview['avisos'] = array_merge(
            $this->previewSupport->avisosFaltantes($comprobante),
            $preview['avisos'] ?? []
        );
        $preview['avisos'][] = [
            'tipo' => 'info',
            'mensaje' => 'Vista previa del asiento que se regenerará al Actualizar. '
                .'Puede usar Prorratear CC o cambiar centros; al guardar se reemplaza el asiento vigente, la cuenta corriente y Anita.',
        ];
        $preview['es_preview'] = true;
        unset($preview['asiento_id'], $preview['numeroasiento']);
        $preview['avisos'] = $this->previewSupport->unicosAvisos(
            $preview['avisos'] ?? [],
            $preview['error'] ?? null
        );

        return $preview;
    }

    /**
     * Vista previa desde el formulario (sin guardar).
     *
     * @return array{
     *   activo: bool,
     *   error?: string|null,
     *   es_preview?: bool,
     *   avisos?: list<array<string, mixed>>,
     *   total_comprobante?: float,
     *   total_debe?: float,
     *   total_haber?: float,
     *   lineas?: list<array<string, mixed>>
     * }
     */
    public function previewDesdeFormulario(Request $request, ?Comprobante_Proveedor $existente = null): array
    {
        try {
            $comprobante = $this->previewSupport->construirDesdeRequest($request, $existente);
        } catch (\RuntimeException $e) {
            return [
                'activo' => true,
                'error' => $e->getMessage(),
                'es_preview' => true,
                'avisos' => [],
                'lineas' => [],
            ];
        }

        // Import Anita con asiento enganchado: devolver el grabado, no un borrador de regeneración.
        if ($existente
            && (int) ($existente->asiento_id ?? 0) > 0
            && (string) ($existente->origen_entrada ?? '') === ComprobanteProveedorOrigenEntrada::ANITA_IMPORT) {
            return $this->previewAsientoGrabado($existente);
        }

        // Origen I/E: asiento del movimiento de caja; no regenerar borrador COM.
        if ($existente && ComprobanteProveedorIngresoEgresoEdicionSupport::es($existente)) {
            return $this->previewAsientoDesdeIngresoEgreso($existente);
        }

        if (! \App\Support\Compras\TipotransaccionCompraAsientoSupport::generaDesdeComprobante($comprobante)) {
            return [
                'activo' => false,
                'es_preview' => true,
                'sin_asiento_por_tipo' => true,
                'avisos' => [],
                'lineas' => [],
            ];
        }

        $preview = $this->previewBorrador($comprobante);
        $preview['avisos'] = array_merge(
            $this->previewSupport->avisosFaltantes($comprobante),
            $preview['avisos'] ?? []
        );

        if ($existente && $existente->estado === ComprobanteProveedorEstados::CONTABILIZADO) {
            $conPagos = ComprobanteProveedorPagoSupport::tienePagosAplicados((int) $existente->id);
            $preview['avisos'][] = [
                'tipo' => 'info',
                'mensaje' => $conPagos
                    ? 'Puede cambiar conceptos, cuentas y centros de costo. El monto total de la factura no se modifica y los pagos siguen aplicados.'
                    : 'Vista previa del asiento que se regenerará al Actualizar '
                        .'(Prorratear CC / centros; NC/ND invierte Debe/Haber).',
            ];
            if ($conPagos) {
                $preview['permite_prorratear_concepto'] = false;
                $preview['reimputacion_con_pagos'] = true;
            }
            // Marcar como preview aunque exista asiento grabado: el HTML no debe confundirse con el asiento vigente.
            $preview['es_preview'] = true;
            unset($preview['asiento_id'], $preview['numeroasiento']);
        }

        $preview['avisos'] = $this->previewSupport->unicosAvisos(
            $preview['avisos'] ?? [],
            $preview['error'] ?? null
        );

        return $preview;
    }

    /**
     * @return array<string, mixed>
     */
    private function previewAsientoGrabado(Comprobante_Proveedor $comprobante): array
    {
        $comprobante->loadMissing([
            'asientos.tipoasientos',
            'asientos.asiento_movimientos.cuentacontables',
            'asientos.asiento_movimientos.centrocostos',
        ]);

        $asiento = $comprobante->asientos;
        if (! $asiento) {
            return [
                'activo' => true,
                'error' => 'El comprobante indica asiento id '.(int) $comprobante->asiento_id.' pero no se encontró en el ERP.',
                'es_preview' => false,
                'avisos' => [],
                'lineas' => [],
            ];
        }

        return $this->previewDesdeAsientoModelo($asiento);
    }

    /**
     * Vista solo lectura del asiento del movimiento de caja (origen I/E).
     *
     * Alcance estricto: solo se llama si origen_entrada = INGRESO_EGRESO.
     * No escribe BD, no toca asientos Anita/COM/grabados por asiento_id,
     * ni el circuito de I/E al editar el movimiento de caja.
     *
     * @return array<string, mixed>
     */
    private function previewAsientoDesdeIngresoEgreso(Comprobante_Proveedor $comprobante): array
    {
        // Guardia: no correr esta presentación fuera del circuito I/E.
        if (! ComprobanteProveedorIngresoEgresoEdicionSupport::es($comprobante)) {
            return [
                'activo' => false,
                'es_preview' => false,
                'avisos' => [],
                'lineas' => [],
            ];
        }

        $asiento = ComprobanteProveedorIngresoEgresoEdicionSupport::asientoDelMovimiento($comprobante);
        if (! $asiento) {
            return [
                'activo' => true,
                'error' => null,
                'es_preview' => false,
                'avisos' => [],
                'lineas' => [],
                'nota_origen' => 'Esta factura se contabilizó con el asiento del movimiento de caja. Todavía no hay asiento vinculado.',
            ];
        }

        $asiento->loadMissing([
            'tipoasientos',
            'asiento_movimientos.cuentacontables',
            'asiento_movimientos.centrocostos',
        ]);

        // Solo esta factura: sus líneas Debe + contrapartida Haber proporcional.
        // No se muestra el resto del movimiento I/E (otras facturas del mismo pago).
        $cpId = (int) ($comprobante->id ?? 0);
        $movimientos = $asiento->asiento_movimientos;
        $deEstaFactura = $movimientos->filter(static function ($mov) use ($cpId) {
            return $cpId > 0 && (int) ($mov->comprobante_proveedor_id ?? 0) === $cpId;
        });

        if ($deEstaFactura->isEmpty()) {
            return [
                'activo' => true,
                'error' => null,
                'es_preview' => false,
                'avisos' => [],
                'asiento_id' => (int) $asiento->id,
                'numeroasiento' => (string) $asiento->numeroasiento,
                'fecha' => optional($asiento->fecha)->format('d/m/Y'),
                'tipo_asiento' => optional($asiento->tipoasientos)->nombre ?? '',
                'total_debe' => 0.0,
                'total_haber' => 0.0,
                'lineas' => [],
                'nota_origen' => 'El asiento del movimiento de caja no tiene líneas vinculadas a esta factura.',
            ];
        }

        $totalFactura = round($deEstaFactura->sum(static fn ($m) => (float) ($m->monto ?? 0)), 2);
        $contrapartidas = $movimientos->filter(static function ($mov) {
            return (int) ($mov->comprobante_proveedor_id ?? 0) <= 0
                && (float) ($mov->monto ?? 0) < 0;
        });

        $lineasExtra = [];
        if ($contrapartidas->isNotEmpty() && abs($totalFactura) > 0.0001) {
            // Una sola línea Haber con el importe de esta factura (cuenta del banco / caja).
            $banco = $contrapartidas->first();
            $banco->loadMissing(['cuentacontables', 'centrocostos']);
            $lineasExtra[] = [
                'cuenta_codigo' => optional($banco->cuentacontables)->codigo ?? '—',
                'cuenta_nombre' => optional($banco->cuentacontables)->nombre ?? '',
                'centrocosto_codigo' => optional($banco->centrocostos)->codigo ?? '',
                'centrocosto_id' => (int) ($banco->centrocosto_id ?? 0),
                'cuentacontable_id' => (int) ($banco->cuentacontable_id ?? 0),
                'debe' => null,
                'haber' => abs($totalFactura),
                'observacion' => trim((string) ($banco->observacion ?? '')).' (parte de esta factura)',
                'origen' => 'grabado',
            ];
        }

        $preview = $this->previewDesdeAsientoModelo($asiento, $deEstaFactura);
        if ($lineasExtra !== []) {
            // Contrapartida primero (como en el asiento real: Haber banco + Débitos).
            $preview['lineas'] = array_merge($lineasExtra, $preview['lineas']);
            $preview['total_haber'] = round(
                (float) ($preview['total_haber'] ?? 0) + abs($totalFactura),
                2
            );
        }
        $preview['avisos'] = [];
        unset($preview['error']);
        $preview['nota_origen'] = 'Líneas de esta factura en el asiento del movimiento de caja (Ingresos y egresos), con contrapartida que cierra.';

        return $preview;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Asiento_Movimiento>|null  $movimientos
     * @return array<string, mixed>
     */
    private function previewDesdeAsientoModelo(Asiento $asiento, $movimientos = null): array
    {
        $movimientos = $movimientos ?? $asiento->asiento_movimientos;
        $lineas = [];
        $totales = ['debe' => 0.0, 'haber' => 0.0];
        foreach ($movimientos as $mov) {
            $monto = (float) ($mov->monto ?? 0);
            $debe = $monto > 0 ? $monto : null;
            $haber = $monto < 0 ? abs($monto) : null;
            if ($debe !== null) {
                $totales['debe'] += $debe;
            }
            if ($haber !== null) {
                $totales['haber'] += $haber;
            }
            $lineas[] = [
                'cuenta_codigo' => optional($mov->cuentacontables)->codigo ?? '—',
                'cuenta_nombre' => optional($mov->cuentacontables)->nombre ?? '',
                'centrocosto_codigo' => optional($mov->centrocostos)->codigo ?? '',
                'centrocosto_id' => (int) ($mov->centrocosto_id ?? 0),
                'cuentacontable_id' => (int) ($mov->cuentacontable_id ?? 0),
                'debe' => $debe,
                'haber' => $haber,
                'observacion' => (string) ($mov->observacion ?? ''),
                'origen' => 'grabado',
            ];
        }

        return [
            'activo' => true,
            'error' => null,
            'es_preview' => false,
            'avisos' => [],
            'asiento_id' => (int) $asiento->id,
            'numeroasiento' => (string) $asiento->numeroasiento,
            'fecha' => optional($asiento->fecha)->format('d/m/Y'),
            'tipo_asiento' => optional($asiento->tipoasientos)->nombre ?? '',
            'total_debe' => round($totales['debe'], 2),
            'total_haber' => round($totales['haber'], 2),
            'lineas' => $lineas,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function previewBorrador(Comprobante_Proveedor $comprobante): array
    {
        try {
            $preview = $this->armarPreview($comprobante, true);
            $lineas = $this->formatearLineasPayload($preview['payload_asiento']);
            $error = null;
            // Sin OC/COM: la cuenta del neto se completa en la solapa; no bloquear el preview.
            // Los avisos ya indican qué renglón falta.

            return [
                'activo' => true,
                'error' => $error,
                'es_preview' => true,
                'avisos' => array_merge(
                    $preview['avisos'] ?? [],
                    array_map(
                        static fn (string $mensaje) => ['tipo' => 'reparto_centros', 'mensaje' => $mensaje],
                        $this->avisosRepartoDeLineas($comprobante, $lineas)
                    )
                ),
                'cuentas_pendientes' => ! empty($preview['cuentas_pendientes']),
                'permite_reparto_gasto' => ! empty($preview['permite_reparto_gasto']),
                'neto_imputable_gasto' => (float) ($preview['neto_imputable_gasto'] ?? 0),
                'tiene_reparto_gasto' => ! empty($preview['tiene_reparto_gasto']),
                'total_comprobante' => round(abs((float) $comprobante->total), 2),
                'total_debe' => $preview['total_debe'],
                'total_haber' => $preview['total_haber'],
                'lineas' => $lineas,
                'permite_editar_cuentas' => true,
            ];
        } catch (\Throwable $e) {
            $msgPreview = $e->getMessage();
            $esAltaVacia = (int) ($comprobante->id ?? 0) === 0
                && abs((float) ($comprobante->total ?? 0)) < 0.0001
                && str_contains($msgPreview, 'No hay conceptos con monto');
            // Alta sin conceptos: ruido esperado si el browser aún dispara preview; no saturar el log.
            if (! $esAltaVacia) {
                Log::info('comprobante_proveedor.asiento_preview_error', [
                    'comprobante_id' => (int) ($comprobante->id ?? 0),
                    'total' => (float) ($comprobante->total ?? 0),
                    'modo_carga' => (string) ($comprobante->modo_carga ?? ''),
                    'ordencompra_id' => (int) ($comprobante->ordencompra_id ?? 0),
                    'conceptos' => ($comprobante->comprobante_proveedor_conceptos ?? collect())
                        ->filter(static fn ($l) => abs((float) ($l->monto ?? 0)) >= 0.0001)
                        ->map(static fn ($l) => [
                            'concepto_id' => (int) ($l->concepto_ivacompra_id ?? 0),
                            'codigo' => (string) ($l->concepto_ivacompras?->codigo ?? ''),
                            'tipo' => (string) ($l->concepto_ivacompras?->tipoconcepto ?? ''),
                            'monto' => (float) ($l->monto ?? 0),
                            'cta' => (int) ($l->cuentacontabledebe_id ?? 0),
                        ])->values()->all(),
                    'debe_gastos' => ($comprobante->comprobante_proveedor_debe_gastos ?? collect())
                        ->map(static fn ($g) => [
                            'cuenta' => (int) ($g->cuentacontable_id ?? 0),
                            'importe' => (float) ($g->importe ?? 0),
                        ])->values()->all(),
                    'error' => $msgPreview,
                ]);
            }

            return [
                'activo' => true,
                'error' => $e->getMessage(),
                'es_preview' => true,
                'total_comprobante' => round(abs((float) $comprobante->total), 2),
                'lineas' => [],
                'permite_editar_cuentas' => false,
                'permite_reparto_gasto' => false,
            ];
        }
    }

    /**
     * Avisos de reparto por centro de costo de un comprobante ya grabado. No bloquean.
     *
     * @return list<string>
     */
    public function avisosRepartoCentros(Comprobante_Proveedor $comprobante): array
    {
        try {
            $lineas = $this->formatearLineasPayload($this->armarPreview($comprobante, true)['payload_asiento']);
        } catch (\Throwable) {
            // Sin asiento armable no se mira el historial; ese error ya lo informa el preview.
            $lineas = [];
        }

        return $this->avisosRepartoDeLineas($comprobante, $lineas);
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     * @return list<string>
     */
    private function avisosRepartoDeLineas(Comprobante_Proveedor $comprobante, array $lineas): array
    {
        try {
            $avisos = ComprobanteProveedorRepartoHistoricoSupport::avisos($comprobante, $lineas);
            $cuentasAvisadas = array_keys($avisos);
            foreach (ComprobanteProveedorConceptoCcRepetidoSupport::avisosComprobante($comprobante) as $repetido) {
                // El del historial ya nombra la cuenta y propone los centros.
                if (! in_array($repetido['cuenta_id'], $cuentasAvisadas, true)) {
                    $avisos[] = $repetido['mensaje'];
                }
            }

            return array_values($avisos);
        } catch (\Throwable $e) {
            // Es un aviso: si la consulta falla, la carga sigue.
            Log::warning('comprobante_proveedor.reparto_centros_error', [
                'comprobante_id' => (int) ($comprobante->id ?? 0),
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    private function formatearLineasPayload(array $payload): array
    {
        $lineas = [];
        $cuentas = $payload['cuentacontable_ids'] ?? [];
        $debes = $payload['debes'] ?? [];
        $haberes = $payload['haberes'] ?? [];
        $centros = $payload['centrocosto_ids'] ?? [];
        $observaciones = $payload['observaciones'] ?? [];
        $editables = $payload['editable_cuentas'] ?? [];
        $editablesImporte = $payload['editable_importes'] ?? [];
        $conceptoIds = $payload['concepto_ivacompra_ids'] ?? [];
        $origenes = $payload['origenes'] ?? [];

        foreach ($cuentas as $i => $cuentaId) {
            $cuentaId = (int) $cuentaId;
            $cuentaCodigo = '—';
            $cuentaNombre = '';
            if ($cuentaId > 0) {
                try {
                    $cuenta = $this->cuentacontableRepository->find($cuentaId);
                    $cuentaCodigo = (string) ($cuenta->codigo ?? '—');
                    $cuentaNombre = (string) ($cuenta->nombre ?? '');
                } catch (\Throwable) {
                    $cuentaCodigo = '#'.$cuentaId;
                    $cuentaNombre = '(cuenta no encontrada)';
                }
            }

            $ccId = (int) ($centros[$i] ?? 0);
            $ccCodigo = '';
            if ($ccId > 0) {
                try {
                    $cc = $this->centrocostoRepository->find($ccId);
                    $ccCodigo = (string) ($cc->codigo ?? '');
                } catch (\Throwable) {
                    $ccCodigo = '#'.$ccId;
                }
            }

            $debe = (float) ($debes[$i] ?? 0);
            $haber = (float) ($haberes[$i] ?? 0);
            $editable = ! empty($editables[$i]);
            $editableImporte = ! empty($editablesImporte[$i]);
            $origen = (string) ($origenes[$i] ?? '');

            $lineas[] = [
                'cuentacontable_id' => $cuentaId,
                'cuenta_codigo' => $cuentaCodigo,
                'cuenta_nombre' => $cuentaNombre,
                'centrocosto_id' => $ccId,
                'centrocosto_codigo' => $ccCodigo,
                'maneja_centrocosto' => $cuentaId > 0
                    && ComprobanteProveedorCentrocostoSupport::cuentaManejaCentrocosto($cuentaId),
                'debe' => $debe > 0 ? $debe : null,
                'haber' => $haber > 0 ? $haber : null,
                'observacion' => (string) ($observaciones[$i] ?? ''),
                'editable_cuenta' => $editable,
                'editable_importe' => $editableImporte,
                'concepto_ivacompra_id' => (int) ($conceptoIds[$i] ?? 0),
                'origen' => $origen,
                'es_debe_gasto' => $origen === 'debe_gasto' || ($editable && $editableImporte),
            ];
        }

        return $lineas;
    }

    /**
     * Asegura concepto_ivacompras en líneas en memoria (preview/form) donde loadMissing
     * no alcanza si la relación quedó en null.
     */
    private function asegurarConceptosIvaCargados(Comprobante_Proveedor $comprobante): void
    {
        $conceptos = $comprobante->comprobante_proveedor_conceptos;
        if ($conceptos === null || $conceptos->isEmpty()) {
            return;
        }

        $idsFaltantes = [];
        foreach ($conceptos as $linea) {
            if ($linea->concepto_ivacompras !== null) {
                continue;
            }
            $id = (int) ($linea->concepto_ivacompra_id ?? 0);
            if ($id > 0) {
                $idsFaltantes[$id] = $id;
            }
        }
        if ($idsFaltantes === []) {
            return;
        }

        $porId = Concepto_Ivacompra::query()
            ->with(['impuestos', 'concepto_ivacompra_empresas'])
            ->whereIn('id', array_values($idsFaltantes))
            ->get()
            ->keyBy('id');

        foreach ($conceptos as $linea) {
            if ($linea->concepto_ivacompras !== null) {
                continue;
            }
            $concepto = $porId->get((int) ($linea->concepto_ivacompra_id ?? 0));
            if ($concepto) {
                $linea->setRelation('concepto_ivacompras', $concepto);
            }
        }
    }

    /**
     * Centros del gasto que el IVA puede seguir.
     * Con varias cuentas (Agregar cuenta) manda ese reparto.
     * Con una sola, el centro cargado en el neto.
     *
     * @param  list<array{cuentacontable_id?:int, importe?:float, centrocosto_id?:int}>  $lineasRepartoGasto
     * @return array<int, float>
     */
    private function pesosGastoParaIva(
        Comprobante_Proveedor $comprobante,
        bool $hayRepartoDebeGasto,
        array $lineasRepartoGasto,
    ): array {
        $pesos = [];
        if ($hayRepartoDebeGasto) {
            foreach ($lineasRepartoGasto as $linea) {
                $this->sumarPesoGasto($pesos, (int) ($linea['centrocosto_id'] ?? 0), (float) ($linea['importe'] ?? 0));
            }

            return $pesos;
        }

        foreach ($comprobante->comprobante_proveedor_conceptos ?? [] as $linea) {
            $concepto = $linea->concepto_ivacompras ?? null;
            $tipo = (string) ($concepto?->tipoconcepto ?? '');
            $codigo = (string) ($concepto?->codigo ?? '');
            if (! ComprobanteProveedorConceptoIvaTipos::esNetoDeGasto($tipo, $codigo)) {
                continue;
            }
            $this->sumarPesoGasto($pesos, (int) ($linea->centrocosto_id ?? 0), (float) ($linea->monto ?? 0));
        }

        return $pesos;
    }

    /**
     * Impuesto interno sin centro: toma el único CC del gasto de la misma cuenta.
     * Si el gasto está abierto en varios centros, no inventa: la UI pide elegir/prorratear.
     *
     * @param  list<array{cuentacontable_id?:int, centrocosto_id?:int, origen?:string}>  $lineasDebe
     */
    private function heredarCentrocostoImpuestoInternoDesdeGasto(array &$lineasDebe): void
    {
        /** @var array<int, array<int, true>> $ccsPorCuenta */
        $ccsPorCuenta = [];
        foreach ($lineasDebe as $linea) {
            $origen = (string) ($linea['origen'] ?? '');
            if (! in_array($origen, ['neto_manual', 'debe_gasto', 'contrato_manual'], true)) {
                continue;
            }
            $cuentaId = (int) ($linea['cuentacontable_id'] ?? 0);
            $ccId = (int) ($linea['centrocosto_id'] ?? 0);
            if ($cuentaId <= 0 || $ccId <= 0) {
                continue;
            }
            $ccsPorCuenta[$cuentaId][$ccId] = true;
        }

        foreach ($lineasDebe as &$linea) {
            if ((string) ($linea['origen'] ?? '') !== 'impuesto_interno') {
                continue;
            }
            if ((int) ($linea['centrocosto_id'] ?? 0) > 0) {
                continue;
            }
            $cuentaId = (int) ($linea['cuentacontable_id'] ?? 0);
            $ccs = array_keys($ccsPorCuenta[$cuentaId] ?? []);
            if (count($ccs) === 1) {
                $linea['centrocosto_id'] = $ccs[0];
            }
        }
        unset($linea);
    }

    /**
     * @param  array<int, float>  $pesos
     */
    private function sumarPesoGasto(array &$pesos, int $centrocostoId, float $importe): void
    {
        if ($centrocostoId <= 0 || abs($importe) < 0.0001) {
            return;
        }
        $pesos[$centrocostoId] = ($pesos[$centrocostoId] ?? 0) + abs($importe);
    }

    private function resolverTipoAsiento(): Tipoasiento
    {
        $tipo = $this->tipoasientoRepository->findPorAbreviatura(
            config('comprobante_proveedor.tipoasiento_abreviatura', 'COM')
        );

        if ($tipo instanceof Tipoasiento) {
            return $tipo;
        }

        return $this->tipoasientoRepository->create([
            'nombre' => 'Compras',
            'abreviatura' => 'COM',
        ]);
    }

    private function resolverCuentaProvision(int $empresaId): int
    {
        return CuentaAutomaticaResolver::resolverIdObligatorio(
            $empresaId,
            CuentaAutomaticaClaves::RECEPCION_PROVISION_FACTURAS,
            'Falta configurar la cuenta de provisión de facturas a recibir para la empresa.',
        );
    }

    /**
     * Importe provisionado por cada COM vinculada, en moneda del comprobante (asiento factura).
     * Cada COM se convierte con su propia cotización: es el valor con el que se provisionó.
     */
    private function totalProvisionRecepcionesVinculadas(Comprobante_Proveedor $comprobante): float
    {
        $vinculos = $comprobante->comprobante_proveedor_recepciones;
        if ($vinculos->isEmpty()) {
            throw new RuntimeException(
                'Modo factura contra recepción: seleccione al menos una recepción COM vinculada.'
            );
        }

        $factura = $this->monedaFactura($comprobante);

        $total = 0.0;
        foreach ($vinculos as $vinculo) {
            $recepcion = $vinculo->recepcion_proveedores;
            if (! $recepcion) {
                throw new RuntimeException('Recepción vinculada inexistente.');
            }

            if (! ComprobanteProveedorComContabilidadSupport::recepcionTieneProvisionContable($recepcion)) {
                continue;
            }

            $preview = $this->recepcionAsientoService->previewAsientoContable($recepcion);
            $importeEnMonedaRecepcion = (float) ($preview['total_debe'] ?? 0);
            $total += ComprobanteProveedorImporteComparacionComSupport::desdeRecepcionAFactura(
                $importeEnMonedaRecepcion,
                (int) ($recepcion->moneda_id ?: 1),
                (float) ($recepcion->cotizacion ?: 0),
                $factura['moneda_id'],
                $factura['cotizacion'],
                $this->fechaDocumento($recepcion->fecha ?? null),
                $factura['fecha'],
            );
        }

        return round($total, 2);
    }

    /**
     * Cotización que se graba en cada línea del asiento (y de ahí en ctamov).
     * En moneda extranjera es la de la factura. En pesos es el dólar del día:
     * el importe de la línea ya está en pesos y no se multiplica por esta tasa.
     *
     * @param  array{moneda_id: int, cotizacion: float, fecha: string, nombre: string}  $monedaFactura
     */
    private function cotizacionLineaAsiento(Comprobante_Proveedor $comprobante, array $monedaFactura): float
    {
        if (ComprobanteProveedorMonedaMotor::esMonedaExtranjera($monedaFactura['moneda_id'])) {
            return $monedaFactura['cotizacion'];
        }

        return ComprobanteProveedorCotizacionSupport::cotizacionParaGrabar(
            $monedaFactura['moneda_id'],
            $comprobante->cotizacion,
            $monedaFactura['fecha'],
        );
    }

    /**
     * Moneda de la factura: la que manda en todo el asiento.
     *
     * @return array{moneda_id: int, cotizacion: float, fecha: string, nombre: string}
     */
    private function monedaFactura(Comprobante_Proveedor $comprobante): array
    {
        $comprobante->loadMissing('monedas');

        $monedaId = ComprobanteProveedorMonedaMotor::normalizarMonedaId($comprobante->moneda_id);
        $fecha = $this->fechaDocumento($comprobante->fechacomprobante ?? null);

        return [
            'moneda_id' => $monedaId,
            'cotizacion' => ComprobanteProveedorMonedaMotor::cotizacionValida(
                $monedaId,
                $comprobante->cotizacion,
                $fecha,
                'la factura del proveedor',
            ),
            'fecha' => $fecha,
            'nombre' => (string) ($comprobante->monedas?->nombre ?? ''),
        ];
    }

    private function fechaDocumento(mixed $fecha): string
    {
        if ($fecha instanceof \DateTimeInterface) {
            return $fecha->format('Y-m-d');
        }

        $texto = trim((string) $fecha);

        return $texto !== '' ? substr($texto, 0, 10) : now()->format('Y-m-d');
    }

    /**
     * Escala de cotización en juego entre la factura y sus COM: sirve para detectar
     * importes cargados en otra moneda (ver ComprobanteProveedorMonedaMotor).
     */
    private function cotizacionEscala(Comprobante_Proveedor $comprobante, float $cotizacionFactura): float
    {
        $escala = $cotizacionFactura;

        foreach ($comprobante->comprobante_proveedor_recepciones as $vinculo) {
            $recepcion = $vinculo->recepcion_proveedores;
            if (! $recepcion) {
                continue;
            }

            $escala = max($escala, (float) ($recepcion->cotizacion ?: 0));
        }

        return $escala;
    }

    /**
     * Distribuye el excedente de neto (factura &gt; COM) en las cuentas de compra de artículos, prorrateado.
     *
     * @return list<array{cuentacontable_id:int, importe:float, centrocosto_id:int, observacion:string}>
     */
    private function lineasDebeDiferenciaArticulosProrrateada(
        Comprobante_Proveedor $comprobante,
        float $importeADistribuir,
        int $centrocostoDefault,
    ): array {
        $importeADistribuir = round($importeADistribuir, 2);
        if ($importeADistribuir <= 0) {
            return [];
        }

        /** @var array<string, array{cuentacontable_id:int, centrocosto_id:int, importe:float}> $agrupado */
        $agrupado = [];
        $factura = $this->monedaFactura($comprobante);

        foreach ($comprobante->comprobante_proveedor_recepciones as $vinculo) {
            $recepcion = $vinculo->recepcion_proveedores;
            if (! $recepcion) {
                continue;
            }

            $monedaRecepcionId = (int) ($recepcion->moneda_id ?: 1);
            $cotizacionRecepcion = (float) ($recepcion->cotizacion ?: 0);
            $fechaRecepcion = $this->fechaDocumento($recepcion->fecha ?? null);

            foreach ($this->recepcionAsientoService->lineasDebeArticulosAgrupadas($recepcion) as $linea) {
                $ccId = (int) ($linea['centrocosto_id'] ?? 0);
                $clave = (int) $linea['cuentacontable_id'].'|'.$ccId;

                if (! isset($agrupado[$clave])) {
                    $agrupado[$clave] = [
                        'cuentacontable_id' => (int) $linea['cuentacontable_id'],
                        'centrocosto_id' => $ccId,
                        'importe' => 0.0,
                    ];
                }

                // Base de prorrateo en moneda factura (ME×cot si COM en dólares y factura en pesos).
                $agrupado[$clave]['importe'] += ComprobanteProveedorImporteComparacionComSupport::desdeRecepcionAFactura(
                    (float) $linea['importe'],
                    $monedaRecepcionId,
                    $cotizacionRecepcion,
                    $factura['moneda_id'],
                    $factura['cotizacion'],
                    $fechaRecepcion,
                    $factura['fecha'],
                );
            }
        }

        if ($agrupado === []) {
            throw new RuntimeException(
                'No se pudieron obtener cuentas de artículos de las recepciones COM para prorratear la diferencia.'
            );
        }

        $totalBase = round(array_sum(array_column($agrupado, 'importe')), 2);
        if ($totalBase <= 0) {
            throw new RuntimeException(
                'Las recepciones COM vinculadas no tienen importe base para prorratear la diferencia de la factura.'
            );
        }

        $lineas = [];
        $asignado = 0.0;
        $items = array_values($agrupado);
        $ultimoIndice = count($items) - 1;

        foreach ($items as $i => $row) {
            if ($i === $ultimoIndice) {
                $importe = round($importeADistribuir - $asignado, 2);
            } else {
                $importe = round($importeADistribuir * ($row['importe'] / $totalBase), 2);
                $asignado += $importe;
            }

            if ($importe <= 0) {
                continue;
            }

            $lineas[] = [
                'cuentacontable_id' => $row['cuentacontable_id'],
                'importe' => $importe,
                'centrocosto_id' => $row['centrocosto_id'] > 0 ? $row['centrocosto_id'] : $centrocostoDefault,
                'observacion' => 'Diferencia factura vs COM (prorrateo artículos)',
            ];
        }

        return $lineas;
    }
}
