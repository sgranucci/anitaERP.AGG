<?php

namespace App\Services\Compras;

use App\Models\Compras\Comprobante_Proveedor;
use App\Models\Compras\Comprobante_Proveedor_Recepcion;
use App\Models\Contable\Asiento;
use App\Models\Contable\Tipoasiento;
use App\Models\Stock\Recepcion_Proveedor;
use App\Repositories\Contable\Asiento_MovimientoRepositoryInterface;
use App\Repositories\Contable\AsientoRepositoryInterface;
use App\Repositories\Contable\TipoasientoRepositoryInterface;
use App\Services\Stock\RecepcionProveedorAsientoService;
use App\Support\Compras\ComprobanteProveedorAsientoDescripcionSupport;
use App\Models\Compras\Ordencompra;
use App\Support\Compras\ComprobanteProveedorAsientoCuadreSupport;
use App\Support\Compras\ComprobanteProveedorComVigenteSupport;
use App\Support\Compras\ComprobanteProveedorConceptoIvaTipos;
use App\Support\Compras\ComprobanteProveedorEstados;
use App\Support\Compras\ComprobanteProveedorImporteComparacionComSupport;
use App\Support\Compras\ComprobanteProveedorModoCarga;
use App\Support\Compras\ComprobanteProveedorMonedaMotor;
use App\Support\Compras\ComprobanteProveedorToleranciaImporteSupport;
use App\Support\Contable\CuentaAutomaticaClaves;
use App\Support\Contable\CuentaAutomaticaResolver;
use App\Support\Database\EloquentAuditDeleteSupport;
use App\Support\Stock\RecepcionProveedorAnitaClaveSupport;
use App\Support\Stock\RecepcionProveedorEstados;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Religá el pivot FAC→COM a la última COM vigente y, si la FAC ya está
 * contabilizada, genera el asiento Dif. complementario (sin reescribir el asiento histórico).
 */
final class ComprobanteProveedorReligarComVigenteService
{
    public function __construct(
        private readonly RecepcionProveedorAsientoService $recepcionAsientoService,
        private readonly AsientoRepositoryInterface $asientoRepository,
        private readonly Asiento_MovimientoRepositoryInterface $asientoMovimientoRepository,
        private readonly TipoasientoRepositoryInterface $tipoasientoRepository,
    ) {}

    /**
     * Tras confirmar una COM: religa FAC del legajo cuyo pivot quedó obsoleto.
     *
     * @return list<array<string, mixed>>
     */
    public function trasConfirmarRecepcion(Recepcion_Proveedor $recepcion): array
    {
        if (strtoupper((string) $recepcion->tipo) !== Recepcion_Proveedor::TIPO_RECEPCION) {
            return [];
        }
        if ((string) $recepcion->estado !== RecepcionProveedorEstados::CONFIRMADA) {
            return [];
        }

        $ocId = (int) ($recepcion->ordencompra_id ?? 0);
        if ($ocId <= 0) {
            return [];
        }

        $resultados = [];
        $facturas = Comprobante_Proveedor::query()
            ->where('ordencompra_id', $ocId)
            ->where('estado', ComprobanteProveedorEstados::CONTABILIZADO)
            ->where('modo_carga', ComprobanteProveedorModoCarga::ASIGNA_RECEPCION)
            ->with(['comprobante_proveedor_recepciones'])
            ->orderBy('id')
            ->get();

        foreach ($facturas as $cp) {
            try {
                $idsPivot = $cp->comprobante_proveedor_recepciones
                    ->pluck('recepcion_proveedor_id')
                    ->map(static fn ($id) => (int) $id)
                    ->all();
                $idsVigentes = $this->idsComVigentesDelOc($ocId);
                if (! ComprobanteProveedorComVigenteSupport::necesitaReligar($idsPivot, $idsVigentes)) {
                    continue;
                }
                $resultados[] = $this->religar($cp, null, true);
            } catch (Throwable $e) {
                Log::warning('ReligarComVigente: fallo post-confirmación COM', [
                    'recepcion_id' => (int) $recepcion->id,
                    'comprobante_id' => (int) $cp->id,
                    'error' => $e->getMessage(),
                ]);
                $resultados[] = [
                    'comprobante_id' => (int) $cp->id,
                    'ok' => false,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return $resultados;
    }

    /**
     * @return array<string, mixed>
     */
    public function preview(int $comprobanteId, ?int $forzarComId = null): array
    {
        $cp = $this->cargarComprobante($comprobanteId);
        $plan = $this->armarPlan($cp, $forzarComId);

        return $plan + ['dry_run' => true];
    }

    /**
     * @return array<string, mixed>
     */
    public function religar(
        Comprobante_Proveedor|int $comprobante,
        ?int $forzarComId = null,
        bool $generarAsiento = true,
    ): array {
        $cp = $comprobante instanceof Comprobante_Proveedor
            ? $this->cargarComprobante((int) $comprobante->id)
            : $this->cargarComprobante((int) $comprobante);

        $plan = $this->armarPlan($cp, $forzarComId);

        return DB::transaction(function () use ($cp, $plan, $generarAsiento) {
            $objetivo = array_map('intval', $plan['objetivo_com_ids'] ?? []);
            if ($objetivo === []) {
                throw new RuntimeException('No hay COM vigente para religar la factura.');
            }

            if ($plan['pivot_cambia']) {
                EloquentAuditDeleteSupport::each(
                    Comprobante_Proveedor_Recepcion::query()
                        ->where('comprobante_proveedor_id', (int) $cp->id)
                );
                foreach ($objetivo as $orden => $recepcionId) {
                    Comprobante_Proveedor_Recepcion::query()->create([
                        'comprobante_proveedor_id' => (int) $cp->id,
                        'recepcion_proveedor_id' => $recepcionId,
                        'orden' => $orden + 1,
                    ]);
                }
            }

            $asientoId = null;
            $asientoCreado = false;
            if ($generarAsiento && ($plan['genera_dif'] ?? false)) {
                $resultadoAsiento = $this->generarAsientoDifSiCorresponde($cp->fresh([
                    'comprobante_proveedor_recepciones.recepcion_proveedores',
                    'comprobante_proveedor_conceptos.concepto_ivacompras',
                    'proveedores',
                    'monedas',
                    'tipotransaccion_compras',
                ]), $plan);
                $asientoId = $resultadoAsiento['asiento_id'] ?? null;
                $asientoCreado = (bool) ($resultadoAsiento['creado'] ?? false);
            }

            return [
                'ok' => true,
                'comprobante_id' => (int) $cp->id,
                'objetivo_com_ids' => $objetivo,
                'pivot_cambia' => (bool) $plan['pivot_cambia'],
                'diferencia_neto' => (float) ($plan['diferencia_neto'] ?? 0),
                'provision' => (float) ($plan['provision'] ?? 0),
                'neto_factura' => (float) ($plan['neto_factura'] ?? 0),
                'genera_dif' => (bool) ($plan['genera_dif'] ?? false),
                'asiento_id' => $asientoId,
                'asiento_creado' => $asientoCreado,
                'motivo_sin_dif' => $plan['motivo_sin_dif'] ?? null,
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function armarPlan(Comprobante_Proveedor $cp, ?int $forzarComId): array
    {
        if ((string) $cp->modo_carga !== ComprobanteProveedorModoCarga::ASIGNA_RECEPCION) {
            throw new RuntimeException('Solo aplica a facturas en modo ASIGNA_RECEPCION.');
        }

        $ocId = (int) ($cp->ordencompra_id ?? 0);
        if ($ocId <= 0) {
            throw new RuntimeException('La factura no tiene orden de compra.');
        }

        $idsVigentes = $this->idsComVigentesDelOc($ocId);
        $objetivo = [];
        if ($forzarComId !== null && $forzarComId > 0) {
            $com = Recepcion_Proveedor::query()->find($forzarComId);
            if (! $com || (int) $com->ordencompra_id !== $ocId) {
                throw new RuntimeException('La COM indicada no pertenece a la OC de la factura.');
            }
            if (strtoupper((string) $com->tipo) !== Recepcion_Proveedor::TIPO_RECEPCION) {
                throw new RuntimeException('Solo se puede religar a una recepción (no devolución).');
            }
            $objetivo = [$forzarComId];
        } else {
            $ultima = ComprobanteProveedorComVigenteSupport::ultimaId($idsVigentes);
            if ($ultima === null) {
                throw new RuntimeException('No hay COM vigente en el legajo.');
            }
            $objetivo = [$ultima];
        }

        $idsPivot = $cp->comprobante_proveedor_recepciones
            ->pluck('recepcion_proveedor_id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        $pivotCambia = ComprobanteProveedorComVigenteSupport::pivotDistinto($idsPivot, $objetivo);

        $neto = $this->netoFacturaComparable($cp);
        $provision = $this->provisionDeComs($cp, $objetivo);
        $diferencia = round($neto - $provision, 2);

        $oc = $cp->ordencompras;
        if (! $oc && $ocId > 0) {
            $oc = Ordencompra::query()->with('ordencompra_articulos')->find($ocId);
        }
        $toleranciaPct = $oc
            ? ComprobanteProveedorToleranciaImporteSupport::porcentajeAsientoDesdeOc($oc, $diferencia)
            : ComprobanteProveedorAsientoCuadreSupport::TOLERANCIA_PCT;

        $generaDif = false;
        $motivoSinDif = null;
        if ((string) $cp->estado !== ComprobanteProveedorEstados::CONTABILIZADO) {
            $motivoSinDif = 'La factura no está contabilizada; el Dif. saldrá al contabilizar.';
        } elseif (! ComprobanteProveedorComVigenteSupport::hayDiferenciaAImputar($diferencia)) {
            $motivoSinDif = 'No hay diferencia neta a imputar.';
        } elseif (! ComprobanteProveedorComVigenteSupport::diferenciaDentroTolerancia(
            $diferencia,
            $provision,
            $toleranciaPct
        )) {
            $motivoSinDif = 'La diferencia supera la tolerancia del '
                .number_format($toleranciaPct, 2, ',', '.').'%.';
        } else {
            $generaDif = true;
        }

        return [
            'comprobante_id' => (int) $cp->id,
            'ordencompra_id' => $ocId,
            'ids_vigentes' => $idsVigentes,
            'ids_pivot_actual' => array_values($idsPivot),
            'objetivo_com_ids' => $objetivo,
            'pivot_cambia' => $pivotCambia,
            'neto_factura' => $neto,
            'provision' => $provision,
            'diferencia_neto' => $diferencia,
            'genera_dif' => $generaDif,
            'motivo_sin_dif' => $motivoSinDif,
        ];
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array{asiento_id:?int, creado:bool}
     */
    private function generarAsientoDifSiCorresponde(Comprobante_Proveedor $cp, array $plan): array
    {
        $diferencia = (float) ($plan['diferencia_neto'] ?? 0);
        $objetivo = array_map('intval', $plan['objetivo_com_ids'] ?? []);
        $recepcionId = (int) ($objetivo[0] ?? 0);
        if ($recepcionId <= 0 || ! ComprobanteProveedorComVigenteSupport::hayDiferenciaAImputar($diferencia)) {
            return ['asiento_id' => null, 'creado' => false];
        }

        $marca = ComprobanteProveedorComVigenteSupport::marcaAsientoDif(
            (int) $cp->id,
            $recepcionId,
            $diferencia
        );

        $existente = Asiento::query()
            ->where('comprobante_proveedor_id', (int) $cp->id)
            ->where('observacion', $marca)
            ->orderByDesc('id')
            ->first();
        if ($existente) {
            return ['asiento_id' => (int) $existente->id, 'creado' => false];
        }

        $recepcion = Recepcion_Proveedor::query()
            ->with([
                'recepcion_proveedor_articulos.articulos.articulo_cuentacontables',
                'ordencompras',
            ])
            ->find($recepcionId);
        if (! $recepcion) {
            throw new RuntimeException('COM objetivo inexistente para el asiento Dif.');
        }

        $importeAbs = round(abs($diferencia), 2);
        $cuentaProvisionId = CuentaAutomaticaResolver::resolverIdObligatorio(
            (int) $cp->empresa_id,
            CuentaAutomaticaClaves::RECEPCION_PROVISION_FACTURAS,
            'Falta la cuenta de provisión de facturas a recibir.'
        );

        $lineasArticulo = $this->recepcionAsientoService->lineasDebeArticulosAgrupadas($recepcion);
        if ($lineasArticulo === []) {
            throw new RuntimeException('La COM no tiene cuentas de artículo para prorratear el Dif.');
        }

        $descDif = ComprobanteProveedorAsientoDescripcionSupport::descripcionLineaErp($cp, 'diferencia');
        $tipoAsiento = $this->resolverTipoAsientoCompras();
        $fecha = $recepcion->fecha
            ? $recepcion->fecha->format('Y-m-d')
            : now()->format('Y-m-d');

        $monedaId = ComprobanteProveedorMonedaMotor::normalizarMonedaId($cp->moneda_id);
        $cotizacion = ComprobanteProveedorMonedaMotor::cotizacionValida(
            $monedaId,
            $cp->cotizacion,
            $fecha,
            'la factura del proveedor',
        );

        // diferenciaNeto = neto − provision. Si < 0 (FAC < COM): Haber artículo / Debe FAR.
        $farEsDebe = $diferencia < 0;
        $clave = RecepcionProveedorAnitaClaveSupport::resolver($recepcion);

        $cuentas = [];
        $debes = [];
        $haberes = [];
        $centros = [];
        $monedas = [];
        $cotizaciones = [];
        $observaciones = [];

        $totalBase = round(array_sum(array_column($lineasArticulo, 'importe')), 2);
        if ($totalBase <= 0) {
            throw new RuntimeException('La COM no tiene importe base para prorratear el Dif.');
        }

        $asignado = 0.0;
        $items = array_values($lineasArticulo);
        $ultimo = count($items) - 1;
        foreach ($items as $i => $row) {
            if ($i === $ultimo) {
                $importe = round($importeAbs - $asignado, 2);
            } else {
                $importe = round($importeAbs * ((float) $row['importe'] / $totalBase), 2);
                $asignado += $importe;
            }
            if ($importe <= 0) {
                continue;
            }
            $cuentas[] = (int) $row['cuentacontable_id'];
            $centros[] = (int) ($row['centrocosto_id'] ?? 0);
            $monedas[] = $monedaId;
            $cotizaciones[] = $cotizacion;
            $observaciones[] = $descDif;
            if ($farEsDebe) {
                $debes[] = 0.0;
                $haberes[] = $importe;
            } else {
                $debes[] = $importe;
                $haberes[] = 0.0;
            }
        }

        $cuentas[] = $cuentaProvisionId;
        $centros[] = (int) ($items[0]['centrocosto_id'] ?? 0);
        $monedas[] = $monedaId;
        $cotizaciones[] = $cotizacion;
        $observaciones[] = $descDif;
        if ($farEsDebe) {
            $debes[] = $importeAbs;
            $haberes[] = 0.0;
        } else {
            $debes[] = 0.0;
            $haberes[] = $importeAbs;
        }

        $payload = [
            'empresa_id' => (int) $cp->empresa_id,
            'tipoasiento_id' => (int) $tipoAsiento->id,
            'fecha' => $fecha,
            'comprobante_proveedor_id' => (int) $cp->id,
            'ordencompra_id' => (int) ($cp->ordencompra_id ?? 0) ?: null,
            'recepcionproveedor_id' => $recepcionId,
            'observacion' => $marca,
            'tipo' => $clave['tipo'],
            'letra' => $clave['letra'],
            'sucursal' => $clave['sucursal'],
            'nro' => $clave['nro'],
            'ctav_o_compra' => (int) ($recepcion->ordencompras?->numeroordencompra
                ?? $cp->ordencompras?->numeroordencompra
                ?? 0),
            'sistema_ctav' => 'C',
            'omitir_anita' => true,
            'cuentacontable_ids' => $cuentas,
            'centrocosto_ids' => $centros,
            'moneda_ids' => $monedas,
            'debes' => $debes,
            'haberes' => $haberes,
            'cotizaciones' => $cotizaciones,
            'observaciones' => $observaciones,
        ];

        $asiento = $this->asientoRepository->create($payload);
        if ($asiento === 'Error' || ! $asiento) {
            throw new RuntimeException('No se pudo grabar el asiento Dif. de religue.');
        }
        $asientoId = (int) $asiento->id;
        $this->asientoMovimientoRepository->create($payload, $asientoId);

        $asientoModel = $asiento->fresh();
        if (! $asientoModel) {
            throw new RuntimeException('El asiento Dif. no quedó grabado.');
        }

        $numeroAsiento = trim((string) ($asientoModel->numeroasiento ?? ''));
        if ($numeroAsiento !== '') {
            $payloadAnita = array_merge($payload, [
                'numeroasiento' => $numeroAsiento,
                'omitir_anita' => false,
                'observaciones' => array_map(
                    static fn ($obs) => ComprobanteProveedorAsientoDescripcionSupport::aCtamovDesdeErp((string) $obs),
                    $observaciones
                ),
            ]);
            try {
                $this->asientoRepository->sincronizarCtamovAnita($payloadAnita);
            } catch (Throwable $e) {
                Log::warning('ReligarComVigente: asiento ERP ok, fallo sync Anita', [
                    'asiento_id' => $asientoId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return ['asiento_id' => $asientoId, 'creado' => true];
    }

    private function cargarComprobante(int $id): Comprobante_Proveedor
    {
        $cp = Comprobante_Proveedor::query()
            ->with([
                'comprobante_proveedor_recepciones.recepcion_proveedores',
                'comprobante_proveedor_conceptos.concepto_ivacompras',
                'proveedores',
                'monedas',
                'tipotransaccion_compras',
                'ordencompras',
            ])
            ->find($id);
        if (! $cp) {
            throw new RuntimeException('Comprobante de proveedor inexistente.');
        }

        return $cp;
    }

    /**
     * @return list<int>
     */
    private function idsComVigentesDelOc(int $ocId): array
    {
        $docs = Recepcion_Proveedor::query()
            ->where('ordencompra_id', $ocId)
            ->orderBy('id')
            ->get(['id', 'tipo', 'estado', 'recepcion_referencia_id', 'fecha']);

        $payload = [];
        foreach ($docs as $doc) {
            $cant = (float) DB::table('recepcion_proveedor_articulo')
                ->where('recepcion_proveedor_id', (int) $doc->id)
                ->selectRaw('COALESCE(SUM(cantidad),0) as t')
                ->value('t');
            $payload[] = [
                'id' => (int) $doc->id,
                'tipo' => (string) $doc->tipo,
                'estado' => (string) $doc->estado,
                'recepcion_referencia_id' => $doc->recepcion_referencia_id !== null
                    ? (int) $doc->recepcion_referencia_id
                    : null,
                'cantidad_total' => $cant,
                'fecha' => $doc->fecha ? $doc->fecha->format('Y-m-d') : '',
            ];
        }

        return ComprobanteProveedorComVigenteSupport::idsComVigentes($payload);
    }

    private function netoFacturaComparable(Comprobante_Proveedor $cp): float
    {
        $total = 0.0;
        foreach ($cp->comprobante_proveedor_conceptos as $linea) {
            $concepto = $linea->concepto_ivacompras;
            $tipo = (string) ($concepto?->tipoconcepto ?? '');
            $codigo = (string) ($concepto?->codigo ?? '');
            if (! ComprobanteProveedorConceptoIvaTipos::revierteProvisionCom($tipo, $codigo, false)) {
                continue;
            }
            $monto = round((float) ($linea->monto ?? 0), 2);
            if (! ComprobanteProveedorConceptoIvaTipos::permiteMontoNegativo($tipo, $codigo)) {
                $monto = abs($monto);
            }
            $total += $monto;
        }

        return round($total, 2);
    }

    /**
     * @param  list<int>  $recepcionIds
     */
    private function provisionDeComs(Comprobante_Proveedor $cp, array $recepcionIds): float
    {
        $monedaFacturaId = ComprobanteProveedorMonedaMotor::normalizarMonedaId($cp->moneda_id);
        $fechaFac = $cp->fechacomprobante
            ? substr((string) $cp->fechacomprobante, 0, 10)
            : now()->format('Y-m-d');
        $cotFac = ComprobanteProveedorMonedaMotor::cotizacionValida(
            $monedaFacturaId,
            $cp->cotizacion,
            $fechaFac,
            'la factura del proveedor',
        );

        $total = 0.0;
        foreach ($recepcionIds as $rid) {
            $recepcion = Recepcion_Proveedor::query()->find((int) $rid);
            if (! $recepcion) {
                continue;
            }
            $preview = $this->recepcionAsientoService->previewAsientoContable($recepcion);
            $importeMe = (float) ($preview['total_debe'] ?? 0);
            $total += ComprobanteProveedorImporteComparacionComSupport::desdeRecepcionAFactura(
                $importeMe,
                (int) ($recepcion->moneda_id ?: 1),
                (float) ($recepcion->cotizacion ?: 0),
                $monedaFacturaId,
                $cotFac,
                $recepcion->fecha?->format('Y-m-d'),
                $fechaFac,
            );
        }

        return round($total, 2);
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
}
