<?php

namespace App\Support\Ordenventa;

/**
 * El bruto de la OV sale de los conceptos: cantidad × monto de cada renglón.
 */
class OrdenventaConceptosTotalesSupport
{
    public const TOLERANCIA = 0.09;

    /**
     * @param  array<string, mixed>  $data
     */
    public static function sumaDesdeRequest(array $data): float
    {
        $montos = $data['montoconceptos'] ?? [];
        $cantidades = $data['cantidadconceptos'] ?? [];
        if (! is_array($montos)) {
            return 0.0;
        }

        $suma = 0.0;
        foreach ($montos as $i => $monto) {
            $cantidad = self::importe($cantidades[$i] ?? 0);
            $precio = self::importe($monto);
            if ($cantidad > 0 && abs($precio) >= 0.00001) {
                $suma += $cantidad * $precio;
            }
        }

        return round($suma, 2);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function errorSiNoCierran(array $data): ?string
    {
        $suma = self::sumaDesdeRequest($data);
        if ($suma <= 0) {
            return 'Cargá al menos un concepto con cantidad y monto. El total de la orden se arma desde los conceptos.';
        }

        $subtotal = self::importe($data['subtotal'] ?? $data['monto'] ?? 0);
        if (abs($suma - $subtotal) > self::TOLERANCIA) {
            return 'No coincide el total de conceptos ('.number_format($suma, 2, ',', '.').
                ') con el subtotal de la orden ('.number_format($subtotal, 2, ',', '.').').';
        }

        $cuotas = $data['montofacturas'] ?? null;
        if (is_array($cuotas) && $cuotas !== []) {
            $sumaCuotas = 0.0;
            foreach ($cuotas as $cuota) {
                $sumaCuotas += self::importe($cuota);
            }
            $sumaCuotas = round($sumaCuotas, 2);
            $total = round(
                $subtotal + self::importe($data['percepcion'] ?? 0) + self::importe($data['iva'] ?? 0),
                2
            );
            if (abs($sumaCuotas - $total) > self::TOLERANCIA) {
                return 'No coincide el total de cuotas ('.number_format($sumaCuotas, 2, ',', '.').
                    ') con el total final de la orden ('.number_format($total, 2, ',', '.').').';
            }
        }

        return null;
    }

    public static function importe(mixed $valor): float
    {
        $texto = trim((string) ($valor ?? '0'));
        $texto = str_replace(' ', '', $texto);
        if ($texto === '') {
            return 0.0;
        }
        if (str_contains($texto, ',') && str_contains($texto, '.')) {
            $texto = str_replace('.', '', $texto);
            $texto = str_replace(',', '.', $texto);
        } else {
            $texto = str_replace(',', '.', $texto);
        }

        return round((float) $texto, 4);
    }
}
