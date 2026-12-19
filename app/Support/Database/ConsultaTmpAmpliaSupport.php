<?php

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;

/**
 * Agrupar cientos de miles de talles con el temporal de 16 MB pasa a disco
 * y el reporte de stock por OT supera los 5 s. Durante esa consulta la sesión
 * usa un temporal más grande y después vuelve al valor anterior.
 */
final class ConsultaTmpAmpliaSupport
{
    private const BYTES = 134217728;

    /**
     * @template T
     * @param  callable(): T  $consulta
     * @return T
     */
    public static function durante(callable $consulta): mixed
    {
        if (SqlDialectSupport::driver() !== 'mysql') {
            return $consulta();
        }

        $tmp = (int) DB::selectOne('select @@session.tmp_table_size as v')->v;
        $heap = (int) DB::selectOne('select @@session.max_heap_table_size as v')->v;
        $objetivo = self::BYTES;

        try {
            if ($heap < $objetivo) {
                DB::statement('SET SESSION max_heap_table_size = '.$objetivo);
            }
            if ($tmp < $objetivo) {
                DB::statement('SET SESSION tmp_table_size = '.$objetivo);
            }

            return $consulta();
        } finally {
            DB::statement('SET SESSION tmp_table_size = '.$tmp);
            DB::statement('SET SESSION max_heap_table_size = '.$heap);
        }
    }
}
