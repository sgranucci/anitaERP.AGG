<?php

namespace App\Services\Stock;

use App\ApiAnita;
use App\Models\Compras\Ordencompra;
use App\Models\Configuracion\Moneda;
use App\Support\Compras\AnticipoFacturaSinOcAnitaSupport;
use App\Support\Compras\AnticipoProrrateoComSupport;
use App\Support\Compras\ComprobanteProveedorAnticipoPctSupport;
use App\Support\Compras\ComprobanteProveedorEstados;
use App\Support\Compras\ComprobanteProveedorFlujoOcComFacSupport;
use App\Support\Compras\OrdencompraAplicpedAnitaSupport;
use App\Models\Contable\Asiento;
use App\Models\Contable\Asiento_Movimiento;
use App\Models\Contable\Tipoasiento;
use App\Models\Stock\Articulo;
use App\Models\Stock\Recepcion_Proveedor;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Repositories\Contable\Asiento_MovimientoRepositoryInterface;
use App\Repositories\Contable\AsientoRepositoryInterface;
use App\Repositories\Contable\CentrocostoRepositoryInterface;
use App\Repositories\Contable\CuentacontableRepositoryInterface;
use App\Repositories\Contable\TipoasientoRepositoryInterface;
use App\Support\Compras\ComprobanteProveedorComContabilidadSupport;
use App\Support\Contable\Anita\AnitaSubdiarioMayorSupport;
use App\Support\Contable\CuentaAutomaticaClaves;
use App\Support\Contable\CuentaAutomaticaResolver;
use App\Support\Stock\RecepcionProveedorAnitaClaveSupport;
use App\Support\Stock\RecepcionProveedorAsientoAuditoriaSupport;
use App\Support\Stock\RecepcionProveedorAsientoDescripcionSupport;
use App\Support\Stock\RecepcionProveedorConversionSupport;
use App\Support\Stock\RecepcionProveedorCtamovAuditoriaAnitaSupport;
use App\Support\Stock\RecepcionProveedorCtamovCuadreSupport;
use App\Support\Stock\RecepcionProveedorCuadreContableSupport;
use App\Support\Stock\RecepcionProveedorImpuestoInternoSupport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RecepcionProveedorAsientoService
{
    public function __construct(
        private readonly AsientoRepositoryInterface $asientoRepository,
        private readonly Asiento_MovimientoRepositoryInterface $asientoMovimientoRepository,
        private readonly CuentacontableRepositoryInterface $cuentacontableRepository,
        private readonly CentrocostoRepositoryInterface $centrocostoRepository,
        private readonly TipoasientoRepositoryInterface $tipoasientoRepository,
        private readonly EmpresaRepositoryInterface $empresaRepository,
    ) {}

    public function debeGenerarAsiento(int $empresaId): bool
    {
        return ComprobanteProveedorComContabilidadSupport::generaAsientoCom($empresaId);
    }

    /**
     * Recepción solo administrativa (cierre OC, etc.): Σ(cant × precio) ≈ 0 → sin asiento COM.
     */
    public function recepcionSinImporteContable(Recepcion_Proveedor $recepcion): bool
    {
        $recepcion->loadMissing(['recepcion_proveedor_articulos']);
        $cotizacionRecepcion = (float) ($recepcion->cotizacion ?: 1);

        return RecepcionProveedorCuadreContableSupport::importeContableEsCero(
            $this->totalRecepcionContable($recepcion, $cotizacionRecepcion)
        );
    }

    /**
     * Valida el cuadre recepción ↔ contabilidad sin grabar (falla rápido antes de stock/asiento).
     */
    public function assertCuadreRecepcion(Recepcion_Proveedor $recepcion): void
    {
        if (! $this->debeGenerarAsiento((int) $recepcion->empresa_id)) {
            return;
        }

        if ($this->recepcionSinImporteContable($recepcion)) {
            return;
        }

        $this->assertOcAnticipadaConFacturaAnticipadaCargada($recepcion);

        $preview = $this->armarPreviewAsiento($recepcion);
        RecepcionProveedorCuadreContableSupport::assertPreview($preview);
    }

    /**
     * OC anticipada: no confirmar COM si el legajo no tiene ninguna factura anticipada contabilizada.
     * No mira saldo de anticipos: varias COM son válidas; si el anticipo ya se consumió,
     * el remanente de la recepción sigue yendo a provisión (armarHaberAnticipada).
     * Una FA en borrador o pendiente de aprobación no cuenta: todavía no debitó anticipos.
     */
    public function assertOcAnticipadaConFacturaAnticipadaCargada(Recepcion_Proveedor $recepcion): void
    {
        $recepcion->loadMissing(['ordencompras']);
        $oc = $recepcion->ordencompras;
        if ($oc === null || ! ComprobanteProveedorFlujoOcComFacSupport::esOcAnticipada($oc)) {
            return;
        }

        if ($recepcion->tipo === Recepcion_Proveedor::TIPO_DEVOLUCION) {
            return;
        }

        $ocId = (int) $oc->id;
        $nroOc = (int) ($oc->numeroordencompra ?? 0);
        if ($ocId <= 0) {
            return;
        }

        $anticipadas = ComprobanteProveedorAnticipoPctSupport::otrasAnticipadasSinCom($ocId);
        foreach ($anticipadas as $fa) {
            if (strtoupper(trim($fa['estado'])) === ComprobanteProveedorEstados::CONTABILIZADO) {
                return;
            }
        }

        if (OrdencompraAplicpedAnitaSupport::tieneFacturaAnticipada($nroOc)) {
            return;
        }

        if ($anticipadas !== []) {
            throw new \RuntimeException(
                "OC anticipada #{$nroOc}: la factura anticipada del legajo todavía no está contabilizada. "
                .'Contabilícela antes de confirmar la recepción.'
            );
        }

        throw new \RuntimeException(
            "OC anticipada #{$nroOc}: no hay factura anticipada cargada en el legajo. "
            .'Cargue y contabilice la factura anticipada antes de confirmar la recepción.'
        );
    }

    /**
     * Genera asiento contable coherente con el valor de la recepción (sin IVA).
     */
    public function generarAsiento(Recepcion_Proveedor $recepcion): ?int
    {
        if (! $this->debeGenerarAsiento((int) $recepcion->empresa_id)) {
            return null;
        }

        if ($this->recepcionSinImporteContable($recepcion)) {
            return null;
        }

        $this->assertOcAnticipadaConFacturaAnticipadaCargada($recepcion);
        $this->prepararContabilidadAntesDeGenerar($recepcion);

        $preview = $this->armarPreviewAsiento($recepcion);
        RecepcionProveedorCuadreContableSupport::assertPreview($preview);

        // ERP primero; ctamov se escribe una sola vez en sincronizarCtamovAnitaRecepcion (evita doble insert).
        $payloadAsiento = array_merge($preview['payload_asiento'], ['omitir_anita' => true]);
        $asiento = $this->asientoRepository->create($payloadAsiento);
        if ($asiento === 'Error' || ! $asiento) {
            throw new \RuntimeException('Error al grabar asiento contable en Anita.');
        }

        $asientoId = (int) $asiento->id;
        $this->asientoMovimientoRepository->create($payloadAsiento, $asientoId);

        RecepcionProveedorCuadreContableSupport::assertPersistido(
            $asientoId,
            $preview,
            $this->asientoMovimientoRepository
        );

        return $asientoId;
    }

    public function anularAsiento(Recepcion_Proveedor $recepcion): void
    {
        $this->revertirTodosAsientosDeRecepcion($recepcion);
    }

    /**
     * Antes de grabar: sin ctamov COM previo ni asientos ERP huérfanos de intentos fallidos.
     */
    public function prepararContabilidadAntesDeGenerar(Recepcion_Proveedor $recepcion): void
    {
        $this->eliminarCtamovAnitaPorComRecepcion($recepcion);
        $this->eliminarAsientosHuerfanosDeRecepcion((int) $recepcion->id, null);
    }

    /**
     * Rollback de confirmación: borra todos los asientos ERP (y ctamov por nro) de la recepción.
     */
    public function revertirTodosAsientosDeRecepcion(Recepcion_Proveedor $recepcion): void
    {
        $this->eliminarCtamovAnitaPorComRecepcion($recepcion);

        $asientos = Asiento::query()
            ->where('recepcionproveedor_id', (int) $recepcion->id)
            ->orderBy('id')
            ->get(['id', 'numeroasiento']);

        // La FK recepcion_proveedor.asiento_id es RESTRICT. Desvincular antes:
        // AsientoObserver borra primero los movimientos y, si la cabecera sigue
        // referenciada, MySQL rechaza el delete y deja un asiento vacío (COM 166308).
        $asientoIds = $asientos->pluck('id')->map(static fn ($id) => (int) $id)->all();
        if ($asientoIds !== []) {
            Recepcion_Proveedor::query()
                ->whereKey((int) $recepcion->id)
                ->whereIn('asiento_id', $asientoIds)
                ->update(['asiento_id' => null]);
            $recepcion->asiento_id = null;
        }

        foreach ($asientos as $asiento) {
            try {
                $this->asientoRepository->delete((int) $asiento->id);
            } catch (\Throwable $e) {
                Log::warning('RecepcionProveedorAsiento: no se pudo eliminar asiento en rollback', [
                    'recepcion_id' => (int) $recepcion->id,
                    'asiento_id' => (int) $asiento->id,
                    'numeroasiento' => (string) ($asiento->numeroasiento ?? ''),
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Tras confirmación OK: conservar solo el asiento vigente.
     *
     * @return list<int> ids eliminados
     */
    public function eliminarAsientosHuerfanosDeRecepcion(int $recepcionId, ?int $conservarAsientoId = null): array
    {
        if ($recepcionId <= 0) {
            return [];
        }

        $query = Asiento::query()
            ->where('recepcionproveedor_id', $recepcionId)
            ->orderBy('id');

        if ($conservarAsientoId !== null && $conservarAsientoId > 0) {
            $query->where('id', '!=', $conservarAsientoId);
        }

        $eliminados = [];
        foreach ($query->get(['id', 'numeroasiento']) as $asiento) {
            try {
                $this->asientoRepository->delete((int) $asiento->id);
                $eliminados[] = (int) $asiento->id;
            } catch (\Throwable $e) {
                Log::warning('RecepcionProveedorAsiento: no se pudo eliminar asiento huérfano', [
                    'recepcion_id' => $recepcionId,
                    'asiento_id' => (int) $asiento->id,
                    'conservar_asiento_id' => $conservarAsientoId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($eliminados !== []) {
            Log::info('RecepcionProveedorAsiento: asientos huérfanos eliminados', [
                'recepcion_id' => $recepcionId,
                'conservar_asiento_id' => $conservarAsientoId,
                'asiento_ids' => $eliminados,
            ]);
        }

        return $eliminados;
    }

    private function eliminarCtamovAnitaPorComRecepcion(Recepcion_Proveedor $recepcion): void
    {
        $recepcion->loadMissing('empresas');
        $clave = RecepcionProveedorAnitaClaveSupport::resolver($recepcion);

        $this->asientoRepository->eliminarCtamovAnitaPorComprobante(
            (int) $recepcion->empresa_id,
            (string) $clave['tipo'],
            (string) $clave['letra'],
            (int) $clave['sucursal'],
            (int) $clave['nro'],
        );
    }

    /**
     * Preview contable (Σ cantidad × precio de línea; precio ya neto de descuentos OC al precargar).
     *
     * @return array{
     *   total_recepcion: float,
     *   total_debe: float,
     *   total_haber: float,
     *   numerorecepcion: string,
     *   payload_asiento: array<string, mixed>
     * }
     */
    public function previewAsientoContable(Recepcion_Proveedor $recepcion): array
    {
        return $this->armarPreviewAsiento($recepcion);
    }

    /**
     * Líneas DEBE por cuenta de compra de artículos (agrupadas por cuenta + CC), coherente con el asiento COM.
     *
     * @return list<array{cuentacontable_id:int, importe:float, centrocosto_id?:int}>
     */
    public function lineasDebeArticulosAgrupadas(Recepcion_Proveedor $recepcion): array
    {
        $recepcion->loadMissing(['recepcion_proveedor_articulos.articulos.articulo_cuentacontables']);
        $cotizacionRecepcion = (float) ($recepcion->cotizacion ?: 1);

        return $this->armarLineasDebeArticulos($recepcion, $cotizacionRecepcion);
    }

    /**
     * Regraba movimientos del asiento existente para cuadrar con Σ(cant × precio) de la recepción.
     *
     * @param  bool  $omitirCierreContable  Reparaciones operativas (comando) cuando el período ya cerró.
     */
    public function recuadrarAsientoExistente(Recepcion_Proveedor $recepcion, bool $omitirCierreContable = false): void
    {
        $asientoId = (int) ($recepcion->asiento_id ?? 0);
        if ($asientoId <= 0) {
            throw new \RuntimeException('La recepción no tiene asiento contable asociado.');
        }

        if (! $this->debeGenerarAsiento((int) $recepcion->empresa_id)) {
            return;
        }

        if ($this->recepcionSinImporteContable($recepcion)) {
            throw new \RuntimeException(
                'La recepción no tiene importe contable; no corresponde recuadrar un asiento COM.'
            );
        }

        $preview = $this->armarPreviewAsiento($recepcion);
        RecepcionProveedorCuadreContableSupport::assertPreview($preview);

        $this->asientoMovimientoRepository->update($preview['payload_asiento'], $asientoId);

        RecepcionProveedorCuadreContableSupport::assertPersistido(
            $asientoId,
            $preview,
            $this->asientoMovimientoRepository
        );

        $this->sincronizarCtamovAnitaRecepcion($recepcion, $preview, $omitirCierreContable);
    }

    /**
     * Actualiza la cotización de las líneas que tenían la tasa anterior y replica ctamov.
     * No rearma el asiento: un recuadre vuelve a elegir anticipo o provisión según el saldo
     * de Anita y pisa una imputación ya corregida (COM 167828, OC 223891).
     */
    public function actualizarCotizacionAsientoExistente(
        Recepcion_Proveedor $recepcion,
        float $cotizacionAnterior,
        float $nuevaCotizacion,
    ): void {
        $asientoId = (int) ($recepcion->asiento_id ?? 0);
        if ($asientoId <= 0) {
            throw new \RuntimeException('La recepción no tiene asiento contable asociado.');
        }

        if (! $this->debeGenerarAsiento((int) $recepcion->empresa_id)) {
            return;
        }

        $nuevaCotizacion = round($nuevaCotizacion, 6);
        $actualizadas = 0;
        $movimientos = Asiento_Movimiento::query()
            ->where('asiento_id', $asientoId)
            ->orderBy('id')
            ->get();

        foreach ($movimientos as $movimiento) {
            $cotizacionLinea = round((float) ($movimiento->cotizacion ?: 0), 6);
            if (abs($cotizacionLinea - round($cotizacionAnterior, 6)) >= 0.0005) {
                continue;
            }

            $movimiento->cotizacion = $nuevaCotizacion;
            $movimiento->save();
            $actualizadas++;
        }

        if ($actualizadas === 0) {
            throw new \RuntimeException(
                'El asiento '.$asientoId.' no tiene líneas con la cotización anterior de la recepción.'
            );
        }

        $recepcion->unsetRelation('asientos');
        $recepcion->load(['asientos.asiento_movimientos']);
        $totales = RecepcionProveedorCuadreContableSupport::totalesDesdeMovimientos(
            $recepcion->asientos?->asiento_movimientos ?? collect()
        );

        $this->sincronizarCtamovAnitaRecepcion($recepcion, [
            'total_debe' => round((float) ($totales['debe'] ?? 0), 2),
            'total_haber' => round((float) ($totales['haber'] ?? 0), 2),
        ]);
    }

    /**
     * Empuja a Anita contab.ctamov el asiento de la recepción (delete + insert por numeroasiento).
     *
     * @param  array{payload_asiento: array<string, mixed>}|null  $preview
     * @param  bool  $omitirCierreContable  Solo para comandos de reparación en período cerrado.
     */
    public function sincronizarCtamovAnitaRecepcion(
        Recepcion_Proveedor $recepcion,
        ?array $preview = null,
        bool $omitirCierreContable = false,
    ): void {
        if (! $this->debeGenerarAsiento((int) $recepcion->empresa_id)) {
            return;
        }

        if ($this->recepcionSinImporteContable($recepcion)) {
            return;
        }

        $asientoId = (int) ($recepcion->asiento_id ?? 0);
        if ($asientoId <= 0) {
            throw new \RuntimeException('La recepción no tiene asiento contable asociado.');
        }

        // Tras recuadrar, asiento_movimientos en memoria puede estar stale (2 líneas
        // vs las 3 ya persistidas). Recargar siempre, no loadMissing.
        $recepcion->unsetRelation('asientos');
        $recepcion->load(['asientos.asiento_movimientos.monedas', 'ordencompras']);
        $asiento = $recepcion->asientos;
        if (! $asiento) {
            throw new \RuntimeException('No se encontró el asiento id '.$asientoId.' de la recepción.');
        }

        // Fuente de verdad = asiento ERP persistido (no el preview): evita que CC/cuentas
        // del preview desalineen ctamov vs movimientos ya grabados y fallen el assert.
        $clave = RecepcionProveedorAnitaClaveSupport::resolver($recepcion);
        $payload = $this->asientoRepository->armarPayloadAnitaDesdeModelo($asiento);

        $fechaAsiento = $asiento->fecha;
        if ($fechaAsiento instanceof \DateTimeInterface) {
            $fechaAsiento = $fechaAsiento->format('Y-m-d');
        } else {
            $fechaAsiento = \Carbon\Carbon::parse((string) $fechaAsiento)->format('Y-m-d');
        }

        $dataAnita = array_merge($payload, [
            'numeroasiento' => $asiento->numeroasiento,
            'empresa_id' => (int) $asiento->empresa_id,
            'tipoasiento_id' => (int) $asiento->tipoasiento_id,
            'fecha' => $fechaAsiento,
            'recepcionproveedor_id' => (int) $recepcion->id,
            'tipo' => $clave['tipo'],
            'letra' => $clave['letra'],
            'sucursal' => $clave['sucursal'],
            'nro' => $clave['nro'],
            'sistema_ctav' => 'C',
            'ctav_o_compra' => (int) ($recepcion->ordencompras->numeroordencompra
                ?? $payload['ctav_o_compra']
                ?? 0),
        ]);

        if ($omitirCierreContable) {
            $dataAnita['omitir_validacion'] = true;
        }

        $this->eliminarCtamovAnitaPorComRecepcion($recepcion);
        $this->asientoRepository->sincronizarCtamovAnita($dataAnita);
        $this->assertCtamovCuadraTrasSync($recepcion, $preview);
    }

    /**
     * Si Anita editó el asiento después del alta, no se reescribe ctamov:
     * se copian cuentas/CC/DH al ERP cuando los montos coinciden.
     *
     * @return 'anita_desde_erp'|'erp_desde_anita'
     */
    public function reconciliarCtamovConErp(
        Recepcion_Proveedor $recepcion,
        ?array $preview = null,
        bool $omitirCierreContable = false,
    ): string {
        $filas = RecepcionProveedorAsientoAuditoriaSupport::lineasCtamovPorCom($recepcion);
        if ($filas === [] || ! RecepcionProveedorCtamovAuditoriaAnitaSupport::fueModificadoTrasAlta($filas)) {
            $this->sincronizarCtamovAnitaRecepcion($recepcion, $preview, $omitirCierreContable);

            return 'anita_desde_erp';
        }

        $recepcion->unsetRelation('asientos');
        $recepcion->load(['asientos.asiento_movimientos']);
        $movimientos = $recepcion->asientos?->asiento_movimientos ?? collect();
        $totalesErp = RecepcionProveedorCuadreContableSupport::totalesDesdeMovimientos($movimientos);
        $totalesAnita = RecepcionProveedorAsientoAuditoriaSupport::totalesDesdeCtamov($filas);
        $tol = max(0.0, (float) config(
            'recepcion_proveedor.auditoria_asientos_com_diaria.tolerancia',
            RecepcionProveedorCuadreContableSupport::tolerancia()
        ));

        $resumen = RecepcionProveedorCtamovAuditoriaAnitaSupport::resumenModificacion($filas);
        if (! RecepcionProveedorCtamovAuditoriaAnitaSupport::montosCoinciden(
            (float) ($totalesErp['debe'] ?? 0),
            (float) ($totalesErp['haber'] ?? 0),
            (float) ($totalesAnita['debe'] ?? 0),
            (float) ($totalesAnita['haber'] ?? 0),
            $tol,
        )) {
            throw new \RuntimeException(
                'ctamov COM '.(int) $recepcion->numerorecepcion
                .' fue modificado en Anita ('.$resumen.') con importes distintos al ERP.'
                .' No se reescribe Anita; revisar a mano.'
            );
        }

        $this->aplicarCtamovAnitaAlAsientoErp($recepcion, $filas);
        Log::info('recepcion_proveedor.ctamov.erp_desde_anita', [
            'recepcion_id' => (int) $recepcion->id,
            'com' => (int) $recepcion->numerorecepcion,
            'modificacion_anita' => $resumen,
        ]);

        return 'erp_desde_anita';
    }

    /**
     * Reemplaza movimientos del asiento ERP con las líneas actuales de ctamov (sin tocar Anita).
     *
     * @param  list<array<string, mixed>>  $filasCtamov
     */
    public function aplicarCtamovAnitaAlAsientoErp(Recepcion_Proveedor $recepcion, array $filasCtamov): void
    {
        $asientoId = (int) ($recepcion->asiento_id ?? 0);
        if ($asientoId <= 0) {
            throw new \RuntimeException('La recepción no tiene asiento contable asociado.');
        }

        $recepcion->loadMissing(['empresas', 'asientos.asiento_movimientos']);
        $empresaId = (int) $recepcion->empresa_id;
        $observacionDefault = (string) ($recepcion->asientos?->asiento_movimientos->first()?->observacion ?? '');

        $plan = [];
        foreach ($filasCtamov as $fila) {
            $importe = round((float) ($fila['ctav_importe'] ?? 0), 2);
            if ($importe <= 0) {
                continue;
            }

            $codigoCuenta = trim((string) ($fila['ctav_cuenta'] ?? ''));
            $cuenta = $this->cuentacontableRepository->findPorCodigo($empresaId, $codigoCuenta);
            if ($cuenta === null) {
                throw new \RuntimeException(
                    'No se encontró en el ERP la cuenta '.$codigoCuenta
                    .' (empresa '.$empresaId.') para copiar ctamov COM '.(int) $recepcion->numerorecepcion.'.'
                );
            }

            $dh = strtoupper(trim((string) ($fila['ctav_d_h'] ?? 'D')));
            $monto = $dh === 'H' ? -abs($importe) : abs($importe);

            $codigoCc = (int) ($fila['ctav_ccosto'] ?? 0);
            $centrocostoId = null;
            if ($codigoCc > 0) {
                $cc = $this->centrocostoRepository->findPorCodigo($codigoCc);
                $centrocostoId = $cc !== null ? (int) $cc->id : null;
            }

            $codigoMon = trim((string) ($fila['ctav_cod_mon'] ?? '1'));
            $moneda = Moneda::query()->where('codigo', $codigoMon)->first()
                ?? Moneda::query()->orderBy('id')->first();

            $plan[] = [
                'cuentacontable_id' => (int) $cuenta->id,
                'centrocosto_id' => $centrocostoId,
                'monto' => $monto,
                'moneda_id' => (int) ($moneda->id ?? 1),
                'cotizacion' => round((float) ($fila['ctav_cotizacion'] ?? 1), 4),
                'observacion' => $observacionDefault,
            ];
        }

        if ($plan === []) {
            throw new \RuntimeException(
                'ctamov COM '.(int) $recepcion->numerorecepcion.' no tiene líneas con importe para copiar al ERP.'
            );
        }

        DB::transaction(function () use ($asientoId, $plan): void {
            Asiento_Movimiento::query()
                ->where('asiento_id', $asientoId)
                ->get()
                ->each(fn (Asiento_Movimiento $movimiento) => $movimiento->delete());

            foreach ($plan as $mov) {
                Asiento_Movimiento::query()->create([
                    'asiento_id' => $asientoId,
                    'cuentacontable_id' => $mov['cuentacontable_id'],
                    'centrocosto_id' => $mov['centrocosto_id'],
                    'monto' => $mov['monto'],
                    'moneda_id' => $mov['moneda_id'],
                    'cotizacion' => $mov['cotizacion'],
                    'observacion' => $mov['observacion'],
                ]);
            }
        });

        $recepcion->unsetRelation('asientos');
    }

    /**
     * Lee ctamov Anita tras sync y falla si no cuadra con el asiento ERP / preview.
     *
     * @param  array{total_debe?: float, payload_asiento?: array<string, mixed>}  $preview
     */
    public function assertCtamovCuadraTrasSync(Recepcion_Proveedor $recepcion, ?array $preview = null): void
    {
        // load (no loadMissing): tras recuadrar, los movimientos en memoria pueden estar stale.
        $recepcion->unsetRelation('asientos');
        $recepcion->load([
            'empresas',
            'asientos.asiento_movimientos.cuentacontables',
            'asientos.asiento_movimientos.centrocostos',
            'asientos.asiento_movimientos.monedas',
        ]);

        $preview ??= $this->armarPreviewAsiento($recepcion);
        $debeEsperado = round((float) ($preview['total_debe'] ?? 0), 2);
        $tol = max(0.0, (float) config(
            'recepcion_proveedor.auditoria_asientos_com_diaria.tolerancia',
            RecepcionProveedorCuadreContableSupport::tolerancia()
        ));

        $movimientos = $recepcion->asientos?->asiento_movimientos ?? collect();
        $eval = RecepcionProveedorCtamovCuadreSupport::evaluarContraErp(
            $recepcion,
            $movimientos,
            $debeEsperado,
            $tol,
        );

        if ($eval['requiere_reparacion'] ?? false) {
            throw new \RuntimeException(
                'ctamov Anita no cuadra tras sync COM '.(int) $recepcion->numerorecepcion
                .': '.implode(' ', $eval['motivos'] ?? [])
            );
        }
    }

    /**
     * Vista previa del asiento (borrador) o datos del asiento ya grabado.
     *
     * @return array{
     *   activo: bool,
     *   error?: string|null,
     *   es_preview?: bool,
     *   total_recepcion?: float,
     *   total_debe?: float,
     *   total_haber?: float,
     *   lineas?: list<array<string, mixed>>
     * }
     */
    public function previewParaVista(Recepcion_Proveedor $recepcion): array
    {
        if (! $this->debeGenerarAsiento((int) $recepcion->empresa_id)) {
            return ['activo' => false];
        }

        if ($this->recepcionSinImporteContable($recepcion)) {
            return [
                'activo' => true,
                'error' => null,
                'sin_asiento' => true,
                'mensaje' => 'Recepción sin importe contable (p. ej. solo cierre de líneas OC): no se generará asiento COM.',
                'es_preview' => true,
                'total_recepcion' => 0.0,
                'total_debe' => 0.0,
                'total_haber' => 0.0,
                'lineas' => [],
            ];
        }

        if ((int) ($recepcion->asiento_id ?? 0) > 0) {
            $recepcion->loadMissing([
                'asientos.tipoasientos',
                'asientos.asiento_movimientos.cuentacontables',
                'asientos.asiento_movimientos.centrocostos',
                'asientos.asiento_movimientos.monedas',
            ]);

            $asiento = $recepcion->asientos;
            if (! $asiento) {
                return [
                    'activo' => true,
                    'error' => 'La recepción indica asiento id '.(int) $recepcion->asiento_id.' pero no se encontró en el ERP.',
                    'es_preview' => false,
                    'lineas' => [],
                ];
            }

            $lineas = [];
            $totales = ['debe' => 0.0, 'haber' => 0.0];
            foreach ($asiento->asiento_movimientos as $mov) {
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
                    'debe' => $debe,
                    'haber' => $haber,
                    'observacion' => (string) ($mov->observacion ?? ''),
                ];
            }

            return [
                'activo' => true,
                'error' => null,
                'es_preview' => false,
                'asiento_id' => (int) $asiento->id,
                'numeroasiento' => (string) $asiento->numeroasiento,
                'fecha' => optional($asiento->fecha)->format('d/m/Y'),
                'tipo_asiento' => optional($asiento->tipoasientos)->nombre ?? '',
                'total_debe' => round($totales['debe'], 2),
                'total_haber' => round($totales['haber'], 2),
                'lineas' => $lineas,
            ];
        }

        try {
            $preview = $this->armarPreviewAsiento($recepcion);

            return [
                'activo' => true,
                'error' => null,
                'es_preview' => true,
                'total_recepcion' => $preview['total_recepcion'],
                'total_debe' => $preview['total_debe'],
                'total_haber' => $preview['total_haber'],
                'lineas' => $this->formatearLineasPayload($preview['payload_asiento']),
            ];
        } catch (\Throwable $e) {
            return [
                'activo' => true,
                'error' => $e->getMessage(),
                'es_preview' => true,
                'lineas' => [],
            ];
        }
    }

    /**
     * @return array{
     *   total_recepcion: float,
     *   total_debe: float,
     *   total_haber: float,
     *   numerorecepcion: string,
     *   payload_asiento: array<string, mixed>
     * }
     */
    private function armarPreviewAsiento(Recepcion_Proveedor $recepcion): array
    {
        $empresaId = (int) $recepcion->empresa_id;
        $provisionId = CuentaAutomaticaResolver::resolverId(
            $empresaId,
            CuentaAutomaticaClaves::RECEPCION_PROVISION_FACTURAS
        );
        if (! $provisionId) {
            throw new \RuntimeException('Falta configurar cuenta de provisión de facturas a recibir para la empresa.');
        }

        $recepcion->loadMissing([
            'proveedores',
            'recepcion_proveedor_articulos.articulos.articulo_cuentacontables',
            'ordencompras',
        ]);

        $descripcionAsiento = RecepcionProveedorAsientoDescripcionSupport::descripcionAsientoErp($recepcion);
        $descripcionCtamov = RecepcionProveedorAsientoDescripcionSupport::descripcionCtamovAnita($recepcion);
        $tipoAsiento = $this->resolverTipoAsientoCompras();

        $claveAnita = RecepcionProveedorAnitaClaveSupport::resolver($recepcion);
        $oc = $recepcion->ordencompras;
        $numeroOrdenCompra = (int) ($oc->numeroordencompra ?? 0);
        $esDevolucion = $recepcion->tipo === Recepcion_Proveedor::TIPO_DEVOLUCION;
        $cotizacionRecepcion = (float) ($recepcion->cotizacion ?: 1);

        $lineasDebe = $this->armarLineasDebeArticulos($recepcion, $cotizacionRecepcion);
        $lineasDebe = $this->agregarLineaDebeImpuestoInterno($recepcion, $lineasDebe, $cotizacionRecepcion, $empresaId);
        $totalDebe = round(array_sum(array_column($lineasDebe, 'importe')), 2);
        $totalRecepcion = $this->totalRecepcionContable($recepcion, $cotizacionRecepcion);

        $lineasHaber = [];
        $esAnticipada = $oc && strtoupper((string) $oc->tratamiento) === 'ANTICIPADA';

        if ($esAnticipada) {
            $lineasHaber = $this->armarHaberAnticipada(
                $oc,
                $empresaId,
                $totalDebe,
                $cotizacionRecepcion,
                (int) ($recepcion->moneda_id ?? 1),
                (int) $recepcion->id,
                (int) ($claveAnita['nro'] ?? 0),
                (int) ($claveAnita['sucursal'] ?? 0),
                $esDevolucion,
            );
        } else {
            $lineasHaber[] = [
                'cuentacontable_id' => $provisionId,
                'importe' => $totalDebe,
            ];
        }

        $totalHaber = round(array_sum(array_column($lineasHaber, 'importe')), 2);
        $diferencia = round($totalDebe - $totalHaber, 2);

        if (abs($diferencia) >= 0.01 && $esAnticipada && $diferencia > 0) {
            $lineasHaber[] = [
                'cuentacontable_id' => $provisionId,
                'importe' => $diferencia,
            ];
            $totalHaber = round(array_sum(array_column($lineasHaber, 'importe')), 2);
        }

        $ccDefault = (int) ($recepcion->recepcion_proveedor_articulos->first()->centrocosto_id ?? 0);
        $payloadAsiento = [
            'empresa_id' => $recepcion->empresa_id,
            'tipoasiento_id' => $tipoAsiento->id,
            'fecha' => $recepcion->fecha->format('Y-m-d'),
            'recepcionproveedor_id' => $recepcion->id,
            'ordencompra_id' => $recepcion->ordencompra_id,
            'observacion' => $descripcionAsiento,
            'tipo' => $claveAnita['tipo'],
            'letra' => $claveAnita['letra'],
            'sucursal' => $claveAnita['sucursal'],
            'nro' => $claveAnita['nro'],
            'ctav_o_compra' => $numeroOrdenCompra,
            'sistema_ctav' => 'C',
            'moneda_ids' => [],
            'centrocosto_ids' => [],
            'cuentacontable_ids' => [],
            'debes' => [],
            'haberes' => [],
            'cotizaciones' => [],
            'observaciones' => [],
        ];

        $lineasDebeAsiento = $lineasDebe;
        $lineasHaberAsiento = $lineasHaber;
        if ($esDevolucion) {
            [$lineasDebeAsiento, $lineasHaberAsiento] = [$lineasHaberAsiento, $lineasDebeAsiento];
        }

        foreach ($lineasDebeAsiento as $linea) {
            if ((float) ($linea['importe'] ?? 0) <= 0) {
                continue;
            }
            $payloadAsiento['cuentacontable_ids'][] = $linea['cuentacontable_id'];
            $payloadAsiento['moneda_ids'][] = $recepcion->moneda_id;
            $payloadAsiento['centrocosto_ids'][] = $linea['centrocosto_id'] ?? $ccDefault;
            $payloadAsiento['debes'][] = $linea['importe'];
            $payloadAsiento['haberes'][] = 0;
            $payloadAsiento['cotizaciones'][] = $cotizacionRecepcion;
            $payloadAsiento['observaciones'][] = trim((string) ($linea['observacion'] ?? '')) !== ''
                ? (string) $linea['observacion']
                : $descripcionCtamov;
        }

        foreach ($lineasHaberAsiento as $linea) {
            if ((float) ($linea['importe'] ?? 0) <= 0) {
                continue;
            }
            $payloadAsiento['cuentacontable_ids'][] = $linea['cuentacontable_id'];
            $payloadAsiento['moneda_ids'][] = $recepcion->moneda_id;
            $payloadAsiento['centrocosto_ids'][] = $ccDefault;
            $payloadAsiento['debes'][] = 0;
            $payloadAsiento['haberes'][] = $linea['importe'];
            $payloadAsiento['cotizaciones'][] = $cotizacionRecepcion;
            $payloadAsiento['observaciones'][] = trim((string) ($linea['observacion'] ?? '')) !== ''
                ? (string) $linea['observacion']
                : $descripcionCtamov;
        }

        return [
            'total_recepcion' => $totalRecepcion,
            'total_debe' => $totalDebe,
            'total_haber' => $totalHaber,
            'numerorecepcion' => (string) $recepcion->numerorecepcion,
            'payload_asiento' => $payloadAsiento,
        ];
    }

    private function resolverTipoAsientoCompras(): Tipoasiento
    {
        $tipo = $this->tipoasientoRepository->findPorAbreviatura('COM')
            ?? $this->tipoasientoRepository->findPorAbreviatura('STK');

        if ($tipo instanceof Tipoasiento) {
            return $tipo;
        }

        return $this->tipoasientoRepository->create([
            'nombre' => 'Compras',
            'abreviatura' => 'COM',
        ]);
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

        foreach ($cuentas as $i => $cuentaId) {
            $cuenta = $this->cuentacontableRepository->find((int) $cuentaId);
            $ccId = (int) ($centros[$i] ?? 0);
            $ccCodigo = '';
            if ($ccId > 0) {
                $cc = $this->centrocostoRepository->find($ccId);
                $ccCodigo = (string) ($cc->codigo ?? '');
            }

            $debe = (float) ($debes[$i] ?? 0);
            $haber = (float) ($haberes[$i] ?? 0);

            $lineas[] = [
                'cuenta_codigo' => $cuenta->codigo ?? '—',
                'cuenta_nombre' => $cuenta->nombre ?? '',
                'centrocosto_codigo' => $ccCodigo,
                'debe' => $debe > 0 ? $debe : null,
                'haber' => $haber > 0 ? $haber : null,
                'observacion' => (string) ($observaciones[$i] ?? ''),
            ];
        }

        return $lineas;
    }

    private function totalRecepcionContable(
        Recepcion_Proveedor $recepcion,
        float $cotizacionRecepcion,
    ): float {
        $total = 0.0;
        $monedaRecepcionId = (int) ($recepcion->moneda_id ?: 1);

        foreach ($recepcion->recepcion_proveedor_articulos as $linea) {
            $total += RecepcionProveedorConversionSupport::importeLineaEnMonedaReferencia(
                $monedaRecepcionId,
                (int) ($linea->moneda_id ?: $monedaRecepcionId),
                (float) $linea->cantidad,
                (float) $linea->precio,
                (float) ($linea->descuento ?? 0),
                0,
                (float) ($linea->cotizacion ?: 1),
                $linea->peso_bulto ?? 0,
            );
        }

        $total += RecepcionProveedorImpuestoInternoSupport::importeImpuestoInternoContable(
            $recepcion,
            $cotizacionRecepcion
        );

        return round($total, 2);
    }

    /**
     * @param  list<array{cuentacontable_id:int, importe:float, centrocosto_id?:int, observacion?:string}>  $lineasDebe
     * @return list<array{cuentacontable_id:int, importe:float, centrocosto_id?:int, observacion?:string}>
     */
    private function agregarLineaDebeImpuestoInterno(
        Recepcion_Proveedor $recepcion,
        array $lineasDebe,
        float $cotizacionRecepcion,
        int $empresaId,
    ): array {
        $importe = RecepcionProveedorImpuestoInternoSupport::importeImpuestoInternoContable(
            $recepcion,
            $cotizacionRecepcion
        );
        if ($importe <= 0.000001) {
            return $lineasDebe;
        }

        $cuentaId = RecepcionProveedorImpuestoInternoSupport::resolverCuentaCompraImpuestoInterno($empresaId);
        // Mismo criterio que el resto del asiento: CC de ítems (destino), no cabecera OC/recepción.
        $ccDefault = $this->resolverCentrocostoImpuestoInterno($recepcion, $lineasDebe, $cuentaId);

        $observacion = 'Impuesto interno cigarrillos ('.RecepcionProveedorImpuestoInternoSupport::skuArticuloImpuestoInterno().')';

        $encontrado = false;
        foreach ($lineasDebe as &$row) {
            $rowCc = (int) ($row['centrocosto_id'] ?? 0);
            if ((int) $row['cuentacontable_id'] === $cuentaId && $rowCc === $ccDefault) {
                $row['importe'] = round((float) $row['importe'] + $importe, 2);
                $row['observacion'] = $observacion;
                $encontrado = true;
                break;
            }
        }
        unset($row);

        if (! $encontrado) {
            $lineasDebe[] = [
                'cuentacontable_id' => $cuentaId,
                'centrocosto_id' => $ccDefault,
                'importe' => round($importe, 2),
                'observacion' => $observacion,
            ];
        }

        return $lineasDebe;
    }

    /**
     * Centro de costo del impuesto interno: alinea con los ítems recepcionados.
     * Prioridad: único CC ya usado en la misma cuenta → CC del primer ítem → cabecera.
     *
     * @param  list<array{cuentacontable_id:int, importe:float, centrocosto_id?:int, observacion?:string}>  $lineasDebe
     */
    private function resolverCentrocostoImpuestoInterno(
        Recepcion_Proveedor $recepcion,
        array $lineasDebe,
        int $cuentaId,
    ): int {
        $ccsMismaCuenta = [];
        foreach ($lineasDebe as $row) {
            if ((int) ($row['cuentacontable_id'] ?? 0) !== $cuentaId) {
                continue;
            }
            $cc = (int) ($row['centrocosto_id'] ?? 0);
            if ($cc > 0) {
                $ccsMismaCuenta[$cc] = true;
            }
        }
        if (count($ccsMismaCuenta) === 1) {
            return (int) array_key_first($ccsMismaCuenta);
        }

        $ccLinea = (int) ($recepcion->recepcion_proveedor_articulos->first()->centrocosto_id ?? 0);
        if ($ccLinea > 0) {
            return $ccLinea;
        }

        return (int) ($recepcion->centrocosto_id ?? 0);
    }

    /** @return list<array{cuentacontable_id:int, importe:float, centrocosto_id?:int, observacion?:string}> */
    private function armarLineasDebeArticulos(
        Recepcion_Proveedor $recepcion,
        float $cotizacionRecepcion,
    ): array {
        $agrupado = [];

        $empresaId = (int) $recepcion->empresa_id;
        $monedaRecepcionId = (int) ($recepcion->moneda_id ?: 1);

        foreach ($recepcion->recepcion_proveedor_articulos as $linea) {
            $articulo = $linea->articulos;
            $ctaId = $this->resolverCuentaCompraId($articulo, $empresaId);
            if ($ctaId <= 0) {
                throw new \RuntimeException('Artículo '.($articulo->sku ?? $linea->articulo_id).' sin cuenta contable de compra.');
            }

            $importe = RecepcionProveedorConversionSupport::importeLineaEnMonedaReferencia(
                $monedaRecepcionId,
                (int) ($linea->moneda_id ?: $monedaRecepcionId),
                (float) $linea->cantidad,
                (float) $linea->precio,
                (float) ($linea->descuento ?? 0),
                0,
                (float) ($linea->cotizacion ?: 1),
                $linea->peso_bulto ?? 0,
            );

            $clave = $ctaId.'|'.((int) ($linea->centrocosto_id ?? 0));
            if (! isset($agrupado[$clave])) {
                $agrupado[$clave] = [
                    'cuentacontable_id' => $ctaId,
                    'centrocosto_id' => (int) ($linea->centrocosto_id ?? 0),
                    'importe' => 0,
                ];
            }
            $agrupado[$clave]['importe'] += $importe;
        }

        foreach ($agrupado as &$row) {
            $row['importe'] = round($row['importe'], 2);
        }

        return array_values($agrupado);
    }

    private function resolverCuentaCompraId(?Articulo $articulo, int $empresaId): int
    {
        if (! $articulo) {
            return 0;
        }

        $cuentaGrid = $articulo->articulo_cuentacontables
            ?->first(fn ($row) => (int) $row->empresa_id === $empresaId
                && strtoupper((string) $row->tipoimputacion) === 'COMPRAS');

        if ($cuentaGrid && (int) $cuentaGrid->cuentacontable_id > 0) {
            return (int) $cuentaGrid->cuentacontable_id;
        }

        return (int) ($articulo->cuentacontablecompra_id ?? 0);
    }

    /**
     * HABER por cierre de anticipo. El saldo sale del asiento ERP de la OC
     * y, si el comprobante no está en el ERP, de ctamov y subdiario de Anita.
     * Con % de anticipo intermedio, la COM toma solo su parte ({@see AnticipoProrrateoComSupport});
     * si no, hasta el total del DEBE. El remanente lo completa el caller con provisión.
     *
     * @return list<array{cuentacontable_id:int, importe:float, observacion?:string}>
     */
    private function armarHaberAnticipada(
        Ordencompra $oc,
        int $empresaId,
        float $totalDebe,
        float $cotizacionRecepcion,
        int $monedaRecepcionId,
        int $recepcionId,
        int $comNroActual = 0,
        int $comSucursalActual = 0,
        bool $esDevolucion = false,
    ): array {
        $cuentasAnticipo = array_filter([
            CuentaAutomaticaResolver::resolverId($empresaId, CuentaAutomaticaClaves::RECEPCION_FACTURA_ANTICIPADA) ?? 0,
            CuentaAutomaticaResolver::resolverId($empresaId, CuentaAutomaticaClaves::RECEPCION_ANTICIPO_BIENES_USO) ?? 0,
            CuentaAutomaticaResolver::resolverId($empresaId, CuentaAutomaticaClaves::RECEPCION_PROVEEDORES_INTANGIBLE) ?? 0,
        ]);

        if ($cuentasAnticipo === []) {
            throw new \RuntimeException('OC anticipada: configure cuentas de anticipo en setup de recepción.');
        }

        $codigosCuenta = [];
        foreach ($cuentasAnticipo as $ctaId) {
            $cuenta = $this->cuentacontableRepository->find($ctaId);
            if ($cuenta) {
                $codigosCuenta[$ctaId] = trim((string) $cuenta->codigo);
            }
        }

        $saldos = $this->mayorizarSaldoAnticipo(
            $oc,
            $codigosCuenta,
            $cotizacionRecepcion,
            $monedaRecepcionId,
            $recepcionId,
            $comNroActual,
            $comSucursalActual,
        );
        $lineasHaber = [];
        $pctProrrateo = AnticipoProrrateoComSupport::pct($oc);
        $restante = $pctProrrateo === null
            ? $totalDebe
            : AnticipoProrrateoComSupport::tope(
                $totalDebe,
                $pctProrrateo,
                ! $esDevolucion && AnticipoProrrateoComSupport::completaOc($oc, $recepcionId),
            );

        foreach ($codigosCuenta as $ctaId => $codigo) {
            $saldo = (float) ($saldos[$codigo] ?? 0);
            if ($saldo <= 0) {
                continue;
            }
            $aplicar = min($saldo, $restante);
            if ($aplicar <= 0) {
                continue;
            }
            $lineasHaber[] = [
                'cuentacontable_id' => $ctaId,
                'importe' => round($aplicar, 2),
            ];
            $restante -= $aplicar;
        }

        return $lineasHaber;
    }

    /**
     * Saldo de anticipo en la moneda de la recepción.
     * Primero el asiento del ERP (factura y COM ya confirmadas de la OC), más las facturas
     * importadas sin OC que aplicped asigna a esta ({@see AnticipoFacturaSinOcAnitaSupport}).
     * Si una COM previa no está en el ERP, ctamov y subdiario de Anita:
     * el detalle del subdiario manda y el ctamov cubre lo que no está ahí.
     *
     * @param  array<int, string>  $codigosCuenta  cuentacontable_id => codigo
     * @return array<string, float> codigo => saldo en moneda recepción
     */
    private function mayorizarSaldoAnticipo(
        Ordencompra $oc,
        array $codigosCuenta,
        float $cotizacionRecepcion,
        int $monedaRecepcionId,
        int $recepcionId,
        int $comNroActual = 0,
        int $comSucursalActual = 0,
    ): array {
        $saldos = array_fill_keys(array_values($codigosCuenta), 0.0);
        if ($codigosCuenta === []) {
            return $saldos;
        }

        /** @var array<string, true> $cubiertos clave tipo|letra|sucursal|nro ya tomada del ERP */
        $cubiertos = [];
        $this->acumularAnticipoDesdeErp(
            $saldos,
            $cubiertos,
            $oc,
            $codigosCuenta,
            $cotizacionRecepcion,
            $monedaRecepcionId,
            $recepcionId,
            $comNroActual,
            $comSucursalActual,
        );

        /** @var array<int, string> $codigoPorInt */
        $codigoPorInt = [];
        foreach ($codigosCuenta as $codigo) {
            $codigoPorInt[(int) $codigo] = $codigo;
        }

        $cfg = config('recepcion_proveedor.anita');
        $comTipo = (string) ($cfg['recepcion_tipo'] ?? 'COM');
        $comLetra = (string) ($cfg['recepcion_letra'] ?? 'X');

        foreach ($this->buscarComprobantesAplicadosOc((int) $oc->numeroordencompra, excluirCom: false) as $doc) {
            $tipo = trim((string) ($doc->aplp_tipo ?? ''));
            $letra = trim((string) ($doc->aplp_letra ?? ''));
            $sucursal = (int) ($doc->aplp_sucursal ?? 0);
            $nro = (int) ($doc->aplp_nro ?? 0);
            if ($tipo === '' || $nro <= 0) {
                continue;
            }
            if (isset($cubiertos[$this->claveComprobante($tipo, $letra, $sucursal, $nro)])) {
                continue;
            }
            if (
                $tipo === $comTipo
                && $comNroActual > 0
                && $nro === $comNroActual
                && $sucursal === $comSucursalActual
                && $letra === $comLetra
            ) {
                continue;
            }

            $this->acumularAnticipoDesdeAnita(
                $saldos,
                $codigoPorInt,
                $tipo,
                $letra,
                $sucursal,
                $nro,
                $cotizacionRecepcion,
            );
        }

        foreach ($saldos as $cod => $val) {
            $saldos[$cod] = max(0, round($val, 2));
        }

        return $saldos;
    }

    /**
     * @param  array<string, float>  $saldos
     * @param  array<string, true>  $cubiertos
     * @param  array<int, string>  $codigosCuenta
     */
    private function acumularAnticipoDesdeErp(
        array &$saldos,
        array &$cubiertos,
        Ordencompra $oc,
        array $codigosCuenta,
        float $cotizacionRecepcion,
        int $monedaRecepcionId,
        int $recepcionId,
        int $comNroActual,
        int $comSucursalActual,
    ): void {
        $ocId = (int) $oc->id;
        if ($ocId <= 0 || $codigosCuenta === []) {
            return;
        }

        $facturas = DB::table('comprobante_proveedor as cp')
            ->join('tipotransaccion_compra as tt', 'tt.id', '=', 'cp.tipotransaccion_compra_id')
            ->where('cp.ordencompra_id', $ocId)
            ->where('cp.estado', ComprobanteProveedorEstados::CONTABILIZADO)
            ->whereNotNull('cp.asiento_id')
            ->get([
                'cp.asiento_id',
                'tt.abreviatura',
                'cp.letra',
                'cp.sucursal',
                'cp.numerocomprobante',
            ]);

        $asientosFactura = [];
        foreach ($facturas as $fila) {
            $cubiertos[$this->claveComprobante(
                (string) $fila->abreviatura,
                (string) $fila->letra,
                (int) $fila->sucursal,
                (int) $fila->numerocomprobante,
            )] = true;
            $asientosFactura[] = (int) $fila->asiento_id;
        }
        foreach (AnticipoFacturaSinOcAnitaSupport::deOrden(
            (int) $oc->empresa_id,
            (int) $oc->proveedor_id,
            (int) $oc->numeroordencompra,
            array_map('intval', array_keys($codigosCuenta)),
        ) as $factura) {
            $asientosFactura[] = (int) $factura['asiento_id'];
        }
        $this->acumularMovimientosAsientoErp(
            $saldos,
            $codigosCuenta,
            $asientosFactura,
            $monedaRecepcionId,
            $cotizacionRecepcion,
        );

        $cfg = config('recepcion_proveedor.anita');
        $comTipo = (string) ($cfg['recepcion_tipo'] ?? 'COM');
        $comLetra = (string) ($cfg['recepcion_letra'] ?? 'X');

        $recepciones = DB::table('recepcion_proveedor as r')
            ->where('r.ordencompra_id', $ocId)
            ->where('r.estado', Recepcion_Proveedor::ESTADO_CONFIRMADA)
            ->whereNotNull('r.asiento_id')
            ->where('r.id', '!=', $recepcionId)
            ->get([
                'r.asiento_id',
                'r.numerorecepcion',
                'r.anita_tipo',
                'r.anita_letra',
                'r.anita_sucursal',
                'r.anita_nro',
            ]);

        $asientosRecepcion = [];
        foreach ($recepciones as $fila) {
            $tipo = trim((string) ($fila->anita_tipo ?: $comTipo));
            $letra = trim((string) ($fila->anita_letra ?: $comLetra));
            $sucursal = (int) ($fila->anita_sucursal ?: 0);
            $nro = (int) ($fila->anita_nro ?: $fila->numerorecepcion);
            if (
                $comNroActual > 0
                && $nro === $comNroActual
                && ($sucursal === $comSucursalActual || $sucursal === 0)
                && strcasecmp($letra, $comLetra) === 0
                && strcasecmp($tipo, $comTipo) === 0
            ) {
                continue;
            }
            $cubiertos[$this->claveComprobante($tipo, $letra, $sucursal, $nro)] = true;
            if ($sucursal === 0 && $comSucursalActual > 0) {
                $cubiertos[$this->claveComprobante($tipo, $letra, $comSucursalActual, $nro)] = true;
            }
            $asientosRecepcion[] = (int) $fila->asiento_id;
        }
        $this->acumularMovimientosAsientoErp(
            $saldos,
            $codigosCuenta,
            $asientosRecepcion,
            $monedaRecepcionId,
            $cotizacionRecepcion,
        );
    }

    /**
     * @param  array<string, float>  $saldos
     * @param  array<int, string>  $codigosCuenta
     * @param  list<int>  $asientoIds
     */
    private function acumularMovimientosAsientoErp(
        array &$saldos,
        array $codigosCuenta,
        array $asientoIds,
        int $monedaRecepcionId,
        float $cotizacionRecepcion,
    ): void {
        $asientoIds = array_values(array_unique(array_filter($asientoIds)));
        if ($asientoIds === []) {
            return;
        }

        $movimientos = DB::table('asiento_movimiento')
            ->whereIn('asiento_id', $asientoIds)
            ->whereIn('cuentacontable_id', array_keys($codigosCuenta))
            ->get(['cuentacontable_id', 'monto', 'moneda_id', 'cotizacion']);

        foreach ($movimientos as $fila) {
            $this->acumularMovimientoErp(
                $saldos,
                $codigosCuenta,
                (int) $fila->cuentacontable_id,
                (float) $fila->monto,
                (int) $fila->moneda_id,
                (float) $fila->cotizacion,
                $monedaRecepcionId,
                $cotizacionRecepcion,
            );
        }
    }

    /**
     * Comprobante que no está en el ERP. El subdiario (o subhist) trae el detalle;
     * el ctamov entra solo si ese detalle no tiene la cuenta de anticipo.
     *
     * @param  array<string, float>  $saldos
     * @param  array<int, string>  $codigoPorInt
     */
    private function acumularAnticipoDesdeAnita(
        array &$saldos,
        array $codigoPorInt,
        string $tipo,
        string $letra,
        int $sucursal,
        int $nro,
        float $cotizacionRecepcion,
    ): void {
        $doc = (object) [
            'aplp_tipo' => $tipo,
            'aplp_letra' => $letra,
            'aplp_sucursal' => $sucursal,
            'aplp_nro' => $nro,
        ];
        $lineas = $this->leerSubdiarioComprobante($doc);
        if ($lineas === []) {
            $lineas = $this->leerSubhistComprobante($doc);
        }

        $detalleTieneAnticipo = false;
        foreach ($lineas as $linea) {
            $cotSubd = (float) ($linea->subd_cotizacion ?? 1);
            $codigoMonSubd = $linea->subd_cod_mon ?? '1';
            foreach (AnitaSubdiarioMayorSupport::imputacionesLineaSubdiario($linea) as $imp) {
                if (! isset($codigoPorInt[(int) $imp['cuenta']])) {
                    continue;
                }
                $detalleTieneAnticipo = true;
                $this->acumularSaldoAnticipo(
                    $saldos,
                    $codigoPorInt,
                    (int) $imp['cuenta'],
                    (string) $imp['dh'],
                    (float) $imp['importe'],
                    $cotSubd,
                    $cotizacionRecepcion,
                    $codigoMonSubd,
                );
            }
        }

        if ($detalleTieneAnticipo) {
            return;
        }

        foreach ($this->leerCtamovComprobante($tipo, $letra, $sucursal, $nro) as $linea) {
            $imp = AnitaSubdiarioMayorSupport::imputacionLineaCtamov($linea);
            if ($imp === null) {
                continue;
            }
            $this->acumularSaldoAnticipo(
                $saldos,
                $codigoPorInt,
                (int) $imp['cuenta'],
                (string) $imp['dh'],
                (float) $imp['importe'],
                (float) ($linea->ctav_cotizacion ?? 1),
                $cotizacionRecepcion,
                $linea->ctav_cod_mon ?? '1',
            );
        }
    }

    /**
     * @param  array<string, float>  $saldos
     * @param  array<int, string>  $codigosCuenta
     */
    private function acumularMovimientoErp(
        array &$saldos,
        array $codigosCuenta,
        int $cuentaId,
        float $monto,
        int $monedaId,
        float $cotizacion,
        int $monedaRecepcionId,
        float $cotizacionRecepcion,
    ): void {
        $codigo = $codigosCuenta[$cuentaId] ?? null;
        if ($codigo === null || abs($monto) < 0.0000001) {
            return;
        }

        $cot = $cotizacion > 1 ? $cotizacion : ($cotizacionRecepcion > 0 ? $cotizacionRecepcion : 1.0);
        $coef = calculaCoeficienteMoneda(
            $monedaRecepcionId > 0 ? $monedaRecepcionId : 1,
            $monedaId > 0 ? $monedaId : 1,
            $cot,
        );
        $importe = round(abs($monto) * $coef, 2);
        if ($monto > 0) {
            $saldos[$codigo] += $importe;
        } else {
            $saldos[$codigo] -= $importe;
        }
    }

    private function claveComprobante(string $tipo, string $letra, int $sucursal, int $nro): string
    {
        return strtoupper(trim($tipo)).'|'.strtoupper(trim($letra)).'|'.$sucursal.'|'.$nro;
    }

    /**
     * D suma saldo de anticipo y H lo resta. Ignora cuentas que no son de anticipo.
     *
     * @param  array<string, float>  $saldos
     * @param  array<int, string>  $codigoPorInt
     */
    private function acumularSaldoAnticipo(
        array &$saldos,
        array $codigoPorInt,
        int $cuenta,
        string $dh,
        float $importe,
        float $cotizacionOrigen,
        float $cotizacionRecepcion,
        string|int|null $codigoMonedaOrigen,
    ): void {
        $codigo = $codigoPorInt[$cuenta] ?? null;
        if ($codigo === null) {
            return;
        }

        $importeConv = RecepcionProveedorConversionSupport::convertirMoneda(
            $importe,
            $cotizacionOrigen,
            $cotizacionRecepcion,
            $codigoMonedaOrigen,
        );
        if ($dh === 'D') {
            $saldos[$codigo] += $importeConv;
        } else {
            $saldos[$codigo] -= $importeConv;
        }
    }

    /**
     * Comprobantes distintos en aplicped vinculados a la OC (aplp_ref_* = PEP).
     * excluirCom false trae solo COM; true trae todo menos COM.
     *
     * @return list<object>
     */
    private function buscarComprobantesAplicadosOc(int $numeroOc, bool $excluirCom): array
    {
        $api = new ApiAnita;
        $cfg = config('recepcion_proveedor.anita');
        $filtroTipo = $excluirCom
            ? " and aplp_tipo<>'{$cfg['recepcion_tipo']}'"
            : " and aplp_tipo='{$cfg['recepcion_tipo']}'";

        $rows = json_decode($api->apiCall([
            'acc' => 'list',
            'sistema' => $cfg['sistema_compras'],
            'tabla' => $cfg['tablas']['aplicacion_oc'],
            'campos' => 'aplp_proveedor, aplp_tipo, aplp_letra, aplp_sucursal, aplp_nro, aplp_ref_nro',
            'whereArmado' => " WHERE
                aplp_ref_tipo='{$cfg['oc_tipo']}' and
                aplp_ref_letra='{$cfg['oc_letra']}' and
                aplp_ref_sucursal={$cfg['oc_sucursal']} and
                aplp_ref_nro={$numeroOc}
                {$filtroTipo}",
        ]));

        if (! is_array($rows)) {
            return [];
        }

        $unicos = [];
        foreach ($rows as $row) {
            $clave = trim((string) ($row->aplp_tipo ?? '')).'|'
                .trim((string) ($row->aplp_letra ?? '')).'|'
                .(int) ($row->aplp_sucursal ?? 0).'|'
                .(int) ($row->aplp_nro ?? 0);
            if ($clave === '|||0' || isset($unicos[$clave])) {
                continue;
            }
            $unicos[$clave] = $row;
        }

        return array_values($unicos);
    }

    /** @return list<object> */
    private function leerSubdiarioComprobante(object $comprobante): array
    {
        $api = new ApiAnita;
        $tipo = trim((string) ($comprobante->aplp_tipo ?? ''));
        $letra = trim((string) ($comprobante->aplp_letra ?? ''));
        $sucursal = (int) ($comprobante->aplp_sucursal ?? 0);
        $nro = (int) ($comprobante->aplp_nro ?? 0);

        if ($tipo === '' || $nro <= 0) {
            return [];
        }

        // Solo subdiario: un join a ctamae sin condición genera producto cartesiano.
        $rows = json_decode($api->apiCall([
            'acc' => 'list',
            'sistema' => config('recepcion_proveedor.anita.sistema_contab'),
            'tabla' => config('recepcion_proveedor.anita.tablas.subdiario'),
            'campos' => 'subd_tipo, subd_letra, subd_sucursal, subd_nro, subd_cuenta, subd_contrapartida, subd_importe, subd_tipo_mov, subd_cotizacion, subd_cod_mon',
            'whereArmado' => " WHERE
                subd_tipo='{$tipo}' and
                subd_letra='{$letra}' and
                subd_sucursal={$sucursal} and
                subd_nro={$nro}",
        ]));

        return is_array($rows) ? $rows : [];
    }

    /**
     * Misma forma que el subdiario (claves subd_*) para reutilizar la convención D/H.
     *
     * @return list<object>
     */
    private function leerSubhistComprobante(object $comprobante): array
    {
        $api = new ApiAnita;
        $tipo = trim((string) ($comprobante->aplp_tipo ?? ''));
        $letra = trim((string) ($comprobante->aplp_letra ?? ''));
        $sucursal = (int) ($comprobante->aplp_sucursal ?? 0);
        $nro = (int) ($comprobante->aplp_nro ?? 0);

        if ($tipo === '' || $nro <= 0) {
            return [];
        }

        $rows = json_decode($api->apiCall([
            'acc' => 'list',
            'sistema' => config('recepcion_proveedor.anita.sistema_contab'),
            'tabla' => 'subhist',
            'campos' => 'subh_tipo, subh_letra, subh_sucursal, subh_nro, subh_cuenta, subh_contrapartida, subh_importe, subh_tipo_mov, subh_cotizacion, subh_cod_mon',
            'whereArmado' => " WHERE
                subh_tipo='{$tipo}' and
                subh_letra='{$letra}' and
                subh_sucursal={$sucursal} and
                subh_nro={$nro}",
        ]));

        if (! is_array($rows)) {
            return [];
        }

        $out = [];
        foreach ($rows as $fila) {
            $mapeada = [];
            foreach ((array) $fila as $clave => $valor) {
                if (str_starts_with($clave, 'subh_')) {
                    $mapeada['subd_'.substr($clave, 5)] = $valor;
                } else {
                    $mapeada[$clave] = $valor;
                }
            }
            $out[] = (object) $mapeada;
        }

        return $out;
    }

    /** @return list<object> */
    private function leerCtamovComprobante(string $tipo, string $letra, int $sucursal, int $nro): array
    {
        if ($tipo === '' || $nro <= 0) {
            return [];
        }

        $api = new ApiAnita;
        $rows = json_decode($api->apiCall([
            'acc' => 'list',
            'sistema' => config('recepcion_proveedor.anita.sistema_contab'),
            'tabla' => 'ctamov',
            'campos' => 'ctav_cuenta, ctav_d_h, ctav_importe, ctav_cotizacion, ctav_cod_mon, ctav_tipo, ctav_letra, ctav_sucursal, ctav_nro, ctav_asi_mon_ref',
            'whereArmado' => " WHERE
                ctav_tipo='{$tipo}' and
                ctav_letra='{$letra}' and
                ctav_sucursal={$sucursal} and
                ctav_nro={$nro}",
        ]));

        return is_array($rows) ? $rows : [];
    }
}
