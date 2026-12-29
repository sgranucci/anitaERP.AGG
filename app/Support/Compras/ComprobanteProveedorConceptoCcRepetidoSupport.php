<?php

namespace App\Support\Compras;

use App\Models\Compras\Comprobante_Proveedor;
use App\Models\Compras\Concepto_Ivacompra;
use App\Models\Contable\Centrocosto;
use App\Models\Contable\Cuentacontable;
use RuntimeException;

/**
 * Un prorrateo abre el mismo concepto en centros distintos.
 * Si el mismo concepto (o la misma cuenta de gasto) se repite con el mismo CC
 * y los importes son iguales, el reparto quedó colapsado en un solo centro.
 *
 * Renglones del mismo concepto y mismo CC con importes distintos se permiten:
 * son cargos distintos, no un prorrateo.
 */
final class ComprobanteProveedorConceptoCcRepetidoSupport
{
    /** El último renglón del prorrateo absorbe centavos; 1 peso cubre ese redondeo. */
    public const TOLERANCIA_IMPORTE = 1.00;

    /**
     * @param  list<array<string, mixed>>  $lineas
     */
    public static function assertLineasConcepto(array $lineas): void
    {
        $grupos = [];
        foreach ($lineas as $linea) {
            $conceptoId = (int) ($linea['concepto_ivacompra_id'] ?? 0);
            $ccId = (int) ($linea['centrocosto_id'] ?? 0);
            $monto = abs((float) ($linea['monto'] ?? 0));
            if ($conceptoId <= 0 || $ccId <= 0 || $monto < 0.0001) {
                continue;
            }
            $clave = $conceptoId.'|'.$ccId;
            $grupos[$clave][] = $monto;
        }

        foreach ($grupos as $clave => $montos) {
            if (! self::esRepartoColapsado($montos)) {
                continue;
            }
            [$conceptoId, $ccId] = array_map('intval', explode('|', $clave));
            throw new RuntimeException(self::mensajeConcepto($conceptoId, $ccId, count($montos), $montos));
        }
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     */
    public static function assertLineasDebeGasto(array $lineas): void
    {
        $grupos = [];
        foreach ($lineas as $linea) {
            $cuentaId = (int) ($linea['cuentacontable_id'] ?? 0);
            $ccId = (int) ($linea['centrocosto_id'] ?? 0);
            $importe = abs((float) ($linea['importe'] ?? 0));
            if ($cuentaId <= 0 || $ccId <= 0 || $importe < 0.0001) {
                continue;
            }
            $clave = $cuentaId.'|'.$ccId;
            $grupos[$clave][] = $importe;
        }

        foreach ($grupos as $clave => $importes) {
            if (! self::esRepartoColapsado($importes)) {
                continue;
            }
            [$cuentaId, $ccId] = array_map('intval', explode('|', $clave));
            throw new RuntimeException(self::mensajeCuenta($cuentaId, $ccId, count($importes), $importes));
        }
    }

    public static function assertComprobante(Comprobante_Proveedor $comprobante): void
    {
        $comprobante->loadMissing([
            'comprobante_proveedor_conceptos',
            'comprobante_proveedor_debe_gastos',
        ]);

        $conceptos = [];
        foreach ($comprobante->comprobante_proveedor_conceptos ?? [] as $fila) {
            $conceptos[] = [
                'concepto_ivacompra_id' => (int) ($fila->concepto_ivacompra_id ?? 0),
                'centrocosto_id' => (int) ($fila->centrocosto_id ?? 0),
                'monto' => (float) ($fila->monto ?? 0),
            ];
        }
        self::assertLineasConcepto($conceptos);

        $gastos = [];
        foreach ($comprobante->comprobante_proveedor_debe_gastos ?? [] as $fila) {
            $gastos[] = [
                'cuentacontable_id' => (int) ($fila->cuentacontable_id ?? 0),
                'centrocosto_id' => (int) ($fila->centrocosto_id ?? 0),
                'importe' => (float) ($fila->importe ?? 0),
            ];
        }
        self::assertLineasDebeGasto($gastos);
    }

    /**
     * @param  list<float>  $importes
     */
    public static function esRepartoColapsado(array $importes): bool
    {
        if (count($importes) < 2) {
            return false;
        }

        return (max($importes) - min($importes)) <= self::TOLERANCIA_IMPORTE;
    }

    /**
     * @param  list<float>  $montos
     */
    private static function mensajeConcepto(int $conceptoId, int $ccId, int $veces, array $montos): string
    {
        $nombre = 'concepto #'.$conceptoId;
        try {
            $encontrado = Concepto_Ivacompra::query()->whereKey($conceptoId)->value('nombre');
            if (is_string($encontrado) && trim($encontrado) !== '') {
                $nombre = trim($encontrado);
            }
        } catch (\Throwable) {
            // Sin conexión (test unitario): el id alcanza para cortar el grabado.
        }

        return 'No se puede grabar: «'.$nombre.'» está '.$veces.' veces con el centro de costo '
            .self::etiquetaCc($ccId).' e importes iguales ('
            .number_format((float) min($montos), 2, ',', '.').'). '
            .'Si es un prorrateo, cada renglón tiene que ir a un centro distinto '
            .'(solapa Asiento → Prorratear cuenta por CC). '
            .'Si todo corresponde al mismo centro, unifique el importe en un solo renglón.';
    }

    /**
     * @param  list<float>  $importes
     */
    private static function mensajeCuenta(int $cuentaId, int $ccId, int $veces, array $importes): string
    {
        $etiqueta = 'cuenta #'.$cuentaId;
        try {
            $cuenta = Cuentacontable::query()->whereKey($cuentaId)->first(['codigo', 'nombre']);
            if ($cuenta) {
                $etiqueta = trim((string) $cuenta->codigo.' '.$cuenta->nombre);
            }
        } catch (\Throwable) {
            // Sin conexión (test unitario).
        }

        return 'No se puede grabar: la cuenta '.$etiqueta.' está '.$veces
            .' veces con el centro de costo '.self::etiquetaCc($ccId)
            .' e importes iguales ('
            .number_format((float) min($importes), 2, ',', '.').'). '
            .'Si es un prorrateo, cada renglón tiene que ir a un centro distinto. '
            .'Si todo corresponde al mismo centro, unifique el importe en un solo renglón.';
    }

    private static function etiquetaCc(int $ccId): string
    {
        try {
            $cc = Centrocosto::query()->whereKey($ccId)->first(['codigo', 'nombre']);
            if ($cc) {
                return trim((string) $cc->codigo.' '.$cc->nombre);
            }
        } catch (\Throwable) {
            // Sin conexión (test unitario).
        }

        return '#'.$ccId;
    }
}
