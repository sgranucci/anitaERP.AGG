<?php

namespace App\Support\Compras;

use App\Models\Compras\Comprobante_Proveedor;
use App\Models\Compras\Pagoproveedor;
use App\Models\Compras\Pagoproveedor_Comprobante;
use App\Models\Compras\Proveedor_Cuentacorriente;
use App\Models\Compras\Proveedor_Cuentacorriente_Aplicacion;
use RuntimeException;

/**
 * Aplica montos de OP a deuda y crédito de proveedor (espejo de Cobranza_ComprobanteRepository).
 *
 * Factura: fila OP en Haber. NC/OPA: fila OP en Debe (consume el crédito; no duplica Haber).
 */
final class PagoproveedorAplicacionCuentacorrienteSupport
{
    /**
     * @param  list<array{
     *   proveedor_cuentacorriente_id:int,
     *   montoaplicado:float,
     *   moneda_id:int,
     *   cotizacion:float,
     *   cotizacion_aplicada?:float|null,
     *   diferencia_cambio?:float|null
     * }>  $aplicaciones
     */
    public static function reemplazarAplicaciones(Pagoproveedor $pago, array $aplicaciones): void
    {
        self::revertirAplicacionesExistentes($pago);

        if ($aplicaciones === []) {
            return;
        }

        $comprobantes = [];
        /** @var array<int, float> $consumidoEnEstaOp tope de saldo con varias líneas a la misma CC */
        $consumidoEnEstaOp = [];

        foreach ($aplicaciones as $apl) {
            $ccId = (int) ($apl['proveedor_cuentacorriente_id'] ?? 0);
            $monto = round(abs((float) ($apl['montoaplicado'] ?? 0)), 4);
            if ($ccId <= 0 || $monto <= 0) {
                continue;
            }

            // lockForUpdate: dos OPs concurrentes no pueden pasar el mismo saldo.
            $deuda = Proveedor_Cuentacorriente::query()
                ->with(['comprobante_proveedores.ordencompras.ordencompra_articulos', 'comprobante_proveedores.tipotransaccion_compras'])
                ->whereKey($ccId)
                ->lockForUpdate()
                ->first();
            if ($deuda === null) {
                throw new RuntimeException("Cuenta corriente proveedor #{$ccId} no encontrada.");
            }
            if ((int) $deuda->proveedor_id !== (int) $pago->proveedor_id) {
                throw new RuntimeException('La deuda no pertenece al proveedor de la OP.');
            }
            if ((int) $deuda->empresa_id !== (int) $pago->empresa_id) {
                throw new RuntimeException('La deuda no pertenece a la empresa de la OP.');
            }

            self::assertNoExcedeSaldoPendiente($deuda, $monto, $consumidoEnEstaOp[$ccId] ?? 0.0);
            $consumidoEnEstaOp[$ccId] = round(($consumidoEnEstaOp[$ccId] ?? 0.0) + $monto, 4);

            if ($deuda->comprobante_proveedores instanceof Comprobante_Proveedor) {
                $comprobantes[] = $deuda->comprobante_proveedores;
            }
        }

        if ($comprobantes !== []) {
            ProveedorCuentaContableMonedaSupport::assertMismaMonedaOcEnPago($comprobantes);
        }

        $etiquetaOp = $pago->etiquetaComprobante();
        $fecha = $pago->fecha?->format('Y-m-d') ?? now()->format('Y-m-d');

        foreach ($aplicaciones as $apl) {
            $ccId = (int) ($apl['proveedor_cuentacorriente_id'] ?? 0);
            $monto = round(abs((float) ($apl['montoaplicado'] ?? 0)), 4);
            if ($ccId <= 0 || $monto <= 0) {
                continue;
            }

            // Ya tomada con lock en el pase de validación de esta misma TX.
            $deuda = Proveedor_Cuentacorriente::query()
                ->with(['comprobante_proveedores.tipotransaccion_compras', 'pagoproveedores'])
                ->findOrFail($ccId);
            $monedaId = (int) ($deuda->moneda_id ?? $apl['moneda_id'] ?? 1);
            // Libro = TC de la deuda/factura. Liquidación/crédito OP = TC del pago (misma que caja/asiento).
            $cotFactura = (float) ($deuda->cotizacion ?? $apl['cotizacion'] ?? 1);
            $cotPago = PagoproveedorAsientoArmadoSupport::cotizacionUnicaDelPago(
                (int) ($pago->moneda_id ?? 1),
                (float) ($pago->cotizacion ?: 1),
                $fecha
            );
            $cotAplicada = isset($apl['cotizacion_aplicada']) && (float) $apl['cotizacion_aplicada'] > 0
                ? (float) $apl['cotizacion_aplicada']
                : $cotPago;
            $dc = isset($apl['diferencia_cambio']) ? round((float) $apl['diferencia_cambio'], 4) : null;
            if ($dc === null) {
                $liq = PagoproveedorLiquidacionSupport::calcular(
                    $monto,
                    $monedaId,
                    $cotFactura,
                    (int) ($pago->moneda_id ?? 1),
                    $cotAplicada
                );
                $dc = $liq['dc'];
                $cotAplicada = $liq['cotizacion_aplicada'];
            }
            if (ProveedorCuentacorrienteAplicacionLiquidacionSupport::esLocal($monedaId)
                && ProveedorCuentacorrienteAplicacionLiquidacionSupport::esLocal((int) ($pago->moneda_id ?? 1))) {
                $dc = 0.0;
            }

            $codigoComp = self::codigoComprobante($deuda);
            $importesCc = PagoproveedorAplicacionLadoSupport::importesAplicacionOp($deuda, $monto);

            $ccPago = Proveedor_Cuentacorriente::query()->create([
                'fecha' => $fecha,
                'fechavencimiento' => $fecha,
                'proveedor_id' => $pago->proveedor_id,
                'total' => $importesCc['total_fila_pago'],
                'moneda_id' => $monedaId,
                'cotizacion' => $cotPago,
                'empresa_id' => $pago->empresa_id,
                'comprobante_proveedor_id' => $deuda->comprobante_proveedor_id,
                'comprobante_proveedor_cuota_id' => null,
                'pagoproveedor_id' => $pago->id,
            ]);

            Proveedor_Cuentacorriente_Aplicacion::query()->create([
                'fecha' => $fecha,
                'proveedor_cuentacorriente_id' => $deuda->id,
                'total' => $importesCc['apl_documento'],
                'moneda_id' => $monedaId,
                'cotizacion' => $cotFactura,
                'cotizacion_liquidacion' => $cotAplicada,
                'diferencia_cambio' => $dc ?? 0,
                'comprobanteaplicado' => $etiquetaOp,
                'empresa_id' => $pago->empresa_id,
                'proveedor_cuentacorriente_aplicado_id' => $ccPago->id,
                'pagoproveedor_id' => $pago->id,
            ]);

            Proveedor_Cuentacorriente_Aplicacion::query()->create([
                'fecha' => $fecha,
                'proveedor_cuentacorriente_id' => $ccPago->id,
                'total' => $importesCc['apl_fila_pago'],
                'moneda_id' => $monedaId,
                'cotizacion' => $cotPago,
                'cotizacion_liquidacion' => $cotAplicada,
                'diferencia_cambio' => $dc ?? 0,
                'comprobanteaplicado' => $codigoComp,
                'comprobante_proveedor_aplicado_id' => $deuda->comprobante_proveedor_id,
                'empresa_id' => $pago->empresa_id,
                'proveedor_cuentacorriente_aplicado_id' => $deuda->id,
                'pagoproveedor_id' => $pago->id,
            ]);

            Pagoproveedor_Comprobante::query()->create([
                'pagoproveedor_id' => $pago->id,
                'proveedor_cuentacorriente_id' => $deuda->id,
                'montoaplicado' => $monto,
                'cotizacion' => $cotFactura,
                'moneda_id' => $monedaId,
                'cotizacion_aplicada' => $cotAplicada,
                'diferencia_cambio' => $dc ?? 0,
                'proveedor_cuentacorriente_dc_id' => null,
            ]);
        }

        self::assertParesPersistidos($pago);
    }

    public static function revertirAplicacionesExistentes(Pagoproveedor $pago): void
    {
        $pagoId = (int) $pago->id;

        ProveedorCuentacorrienteAplicacionBorradoSupport::permitir(function () use ($pagoId) {
            ProveedorCuentacorrienteAplicacionBorradoSupport::borrar(
                Proveedor_Cuentacorriente_Aplicacion::query()
                    ->where('pagoproveedor_id', $pagoId)
            );

            Proveedor_Cuentacorriente::query()
                ->where('pagoproveedor_id', $pagoId)
                ->delete();

            Pagoproveedor_Comprobante::query()
                ->where('pagoproveedor_id', $pagoId)
                ->delete();
        });
    }

    /**
     * Cada renglón de pagoproveedor_comprobante tiene que tener las dos aplicaciones
     * (documento y fila de la OP). Si falta una, el débito de la OP queda en la ficha
     * y el crédito sigue abierto.
     */
    private static function assertParesPersistidos(Pagoproveedor $pago): void
    {
        $pagoId = (int) $pago->id;
        $comprobantes = Pagoproveedor_Comprobante::query()
            ->where('pagoproveedor_id', $pagoId)
            ->get(['id', 'proveedor_cuentacorriente_id', 'montoaplicado']);

        foreach ($comprobantes as $comp) {
            $ccId = (int) $comp->proveedor_cuentacorriente_id;
            if ($ccId <= 0 || round(abs((float) $comp->montoaplicado), 4) <= 0) {
                continue;
            }

            $sobreDocumento = Proveedor_Cuentacorriente_Aplicacion::query()
                ->where('pagoproveedor_id', $pagoId)
                ->where('proveedor_cuentacorriente_id', $ccId)
                ->get(['id', 'proveedor_cuentacorriente_aplicado_id']);
            if ($sobreDocumento->isEmpty()) {
                throw new RuntimeException(
                    'La OP '.$pago->etiquetaComprobante()
                    .' quedó sin la aplicación de la cuenta corriente #'.$ccId.'.'
                );
            }

            foreach ($sobreDocumento as $apl) {
                $parId = (int) $apl->proveedor_cuentacorriente_aplicado_id;
                $tienePar = $parId > 0 && Proveedor_Cuentacorriente_Aplicacion::query()
                    ->where('pagoproveedor_id', $pagoId)
                    ->where('proveedor_cuentacorriente_id', $parId)
                    ->where('proveedor_cuentacorriente_aplicado_id', $ccId)
                    ->exists();
                if (! $tienePar) {
                    throw new RuntimeException(
                        'La OP '.$pago->etiquetaComprobante()
                        .' aplicó la cuenta corriente #'.$ccId
                        .' sin la aplicación contraria.'
                    );
                }
            }
        }
    }

    /**
     * Impide sobreaplicar una factura/crédito. El saldo pendiente es el mismo criterio
     * que la grilla de CC (total + SUM(aplicaciones)).
     */
    private static function assertNoExcedeSaldoPendiente(
        Proveedor_Cuentacorriente $deuda,
        float $monto,
        float $yaConsumidoEnEstaOp
    ): void {
        $aplicado = (float) Proveedor_Cuentacorriente_Aplicacion::query()
            ->where('proveedor_cuentacorriente_id', (int) $deuda->id)
            ->sum('total');

        $disponible = \App\Support\Compras\ProveedorCuentacorrienteGrillaSupport::saldoPendienteAbsoluto(
            (float) $deuda->total,
            $aplicado
        );
        $disponible = round(max(0, $disponible - $yaConsumidoEnEstaOp), 4);

        if (round($monto - $disponible, 4) > 0) {
            throw new RuntimeException(
                'El monto a aplicar ('.number_format($monto, 2, ',', '.')
                .') supera el saldo pendiente de la CC #'.$deuda->id
                .' (disponible '.number_format($disponible, 2, ',', '.').').'
            );
        }
    }

    /**
     * Reversión por compensación (AOP = OPP negativa): no borra nada.
     *
     * Espeja con signo invertido cada fila CC y cada aplicación de la OPP. El saldo
     * pendiente se calcula como ABS(SUM(aplicaciones)) < ABS(cc.total), así que la
     * aplicación positiva sobre la factura la deja impaga otra vez y el saldo vuelve
     * a la cuenta corriente, conservando la traza de la OPP original.
     */
    public static function compensarPorReverso(Pagoproveedor $original, Pagoproveedor $reverso): void
    {
        $fecha = $reverso->fecha?->format('Y-m-d') ?? now()->format('Y-m-d');
        $etiquetaAop = $reverso->etiquetaComprobante();

        // Fila CC de la OPP → fila espejo del AOP.
        $mapaCc = [];
        $ccOriginales = Proveedor_Cuentacorriente::query()
            ->where('pagoproveedor_id', (int) $original->id)
            ->orderBy('id')
            ->get();

        foreach ($ccOriginales as $ccOrig) {
            $ccAop = Proveedor_Cuentacorriente::query()->create([
                'fecha' => $fecha,
                'fechavencimiento' => $fecha,
                'proveedor_id' => $ccOrig->proveedor_id,
                'total' => -1 * (float) $ccOrig->total,
                'moneda_id' => $ccOrig->moneda_id,
                'cotizacion' => $ccOrig->cotizacion,
                'empresa_id' => $ccOrig->empresa_id,
                'comprobante_proveedor_id' => $ccOrig->comprobante_proveedor_id,
                'comprobante_proveedor_cuota_id' => $ccOrig->comprobante_proveedor_cuota_id,
                'pagoproveedor_id' => (int) $reverso->id,
            ]);

            $mapaCc[(int) $ccOrig->id] = (int) $ccAop->id;
        }

        $aplicaciones = Proveedor_Cuentacorriente_Aplicacion::query()
            ->where('pagoproveedor_id', (int) $original->id)
            ->orderBy('id')
            ->get();

        foreach ($aplicaciones as $apl) {
            $ccId = (int) $apl->proveedor_cuentacorriente_id;
            $aplicadoId = (int) $apl->proveedor_cuentacorriente_aplicado_id;
            $dc = $apl->diferencia_cambio;

            Proveedor_Cuentacorriente_Aplicacion::query()->create([
                'fecha' => $fecha,
                // Las filas del pago se reemplazan por su espejo; la deuda se conserva.
                'proveedor_cuentacorriente_id' => $mapaCc[$ccId] ?? $ccId,
                'total' => -1 * (float) $apl->total,
                'moneda_id' => $apl->moneda_id,
                'cotizacion' => $apl->cotizacion,
                'cotizacion_liquidacion' => $apl->cotizacion_liquidacion,
                'diferencia_cambio' => $dc === null ? null : -1 * (float) $dc,
                'comprobante_proveedor_aplicado_id' => $apl->comprobante_proveedor_aplicado_id,
                'comprobanteaplicado' => isset($mapaCc[$aplicadoId])
                    ? $etiquetaAop
                    : $apl->comprobanteaplicado,
                'empresa_id' => $apl->empresa_id,
                'proveedor_cuentacorriente_aplicado_id' => $mapaCc[$aplicadoId] ?? $aplicadoId,
                'pagoproveedor_id' => (int) $reverso->id,
            ]);
        }

        // OPA anticipo (sin aplicaciones a factura): el AOP debe consumir ese crédito.
        // Si no, la OPA sigue con saldo pendiente y en «Comprobantes a pagar» anula la deuda.
        if ($aplicaciones->isEmpty()) {
            $etiquetaOrig = $original->etiquetaComprobante();
            foreach ($ccOriginales as $ccOrig) {
                $ccAopId = $mapaCc[(int) $ccOrig->id] ?? 0;
                if ($ccAopId <= 0) {
                    continue;
                }
                $monto = round(abs((float) $ccOrig->total), 4);
                if ($monto < 0.0001) {
                    continue;
                }
                // Crédito OPA (total < 0): aplicación positiva. AOP (total > 0): negativa.
                $signoCredito = (float) $ccOrig->total < 0 ? 1.0 : -1.0;
                Proveedor_Cuentacorriente_Aplicacion::query()->create([
                    'fecha' => $fecha,
                    'proveedor_cuentacorriente_id' => (int) $ccOrig->id,
                    'total' => $signoCredito * $monto,
                    'moneda_id' => $ccOrig->moneda_id,
                    'cotizacion' => $ccOrig->cotizacion,
                    'cotizacion_liquidacion' => null,
                    'diferencia_cambio' => 0,
                    'comprobante_proveedor_aplicado_id' => null,
                    'comprobanteaplicado' => $etiquetaAop,
                    'empresa_id' => $ccOrig->empresa_id,
                    'proveedor_cuentacorriente_aplicado_id' => $ccAopId,
                    'pagoproveedor_id' => (int) $reverso->id,
                ]);
                Proveedor_Cuentacorriente_Aplicacion::query()->create([
                    'fecha' => $fecha,
                    'proveedor_cuentacorriente_id' => $ccAopId,
                    'total' => -1 * $signoCredito * $monto,
                    'moneda_id' => $ccOrig->moneda_id,
                    'cotizacion' => $ccOrig->cotizacion,
                    'cotizacion_liquidacion' => null,
                    'diferencia_cambio' => 0,
                    'comprobante_proveedor_aplicado_id' => null,
                    'comprobanteaplicado' => $etiquetaOrig,
                    'empresa_id' => $ccOrig->empresa_id,
                    'proveedor_cuentacorriente_aplicado_id' => (int) $ccOrig->id,
                    'pagoproveedor_id' => (int) $reverso->id,
                ]);
            }
        }

        $comprobantes = Pagoproveedor_Comprobante::query()
            ->where('pagoproveedor_id', (int) $original->id)
            ->orderBy('id')
            ->get();

        foreach ($comprobantes as $pc) {
            Pagoproveedor_Comprobante::query()->create([
                'pagoproveedor_id' => (int) $reverso->id,
                'proveedor_cuentacorriente_id' => $pc->proveedor_cuentacorriente_id,
                'montoaplicado' => -1 * (float) $pc->montoaplicado,
                'cotizacion' => $pc->cotizacion,
                'moneda_id' => $pc->moneda_id,
                'cotizacion_aplicada' => $pc->cotizacion_aplicada,
                'diferencia_cambio' => -1 * (float) ($pc->diferencia_cambio ?? 0),
                'proveedor_cuentacorriente_dc_id' => null,
            ]);
        }
    }

    /**
     * Anticipo a proveedor (sobrepago sin aplicar a deuda).
     */
    public static function crearAnticipo(Pagoproveedor $pago, float $monto, int $monedaId, float $cotizacion): void
    {
        $monto = round(abs($monto), 4);
        if ($monto <= 0) {
            return;
        }

        $fecha = $pago->fecha?->format('Y-m-d') ?? now()->format('Y-m-d');

        Proveedor_Cuentacorriente::query()->create([
            'fecha' => $fecha,
            'fechavencimiento' => $fecha,
            'proveedor_id' => $pago->proveedor_id,
            'total' => -$monto,
            'moneda_id' => $monedaId,
            'cotizacion' => $cotizacion,
            'empresa_id' => $pago->empresa_id,
            'pagoproveedor_id' => $pago->id,
        ]);
    }

    private static function codigoComprobante(Proveedor_Cuentacorriente $deuda): string
    {
        return ProveedorCuentacorrienteGrillaSupport::etiquetaComprobanteAbreviado($deuda);
    }
}
