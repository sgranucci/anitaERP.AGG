<?php

declare(strict_types=1);

namespace App\Support\Contable\IngresosBrutos;

/**
 * El cuadro «Conciliación IIBB vs mayor» compara listado y mayor.
 * Una anulación de quincena anterior queda pendiente de neteo: el Debe está
 * en el mayor y no baja el listado. El panel de liquidación ya lo resta;
 * este ajuste hace lo mismo en el cuadro de arriba.
 *
 * No suma un pendiente que el listado ya trae como negativo (DEV RET / devolución IIBB).
 */
final class IngresosBrutosConciliacionPendienteSupport
{
    /**
     * @param  array<string, mixed>  $conciliacion
     * @param  array<string, mixed>  $arba  salida de IngresosBrutosLiquidacionArbaService::calcular()
     * @param  list<array<string, mixed>>  $registros
     * @return array<string, mixed>
     */
    public static function aplicar(array $conciliacion, array $arba, array $registros): array
    {
        if (empty($conciliacion['habilitada']) || empty($conciliacion['items'][0]) || ! is_array($conciliacion['items'][0])) {
            return $conciliacion;
        }

        $ajuste = self::pendienteNoListado($arba, $registros);
        if ($ajuste < 0.01) {
            return $conciliacion;
        }

        $item = $conciliacion['items'][0];
        $tolerancia = (float) ($item['tolerancia'] ?? $conciliacion['tolerancia'] ?? 0);
        $dif = round((float) ($item['diferencia'] ?? 0) - $ajuste, 2);
        $difPeriodo = round((float) ($item['diferencia_periodo'] ?? 0) - $ajuste, 2);

        $item['pendiente_neteo'] = $ajuste;
        $item['diferencia_sin_pendiente'] = round((float) ($item['diferencia'] ?? 0), 2);
        $item['diferencia'] = $dif;
        $item['diferencia_periodo'] = $difPeriodo;
        $item['cuadra'] = abs($dif) <= $tolerancia;
        $item['cuadra_periodo'] = abs($difPeriodo) <= $tolerancia;
        $conciliacion['items'][0] = $item;

        return $conciliacion;
    }

    /**
     * @param  array<string, mixed>  $arba
     * @param  list<array<string, mixed>>  $registros
     */
    public static function pendienteNoListado(array $arba, array $registros): float
    {
        $negativos = [];
        foreach ($registros as $r) {
            $importe = round((float) ($r['importe'] ?? 0), 2);
            if ($importe >= -0.001) {
                continue;
            }
            $negativos[] = [
                'importe' => abs($importe),
                'codigo' => trim((string) ($r['codigo_proveedor'] ?? '')),
            ];
        }

        $suma = 0.0;
        foreach ((array) ($arba['pendientes'] ?? []) as $p) {
            $saldo = round((float) ($p['pendiente'] ?? 0), 2);
            if ($saldo < 0.01) {
                continue;
            }
            if (self::consumirSiListadoYaResta($saldo, (string) ($p['proveedor_label'] ?? ''), $negativos)) {
                continue;
            }
            $suma += $saldo;
        }

        return round($suma, 2);
    }

    /**
     * @param  list<array{importe: float, codigo: string}>  $negativos
     */
    private static function consumirSiListadoYaResta(float $saldo, string $proveedorLabel, array &$negativos): bool
    {
        $codigo = '';
        if (preg_match('/^(\S+)/', trim($proveedorLabel), $m) === 1) {
            $codigo = $m[1];
        }

        foreach ($negativos as $i => $n) {
            if (abs($n['importe'] - $saldo) > 0.02) {
                continue;
            }
            if ($codigo !== '' && $n['codigo'] !== '' && $n['codigo'] !== $codigo) {
                continue;
            }
            unset($negativos[$i]);

            return true;
        }

        return false;
    }
}
