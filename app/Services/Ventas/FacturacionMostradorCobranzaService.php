<?php

namespace App\Services\Ventas;

use App\ApiAnita;
use App\Models\Caja\Cobranza;
use App\Models\Caja\Cobranza_Comprobante;
use App\Models\Caja\Cuentacaja;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Venta;
use App\Repositories\Ventas\Cliente_CuentacorrienteRepositoryInterface;
use App\Services\Caja\CobranzaService;
use App\Support\Caja\CobranzaMontosAjusteSupport;
use App\Support\Caja\CotizacionTesoreriaConsultaSupport;
use App\Support\Ventas\FacturacionMostradorCobranzaConfigSupport;
use App\Support\Ventas\ReceptorEventualContactoSupport;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Orquesta factura mostrador + cobranza al contado (modal de medios).
 */
final class FacturacionMostradorCobranzaService
{
    private const MONEDA_PESOS_ID = 1;

    private const TOLERANCIA_ARS = 0.02;

    public function __construct(
        private readonly FacturacionService $facturacionService,
        private readonly CobranzaService $cobranzaService,
        private readonly Cliente_CuentacorrienteRepositoryInterface $clienteCuentacorrienteRepository,
    ) {
    }

    /**
     * @param  array<string, mixed>  $payloadBase  request mostrador (sircip_circuito, etc.)
     * @return array<string, mixed>
     */
    public function emitirConCobranzaSiCorresponde(array $payloadBase): array
    {
        $empresaId = $this->resolverEmpresaId($payloadBase);
        $condicionventaId = (int) ($payloadBase['condicionventa_id'] ?? 0);
        $mediosRaw = $payloadBase['medios_pago'] ?? null;

        $abreModal = FacturacionMostradorCobranzaConfigSupport::debeAbrirModalCobranza($empresaId, $condicionventaId);
        if (! $abreModal) {
            return $this->facturacionService->generaComprobanteGeneral($payloadBase);
        }

        // El mostrador manda medios_pago como JSON en un hidden. normalizarMedios lo decodifica.
        $medios = $this->normalizarMedios($mediosRaw);
        $cheques = $this->extraerCheques($payloadBase);

        if ($medios === [] && ! $this->chequesTienenMonto($cheques)) {
            throw new InvalidArgumentException(
                'Esta condición de venta requiere cargar la cobranza antes de generar la factura.'
            );
        }
        $clienteEventual = $this->esClienteEventual($payloadBase);
        $generaCc = FacturacionMostradorCobranzaConfigSupport::contadoGeneraCcClimov($empresaId)
            && ! $clienteEventual;

        if ($generaCc) {
            $payloadBase['opciones_emision'] = array_merge(
                is_array($payloadBase['opciones_emision'] ?? null) ? $payloadBase['opciones_emision'] : [],
                [
                    'omitir_cuenta_corriente' => false,
                ]
            );
            unset($payloadBase['opciones_emision']['asiento_medios_pago']);
        } else {
            $payloadBase['opciones_emision'] = array_merge(
                is_array($payloadBase['opciones_emision'] ?? null) ? $payloadBase['opciones_emision'] : [],
                [
                    'omitir_cuenta_corriente' => true,
                    'asiento_medios_pago' => $medios,
                ]
            );
        }

        // No reenviar payload de cobranza al motor de factura.
        unset($payloadBase['medios_pago'], $payloadBase['datoscheques']);
        foreach ([
            'cheque_ids', 'fechapagos', 'banco_ids', 'numerocheques', 'negociables',
            'cotizacioncheques', 'sucursalpagos', 'cuentalibradoras', 'monedacheque_ids', 'montocheques',
        ] as $k) {
            unset($payloadBase[$k]);
        }

        $resultado = $this->facturacionService->generaComprobanteGeneral($payloadBase);
        if (is_array($resultado) && ! empty($resultado['error'])) {
            return $resultado;
        }
        if (! is_array($resultado) || empty($resultado['venta_id'])) {
            return is_array($resultado) ? $resultado : ['error' => 'No se pudo generar el comprobante'];
        }

        $venta = Venta::query()->with(['clientes', 'puntoventas'])->find((int) $resultado['venta_id']);
        if (! $venta) {
            return array_merge($resultado, [
                'error' => 'Factura generada pero no se encontró la venta para registrar la cobranza.',
            ]);
        }

        try {
            $this->registrarCobranza($venta, $empresaId, $medios, $cheques, $generaCc);
        } catch (\Throwable $e) {
            Log::warning('facturacion.mostrador.cobranza_fallo', [
                'venta_id' => (int) $venta->id,
                'factura' => $resultado['factura'] ?? null,
                'mensaje' => $e->getMessage(),
                // Permite reponer la cobranza con los medios que cargó el operador.
                'medios_pago' => $medios,
                'cheques' => array_filter($cheques),
                'exception' => $e,
            ]);
            $resultado['aviso_cobranza'] = 'Factura '.$resultado['factura'].' generada, pero falló la cobranza: '.$e->getMessage();
            $resultado['error_cobranza'] = $e->getMessage();
        }

        return $resultado;
    }

    /**
     * Valida que a una factura de mostrador ya emitida le falte la cobranza.
     *
     * @return array{venta: Venta, empresa_id: int, cuentacaja: Cuentacaja, total: float, tipo_caja_id: int}
     */
    public function analizarCobranzaFaltante(int $ventaId, int $cuentacajaId): array
    {
        $venta = Venta::query()->with(['clientes', 'puntoventas'])->find($ventaId);
        if (! $venta) {
            throw new InvalidArgumentException("No existe la venta {$ventaId}.");
        }
        $fallar = static fn (string $motivo) => throw new InvalidArgumentException("{$venta->codigo}: {$motivo}");

        $empresaId = (int) ($venta->puntoventas->empresa_id ?? 0);
        $total = round((float) $venta->total, 2);

        if ($total <= 0 || (int) $venta->moneda_id !== self::MONEDA_PESOS_ID) {
            $fallar('solo se reponen facturas en pesos con total positivo.');
        }
        if (! empty($venta->pedido_id)) {
            $fallar('no es una factura de mostrador.');
        }
        if (! FacturacionMostradorCobranzaConfigSupport::debeAbrirModalCobranza($empresaId, (int) $venta->condicionventa_id)
            || ! FacturacionMostradorCobranzaConfigSupport::contadoGeneraCcClimov($empresaId)) {
            $fallar('la condición de venta o la empresa no usan cobranza de mostrador con cuenta corriente.');
        }
        if (Cobranza::query()->where('venta_id', $ventaId)->exists()) {
            $fallar('ya tiene cobranza.');
        }
        if (Venta::query()->where('venta_origen_id', $ventaId)->exists()) {
            $fallar('tiene un comprobante asociado (nota de crédito o débito).');
        }

        $cc = $this->clienteCuentacorrienteRepository->findPorVenta($ventaId);
        if ($cc->count() !== 1 || ! empty($cc->first()->cobranza_id) || round((float) $cc->first()->total, 2) !== $total) {
            $fallar('la cuenta corriente no tiene una única deuda igual al total.');
        }
        if (Cobranza_Comprobante::query()->where('cliente_cuentacorriente_id', $cc->first()->id)->exists()) {
            $fallar('la deuda ya tiene una cobranza aplicada.');
        }

        $cuentacaja = FacturacionMostradorCobranzaConfigSupport::cuentasCajaDelUso($empresaId)->firstWhere('id', $cuentacajaId);
        if (! $cuentacaja || (int) ($cuentacaja->moneda_id ?? self::MONEDA_PESOS_ID) !== self::MONEDA_PESOS_ID) {
            $fallar("la cuenta de caja {$cuentacajaId} no es una cuenta en pesos habilitada para mostrador.");
        }

        $this->assertDeudaAnitaPendiente((string) $venta->codigo, $total, $fallar);

        return [
            'venta' => $venta,
            'empresa_id' => $empresaId,
            'cuentacaja' => $cuentacaja,
            'total' => $total,
            'tipo_caja_id' => (int) FacturacionMostradorCobranzaConfigSupport::paraEmpresa($empresaId)->tipotransaccion_caja_id,
        ];
    }

    /** Graba la cobranza que falló al emitir, por el mismo camino que el mostrador. */
    public function reponerCobranzaFaltante(int $ventaId, int $cuentacajaId): Cobranza
    {
        $plan = $this->analizarCobranzaFaltante($ventaId, $cuentacajaId);

        $this->registrarCobranza(
            $plan['venta'],
            $plan['empresa_id'],
            [[
                'cuentacaja_id' => $cuentacajaId,
                'moneda_id' => self::MONEDA_PESOS_ID,
                'monto' => $plan['total'],
                'cotizacion' => 1.,
                'observacion' => 'Mostrador',
            ]],
            $this->extraerCheques([]),
            true,
        );

        return Cobranza::query()->where('venta_id', $ventaId)->firstOrFail();
    }

    private function assertDeudaAnitaPendiente(string $codigo, float $total, callable $fallar): void
    {
        if (! preg_match('/^([A-Z0-9]{3}) ([A-Z])-(\d{5})-(\d{8})$/', $codigo, $m)) {
            $fallar('código de comprobante inesperado.');
        }

        $raw = (string) (new ApiAnita)->apiCall([
            'acc' => 'list',
            'sistema' => 'ventas',
            'tabla' => 'climov',
            'campos' => 'cliv_monto,cliv_t_cobrado,cliv_estado',
            'whereArmado' => " WHERE cliv_tipo = '{$m[1]}' AND cliv_letra = '{$m[2]}'"
                ." AND cliv_sucursal = '{$m[3]}' AND cliv_nro = '{$m[4]}' ",
        ]);
        $error = ApiAnita::extraerMensajeError($raw === '' ? null : $raw);
        if ($error !== null) {
            $fallar('no se pudo leer la deuda en Anita. '.$error);
        }

        $filas = ApiAnita::decodificarListaFilas($raw);
        if (count($filas) !== 1) {
            $fallar('se esperaba una deuda en Anita y hay '.count($filas).'.');
        }
        $fila = (array) $filas[0];
        if (abs((float) ($fila['cliv_t_cobrado'] ?? 0)) > 0.005 || trim((string) ($fila['cliv_estado'] ?? '')) === 'C') {
            $fallar('ya figura cobrada en Anita.');
        }
        if (CobranzaMontosAjusteSupport::superaTolerancia((float) ($fila['cliv_monto'] ?? 0), $total)) {
            $fallar('el importe de la deuda en Anita no coincide.');
        }
    }

    /**
     * @param  list<array{cuentacaja_id:int,moneda_id:int,monto:float,cotizacion?:float,observacion?:string}>  $medios
     * @param  array<string, list<mixed>>  $cheques
     */
    private function registrarCobranza(
        Venta $venta,
        int $empresaId,
        array $medios,
        array $cheques,
        bool $aplicarCc,
    ): void {
        $config = FacturacionMostradorCobranzaConfigSupport::paraEmpresa($empresaId);
        $tipoCajaId = (int) ($config->tipotransaccion_caja_id ?? 0);
        if ($tipoCajaId <= 0) {
            throw new InvalidArgumentException(
                'Configure el tipo de transacción de caja en Configuración → Ventas → Cobranza contado mostrador.'
            );
        }

        $lineas = [];
        $totalArs = 0.;
        foreach ($medios as $medio) {
            $cotizacion = isset($medio['cotizacion']) && (float) $medio['cotizacion'] > 0
                ? (float) $medio['cotizacion']
                : $this->cotizacionParaMoneda($venta->fecha, (int) $medio['moneda_id'], $empresaId);
            $lineas[] = [
                'cuentacaja_id' => (int) $medio['cuentacaja_id'],
                'moneda_id' => (int) $medio['moneda_id'],
                'monto' => (float) $medio['monto'],
                'cotizacion' => $cotizacion,
                'observacion' => trim((string) ($medio['observacion'] ?? '')) ?: 'Mostrador',
            ];
            $totalArs += $this->montoEnPesos((int) $medio['moneda_id'], (float) $medio['monto'], $cotizacion);
        }

        foreach ($cheques['montocheques'] ?? [] as $i => $montoCheque) {
            $monto = (float) $montoCheque;
            if ($monto <= 0) {
                continue;
            }
            $monedaId = (int) ($cheques['monedacheque_ids'][$i] ?? self::MONEDA_PESOS_ID);
            $cot = (float) ($cheques['cotizacioncheques'][$i] ?? 1.);
            if ($cot <= 0) {
                $cot = 1.;
            }
            $totalArs += $this->montoEnPesos($monedaId, $monto, $cot);
        }

        $totalFacturaArs = $this->montoEnPesos(
            (int) $venta->moneda_id,
            abs((float) $venta->total),
            (float) ($venta->cotizacion ?: 1.)
        );

        // El redondeo se absorbe en los medios de caja. Los cheques conservan su importe:
        // si se paga solo con cheques queda la tolerancia mínima de centavos.
        $tolerancia = FacturacionMostradorCobranzaConfigSupport::toleranciaRedondeo($empresaId);
        if ($lineas === []) {
            $tolerancia = min($tolerancia, self::TOLERANCIA_ARS);
        }
        $totalMediosEsperado = round($totalFacturaArs - $this->totalChequesEnPesos($cheques), 2);

        if (CobranzaMontosAjusteSupport::superaTolerancia($totalArs, $totalFacturaArs, $tolerancia)
            || ($lineas !== [] && $totalMediosEsperado <= 0)) {
            throw new InvalidArgumentException(
                'El total de cobranza ($ '.number_format($totalArs, 2, ',', '.')
                .') no coincide con el total de la factura ($ '.number_format($totalFacturaArs, 2, ',', '.')
                .'). Redondeo máximo: $ '.number_format($tolerancia, 2, ',', '.').'.'
            );
        }

        if ($lineas !== []) {
            $lineas = CobranzaMontosAjusteSupport::ajustarMediosPagoAlTotal(
                $lineas,
                $totalMediosEsperado,
                fn (int $monedaId, float $monto, float $cotizacion): float => $this->montoEnPesos($monedaId, $monto, $cotizacion),
                $tolerancia,
            );
        }

        if ($aplicarCc) {
            $ccFilas = $this->clienteCuentacorrienteRepository->findPorVenta((int) $venta->id);
            if ($ccFilas->isEmpty()) {
                throw new InvalidArgumentException('No hay cuenta corriente de la factura para aplicar la cobranza.');
            }
            $idCc = [];
            $montosCc = [];
            $ventasCc = [];
            $monedasCc = [];
            $cotCc = [];
            $codigosCc = [];
            $saldosCc = [];
            $restante = $totalFacturaArs;
            foreach ($ccFilas as $cc) {
                if ($restante <= self::TOLERANCIA_ARS) {
                    break;
                }
                $saldo = abs((float) ($cc->total ?? $venta->total));
                $aplica = min($saldo, $restante);
                if ($aplica <= self::TOLERANCIA_ARS) {
                    continue;
                }
                $idCc[] = (int) $cc->id;
                $montosCc[] = round($aplica, 2);
                $ventasCc[] = (int) ($cc->venta_id ?? $venta->id);
                $monedasCc[] = (int) ($cc->moneda_id ?? $venta->moneda_id ?? self::MONEDA_PESOS_ID);
                $cotCc[] = (float) ($cc->cotizacion ?? $venta->cotizacion ?: 1.);
                $codigosCc[] = (string) ($venta->codigo ?? '');
                // Saldo residual de la cuota tras aplicar (grabaAnita → climov estado I/C).
                $saldosCc[] = round(max(0, $saldo - $aplica), 2);
                $restante -= $aplica;
            }
            if ($idCc === []) {
                throw new InvalidArgumentException('No se pudo determinar la cuota de cuenta corriente a aplicar.');
            }

            $payload = array_merge([
                'venta' => $venta,
                'empresa_id' => $empresaId,
                'tipotransaccion_caja_id' => $tipoCajaId,
                'transporte_id' => (int) ($venta->transporte_id ?? 0),
                'lineas' => $lineas,
                'totalfinalcobranza' => round($totalFacturaArs, 2),
                'monedafinalcobranza_id' => self::MONEDA_PESOS_ID,
                'cotizacion_cobranza' => 1.,
                'idcuentacorrientes' => $idCc,
                'montoaplicadocomprobantes' => $montosCc,
                'idventas' => $ventasCc,
                'monedacomprobante_ids' => $monedasCc,
                'cotizacioncomprobantes' => $cotCc,
                'codigocomprobantes' => $codigosCc,
                'saldocomprobantes' => $saldosCc,
                'genera_contabilidad' => true,
                'detalle' => 'Cobranza mostrador — '.$venta->codigo,
            ], $cheques);

            $this->cobranzaService->guardaCobranzaMostradorConAplicacion($payload);

            return;
        }

        // Camino directo (sin CC): cobranza gastronomía + cheques.
        if ($lineas === []) {
            throw new InvalidArgumentException(
                'Indique al menos una cuenta de caja (efectivo u otro medio). Los cheques se suman aparte.'
            );
        }

        $payloadGastro = [
            'venta' => $venta,
            'empresa_id' => $empresaId,
            'tipotransaccion_caja_id' => $tipoCajaId,
            'lineas' => $lineas,
            'totalfinalcobranza' => round($totalFacturaArs, 2),
            'monedafinalcobranza_id' => self::MONEDA_PESOS_ID,
            'cotizacion_cobranza' => 1.,
            'genera_contabilidad' => false,
            'detalle' => 'Cobranza mostrador — '.$venta->codigo,
        ];

        $res = $this->cobranzaService->guardaCobranzaGastronomia($payloadGastro);
        if (! empty($cheques['montocheques']) && ! empty($res['cobranza_id'])) {
            $this->persistirChequesSobreCobranza((int) $res['cobranza_id'], $venta, $empresaId, $cheques);
        }
    }

    /**
     * @param  array<string, list<mixed>>  $cheques
     */
    private function persistirChequesSobreCobranza(int $cobranzaId, Venta $venta, int $empresaId, array $cheques): void
    {
        if (($cheques['cheque_ids'] ?? []) === []) {
            return;
        }
        $data = array_merge($cheques, [
            'fecha' => $venta->fecha ?? now()->format('Y-m-d'),
            'empresa_id' => $empresaId,
            'caja_id' => null,
            'cliente_id' => (int) $venta->cliente_id,
        ]);
        app(\App\Repositories\Caja\ChequeRepositoryInterface::class)
            ->guardarChequeCobranza($data, 'create', $cobranzaId);
    }

    /**
     * @param  array<string, list<mixed>>  $cheques
     */
    private function chequesTienenMonto(array $cheques): bool
    {
        foreach ($cheques['montocheques'] ?? [] as $monto) {
            if ((float) $monto > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  mixed  $mediosRaw
     * @return list<array{cuentacaja_id:int,moneda_id:int,monto:float,cotizacion?:float,observacion?:string}>
     */
    private function normalizarMedios($mediosRaw): array
    {
        if (is_string($mediosRaw)) {
            $decoded = json_decode($mediosRaw, true);
            $mediosRaw = is_array($decoded) ? $decoded : [];
        }
        if (! is_array($mediosRaw)) {
            return [];
        }

        $out = [];
        foreach ($mediosRaw as $medio) {
            if (! is_array($medio)) {
                continue;
            }
            $cuentacajaId = (int) ($medio['cuentacaja_id'] ?? 0);
            $monedaId = (int) ($medio['moneda_id'] ?? 0);
            $monto = (float) ($medio['monto'] ?? 0);
            if ($cuentacajaId <= 0 || $monedaId <= 0 || $monto <= 0) {
                continue;
            }
            $out[] = [
                'cuentacaja_id' => $cuentacajaId,
                'moneda_id' => $monedaId,
                'monto' => $monto,
                'cotizacion' => isset($medio['cotizacion']) ? (float) $medio['cotizacion'] : null,
                'observacion' => (string) ($medio['observacion'] ?? 'Mostrador'),
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, list<mixed>>
     */
    private function extraerCheques(array $payload): array
    {
        $datos = $payload['datoscheques'] ?? null;
        if (is_string($datos)) {
            $decoded = json_decode($datos, true);
            $datos = is_array($decoded) ? $decoded : null;
        }

        $keys = [
            'cheque_ids', 'fechapagos', 'banco_ids', 'numerocheques', 'negociables',
            'cotizacioncheques', 'sucursalpagos', 'cuentalibradoras', 'monedacheque_ids', 'montocheques',
        ];
        $out = [];
        foreach ($keys as $k) {
            $out[$k] = [];
        }

        if (is_array($datos) && $datos !== []) {
            // Puede venir como lista de objetos o arrays planos.
            if (isset($datos[0]) && is_array($datos[0])) {
                foreach ($datos as $i => $fila) {
                    $out['cheque_ids'][] = $fila['cheque_id'] ?? $fila['cheque_ids'] ?? '';
                    $out['fechapagos'][] = $fila['fechapago'] ?? $fila['fechapagos'] ?? ($payload['fecha'] ?? date('Y-m-d'));
                    $out['banco_ids'][] = $fila['banco_id'] ?? $fila['banco_ids'] ?? '';
                    $out['numerocheques'][] = $fila['numerocheque'] ?? $fila['numerocheques'] ?? '';
                    $out['negociables'][] = $fila['negociable'] ?? $fila['negociables'] ?? 'N';
                    $out['cotizacioncheques'][] = $fila['cotizacion'] ?? $fila['cotizacioncheques'] ?? 1;
                    $out['sucursalpagos'][] = $fila['sucursalpago'] ?? $fila['sucursalpagos'] ?? '';
                    $out['cuentalibradoras'][] = $fila['cuentalibradora'] ?? $fila['cuentalibradoras'] ?? '';
                    $out['monedacheque_ids'][] = $fila['moneda_id'] ?? $fila['monedacheque_ids'] ?? self::MONEDA_PESOS_ID;
                    $out['montocheques'][] = $fila['monto'] ?? $fila['montocheques'] ?? 0;
                }
            }
        }

        foreach ($keys as $k) {
            if (isset($payload[$k]) && is_array($payload[$k]) && $payload[$k] !== []) {
                $out[$k] = $payload[$k];
            }
        }

        // Filtrar filas sin monto.
        $filtrado = [];
        foreach ($keys as $k) {
            $filtrado[$k] = [];
        }
        $n = count($out['montocheques']);
        for ($i = 0; $i < $n; $i++) {
            if ((float) ($out['montocheques'][$i] ?? 0) <= 0) {
                continue;
            }
            foreach ($keys as $k) {
                $filtrado[$k][] = $out[$k][$i] ?? '';
            }
            if ($filtrado['cheque_ids'][count($filtrado['cheque_ids']) - 1] === '') {
                $filtrado['cheque_ids'][count($filtrado['cheque_ids']) - 1] = '';
            }
        }

        return $filtrado;
    }

    /**
     * @param  array<string, list<mixed>>  $cheques
     */
    private function totalChequesEnPesos(array $cheques): float
    {
        $total = 0.;
        foreach ($cheques['montocheques'] ?? [] as $i => $monto) {
            $m = (float) $monto;
            if ($m <= 0) {
                continue;
            }
            $monedaId = (int) ($cheques['monedacheque_ids'][$i] ?? self::MONEDA_PESOS_ID);
            $cot = (float) ($cheques['cotizacioncheques'][$i] ?? 1.);
            $total += $this->montoEnPesos($monedaId, $m, $cot > 0 ? $cot : 1.);
        }

        return $total;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function esClienteEventual(array $payload): bool
    {
        $clienteId = (int) ($payload['cliente_id'] ?? 0);
        if ($clienteId <= 0) {
            return true;
        }
        $cliente = Cliente::query()->find($clienteId);
        if (! $cliente) {
            return true;
        }

        $nombreVenta = trim((string) ($payload['nombre'] ?? $payload['razonsocial'] ?? $payload['nombrecliente'] ?? ''));
        $docVenta = trim((string) ($payload['numerodocumento'] ?? $payload['nrodocumento'] ?? $payload['cuit'] ?? $payload['documento'] ?? ''));
        if ($nombreVenta === '' && $docVenta === '') {
            return false;
        }

        return ReceptorEventualContactoSupport::identidadDistintaDelMaestro(
            $nombreVenta !== '' ? $nombreVenta : (string) ($cliente->nombre ?? ''),
            $docVenta !== '' ? $docVenta : (string) ($cliente->numerodocumento ?? ''),
            (string) ($cliente->nombre ?? ''),
            (string) ($cliente->numerodocumento ?? ''),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolverEmpresaId(array $payload): int
    {
        $empresaId = (int) ($payload['empresa_id'] ?? 0);
        if ($empresaId > 0) {
            return $empresaId;
        }
        $pvId = (int) ($payload['puntoventa_id'] ?? 0);
        if ($pvId > 0) {
            return (int) (\App\Models\Ventas\Puntoventa::query()->whereKey($pvId)->value('empresa_id') ?? 0);
        }

        return 0;
    }

    private function cotizacionParaMoneda($fecha, int $monedaId, int $empresaId): float
    {
        if ($monedaId <= 1) {
            return 1.;
        }
        $fechaYmd = is_string($fecha) ? substr($fecha, 0, 10) : date('Y-m-d');
        $tasa = (float) (CotizacionTesoreriaConsultaSupport::ventaPorMonedaId($fechaYmd, $monedaId, $empresaId) ?? 0);

        return $tasa > 0 ? $tasa : 1.;
    }

    private function montoEnPesos(int $monedaId, float $monto, float $cotizacion): float
    {
        if ($monedaId <= 1) {
            return round($monto, 2);
        }

        return round($monto * ($cotizacion > 0 ? $cotizacion : 1.), 2);
    }
}
