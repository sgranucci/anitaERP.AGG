<?php

namespace App\Support\Compras;

use App\Models\Stock\Recepcion_Proveedor;
use App\Support\Stock\RecepcionProveedorEstados;

/**
 * COM vigentes de un legajo: recepciones confirmadas no cubiertas al 100% por devolución.
 */
final class ComprobanteProveedorComVigenteSupport
{
    public const MARCA_ASIENTO_DIF = 'Dif. religue COM';

    /**
     * @param  list<array{
     *     id:int,
     *     tipo:string,
     *     estado:string,
     *     recepcion_referencia_id:?int,
     *     cantidad_total:float,
     *     fecha?:string,
     * }>  $documentos
     * @return list<int>
     */
    public static function idsComVigentes(array $documentos): array
    {
        $recepciones = [];
        $devueltoPorRef = [];

        foreach ($documentos as $doc) {
            $id = (int) ($doc['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $estado = strtoupper((string) ($doc['estado'] ?? ''));
            if ($estado !== RecepcionProveedorEstados::CONFIRMADA) {
                continue;
            }
            $tipo = strtoupper((string) ($doc['tipo'] ?? ''));
            $cant = round((float) ($doc['cantidad_total'] ?? 0), 6);

            if ($tipo === Recepcion_Proveedor::TIPO_RECEPCION) {
                $recepciones[$id] = [
                    'id' => $id,
                    'cantidad_total' => $cant,
                    'fecha' => (string) ($doc['fecha'] ?? ''),
                ];
            } elseif ($tipo === Recepcion_Proveedor::TIPO_DEVOLUCION) {
                $ref = (int) ($doc['recepcion_referencia_id'] ?? 0);
                if ($ref > 0) {
                    $devueltoPorRef[$ref] = round(($devueltoPorRef[$ref] ?? 0.0) + $cant, 6);
                }
            }
        }

        $vigentes = [];
        foreach ($recepciones as $id => $rec) {
            $devuelto = (float) ($devueltoPorRef[$id] ?? 0);
            if ($devuelto + 0.000001 >= (float) $rec['cantidad_total'] && (float) $rec['cantidad_total'] > 0) {
                continue;
            }
            $vigentes[] = $rec;
        }

        usort($vigentes, static function (array $a, array $b): int {
            $fa = (string) ($a['fecha'] ?? '');
            $fb = (string) ($b['fecha'] ?? '');
            if ($fa !== $fb) {
                return $fa <=> $fb;
            }

            return (int) $a['id'] <=> (int) $b['id'];
        });

        return array_values(array_map(static fn (array $r): int => (int) $r['id'], $vigentes));
    }

    /**
     * @param  list<int>  $idsVigentes
     */
    public static function ultimaId(array $idsVigentes): ?int
    {
        if ($idsVigentes === []) {
            return null;
        }

        return (int) $idsVigentes[count($idsVigentes) - 1];
    }

    /**
     * Hay que religar cuando el pivot no tiene ninguna COM vigente
     * (todas devueltas / obsoletas) y existe al menos una vigente.
     *
     * @param  list<int>  $idsPivotRecepcion
     * @param  list<int>  $idsVigentes
     */
    public static function necesitaReligar(array $idsPivotRecepcion, array $idsVigentes): bool
    {
        if ($idsVigentes === []) {
            return false;
        }

        $pivot = array_values(array_unique(array_filter(array_map('intval', $idsPivotRecepcion))));
        if ($pivot === []) {
            return true;
        }

        $vigentes = array_fill_keys($idsVigentes, true);
        foreach ($pivot as $id) {
            if (isset($vigentes[$id])) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<int>  $idsActuales
     * @param  list<int>  $idsObjetivo
     */
    public static function pivotDistinto(array $idsActuales, array $idsObjetivo): bool
    {
        $a = array_values(array_unique(array_filter(array_map('intval', $idsActuales))));
        $b = array_values(array_unique(array_filter(array_map('intval', $idsObjetivo))));
        sort($a);
        sort($b);

        return $a !== $b;
    }

    public static function hayDiferenciaAImputar(float $diferenciaNeto): bool
    {
        return ComprobanteProveedorAsientoCuadreSupport::hayDiferenciaAImputar($diferenciaNeto);
    }

    public static function diferenciaDentroTolerancia(
        float $diferenciaNeto,
        float $provision,
        ?float $porcentajeMax = null,
    ): bool {
        return ComprobanteProveedorAsientoCuadreSupport::diferenciaDentroDePorcentaje(
            $diferenciaNeto,
            $provision,
            $porcentajeMax ?? ComprobanteProveedorAsientoCuadreSupport::TOLERANCIA_PCT
        );
    }

    public static function marcaAsientoDif(int $comprobanteId, int $recepcionId, float $importeAbs): string
    {
        return sprintf(
            '%s %d CP#%d imp=%s',
            self::MARCA_ASIENTO_DIF,
            $recepcionId,
            $comprobanteId,
            number_format(abs($importeAbs), 2, '.', '')
        );
    }

    public static function asientoYaRegistrado(?string $observacionAsiento, int $comprobanteId, int $recepcionId, float $importeAbs): bool
    {
        $obs = trim((string) $observacionAsiento);
        if ($obs === '') {
            return false;
        }

        return $obs === self::marcaAsientoDif($comprobanteId, $recepcionId, $importeAbs)
            || (
                str_contains($obs, self::MARCA_ASIENTO_DIF)
                && str_contains($obs, 'CP#'.$comprobanteId)
                && str_contains($obs, (string) $recepcionId)
                && str_contains($obs, 'imp='.number_format(abs($importeAbs), 2, '.', ''))
            );
    }
}
