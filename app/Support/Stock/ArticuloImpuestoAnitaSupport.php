<?php

namespace App\Support\Stock;

use App\Models\Configuracion\Impuesto;
use App\Support\Configuracion\EntornoEmpresaSupport;

/**
 * Mapea stkm_cod_impuesto de Anita ↔ id de `impuesto` del ERP.
 *
 * Convención Anita (no Bierzo): 1 = exento, 2 = 10,5 %, 3 = 21 %.
 * En Interforming los ids ERP están cruzados (1 = 21 %, 3 = exento):
 * escribir/leer el id directo deja 21 % como exento en Anita.
 * Siempre se mapea por alícuota (`impuesto.valor`), no por igualdad de id.
 *
 * En El Bierzo, a-comprob trata el código 1 como IVA 10,5 % (tipo_iva 2),
 * no como exento.
 */
final class ArticuloImpuestoAnitaSupport
{
    public static function impuestoIdDesdeCodigoAnita(?string $codigoAnita): int
    {
        $tasa = self::tasaDesdeCodigoAnita($codigoAnita);
        if ($tasa === null) {
            return self::impuestoIdPorValor(0.0) ?? 1;
        }

        return self::impuestoIdPorValor($tasa) ?? 1;
    }

    public static function codigoAnitaDesdeImpuestoId(mixed $impuestoId): int
    {
        $id = (int) $impuestoId;
        if ($id <= 0) {
            return 0;
        }

        $valor = Impuesto::query()->whereKey($id)->value('valor');
        if ($valor === null) {
            return 0;
        }

        return self::codigoAnitaDesdeValor((float) $valor);
    }

    public static function codigoAnitaDesdeValor(float $valor): int
    {
        if (EntornoEmpresaSupport::esElBierzo()) {
            if (abs($valor) < 0.01) {
                return 0;
            }
            if (abs($valor - 10.5) < 0.01) {
                return 1;
            }
            if (abs($valor - 21.0) < 0.01) {
                return 3;
            }

            return 0;
        }

        if (abs($valor) < 0.01) {
            return 1;
        }
        if (abs($valor - 10.5) < 0.01) {
            return 2;
        }
        if (abs($valor - 21.0) < 0.01) {
            return 3;
        }

        return 1;
    }

    public static function tasaDesdeCodigoAnita(?string $codigoAnita): ?float
    {
        $codigo = trim((string) $codigoAnita);

        if (EntornoEmpresaSupport::esElBierzo()) {
            if ($codigo === '' || $codigo === '0') {
                return 0.0;
            }
            if (isset($codigo[0]) && $codigo[0] === '1') {
                return 10.5;
            }
            $n = (int) $codigo;
            if ($n === 2) {
                return 10.5;
            }
            if ($n === 3) {
                return 21.0;
            }

            return null;
        }

        if ($codigo === '' || $codigo === '0') {
            return 0.0;
        }
        $n = (int) $codigo;
        if ($n === 1) {
            return 0.0;
        }
        if ($n === 2) {
            return 10.5;
        }
        if ($n === 3) {
            return 21.0;
        }

        return null;
    }

    private static function impuestoIdPorValor(float $valor): ?int
    {
        $id = Impuesto::query()
            ->whereRaw('ABS(CAST(valor AS DECIMAL(12,4)) - ?) < 0.01', [$valor])
            ->orderBy('id')
            ->value('id');

        return $id !== null ? (int) $id : null;
    }
}
