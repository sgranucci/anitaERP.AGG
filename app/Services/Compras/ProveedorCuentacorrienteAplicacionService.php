<?php

namespace App\Services\Compras;

use App\Models\Compras\AplicacionCcProveedorComprobante;
use App\Models\Compras\Proveedor_Cuentacorriente;
use App\Models\Compras\Proveedor_Cuentacorriente_Aplicacion;
use App\Services\Configuracion\ModuloAvisoService;
use App\Support\Compras\ProveedorCuentacorrienteAplicacionDcSupport;
use App\Support\Compras\ProveedorCuentacorrienteAplicacionFilaSupport;
use App\Support\Compras\ProveedorCuentacorrienteAplicacionLiquidacionSupport;
use App\Support\Compras\ProveedorCuentacorrienteAplicacionMatcherSupport;
use App\Support\Compras\ProveedorCuentacorrienteGrillaSupport;
use App\Support\Database\SqlDialectSupport;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Aplica NC y pagos a cuenta contra facturas adeudadas.
 * Subledger siempre; asiento de DC solo si las cotizaciones difieren.
 * Después del commit MySQL espeja a Anita: aplmovp + promov.prov_t_pagado.
 */
class ProveedorCuentacorrienteAplicacionService
{
    public function __construct(
        private ProveedorCuentacorrienteAplicacionAsientoService $asientoDcService,
        private ProveedorCuentacorrienteAplicacionAnitaSyncService $anitaSyncService,
        private ModuloAvisoService $moduloAvisoService,
        private AplicacionCcProveedorComprobanteService $comprobanteService,
    ) {}

    /**
     * @param  list<array{credito_id:int,deuda_id:int,monto:float,cotizacion_liquidacion?:float|null}>  $lineas
     * @return array{aplicadas:int, monto:float, dc:float, asientos_dc:int, ids: list<int>, avisos_reclasificacion: list<int>, avisos_reclasificacion_omitida: list<int>, comprobantes: list<array{id:int,numero:string}>}
     */
    public function aplicar(int $proveedorId, string $fecha, array $lineas): array
    {
        $fecha = substr($fecha, 0, 10);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            throw new RuntimeException('Fecha de aplicación inválida.');
        }

        $this->assertNoCancelaBloqueadasConPagos($lineas);

        $resultado = DB::transaction(function () use ($proveedorId, $fecha, $lineas) {
            $ids = [];
            foreach ($lineas as $linea) {
                $ids[] = (int) ($linea['credito_id'] ?? 0);
                $ids[] = (int) ($linea['deuda_id'] ?? 0);
            }
            $ids = array_values(array_unique(array_filter($ids)));
            if ($ids === []) {
                throw new RuntimeException('Indique al menos una línea a aplicar.');
            }

            /** @var \Illuminate\Support\Collection<int, Proveedor_Cuentacorriente> $bloqueados */
            $bloqueados = Proveedor_Cuentacorriente::query()
                ->with([
                    'comprobante_proveedores.tipotransaccion_compras',
                    'comprobante_proveedores.ordencompras.ordencompra_articulos',
                    'comprobante_proveedores.proveedores',
                    'pagoproveedores',
                    'proveedores',
                    'monedas',
                    'empresas',
                ])
                ->where('proveedor_id', $proveedorId)
                ->whereIn('id', $ids)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $aplicados = $this->sumasAplicadas($ids);

            $creditosById = [];
            $deudasById = [];
            foreach ($bloqueados as $cc) {
                $fila = ProveedorCuentacorrienteAplicacionFilaSupport::desdeModelo(
                    $this->conAplicado($cc, (float) ($aplicados[$cc->id] ?? 0))
                );
                if ($fila['lado'] === 'credito') {
                    $creditosById[$fila['id']] = $fila;
                } else {
                    $deudasById[$fila['id']] = $fila;
                }
            }

            $errores = ProveedorCuentacorrienteAplicacionMatcherSupport::validarLineas(
                $creditosById,
                $deudasById,
                $lineas,
                $fecha
            );
            if ($errores !== []) {
                throw new RuntimeException(implode(' ', $errores));
            }

            $creadas = 0;
            $montoTotal = 0.0;
            $dcTotal = 0.0;
            $asientosDc = 0;
            $idsAplicacion = [];
            $avisosReclasificacion = [];
            $avisosReclasificacionOmitida = [];
            $paresComprobante = [];

            foreach ($lineas as $linea) {
                $cid = (int) $linea['credito_id'];
                $did = (int) $linea['deuda_id'];
                $monto = round(abs((float) $linea['monto']), 4);
                $credito = $bloqueados->get($cid);
                $deuda = $bloqueados->get($did);
                if ($credito === null || $deuda === null) {
                    throw new RuntimeException('Movimiento de cuenta corriente no encontrado.');
                }

                $liq = ProveedorCuentacorrienteAplicacionLiquidacionSupport::liquidar(
                    [
                        'moneda_id' => (int) $deuda->moneda_id,
                        'cotizacion' => $deuda->cotizacion,
                    ],
                    [
                        'moneda_id' => (int) $credito->moneda_id,
                        'cotizacion' => $credito->cotizacion,
                    ],
                    $monto,
                    $linea['cotizacion_liquidacion'] ?? null
                );
                $dc = $liq['dc'];
                $asientoId = $this->asientoDcService->generarSiCorresponde(
                    $deuda,
                    $credito,
                    $dc,
                    $fecha,
                    $liq
                );

                $etiquetaCredito = ProveedorCuentacorrienteAplicacionFilaSupport::etiqueta(
                    $credito,
                    ProveedorCuentacorrienteAplicacionFilaSupport::tipo($credito, 'credito')
                );
                $etiquetaDeuda = ProveedorCuentacorrienteAplicacionFilaSupport::etiqueta(
                    $deuda,
                    ProveedorCuentacorrienteAplicacionFilaSupport::tipo($deuda, 'deuda')
                );

                $aplDeuda = Proveedor_Cuentacorriente_Aplicacion::query()->create([
                    'fecha' => $fecha,
                    'proveedor_cuentacorriente_id' => $deuda->id,
                    'total' => -$liq['monto_deuda'],
                    'moneda_id' => $deuda->moneda_id,
                    'cotizacion' => $deuda->cotizacion,
                    'cotizacion_liquidacion' => $liq['cruzada'] ? $liq['cotizacion_liquidacion'] : null,
                    'diferencia_cambio' => $dc,
                    'asiento_id' => $asientoId,
                    'comprobanteaplicado' => $etiquetaCredito,
                    'comprobante_proveedor_aplicado_id' => $credito->comprobante_proveedor_id,
                    'empresa_id' => $deuda->empresa_id,
                    'proveedor_cuentacorriente_aplicado_id' => $credito->id,
                ]);
                $aplCredito = Proveedor_Cuentacorriente_Aplicacion::query()->create([
                    'fecha' => $fecha,
                    'proveedor_cuentacorriente_id' => $credito->id,
                    'total' => $liq['monto_credito'],
                    'moneda_id' => $credito->moneda_id,
                    'cotizacion' => $credito->cotizacion,
                    'cotizacion_liquidacion' => $liq['cruzada'] ? $liq['cotizacion_liquidacion'] : null,
                    'diferencia_cambio' => $dc,
                    'asiento_id' => $asientoId,
                    'comprobanteaplicado' => $etiquetaDeuda,
                    'comprobante_proveedor_aplicado_id' => $deuda->comprobante_proveedor_id,
                    'empresa_id' => $credito->empresa_id,
                    'proveedor_cuentacorriente_aplicado_id' => $deuda->id,
                ]);

                if ($this->asientoDcService->esReclasificacionOmitida($deuda, $credito)) {
                    $avisosReclasificacionOmitida[] = (int) $aplDeuda->id;
                }

                $idsAplicacion[] = (int) $aplDeuda->id;
                $idsAplicacion[] = (int) $aplCredito->id;
                $paresComprobante[] = [
                    'empresa_id' => (int) $deuda->empresa_id,
                    'aplicacion_deuda_id' => (int) $aplDeuda->id,
                    'aplicacion_credito_id' => (int) $aplCredito->id,
                    'deuda_cc_id' => (int) $deuda->id,
                    'credito_cc_id' => (int) $credito->id,
                    'deuda_etiqueta' => $etiquetaDeuda,
                    'credito_etiqueta' => $etiquetaCredito,
                    'monto_deuda' => $liq['monto_deuda'],
                    'moneda_deuda_id' => (int) $deuda->moneda_id,
                    'cotizacion_deuda' => $deuda->cotizacion,
                    'monto_credito' => $liq['monto_credito'],
                    'moneda_credito_id' => (int) $credito->moneda_id,
                    'cotizacion_credito' => $credito->cotizacion,
                    'cotizacion_liquidacion' => $liq['cruzada'] ? $liq['cotizacion_liquidacion'] : null,
                    'valor_local_deuda' => $liq['valor_local_deuda'],
                    'diferencia_cambio' => $dc,
                    'asiento_id' => $asientoId ?: null,
                ];
                $creadas++;
                $montoTotal += $monto;
                $dcTotal += $dc;
                if ($asientoId) {
                    $asientosDc++;
                    if ($this->asientoDcService->esReclasificacionNoAnticipo($deuda, $credito)) {
                        $avisosReclasificacion[] = (int) $aplDeuda->id;
                    }
                }
            }

            $comprobantes = $this->comprobanteService->emitir($proveedorId, $fecha, $paresComprobante);

            return [
                'aplicadas' => $creadas,
                'monto' => round($montoTotal, 4),
                'dc' => round($dcTotal, 4),
                'asientos_dc' => $asientosDc,
                'ids' => $idsAplicacion,
                'avisos_reclasificacion' => $avisosReclasificacion,
                'avisos_reclasificacion_omitida' => $avisosReclasificacionOmitida,
                'comprobantes' => array_map(static fn (AplicacionCcProveedorComprobante $c) => [
                    'id' => (int) $c->id,
                    'numero' => $c->numeroFormateado(),
                ], $comprobantes),
            ];
        });

        try {
            $this->anitaSyncService->syncPorIdsAplicacion($resultado['ids']);
        } catch (Throwable $e) {
            throw new RuntimeException(
                'La aplicación quedó grabada en anitaERP pero no se reflejó en Anita (promov/aplmovp): '.$e->getMessage()
            );
        }

        foreach ($resultado['avisos_reclasificacion'] as $aplicacionId) {
            $this->moduloAvisoService->enviar('compras', 'aplicacion_cc_reclasificacion', $aplicacionId);
        }
        foreach ($resultado['avisos_reclasificacion_omitida'] as $aplicacionId) {
            $this->moduloAvisoService->enviar('compras', 'aplicacion_cc_reclasificacion_omitida', $aplicacionId);
        }

        return $resultado;
    }

    /**
     * Revierte un par de aplicaciones generado por este proceso (no OP).
     * Si el par está en un comprobante emitido, se revierten todos sus pares y el comprobante queda ANULADO.
     */
    public function desaplicar(int $aplicacionId, int $proveedorId): ?AplicacionCcProveedorComprobante
    {
        $snapshots = [];
        $anulado = null;

        DB::transaction(function () use ($aplicacionId, $proveedorId, &$snapshots, &$anulado) {
            $comprobante = $this->comprobanteService->comprobanteVigenteDeAplicacion($aplicacionId);
            $raices = [$aplicacionId];
            if ($comprobante !== null) {
                if ((int) $comprobante->proveedor_id !== $proveedorId) {
                    throw new RuntimeException('El comprobante de aplicación no pertenece al proveedor indicado.');
                }
                $raices = $this->comprobanteService->raicesAplicacion($comprobante);
            }

            foreach ($raices as $raizId) {
                $snapshot = $this->desaplicarParEnTransaccion($raizId, $proveedorId, $comprobante !== null);
                if ($snapshot !== null) {
                    $snapshots[] = $snapshot;
                }
            }

            if ($comprobante !== null) {
                $this->comprobanteService->marcarAnulado($comprobante);
                $anulado = $comprobante;
            }
        });

        $errores = [];
        foreach ($snapshots as $snapshot) {
            try {
                $this->anitaSyncService->revertir($snapshot);
            } catch (Throwable $e) {
                $errores[] = $e->getMessage();
            }
        }
        if ($errores !== []) {
            throw new RuntimeException(
                'La aplicación se deshizo en anitaERP pero no se revirtió en Anita (promov/aplmovp): '.implode(' | ', $errores)
            );
        }

        return $anulado;
    }

    /**
     * Anula el comprobante revirtiendo todas sus aplicaciones (subledger, asientos DC y Anita).
     */
    public function anularComprobante(int $comprobanteId): AplicacionCcProveedorComprobante
    {
        $comprobante = AplicacionCcProveedorComprobante::query()->find($comprobanteId);
        if ($comprobante === null) {
            throw new RuntimeException('Comprobante de aplicación no encontrado.');
        }
        if ($comprobante->estaAnulado()) {
            throw new RuntimeException('El comprobante '.$comprobante->numeroFormateado().' ya está anulado.');
        }

        $raices = $this->comprobanteService->raicesAplicacion($comprobante);
        if ($raices === []) {
            DB::transaction(function () use ($comprobante) {
                $this->comprobanteService->marcarAnulado($comprobante);
            });

            return $comprobante->fresh();
        }

        $this->desaplicar($raices[0], (int) $comprobante->proveedor_id);

        return $comprobante->fresh();
    }

    /**
     * @return array<string, mixed>|null snapshot para revertir Anita después del commit
     */
    private function desaplicarParEnTransaccion(int $aplicacionId, int $proveedorId, bool $omitirSiNoExiste): ?array
    {
        /** @var Proveedor_Cuentacorriente_Aplicacion|null $apl */
        $apl = Proveedor_Cuentacorriente_Aplicacion::query()
            ->lockForUpdate()
            ->find($aplicacionId);
        if ($apl === null) {
            if ($omitirSiNoExiste) {
                return null;
            }
            throw new RuntimeException('Aplicación no encontrada.');
        }
        if ((int) ($apl->pagoproveedor_id ?? 0) > 0) {
            throw new RuntimeException('Esta aplicación pertenece a una orden de pago. Revierta la OP.');
        }

        $snapshot = $this->anitaSyncService->snapshotDesdeAplicacion($apl);

        $parId = (int) ($apl->proveedor_cuentacorriente_aplicado_id ?? 0);
        $idsBorrar = [(int) $apl->id];
        $asientoIds = [];
        if ((int) ($apl->asiento_id ?? 0) > 0) {
            $asientoIds[] = (int) $apl->asiento_id;
        }

        if ($parId > 0) {
            $par = Proveedor_Cuentacorriente_Aplicacion::query()
                ->lockForUpdate()
                ->where('proveedor_cuentacorriente_id', $parId)
                ->where('proveedor_cuentacorriente_aplicado_id', $apl->proveedor_cuentacorriente_id)
                ->whereNull('pagoproveedor_id')
                ->where('id', '!=', $apl->id)
                ->orderByDesc('id')
                ->first();
            if ($par !== null) {
                $idsBorrar[] = (int) $par->id;
                if ((int) ($par->asiento_id ?? 0) > 0) {
                    $asientoIds[] = (int) $par->asiento_id;
                }
            }
        }

        $ccIds = Proveedor_Cuentacorriente_Aplicacion::query()
            ->whereIn('id', $idsBorrar)
            ->pluck('proveedor_cuentacorriente_id');

        $ajenos = Proveedor_Cuentacorriente::query()
            ->whereIn('id', $ccIds)
            ->where('proveedor_id', '!=', $proveedorId)
            ->exists();
        if ($ajenos) {
            throw new RuntimeException('La aplicación no pertenece al proveedor indicado.');
        }

        $fechaReverso = now()->format('Y-m-d');
        foreach (array_values(array_unique($asientoIds)) as $asientoId) {
            $this->asientoDcService->revertirSiCorresponde($asientoId, $fechaReverso);
        }

        \App\Support\Compras\ProveedorCuentacorrienteAplicacionBorradoSupport::borrar(
            Proveedor_Cuentacorriente_Aplicacion::query()
                ->whereIn('id', $idsBorrar)
        );

        return $snapshot;
    }

    /**
     * @param  list<int>  $ccIds
     * @return array<int, float>
     */
    /**
     * Aplicar un anticipo u OP contra una factura retenida equivale a pagarla. Una NC sí se
     * permite: suele ser justamente la que resuelve la diferencia que motivó el bloqueo.
     *
     * @param  list<array{credito_id:int,deuda_id:int}>  $lineas
     */
    private function assertNoCancelaBloqueadasConPagos(array $lineas): void
    {
        $creditoIds = array_values(array_unique(array_filter(array_map(
            static fn ($l) => (int) ($l['credito_id'] ?? 0),
            $lineas
        ))));
        if ($creditoIds === []) {
            return;
        }

        $creditosPago = Proveedor_Cuentacorriente::query()
            ->whereIn('id', $creditoIds)
            ->whereNotNull('pagoproveedor_id')
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();
        $deudaIds = [];
        foreach ($lineas as $linea) {
            if (in_array((int) ($linea['credito_id'] ?? 0), $creditosPago, true)) {
                $deudaIds[] = (int) ($linea['deuda_id'] ?? 0);
            }
        }

        try {
            app(ComprobanteProveedorBloqueoPagoService::class)->assertNingunaBloqueada($deudaIds);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw new RuntimeException(implode(' ', \Illuminate\Support\Arr::flatten($e->errors())));
        }
    }

    private function sumasAplicadas(array $ccIds): array
    {
        if ($ccIds === []) {
            return [];
        }

        $rows = Proveedor_Cuentacorriente_Aplicacion::query()
            ->selectRaw('proveedor_cuentacorriente_id, SUM(total) as aplicado')
            ->whereIn('proveedor_cuentacorriente_id', $ccIds)
            ->groupBy('proveedor_cuentacorriente_id')
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->proveedor_cuentacorriente_id] = (float) $row->aplicado;
        }

        return $out;
    }

    private function conAplicado(Proveedor_Cuentacorriente $cc, float $aplicado): Proveedor_Cuentacorriente
    {
        $cc->aplicado = $aplicado;

        return $cc;
    }

    public static function sqlLadoCredito(): string
    {
        return 'proveedor_cuentacorriente.total < 0 AND '.SqlDialectSupport::sqlSaldoPendienteProveedorCc()
            .' AND '.ProveedorCuentacorrienteGrillaSupport::sqlExcluirAjuste();
    }

    public static function sqlLadoDeuda(): string
    {
        return 'proveedor_cuentacorriente.total > 0 AND '.SqlDialectSupport::sqlSaldoPendienteProveedorCc()
            .' AND '.ProveedorCuentacorrienteGrillaSupport::sqlExcluirAjuste();
    }

    public static function saldoAbsoluto(Proveedor_Cuentacorriente $fila): float
    {
        return ProveedorCuentacorrienteGrillaSupport::saldoPendienteAbsoluto(
            (float) $fila->total,
            $fila->aplicado ?? null
        );
    }
}
