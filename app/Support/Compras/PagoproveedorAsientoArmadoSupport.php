<?php

namespace App\Support\Compras;

use App\Models\Compras\Proveedor;
use App\Models\Compras\Proveedor_Cuentacorriente;
use App\Models\Compras\RetencionIIBB;
use App\Repositories\Caja\CuentacajaRepositoryInterface;
use App\Repositories\Contable\CuentacontableRepositoryInterface;
use App\Support\Caja\ChequePropioImputacionSupport;
use App\Support\Configuracion\CotizacionVigenteSupport;
use App\Support\Contable\AsientoCentrocostoObligatorioSupport;
use App\Support\Contable\CuentacontableEmpresaHomologacionSupport;
use App\Support\Contable\CuentaAutomaticaClaves;
use App\Support\Contable\CuentaAutomaticaResolver;
use App\Support\Numerico\NumeroDecimalLocalSupport;
use RuntimeException;

/**
 * Preview/armado de asiento TES para orden de pago.
 *
 * Debe: proveedores MN/ME (la OC solo elige la cuenta); el importe va en la moneda de la
 * factura / cuenta corriente. Anticipos por lo pagado sin comprobante.
 * Haber: cuentas de caja, cheques, retenciones; NC restan de proveedores; OPA al Haber de anticipos
 * (o de proveedores si la empresa no tiene cuenta de anticipo).
 *
 * Moneda de la operación = moneda del pago. Todas las líneas del asiento van en esa moneda
 * (importes convertidos). Cotización única del pago en todas las líneas (también MN, para
 * poder expresar el movimiento en ME). La diferencia vs cotización de factura va a
 * diferencia de cambio (P&L), no a otra TC por línea. Si esa cuenta maneja centro
 * de costo, cada tramo toma el destino de la OC del comprobante aplicado (nunca el
 * origen de cabecera si hay destino en líneas).
 *
 * Cruzada (ej. factura DOL / pago PES): proveedor al valor libro en PES (monto × cot_factura);
 * DC = valor_libro − valor_liquidación asienta la pérdida/ganancia sin “anticipo” parche.
 *
 * Retenciones: se calculan en MN; en el asiento van en moneda del pago convertidas al
 * cambio del pago.
 *
 * Concepto de movimiento (pago.c):
 *   sprintf(concepto[0], "Pago: %s #%ld", proveedor15, nro);
 *   sprintf(concepto[1], "Pago ad.: %-11.11s #%ld", …);  // anticipo
 *   sprintf(concepto_chp, "%s Ch: %ld", proveedor14, nroCheque);
 */
final class PagoproveedorAsientoArmadoSupport
{
    /**
     * @param  list<object|array<string, mixed>>  $datosCaja
     * @param  list<object|array<string, mixed>>  $datosContables
     * @param  list<object|array<string, mixed>>  $datosChequesEmitidos
     * @param  list<object|array<string, mixed>>  $datosChequesRecibidos
     * @param  list<object|array<string, mixed>>  $datosComprobantes
     * @param  list<object|array<string, mixed>>  $datosRetenciones
     * @param  float|null  $sobrante  medios + retenciones − aplicado, en moneda del pago (la OPA). Null con asiento manual.
     * @return list<array<string, mixed>>
     */
    public static function armar(
        array $datosCaja,
        array $datosContables,
        array $datosChequesEmitidos,
        array $datosChequesRecibidos,
        array $datosComprobantes,
        array $datosRetenciones,
        int $empresaId,
        int $proveedorId,
        string $fechaOperacion,
        CuentacajaRepositoryInterface $cuentacajaRepository,
        CuentacontableRepositoryInterface $cuentacontableRepository,
        string $proveedorNombre = '',
        string $numeroOp = '',
        int $monedaPagoId = 1,
        float $cotizacionPago = 1.0,
        ?float &$sobrante = null,
    ): array {
        $sobrante = null;
        $monedaLocal = self::monedaLocalId();
        if ($monedaPagoId <= 0) {
            $monedaPagoId = $monedaLocal;
        }
        $cotizacionPago = self::cotizacionUnicaDelPago($monedaPagoId, $cotizacionPago, $fechaOperacion);

        $asiento = [];
        $conceptoPago = self::conceptoPago($proveedorNombre, $numeroOp);
        $conceptoAnticipo = self::conceptoPagoAdelantado($proveedorNombre, $numeroOp);

        if ($datosContables !== []) {
            foreach ($datosContables as $linea) {
                $linea = self::asObject($linea);
                $cuentaId = CuentacontableEmpresaHomologacionSupport::idParaEmpresa(
                    (int) ($linea->cuentacontable_ids ?? 0),
                    $empresaId,
                );
                if ($cuentaId <= 0) {
                    continue;
                }
                $cuenta = $cuentacontableRepository->find($cuentaId);
                if ($cuenta === null) {
                    continue;
                }
                $obs = trim((string) ($linea->observacionasientos ?? ''));
                $monedaLin = (int) ($linea->monedaasiento_ids ?? $monedaPagoId);
                $cotLin = NumeroDecimalLocalSupport::aFloat($linea->cotizacionasientos ?? 0);
                if ($cotLin <= 0) {
                    $cotLin = self::cotizacionParaLinea($monedaLin, $cotizacionPago);
                }
                $debeLin = NumeroDecimalLocalSupport::aFloat($linea->debeasientos ?? 0);
                $haberLin = NumeroDecimalLocalSupport::aFloat($linea->haberasientos ?? 0);
                $asiento[] = [
                    'cuentacontable_id' => $cuentaId,
                    'codigo' => $cuenta->codigo,
                    'nombre' => $cuenta->nombre,
                    'moneda_id' => $monedaLin,
                    'cotizacion' => $cotLin,
                    'centrocosto_id' => (int) ($linea->centrocostoasiento_ids ?? 0),
                    'debe' => $debeLin > 0.0001 ? round($debeLin, 2) : '',
                    'haber' => $haberLin > 0.0001 ? round($haberLin, 2) : '',
                    'observacion' => $obs !== '' ? $obs : $conceptoPago,
                    'carga_cuentacontable_manual' => $linea->carga_cuentacontable_manuales ?? 'N',
                ];
            }

            // El form puede traer el CC de origen de cabecera: reaplicar destino desde las
            // aplicaciones para que la DC no quede mal imputada al grabar.
            if ($datosComprobantes !== []) {
                $asiento = self::reaplicarCcDcDesdeComprobantes($asiento, $datosComprobantes);
            }

            return $asiento;
        }

        foreach ($datosCaja as $mov) {
            $mov = self::asObject($mov);
            $monto = abs((float) ($mov->montos ?? 0));
            if ($monto <= 0) {
                continue;
            }
            $cuentacaja = $cuentacajaRepository->find((int) ($mov->cuentacaja_ids ?? 0));
            if ($cuentacaja === null || empty($cuentacaja->cuentacontable_id)) {
                continue;
            }
            $obs = trim((string) ($mov->observaciones ?? ''));
            $monedaMedio = (int) ($mov->moneda_ids ?? $monedaPagoId);
            $montoLin = self::convertirImporteAMonedaPago(
                $monto,
                $monedaMedio,
                $monedaPagoId,
                $cotizacionPago
            );
            self::agregaCuenta(
                $asiento,
                CuentacontableEmpresaHomologacionSupport::idParaEmpresa(
                    (int) $cuentacaja->cuentacontable_id,
                    $empresaId,
                ),
                $monedaPagoId,
                self::cotizacionParaLinea($monedaPagoId, $cotizacionPago),
                'H',
                $montoLin,
                $cuentacontableRepository,
                $obs !== '' ? $obs : $conceptoPago
            );
        }

        foreach ($datosChequesEmitidos as $cheque) {
            $cheque = self::asObject($cheque);
            $monto = abs((float) ($cheque->montos ?? 0));
            if ($monto <= 0) {
                continue;
            }
            $cuentacajaId = (int) ($cheque->cuentacaja_ids ?? 0);
            if ($cuentacajaId <= 0) {
                throw new RuntimeException(
                    'Cheque emitido sin cuenta de tesorería. Elija la cuenta/banco del cheque antes de armar el asiento.'
                );
            }
            $cuentaId = ChequePropioImputacionSupport::resolverCuentacontableIdEmitido(
                $empresaId,
                $cuentacajaId,
                $fechaOperacion,
                (string) ($cheque->fechapagos ?? $fechaOperacion),
                $cuentacajaRepository,
                $cuentacontableRepository
            );
            if ($cuentaId === null || $cuentaId <= 0) {
                throw new RuntimeException(
                    'No se pudo resolver la cuenta contable del cheque emitido (cuentacaja #'.$cuentacajaId
                    .'). Verifique que la cuenta de caja tenga cuentacontable_id o, si usa diferidos, Contable → Cuentas automáticas (caja.cheques_diferidos).'
                );
            }
            $monedaMedio = (int) ($cheque->moneda_ids ?? $monedaPagoId);
            $montoLin = self::convertirImporteAMonedaPago(
                $monto,
                $monedaMedio,
                $monedaPagoId,
                $cotizacionPago
            );
            $nroCh = (string) ($cheque->numerocheques ?? $cheque->numerocheque ?? '');
            $chequeId = (int) ($cheque->ids ?? $cheque->id ?? $cheque->cheque_ids ?? 0);
            self::agregaCuenta(
                $asiento,
                $cuentaId,
                $monedaPagoId,
                self::cotizacionParaLinea($monedaPagoId, $cotizacionPago),
                'H',
                $montoLin,
                $cuentacontableRepository,
                self::conceptoChequePropio($proveedorNombre, $nroCh),
                0,
                $chequeId > 0 ? $chequeId : null,
            );
        }

        foreach ($datosChequesRecibidos as $cheque) {
            $cheque = self::asObject($cheque);
            $monto = abs((float) ($cheque->montos ?? 0));
            if ($monto <= 0) {
                continue;
            }
            $cuentaId = ChequePropioImputacionSupport::resolverCuentacontableIdValoresADepositar(
                $empresaId,
                $cuentacontableRepository
            );
            if ($cuentaId === null || $cuentaId <= 0) {
                throw new RuntimeException(
                    'No se pudo resolver la cuenta de valores a depositar para cheques de terceros. '
                    .'Configure Contable → Cuentas automáticas (caja.valores_a_depositar).'
                );
            }
            $monedaMedio = (int) ($cheque->moneda_ids ?? $monedaPagoId);
            $montoLin = self::convertirImporteAMonedaPago(
                $monto,
                $monedaMedio,
                $monedaPagoId,
                $cotizacionPago
            );
            self::agregaCuenta(
                $asiento,
                $cuentaId,
                $monedaPagoId,
                self::cotizacionParaLinea($monedaPagoId, $cotizacionPago),
                'H',
                $montoLin,
                $cuentacontableRepository,
                $conceptoPago
            );
        }

        // Retenciones: importe en MN → moneda del pago al cambio del pago.
        foreach ($datosRetenciones as $ret) {
            $ret = self::asObject($ret);
            $montoMn = abs((float) ($ret->montos ?? $ret->importe ?? 0));
            if ($montoMn <= 0) {
                continue;
            }
            $cuentaId = self::resolverCuentaRetencion($ret, $empresaId);
            if ($cuentaId <= 0) {
                $tipo = strtoupper(trim((string) ($ret->tiporetencion ?? '')));
                throw new RuntimeException(
                    'No hay cuenta contable para retención '.$tipo
                    .' en la empresa '.$empresaId
                    .'. Configure Contable → Cuentas automáticas (pago.retencion_ganancias / iva / suss / iibb)'
                    .(in_array($tipo, ['B', 'IIBB', 'RTP'], true)
                        ? ' o Compras → Retención IIBB (cuenta por provincia).'
                        : '.')
                );
            }
            $montoLin = self::convertirMontoRetencionAMonedaPago($montoMn, $monedaPagoId, $cotizacionPago);
            self::agregaCuenta(
                $asiento,
                $cuentaId,
                $monedaPagoId,
                $cotizacionPago,
                'H',
                $montoLin,
                $cuentacontableRepository,
                $conceptoPago
            );
        }

        $proveedor = Proveedor::query()->find($proveedorId);
        if ($proveedorNombre === '' && $proveedor) {
            $proveedorNombre = (string) ($proveedor->nombre ?? '');
            $conceptoPago = self::conceptoPago($proveedorNombre, $numeroOp);
            $conceptoAnticipo = self::conceptoPagoAdelantado($proveedorNombre, $numeroOp);
        }

        $totalesPorCuenta = [];
        /** @var array<int, float> $dcPorCentro centrocosto_id => diferencia firmada */
        $dcPorCentro = [];
        $cuentaApRef = 0;
        $dcSoloPnL = false; // cruzada a MN: proveedor a valor libro; DC sin contraasiento en AP
        foreach ($datosComprobantes as $comp) {
            $comp = self::asObject($comp);
            $monto = abs((float) ($comp->montos ?? 0));
            if ($monto <= 0) {
                continue;
            }
            $ccId = (int) ($comp->proveedor_cuentacorriente_ids ?? $comp->idcuentacorrientes ?? 0);
            $cuentaId = 0;
            $monedaDeudaId = (int) ($comp->moneda_ids ?? 1);
            $cc = null;
            if ($ccId > 0) {
                $cc = Proveedor_Cuentacorriente::query()
                    ->with(['comprobante_proveedores.ordencompras.ordencompra_articulos', 'comprobante_proveedores.proveedores'])
                    ->find($ccId);
            }
            $esOpa = $cc !== null && PagoproveedorAplicacionLadoSupport::esOpa($cc);
            $signo = $cc !== null ? PagoproveedorAplicacionLadoSupport::signo($cc) : 1;

            // Importe en moneda de la deuda (factura / CC). La OC solo elige MN vs ME
            // de la cuenta: una factura en pesos contra OC en dólares no se multiplica
            // por la cotización (eso inflaba el Debe ~1.500 veces).
            if ($cc && (int) ($cc->moneda_id ?? 0) > 0) {
                $monedaDeudaId = (int) $cc->moneda_id;
            }

            if ($esOpa) {
                $cuentaAnticipo = ProveedorAnticipoCuentaContableSupport::cuentaParaCreditoAplicado($cc);
                if ($cuentaAnticipo) {
                    $cuentaId = $cuentaAnticipo;
                }
            }
            if ($cuentaId <= 0 && $cc?->comprobante_proveedores) {
                $cuentaId = ProveedorCuentaContableMonedaSupport::cuentaProveedorDesdeComprobante(
                    $cc->comprobante_proveedores,
                    $proveedor
                );
            }
            if ($cuentaId <= 0) {
                $cuentaId = ProveedorCuentaContableMonedaSupport::cuentaProveedorId(
                    $proveedor,
                    $monedaDeudaId,
                    $empresaId
                );
            }
            if ($cuentaId <= 0) {
                continue;
            }

            $cotDeuda = (float) ($comp->cotizaciones ?? $comp->cotizacion ?? 1);
            $cotApl = (float) ($comp->cotizacion_aplicadas ?? $comp->cotizacion_aplicada ?? 0);
            // Con moneda extranjera en juego el 1 no es cotización: el backfill de aplicaciones
            // importadas de Anita lo dejó grabado y le gana a la del documento. Primero la del
            // pago; si tampoco sirve, la de la deuda, que liquida sin diferencia de cambio en
            // lugar de inventar una del orden de la cotización.
            $cotMinima = max($monedaDeudaId, $monedaPagoId) > $monedaLocal
                ? CotizacionVigenteSupport::COTIZACION_MINIMA_EXTRANJERA
                : 0.0;
            if ($cotApl <= $cotMinima) {
                $cotApl = (float) $cotizacionPago;
            }
            if ($cotApl <= $cotMinima) {
                $cotApl = $cotDeuda;
            }
            $liq = PagoproveedorLiquidacionSupport::calcular(
                $monto,
                $monedaDeudaId,
                $cotDeuda,
                $monedaPagoId,
                $cotApl
            );

            // Preferir DC ya liquidada en el form / persistida; si no, la del support.
            $dcLinea = isset($comp->diferencias_cambio)
                ? (float) $comp->diferencias_cambio
                : (isset($comp->diferencia_cambio) ? (float) $comp->diferencia_cambio : $liq['dc']);
            if (! $liq['cruzada'] && ProveedorCuentacorrienteAplicacionLiquidacionSupport::esLocal($monedaDeudaId)) {
                $dcLinea = 0.0;
            }

            // Moneda de la operación: importe en moneda del pago.
            // Cruzada hacia MN → valor libro (la DC completa hasta liquidación).
            // Misma moneda / cruzada hacia ME → monto o equivalente de liquidación.
            if ($liq['cruzada'] && $monedaPagoId <= $monedaLocal) {
                $montoEnMonedaPago = (float) $liq['valor_local_deuda'];
                $dcSoloPnL = true;
            } elseif ($liq['cruzada']) {
                $montoEnMonedaPago = (float) $liq['equivalente_pago'];
            } else {
                $montoEnMonedaPago = $monto;
            }

            $cotLinea = self::cotizacionParaLinea($monedaPagoId, $cotizacionPago);
            $key = $cuentaId.'|'.$monedaPagoId.'|'.$cotLinea;
            if (! isset($totalesPorCuenta[$key])) {
                $totalesPorCuenta[$key] = [
                    'cuentacontable_id' => $cuentaId,
                    'moneda_id' => $monedaPagoId,
                    'cotizacion' => $cotLinea,
                    'monto' => 0.0,
                ];
            }
            $totalesPorCuenta[$key]['monto'] += $signo * $montoEnMonedaPago;
            $dcFirmada = $signo * $dcLinea;
            if (abs($dcFirmada) >= 0.0001) {
                foreach (self::repartirDcPorCentroDestino($dcFirmada, $cc?->comprobante_proveedores) as $ccDc => $importeCc) {
                    $dcPorCentro[$ccDc] = ($dcPorCentro[$ccDc] ?? 0.0) + $importeCc;
                }
            }
            if ($signo > 0) {
                $cuentaApRef = $cuentaId;
            }
        }

        foreach ($totalesPorCuenta as $fila) {
            $montoNeto = round((float) $fila['monto'], 4);
            if (abs($montoNeto) < 0.0001) {
                continue;
            }
            self::agregaCuenta(
                $asiento,
                (int) $fila['cuentacontable_id'],
                (int) $fila['moneda_id'],
                (float) $fila['cotizacion'],
                $montoNeto >= 0 ? 'D' : 'H',
                abs($montoNeto),
                $cuentacontableRepository,
                $conceptoPago
            );
        }

        self::agregarDcSiCorresponde(
            $asiento,
            $dcPorCentro,
            $cuentaApRef,
            $proveedor,
            $cuentacontableRepository,
            $conceptoPago,
            $cotizacionPago,
            $dcSoloPnL,
            $empresaId
        );

        $sobrante = max(
            0.0,
            round(PagoproveedorAnticipoAsientoSupport::residual($asiento, $monedaPagoId, $cotizacionPago), 2)
        );

        self::agregarAnticipoSiCorresponde(
            $asiento,
            $empresaId,
            $cuentacontableRepository,
            $conceptoAnticipo,
            $conceptoPago,
            $cuentaApRef,
            $monedaPagoId,
            $cotizacionPago
        );

        return self::cerrarImportesAlCentavo($asiento);
    }

    /**
     * Cada línea queda en centavos. Si el redondeo deja una diferencia de pocos centavos,
     * se absorbe en la línea más grande del lado que falta para que Debe = Haber.
     *
     * @param  list<array<string, mixed>>  $asiento
     * @return list<array<string, mixed>>
     */
    public static function cerrarImportesAlCentavo(array $asiento): array
    {
        $debe = 0.0;
        $haber = 0.0;
        foreach ($asiento as $i => $linea) {
            foreach (['debe', 'haber'] as $lado) {
                if (! isset($linea[$lado]) || $linea[$lado] === '' || $linea[$lado] === null) {
                    continue;
                }
                $importe = self::aCentavos((float) $linea[$lado]);
                if ($importe <= 0.0) {
                    $asiento[$i][$lado] = '';
                    continue;
                }
                $asiento[$i][$lado] = $importe;
                if ($lado === 'debe') {
                    $debe += $importe;
                } else {
                    $haber += $importe;
                }
            }
        }

        $diff = self::aCentavos($debe - $haber);
        if (abs($diff) < 0.005 || abs($diff) > 0.05) {
            return $asiento;
        }

        $lado = $diff > 0 ? 'haber' : 'debe';
        $idx = self::indiceLineaMayor($asiento, $lado);
        if ($idx === null) {
            return $asiento;
        }

        $asiento[$idx][$lado] = self::aCentavos((float) $asiento[$idx][$lado] + abs($diff));

        return $asiento;
    }

    private static function aCentavos(float $monto): float
    {
        return round($monto, 2);
    }

    /**
     * @param  list<array<string, mixed>>  $asiento
     */
    private static function indiceLineaMayor(array $asiento, string $lado): ?int
    {
        $idx = null;
        $mayor = 0.0;
        foreach ($asiento as $i => $linea) {
            $importe = (float) ($linea[$lado] ?: 0);
            if ($importe > $mayor) {
                $mayor = $importe;
                $idx = $i;
            }
        }

        return $idx;
    }

    /**
     * Cotización única del pago (pago.c in_cotizacion). Se usa en todas las líneas.
     * Si el pago es MN y el header viene en 1, toma la venta DOL del día para poder
     * expresar el asiento en ME (mismo criterio que facturas PES con TC).
     */
    public static function cotizacionUnicaDelPago(
        int $monedaPagoId,
        float $cotizacionPago,
        ?string $fechaOperacion = null
    ): float {
        if ($cotizacionPago > 1.0001) {
            return $cotizacionPago;
        }

        if ($monedaPagoId <= self::monedaLocalId()) {
            $dolId = max(2, (int) config('cotizacion.monedaIdCommand', 2));
            $dia = CotizacionVigenteSupport::ventaValor($fechaOperacion, $dolId);
            if ($dia > 1.0001) {
                return $dia;
            }
        }

        return $cotizacionPago > 0 ? $cotizacionPago : 1.0;
    }

    /** TC a grabar en cada línea: siempre la del pago (también en MN). */
    public static function cotizacionParaLinea(int $monedaLineaId, float $cotizacionPago): float
    {
        unset($monedaLineaId);

        return $cotizacionPago > 0 ? $cotizacionPago : 1.0;
    }

    /**
     * Retención nace en MN; si el pago es ME se convierte al cambio del pago.
     */
    public static function convertirMontoRetencionAMonedaPago(
        float $montoMn,
        int $monedaPagoId,
        float $cotizacionPago
    ): float {
        return self::convertirImporteAMonedaPago($montoMn, self::monedaLocalId(), $monedaPagoId, $cotizacionPago);
    }

    /**
     * Lleva un importe a la moneda del pago (moneda de la operación).
     * MN→ME: ÷ TC. ME→MN: × TC. Misma moneda: sin cambio.
     */
    public static function convertirImporteAMonedaPago(
        float $monto,
        int $monedaOrigenId,
        int $monedaPagoId,
        float $cotizacionPago
    ): float {
        $monto = abs($monto);
        if ($monto < 0.0001) {
            return 0.0;
        }
        if ($monedaOrigenId === $monedaPagoId) {
            return round($monto, 4);
        }
        $cot = $cotizacionPago > 0 ? $cotizacionPago : 1.0;
        $local = self::monedaLocalId();
        if ($monedaOrigenId <= $local && $monedaPagoId > $local) {
            return round($monto / $cot, 4);
        }
        if ($monedaOrigenId > $local && $monedaPagoId <= $local) {
            return round($monto * $cot, 4);
        }

        return round($monto, 4);
    }

    private static function monedaLocalId(): int
    {
        return max(1, (int) config('cotizacion.ID_MONEDA_DEFAULT', 1));
    }

    /**
     * pago.c: sprintf(concepto[0], "Pago: %s #%ld", xstr, in_recibo);
     */
    public static function conceptoPago(string $proveedorNombre, string $numeroOp): string
    {
        $nombre = self::truncarNombre($proveedorNombre, 15);
        $nro = self::numeroParaConcepto($numeroOp);

        return sprintf('Pago: %s #%s', $nombre, $nro);
    }

    /**
     * pago.c: sprintf(concepto[1], "Pago ad.: %-11.11s #%ld", xstr, in_recibo);
     */
    public static function conceptoPagoAdelantado(string $proveedorNombre, string $numeroOp): string
    {
        $nombre = self::truncarNombre($proveedorNombre, 11);
        $nro = self::numeroParaConcepto($numeroOp);

        return sprintf('Pago ad.: %s #%s', $nombre, $nro);
    }

    /**
     * pago.c: sprintf(concepto_chp, "%s Ch: %ld", xstr, tchep[i].cheq);
     */
    public static function conceptoChequePropio(string $proveedorNombre, string $numeroCheque): string
    {
        $nombre = self::truncarNombre($proveedorNombre, 14);
        $nro = preg_replace('/\D+/', '', $numeroCheque) ?: $numeroCheque;
        if ($nro === '') {
            $nro = '0';
        }

        return sprintf('%s Ch: %s', $nombre, $nro);
    }

    private static function truncarNombre(string $nombre, int $max): string
    {
        $nombre = trim(preg_replace('/\s+/u', ' ', $nombre) ?? '');
        if ($nombre === '') {
            $nombre = 'Proveedor';
        }
        if (function_exists('mb_substr')) {
            return mb_substr($nombre, 0, $max);
        }

        return substr($nombre, 0, $max);
    }

    private static function numeroParaConcepto(string $numeroOp): string
    {
        $nro = trim($numeroOp);
        if ($nro === '') {
            return '0';
        }

        return $nro;
    }

    /**
     * @param  list<array<string, mixed>>  $asiento
     */
    private static function agregarAnticipoSiCorresponde(
        array &$asiento,
        int $empresaId,
        CuentacontableRepositoryInterface $cuentacontableRepository,
        string $conceptoAnticipo,
        string $conceptoPago,
        int $cuentaProveedorId,
        int $monedaPagoId = 1,
        float $cotizacionPago = 1.0,
    ): void {
        $linea = PagoproveedorAnticipoAsientoSupport::linea(
            $asiento,
            $empresaId,
            $monedaPagoId,
            $cotizacionPago
        );
        if ($linea !== null) {
            self::agregaCuenta(
                $asiento,
                $linea['cuentacontable_id'],
                $linea['moneda_id'],
                $linea['cotizacion'],
                'D',
                $linea['monto'],
                $cuentacontableRepository,
                $conceptoAnticipo
            );

            return;
        }

        // Sin cuenta de anticipo el sobrante sigue en Proveedores para que el asiento cierre.
        $residual = PagoproveedorAnticipoAsientoSupport::residual($asiento, $monedaPagoId, $cotizacionPago);
        if ($residual < PagoproveedorAnticipoAsientoSupport::TOLERANCIA || $cuentaProveedorId <= 0) {
            return;
        }
        if ($monedaPagoId <= 0) {
            $monedaPagoId = max(1, (int) config('cotizacion.ID_MONEDA_DEFAULT', 1));
        }

        self::agregaCuenta(
            $asiento,
            $cuentaProveedorId,
            $monedaPagoId,
            $cotizacionPago > 0 ? $cotizacionPago : 1.0,
            'D',
            $residual,
            $cuentacontableRepository,
            $conceptoPago
        );
    }

    /**
     * Cuenta de retención: Contable → Cuentas automáticas (pago.retencion_*).
     * IIBB: primero provincia (Compras → Retención IIBB); si no, fallback automático.
     */
    public static function cuentaIdRetencion(string $tipo, int $empresaId, ?int $provinciaId = null): int
    {
        return self::resolverCuentaRetencion((object) [
            'tiporetencion' => $tipo,
            'provincia_id' => $provinciaId,
        ], $empresaId);
    }

    /**
     * Cuenta de retención: Contable → Cuentas automáticas (pago.retencion_*).
     * IIBB: primero provincia (Compras → Retención IIBB); si no, fallback automático.
     */
    private static function resolverCuentaRetencion(object $ret, int $empresaId): int
    {
        $directo = (int) ($ret->cuentacontable_ids ?? $ret->cuentacontable_id ?? 0);
        if ($directo > 0) {
            return $directo;
        }

        $tipo = strtoupper(trim((string) ($ret->tiporetencion ?? '')));

        if (in_array($tipo, ['B', 'IIBB', 'RTP'], true)) {
            $provinciaId = (int) ($ret->provincia_ids ?? $ret->provincia_id ?? 0);
            if ($provinciaId > 0) {
                $reg = RetencionIIBB::query()->where('provincia_id', $provinciaId)->first();
                if ($reg && (int) ($reg->cuentacontable_id ?? 0) > 0) {
                    return (int) $reg->cuentacontable_id;
                }
            }
        }

        $clave = match ($tipo) {
            'G', 'GANANCIAS', 'RGP' => CuentaAutomaticaClaves::PAGO_RETENCION_GANANCIAS,
            'I', 'IVA', 'V', 'RIP', 'RIV' => CuentaAutomaticaClaves::PAGO_RETENCION_IVA,
            'S', 'SUSS', 'RSP' => CuentaAutomaticaClaves::PAGO_RETENCION_SUSS,
            'B', 'IIBB', 'RTP' => CuentaAutomaticaClaves::PAGO_RETENCION_IIBB,
            default => null,
        };

        if ($clave === null) {
            return 0;
        }
        if ($empresaId <= 0) {
            throw new RuntimeException('Falta la empresa para resolver la cuenta de retención '.$tipo.'.');
        }

        return (int) (CuentaAutomaticaResolver::resolverId($empresaId, $clave) ?? 0);
    }

    /**
     * @param  list<array<string, mixed>>  $asiento
     */
    private static function agregaCuenta(
        array &$asiento,
        int $cuentacontableId,
        int $monedaId,
        float $cotizacion,
        string $d_h,
        float $monto,
        CuentacontableRepositoryInterface $cuentacontableRepository,
        string $observacion = '',
        int $centrocostoId = 0,
        ?int $chequeId = null,
    ): void {
        $monto = round($monto, 2);
        if ($monto <= 0.0) {
            return;
        }

        $debe = $d_h === 'D' ? $monto : '';
        $haber = $d_h === 'H' ? $monto : '';
        $chequeId = $chequeId !== null && $chequeId > 0 ? $chequeId : null;

        $cuenta = $cuentacontableRepository->find($cuentacontableId);
        if ($cuenta === null) {
            return;
        }

        $ccGrabar = 0;
        if ($centrocostoId > 0 && AsientoCentrocostoObligatorioSupport::maneja($cuenta->manejaccosto ?? null)) {
            $ccGrabar = $centrocostoId;
        }

        $idx = null;
        // Con identidad de cheque no se acumula: una línea por cheque en la pata banco.
        if ($chequeId === null) {
            foreach ($asiento as $i => $linea) {
                $mismoLado = $d_h === 'H'
                    ? ($linea['haber'] !== '' && $linea['haber'] !== null)
                    : ($linea['debe'] !== '' && $linea['debe'] !== null);
                if ((int) ($linea['cheque_id'] ?? 0) > 0) {
                    continue;
                }
                if ((int) $linea['cuentacontable_id'] === $cuentacontableId
                    && (int) $linea['moneda_id'] === $monedaId
                    && (float) $linea['cotizacion'] === (float) $cotizacion
                    && (int) ($linea['centrocosto_id'] ?? 0) === $ccGrabar
                    && (string) ($linea['observacion'] ?? '') === $observacion
                    && $mismoLado) {
                    $idx = $i;
                    break;
                }
            }
        }

        if ($idx === null) {
            $asiento[] = [
                'cuentacontable_id' => $cuentacontableId,
                'codigo' => $cuenta->codigo,
                'nombre' => $cuenta->nombre,
                'moneda_id' => $monedaId,
                'cotizacion' => $cotizacion,
                'centrocosto_id' => $ccGrabar,
                'debe' => $debe,
                'haber' => $haber,
                'observacion' => $observacion,
                'cheque_id' => $chequeId,
                'carga_cuentacontable_manual' => 'N',
            ];

            return;
        }

        if ($debe !== '') {
            $asiento[$idx]['debe'] = round((float) ($asiento[$idx]['debe'] ?: 0) + $monto, 2);
        }
        if ($haber !== '') {
            $asiento[$idx]['haber'] = round((float) ($asiento[$idx]['haber'] ?: 0) + $monto, 2);
        }
    }

    /**
     * Parte la DC firmada en centros destino de la OC (mismo criterio que impuestos).
     * Si no hay destino usable, cae a resolverDesdeComprobante (cabecera / proveedor).
     *
     * @return array<int, float> centrocosto_id => importe firmado
     */
    public static function repartirDcPorCentroDestino(float $dcFirmada, ?object $comprobante): array
    {
        $dcFirmada = round($dcFirmada, 4);
        if (abs($dcFirmada) < 0.0001) {
            return [];
        }

        $oc = is_object($comprobante) ? ($comprobante->ordencompras ?? null) : null;
        $pesos = ComprobanteProveedorCentrocostoSupport::pesosDestinoOc(is_object($oc) ? $oc : null);
        if ($pesos !== []) {
            $signo = $dcFirmada < 0 ? -1.0 : 1.0;
            $out = [];
            foreach (ComprobanteProveedorCentrocostoSupport::repartirImporte(abs($dcFirmada), $pesos) as $trozo) {
                $ccId = (int) ($trozo['centrocosto_id'] ?? 0);
                $importe = round($signo * (float) ($trozo['importe'] ?? 0), 4);
                if (abs($importe) < 0.0001) {
                    continue;
                }
                $out[$ccId] = ($out[$ccId] ?? 0.0) + $importe;
            }
            if ($out !== []) {
                return $out;
            }
        }

        $ccDc = is_object($comprobante)
            ? ComprobanteProveedorCentrocostoSupport::resolverDesdeComprobante($comprobante)
            : 0;

        return [$ccDc => $dcFirmada];
    }

    /**
     * Corrige el CC de líneas de diferencia de cambio armadas desde el form.
     * El preview puede haber dejado el origen de cabecera; al grabar se reaplica el destino.
     *
     * @param  list<array<string, mixed>>  $asiento
     * @param  list<object|array<string, mixed>>  $datosComprobantes
     * @return list<array<string, mixed>>
     */
    public static function reaplicarCcDcDesdeComprobantes(array $asiento, array $datosComprobantes): array
    {
        $dcPorCentro = [];
        foreach ($datosComprobantes as $comp) {
            $comp = self::asObject($comp);
            $dcLinea = isset($comp->diferencias_cambio)
                ? (float) $comp->diferencias_cambio
                : (isset($comp->diferencia_cambio) ? (float) $comp->diferencia_cambio : 0.0);
            if (abs($dcLinea) < 0.0001) {
                continue;
            }

            $ccId = (int) ($comp->proveedor_cuentacorriente_ids ?? $comp->idcuentacorrientes ?? 0);
            $cc = $ccId > 0
                ? Proveedor_Cuentacorriente::query()
                    ->with([
                        'comprobante_proveedores.ordencompras.ordencompra_articulos',
                        'comprobante_proveedores.proveedores',
                    ])
                    ->find($ccId)
                : null;
            $signo = $cc !== null ? PagoproveedorAplicacionLadoSupport::signo($cc) : 1;
            $dcFirmada = $signo * $dcLinea;
            foreach (self::repartirDcPorCentroDestino($dcFirmada, $cc?->comprobante_proveedores) as $ccDc => $importeCc) {
                $dcPorCentro[$ccDc] = ($dcPorCentro[$ccDc] ?? 0.0) + $importeCc;
            }
        }

        if ($dcPorCentro === []) {
            return $asiento;
        }

        $codigoDc = ComprobanteProveedorDiferenciaCambioSupport::CODIGO_CUENTA;
        $idxsDc = [];
        foreach ($asiento as $i => $linea) {
            $codigo = preg_replace('/\D+/', '', (string) ($linea['codigo'] ?? '')) ?: '';
            if ($codigo === $codigoDc || (int) ($linea['codigo'] ?? 0) === (int) $codigoDc) {
                $idxsDc[] = $i;
            }
        }
        if ($idxsDc === []) {
            return $asiento;
        }

        // Un solo tramo de destino: pisa el CC de todas las líneas DC del form.
        if (count($dcPorCentro) === 1) {
            $ccDestino = (int) array_key_first($dcPorCentro);
            foreach ($idxsDc as $i) {
                $asiento[$i]['centrocosto_id'] = $ccDestino;
            }

            return $asiento;
        }

        // Varios destinos: consolidar líneas DC del form en un tramo por centro.
        $plantilla = $asiento[$idxsDc[0]];
        $asiento = array_values(array_filter(
            $asiento,
            static fn ($linea, $i) => ! in_array($i, $idxsDc, true),
            ARRAY_FILTER_USE_BOTH
        ));

        foreach ($dcPorCentro as $ccId => $dcTramo) {
            $importe = abs(round((float) $dcTramo, 2));
            if ($importe < 0.01) {
                continue;
            }
            $perdida = $dcTramo < 0;
            $asiento[] = array_merge($plantilla, [
                'centrocosto_id' => (int) $ccId,
                'debe' => $perdida ? $importe : '',
                'haber' => $perdida ? '' : $importe,
            ]);
        }

        return $asiento;
    }

    /**
     * @param  array<int, float>  $dcPorCentro  centrocosto_id destino de la OC (0 si no hay) => diferencia firmada
     * @param  list<array<string, mixed>>  $asiento
     */
    private static function agregarDcSiCorresponde(
        array &$asiento,
        array $dcPorCentro,
        int $cuentaApId,
        ?Proveedor $proveedor,
        CuentacontableRepositoryInterface $cuentacontableRepository,
        string $concepto,
        float $cotizacionPago = 1.0,
        bool $soloPnL = false,
        int $empresaId = 0,
    ): void {
        $dcTotal = round(array_sum($dcPorCentro), 4);
        if (abs($dcTotal) < 0.01) {
            return;
        }

        $cuentaDcId = self::resolverCuentaDcId($cuentaApId, $proveedor, $cuentacontableRepository, $empresaId);
        if ($cuentaDcId <= 0) {
            throw new RuntimeException(
                'Hay diferencia de cambio ('.number_format(abs($dcTotal), 2, ',', '.').') pero falta la cuenta '
                .'de diferencia de cambio en Proveedores ME/MN. Configúrela en Contable → Cuentas (Dif. de cambio).'
            );
        }

        $cuentaDc = $cuentacontableRepository->find($cuentaDcId);
        $partePorCentro = $cuentaDc !== null
            && AsientoCentrocostoObligatorioSupport::maneja($cuentaDc->manejaccosto ?? null);

        /** @var array<int, float> $tramos */
        $tramos = [];
        if ($partePorCentro) {
            foreach ($dcPorCentro as $ccId => $importe) {
                $importe = round((float) $importe, 4);
                if (abs($importe) < 0.01) {
                    continue;
                }
                $tramos[(int) $ccId] = $importe;
            }
        }
        if ($tramos === []) {
            $tramos[0] = $dcTotal;
        }

        $monedaLocal = self::monedaLocalId();
        $cot = self::cotizacionParaLinea($monedaLocal, $cotizacionPago);

        foreach ($tramos as $ccId => $dcTramo) {
            $importe = abs($dcTramo);
            // dc = valor_libro − valor_liquidación. dc < 0 → pérdida (Debe DC).
            $perdida = $dcTramo < 0;

            self::agregaCuenta(
                $asiento,
                $cuentaDcId,
                $monedaLocal,
                $cot,
                $perdida ? 'D' : 'H',
                $importe,
                $cuentacontableRepository,
                $concepto,
                (int) $ccId
            );

            // Misma moneda ME: contraasiento en AP en MN. Cruzada a MN a valor libro: solo P&L.
            if (! $soloPnL && $cuentaApId > 0) {
                self::agregaCuenta(
                    $asiento,
                    $cuentaApId,
                    $monedaLocal,
                    $cot,
                    $perdida ? 'H' : 'D',
                    $importe,
                    $cuentacontableRepository,
                    $concepto,
                    (int) $ccId
                );
            }
        }
    }

    private static function resolverCuentaDcId(
        int $cuentaApId,
        ?Proveedor $proveedor,
        CuentacontableRepositoryInterface $cuentacontableRepository,
        int $empresaId = 0,
    ): int {
        $ids = array_filter([
            $cuentaApId,
            (int) ($proveedor->cuentacontable_id ?? 0),
            (int) ($proveedor->cuentacontableme_id ?? 0),
        ]);
        foreach ($ids as $id) {
            $cuenta = $cuentacontableRepository->find($id);
            $dcId = (int) ($cuenta->cuentacontable_difcambio_id ?? 0);
            if ($dcId > 0 && $dcId !== (int) $id) {
                return $empresaId > 0
                    ? CuentacontableEmpresaHomologacionSupport::idParaEmpresa($dcId, $empresaId)
                    : $dcId;
            }
        }

        if ($empresaId > 0) {
            $fallback = \App\Models\Contable\Cuentacontable::query()
                ->where('empresa_id', $empresaId)
                ->where('codigo', '532020001')
                ->value('id');
            if ($fallback) {
                return (int) $fallback;
            }
        }

        return 0;
    }

    /**
     * @param  object|array<string, mixed>  $value
     */
    private static function asObject(object|array $value): object
    {
        return is_array($value) ? (object) $value : $value;
    }
}
