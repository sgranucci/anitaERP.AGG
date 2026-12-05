<?php

namespace App\Console\Commands;

use App\Support\Stock\ArticuloCombinacionFotoSupport;
use App\Support\Stock\CombinacionFotoIndiceVisualSupport;
use App\Support\Stock\CombinacionFotoUniversoSupport;
use App\Support\Stock\CombinacionFotoVisionSupport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class StockIndexarCombinacionFotosVisionCommand extends Command
{
    protected $signature = 'stock:indexar-combinacion-fotos-vision
                            {--dry-run : Solo muestra cuántas fotos se procesarían (default si no va --ejecutar)}
                            {--ejecutar : Describe las fotos con visión y escribe el índice visual}
                            {--universo= : local_o_stock (default) | activas | todas}
                            {--limit= : Procesar como máximo N fotos}
                            {--force : Re-describe también las ya indexadas}
                            {--pausa-ms=0 : Pausa entre llamadas a la API}';

    protected $description = 'Índice visual del catálogo: describe cada foto con visión (tipo, silueta, color, detalles)';

    private const TOKENS_ENTRADA_POR_FOTO = 1500;

    private const TOKENS_SALIDA_POR_FOTO = 350;

    public function handle(): int
    {
        $modo = CombinacionFotoUniversoSupport::modo($this->option('universo') ?: null);
        $ejecutar = (bool) $this->option('ejecutar') && ! $this->option('dry-run');
        $force = (bool) $this->option('force');
        $limit = ($this->option('limit') ?? '') !== '' ? max(1, (int) $this->option('limit')) : null;
        $pausaMs = max(0, (int) $this->option('pausa-ms'));

        $estado = CombinacionFotoVisionSupport::estado();
        if (! ($estado['disponible'] ?? false)) {
            $this->error((string) ($estado['mensaje'] ?? 'Visión no disponible.'));

            return self::FAILURE;
        }

        $filas = CombinacionFotoUniversoSupport::aplicar(
            DB::table('combinacion')
                ->join('articulo', 'articulo.id', '=', 'combinacion.articulo_id')
                ->select(['combinacion.id', 'combinacion.articulo_id', 'combinacion.codigo', 'combinacion.nombre', 'combinacion.foto', 'articulo.sku', 'articulo.descripcion'])
                ->orderBy('combinacion.id'),
            $modo
        )->get();

        $indice = CombinacionFotoIndiceVisualSupport::leer();
        $pendientes = [];
        $sinArchivo = 0;
        $yaIndexadas = 0;
        foreach ($filas as $f) {
            $nombre = ArticuloCombinacionFotoSupport::nombreEnDisco((string) $f->foto, (string) $f->sku, (string) $f->codigo);
            if ($nombre === null) {
                $sinArchivo++;
                continue;
            }
            $prev = $indice['items']['c'.$f->id] ?? null;
            if (! $force && is_array($prev) && ($prev['foto'] ?? '') === $nombre && is_array($prev['atributos'] ?? null)) {
                $yaIndexadas++;
                continue;
            }
            $pendientes[] = [$f, $nombre];
        }
        if ($limit !== null) {
            $pendientes = array_slice($pendientes, 0, $limit);
        }

        $n = count($pendientes);
        $this->info('Universo: '.CombinacionFotoUniversoSupport::etiqueta($modo));
        $this->line('Combinaciones: '.$filas->count().' | sin archivo: '.$sinArchivo.' | ya indexadas: '.$yaIndexadas.' | a procesar: '.$n);
        $this->line('Modelo: '.($estado['model'] ?? '?').' · 1 llamada por foto');
        $this->line('Tokens estimados: ~'.number_format($n * self::TOKENS_ENTRADA_POR_FOTO, 0, ',', '.').' de entrada y ~'
            .number_format($n * self::TOKENS_SALIDA_POR_FOTO, 0, ',', '.').' de salida');
        $this->line('Escribe solo el archivo '.CombinacionFotoIndiceVisualSupport::pathAbsoluto().' (no toca la base de datos).');

        if (! $ejecutar) {
            $this->warn('Dry-run: no se llamó a la API ni se escribió nada. Para procesar: --ejecutar');

            return self::SUCCESS;
        }
        if ($n === 0) {
            $this->info('Nada para procesar.');

            return self::SUCCESS;
        }

        $bar = $this->output->createProgressBar($n);
        $bar->start();
        $buffer = [];
        $ok = 0;
        $errores = 0;
        $flush = function () use (&$buffer) {
            if ($buffer === []) {
                return;
            }
            $nuevos = $buffer;
            CombinacionFotoIndiceVisualSupport::actualizar(static function (array $indice) use ($nuevos) {
                $indice['items'] = $nuevos + $indice['items'];

                return $indice;
            });
            $buffer = [];
        };

        foreach ($pendientes as [$f, $nombre]) {
            $bin = @file_get_contents(ArticuloCombinacionFotoSupport::rutaDesdeNombreEnDisco($nombre));
            $res = ['ok' => false, 'mensaje' => 'No se pudo leer el archivo.'];
            if ($bin !== false && $bin !== '') {
                for ($intento = 1; $intento <= 3; $intento++) {
                    $res = CombinacionFotoVisionSupport::describir($bin);
                    if (($res['ok'] ?? false) || ! str_contains((string) ($res['mensaje'] ?? ''), '429')) {
                        break;
                    }
                    sleep(20 * $intento);
                }
            }

            if ($res['ok'] ?? false) {
                $buffer['c'.$f->id] = [
                    'combinacion_id' => (int) $f->id,
                    'articulo_id' => (int) $f->articulo_id,
                    'sku' => (string) $f->sku,
                    'codigo' => (string) $f->codigo,
                    'nombre' => (string) $f->nombre,
                    'descripcion' => (string) $f->descripcion,
                    'foto' => $nombre,
                    'origen' => 'catalogo',
                    'creado_en' => now()->toDateTimeString(),
                    'atributos' => $res['atributos'],
                ];
                $ok++;
            } else {
                $errores++;
                if ($this->output->isVerbose()) {
                    $this->newLine();
                    $this->warn('id='.$f->id.' '.($res['mensaje'] ?? 'error'));
                }
            }

            if (count($buffer) >= 25) {
                $flush();
            }
            $bar->advance();
            if ($pausaMs > 0) {
                usleep($pausaMs * 1000);
            }
        }
        $flush();
        $bar->finish();
        $this->newLine(2);

        $resumen = CombinacionFotoIndiceVisualSupport::resumen();
        $this->info('Listo. Descriptas: '.$ok.' | errores: '.$errores);
        $this->line('Índice visual: '.$resumen['catalogo'].' fotos de catálogo + '.$resumen['referencias'].' referencias del local');

        return $ok === 0 && $errores > 0 ? self::FAILURE : self::SUCCESS;
    }
}
