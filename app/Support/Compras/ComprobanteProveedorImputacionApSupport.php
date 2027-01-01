<?php

namespace App\Support\Compras;

use Carbon\Carbon;
use RuntimeException;

/**
 * Compara un documento de proveedores (factura, OPA, aplicación) contra su
 * imputación en AP MN + AP ME + anticipo, todo en pesos con la cotización de la operación.
 *
 * Convenio Haber−Debe (mismo que el mayor): Haber suma, Debe resta.
 * Factura (signo S) espera Haber AP; NC (signo R) espera Debe AP; OPA espera Debe anticipo;
 * aplicación OPA↔factura espera neto 0 en el trío (reclasificación).
 */
final class ComprobanteProveedorImputacionApSupport
{
    public const TIPO_COMPROBANTE = 'comprobante';

    public const TIPO_OPA = 'opa';

    public const TIPO_APLICACION = 'aplicacion';

    public const CUBETA_MN = 'mn';

    public const CUBETA_ME = 'me';

    public const CUBETA_ANTICIPO = 'anticipo';

    public const CUBETA_MIXTA = 'mixta';

    public const CUBETA_NINGUNA = 'ninguna';

    public const TOLERANCIA = 0.05;

    public static function esNotaCredito(?string $signo): bool
    {
        return strtoupper(trim((string) $signo)) === 'R';
    }

    /**
     * Línea CC de la factura (deuda/crédito por cuota), no aplicaciones ni OPP
     * que cancelan el saldo después.
     */
    public static function esLineaCcFactura(
        ?int $comprobanteProveedorCuotaId,
        ?int $pagoproveedorId = null,
    ): bool {
        return (int) ($comprobanteProveedorCuotaId ?? 0) > 0
            && (int) ($pagoproveedorId ?? 0) <= 0;
    }

    /**
     * @param  object{comprobante_proveedor_cuota_id?: mixed, pagoproveedor_id?: mixed}  $lineaCc
     */
    public static function esLineaCcDeudaFactura(object $lineaCc): bool
    {
        return self::esLineaCcFactura(
            isset($lineaCc->comprobante_proveedor_cuota_id) ? (int) $lineaCc->comprobante_proveedor_cuota_id : null,
            isset($lineaCc->pagoproveedor_id) ? (int) $lineaCc->pagoproveedor_id : null,
        );
    }

    /**
     * Lleva un importe a pesos. Si falta cotización de ME no corta el listado.
     */
    public static function aPesosTolerante(
        float $importe,
        int $monedaId,
        mixed $cotizacion,
        string|Carbon|null $fecha,
        string $contexto,
    ): float {
        try {
            return ComprobanteProveedorMonedaMotor::aMonedaLocal(
                $importe,
                $monedaId,
                $cotizacion,
                $fecha,
                $contexto
            );
        } catch (RuntimeException $e) {
            return ProveedorCuentacorrienteAplicacionLiquidacionSupport::valorLocal(
                $importe,
                (float) ($cotizacion ?: 1),
                ComprobanteProveedorMonedaMotor::normalizarMonedaId($monedaId)
            ) * ($importe < 0 ? -1 : 1);
        }
    }

    /**
     * Haber−Debe en pesos. `monto` del asiento: positivo = Debe, negativo = Haber.
     */
    public static function haberNetoArs(
        float $monto,
        int $monedaId,
        mixed $cotizacion,
        string|Carbon|null $fecha,
        string $contexto,
    ): float {
        $pesos = self::aPesosTolerante($monto, $monedaId, $cotizacion, $fecha, $contexto);

        return round(-1 * $pesos, 2);
    }

    public static function esperadoHaberNetoComprobante(
        float $total,
        int $monedaId,
        mixed $cotizacion,
        string|Carbon|null $fecha,
        bool $esNotaCredito,
        string $contexto = 'el comprobante de proveedor',
    ): float {
        $ars = self::aPesosTolerante(abs($total), $monedaId, $cotizacion, $fecha, $contexto);

        return $esNotaCredito ? round(-1 * $ars, 2) : $ars;
    }

    public static function esperadoHaberNetoOpa(
        float $total,
        int $monedaId,
        mixed $cotizacion,
        string|Carbon|null $fecha,
        string $contexto = 'el anticipo OPA',
    ): float {
        $ars = self::aPesosTolerante(abs($total), $monedaId, $cotizacion, $fecha, $contexto);

        return round(-1 * $ars, 2);
    }

    public static function esperadoHaberNetoAplicacion(): float
    {
        return 0.0;
    }

    /**
     * @param  list<array{cuentacontable_id:int, monto:float, moneda_id:int, cotizacion:mixed, fecha?:string|null}>  $movimientos
     * @param  array{mn: array<int, true>, me: array<int, true>, anticipo: array<int, true>}  $catalogo
     * @return array{ap_mn: float, ap_me: float, anticipo: float, ap: float, trio: float, cubeta: string}
     */
    public static function imputacionTrio(array $movimientos, array $catalogo, string $contexto): array
    {
        $apMn = 0.0;
        $apMe = 0.0;
        $anticipo = 0.0;

        foreach ($movimientos as $mov) {
            $cuentaId = (int) ($mov['cuentacontable_id'] ?? 0);
            $cubeta = self::clasificarCuenta($cuentaId, $catalogo);
            if ($cubeta === null) {
                continue;
            }

            $neto = self::haberNetoArs(
                (float) ($mov['monto'] ?? 0),
                (int) ($mov['moneda_id'] ?? 1),
                $mov['cotizacion'] ?? 1,
                $mov['fecha'] ?? null,
                $contexto
            );

            if ($cubeta === self::CUBETA_MN) {
                $apMn += $neto;
            } elseif ($cubeta === self::CUBETA_ME) {
                $apMe += $neto;
            } else {
                $anticipo += $neto;
            }
        }

        $apMn = round($apMn, 2);
        $apMe = round($apMe, 2);
        $anticipo = round($anticipo, 2);
        $trio = round($apMn + $apMe + $anticipo, 2);

        return [
            'ap_mn' => $apMn,
            'ap_me' => $apMe,
            'anticipo' => $anticipo,
            'ap' => round($apMn + $apMe, 2),
            'trio' => $trio,
            'cubeta' => self::cubetaDesdeImportes($apMn, $apMe, $anticipo),
        ];
    }

    /**
     * Haber de la cuenta cargada en el proveedor.
     *
     * Factura: solo el haber (monto negativo). Nota de crédito: solo el debe
     * (monto positivo). Si el gasto está en la misma cuenta, ese lado no se netea:
     * es la pierna de gasto, no la de la deuda.
     *
     * @param  list<array{cuentacontable_id:int, monto:float, moneda_id:int, cotizacion:mixed, fecha?:string|null}>  $movimientos
     */
    public static function haberEnCuentaProveedor(
        array $movimientos,
        int $cuentaProveedorId,
        bool $esNotaCredito,
        string $contexto,
    ): float {
        if ($cuentaProveedorId <= 0) {
            return 0.0;
        }

        $suma = 0.0;
        foreach ($movimientos as $mov) {
            if ((int) ($mov['cuentacontable_id'] ?? 0) !== $cuentaProveedorId) {
                continue;
            }

            $monto = (float) ($mov['monto'] ?? 0);
            $esPiernaDeuda = $esNotaCredito ? $monto > 0 : $monto < 0;
            if (! $esPiernaDeuda) {
                continue;
            }

            $suma += self::haberNetoArs(
                $monto,
                (int) ($mov['moneda_id'] ?? 1),
                $mov['cotizacion'] ?? 1,
                $mov['fecha'] ?? null,
                $contexto
            );
        }

        return round($suma, 2);
    }

    /**
     * Haber neto en proveedores (MN+ME). La CC de un comprobante se compara con esto,
     * no con el trío: en factura anticipada el debe a anticipo cancela el haber a AP.
     *
     * @param  array{ap?: float, ap_mn?: float, ap_me?: float}  $imputado
     */
    public static function haberAp(array $imputado): float
    {
        if (isset($imputado['ap'])) {
            return round((float) $imputado['ap'], 2);
        }

        return round((float) ($imputado['ap_mn'] ?? 0) + (float) ($imputado['ap_me'] ?? 0), 2);
    }

    /**
     * @param  array{mn: array<int, true>, me: array<int, true>, anticipo: array<int, true>}  $catalogo
     */
    public static function clasificarCuenta(int $cuentaId, array $catalogo): ?string
    {
        if ($cuentaId <= 0) {
            return null;
        }
        if (! empty($catalogo['anticipo'][$cuentaId])) {
            return self::CUBETA_ANTICIPO;
        }
        if (! empty($catalogo['me'][$cuentaId])) {
            return self::CUBETA_ME;
        }
        if (! empty($catalogo['mn'][$cuentaId])) {
            return self::CUBETA_MN;
        }

        return null;
    }

    /**
     * @param  array{codigo_mn?: array<int, true>, codigo_me?: array<int, true>, codigo_anticipo?: array<int, true>}  $catalogo
     */
    public static function clasificarCodigo(int $codigo, array $catalogo): ?string
    {
        if ($codigo <= 0) {
            return null;
        }
        if (! empty($catalogo['codigo_anticipo'][$codigo])) {
            return self::CUBETA_ANTICIPO;
        }
        if (! empty($catalogo['codigo_me'][$codigo])) {
            return self::CUBETA_ME;
        }
        if (! empty($catalogo['codigo_mn'][$codigo])) {
            return self::CUBETA_MN;
        }

        return null;
    }

    public static function cubetaDesdeImportes(float $apMn, float $apMe, float $anticipo): string
    {
        $hits = [];
        if (abs($apMn) >= self::TOLERANCIA) {
            $hits[] = self::CUBETA_MN;
        }
        if (abs($apMe) >= self::TOLERANCIA) {
            $hits[] = self::CUBETA_ME;
        }
        if (abs($anticipo) >= self::TOLERANCIA) {
            $hits[] = self::CUBETA_ANTICIPO;
        }

        if ($hits === []) {
            return self::CUBETA_NINGUNA;
        }
        if (count($hits) > 1) {
            return self::CUBETA_MIXTA;
        }

        return $hits[0];
    }

    public static function desvia(float $a, float $b, float $tolerancia = self::TOLERANCIA): bool
    {
        return abs(round($a - $b, 2)) >= $tolerancia;
    }

    /**
     * @return array{diferencia: float, ok: bool, alertas: list<string>}
     */
    public static function evaluar(
        float $esperado,
        float $imputado,
        ?string $cubetaEsperada,
        string $cubetaImputada,
        bool $tieneAsiento,
        bool $asientoRechazado,
        string $tipo,
        float $tolerancia = self::TOLERANCIA,
    ): array {
        $alertas = [];
        if (! $tieneAsiento) {
            $alertas[] = 'Sin asiento';
        }
        if ($asientoRechazado) {
            $alertas[] = 'Asiento rechazado';
        }

        $diferencia = round($imputado - $esperado, 2);
        if (self::desvia($imputado, $esperado, $tolerancia)) {
            $alertas[] = 'Distorsión en AP/anticipo';
        }

        if ($tipo === self::TIPO_COMPROBANTE
            && $cubetaEsperada
            && $cubetaImputada !== self::CUBETA_NINGUNA
            && $cubetaImputada !== $cubetaEsperada
            && ! self::esFacturaAnticipadaMixta($cubetaImputada, $imputado, $esperado, $tolerancia)) {
            $alertas[] = 'Cuenta distinta a la esperada (MN/ME/anticipo)';
        }

        if ($tipo === self::TIPO_COMPROBANTE && $cubetaImputada === self::CUBETA_ANTICIPO) {
            $alertas[] = 'El comprobante imputó anticipo';
        }

        if ($tipo === self::TIPO_OPA
            && $cubetaEsperada === self::CUBETA_ANTICIPO
            && in_array($cubetaImputada, [self::CUBETA_MN, self::CUBETA_ME], true)) {
            $alertas[] = 'OPA imputó proveedores en vez de anticipo';
        }

        return [
            'diferencia' => $diferencia,
            'ok' => $alertas === [],
            'alertas' => $alertas,
        ];
    }

    /**
     * Control diario: CC de la factura vs haber AP del asiento vs haber AP de ctamov.
     * Opcionalmente exige que la CC coincida con el importe de la factura (esperado).
     * El anticipo de una factura anticipada se controla aparte (no entra al neto vs CC).
     *
     * @return array{
     *     ok: bool,
     *     alertas: list<string>,
     *     diff_cc_asiento: float,
     *     diff_asiento_ctamov: float,
     *     diff_cc_ctamov: float,
     *     diff_cc_factura: float|null
     * }
     */
    public static function evaluarTresPatas(
        float $ccArs,
        float $asientoArs,
        float $ctamovArs,
        bool $tieneCc,
        bool $tieneAsiento,
        bool $tieneCtamov,
        float $tolerancia = self::TOLERANCIA,
        float $asientoAnticipoArs = 0.0,
        float $ctamovAnticipoArs = 0.0,
        ?float $facturaArs = null,
    ): array {
        $alertas = [];
        if (! $tieneCc) {
            $alertas[] = 'Sin CC';
        }
        if (! $tieneAsiento) {
            $alertas[] = 'Sin asiento';
        }
        if (! $tieneCtamov) {
            $alertas[] = 'Sin ctamov Anita';
        }

        if ($tieneCc && $facturaArs !== null && self::desvia($ccArs, $facturaArs, $tolerancia)) {
            $alertas[] = 'CC ≠ factura';
        }
        if ($tieneCc && $tieneAsiento && self::desvia($asientoArs, $ccArs, $tolerancia)) {
            $alertas[] = 'CC ≠ asiento';
        }
        if ($tieneAsiento && $tieneCtamov && self::desvia($ctamovArs, $asientoArs, $tolerancia)) {
            $alertas[] = 'Asiento ≠ ctamov';
        }
        if ($tieneCc && $tieneCtamov && self::desvia($ctamovArs, $ccArs, $tolerancia)) {
            $alertas[] = 'CC ≠ ctamov';
        }
        if ($tieneAsiento && $tieneCtamov
            && self::desvia($asientoAnticipoArs, $ctamovAnticipoArs, $tolerancia)) {
            $alertas[] = 'Anticipo asiento ≠ ctamov';
        }

        return [
            'ok' => $alertas === [],
            'alertas' => $alertas,
            'diff_cc_asiento' => round($asientoArs - $ccArs, 2),
            'diff_asiento_ctamov' => round($ctamovArs - $asientoArs, 2),
            'diff_cc_ctamov' => round($ctamovArs - $ccArs, 2),
            'diff_cc_factura' => $facturaArs === null ? null : round($ccArs - $facturaArs, 2),
        ];
    }

    /**
     * Comprobante de ingresos/egresos: no tiene cuenta corriente.
     * Suma el DEBE del asiento del movimiento por FK `comprobante_proveedor_id`
     * (la escribe IngresoEgresoComprobanteIvaAsientoVinculoService).
     * Fallback: mismo código de cuenta + importe (con tolerancia de centavos)
     * solo para líneas aún sin vincular. El ctamov lo controla el mail de I/E.
     *
     * Si después quedan DEBE sin FK (cargados a mano en el asiento del I/E,
     * p. ej. IIBB agregado después) y el asiento no tiene DEBE de otro
     * comprobante, se enganchan a este. La cotización de la operación (líneas
     * ya vinculadas) manda al pasar a pesos: una cotización distinta en la
     * línea suelta no inventa un desvío de montos.
     *
     * Si `$facturaArs` viene informado y el DEBE ya ligado (FK / concepto)
     * cierra con la factura, el suelto no se suma: es otro gasto del mismo
     * I/E. El motivo de esa línea sin vínculo lo arma
     * `diagnosticarDebeSinVinculoIngresoEgreso`.
     *
     * @param  list<array{monto: float, codigo?: string, comprobante_proveedor_id?: int, moneda_id?: int, cotizacion?: mixed, fecha?: string|null}>  $lineasDebe
     * @param  list<array{monto: float, codigo?: string}>  $conceptos
     */
    public static function importeDebeIngresoEgreso(
        int $comprobanteId,
        array $lineasDebe,
        array $conceptos,
        float $tolerancia = self::TOLERANCIA,
        ?float $facturaArs = null,
    ): float {
        $usadas = [];

        // 1) Contrato: líneas ya vinculadas por FK al comprobante.
        foreach ($lineasDebe as $i => $linea) {
            $dueno = (int) ($linea['comprobante_proveedor_id'] ?? 0);
            if ($comprobanteId > 0 && $dueno === $comprobanteId) {
                $usadas[$i] = true;
            }
        }

        // 2) Fallback para DEBE sin FK (vinculación pendiente / centavo de cuadre).
        $tolerancia = max(0.0, round($tolerancia, 2));
        foreach ($conceptos as $concepto) {
            $codigo = trim((string) ($concepto['codigo'] ?? ''));
            $monto = round((float) ($concepto['monto'] ?? 0), 2);
            if ($codigo === '' || abs($monto) < 0.0001) {
                continue;
            }

            $mejor = null;
            $mejorDiff = null;
            foreach ($lineasDebe as $i => $linea) {
                if (isset($usadas[$i])) {
                    continue;
                }
                if ((int) ($linea['comprobante_proveedor_id'] ?? 0) > 0) {
                    continue;
                }
                if (trim((string) ($linea['codigo'] ?? '')) !== $codigo) {
                    continue;
                }
                $diff = abs(round((float) ($linea['monto'] ?? 0), 2) - $monto);
                if ($diff > $tolerancia + 0.00001) {
                    continue;
                }
                if ($mejorDiff === null || $diff < $mejorDiff) {
                    $mejor = $i;
                    $mejorDiff = $diff;
                    if ($diff < 0.00001) {
                        break;
                    }
                }
            }

            if ($mejor === null) {
                continue;
            }

            $usadas[$mejor] = true;
        }

        // Cotización de la operación: la de las líneas ya enganchadas (FK / concepto).
        $cotizacionOperacion = self::cotizacionesOperacionIngresoEgreso($lineasDebe, array_keys($usadas));
        $sumaLigada = self::sumarLineasIngresoEgresoUsadas($lineasDebe, array_keys($usadas), $cotizacionOperacion);

        // Factura ya cubierta por lo ligado: el DEBE suelto es otro renglón del I/E.
        if ($facturaArs !== null && ! self::desvia($sumaLigada, $facturaArs, $tolerancia)) {
            return $sumaLigada;
        }

        // 3) DEBE suelto del mismo I/E (sin concepto / sin FK): si no hay otro
        //    comprobante en el asiento, cuenta para este. No toma HABER (monto ≤ 0).
        if ($comprobanteId > 0 && ! self::debeIngresoEgresoTieneOtroComprobante($lineasDebe, $comprobanteId)) {
            foreach ($lineasDebe as $i => $linea) {
                if (isset($usadas[$i])) {
                    continue;
                }
                if ((int) ($linea['comprobante_proveedor_id'] ?? 0) > 0) {
                    continue;
                }
                if (round((float) ($linea['monto'] ?? 0), 2) <= 0) {
                    continue;
                }
                $usadas[$i] = true;
            }
        }

        return self::sumarLineasIngresoEgresoUsadas($lineasDebe, array_keys($usadas), $cotizacionOperacion);
    }

    /**
     * @param  list<array{monto?: float, moneda_id?: int, cotizacion?: mixed, fecha?: string|null}>  $lineasDebe
     * @param  list<int>  $indices
     * @param  array<int, float>  $cotizacionOperacion
     */
    private static function sumarLineasIngresoEgresoUsadas(
        array $lineasDebe,
        array $indices,
        array $cotizacionOperacion,
    ): float {
        $suma = 0.0;
        foreach ($indices as $i) {
            if (! isset($lineasDebe[$i])) {
                continue;
            }
            $suma += self::lineaIngresoEgresoEnPesosConOperacion($lineasDebe[$i], $cotizacionOperacion);
        }

        return round($suma, 2);
    }

    /**
     * DEBE del asiento I/E sin `comprobante_proveedor_id`, con el motivo por el
     * que el vínculo automático no lo ató a una factura del mismo movimiento.
     *
     * Mismo criterio que el control al guardar (IngresoEgresoAsientoFacturasSupport):
     * si todas las facturas cierran con lo ya ligado, un renglón suelto está permitido
     * y solo se informa. `revisar` = true cuando a alguna factura le falta o sobra importe.
     *
     * @param  list<array{monto?: float, codigo?: string, nombre_cuenta?: string, observacion?: string, comprobante_proveedor_id?: int, asiento_movimiento_id?: int}>  $lineasDebe
     * @param  list<array{monto?: float, codigo?: string, comprobante_proveedor_id?: int, comprobante_etiqueta?: string, concepto_nombre?: string}>  $conceptos
     * @return list<array{
     *     asiento_movimiento_id: int,
     *     codigo: string,
     *     nombre_cuenta: string,
     *     monto: float,
     *     monto_ars: float,
     *     moneda_id: int,
     *     observacion: string,
     *     motivo_codigo: string,
     *     motivo: string,
     *     revisar: bool
     * }>
     *
     * @param  array<int, float>  $facturasArs  comprobante_proveedor.id → total en pesos
     */
    public static function diagnosticarDebeSinVinculoIngresoEgreso(
        array $lineasDebe,
        array $conceptos,
        float $tolerancia = self::TOLERANCIA,
        array $facturasArs = [],
    ): array {
        $tolerancia = max(0.0, round($tolerancia, 2));
        $pendientes = [];
        foreach ($conceptos as $i => $concepto) {
            $pendientes[$i] = $concepto;
        }

        $observacionPorComprobante = [];
        foreach ($lineasDebe as $linea) {
            $dueno = (int) ($linea['comprobante_proveedor_id'] ?? 0);
            if ($dueno <= 0) {
                continue;
            }
            self::consumirConceptoDiagnostico($pendientes, $dueno, $linea, $tolerancia);
            $obs = trim((string) ($linea['observacion'] ?? ''));
            if ($obs !== '') {
                $observacionPorComprobante[$dueno][$obs] = true;
            }
        }

        $etiquetas = [];
        foreach ($conceptos as $concepto) {
            $id = (int) ($concepto['comprobante_proveedor_id'] ?? 0);
            $etiqueta = trim((string) ($concepto['comprobante_etiqueta'] ?? ''));
            if ($id > 0 && $etiqueta !== '') {
                $etiquetas[$id] = $etiqueta;
            }
        }
        $listaFacturas = $etiquetas === [] ? 'las facturas del I/E' : implode(', ', array_values($etiquetas));

        if ($facturasArs === []) {
            foreach ($conceptos as $concepto) {
                $id = (int) ($concepto['comprobante_proveedor_id'] ?? 0);
                $facturasArs[$id] = ($facturasArs[$id] ?? 0.0) + (float) ($concepto['monto'] ?? 0);
            }
        }

        // Todo en pesos con la cotización de la operación, igual que el cuadre.
        $ligadas = [];
        $sueltas = [];
        foreach ($lineasDebe as $i => $linea) {
            if ((int) ($linea['comprobante_proveedor_id'] ?? 0) > 0) {
                $ligadas[] = $i;
            } elseif (round((float) ($linea['monto'] ?? 0), 2) > 0) {
                $sueltas[] = $i;
            }
        }
        $cotizacionOperacion = self::cotizacionesOperacionIngresoEgreso($lineasDebe, $ligadas);
        $faltantes = [];
        $controlCierra = true;
        foreach ($facturasArs as $id => $totalArs) {
            $propias = array_values(array_filter(
                $ligadas,
                static fn (int $i): bool => (int) $lineasDebe[$i]['comprobante_proveedor_id'] === (int) $id
            ));
            $ligadoArs = self::sumarLineasIngresoEgresoUsadas($lineasDebe, $propias, $cotizacionOperacion);
            if (self::desvia((float) $totalArs, $ligadoArs, $tolerancia)) {
                $faltantes[(int) $id] = round((float) $totalArs - $ligadoArs, 2);
                // Mismo cálculo que el cuadre: no alertar acá lo que el control da por bueno
                // (p. ej. liquidación de tarjeta, que se graba sin factura por renglón).
                $imputado = self::importeDebeIngresoEgreso(
                    (int) $id,
                    $lineasDebe,
                    array_values(array_filter(
                        $conceptos,
                        static fn (array $c): bool => (int) ($c['comprobante_proveedor_id'] ?? 0) === (int) $id
                    )),
                    $tolerancia,
                    (float) $totalArs,
                );
                $controlCierra = $controlCierra && ! self::desvia((float) $totalArs, $imputado, $tolerancia);
            }
        }
        $sueltasArs = self::sumarLineasIngresoEgresoUsadas($lineasDebe, $sueltas, $cotizacionOperacion);
        $completa = [];
        foreach ($faltantes as $id => $falta) {
            if (! self::desvia($falta, $sueltasArs, $tolerancia)) {
                $completa[] = $id;
            }
        }

        $out = [];
        foreach ($sueltas as $i) {
            $linea = $lineasDebe[$i];
            $monto = round((float) ($linea['monto'] ?? 0), 2);
            if ($facturasArs !== [] && $faltantes === []) {
                $diag = [
                    'motivo_codigo' => 'facturas_cubiertas',
                    'motivo' => 'El renglón no tiene factura asignada y a ninguna factura del I/E le falta importe: es un gasto aparte, sin comprobante cargado.'
                        .self::pistaObservacionFactura(trim((string) ($linea['observacion'] ?? '')), $observacionPorComprobante, $etiquetas),
                ];
            } else {
                $diag = self::motivoDebeSinVinculo($linea, $pendientes, $listaFacturas, $observacionPorComprobante, $etiquetas, $tolerancia);
                if ($controlCierra && ! str_starts_with($diag['motivo_codigo'], 'empate_')) {
                    $diag = [
                        'motivo_codigo' => 'asiento_cierra_sin_asignar',
                        'motivo' => 'El renglón no tiene factura asignada, pero el asiento cierra con el total de las facturas del I/E.',
                    ];
                } elseif (count($completa) === 1 && ! str_starts_with($diag['motivo_codigo'], 'empate_')) {
                    $diag = [
                        'motivo_codigo' => 'suma_completa_factura',
                        'motivo' => 'El renglón no tiene factura asignada. Los renglones sueltos suman $ '
                            .self::fmtImporteDiagnostico($sueltasArs).', justo lo que le falta a '
                            .($etiquetas[$completa[0]] ?? '#'.$completa[0])
                            .': hay que asignarla en la columna Factura del asiento.',
                    ];
                }
            }
            $out[] = [
                'asiento_movimiento_id' => (int) ($linea['asiento_movimiento_id'] ?? 0),
                'codigo' => trim((string) ($linea['codigo'] ?? '')),
                'nombre_cuenta' => trim((string) ($linea['nombre_cuenta'] ?? '')),
                'monto' => $monto,
                'monto_ars' => self::sumarLineasIngresoEgresoUsadas($lineasDebe, [$i], $cotizacionOperacion),
                'moneda_id' => (int) ($linea['moneda_id'] ?? 1),
                'observacion' => trim((string) ($linea['observacion'] ?? '')),
                'motivo_codigo' => $diag['motivo_codigo'],
                'motivo' => $diag['motivo'],
                'revisar' => ! in_array($diag['motivo_codigo'], ['facturas_cubiertas', 'asiento_cierra_sin_asignar'], true),
            ];
        }

        return $out;
    }

    /**
     * @param  array<int, array<string, mixed>>  $pendientes
     * @param  array<string, mixed>  $linea
     */
    private static function consumirConceptoDiagnostico(
        array &$pendientes,
        int $comprobanteId,
        array $linea,
        float $tolerancia,
    ): void {
        $codigo = trim((string) ($linea['codigo'] ?? ''));
        $monto = round((float) ($linea['monto'] ?? 0), 2);
        $mejor = null;
        $mejorDiff = null;
        foreach ($pendientes as $i => $concepto) {
            if ((int) ($concepto['comprobante_proveedor_id'] ?? 0) !== $comprobanteId) {
                continue;
            }
            if ($codigo !== '' && trim((string) ($concepto['codigo'] ?? '')) !== $codigo) {
                continue;
            }
            $diff = abs(round((float) ($concepto['monto'] ?? 0), 2) - $monto);
            if ($diff > $tolerancia + 0.00001) {
                continue;
            }
            if ($mejorDiff === null || $diff < $mejorDiff) {
                $mejor = $i;
                $mejorDiff = $diff;
            }
        }
        if ($mejor !== null) {
            unset($pendientes[$mejor]);
        }
    }

    /**
     * @param  array<string, mixed>  $linea
     * @param  array<int, array<string, mixed>>  $pendientes
     * @param  array<int, array<string, true>>  $observacionPorComprobante
     * @param  array<int, string>  $etiquetas
     * @return array{motivo_codigo: string, motivo: string}
     */
    private static function motivoDebeSinVinculo(
        array $linea,
        array $pendientes,
        string $listaFacturas,
        array $observacionPorComprobante,
        array $etiquetas,
        float $tolerancia,
    ): array {
        $codigo = trim((string) ($linea['codigo'] ?? ''));
        $monto = round((float) ($linea['monto'] ?? 0), 2);
        $obs = trim((string) ($linea['observacion'] ?? ''));

        $matchCuentaImporte = [];
        $matchCuenta = [];
        $matchImporte = [];
        $matchImporteSinCuenta = [];
        foreach ($pendientes as $concepto) {
            $cCodigo = trim((string) ($concepto['codigo'] ?? ''));
            $cMonto = round((float) ($concepto['monto'] ?? 0), 2);
            $diff = abs($cMonto - $monto);
            $mismaCuenta = $codigo !== '' && $cCodigo !== '' && $codigo === $cCodigo;
            $mismoImporte = $diff <= $tolerancia + 0.00001;
            if ($mismaCuenta && $mismoImporte) {
                $matchCuentaImporte[] = $concepto;
            } elseif ($mismaCuenta) {
                $matchCuenta[] = $concepto;
            } elseif ($mismoImporte && $cCodigo === '') {
                $matchImporteSinCuenta[] = $concepto;
            } elseif ($mismoImporte) {
                $matchImporte[] = $concepto;
            }
        }

        $pistaObs = self::pistaObservacionFactura($obs, $observacionPorComprobante, $etiquetas);

        if (count($matchCuentaImporte) === 1) {
            $c = $matchCuentaImporte[0];

            return [
                'motivo_codigo' => 'empate_no_grabado',
                'motivo' => 'El renglón no tiene factura asignada. Cuenta e importe coinciden con '
                    .self::etiquetaConceptoDiagnostico($c)
                    .', pero la FK no se grabó.'.$pistaObs,
            ];
        }
        if (count($matchCuentaImporte) > 1) {
            $labs = [];
            foreach ($matchCuentaImporte as $c) {
                $labs[] = self::etiquetaConceptoDiagnostico($c);
            }

            return [
                'motivo_codigo' => 'empate_ambiguo',
                'motivo' => 'El renglón no tiene factura asignada y cuenta+importe coinciden con más de un concepto ('
                    .implode('; ', $labs).'). El vínculo automático no elige.'.$pistaObs,
            ];
        }
        if ($matchCuenta !== []) {
            $c = $matchCuenta[0];

            return [
                'motivo_codigo' => 'cuenta_sin_importe',
                'motivo' => 'El renglón no tiene factura asignada. La cuenta '.$codigo
                    .' está en '.self::etiquetaConceptoDiagnostico($c)
                    .' pero el importe de la línea ('.self::fmtImporteDiagnostico($monto)
                    .') no coincide.'.$pistaObs,
            ];
        }
        if ($matchImporteSinCuenta !== []) {
            $c = $matchImporteSinCuenta[0];

            return [
                'motivo_codigo' => 'concepto_sin_cuenta',
                'motivo' => 'El renglón no tiene factura asignada. El importe coincide con '
                    .self::etiquetaConceptoDiagnostico($c)
                    .', pero ese concepto no tiene cuenta debe; el respaldo cuenta+importe no pudo atarlo.'.$pistaObs,
            ];
        }
        if ($matchImporte !== []) {
            $c = $matchImporte[0];

            return [
                'motivo_codigo' => 'importe_sin_cuenta',
                'motivo' => 'El renglón no tiene factura asignada. El importe '
                    .self::fmtImporteDiagnostico($monto).' coincide con '
                    .self::etiquetaConceptoDiagnostico($c)
                    .' pero la línea está en cuenta '.($codigo !== '' ? $codigo : 'sin código').'.'.$pistaObs,
            ];
        }

        return [
            'motivo_codigo' => 'sin_empate',
            'motivo' => 'El renglón no tiene factura asignada y no hay empate cuenta+importe con los conceptos de '
                .$listaFacturas.'.'.$pistaObs,
        ];
    }

    /**
     * @param  array<string, mixed>  $concepto
     */
    private static function etiquetaConceptoDiagnostico(array $concepto): string
    {
        $factura = trim((string) ($concepto['comprobante_etiqueta'] ?? ''));
        if ($factura === '') {
            $id = (int) ($concepto['comprobante_proveedor_id'] ?? 0);
            $factura = $id > 0 ? '#'.$id : 'la factura';
        }
        $nombre = trim((string) ($concepto['concepto_nombre'] ?? ''));
        $codigo = trim((string) ($concepto['codigo'] ?? ''));
        $monto = self::fmtImporteDiagnostico((float) ($concepto['monto'] ?? 0));
        $partes = [$factura];
        if ($nombre !== '') {
            $partes[] = $nombre;
        }
        if ($codigo !== '') {
            $partes[] = 'cuenta '.$codigo;
        }
        $partes[] = '$ '.$monto;

        return implode(' · ', $partes);
    }

    /**
     * @param  array<int, array<string, true>>  $observacionPorComprobante
     * @param  array<int, string>  $etiquetas
     */
    private static function pistaObservacionFactura(
        string $observacion,
        array $observacionPorComprobante,
        array $etiquetas,
    ): string {
        if ($observacion === '') {
            return '';
        }
        foreach ($observacionPorComprobante as $compId => $obsSet) {
            if (! isset($obsSet[$observacion])) {
                continue;
            }
            $etiqueta = $etiquetas[$compId] ?? ('#'.$compId);

            return ' La observación replica la de '.$etiqueta.'.';
        }

        return '';
    }

    private static function fmtImporteDiagnostico(float $monto): string
    {
        return number_format(round($monto, 2), 2, ',', '.');
    }

    /**
     * @param  list<array{comprobante_proveedor_id?: int}>  $lineasDebe
     */
    public static function debeIngresoEgresoTieneOtroComprobante(array $lineasDebe, int $comprobanteId): bool
    {
        foreach ($lineasDebe as $linea) {
            $dueno = (int) ($linea['comprobante_proveedor_id'] ?? 0);
            if ($dueno > 0 && $dueno !== $comprobanteId) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array{moneda_id?: int, cotizacion?: mixed}>  $lineasDebe
     * @param  list<int>  $indices
     * @return array<int, float> moneda_id → cotización
     */
    private static function cotizacionesOperacionIngresoEgreso(array $lineasDebe, array $indices): array
    {
        $out = [];
        foreach ($indices as $i) {
            if (! isset($lineasDebe[$i])) {
                continue;
            }
            $linea = $lineasDebe[$i];
            $moneda = (int) ($linea['moneda_id'] ?? 1);
            if (! ComprobanteProveedorMonedaMotor::esMonedaExtranjera($moneda)) {
                continue;
            }
            $tasa = (float) ($linea['cotizacion'] ?? 0);
            if ($tasa <= ComprobanteProveedorMonedaMotor::COTIZACION_MINIMA) {
                continue;
            }
            if (! isset($out[$moneda])) {
                $out[$moneda] = $tasa;
            }
        }

        return $out;
    }

    /**
     * @param  array{monto?: float, moneda_id?: int, cotizacion?: mixed, fecha?: string|null}  $linea
     * @param  array<int, float>  $cotizacionOperacion
     */
    private static function lineaIngresoEgresoEnPesosConOperacion(array $linea, array $cotizacionOperacion): float
    {
        $moneda = (int) ($linea['moneda_id'] ?? 1);
        if (isset($cotizacionOperacion[$moneda])) {
            $linea['cotizacion'] = $cotizacionOperacion[$moneda];
        }

        return self::lineaIngresoEgresoEnPesos($linea);
    }

    /**
     * Pesos del I/E. Si el asiento está en moneda extranjera, manda su cotización
     * (la de la operación), no la del día que reemplaza un 1 guardado en la factura.
     * También cubre cabeceras grabadas como MN (moneda_id=1 / cotización 1) cuando
     * las líneas DEBE propias del comprobante están en ME (falso desvío tipo ICO 15503).
     *
     * @param  list<array{monto?: float, moneda_id?: int, cotizacion?: mixed, comprobante_proveedor_id?: int}>  $lineasDebe
     */
    public static function facturaIngresoEgresoEnPesos(
        float $totalOrigen,
        float $totalArs,
        int $monedaId,
        array $lineasDebe,
        int $comprobanteId,
    ): float {
        $cotizacion = self::cotizacionAsientoEnMoneda($lineasDebe, $comprobanteId, $monedaId);
        if ($cotizacion === null) {
            return round($totalArs, 2);
        }

        return round(abs($totalOrigen) * $cotizacion, 2);
    }

    /**
     * Cotización ME del asiento para expresar la factura en pesos.
     * 1) Si la cabecera es ME: líneas de esa moneda (propias, o sueltas sin FK).
     * 2) Si la cabecera dice MN pero el DEBE propio está en ME: cotización de esas líneas.
     *    No usa líneas sueltas ajenas (evita convertir un I/E en pesos por un renglón ME de otro).
     *
     * @param  list<array{moneda_id?: int, cotizacion?: mixed, comprobante_proveedor_id?: int}>  $lineasDebe
     */
    public static function cotizacionAsientoEnMoneda(array $lineasDebe, int $comprobanteId, int $monedaId): ?float
    {
        $cabeceraMe = ComprobanteProveedorMonedaMotor::esMonedaExtranjera($monedaId);
        $propia = null;
        $comun = null;
        $propiaMeCualquiera = null;

        foreach ($lineasDebe as $linea) {
            $lineaMoneda = (int) ($linea['moneda_id'] ?? 1);
            if (! ComprobanteProveedorMonedaMotor::esMonedaExtranjera($lineaMoneda)) {
                continue;
            }
            $tasa = (float) ($linea['cotizacion'] ?? 0);
            if ($tasa <= ComprobanteProveedorMonedaMotor::COTIZACION_MINIMA) {
                continue;
            }
            $dueno = (int) ($linea['comprobante_proveedor_id'] ?? 0);
            $esPropia = $comprobanteId > 0 && $dueno === $comprobanteId;

            if ($cabeceraMe) {
                if ($lineaMoneda !== $monedaId) {
                    continue;
                }
                if ($esPropia) {
                    $propia = $tasa;
                } elseif ($dueno <= 0) {
                    $comun = $tasa;
                }
                continue;
            }

            // Cabecera MN + DEBE propio en ME: el total de la factura está en esa ME.
            if ($esPropia) {
                $propiaMeCualquiera = $tasa;
            }
        }

        if ($cabeceraMe) {
            return $propia ?? $comun;
        }

        return $propiaMeCualquiera;
    }

    /**
     * @param  array{monto?: float, moneda_id?: int, cotizacion?: mixed, fecha?: string|null}  $linea
     */
    private static function lineaIngresoEgresoEnPesos(array $linea): float
    {
        return self::aPesosTolerante(
            (float) ($linea['monto'] ?? 0),
            (int) ($linea['moneda_id'] ?? 1),
            $linea['cotizacion'] ?? 1,
            $linea['fecha'] ?? null,
            'asiento ingreso/egreso',
        );
    }

    /**
     * @return array{
     *     ok: bool,
     *     alertas: list<string>,
     *     diff_cc_asiento: float,
     *     diff_asiento_ctamov: float,
     *     diff_cc_ctamov: float,
     *     diff_cc_factura: float|null
     * }
     */
    public static function evaluarIngresoEgreso(
        float $facturaArs,
        float $asientoArs,
        bool $tieneAsiento,
        float $tolerancia = self::TOLERANCIA,
    ): array {
        $alertas = [];
        if (! $tieneAsiento) {
            $alertas[] = 'Sin asiento del I/E';
        } elseif (self::desvia($asientoArs, $facturaArs, $tolerancia)) {
            $alertas[] = 'Factura ≠ asiento I/E';
        }

        return [
            'ok' => $alertas === [],
            'alertas' => $alertas,
            'diff_cc_asiento' => round($asientoArs - $facturaArs, 2),
            'diff_asiento_ctamov' => 0.0,
            'diff_cc_ctamov' => 0.0,
            'diff_cc_factura' => null,
        ];
    }

    public static function esBorrador(?string $estado): bool
    {
        return strtoupper(trim((string) $estado)) === ComprobanteProveedorEstados::BORRADOR;
    }

    public static function esPendienteSyncAnita(?string $anitaSyncEstado): bool
    {
        return strtoupper(trim((string) $anitaSyncEstado)) === ComprobanteProveedorAnitaSyncEstado::PENDIENTE;
    }

    /**
     * Alertas que solo reflejan ctamov todavía no grabado (barrido bridge pendiente).
     *
     * @param  list<string>  $alertas
     */
    public static function alertasSoloPorCtamovPendiente(array $alertas): bool
    {
        if ($alertas === []) {
            return false;
        }

        $permitidas = [
            'Sin ctamov Anita' => true,
            'Asiento ≠ ctamov' => true,
            'CC ≠ ctamov' => true,
            'Anticipo asiento ≠ ctamov' => true,
        ];

        foreach ($alertas as $alerta) {
            if (! isset($permitidas[(string) $alerta])) {
                return false;
            }
        }

        return in_array('Sin ctamov Anita', $alertas, true);
    }

    /**
     * Contabilizada en ERP, esperando el barrido al bridge: no es desvío de cuadre.
     *
     * @param  array<string, mixed>  $fila
     */
    public static function esPendienteSyncSinCtamov(array $fila): bool
    {
        if (self::esBorrador((string) ($fila['estado'] ?? ''))) {
            return false;
        }
        if (! empty($fila['ok'])) {
            return false;
        }
        if (! self::esPendienteSyncAnita((string) ($fila['anita_sync_estado'] ?? ''))) {
            return false;
        }

        return self::alertasSoloPorCtamovPendiente(array_values(array_map(
            'strval',
            (array) ($fila['alertas'] ?? [])
        )));
    }

    /**
     * El control diario no trata un BORRADOR ni un sync PENDIENTE (solo sin ctamov) como desvío.
     *
     * @param  list<array<string, mixed>>  $filas
     * @return array{
     *     ok: list<array<string, mixed>>,
     *     desvios: list<array<string, mixed>>,
     *     borradores: list<array<string, mixed>>,
     *     pendientes_sync: list<array<string, mixed>>
     * }
     */
    public static function particionarControlDiario(array $filas): array
    {
        $ok = [];
        $desvios = [];
        $borradores = [];
        $pendientesSync = [];

        foreach ($filas as $fila) {
            if (self::esBorrador((string) ($fila['estado'] ?? ''))) {
                $borradores[] = $fila;
                continue;
            }
            if (self::esPendienteSyncSinCtamov($fila)) {
                $pendientesSync[] = $fila;
                continue;
            }
            if (! empty($fila['ok'])) {
                $ok[] = $fila;
                continue;
            }
            $desvios[] = $fila;
        }

        return [
            'ok' => $ok,
            'desvios' => $desvios,
            'borradores' => $borradores,
            'pendientes_sync' => $pendientesSync,
        ];
    }

    /**
     * Factura anticipada: haber AP + debe anticipo (cubeta mixta) y el AP cuadra con el total.
     */
    public static function esFacturaAnticipadaMixta(
        string $cubetaImputada,
        float $haberAp,
        float $esperado,
        float $tolerancia = self::TOLERANCIA,
    ): bool {
        return $cubetaImputada === self::CUBETA_MIXTA
            && ! self::desvia($haberAp, $esperado, $tolerancia);
    }

    public static function etiquetaTipo(string $tipo): string
    {
        return match ($tipo) {
            self::TIPO_OPA => 'OPA',
            self::TIPO_APLICACION => 'Aplicación',
            default => 'Comprobante',
        };
    }

    public static function etiquetaCubeta(?string $cubeta): string
    {
        return match ($cubeta) {
            self::CUBETA_MN => 'AP MN',
            self::CUBETA_ME => 'AP ME',
            self::CUBETA_ANTICIPO => 'Anticipo',
            self::CUBETA_MIXTA => 'Mixta',
            default => '—',
        };
    }
}
