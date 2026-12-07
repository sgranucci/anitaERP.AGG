<?php

namespace App\Console\Commands\Stock;

use App\Support\Stock\FerliLoteUnicoColegialConsolidarSupport;
use Illuminate\Console\Command;
use Throwable;

/**
 * Consolida stock colegial Ferli al lote único por SKU+combinación.
 * Default dry-run. Solo anitaERP_l12.
 */
class ConsolidarLoteUnicoColegialFerliCommand extends Command
{
    protected $signature = 'stock:consolidar-lote-unico-colegial-ferli
                            {--sku= : Limitar a un SKU}
                            {--articulo_id= : Limitar a un artículo}
                            {--deposito_id= : Limitar a un depósito}
                            {--muestra=40 : Filas de detalle a mostrar}
                            {--ejecutar : Persiste CONOT+ALTAP; sin esto solo dry-run}';

    protected $description = 'Ferli L12: consolida stock COLEGIAL al lote único por artículo+combinación';

    public function handle(): int
    {
        $ejecutar = (bool) $this->option('ejecutar');
        $filtros = [
            'sku' => (string) $this->option('sku'),
            'articulo_id' => (int) $this->option('articulo_id'),
            'deposito_id' => (int) $this->option('deposito_id'),
        ];
        $muestra = max(0, (int) $this->option('muestra'));

        try {
            FerliLoteUnicoColegialConsolidarSupport::assertEntorno();
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        ini_set('memory_limit', '1024M');
        ini_set('max_execution_time', '0');

        $this->info(($ejecutar ? 'EJECUTAR' : 'DRY-RUN').' consolidar lote único colegial');
        if ($filtros['sku'] !== '') {
            $this->line('Filtro SKU: '.$filtros['sku']);
        }
        if ($filtros['articulo_id'] > 0) {
            $this->line('Filtro artículo: '.$filtros['articulo_id']);
        }
        if ($filtros['deposito_id'] > 0) {
            $this->line('Filtro depósito: '.$filtros['deposito_id']);
        }

        $plan = FerliLoteUnicoColegialConsolidarSupport::planificar($filtros);

        $this->table(
            ['Métrica', 'Valor'],
            [
                ['Artículos colegial', $plan['articulos']],
                ['Buckets ya en lote único', $plan['buckets_ok']],
                ['Pares ya en lote único', number_format($plan['pares_ya_en_lote_unico'], 0, ',', '.')],
                ['Buckets omitidos EN PRODUCCION', $plan['buckets_omitidos_produccion']],
                ['Pares omitidos EN PRODUCCION', number_format($plan['pares_omitidos_produccion'], 0, ',', '.')],
                ['Buckets saldo ≤ 0 omitidos', $plan['buckets_omitidos_negativos']],
                ['Buckets a mover', $plan['buckets_mover']],
                ['Pares a consolidar', number_format($plan['pares_mover'], 0, ',', '.')],
                ['Errores de resolución', count($plan['errores'])],
            ]
        );

        if ($plan['errores'] !== []) {
            $this->error('Errores:');
            foreach (array_slice($plan['errores'], 0, 20) as $err) {
                $this->line(' - '.$err);
            }
        }

        if ($muestra > 0 && $plan['mover'] !== []) {
            $this->info('Muestra buckets a mover (máx. '.$muestra.')');
            $filas = [];
            foreach (array_slice($plan['mover'], 0, $muestra) as $m) {
                $filas[] = [
                    $m['sku'],
                    $m['combinacion_codigo'].' '.$m['combinacion_nombre'],
                    $m['deposito_codigo'],
                    $m['clave_origen'],
                    $m['lote_unico'],
                    number_format($m['pares'], 0, ',', '.'),
                ];
            }
            $this->table(
                ['SKU', 'Combinación', 'Dep', 'Origen', 'Lote único', 'Pares'],
                $filas
            );
            if (count($plan['mover']) > $muestra) {
                $this->line('… y '.(count($plan['mover']) - $muestra).' buckets más.');
            }
        }

        if ($muestra > 0 && $plan['omitidos_produccion'] !== []) {
            $this->comment('Muestra omitidos EN PRODUCCION (máx. '.min(15, $muestra).')');
            $filas = [];
            foreach (array_slice($plan['omitidos_produccion'], 0, min(15, $muestra)) as $m) {
                $filas[] = [
                    $m['sku'],
                    $m['combinacion'],
                    $m['clave_origen'],
                    $m['situacion'] ?? '',
                    number_format($m['pares'], 0, ',', '.'),
                ];
            }
            $this->table(['SKU', 'Combinación', 'Origen', 'Situación', 'Pares'], $filas);
        }

        if (! $ejecutar) {
            $this->warn('Dry-run: no se persistió nada.');
            $this->comment('Para aplicar: php artisan stock:consolidar-lote-unico-colegial-ferli --ejecutar');

            return self::SUCCESS;
        }

        if ($plan['buckets_mover'] <= 0) {
            $this->info('Nada para consolidar.');

            return self::SUCCESS;
        }

        $this->warn('Persistiendo CONOT+ALTAP en '.FerliLoteUnicoColegialConsolidarSupport::DB_PERMITIDA.'…');
        $res = FerliLoteUnicoColegialConsolidarSupport::ejecutar($plan);
        $this->info(sprintf(
            'Listo: %d salidas + %d entradas / %s pares',
            $res['salidas'],
            $res['entradas'],
            number_format($res['pares'], 0, ',', '.')
        ));

        return self::SUCCESS;
    }
}
