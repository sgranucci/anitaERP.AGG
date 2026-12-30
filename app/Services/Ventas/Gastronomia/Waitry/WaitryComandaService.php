<?php

namespace App\Services\Ventas\Gastronomia\Waitry;

use App\Models\Stock\Articulo;
use App\Models\Ventas\CuentaGastronomia;
use App\Models\Ventas\Venta;
use App\Models\Ventas\WaitryComandaEnvio;
use App\Services\Stock\ArticuloWaitrySyncService;
use App\Support\Ventas\Waitry\WaitryComandaOrderItemsSupport;
use App\Support\Ventas\Waitry\WaitryDisplayIdSupport;
use App\Support\Ventas\Waitry\WaitryExternalClientIdSupport;
use App\Support\Ventas\Waitry\WaitryMediosPagoFromVentaSupport;
use App\Support\Ventas\Waitry\WaitryMesaAsignadaSupport;
use App\Support\Ventas\Waitry\WaitryPaymentPayloadSupport;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Envía comandas a cocina Waitry (Push Orders / pushExternalOrder) tras facturar en gastronomía.
 *
 * external_id = venta.id. La respuesta debe devolver el mismo externalId y orderId para cuenta_gastronomia.
 *
 * @see docs/waitry/README.md
 */
final class WaitryComandaService
{
    public function __construct(
        private readonly WaitryHttpClient $httpClient,
        private readonly WaitryAuthService $authService,
        private readonly WaitryComandaEnvioService $envioService,
        private readonly WaitryPaymentPayloadSupport $paymentPayloadSupport,
        private readonly WaitryMediosPagoFromVentaSupport $mediosPagoFromVentaSupport,
        private readonly ArticuloWaitrySyncService $articuloWaitrySyncService,
    ) {
    }

    /**
     * @param  list<array{cuentacaja_id:int,moneda_id:int,monto:float,cotizacion?:float|null,observacion?:string|null}>  $mediosPago
     * @return array{ok:bool,omitida?:bool,mensaje?:string,waitry_order_id?:int|string|null}
     */
    public function enviarComandaTrasFactura(
        int $ventaId,
        CuentaGastronomia $cuenta,
        string $facturaTxt,
        bool $pagada,
        array $mediosPago = [],
    ): array {
        if (! config('waitry.habilitado', false)) {
            return ['ok' => true, 'omitida' => true, 'mensaje' => 'Integración Waitry deshabilitada.'];
        }

        if (! $this->authService->credencialesCompletas()) {
            Log::warning('waitry.comanda.credenciales_incompletas', ['venta_id' => $ventaId]);

            return [
                'ok' => false,
                'mensaje' => 'Waitry: faltan credenciales de API en configuración.',
            ];
        }

        $empresaId = (int) $cuenta->empresa_id;
        $table = $this->resolverTable($empresaId, $cuenta);
        if ($table === null) {
            Log::warning('waitry.comanda.table_vacio', ['venta_id' => $ventaId, 'empresa_id' => $empresaId]);

            return [
                'ok' => false,
                'mensaje' => 'Waitry: configure WAITRY_TABLE_POR_EMPRESA para la empresa '.$empresaId.'.',
            ];
        }

        $placeId = $this->resolverPlaceId($empresaId);
        if ($placeId === null) {
            return [
                'ok' => false,
                'mensaje' => 'Waitry: no hay placeId configurado para la empresa '.$empresaId.'.',
            ];
        }

        $envioExistente = $this->envioService->buscarPorVenta($ventaId);
        if ($envioExistente !== null && $envioExistente->estado === WaitryComandaEnvio::ESTADO_ENVIADO) {
            return [
                'ok' => true,
                'waitry_order_id' => $envioExistente->waitry_order_id,
            ];
        }

        $cuenta->refresh();
        if ($cuenta->waitry_order_id !== null && (int) $cuenta->waitry_order_id > 0) {
            return [
                'ok' => true,
                'waitry_order_id' => $cuenta->waitry_order_id,
            ];
        }

        $externalId = $this->externalIdDesdeVenta($ventaId);
        $envio = $envioExistente ?? $this->envioService->crearRegistro(
            $ventaId,
            $cuenta->id,
            $empresaId,
            $placeId,
            $externalId,
            $pagada,
        );

        return $this->ejecutarEnvio($envio, $cuenta, $facturaTxt, $pagada, $table, $placeId, $mediosPago);
    }

    public function procesarEnvioRegistro(WaitryComandaEnvio $envio): void
    {
        if (! config('waitry.habilitado', false)) {
            return;
        }

        if ($envio->estado === WaitryComandaEnvio::ESTADO_ENVIADO) {
            return;
        }

        $cuenta = $envio->cuentaGastronomia;
        if ($cuenta === null) {
            $this->envioService->marcarOmitido($envio, 'Sin cuenta_gastronomia asociada');

            return;
        }

        $empresaId = (int) $envio->empresa_id;
        $table = $this->resolverTable($empresaId, $cuenta);
        $placeId = (int) $envio->place_id;
        if ($table === null || $placeId <= 0) {
            $this->envioService->registrarFallo($envio, 'Configuración table/placeId inválida');

            return;
        }

        $ventaId = (int) $envio->venta_id;
        $mediosPago = (bool) $envio->pagada
            ? $this->mediosPagoFromVentaSupport->desdeVentaId($ventaId)
            : [];

        $this->ejecutarEnvio(
            $envio,
            $cuenta,
            '',
            (bool) $envio->pagada,
            $table,
            $placeId,
            $mediosPago,
        );
    }

    /**
     * @param  list<array{cuentacaja_id:int,moneda_id:int,monto:float,cotizacion?:float|null,observacion?:string|null}>  $mediosPago
     * @return array{ok:bool,omitida?:bool,mensaje?:string,waitry_order_id?:int|string|null}
     */
    private function ejecutarEnvio(
        WaitryComandaEnvio $envio,
        CuentaGastronomia $cuenta,
        string $facturaTxt,
        bool $pagada,
        array $table,
        int $placeId,
        array $mediosPago = [],
    ): array {
        $ventaId = (int) $envio->venta_id;
        $externalId = $this->externalIdDesdeVenta($ventaId);

        $venta = Venta::query()
            ->with(['venta_emisiones.articulos'])
            ->find($ventaId);

        if (! $venta) {
            $this->envioService->registrarFallo($envio, 'Venta '.$ventaId.' no encontrada');

            return ['ok' => false, 'mensaje' => 'Waitry: venta '.$ventaId.' no encontrada.'];
        }

        try {
            $payload = $this->armarPayloadOrden(
                $venta,
                $cuenta,
                $placeId,
                $table,
                $externalId,
                $pagada,
                $facturaTxt,
                $mediosPago,
            );
        } catch (InvalidArgumentException $e) {
            $this->envioService->registrarFallo($envio, $e->getMessage());
            Log::warning('waitry.comanda.payload_invalido', [
                'venta_id' => $ventaId,
                'msg' => $e->getMessage(),
            ]);

            return ['ok' => false, 'mensaje' => $e->getMessage()];
        }

        if (($payload['orderItems'] ?? []) === []) {
            $this->envioService->marcarOmitido($envio, 'Sin ítems de cocina (artículos no preparar).');
            Log::info('waitry.comanda.omitida_sin_preparar', ['venta_id' => $ventaId]);

            return ['ok' => true, 'omitida' => true, 'mensaje' => 'Waitry: la venta no tiene ítems de cocina.'];
        }

        $this->asegurarCatalogoWaitry($payload['orderItems'], $placeId);

        $this->envioService->marcarEnviando($envio);

        $url = (string) config('waitry.push_order_url');
        $resultado = $this->httpClient->postJson($url, $payload, 'push_external_order');

        if (! $resultado['ok']) {
            $error = 'Waitry: '.($resultado['error'] ?? 'error al enviar comanda.');
            $this->envioService->registrarFallo(
                $envio,
                $error,
                isset($resultado['http_code']) ? (int) $resultado['http_code'] : null,
                is_array($resultado['data'] ?? null) ? $resultado['data'] : null,
                $payload,
            );
            $this->envioService->encolarReintento($envio->fresh());

            Log::error('waitry.comanda.fallo', [
                'venta_id' => $ventaId,
                'external_id' => $externalId,
                'place_id' => $placeId,
                'http' => $resultado['http_code'] ?? null,
                'error' => $resultado['error'] ?? null,
            ]);

            return ['ok' => false, 'mensaje' => $error];
        }

        $data = is_array($resultado['data'] ?? null) ? $resultado['data'] : [];
        $interpretacion = $this->interpretarRespuestaPush($data, $ventaId);

        if (! $interpretacion['ok']) {
            $mensaje = 'Waitry: '.$interpretacion['mensaje'];
            $this->envioService->registrarFallo(
                $envio,
                $mensaje,
                isset($resultado['http_code']) ? (int) $resultado['http_code'] : null,
                $data,
                $payload,
            );
            $this->envioService->encolarReintento($envio->fresh());

            Log::error('waitry.comanda.rechazada', [
                'venta_id' => $ventaId,
                'external_id' => $externalId,
                'respuesta' => $data,
                'detalle' => $interpretacion['mensaje'],
            ]);

            return ['ok' => false, 'mensaje' => $mensaje];
        }

        $orderId = $interpretacion['order_id'] ?? null;
        $displayId = WaitryDisplayIdSupport::extraerDesdeRespuestaPush($data);
        $this->envioService->marcarExito($envio, $orderId, $data, $displayId !== '' ? $displayId : null);

        $warningWaitry = $this->extraerWarningRespuestaPush($data);
        if ($warningWaitry !== '') {
            // Waitry: artículo no en catálogo / cocina → warning (no error). No reintentar.
            $reenvio = $this->reenviarCatalogoTrasItemsNoAgregados($warningWaitry, $placeId);
            Log::warning('waitry.comanda.warning', [
                'venta_id' => $ventaId,
                'external_id' => $externalId,
                'waitry_order_id' => $orderId,
                'place_id' => $placeId,
                'warning' => $warningWaitry,
                'skus_sin_alta_catalogo' => $this->skusSinAltaCatalogoWaitry($warningWaitry, $placeId),
                'reenvio_catalogo' => $reenvio,
            ]);
        }

        Log::info('waitry.comanda.ok', [
            'venta_id' => $ventaId,
            'external_id' => $externalId,
            'waitry_order_id' => $orderId,
            'waitry_display_id' => $displayId !== '' ? $displayId : null,
            'place_id' => $placeId,
            'payment_type' => $payload['payment']['type'] ?? null,
            'warning' => $warningWaitry !== '' ? $warningWaitry : null,
        ]);

        return [
            'ok' => true,
            'waitry_order_id' => $orderId,
            'waitry_display_id' => $displayId !== '' ? $displayId : null,
        ];
    }

    /**
     * Aviso no bloqueante de Waitry (ej. ítems no agregados al catálogo del place).
     *
     * @param  array<string, mixed>  $data
     */
    private function extraerWarningRespuestaPush(array $data): string
    {
        $response = $data['response'] ?? null;
        if (! is_array($response)) {
            return '';
        }

        return trim((string) ($response['warning'] ?? ''));
    }

    private function externalIdDesdeVenta(int $ventaId): string
    {
        return (string) $ventaId;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolverTable(int $empresaId, ?CuentaGastronomia $cuenta = null): ?array
    {
        $tableId = null;
        if ($cuenta !== null) {
            $cuenta->loadMissing('configuracionPuntoventa.waitryMesa');
            $mesa = $cuenta->configuracionPuntoventa?->waitryMesa;
            if ($mesa !== null && $mesa->activo && (int) $mesa->table_id > 0) {
                $tableId = (int) $mesa->table_id;
            }
        }

        return WaitryMesaAsignadaSupport::payload($tableId, $empresaId);
    }

    /**
     * @param  array<string, mixed>  $table
     * @param  list<array{cuentacaja_id:int,moneda_id:int,monto:float,cotizacion?:float|null,observacion?:string|null}>  $mediosPago
     * @return array<string, mixed>
     */
    private function armarPayloadOrden(
        Venta $venta,
        CuentaGastronomia $cuenta,
        int $placeId,
        array $table,
        string $externalId,
        bool $pagada,
        string $facturaTxt,
        array $mediosPago = [],
    ): array {
        $cortesia = WaitryComandaOrderItemsSupport::esFacturaCortesiaWaitry($venta);
        $sinCobranza = $cortesia;

        if ($cortesia) {
            $pagada = false;
        }

        $cuenta->loadMissing('lineas');
        $orderItems = WaitryComandaOrderItemsSupport::construirDesdeVenta($venta, $sinCobranza, $cuenta);

        $totalAmount = round((float) ($venta->total ?? 0), 2);
        if ($totalAmount <= 0.) {
            $totalAmount = round(array_sum(array_map(
                static fn (array $item): float => (float) $item['price'] * (int) $item['count'],
                $orderItems
            )), 2);
        }

        $payload = [
            'timestamp' => [
                'date' => Carbon::now('UTC')->format('Y-m-d H:i:s.u'),
                'timezone_type' => null,
                'timezone' => null,
            ],
            'placeId' => $placeId,
            'table' => $table,
            'paid' => $pagada,
            'external_id' => $externalId,
            'totalAmount' => $totalAmount,
            'orderItems' => $orderItems,
        ];

        if ($pagada && $mediosPago !== []) {
            try {
                $empresaId = (int) $cuenta->empresa_id;
                $payload['payment'] = $this->paymentPayloadSupport->armarBloquePayment(
                    $mediosPago,
                    $empresaId,
                    pagoOrdenExternaPush: true,
                );
                $payload['totalPaid'] = $this->paymentPayloadSupport->montoTotalPagado($mediosPago);
            } catch (InvalidArgumentException $e) {
                Log::warning('waitry.comanda.payment_omitido', [
                    'venta_id' => (int) $venta->id,
                    'cuenta_id' => $cuenta->id,
                    'msg' => $e->getMessage(),
                ]);
            }
        }

        $notas = trim($facturaTxt);
        if ($notas !== '') {
            $payload['notes'] = mb_substr($notas, 0, 255);
        }

        $refFactura = WaitryExternalClientIdSupport::desdeFactura($facturaTxt, (int) $venta->id);
        if ($refFactura !== '') {
            $payload['external_client_id'] = $refFactura;
        }

        $cuenta->loadMissing('cliente');
        $cliente = $cuenta->cliente;
        if ($cliente !== null) {
            $nombre = trim((string) ($cliente->nombre ?? $cliente->fantasia ?? ''));
            if ($nombre !== '') {
                $payload['client_name'] = mb_substr($nombre, 0, 120);
            }
        }

        return $payload;
    }

    private function resolverPlaceId(int $empresaId): ?int
    {
        $map = config('waitry.place_id_por_empresa', []);
        if (! is_array($map)) {
            return null;
        }

        $placeId = (int) ($map[$empresaId] ?? 0);

        return $placeId > 0 ? $placeId : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{ok:bool,mensaje:string,order_id?:int|string|null}
     */
    private function interpretarRespuestaPush(array $data, int $ventaIdEsperado): array
    {
        $okFlag = $data['ok'] ?? null;
        if ($okFlag === false) {
            $msg = trim((string) ($data['msg'] ?? $data['message'] ?? 'pedido rechazado'));

            return ['ok' => false, 'mensaje' => $msg];
        }

        $response = $data['response'] ?? null;
        if (is_string($response) && stripos($response, 'error') !== false) {
            return ['ok' => false, 'mensaje' => $response];
        }

        if (is_array($response)) {
            $error = trim((string) ($response['error'] ?? ''));
            if ($error !== '') {
                return ['ok' => false, 'mensaje' => $error];
            }

            $validacion = $this->validarExternalIdEnRespuesta($response, $ventaIdEsperado);
            if (! $validacion['ok']) {
                return $validacion;
            }

            $orderId = $response['orderId'] ?? $response['order_id'] ?? null;
            if ($orderId === null || ! is_numeric($orderId)) {
                return ['ok' => false, 'mensaje' => 'respuesta sin orderId'];
            }

            return [
                'ok' => true,
                'mensaje' => '',
                'order_id' => $orderId,
            ];
        }

        if (is_scalar($response) && trim((string) $response) !== '' && stripos((string) $response, 'finish') === false) {
            return ['ok' => false, 'mensaje' => (string) $response];
        }

        $orderId = $data['orderId'] ?? $data['order_id'] ?? null;
        $externalEnRaiz = $data['externalId'] ?? $data['external_id'] ?? null;
        if ($externalEnRaiz !== null) {
            $validacion = $this->validarExternalIdEnRespuesta(
                ['externalId' => $externalEnRaiz],
                $ventaIdEsperado,
            );
            if (! $validacion['ok']) {
                return $validacion;
            }
        }

        if ($orderId !== null && is_numeric($orderId)) {
            return ['ok' => true, 'mensaje' => '', 'order_id' => $orderId];
        }

        if ($okFlag === true) {
            return ['ok' => false, 'mensaje' => 'respuesta sin orderId'];
        }

        return ['ok' => false, 'mensaje' => 'respuesta inesperada de Waitry'];
    }

    /**
     * @param  array<string, mixed>  $response
     * @return array{ok:bool,mensaje:string}
     */
    private function validarExternalIdEnRespuesta(array $response, int $ventaIdEsperado): array
    {
        $externalId = $response['externalId'] ?? $response['external_id'] ?? null;
        if ($externalId === null || $externalId === '') {
            return ['ok' => true, 'mensaje' => ''];
        }

        $esperado = (string) $ventaIdEsperado;
        $recibido = trim((string) $externalId);
        if ($recibido === $esperado || (is_numeric($recibido) && (int) $recibido === $ventaIdEsperado)) {
            return ['ok' => true, 'mensaje' => ''];
        }

        return [
            'ok' => false,
            'mensaje' => 'externalId de respuesta ('.$recibido.') no coincide con venta '.$esperado,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $orderItems
     */
    private function asegurarCatalogoWaitry(array $orderItems, int $placeId): void
    {
        $skus = [];
        foreach ($orderItems as $item) {
            $sku = mb_strtoupper(trim((string) ($item['item']['externalId'] ?? '')), 'UTF-8');
            if ($sku !== '') {
                $skus[$sku] = true;
            }
            foreach ($item['orderItemVariations'] ?? [] as $variacion) {
                $skuVar = mb_strtoupper(trim((string) ($variacion['externalId'] ?? '')), 'UTF-8');
                if ($skuVar !== '') {
                    $skus[$skuVar] = true;
                }
            }
        }

        foreach (array_keys($skus) as $sku) {
            $articulo = Articulo::query()->where('sku', $sku)->first();
            if ($articulo === null) {
                continue;
            }
            try {
                $alta = $this->articuloWaitrySyncService->asegurarAltaCatalogo($articulo);
                if ($placeId > 0) {
                    $vigenteEnSala = $this->articuloWaitrySyncService->altaVigenteEnPlace((int) $articulo->id, $placeId);
                    if (! $vigenteEnSala) {
                        $alta = $this->articuloWaitrySyncService->reenviarAltaCatalogo($articulo, $placeId);
                    }
                }
                if (! ($alta['ok'] ?? false)) {
                    Log::warning('waitry.catalogo.alta_previa_fallo', [
                        'sku' => $sku,
                        'articulo_id' => (int) $articulo->id,
                        'mensaje' => $alta['mensaje'] ?? '',
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('waitry.catalogo.alta_previa_fallo', [
                    'sku' => $sku,
                    'articulo_id' => (int) $articulo->id,
                    'mensaje' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * @return list<string>
     */
    private function skusDelWarningItemsNoAgregados(string $warning): array
    {
        if (! preg_match('/items not added:\s*(.+)$/i', $warning, $m)) {
            return [];
        }

        $skus = [];
        foreach (preg_split('/[,\s]+/', trim($m[1])) ?: [] as $sku) {
            $sku = mb_strtoupper(trim((string) $sku), 'UTF-8');
            if ($sku !== '') {
                $skus[$sku] = true;
            }
        }

        return array_keys($skus);
    }

    /**
     * @return array<string, bool>
     */
    private function reenviarCatalogoTrasItemsNoAgregados(string $warning, int $placeId): array
    {
        $resultado = [];
        foreach ($this->skusDelWarningItemsNoAgregados($warning) as $sku) {
            $articulo = Articulo::query()->where('sku', $sku)->first();
            if ($articulo === null) {
                $resultado[$sku] = false;
                continue;
            }
            try {
                $alta = $this->articuloWaitrySyncService->reenviarAltaCatalogo($articulo, $placeId > 0 ? $placeId : null);
                $resultado[$sku] = (bool) ($alta['ok'] ?? false);
            } catch (\Throwable $e) {
                $resultado[$sku] = false;
                Log::warning('waitry.catalogo.reenvio_tras_warning_fallo', [
                    'sku' => $sku,
                    'place_id' => $placeId,
                    'mensaje' => $e->getMessage(),
                ]);
            }
        }

        return $resultado;
    }

    /**
     * SKUs del warning "items not added" que no tienen alta aceptada en el place del pedido.
     *
     * @return list<string>
     */
    private function skusSinAltaCatalogoWaitry(string $warning, int $placeId = 0): array
    {
        if (! preg_match('/items not added:\s*(.+)$/i', $warning, $m)) {
            return [];
        }

        $skus = $this->skusDelWarningItemsNoAgregados($warning);
        if ($skus === []) {
            return [];
        }

        $conAltaQuery = DB::table('articulo as a')
            ->join('articulo_waitry_envio as e', 'e.articulo_id', '=', 'a.id')
            ->whereIn('a.sku', $skus)
            ->where('e.operacion', 'alta')
            ->where('e.ok', 1);
        if ($placeId > 0) {
            $conAltaQuery->where('e.place_id', $placeId);
        }
        $conAlta = $conAltaQuery
            ->pluck('a.sku')
            ->map(static fn ($sku) => mb_strtoupper(trim((string) $sku), 'UTF-8'))
            ->all();

        return array_values(array_diff($skus, $conAlta));
    }
}
