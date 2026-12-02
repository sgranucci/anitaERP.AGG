<?php

namespace App\Support\Ventas;

use App\Models\Ventas\Cliente;
use App\Models\Ventas\Pedido;
use Carbon\Carbon;

/**
 * Datos de cabecera y cuadros de la ORDEN DE PEDIDO impresa (formato Anita).
 *
 * Los cuadros REAL/TEORICO y BONIFICACIONES salen de los renglones crudos del
 * pedido (no de las filas ya fusionadas del PDF) para que el total no dependa de
 * cómo se presenta la bonificación.
 */
final class PedidoOrdenImpresaSupport
{
    /**
     * @return array<string, mixed>
     */
    public static function armar(Pedido $pedido): array
    {
        return array_merge(self::cabecera($pedido), self::resumen($pedido));
    }

    /**
     * @return array<string, mixed>
     */
    private static function cabecera(Pedido $pedido): array
    {
        $cliente = Cliente::query()
            ->with(['localidades', 'condicionivas', 'tipodocumentos'])
            ->find((int) $pedido->cliente_id);
        $entrega = $pedido->cliente_entrega_id ? $pedido->cliente_entregas : null;

        $domicilio = trim((string) ($entrega->domicilio ?? ''));
        $localidad = '';
        $cp = '';
        if ($domicilio !== '' && $entrega) {
            $localidad = trim((string) optional($entrega->localidades)->nombre);
            $cp = trim((string) ($entrega->codigopostal ?? ''));
        } else {
            $domicilio = trim((string) ($cliente->domicilio ?? ''));
            $localidad = trim((string) optional(optional($cliente)->localidades)->nombre);
            $cp = trim((string) ($cliente->codigopostal ?? ''));
        }
        $localidadCp = trim($localidad.($cp !== '' ? ' - '.$cp : ''), ' -');

        $codigoCliente = trim((string) ($cliente->codigo ?? ''));
        if ($codigoCliente !== '' && ctype_digit($codigoCliente)) {
            $codigoCliente = str_pad($codigoCliente, 6, '0', STR_PAD_LEFT);
        }

        $tipoDoc = trim((string) optional(optional($cliente)->tipodocumentos)->abreviatura);
        if ($tipoDoc === '' || strtoupper($tipoDoc) === 'CUIT') {
            $tipoDoc = 'C.U.I.T.';
        }

        $codigoPedido = trim((string) ($pedido->codigo ?? ''));
        $numero = $codigoPedido !== '' ? $codigoPedido : (string) $pedido->id;
        if (preg_match('/(\d+)\s*$/', $numero, $m)) {
            $numero = ltrim($m[1], '0') !== '' ? ltrim($m[1], '0') : $m[1];
        }

        $carga = $pedido->created_at ? Carbon::parse($pedido->created_at)->timezone(config('app.timezone')) : null;

        return [
            'numero' => $numero,
            'fecha' => self::fecha($pedido->fecha),
            'fecha_entrega' => self::fecha($pedido->fechaentrega),
            'cliente_nombre' => trim((string) ($cliente->nombre ?? '')),
            'cliente_codigo' => $codigoCliente,
            'domicilio' => $domicilio,
            'localidad_cp' => $localidadCp,
            'condicion_iva' => trim((string) optional(optional($cliente)->condicionivas)->nombre),
            'telefono' => trim((string) ($cliente->telefono ?? '')),
            'tipo_documento' => $tipoDoc,
            'numero_documento' => trim((string) ($cliente->numerodocumento ?? '')),
            'zona_venta' => trim(trim((string) optional($pedido->zonavtas)->codigo).' '.trim((string) optional($pedido->zonavtas)->nombre)),
            'reparto' => trim((string) optional($pedido->transportes)->nombre),
            'fecha_carga' => $carga ? $carga->format('d-m-y') : '',
            'hora_carga' => $carga ? $carga->format('H:i') : '',
            'hora_impresion' => now()->format('H:i'),
            'usuario_carga' => trim((string) optional($pedido->usuarios)->usuario),
        ];
    }

    /**
     * @return array<string, float>
     */
    private static function resumen(Pedido $pedido): array
    {
        $cajas = 0.;
        $kilos = 0.;
        $piezas = 0.;
        $kilosPesados = 0.;
        $bonifKilos = 0.;
        $bonifPiezas = 0.;
        $bonifCajas = 0.;

        foreach ($pedido->pedido_articulos as $item) {
            // Cajas y kilos se suman como se imprimen (1 decimal): el cuadro cierra con la grilla.
            $kilo = round((float) ($item->kilo ?? 0), 1);
            $caja = round((float) ($item->caja ?? 0), 1);
            $pieza = (float) ($item->pieza ?? 0);
            $pesada = round((float) ($item->pesada ?? 0), 1);

            $cajas += $caja;
            $kilos += $kilo;
            $piezas += $pieza;
            if ($pesada > 0.00001) {
                $kilosPesados += $pesada;
            }

            // Cuadro BONIFICACIONES: siempre teórico sobre lo pedido (no espera pesada).
            // Regalo a precio 0 = renglón entero; descuento NxM / % = esa fracción.
            if ((float) ($item->precio ?? 0) <= 0.00001) {
                $bonifKilos += $kilo;
                $bonifPiezas += $pieza;
                $bonifCajas += $caja;
                continue;
            }

            $pct = PedidoRemitoPdfLineasSupport::porcentajeBonificacion($item);
            if ($pct <= 0) {
                continue;
            }

            $bonifKilos += round($kilo * $pct / 100, 1);
            $bonifPiezas += round($pieza * $pct / 100, 2);
            $bonifCajas += round($caja * $pct / 100, 2);
        }

        // Kg. Totales = brutos (pesada si hay; si no, kilo pedido). La bonificación es parte de ese total.
        $kilosTotales = $kilosPesados > 0.00001 ? $kilosPesados : $kilos;
        $pesoPromedio = $cajas > 0.00001 ? $kilosTotales / $cajas : 0.;

        return [
            'teorico_cajas' => $cajas,
            'teorico_kilos' => $kilosTotales,
            'teorico_unidades' => $piezas,
            'teorico_peso_caja' => $pesoPromedio,
            'real_cajas' => (float) ($pedido->caja_reales ?? 0),
            'bonif_kilos' => $bonifKilos,
            'bonif_piezas' => $bonifPiezas,
            'bonif_cajas' => $bonifCajas,
        ];
    }

    private static function fecha($valor): string
    {
        if (! $valor) {
            return '';
        }

        return Carbon::parse($valor)->format('d-m-y');
    }
}
