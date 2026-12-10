<?php

namespace App\Support\Compras\AnitaSync\ComprobanteProveedor;

/**
 * Separa líneas concmov de un nro. interno compartido: cuáles son de la factura ERP
 * y cuáles hay que dejar (otra factura Anita). Nunca borra por nro. interno solo.
 *
 * Empareja por concepto + importe (tolerancia). Si el ERP abrió el mismo concepto
 * en N renglones iguales (prorrateo CC 50/50), toma N líneas concmov iguales.
 * Solo corta por ambiguo cuando Anita tiene *más* líneas exactas que el ERP:
 * el DELETE por concepto+importe borraría también las ajenas.
 */
final class ComprobanteProveedorConcmovPertenenciaSupport
{
    public const TOLERANCIA_IMPORTE = 0.02;

    /**
     * @param  list<array{concepto: int, importe: float}>  $lineasErp
     * @param  list<array{concepto: int, importe: float}>  $lineasConcmov
     * @return array{
     *     ok: bool,
     *     error: ?string,
     *     de_erp: list<array{concepto: int, importe: float}>,
     *     de_otras: list<array{concepto: int, importe: float}>,
     *     erp_sin_concmov: list<array{concepto: int, importe: float}>
     * }
     */
    public static function particionar(array $lineasErp, array $lineasConcmov): array
    {
        $usadas = [];
        $deErp = [];
        $erpSinConcmov = [];

        foreach ($lineasErp as $erp) {
            $concepto = (int) ($erp['concepto'] ?? 0);
            $importe = (float) ($erp['importe'] ?? 0);
            $idxElegido = null;
            foreach ($lineasConcmov as $idx => $anita) {
                if (isset($usadas[$idx])) {
                    continue;
                }
                if ((int) ($anita['concepto'] ?? 0) !== $concepto) {
                    continue;
                }
                if (! self::importesIguales((float) ($anita['importe'] ?? 0), $importe)) {
                    continue;
                }
                // Greedy: la primera libre. Varias iguales = prorrateo multi-CC del ERP.
                $idxElegido = $idx;
                break;
            }

            if ($idxElegido === null) {
                $erpSinConcmov[] = ['concepto' => $concepto, 'importe' => $importe];

                continue;
            }

            $usadas[$idxElegido] = true;
            $deErp[] = [
                'concepto' => (int) $lineasConcmov[$idxElegido]['concepto'],
                'importe' => (float) $lineasConcmov[$idxElegido]['importe'],
            ];
        }

        $deOtras = [];
        foreach ($lineasConcmov as $idx => $anita) {
            if (isset($usadas[$idx])) {
                continue;
            }
            $deOtras[] = [
                'concepto' => (int) ($anita['concepto'] ?? 0),
                'importe' => (float) ($anita['importe'] ?? 0),
            ];
        }

        // El WHERE de borrado es concepto+importe exacto: si queda otra línea Anita
        // con la misma clave exacta, el DELETE la llevaría puesta.
        $conteoDeErp = self::conteoClaveExacta($deErp);
        $conteoAnita = self::conteoClaveExacta($lineasConcmov);
        foreach ($conteoDeErp as $clave => $cantErp) {
            $cantAnita = $conteoAnita[$clave] ?? 0;
            if ($cantAnita > $cantErp) {
                return [
                    'ok' => false,
                    'error' => 'Ambiguo: '.$clave
                        .' tiene '.$cantAnita.' línea(s) concmov y solo '.$cantErp
                        .' del ERP; el borrado por concepto+importe afectaría líneas ajenas.',
                    'de_erp' => [],
                    'de_otras' => [],
                    'erp_sin_concmov' => [],
                ];
            }
        }

        return [
            'ok' => true,
            'error' => null,
            'de_erp' => $deErp,
            'de_otras' => $deOtras,
            'erp_sin_concmov' => $erpSinConcmov,
        ];
    }

    /**
     * @param  list<array{concepto: int, importe: float}>  $lineas
     * @return array<string, int>
     */
    private static function conteoClaveExacta(array $lineas): array
    {
        $out = [];
        foreach ($lineas as $linea) {
            $clave = ((int) ($linea['concepto'] ?? 0)).'|'
                .self::sqlImporte((float) ($linea['importe'] ?? 0));
            $out[$clave] = ($out[$clave] ?? 0) + 1;
        }

        return $out;
    }

    public static function importesIguales(float $a, float $b): bool
    {
        return abs($a - $b) <= self::TOLERANCIA_IMPORTE;
    }

    public static function sqlImporte(float $importe): string
    {
        $texto = number_format($importe, 4, '.', '');
        $texto = rtrim(rtrim($texto, '0'), '.');

        return $texto === '' || $texto === '-' ? '0' : $texto;
    }

    public static function whereBorrarLinea(int $nroInterno, int $concepto, float $importe): string
    {
        return " WHERE concv_nro_interno = '".$nroInterno."'"
            ." AND concv_concepto = '".$concepto."'"
            ." AND concv_importe = '".self::sqlImporte($importe)."' ";
    }

    public static function calcularSiguienteInterno(int $ultimoNumerador, int $maxCompra, int $maxPromov): int
    {
        return max($ultimoNumerador, $maxCompra, $maxPromov, 0) + 1;
    }
}
