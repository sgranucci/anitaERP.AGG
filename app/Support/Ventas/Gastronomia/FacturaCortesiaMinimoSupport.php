<?php

namespace App\Support\Ventas\Gastronomia;

use App\Services\Ventas\Gastronomia\GastronomiaFacturacionService;
use Illuminate\Support\Facades\DB;

/**
 * Cortesía 100 %: el comprobante fiscal queda en ±$0,01 desde el cálculo,
 * antes de grabar venta / pedir CAE. ImpuestoService redondea netos exentos a $0
 * o a $0,02 por línea; este ajuste cierra el Total y el concepto Exento.
 */
final class FacturaCortesiaMinimoSupport
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $calculo
     * @return array<string, mixed>
     */
    public static function aplicarSiCorresponde(array $data, array $calculo): array
    {
        if (empty($data['factura_cortesia_total']) || isset($calculo['error'])) {
            return $calculo;
        }

        $signo = 1;
        $tipoId = (int) ($data['tipotransaccion_id'] ?? 0);
        if ($tipoId > 0) {
            // DB crudo: el accessor de Tipotransaccion convierte signo a S/R.
            $signoTipo = (int) (DB::table('tipotransaccion')->where('id', $tipoId)->value('signo') ?? 1);
            if ($signoTipo < 0) {
                $signo = -1;
            }
        }

        $minimo = $signo < 0
            ? -GastronomiaFacturacionService::IMPORTE_MINIMO_FACTURA
            : GastronomiaFacturacionService::IMPORTE_MINIMO_FACTURA;

        $total = round((float) ($calculo['totalcomprobante'] ?? 0), 2);
        if (abs($total - $minimo) <= 0.001) {
            $calculo['totalcomprobante'] = $minimo;

            return $calculo;
        }

        $calculo['totalcomprobante'] = $minimo;
        $conceptos = $calculo['conceptostotales'] ?? [];
        if (! is_array($conceptos)) {
            return $calculo;
        }

        $hayExento = false;
        foreach ($conceptos as $i => $fila) {
            if (! is_array($fila)) {
                continue;
            }
            $concepto = (string) ($fila['concepto'] ?? '');
            if ($concepto === 'Total') {
                $conceptos[$i]['importe'] = $minimo;
            }
            if ($concepto === 'Exento') {
                $conceptos[$i]['importe'] = $minimo;
                $hayExento = true;
            }
        }

        if (! $hayExento) {
            $conceptos[] = [
                'concepto' => 'Exento',
                'baseimponible' => 0,
                'tasa' => 0,
                'importe' => $minimo,
            ];
        }

        $calculo['conceptostotales'] = $conceptos;

        return $calculo;
    }
}
