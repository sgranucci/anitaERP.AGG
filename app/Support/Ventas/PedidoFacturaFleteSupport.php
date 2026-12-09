<?php

declare(strict_types=1);

namespace App\Support\Ventas;

use App\Models\Stock\Articulo;
use App\Models\Stock\Categoria;
use App\Models\Ventas\Cliente;
use App\Services\Stock\PrecioService;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Configuracion\ParametroSistemaSupport;
use App\Support\Stock\ArticuloSumaKilosSupport;
use Carbon\Carbon;

/**
 * Flete opcional al facturar un pedido (El Bierzo): SKU configurable + kilos × precio de lista.
 * La línea es efímera en el request (no se graba en pedido_articulo hasta emitir la factura).
 */
final class PedidoFacturaFleteSupport
{
    public const REQUEST_KILOS = 'flete_kilos';

    public static function habilitado(): bool
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return false;
        }

        return self::skuConfigurado() !== '';
    }

    public static function skuConfigurado(): string
    {
        return ParametroSistemaSupport::ventasArticuloFleteSku();
    }

    public static function kilosDesdeRequest(array $data): float
    {
        if (! array_key_exists(self::REQUEST_KILOS, $data)) {
            return 0.0;
        }
        $raw = $data[self::REQUEST_KILOS];
        if ($raw === null || $raw === '') {
            return 0.0;
        }
        if (is_string($raw)) {
            $raw = str_replace(',', '.', trim($raw));
        }

        return round((float) $raw, 2);
    }

    /**
     * @return Articulo|null
     */
    public static function resolverArticulo(?string $sku = null): ?Articulo
    {
        $sku = trim((string) ($sku ?? self::skuConfigurado()));
        if ($sku === '') {
            return null;
        }

        $articulo = Articulo::query()
            ->with(['unidadesdemedidas'])
            ->where('sku', $sku)
            ->first();
        if ($articulo) {
            return $articulo;
        }

        $norm = ArticuloSumaKilosSupport::skuNormalizado($sku);
        if ($norm === '' || $norm === $sku) {
            return null;
        }

        $variantes = array_values(array_unique([
            $norm,
            str_pad($norm, 13, '0', STR_PAD_LEFT),
            str_pad($norm, 10, '0', STR_PAD_LEFT),
        ]));

        return Articulo::query()
            ->with(['unidadesdemedidas'])
            ->whereIn('sku', $variantes)
            ->first();
    }

    /**
     * Preview para el modal: artículo + precio de lista del cliente.
     *
     * @return array{ok: true, articulo_id: int, sku: string, descripcion: string, unidadmedida: string, unidadmedida_id: int|null, precio: float, listaprecio_id: int, moneda_id: int, incluyeimpuesto: mixed, kilos: float}|array{ok: false, error: string}
     */
    public static function preview(int $clienteId, float $kilos, ?string $fechaYmd = null): array
    {
        if (! self::habilitado()) {
            return ['ok' => false, 'error' => 'El flete en facturación de pedidos no está habilitado en esta instalación.'];
        }

        $kilos = round($kilos, 2);
        if ($kilos <= 0) {
            return ['ok' => false, 'error' => 'Indique los kilos de flete (mayor a cero).'];
        }
        if ($kilos > 999999.99) {
            return ['ok' => false, 'error' => 'Los kilos de flete no pueden superar 999999.99.'];
        }

        $sku = self::skuConfigurado();
        $articulo = self::resolverArticulo($sku);
        if (! $articulo) {
            return ['ok' => false, 'error' => 'No se encontró el artículo de flete (SKU '.$sku.'). Revise Configuración general → Ventas.'];
        }

        $cliente = Cliente::query()->find($clienteId);
        if (! $cliente) {
            return ['ok' => false, 'error' => 'Cliente inexistente.'];
        }

        $precioInfo = self::resolverPrecio((int) $articulo->id, (int) $cliente->id, $fechaYmd);
        if ($precioInfo['precio'] <= 0) {
            return [
                'ok' => false,
                'error' => 'El artículo de flete ('.$articulo->sku.') no tiene precio vigente en la lista del cliente.',
            ];
        }

        return [
            'ok' => true,
            'articulo_id' => (int) $articulo->id,
            'sku' => (string) $articulo->sku,
            'descripcion' => (string) $articulo->descripcion,
            'unidadmedida' => (string) ($articulo->unidadesdemedidas->abreviatura ?? 'KG'),
            'unidadmedida_id' => $articulo->unidadmedida_id ? (int) $articulo->unidadmedida_id : null,
            'precio' => $precioInfo['precio'],
            'listaprecio_id' => $precioInfo['listaprecio_id'],
            'moneda_id' => $precioInfo['moneda_id'],
            'incluyeimpuesto' => $precioInfo['incluyeimpuesto'],
            'kilos' => $kilos,
        ];
    }

    /**
     * Arma la línea para dataFactura (misma forma que ítems de pedido).
     *
     * @param  array{coeficiente_division?: float, graba_dividido?: bool, coeficiente_extra?: float}|null  $division
     * @return array{ok: true, linea: array<string, mixed>}|array{ok: false, error: string}
     */
    public static function construirLineaFactura(
        int $clienteId,
        float $kilos,
        float $descuentoPie,
        ?string $fechaYmd = null,
        ?array $division = null,
    ): array {
        $preview = self::preview($clienteId, $kilos, $fechaYmd);
        if (! ($preview['ok'] ?? false)) {
            return ['ok' => false, 'error' => (string) ($preview['error'] ?? 'No se pudo armar el flete.')];
        }

        $articulo = self::resolverArticulo((string) $preview['sku']);
        if (! $articulo) {
            return ['ok' => false, 'error' => 'Artículo de flete inexistente.'];
        }

        $precioUnitario = (float) $preview['precio'];
        $cantidadBase = (float) $preview['kilos'];
        $pieza = 0.0;
        $caja = 0.0;

        if ($division !== null && ! empty($division['activo'])) {
            $coeficienteDivision = (float) ($division['coeficiente_division'] ?? 0);
            if (strtoupper(trim((string) ($articulo->divide ?? ''))) === 'NO DIVIDE') {
                $coeficienteDivision = 0.0;
            }

            if (! empty($division['graba_dividido'])) {
                $extra = (float) ($division['coeficiente_extra'] ?? 0);
                if ($extra != 0.0) {
                    $precioUnitario = $precioUnitario * $extra;
                }
                $kilo = VillafrancaFacturacionSupport::redondearCantidadDivision(
                    $cantidadBase * $coeficienteDivision / 100.
                );
            } else {
                $coeficiente = ((100. - $coeficienteDivision) / 100.);
                $kilo = VillafrancaFacturacionSupport::redondearCantidadDivision(
                    $cantidadBase * $coeficiente
                );
            }
        } else {
            $kilo = $cantidadBase;
        }

        if ($kilo == 0.0) {
            return ['ok' => true, 'linea' => [], 'omitida' => true];
        }

        $categoria = Categoria::query()->find($articulo->categoria_id);
        $codigoCategoria = $categoria ? (string) $categoria->codigo : '';

        return [
            'ok' => true,
            'omitida' => false,
            'linea' => [
                'cantidad' => $kilo,
                'kilodescuento' => $kilo,
                'pieza' => $pieza,
                'caja' => $caja,
                'preciosindescuento' => $precioUnitario,
                'precio' => $precioUnitario,
                'descuento' => 0,
                'descuentointegrado' => '',
                'descuentofinal' => $descuentoPie,
                'descuentointegradofinal' => '',
                'incluyeimpuesto' => $preview['incluyeimpuesto'],
                'impuesto_id' => $articulo->impuesto_id,
                'articulo_id' => (int) $articulo->id,
                'sku' => (string) $articulo->sku,
                'descripcion' => (string) $articulo->descripcion,
                'codigounidadmedida' => ArcaUnidadMedidaAfipSupport::codigoAfip(
                    $articulo->unidadesdemedidas
                ),
                'unidadmedida_abreviatura' => (string) ($articulo->unidadesdemedidas->abreviatura ?? ''),
                'unidadmedida_id' => $articulo->unidadmedida_id ? (int) $articulo->unidadmedida_id : null,
                'categoria' => $codigoCategoria,
                'moneda_id' => (int) $preview['moneda_id'],
                'listaprecio_id' => (int) $preview['listaprecio_id'],
                'despacho' => '',
                'loteimportacion_id' => null,
                'pedido_articulo_id' => null,
                'cuentacontable_id' => $articulo->cuentacontableventa_id,
                'suma_kilos' => ArticuloSumaKilosSupport::articuloSuma($articulo),
                'es_flete' => true,
            ],
        ];
    }

    /**
     * @return array{precio: float, listaprecio_id: int, moneda_id: int, incluyeimpuesto: mixed}
     */
    private static function resolverPrecio(int $articuloId, int $clienteId, ?string $fechaYmd): array
    {
        $fecha = $fechaYmd
            ? Carbon::parse($fechaYmd)->startOfDay()
            : Carbon::now()->startOfDay();

        $listaprecioId = ArticuloListaprecioLineaVentasSupport::resolverFallback(
            $articuloId,
            $clienteId,
            $fecha->toDateString()
        );
        if ($listaprecioId <= 0) {
            $listaprecioId = (int) config('precio.listaprecio_default_id');
        }

        $precios = PrecioService::asignaPrecioPorLista($articuloId, $listaprecioId, $fecha);
        if ($precios === []) {
            $fallback = ArticuloListaprecioLineaVentasSupport::resolverFallback(
                $articuloId,
                $clienteId,
                $fecha->toDateString()
            );
            if ($fallback > 0 && $fallback !== $listaprecioId) {
                $listaprecioId = $fallback;
                $precios = PrecioService::asignaPrecioPorLista($articuloId, $listaprecioId, $fecha);
            }
        }

        if ($precios === []) {
            return [
                'precio' => 0.0,
                'listaprecio_id' => $listaprecioId,
                'moneda_id' => 1,
                'incluyeimpuesto' => 'N',
            ];
        }

        $vigente = end($precios);

        return [
            'precio' => (float) ($vigente['precio'] ?? 0),
            'listaprecio_id' => (int) ($vigente['listaprecio_id'] ?? $listaprecioId),
            'moneda_id' => (int) ($vigente['moneda_id'] ?? 1),
            'incluyeimpuesto' => $vigente['incluyeimpuesto'] ?? 'N',
        ];
    }
}
