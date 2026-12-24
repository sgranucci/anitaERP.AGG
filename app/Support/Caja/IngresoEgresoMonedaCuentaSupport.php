<?php

declare(strict_types=1);

namespace App\Support\Caja;

use App\Models\Caja\Cuentacaja;
use App\Models\Configuracion\Moneda;
use App\Support\Numerico\NumeroDecimalLocalSupport;
use InvalidArgumentException;

/**
 * La moneda del renglón de caja es la de la cuenta. El importe se carga en esa moneda:
 * una cuenta en dólares no admite el equivalente en pesos.
 *
 * Incidente TRA 78094 (22/12/2026): BBVA 401058/7 (U$S) quedó con moneda pesos e
 * importe 1.335.000. Caja y asiento cerraron en pesos; tesmov, al tomar la moneda
 * de la cuenta, convirtió ese número como si fueran dólares.
 */
final class IngresoEgresoMonedaCuentaSupport
{
    /**
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidArgumentException
     */
    public static function assertMonedaDeLaCuenta(array $data): void
    {
        $ids = array_values((array) ($data['cuentacaja_ids'] ?? []));
        $cuentaIds = [];
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $cuentaIds[$id] = $id;
            }
        }
        if ($cuentaIds === []) {
            return;
        }

        $cuentas = [];
        foreach (Cuentacaja::query()->whereIn('id', array_values($cuentaIds))->get(['id', 'codigo', 'nombre', 'moneda_id']) as $cuenta) {
            $cuentas[(int) $cuenta->id] = [
                'codigo' => (string) $cuenta->codigo,
                'nombre' => (string) $cuenta->nombre,
                'moneda_id' => (int) ($cuenta->moneda_id ?: 1),
            ];
        }

        $mensaje = self::primerDesvio(
            $ids,
            array_values((array) ($data['moneda_ids'] ?? [])),
            array_values((array) ($data['montos'] ?? [])),
            $cuentas,
            self::nombresMoneda($cuentas, array_values((array) ($data['moneda_ids'] ?? []))),
        );
        if ($mensaje !== null) {
            throw new InvalidArgumentException($mensaje);
        }
    }

    /**
     * @param  list<mixed>  $cuentacajaIds
     * @param  list<mixed>  $monedaIds
     * @param  list<mixed>  $montos
     * @param  array<int, array{codigo: string, nombre: string, moneda_id: int}>  $cuentasPorId
     * @param  array<int, string>  $nombresMoneda
     */
    public static function primerDesvio(
        array $cuentacajaIds,
        array $monedaIds,
        array $montos,
        array $cuentasPorId,
        array $nombresMoneda = [],
    ): ?string {
        $n = max(count($cuentacajaIds), count($monedaIds), count($montos));
        for ($i = 0; $i < $n; $i++) {
            $cuentaId = (int) ($cuentacajaIds[$i] ?? 0);
            if ($cuentaId <= 0 || ! isset($cuentasPorId[$cuentaId])) {
                continue;
            }

            $monto = NumeroDecimalLocalSupport::aFloat($montos[$i] ?? 0);
            if (abs($monto) < 0.000001) {
                continue;
            }

            $cuenta = $cuentasPorId[$cuentaId];
            $monedaCuenta = (int) ($cuenta['moneda_id'] ?: 1);
            $monedaLinea = (int) ($monedaIds[$i] ?? 0);
            if ($monedaLinea <= 0) {
                $monedaLinea = 1;
            }
            if ($monedaLinea === $monedaCuenta) {
                continue;
            }

            $cuentaTxt = trim((string) $cuenta['codigo'].' '.(string) $cuenta['nombre']);
            $monedaCuentaTxt = $nombresMoneda[$monedaCuenta] ?? ('moneda '.$monedaCuenta);
            $monedaLineaTxt = $nombresMoneda[$monedaLinea] ?? ('moneda '.$monedaLinea);

            return 'La cuenta '.$cuentaTxt.' es en '.$monedaCuentaTxt
                .' y el renglón '.($i + 1).' está en '.$monedaLineaTxt
                .'. El importe se carga en la moneda de la cuenta.';
        }

        return null;
    }

    /**
     * @param  array<int, array{codigo: string, nombre: string, moneda_id: int}>  $cuentas
     * @param  list<mixed>  $monedaIds
     * @return array<int, string>
     */
    private static function nombresMoneda(array $cuentas, array $monedaIds): array
    {
        $ids = [];
        foreach ($cuentas as $cuenta) {
            $id = (int) ($cuenta['moneda_id'] ?? 0);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        foreach ($monedaIds as $monedaId) {
            $id = (int) $monedaId;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        if ($ids === []) {
            return [];
        }

        $out = [];
        foreach (Moneda::query()->whereIn('id', array_values($ids))->get(['id', 'abreviatura', 'nombre']) as $moneda) {
            $abrev = trim((string) ($moneda->abreviatura ?? ''));
            $nombre = trim((string) ($moneda->nombre ?? ''));
            $out[(int) $moneda->id] = $abrev !== '' ? $abrev : ($nombre !== '' ? $nombre : ('moneda '.$moneda->id));
        }

        return $out;
    }
}
