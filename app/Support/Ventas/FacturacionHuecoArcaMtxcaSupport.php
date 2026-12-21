<?php

declare(strict_types=1);

namespace App\Support\Ventas;

use App\Models\Configuracion\Impuesto;
use App\Models\Stock\Articulo;
use App\Models\Ventas\Concepto_Venta;
use RuntimeException;

/**
 * Huecos ARCA en puntos de venta WSMTXCA. consultarComprobante devuelve los ítems
 * autorizados (SKU, GTIN, cantidad, precio): la factura se recupera con esos artículos,
 * porque MTXCA exige codigoMtx en cada renglón y la NC que la anula los vuelve a informar.
 */
final class FacturacionHuecoArcaMtxcaSupport
{
    /** 1503: «El Comprobante indicado no obra en las bases del Organismo». */
    public const CODIGO_INEXISTENTE = '1503';

    /**
     * @return array{comprobante: ?object, errores: list<string>, inexistente: bool}
     */
    public static function leerRespuesta(object $result): array
    {
        $errores = [];
        $inexistente = false;
        $nodos = $result->arrayErrores->codigoDescripcion ?? null;
        if (is_object($nodos)) {
            $nodos = [$nodos];
        }
        foreach (is_array($nodos) ? $nodos : [] as $nodo) {
            if (! is_object($nodo)) {
                continue;
            }
            $codigo = trim((string) ($nodo->codigo ?? ''));
            if ($codigo === self::CODIGO_INEXISTENTE) {
                $inexistente = true;
            }
            $errores[] = trim('['.$codigo.'] '.(string) ($nodo->descripcion ?? ''));
        }

        $comp = $result->comprobante ?? null;

        return [
            'comprobante' => is_object($comp) ? $comp : null,
            'errores' => $errores,
            'inexistente' => $inexistente,
        ];
    }

    /**
     * Mismo formato que arma el servicio para WSFE, más ítems y tributos.
     *
     * @return array<string, mixed>
     */
    public static function arcaDesdeComprobante(object $comp): array
    {
        $iva = 0.0;
        foreach (self::lista($comp->arraySubtotalesIVA->subtotalIVA ?? null) as $sub) {
            $iva += (float) ($sub->importe ?? 0);
        }

        $items = [];
        foreach (self::lista($comp->arrayItems->item ?? null) as $item) {
            $items[] = [
                'codigo' => trim((string) ($item->codigo ?? '')),
                'codigo_mtx' => trim((string) ($item->codigoMtx ?? '')),
                'descripcion' => trim((string) ($item->descripcion ?? '')),
                'cantidad' => (float) ($item->cantidad ?? 0),
                'precio_unitario' => (float) ($item->precioUnitario ?? 0),
                'bonificacion' => (float) ($item->importeBonificacion ?? 0),
                'condicion_iva' => (int) ($item->codigoCondicionIVA ?? 0),
                'importe_iva' => isset($item->importeIVA) ? (float) $item->importeIVA : null,
                'importe_item' => (float) ($item->importeItem ?? 0),
            ];
        }

        $asociados = [];
        foreach (self::lista($comp->arrayComprobantesAsociados->comprobanteAsociado ?? null) as $asoc) {
            $tipo = (int) ($asoc->codigoTipoComprobante ?? 0);
            $nro = (int) ($asoc->numeroComprobante ?? 0);
            if ($tipo > 0 && $nro > 0) {
                $asociados[] = 'Asociado en ARCA a tipo '.$tipo.' PV '.(int) ($asoc->numeroPuntoVenta ?? 0).' nro '.$nro.'.';
            }
        }

        return [
            'cae' => trim((string) ($comp->codigoAutorizacion ?? '')),
            'vto' => self::fecha((string) ($comp->fechaVencimiento ?? '')),
            'fecha' => self::fecha((string) ($comp->fechaEmision ?? '')),
            'imp_total' => round((float) ($comp->importeTotal ?? 0), 2),
            'imp_neto' => round((float) ($comp->importeGravado ?? 0), 2),
            'imp_iva' => round($iva, 2),
            'imp_op_ex' => round((float) ($comp->importeExento ?? 0), 2),
            'imp_tot_conc' => round((float) ($comp->importeNoGravado ?? 0), 2),
            'imp_trib' => round((float) ($comp->importeOtrosTributos ?? 0), 2),
            'doc_tipo' => (int) ($comp->codigoTipoDocumento ?? 99),
            'doc_nro' => preg_replace('/\D+/', '', (string) ($comp->numeroDocumento ?? '')) ?: '0',
            'mon_id' => strtoupper(trim((string) ($comp->codigoMoneda ?? 'PES'))),
            'mon_cotiz' => (float) ($comp->cotizacionMoneda ?? 1),
            'alicuotas' => [],
            'items' => $items,
            'asociado' => implode(' ', $asociados),
        ];
    }

    /**
     * Renglones con el artículo del ERP y el precio neto unitario que autorizó ARCA.
     * Clase B informa el ítem con IVA incluido; clase A lo informa neto + importeIVA.
     *
     * @param  array<string, mixed>  $arca
     * @return list<array{articulo_id: int, concepto_venta_id: int, cantidad: float, precio: float, impuesto_id: int, detalle: string}>
     */
    public static function lineas(array $arca, bool $claseB): array
    {
        $items = is_array($arca['items'] ?? null) ? $arca['items'] : [];
        if ($items === []) {
            throw new RuntimeException('ARCA no devolvió los ítems del comprobante.');
        }

        $lineas = [];
        foreach ($items as $item) {
            $cantidad = (float) $item['cantidad'];
            if ($cantidad <= 0) {
                continue;
            }

            $articulo = self::articuloPorSku((string) $item['codigo']);
            $concepto = null;
            if ($articulo === null) {
                // Renglón de texto: el GTIN es del concepto (lo comparte con algún artículo, p. ej. Flete).
                $concepto = self::conceptoPorGtin((string) $item['codigo_mtx']);
                if ($concepto !== null && self::esConceptoLogistica($concepto)) {
                    // El motor vuelve a calcular la logística con el % del cliente.
                    continue;
                }
                if ($concepto === null) {
                    $articulo = self::articuloPorGtin((string) $item['codigo_mtx']);
                }
            }
            if ($articulo === null && $concepto === null) {
                throw new RuntimeException(sprintf(
                    'El artículo %s (código %s, GTIN %s) no está en el ERP.',
                    $item['descripcion'],
                    $item['codigo'],
                    $item['codigo_mtx'],
                ));
            }

            $impuesto = self::impuesto((int) $item['condicion_iva']);
            $alicuota = (float) $impuesto->valor;
            $importeItem = (float) $item['importe_item'];
            if ($claseB) {
                $neto = $alicuota > 0 ? $importeItem / (1 + $alicuota / 100) : $importeItem;
            } elseif ($item['importe_iva'] !== null) {
                $neto = $importeItem - (float) $item['importe_iva'];
            } else {
                $neto = $cantidad * (float) $item['precio_unitario'] - (float) $item['bonificacion'];
            }

            $lineas[] = [
                'articulo_id' => $articulo !== null ? (int) $articulo->id : 0,
                'concepto_venta_id' => $concepto !== null ? (int) $concepto->id : 0,
                'cantidad' => $cantidad,
                'precio' => round($neto / $cantidad, 6),
                'impuesto_id' => (int) $impuesto->id,
                'detalle' => (string) ($item['descripcion'] !== ''
                    ? $item['descripcion']
                    : ($articulo->descripcion ?? $concepto->nombre ?? '')),
            ];
        }

        if ($lineas === []) {
            throw new RuntimeException('ARCA no devolvió ítems con cantidad.');
        }

        return $lineas;
    }

    private static function articuloPorSku(string $sku): ?Articulo
    {
        if ($sku === '') {
            return null;
        }
        $porSku = Articulo::query()->where('sku', $sku)->get();

        return $porSku->count() === 1 ? $porSku->first() : null;
    }

    private static function articuloPorGtin(string $gtin): ?Articulo
    {
        if ($gtin === '') {
            return null;
        }
        $porGtin = Articulo::query()->where('codigobarra', $gtin)->get();

        return $porGtin->count() === 1 ? $porGtin->first() : null;
    }

    private static function conceptoPorGtin(string $gtin): ?Concepto_Venta
    {
        if ($gtin === '') {
            return null;
        }

        return Concepto_Venta::query()
            ->where('codigo_gtin', $gtin)
            ->where('activo', 1)
            ->orderBy('id')
            ->first();
    }

    private static function esConceptoLogistica(Concepto_Venta $concepto): bool
    {
        $nombre = mb_strtolower(trim((string) $concepto->nombre), 'UTF-8');

        return LogisticaBierzoSupport::esConceptoLogistica('Total '.$nombre)
            || LogisticaBierzoSupport::esConceptoLogistica($nombre);
    }

    /**
     * codigoCondicionIVA de MTXCA: 1 no gravado, 2 exento, 3 al 0 %, 4 10,5 %, 5 21 %, 6 27 %.
     */
    private static function impuesto(int $condicion): Impuesto
    {
        $codigoArca = $condicion >= 4 ? (string) $condicion : '3';
        $impuesto = Impuesto::query()->where('codigoarca', $codigoArca)->orderBy('id')->first();
        if ($impuesto === null) {
            throw new RuntimeException('No hay impuesto para la condición de IVA ARCA '.$condicion.'.');
        }

        return $impuesto;
    }

    /**
     * @return list<object>
     */
    private static function lista(mixed $nodo): array
    {
        if (is_object($nodo)) {
            return [$nodo];
        }

        return is_array($nodo) ? array_values(array_filter($nodo, 'is_object')) : [];
    }

    private static function fecha(string $raw): string
    {
        $raw = trim($raw);
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $raw)) {
            return substr($raw, 0, 10);
        }
        $digitos = preg_replace('/\D+/', '', $raw) ?? '';
        if (strlen($digitos) === 8) {
            return substr($digitos, 0, 4).'-'.substr($digitos, 4, 2).'-'.substr($digitos, 6, 2);
        }

        return '';
    }
}
