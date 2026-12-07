<?php

declare(strict_types=1);

namespace App\Console\Commands\Stock;

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Stock\MovimientoStockClaveFerliSupport;
use App\Support\Stock\OtBucketStockSupport;
use App\Support\Stock\OtClienteCompartidoStockSupport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Ferli: completa `ot_bucket_id` y `consumo_companero` en movimientos grabados antes de
 * esas columnas, con la misma deducción que hoy hace la lectura. No cambia saldos:
 * solo congela la clave que la lectura ya calcula.
 */
class CompletarClaveMovimientoStockFerliCommand extends Command
{
    protected $signature = 'stock:completar-clave-movimiento-ferli
        {--ejecutar : Graba las columnas (sin este flag es dry-run)}
        {--ejemplos=15 : Filas de muestra en el dry-run}';

    protected $description = 'Ferli: completa ot_bucket_id y consumo_companero en articulo_movimiento (dry-run por defecto).';

    public function handle(): int
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            $this->warn('Solo aplica a Calzados Ferli.');

            return self::SUCCESS;
        }
        ini_set('memory_limit', '1G');
        set_time_limit(0);

        $ejecutar = (bool) $this->option('ejecutar');
        $hayColumnas = MovimientoStockClaveFerliSupport::columnasDisponibles();
        if ($ejecutar && ! $hayColumnas) {
            $this->error('Faltan las columnas: correr la migración 2026_12_07_220000_articulo_movimiento_ot_bucket_consumo_companero.');

            return self::FAILURE;
        }

        $companero = array_flip(OtClienteCompartidoStockSupport::idsConsumoCompaneroDeducido());

        $columnas = ['id', 'lote', 'ordentrabajo_id', 'articulo_id', 'combinacion_id', 'concepto', 'cantidad'];
        $q = DB::table('articulo_movimiento')->select($columnas);
        if ($hayColumnas) {
            $q->where(fn ($w) => $w->whereNull('ot_bucket_id')->orWhereNull('consumo_companero'));
        }
        $rows = $q->orderBy('id')->get();
        OtBucketStockSupport::precargar($rows);

        $porBucket = [];
        $porMarca = [0 => [], 1 => []];
        $resumen = ['filas' => 0, 'bucket_ot' => 0, 'bucket_sin_ot' => 0, 'companero' => 0, 'lote_ot_distinta' => 0];
        $ejemplos = [];
        foreach ($rows as $row) {
            $resumen['filas']++;
            $ot = OtBucketStockSupport::ordentrabajoIdDelBucket(
                $row->lote,
                (int) ($row->ordentrabajo_id ?? 0),
                (int) $row->articulo_id,
                (int) $row->combinacion_id
            );
            $marca = isset($companero[(int) $row->id]) ? 1 : 0;
            $porBucket[$ot][] = (int) $row->id;
            $porMarca[$marca][] = (int) $row->id;
            $resumen[$ot > 0 ? 'bucket_ot' : 'bucket_sin_ot']++;
            $resumen['companero'] += $marca;

            // Casos donde el bucket no es la OT del propio movimiento: los que hoy dependen de la deducción.
            $otMov = (int) ($row->ordentrabajo_id ?? 0);
            if ($ot > 0 && $otMov > 0 && $ot !== $otMov) {
                $resumen['lote_ot_distinta']++;
                if (count($ejemplos) < (int) $this->option('ejemplos')) {
                    $ejemplos[] = [$row->id, $row->concepto, $row->lote, $otMov, $ot, $row->cantidad];
                }
            }
        }

        $this->table(['Concepto', 'Filas'], [
            ['Movimientos sin clave completa', $resumen['filas']],
            ['→ bucket de una OT (ot_bucket_id > 0)', $resumen['bucket_ot']],
            ['→ lote importado / sin lote (ot_bucket_id = 0)', $resumen['bucket_sin_ot']],
            ['→ consumo de compañero (consumo_companero = 1)', $resumen['companero']],
            ['Bucket distinto de la OT del movimiento (consumo desde otra OT)', $resumen['lote_ot_distinta']],
        ]);
        if ($ejemplos !== []) {
            $this->line('Muestra de bucket distinto de la OT del movimiento:');
            $this->table(['Id', 'Concepto', 'Lote', 'OT mov.', 'OT bucket', 'Cantidad'], $ejemplos);
        }

        if (! $ejecutar) {
            $this->info('Dry-run: no se grabó nada.'.($hayColumnas ? '' : ' Las columnas todavía no existen (falta la migración).'));

            return self::SUCCESS;
        }

        $actualizadas = 0;
        DB::transaction(function () use ($porBucket, $porMarca, &$actualizadas) {
            foreach ($porBucket as $ot => $ids) {
                foreach (array_chunk($ids, 1000) as $chunk) {
                    $actualizadas += DB::table('articulo_movimiento')->whereIn('id', $chunk)
                        ->whereNull('ot_bucket_id')
                        ->update(['ot_bucket_id' => (int) $ot]);
                }
            }
            foreach ($porMarca as $marca => $ids) {
                foreach (array_chunk($ids, 1000) as $chunk) {
                    DB::table('articulo_movimiento')->whereIn('id', $chunk)
                        ->whereNull('consumo_companero')
                        ->update(['consumo_companero' => $marca]);
                }
            }
        });

        $pendientes = DB::table('articulo_movimiento')
            ->where(fn ($w) => $w->whereNull('ot_bucket_id')->orWhereNull('consumo_companero'))
            ->count();
        $this->info("Grabado: {$actualizadas} filas con ot_bucket_id. Quedan sin clave completa: {$pendientes}.");

        return self::SUCCESS;
    }
}
