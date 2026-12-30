<?php

namespace App\Console\Commands\Stock;

use App\ApiAnita;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Stock\InterformingArticuloAnitaMapperSupport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

/**
 * Corrección puntual del tipo de artículo tras alinear el mapa de
 * InterformingArticuloAnitaMapperSupport con lo que muestra a-stkmae.c.
 */
class AlinearTipoArticuloAnitaInterformingCommand extends Command
{
    protected $signature = 'stock:alinear-tipo-articulo-interforming
                            {--corte= : Fecha AAAAMMDD; las altas anteriores en Anita son la carga inicial}
                            {--ejecutar : Graba los cambios (sin este flag solo simula)}
                            {--tope=0 : Máximo de artículos a modificar; obligatorio con --ejecutar}';

    protected $description = 'Interforming: alinea el tipo de artículo entre ERP y Anita conservando los terminados de la carga inicial y de las altas del ERP';

    public function handle(): int
    {
        if (! EntornoEmpresaSupport::esInterforming()) {
            $this->error('Comando exclusivo de INTERFORMING.');

            return self::FAILURE;
        }

        $corte = (string) $this->option('corte');
        if (! preg_match('/^\d{8}$/', $corte)) {
            $this->error('Indique --corte=AAAAMMDD.');

            return self::FAILURE;
        }

        $api = new ApiAnita;
        $plan = $this->armarPlan($api, (int) $corte);

        $resumen = [];
        foreach ($plan as $fila) {
            $clave = implode(' | ', [$fila['grupo'], $fila['destino'], $fila['antes'], $fila['despues']]);
            $resumen[$clave] = ($resumen[$clave] ?? 0) + 1;
        }
        ksort($resumen);
        $this->table(
            ['Grupo', 'Dónde se graba', 'Antes', 'Después', 'Cantidad'],
            array_map(fn ($k, $n) => [...explode(' | ', $k), $n], array_keys($resumen), $resumen)
        );
        $this->info('Total a modificar: '.count($plan));

        if (! $this->option('ejecutar')) {
            $this->warn('Simulación: no se grabó nada.');

            return self::SUCCESS;
        }

        $tope = (int) $this->option('tope');
        if ($tope <= 0 || count($plan) > $tope) {
            $this->error('El plan ('.count($plan).") supera --tope={$tope}. No se grabó nada.");

            return self::FAILURE;
        }

        $dir = storage_path('app/backups');
        File::ensureDirectoryExists($dir);
        $respaldo = $dir.'/tipo_articulo_interforming_'.now()->format('Ymd_His').'.json';
        $json = json_encode($plan, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (file_put_contents($respaldo, $json) !== strlen($json)) {
            $this->error('No se pudo guardar el respaldo. No se grabó nada.');

            return self::FAILURE;
        }
        $this->info("Respaldo: {$respaldo}");

        $enErp = array_filter($plan, fn ($f) => $f['destino'] === 'ERP');
        $enAnita = array_filter($plan, fn ($f) => $f['destino'] === 'Anita');

        DB::transaction(function () use ($enErp) {
            foreach ($enErp as $f) {
                $n = DB::table('articulo')
                    ->where('id', $f['id'])
                    ->where('tipoarticulo_id', $f['tipo_antes'])
                    ->update(['tipoarticulo_id' => $f['tipo_despues']]);
                if ($n !== 1) {
                    throw new RuntimeException("El artículo {$f['sku']} cambió durante la corrida.");
                }
            }
        });
        $this->info('ERP actualizados: '.count($enErp));

        $ok = 0;
        $errores = 0;
        foreach ($enAnita as $f) {
            $codigo = InterformingArticuloAnitaMapperSupport::sqlTexto($f['codigo_anita']);
            try {
                $api->apiCallEscritura([
                    'acc' => 'update',
                    'tabla' => 'stkmae',
                    'sistema' => 'ventas',
                    'valores' => " stkm_tipo_articulo = '{$f['letra_despues']}' ",
                    'whereArmado' => " WHERE stkm_articulo = '{$codigo}' AND stkm_tipo_articulo = '{$f['letra_antes']}' ",
                ], "stkmae tipo {$f['sku']}");
                $ok++;
            } catch (Throwable $e) {
                $errores++;
                $this->error($e->getMessage());
                if ($errores >= 10) {
                    $this->error('Demasiados errores; se corta la corrida.');
                    break;
                }
            }
            if ($ok > 0 && $ok % 1000 === 0) {
                $this->line("Anita: {$ok}");
            }
        }
        $this->info("Anita actualizados: {$ok}; errores: {$errores}");

        $pendientes = count($this->armarPlan($api, (int) $corte));
        $this->info("Pendientes tras la corrida: {$pendientes}");

        return $errores > 0 || $pendientes > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function armarPlan(ApiAnita $api, int $corte): array
    {
        $resp = ApiAnita::parsearRespuestaLista($api->apiCall([
            'acc' => 'list',
            'tabla' => 'stkmae',
            'sistema' => 'ventas',
            'campos' => 'stkm_articulo,stkm_tipo_articulo,stkm_fecha_alta',
        ]));
        if ($resp['error_lectura'] !== null || $resp['filas'] === []) {
            throw new RuntimeException('No se pudo leer stkmae: '.$resp['error_lectura']);
        }

        $nombres = DB::table('tipoarticulo')->pluck('nombre', 'id')->all();
        $letraPorId = [];
        foreach (array_keys($nombres) as $id) {
            $letraPorId[(int) $id] = InterformingArticuloAnitaMapperSupport::letraAnitaDesdeTipoarticuloId($id);
        }
        $idTerminado = (int) InterformingArticuloAnitaMapperSupport::resolverTipoarticuloId('R');
        $letraTerminado = $letraPorId[$idTerminado] ?? '';
        if ($letraTerminado !== 'R') {
            throw new RuntimeException('El mapa de tipos no corresponde a esta corrección.');
        }

        $altasErp = DB::table('articulo_estado')
            ->where('observacion', 'Alta de Artículo')
            ->pluck('articulo_id')
            ->flip();

        $erp = [];
        foreach (DB::table('articulo')->get(['id', 'sku', 'tipoarticulo_id', 'codigo_interno_sifab']) as $a) {
            $erp[trim((string) $a->sku)] = $a;
        }

        $plan = [];
        foreach ($resp['filas'] as $fila) {
            $codigo = trim((string) $fila->stkm_articulo);
            $letra = strtoupper(trim((string) $fila->stkm_tipo_articulo));
            $sku = ltrim($codigo, '0');
            $art = $erp[$sku] ?? null;
            if ($art === null || ! empty($art->codigo_interno_sifab)) {
                continue;
            }

            $actual = (int) $art->tipoarticulo_id;
            $segunAnita = InterformingArticuloAnitaMapperSupport::resolverTipoarticuloId($letra);
            if ($segunAnita === null || $segunAnita === $actual || ($letraPorId[$actual] ?? '') === '') {
                continue;
            }

            $altaErp = $altasErp->has($art->id);
            $historico = ! $altaErp && (int) $fila->stkm_fecha_alta < $corte;
            $base = [
                'grupo' => $altaErp ? 'Alta ERP' : ($historico ? 'Carga inicial' : 'Carga Anita'),
                'id' => (int) $art->id,
                'sku' => $sku,
                'codigo_anita' => $codigo,
            ];

            if (($altaErp || $historico) && $actual === $idTerminado) {
                $plan[] = $base + [
                    'destino' => 'Anita',
                    'antes' => $letra,
                    'despues' => $letraTerminado,
                    'letra_antes' => $letra,
                    'letra_despues' => $letraTerminado,
                ];

                continue;
            }

            if ($altaErp) {
                continue;
            }

            $plan[] = $base + [
                'destino' => 'ERP',
                'antes' => $nombres[$actual],
                'despues' => $nombres[$segunAnita],
                'tipo_antes' => $actual,
                'tipo_despues' => $segunAnita,
            ];
        }

        return $plan;
    }
}
