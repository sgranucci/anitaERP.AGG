<?php

declare(strict_types=1);

namespace App\Services\Caja;

use App\Models\Caja\Compensacion;
use App\Models\Caja\CompensacionArchivo;
use App\Models\Caja\CompensacionLineaCliente;
use App\Models\Caja\CompensacionLineaProveedor;
use App\Models\Caja\CompensacionVinculo;
use App\Models\Compras\Proveedor_Cuentacorriente;
use App\Models\Compras\Proveedor_Cuentacorriente_Aplicacion;
use App\Models\Ventas\Cliente_Cuentacorriente;
use App\Models\Ventas\Cliente_Cuentacorriente_Aplicacion;
use App\Support\Caja\CompensacionConfigSupport;
use App\Support\Caja\CompensacionPeriodoLockSupport;
use App\Support\Compras\ProveedorCuentacorrienteAplicacionLiquidacionSupport;
use App\Support\Compras\ProveedorCuentacorrienteGrillaSupport;
use App\Support\Configuracion\CotizacionVigenteSupport;
use App\Support\Database\EloquentAuditDeleteSupport;
use App\Support\Database\SqlDialectSupport;
use App\Support\Ventas\ClienteCuentacorrienteGrillaSupport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Ciclo de vida CMP: borrador → posteo (aplicaciones + asiento COMP) → reverso.
 *
 * Las aplicaciones se escriben directo (crédito sintético por leyenda CMP),
 * sin pasar por assertComprobanteAplicable de COA/NC.
 */
final class CompensacionService
{
    public function __construct(
        private readonly CompensacionAsientoService $asientoService,
    ) {
    }

    /**
     * @param  array{
     *   empresa_id:int,
     *   vinculo_id:int,
     *   fecha:string,
     *   moneda_id:int,
     *   cotizacion?:float|string|null,
     *   modo_asiento?:string|null,
     *   observaciones?:?string,
     *   postear?:bool
     * }  $data
     * @param  list<array{cliente_cuentacorriente_id:int,importe_aplicado:float|string}>  $lineasCliente
     * @param  list<array{proveedor_cuentacorriente_id:int,importe_aplicado:float|string}>  $lineasProveedor
     * @param  list<UploadedFile>  $archivos
     */
    public function crear(array $data, array $lineasCliente, array $lineasProveedor, array $archivos = []): Compensacion
    {
        return DB::transaction(function () use ($data, $lineasCliente, $lineasProveedor, $archivos) {
            $cmp = $this->persistirCabeceraYLineas(null, $data, $lineasCliente, $lineasProveedor);
            $this->guardarArchivos($cmp, $archivos);

            if (! empty($data['postear'])) {
                return $this->postear($cmp->fresh(['lineasCliente', 'lineasProveedor']));
            }

            return $cmp->fresh(['lineasCliente', 'lineasProveedor', 'archivos']);
        });
    }

    /**
     * @param  array{
     *   fecha?:string,
     *   cotizacion?:float|string|null,
     *   modo_asiento?:string|null,
     *   observaciones?:?string
     * }  $data
     * @param  list<array{cliente_cuentacorriente_id:int,importe_aplicado:float|string}>  $lineasCliente
     * @param  list<array{proveedor_cuentacorriente_id:int,importe_aplicado:float|string}>  $lineasProveedor
     * @param  list<UploadedFile>  $archivos
     * @param  list<string>  $nombresConservar
     */
    public function actualizarBorrador(
        Compensacion $cmp,
        array $data,
        array $lineasCliente,
        array $lineasProveedor,
        array $archivos = [],
        array $nombresConservar = [],
    ): Compensacion {
        if ($cmp->estado !== Compensacion::ESTADO_BORRADOR && $cmp->estado !== Compensacion::ESTADO_A_APROBAR) {
            throw new RuntimeException('Solo se puede editar una compensación en borrador o a aprobar.');
        }

        return DB::transaction(function () use ($cmp, $data, $lineasCliente, $lineasProveedor, $archivos, $nombresConservar) {
            $payload = array_merge([
                'empresa_id' => (int) $cmp->empresa_id,
                'vinculo_id' => (int) $cmp->vinculo_id,
                'fecha' => $data['fecha'] ?? ($cmp->fecha?->format('Y-m-d') ?? now()->toDateString()),
                'moneda_id' => (int) $cmp->moneda_id,
                'cotizacion' => $data['cotizacion'] ?? $cmp->cotizacion,
                'modo_asiento' => $data['modo_asiento'] ?? $cmp->modo_asiento,
                'observaciones' => array_key_exists('observaciones', $data) ? $data['observaciones'] : $cmp->observaciones,
            ], $data);

            CompensacionLineaCliente::query()->where('compensacion_id', $cmp->id)->get()
                ->each(static fn (CompensacionLineaCliente $l) => $l->delete());
            CompensacionLineaProveedor::query()->where('compensacion_id', $cmp->id)->get()
                ->each(static fn (CompensacionLineaProveedor $l) => $l->delete());

            $cmp = $this->persistirCabeceraYLineas($cmp, $payload, $lineasCliente, $lineasProveedor);
            $this->sincronizarArchivosConservados($cmp, $nombresConservar);
            $this->guardarArchivos($cmp, $archivos);

            return $cmp->fresh(['lineasCliente', 'lineasProveedor', 'archivos']);
        });
    }

    public function postear(Compensacion $cmp, bool $forzarAprobacion = false): Compensacion
    {
        if (! in_array($cmp->estado, [Compensacion::ESTADO_BORRADOR, Compensacion::ESTADO_A_APROBAR], true)) {
            throw new RuntimeException('La compensación no está en estado posteable.');
        }

        $cmp = DB::transaction(function () use ($cmp, $forzarAprobacion) {
            $cmp = Compensacion::query()
                ->whereKey($cmp->id)
                ->lockForUpdate()
                ->with([
                    'lineasCliente.cuentacorriente',
                    'lineasProveedor.cuentacorriente',
                    'vinculo',
                    'acuerdo',
                    'cliente',
                    'proveedor',
                ])
                ->firstOrFail();

            $fecha = $cmp->fecha?->format('Y-m-d') ?? now()->toDateString();
            CompensacionPeriodoLockSupport::assertFechaOperable(
                (int) $cmp->empresa_id,
                $fecha,
                Auth::id() ? (int) Auth::id() : null,
            );

            $this->assertVinculoYAcuerdo($cmp);
            $this->assertLineasCoherentes($cmp);
            $this->assertRetencionSiCorresponde($cmp);
            $this->assertNoVencidasSiCorresponde($cmp);

            $requiere = CompensacionConfigSupport::requiereAprobacion(
                (int) $cmp->empresa_id,
                (int) $cmp->moneda_id,
                (float) $cmp->importe_compensado,
            );
            if ($requiere && $cmp->estado !== Compensacion::ESTADO_A_APROBAR && ! $forzarAprobacion) {
                $cmp->estado = Compensacion::ESTADO_A_APROBAR;
                $cmp->save();
                $nivel = app(CompensacionArbolIntegracionService::class)
                    ->dispararAlEnviarAprobacion((int) $cmp->id);
                if ($nivel === -1) {
                    return Compensacion::query()->with(['lineasCliente', 'lineasProveedor', 'asiento', 'archivos'])
                        ->findOrFail($cmp->id);
                }

                return $cmp->fresh(['lineasCliente', 'lineasProveedor', 'archivos']);
            }

            $efectivo = CompensacionConfigSupport::resolverModoAsientoEfectivo(
                (int) $cmp->empresa_id,
                (string) $cmp->modo_asiento
            );
            if ($efectivo['fallback_directo'] || $cmp->modo_asiento !== $efectivo['modo']) {
                $cmp->modo_asiento = $efectivo['modo'];
                $cmp->save();
            }

            $etiqueta = $cmp->numeroFormateado();
            $importe = round((float) $cmp->importe_compensado, 4);
            $planCli = $this->planFifo($cmp->lineasCliente->all(), $importe, 'cliente');
            $planProv = $this->planFifo($cmp->lineasProveedor->all(), $importe, 'proveedor');

            $creditoCliente = Cliente_Cuentacorriente::query()->create([
                'fecha' => $fecha,
                'fechavencimiento' => $fecha,
                'cliente_id' => $cmp->cliente_id,
                'total' => -$importe,
                'moneda_id' => $cmp->moneda_id,
                'cotizacion' => $cmp->cotizacion,
                'venta_id' => null,
                'cobranza_id' => null,
                'empresa_id' => $cmp->empresa_id,
                'leyenda' => $etiqueta,
            ]);

            $creditoProveedor = Proveedor_Cuentacorriente::query()->create([
                'fecha' => $fecha,
                'fechavencimiento' => $fecha,
                'proveedor_id' => $cmp->proveedor_id,
                'total' => -$importe,
                'moneda_id' => $cmp->moneda_id,
                'cotizacion' => $cmp->cotizacion,
                'empresa_id' => $cmp->empresa_id,
                'comprobante_proveedor_id' => null,
                'pagoproveedor_id' => null,
                'leyenda' => $etiqueta,
            ]);

            $asientoId = $this->asientoService->generar($cmp);

            foreach ($planCli as $item) {
                /** @var CompensacionLineaCliente $linea */
                $linea = $item['linea'];
                $deuda = Cliente_Cuentacorriente::query()
                    ->whereKey($linea->cliente_cuentacorriente_id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $monto = (float) $item['importe'];
                $liq = ProveedorCuentacorrienteAplicacionLiquidacionSupport::liquidar(
                    ['moneda_id' => (int) $deuda->moneda_id, 'cotizacion' => $deuda->cotizacion],
                    ['moneda_id' => (int) $creditoCliente->moneda_id, 'cotizacion' => $creditoCliente->cotizacion],
                    $monto,
                    $cmp->cotizacion,
                );
                $aplDeuda = Cliente_Cuentacorriente_Aplicacion::query()->create([
                    'fecha' => $fecha,
                    'cliente_cuentacorriente_id' => $deuda->id,
                    'total' => -$liq['monto_deuda'],
                    'moneda_id' => $deuda->moneda_id,
                    'cotizacion' => $deuda->cotizacion,
                    'cotizacion_liquidacion' => $liq['cruzada'] ? $liq['cotizacion_liquidacion'] : null,
                    'diferencia_cambio' => $liq['dc'],
                    'asiento_id' => $asientoId,
                    'comprobanteaplicado' => $etiqueta,
                    'empresa_id' => $deuda->empresa_id,
                    'cliente_cuentacorriente_aplicado_id' => $creditoCliente->id,
                ]);
                Cliente_Cuentacorriente_Aplicacion::query()->create([
                    'fecha' => $fecha,
                    'cliente_cuentacorriente_id' => $creditoCliente->id,
                    'total' => $liq['monto_credito'],
                    'moneda_id' => $creditoCliente->moneda_id,
                    'cotizacion' => $creditoCliente->cotizacion,
                    'cotizacion_liquidacion' => $liq['cruzada'] ? $liq['cotizacion_liquidacion'] : null,
                    'diferencia_cambio' => $liq['dc'],
                    'asiento_id' => $asientoId,
                    'ventaaplicado_id' => $deuda->venta_id,
                    'comprobanteaplicado' => $this->etiquetaCcCliente($deuda),
                    'empresa_id' => $creditoCliente->empresa_id,
                    'cliente_cuentacorriente_aplicado_id' => $deuda->id,
                ]);
                $linea->cliente_cuentacorriente_aplicacion_id = $aplDeuda->id;
                $linea->save();
            }

            foreach ($planProv as $item) {
                /** @var CompensacionLineaProveedor $linea */
                $linea = $item['linea'];
                $deuda = Proveedor_Cuentacorriente::query()
                    ->whereKey($linea->proveedor_cuentacorriente_id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $monto = (float) $item['importe'];
                $liq = ProveedorCuentacorrienteAplicacionLiquidacionSupport::liquidar(
                    ['moneda_id' => (int) $deuda->moneda_id, 'cotizacion' => $deuda->cotizacion],
                    ['moneda_id' => (int) $creditoProveedor->moneda_id, 'cotizacion' => $creditoProveedor->cotizacion],
                    $monto,
                    $cmp->cotizacion,
                );
                $aplDeuda = Proveedor_Cuentacorriente_Aplicacion::query()->create([
                    'fecha' => $fecha,
                    'proveedor_cuentacorriente_id' => $deuda->id,
                    'total' => -$liq['monto_deuda'],
                    'moneda_id' => $deuda->moneda_id,
                    'cotizacion' => $deuda->cotizacion,
                    'cotizacion_liquidacion' => $liq['cruzada'] ? $liq['cotizacion_liquidacion'] : null,
                    'diferencia_cambio' => $liq['dc'],
                    'asiento_id' => $asientoId,
                    'comprobante_proveedor_aplicado_id' => null,
                    'comprobanteaplicado' => $etiqueta,
                    'empresa_id' => $deuda->empresa_id,
                    'proveedor_cuentacorriente_aplicado_id' => $creditoProveedor->id,
                ]);
                Proveedor_Cuentacorriente_Aplicacion::query()->create([
                    'fecha' => $fecha,
                    'proveedor_cuentacorriente_id' => $creditoProveedor->id,
                    'total' => $liq['monto_credito'],
                    'moneda_id' => $creditoProveedor->moneda_id,
                    'cotizacion' => $creditoProveedor->cotizacion,
                    'cotizacion_liquidacion' => $liq['cruzada'] ? $liq['cotizacion_liquidacion'] : null,
                    'diferencia_cambio' => $liq['dc'],
                    'asiento_id' => $asientoId,
                    'comprobante_proveedor_aplicado_id' => $deuda->comprobante_proveedor_id,
                    'comprobanteaplicado' => $this->etiquetaCcProveedor($deuda),
                    'empresa_id' => $creditoProveedor->empresa_id,
                    'proveedor_cuentacorriente_aplicado_id' => $deuda->id,
                ]);
                $linea->proveedor_cuentacorriente_aplicacion_id = $aplDeuda->id;
                $linea->save();
            }

            $cmp->asiento_id = $asientoId;
            $cmp->estado = Compensacion::ESTADO_POSTEADA;
            $cmp->anita_estado = CompensacionAnitaSyncService::ESTADO_PENDIENTE;
            $cmp->posteada_en = now();
            $cmp->usuario_id = Auth::id();
            $cmp->save();

            return $cmp->fresh(['lineasCliente', 'lineasProveedor', 'asiento', 'archivos', 'cliente', 'proveedor', 'moneda', 'empresa']);
        });

        if ($cmp->estado === Compensacion::ESTADO_POSTEADA) {
            $synced = app(CompensacionAnitaSyncService::class)->sincronizarDespuesPosteo($cmp);
            $cfgAnita = CompensacionConfigSupport::configParaEmpresa((int) $cmp->empresa_id);
            $rollbackDuro = Schema::hasColumn('compensacion_config', 'anita_rollback_duro')
                && (bool) ($cfgAnita->anita_rollback_duro ?? false);
            if ($rollbackDuro
                && $synced->anita_estado === CompensacionAnitaSyncService::ESTADO_ERROR) {
                $errorAnita = (string) ($synced->anita_ultimo_error ?: 'error Anita desconocido');
                $this->deshacerPosteada($synced, Compensacion::ESTADO_REVERTIDA);
                throw new RuntimeException(
                    'Anita falló al espejar la CMP y se revirtió el posteo ERP (rollback duro): '.$errorAnita
                );
            }
            app(CompensacionMailService::class)->enviarSiCorresponde($cmp->fresh([
                'cliente', 'proveedor', 'moneda', 'empresa', 'asiento',
            ]));
        }

        return $cmp->fresh(['lineasCliente', 'lineasProveedor', 'asiento', 'archivos']);
    }

    /**
     * Marca A_APROBAR → postea (caller con permiso aprobar).
     */
    public function aprobarYPostear(Compensacion $cmp): Compensacion
    {
        if ($cmp->estado !== Compensacion::ESTADO_A_APROBAR && $cmp->estado !== Compensacion::ESTADO_BORRADOR) {
            throw new RuntimeException('La compensación no está pendiente de aprobación.');
        }

        return $this->postear($cmp, true);
    }

    public function revertir(Compensacion $cmp, ?string $fechaYmd = null): Compensacion
    {
        if ($cmp->estado !== Compensacion::ESTADO_POSTEADA) {
            throw new RuntimeException('Solo se puede revertir una compensación posteada.');
        }

        return $this->deshacerPosteada($cmp, Compensacion::ESTADO_REVERTIDA, $fechaYmd);
    }

    /**
     * Anulación física (mismo mes calendario + flag config). Desaplica CC y genera asiento reverso.
     */
    public function anularFisica(Compensacion $cmp, ?string $fechaYmd = null): Compensacion
    {
        if ($cmp->estado !== Compensacion::ESTADO_POSTEADA) {
            throw new RuntimeException('Solo se puede anular una compensación posteada.');
        }
        $cfg = CompensacionConfigSupport::configParaEmpresa((int) $cmp->empresa_id);
        if (! $cfg->permite_anulacion_fisica) {
            throw new RuntimeException('La anulación física no está habilitada en la configuración del módulo.');
        }
        $fechaCmp = $cmp->fecha?->format('Y-m') ?? '';
        $mesActual = now()->format('Y-m');
        if ($fechaCmp !== $mesActual) {
            throw new RuntimeException('La anulación física solo aplica en el mes calendario de la CMP.');
        }

        return $this->deshacerPosteada($cmp, Compensacion::ESTADO_ANULADA, $fechaYmd);
    }

    /**
     * @param  'cliente'|'proveedor'  $tipo
     */
    public function toggleLitigio(string $tipo, int $ccId, bool $enLitigio): array
    {
        if ($tipo === 'cliente') {
            $cc = Cliente_Cuentacorriente::query()->whereKey($ccId)->firstOrFail();
            $cc->en_litigio = $enLitigio;
            $cc->save();

            return [
                'tipo' => 'cliente',
                'id' => (int) $cc->id,
                'en_litigio' => (bool) $cc->en_litigio,
            ];
        }
        if ($tipo === 'proveedor') {
            $cc = Proveedor_Cuentacorriente::query()->whereKey($ccId)->firstOrFail();
            $cc->en_litigio = $enLitigio;
            $cc->save();

            return [
                'tipo' => 'proveedor',
                'id' => (int) $cc->id,
                'en_litigio' => (bool) $cc->en_litigio,
            ];
        }

        throw new RuntimeException('Tipo de cuenta corriente inválido.');
    }

    private function deshacerPosteada(Compensacion $cmp, string $estadoFinal, ?string $fechaYmd = null): Compensacion
    {
        $cmp->loadMissing(['lineasCliente', 'lineasProveedor', 'cliente', 'proveedor', 'moneda', 'empresa']);
        app(CompensacionAnitaSyncService::class)->revertirAntesDeDeshacer($cmp);

        return DB::transaction(function () use ($cmp, $estadoFinal, $fechaYmd) {
            $cmp = Compensacion::query()
                ->whereKey($cmp->id)
                ->lockForUpdate()
                ->with(['lineasCliente', 'lineasProveedor'])
                ->firstOrFail();

            $fecha = $fechaYmd ?: now()->toDateString();
            CompensacionPeriodoLockSupport::assertFechaOperable(
                (int) $cmp->empresa_id,
                $fecha,
                Auth::id() ? (int) Auth::id() : null,
            );

            $etiqueta = $cmp->numeroFormateado();
            $reverso = $this->asientoService->revertir($cmp, $fecha);
            $asientoId = (int) $cmp->asiento_id;

            EloquentAuditDeleteSupport::each(
                Cliente_Cuentacorriente_Aplicacion::query()->where('asiento_id', $asientoId)
            );
            EloquentAuditDeleteSupport::each(
                Proveedor_Cuentacorriente_Aplicacion::query()->where('asiento_id', $asientoId)
            );

            EloquentAuditDeleteSupport::each(
                Cliente_Cuentacorriente::query()
                    ->where('empresa_id', $cmp->empresa_id)
                    ->where('cliente_id', $cmp->cliente_id)
                    ->where('leyenda', $etiqueta)
                    ->where('total', '<', 0)
                    ->whereNull('venta_id')
                    ->where(function ($q) {
                        $q->whereNull('cobranza_id')->orWhere('cobranza_id', 0);
                    })
            );
            EloquentAuditDeleteSupport::each(
                Proveedor_Cuentacorriente::query()
                    ->where('empresa_id', $cmp->empresa_id)
                    ->where('proveedor_id', $cmp->proveedor_id)
                    ->where('leyenda', $etiqueta)
                    ->where('total', '<', 0)
                    ->whereNull('comprobante_proveedor_id')
                    ->whereNull('pagoproveedor_id')
            );

            foreach ($cmp->lineasCliente as $linea) {
                $linea->cliente_cuentacorriente_aplicacion_id = null;
                $linea->save();
            }
            foreach ($cmp->lineasProveedor as $linea) {
                $linea->proveedor_cuentacorriente_aplicacion_id = null;
                $linea->save();
            }

            $cmp->asiento_reverso_id = (int) ($reverso['asiento_id'] ?? 0) ?: null;
            $cmp->estado = $estadoFinal;
            $cmp->anita_estado = 'PENDIENTE';
            $cmp->revertida_en = now();
            $cmp->save();

            return $cmp->fresh(['asiento', 'archivos']);
        });
    }

    /**
     * @param  list<array{cliente_cuentacorriente_id:int,importe_aplicado:float|string}>  $lineasCliente
     * @param  list<array{proveedor_cuentacorriente_id:int,importe_aplicado:float|string}>  $lineasProveedor
     * @return array{ok:bool,importe_cxc:float,importe_cxp:float,importe_compensado:float,avisos:list<string>,errores:list<string>}
     */
    public function preview(array $data, array $lineasCliente, array $lineasProveedor): array
    {
        $avisos = [];
        $errores = [];
        try {
            $norm = $this->normalizarLineasYTotales($data, $lineasCliente, $lineasProveedor);
        } catch (RuntimeException $e) {
            return [
                'ok' => false,
                'importe_cxc' => 0.0,
                'importe_cxp' => 0.0,
                'importe_compensado' => 0.0,
                'avisos' => [],
                'errores' => [$e->getMessage()],
            ];
        }

        $empresaId = (int) ($data['empresa_id'] ?? 0);
        $monedaId = (int) ($data['moneda_id'] ?? 0);
        $importe = $norm['importe_compensado'];
        if (CompensacionConfigSupport::requiereAprobacion($empresaId, $monedaId, $importe)) {
            $avisos[] = 'El importe supera el umbral: la CMP quedará a aprobar antes de postear.';
        }
        $efectivo = CompensacionConfigSupport::resolverModoAsientoEfectivo(
            $empresaId,
            (string) ($data['modo_asiento'] ?? CompensacionConfigSupport::MODO_PUENTE)
        );
        if ($efectivo['fallback_directo']) {
            $avisos[] = 'Sin cuenta puente: el asiento se imputará DIRECTO (deudores ↔ proveedores).';
        }

        $cfg = CompensacionConfigSupport::configParaEmpresa($empresaId);
        if ($cfg->bloquea_si_retencion) {
            try {
                $this->assertRetencionSiCorrespondeDatos($empresaId, (int) ($data['vinculo_id'] ?? 0));
            } catch (RuntimeException $e) {
                $errores[] = $e->getMessage();
            }
        }

        $fecha = (string) ($data['fecha'] ?? now()->toDateString());
        $noVencidas = $this->contarNoVencidasMarcadas($norm['lineas_cliente'], $norm['lineas_proveedor'], $fecha);
        if ($noVencidas > 0) {
            $avisos[] = 'Hay '.$noVencidas.' comprobante(s) aún no vencido(s) en la selección.';
        }
        $residual = (float) ($norm['residual'] ?? 0);
        if ($residual > 0.01) {
            $lado = ($norm['residual_lado'] ?? '') === 'cliente' ? 'CXC' : 'CXP';
            $avisos[] = 'Residual '.$residual.' en '.$lado.': tras postear se podrá generar borrador de cobranza u OP.';
        }

        return [
            'ok' => $errores === [],
            'importe_cxc' => $norm['importe_cxc'],
            'importe_cxp' => $norm['importe_cxp'],
            'importe_compensado' => $importe,
            'residual' => $residual,
            'residual_lado' => $norm['residual_lado'] ?? null,
            'modo_asiento_efectivo' => $efectivo['modo'],
            'fallback_directo' => $efectivo['fallback_directo'],
            'avisos' => $avisos,
            'errores' => $errores,
        ];
    }

    /**
     * @param  list<UploadedFile>  $archivos
     */
    public function guardarArchivos(Compensacion $cmp, array $archivos): void
    {
        foreach ($archivos as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }
            $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $file->getClientOriginalName()) ?: 'archivo';
            $file->storeAs('public/archivos/compensacion/'.$cmp->id, $safe);
            CompensacionArchivo::query()->create([
                'compensacion_id' => $cmp->id,
                'nombrearchivo' => $safe,
                'mime' => $file->getClientMimeType(),
                'size' => $file->getSize(),
            ]);
        }
    }

    /**
     * @param  list<string>  $nombresConservar
     */
    public function sincronizarArchivosConservados(Compensacion $cmp, array $nombresConservar): void
    {
        $cmp->archivos()->get()->each(function (CompensacionArchivo $arch) use ($nombresConservar) {
            if (in_array($arch->nombrearchivo, $nombresConservar, true)) {
                return;
            }
            Storage::delete($arch->storagePath());
            $arch->delete();
        });
    }

    /**
     * @param  array{
     *   empresa_id:int,
     *   vinculo_id:int,
     *   fecha:string,
     *   moneda_id:int,
     *   cotizacion?:float|string|null,
     *   modo_asiento?:string|null,
     *   observaciones?:?string
     * }  $data
     * @param  list<array{cliente_cuentacorriente_id:int,importe_aplicado:float|string}>  $lineasCliente
     * @param  list<array{proveedor_cuentacorriente_id:int,importe_aplicado:float|string}>  $lineasProveedor
     */
    private function persistirCabeceraYLineas(
        ?Compensacion $existente,
        array $data,
        array $lineasCliente,
        array $lineasProveedor,
    ): Compensacion {
        $empresaId = (int) $data['empresa_id'];
        $vinculoId = (int) $data['vinculo_id'];
        $fecha = (string) $data['fecha'];
        $monedaId = (int) $data['moneda_id'];

        CompensacionPeriodoLockSupport::assertFechaOperable(
            $empresaId,
            $fecha,
            Auth::id() ? (int) Auth::id() : null,
        );

        $vinculo = CompensacionVinculo::query()
            ->with('acuerdos')
            ->whereKey($vinculoId)
            ->where('empresa_id', $empresaId)
            ->first();
        if ($vinculo === null || ! $vinculo->activo) {
            throw new RuntimeException('El vínculo no existe o no está activo.');
        }
        $acuerdo = $vinculo->acuerdoActivo();
        if ($acuerdo === null || ! $acuerdo->estaVigente($fecha)) {
            throw new RuntimeException('No hay acuerdo activo vigente para esa fecha.');
        }

        $norm = $this->normalizarLineasYTotales($data, $lineasCliente, $lineasProveedor);
        $cfg = CompensacionConfigSupport::configParaEmpresa($empresaId);
        $modo = strtoupper((string) ($data['modo_asiento'] ?? $cfg->modo_asiento_default ?: CompensacionConfigSupport::MODO_PUENTE));
        if (! in_array($modo, [CompensacionConfigSupport::MODO_PUENTE, CompensacionConfigSupport::MODO_DIRECTO], true)) {
            $modo = CompensacionConfigSupport::MODO_PUENTE;
        }

        $cotizacion = $this->resolverCotizacion($monedaId, $data['cotizacion'] ?? null, $fecha);

        if ($existente) {
            $cmp = $existente;
            $cmp->fill([
                'fecha' => $fecha,
                'acuerdo_id' => $acuerdo->id,
                'cotizacion' => $cotizacion,
                'importe_compensado' => $norm['importe_compensado'],
                'importe_cxc_marcado' => $norm['importe_cxc'],
                'importe_cxp_marcado' => $norm['importe_cxp'],
                'modo_asiento' => $modo,
                'observaciones' => $data['observaciones'] ?? null,
                'estado' => Compensacion::ESTADO_BORRADOR,
            ]);
            $cmp->save();
        } else {
            $numero = $this->siguienteNumero($empresaId);
            $cmp = Compensacion::query()->create([
                'empresa_id' => $empresaId,
                'numero' => $numero,
                'fecha' => $fecha,
                'vinculo_id' => $vinculo->id,
                'acuerdo_id' => $acuerdo->id,
                'cliente_id' => $vinculo->cliente_id,
                'proveedor_id' => $vinculo->proveedor_id,
                'moneda_id' => $monedaId,
                'cotizacion' => $cotizacion,
                'importe_compensado' => $norm['importe_compensado'],
                'importe_cxc_marcado' => $norm['importe_cxc'],
                'importe_cxp_marcado' => $norm['importe_cxp'],
                'modo_asiento' => $modo,
                'estado' => Compensacion::ESTADO_BORRADOR,
                'anita_estado' => 'NA',
                'observaciones' => $data['observaciones'] ?? null,
                'usuario_id' => Auth::id(),
            ]);
        }

        foreach ($norm['lineas_cliente'] as $linea) {
            CompensacionLineaCliente::query()->create([
                'compensacion_id' => $cmp->id,
                'cliente_cuentacorriente_id' => $linea['id'],
                'importe_aplicado' => $linea['importe'],
                'cotizacion' => $linea['cotizacion'],
            ]);
        }
        foreach ($norm['lineas_proveedor'] as $linea) {
            CompensacionLineaProveedor::query()->create([
                'compensacion_id' => $cmp->id,
                'proveedor_cuentacorriente_id' => $linea['id'],
                'importe_aplicado' => $linea['importe'],
                'cotizacion' => $linea['cotizacion'],
            ]);
        }

        return $cmp;
    }

    /**
     * @param  list<array{cliente_cuentacorriente_id:int,importe_aplicado:float|string}>  $lineasCliente
     * @param  list<array{proveedor_cuentacorriente_id:int,importe_aplicado:float|string}>  $lineasProveedor
     * @return array{
     *   importe_cxc:float,
     *   importe_cxp:float,
     *   importe_compensado:float,
     *   lineas_cliente:list<array{id:int,importe:float,cotizacion:float}>,
     *   lineas_proveedor:list<array{id:int,importe:float,cotizacion:float}>
     * }
     */
    private function normalizarLineasYTotales(array $data, array $lineasCliente, array $lineasProveedor): array
    {
        $empresaId = (int) ($data['empresa_id'] ?? 0);
        $monedaId = (int) ($data['moneda_id'] ?? 0);
        $vinculoId = (int) ($data['vinculo_id'] ?? 0);
        $vinculo = CompensacionVinculo::query()->find($vinculoId);
        if ($vinculo === null) {
            throw new RuntimeException('Vínculo inválido.');
        }

        $normCli = [];
        $sumCli = 0.0;
        foreach ($lineasCliente as $fila) {
            $id = (int) ($fila['cliente_cuentacorriente_id'] ?? 0);
            $importe = round((float) str_replace(',', '.', (string) ($fila['importe_aplicado'] ?? 0)), 4);
            if ($id <= 0 || $importe <= 0) {
                continue;
            }
            $cc = Cliente_Cuentacorriente::query()
                ->addSelect([
                    'cliente_cuentacorriente.*',
                    'aplicado' => Cliente_Cuentacorriente_Aplicacion::query()
                        ->selectRaw('SUM(total)')
                        ->whereColumn('cliente_cuentacorriente_id', 'cliente_cuentacorriente.id'),
                ])
                ->whereKey($id)
                ->first();
            if ($cc === null
                || (int) $cc->empresa_id !== $empresaId
                || (int) $cc->cliente_id !== (int) $vinculo->cliente_id
                || (int) $cc->moneda_id !== $monedaId
            ) {
                throw new RuntimeException('Línea CXC #'.$id.' no pertenece al vínculo/empresa/moneda.');
            }
            if ((bool) ($cc->en_litigio ?? false)) {
                throw new RuntimeException('La CXC #'.$id.' está en litigio y no se puede compensar.');
            }
            $saldo = abs(ClienteCuentacorrienteGrillaSupport::saldoPendiente(
                (float) $cc->total,
                (float) ($cc->aplicado ?? 0)
            ));
            if ($importe > $saldo + SqlDialectSupport::TOLERANCIA_SALDO_CC_CLIENTE) {
                throw new RuntimeException('Importe CXC #'.$id.' supera el saldo pendiente ('.$saldo.').');
            }
            $normCli[] = ['id' => $id, 'importe' => $importe, 'cotizacion' => (float) ($cc->cotizacion ?? 1)];
            $sumCli += $importe;
        }

        $normProv = [];
        $sumProv = 0.0;
        foreach ($lineasProveedor as $fila) {
            $id = (int) ($fila['proveedor_cuentacorriente_id'] ?? 0);
            $importe = round((float) str_replace(',', '.', (string) ($fila['importe_aplicado'] ?? 0)), 4);
            if ($id <= 0 || $importe <= 0) {
                continue;
            }
            $cc = Proveedor_Cuentacorriente::query()
                ->addSelect([
                    'proveedor_cuentacorriente.*',
                    'aplicado' => Proveedor_Cuentacorriente_Aplicacion::query()
                        ->selectRaw('SUM(total)')
                        ->whereColumn('proveedor_cuentacorriente_id', 'proveedor_cuentacorriente.id'),
                ])
                ->whereKey($id)
                ->first();
            if ($cc === null
                || (int) $cc->empresa_id !== $empresaId
                || (int) $cc->proveedor_id !== (int) $vinculo->proveedor_id
                || (int) $cc->moneda_id !== $monedaId
            ) {
                throw new RuntimeException('Línea CXP #'.$id.' no pertenece al vínculo/empresa/moneda.');
            }
            if ((bool) ($cc->en_litigio ?? false)) {
                throw new RuntimeException('La CXP #'.$id.' está en litigio y no se puede compensar.');
            }
            $saldo = abs(ProveedorCuentacorrienteGrillaSupport::saldoPendiente(
                (float) $cc->total,
                (float) ($cc->aplicado ?? 0)
            ));
            if ($importe > $saldo + 0.01) {
                throw new RuntimeException('Importe CXP #'.$id.' supera el saldo pendiente ('.$saldo.').');
            }
            $normProv[] = ['id' => $id, 'importe' => $importe, 'cotizacion' => (float) ($cc->cotizacion ?? 1)];
            $sumProv += $importe;
        }

        $sumCli = round($sumCli, 4);
        $sumProv = round($sumProv, 4);
        if ($sumCli <= 0 || $sumProv <= 0) {
            throw new RuntimeException('Hay que marcar al menos una deuda CXC y una CXP con importe.');
        }
        $compensado = round(min($sumCli, $sumProv), 4);

        return [
            'importe_cxc' => $sumCli,
            'importe_cxp' => $sumProv,
            'importe_compensado' => $compensado,
            'lineas_cliente' => $normCli,
            'lineas_proveedor' => $normProv,
            'residual' => round(abs($sumCli - $sumProv), 4),
            'residual_lado' => $sumCli > $sumProv + 0.01
                ? 'cliente'
                : ($sumProv > $sumCli + 0.01 ? 'proveedor' : null),
        ];
    }

    /**
     * FIFO hasta el importe compensado (el excedente queda como residual).
     *
     * @param  list<CompensacionLineaCliente|CompensacionLineaProveedor>  $lineas
     * @return list<array{linea:CompensacionLineaCliente|CompensacionLineaProveedor,importe:float}>
     */
    private function planFifo(array $lineas, float $tope, string $lado): array
    {
        $restante = round($tope, 4);
        $plan = [];
        foreach ($lineas as $linea) {
            if ($restante <= 0.0001) {
                break;
            }
            $marcado = round((float) $linea->importe_aplicado, 4);
            if ($marcado <= 0) {
                continue;
            }
            $tomar = min($marcado, $restante);
            if ($tomar <= 0.0001) {
                continue;
            }
            $plan[] = ['linea' => $linea, 'importe' => round($tomar, 4)];
            $restante = round($restante - $tomar, 4);
        }
        if ($plan === []) {
            throw new RuntimeException('No hay líneas '.$lado.' para aplicar el importe compensado.');
        }

        return $plan;
    }

    private function assertVinculoYAcuerdo(Compensacion $cmp): void
    {
        $vinculo = $cmp->vinculo;
        if ($vinculo === null || ! $vinculo->activo) {
            throw new RuntimeException('El vínculo no está activo.');
        }
        $acuerdo = $cmp->acuerdo ?? $vinculo->acuerdoActivo();
        $fecha = $cmp->fecha?->format('Y-m-d') ?? now()->toDateString();
        if ($acuerdo === null || ! $acuerdo->estaVigente($fecha)) {
            throw new RuntimeException('El acuerdo no está vigente en la fecha de la CMP.');
        }
    }

    private function assertLineasCoherentes(Compensacion $cmp): void
    {
        if ($cmp->lineasCliente->isEmpty() || $cmp->lineasProveedor->isEmpty()) {
            throw new RuntimeException('La compensación no tiene líneas CXC/CXP.');
        }
        $data = [
            'empresa_id' => (int) $cmp->empresa_id,
            'vinculo_id' => (int) $cmp->vinculo_id,
            'moneda_id' => (int) $cmp->moneda_id,
        ];
        $lineasCli = $cmp->lineasCliente->map(fn ($l) => [
            'cliente_cuentacorriente_id' => (int) $l->cliente_cuentacorriente_id,
            'importe_aplicado' => (float) $l->importe_aplicado,
        ])->all();
        $lineasProv = $cmp->lineasProveedor->map(fn ($l) => [
            'proveedor_cuentacorriente_id' => (int) $l->proveedor_cuentacorriente_id,
            'importe_aplicado' => (float) $l->importe_aplicado,
        ])->all();
        $this->normalizarLineasYTotales($data, $lineasCli, $lineasProv);
    }

    private function assertRetencionSiCorresponde(Compensacion $cmp): void
    {
        $this->assertRetencionSiCorrespondeDatos((int) $cmp->empresa_id, (int) $cmp->vinculo_id);
    }

    private function assertRetencionSiCorrespondeDatos(int $empresaId, int $vinculoId): void
    {
        $cfg = CompensacionConfigSupport::configParaEmpresa($empresaId);
        if (! $cfg->bloquea_si_retencion) {
            return;
        }
        $vinculo = CompensacionVinculo::query()
            ->with(['cliente:id,retieneiva', 'proveedor:id,retieneiva,retieneganancia,retienesuss'])
            ->find($vinculoId);
        if ($vinculo === null) {
            return;
        }
        $cli = (bool) ($vinculo->cliente->retieneiva ?? false);
        $prov = (bool) ($vinculo->proveedor->retieneiva ?? false)
            || (bool) ($vinculo->proveedor->retieneganancia ?? false)
            || (bool) ($vinculo->proveedor->retienesuss ?? false);
        if ($cli || $prov) {
            throw new RuntimeException(
                'La configuración bloquea compensar cuando el cliente o el proveedor retiene impuestos.'
            );
        }
    }

    private function assertNoVencidasSiCorresponde(Compensacion $cmp): void
    {
        $acuerdo = $cmp->acuerdo;
        $permite = $acuerdo?->permite_no_vencidas;
        if ($permite === null) {
            $permite = (bool) CompensacionConfigSupport::configParaEmpresa((int) $cmp->empresa_id)
                ->permite_no_vencidas_default;
        }
        if ($permite) {
            return;
        }
        $fecha = $cmp->fecha?->format('Y-m-d') ?? now()->toDateString();
        foreach ($cmp->lineasCliente as $linea) {
            $vto = $linea->cuentacorriente?->fechavencimiento;
            if ($vto && $vto->format('Y-m-d') > $fecha) {
                throw new RuntimeException('Hay CXC no vencidas y el acuerdo/config no las permite.');
            }
        }
        foreach ($cmp->lineasProveedor as $linea) {
            $vto = $linea->cuentacorriente?->fechavencimiento;
            if ($vto && $vto->format('Y-m-d') > $fecha) {
                throw new RuntimeException('Hay CXP no vencidas y el acuerdo/config no las permite.');
            }
        }
    }

    /**
     * @param  list<array{id:int,importe:float,cotizacion:float}>  $lineasCli
     * @param  list<array{id:int,importe:float,cotizacion:float}>  $lineasProv
     */
    private function contarNoVencidasMarcadas(array $lineasCli, array $lineasProv, string $fechaYmd): int
    {
        $n = 0;
        $cliIds = array_column($lineasCli, 'id');
        if ($cliIds !== []) {
            $n += Cliente_Cuentacorriente::query()
                ->whereIn('id', $cliIds)
                ->whereDate('fechavencimiento', '>', $fechaYmd)
                ->count();
        }
        $provIds = array_column($lineasProv, 'id');
        if ($provIds !== []) {
            $n += Proveedor_Cuentacorriente::query()
                ->whereIn('id', $provIds)
                ->whereDate('fechavencimiento', '>', $fechaYmd)
                ->count();
        }

        return (int) $n;
    }

    private function siguienteNumero(int $empresaId): int
    {
        $max = (int) Compensacion::query()
            ->where('empresa_id', $empresaId)
            ->lockForUpdate()
            ->max('numero');

        return $max + 1;
    }

    private function resolverCotizacion(int $monedaId, mixed $cotizacionInput, string $fechaYmd): float
    {
        $cot = (float) str_replace(',', '.', (string) ($cotizacionInput ?? 0));
        if ($cot > 1.0001) {
            return $cot;
        }
        if ($monedaId <= 1) {
            return 1.0;
        }
        $vigente = CotizacionVigenteSupport::ventaValor($fechaYmd, $monedaId);
        if ($vigente <= 0) {
            throw new RuntimeException('No hay cotización vigente para la moneda en la fecha '.$fechaYmd.'.');
        }

        return (float) $vigente;
    }

    private function etiquetaCcCliente(Cliente_Cuentacorriente $cc): string
    {
        $cc->loadMissing('ventas:id,codigo');
        $codigo = trim((string) ($cc->ventas->codigo ?? ''));

        return $codigo !== '' ? $codigo : ('CC #'.$cc->id);
    }

    private function etiquetaCcProveedor(Proveedor_Cuentacorriente $cc): string
    {
        $cc->loadMissing(['comprobante_proveedores.tipotransaccion_compras:id,abreviatura']);
        $comp = $cc->comprobante_proveedores;
        if ($comp) {
            $abr = $comp->tipotransaccion_compras->abreviatura ?? 'COM';

            return trim($abr.' '.($comp->letra ?? '').'-'.($comp->sucursal ?? '').'-'.($comp->numerocomprobante ?? ''));
        }

        return 'CC #'.$cc->id;
    }
}
