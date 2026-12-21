<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\Models\Stock\Listaprecio;
use App\Models\Ventas\Tipotransaccion;
use App\Models\Ventas\Venta;
use App\Models\Ventas\Venta_Emision;
use App\Support\Ventas\TipotransaccionCodigoAfipSupport;
use RuntimeException;

/**
 * Anula con nota de crédito total una factura recuperada de un hueco ARCA
 * (autorizada en ARCA, sin registrar en el ERP por un error de comunicación).
 * La NC sale por el circuito de mostrador: copia renglones, IVA y percepciones
 * de la factura, pide CAE en ARCA y se replica en Anita.
 */
final class FacturacionHuecoArcaAnulacionService
{
    private const TOLERANCIA_TOTAL = 0.05;

    public function __construct(
        private readonly FacturacionService $facturacion,
    ) {
    }

    /**
     * Total que tendría la NC, sin grabar.
     */
    public function previsualizar(Venta $factura): float
    {
        $payload = $this->payload($factura);
        $calculo = $this->facturacion->calculaFacturaGeneral($payload);
        if (! is_array($calculo) || isset($calculo['error'])) {
            throw new RuntimeException((string) ($calculo['error'] ?? 'No se pudo calcular la nota de crédito.'));
        }

        return round(abs((float) ($calculo['totalcomprobante'] ?? 0)), 2);
    }

    /**
     * @return array{venta_id: int, codigo: string, total: float, cae: string}
     */
    public function emitir(Venta $factura): array
    {
        $totalFactura = round(abs((float) $factura->total), 2);
        $totalNc = $this->previsualizar($factura);
        if (abs($totalNc - $totalFactura) > self::TOLERANCIA_TOTAL) {
            throw new RuntimeException(sprintf(
                'La NC daría %.2f y la factura %s es de %.2f. No se emitió.',
                $totalNc,
                $factura->codigo,
                $totalFactura,
            ));
        }

        $resultado = $this->facturacion->generaComprobanteGeneral($this->payload($factura));
        if (! is_array($resultado) || ! empty($resultado['error'])) {
            throw new RuntimeException((string) ($resultado['mensaje'] ?? $resultado['error'] ?? 'Error al emitir la nota de crédito.'));
        }

        $nc = Venta::query()->find((int) ($resultado['venta_id'] ?? 0));
        if ($nc === null) {
            throw new RuntimeException('La emisión de la nota de crédito no devolvió la venta.');
        }

        return [
            'venta_id' => (int) $nc->id,
            'codigo' => (string) $nc->codigo,
            'total' => round((float) $nc->total, 2),
            'cae' => (string) ($nc->cae ?? ''),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Venta $factura): array
    {
        $emisiones = Venta_Emision::query()
            ->where('venta_id', $factura->id)
            ->orderBy('id')
            ->get();
        if ($emisiones->isEmpty()) {
            throw new RuntimeException('La factura '.$factura->codigo.' no tiene renglones.');
        }

        $listaNeta = Listaprecio::query()
            ->whereIn('incluyeimpuesto', ['2', 'N'])
            ->orderBy('id')
            ->value('id');

        $payload = [
            '_sin_guardar_preferencia' => true,
            'sircip_circuito' => true,
            'venta_id' => (int) $factura->id,
            'tipotransaccion_id' => (int) $this->tipoNotaCredito($factura)->id,
            'puntoventa_id' => (int) $factura->puntoventa_id,
            'fechafactura' => now()->toDateString(),
            'leyendafactura' => mb_substr(
                'Anula '.$factura->codigo.': autorizada en ARCA y no registrada en el ERP por un error de comunicación.',
                0,
                240,
            ),
            'cliente_id' => (int) $factura->cliente_id,
            'moneda_id' => (int) $factura->moneda_id,
            'cotizacion' => (float) ($factura->cotizacion ?: 1),
            'descuentolinea' => 0,
            'descuentopie' => 0,
            'descuentoimportepie' => 0,
            'ids' => $emisiones->pluck('id')->map(fn ($id) => (int) $id)->all(),
            'articulo_ids' => $emisiones->map(fn ($e) => (int) ($e->articulo_id ?? 0))->all(),
            'concepto_venta_ids' => $emisiones->map(fn ($e) => (int) ($e->concepto_venta_id ?? 0))->all(),
            'cantidades' => $emisiones->map(fn ($e) => (float) $e->cantidad)->all(),
            'precios' => $emisiones->map(fn ($e) => (string) $e->precio)->all(),
            'descuentos' => $emisiones->map(fn ($e) => (float) ($e->descuento ?? 0))->all(),
            'descripcionarticulos' => $emisiones->map(fn ($e) => (string) ($e->detalle ?? ''))->all(),
            'impuesto_ids' => $emisiones->map(fn ($e) => (int) ($e->impuesto_id ?? 0))->all(),
            'incluyeimpuestos' => $emisiones->map(fn ($e) => (string) ($e->incluyeimpuesto ?: '2'))->all(),
            'omitir_envio_mail_automatico' => true,
            'opciones_emision' => [
                'origen_hueco_arca' => true,
            ],
        ];
        if ($listaNeta !== null) {
            $payload['listaprecio_id'] = (int) $listaNeta;
        }
        if ((int) ($factura->actividad_arca_id ?? 0) > 0) {
            $payload['actividad_arca_id'] = (int) $factura->actividad_arca_id;
        }

        return $payload;
    }

    private function tipoNotaCredito(Venta $factura): Tipotransaccion
    {
        $codigoFactura = TipotransaccionCodigoAfipSupport::codigoAfipDesdeVentaGrabada(
            (int) $factura->codigo_afip,
            (string) $factura->codigo,
        );
        [$codigoNc, $letra] = match ($codigoFactura) {
            1 => [3, 'A'],
            6 => [8, 'B'],
            11 => [13, 'C'],
            51 => [53, 'M'],
            default => throw new RuntimeException(
                'La factura '.$factura->codigo.' (código ARCA '.$codigoFactura.') no se anula automáticamente.'
            ),
        };

        $candidatos = Tipotransaccion::query()
            ->where('estado', 'A')
            ->orderBy('id')
            ->get()
            ->filter(fn (Tipotransaccion $t): bool => $t->esNotaCredito()
                && TipotransaccionCodigoAfipSupport::codigoAfipParaEmision($t->codigo, $letra) === $codigoNc);

        $tipo = $candidatos->first(fn (Tipotransaccion $t): bool => strtoupper((string) $t->abreviatura) === 'NCD')
            ?? $candidatos->first();
        if ($tipo === null) {
            throw new RuntimeException('No hay tipo de nota de crédito para el código ARCA '.$codigoNc.'.');
        }

        return $tipo;
    }
}
