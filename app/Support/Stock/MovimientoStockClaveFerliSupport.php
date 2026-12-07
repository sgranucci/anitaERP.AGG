<?php

namespace App\Support\Stock;

use App\Models\Stock\Articulo_Movimiento;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Support\Facades\Schema;

/**
 * Ferli: clave de bucket y marca de consumo de compañero resueltas al grabar.
 *
 * `ot_bucket_id`: OT dueña del saldo (0 = lote importado o sin lote). Se resuelve una
 * vez, con la misma regla que `OtBucketStockSupport`, y no cambia aunque después
 * aparezcan movimientos que alteren la deducción por `lote`.
 *
 * `consumo_companero`: 1 si es el «Consumo de OT» de la factura de un compañero que no
 * resta saldo (ver `OtClienteCompartidoStockSupport`). Se decide con la historia que
 * existe al grabar, no recalculando por orden de id en cada lectura.
 *
 * Null en cualquiera de las dos = fila anterior a la columna: la lectura deduce.
 */
final class MovimientoStockClaveFerliSupport
{
    private static ?bool $columnas = null;

    public static function columnasDisponibles(): bool
    {
        if (self::$columnas === null) {
            self::$columnas = Schema::hasColumn('articulo_movimiento', 'ot_bucket_id')
                && Schema::hasColumn('articulo_movimiento', 'consumo_companero');
        }

        return self::$columnas;
    }

    public static function olvidarCache(): void
    {
        self::$columnas = null;
    }

    public static function aplica(): bool
    {
        return EntornoEmpresaSupport::esFerli() && self::columnasDisponibles();
    }

    public static function alCrear(Articulo_Movimiento $movimiento): void
    {
        if (! self::aplica()) {
            return;
        }
        $movimiento->ot_bucket_id = self::otBucket($movimiento);
        $movimiento->consumo_companero = OtClienteCompartidoStockSupport::esConsumoCompaneroAlGrabar(
            (string) ($movimiento->concepto ?? ''),
            $movimiento->lote,
            (int) ($movimiento->pedido_combinacion_id ?? 0),
            (int) ($movimiento->ordentrabajo_id ?? 0),
            null
        );
    }

    public static function alActualizar(Articulo_Movimiento $movimiento): void
    {
        if (! self::aplica()) {
            return;
        }
        if ($movimiento->isDirty(['lote', 'ordentrabajo_id', 'articulo_id', 'combinacion_id'])) {
            $movimiento->ot_bucket_id = self::otBucket($movimiento);
        }
        if ($movimiento->isDirty(['concepto', 'lote', 'pedido_combinacion_id', 'ordentrabajo_id'])) {
            $movimiento->consumo_companero = OtClienteCompartidoStockSupport::esConsumoCompaneroAlGrabar(
                (string) ($movimiento->concepto ?? ''),
                $movimiento->lote,
                (int) ($movimiento->pedido_combinacion_id ?? 0),
                (int) ($movimiento->ordentrabajo_id ?? 0),
                (int) $movimiento->getKey() ?: null
            );
        }
    }

    private static function otBucket(Articulo_Movimiento $movimiento): int
    {
        return OtBucketStockSupport::ordentrabajoIdDelBucket(
            $movimiento->lote,
            (int) ($movimiento->ordentrabajo_id ?? 0),
            (int) ($movimiento->articulo_id ?? 0),
            (int) ($movimiento->combinacion_id ?? 0)
        );
    }
}
