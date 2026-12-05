<?php

namespace App\Console\Commands;

use App\Support\Stock\ArticuloCombinacionFotoSupport;
use App\Support\Stock\CombinacionFotoUniversoSupport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class StockCombinacionFotosFaltantesCommand extends Command
{
    protected $signature = 'stock:combinacion-fotos-faltantes
                            {--universo= : local_o_stock (default) | activas | todas}
                            {--csv : Además deja el listado en storage/app/stock/combinacion_fotos_faltantes.csv}
                            {--top=40 : Cuántas filas mostrar en pantalla}';

    protected $description = 'Lista combinaciones sin foto en disco (solo lectura), ordenadas por stock';

    public function handle(): int
    {
        $modo = CombinacionFotoUniversoSupport::modo($this->option('universo') ?: null);

        $stock = DB::table('articulo_saldo_deposito')
            ->where('cantidad', '>', 0)
            ->groupBy('articulo_id')
            ->selectRaw('articulo_id, SUM(cantidad) as total')
            ->pluck('total', 'articulo_id');

        $filas = CombinacionFotoUniversoSupport::aplicar(
            DB::table('combinacion')
                ->join('articulo', 'articulo.id', '=', 'combinacion.articulo_id')
                ->select([
                    'combinacion.id', 'combinacion.articulo_id', 'combinacion.codigo', 'combinacion.nombre',
                    'combinacion.foto', 'combinacion.estado_local', 'articulo.sku', 'articulo.descripcion',
                ]),
            $modo
        )->get();

        $faltan = [];
        $conFoto = 0;
        foreach ($filas as $f) {
            if (ArticuloCombinacionFotoSupport::nombreEnDisco((string) $f->foto, (string) $f->sku, (string) $f->codigo) !== null) {
                $conFoto++;
                continue;
            }
            $faltan[] = [
                'combinacion_id' => (int) $f->id,
                'sku' => (string) $f->sku,
                'codigo' => (string) $f->codigo,
                'descripcion' => (string) $f->descripcion,
                'nombre' => (string) $f->nombre,
                'foto_cargada' => strtoupper(trim((string) $f->foto)) === 'NULL' ? '' : trim((string) $f->foto),
                'local' => (string) $f->estado_local,
                'stock' => (float) ($stock[$f->articulo_id] ?? 0),
            ];
        }
        usort($faltan, static fn ($a, $b) => $b['stock'] <=> $a['stock']);

        $this->info('Universo: '.CombinacionFotoUniversoSupport::etiqueta($modo));
        $this->line('Combinaciones: '.$filas->count().' | con foto: '.$conFoto.' | sin foto: '.count($faltan));
        $this->line('Sin foto pero con nombre de archivo cargado: '.count(array_filter($faltan, static fn ($r) => $r['foto_cargada'] !== '')));

        $top = max(1, (int) $this->option('top'));
        $this->table(
            ['SKU', 'Comb.', 'Descripción', 'Combinación', 'Archivo esperado', 'Local', 'Stock art.'],
            array_map(static fn ($r) => [
                $r['sku'], $r['codigo'], mb_substr($r['descripcion'], 0, 34), mb_substr($r['nombre'], 0, 24),
                $r['foto_cargada'] !== '' ? $r['foto_cargada'] : '-', $r['local'], number_format($r['stock'], 0, ',', '.'),
            ], array_slice($faltan, 0, $top))
        );

        if ($this->option('csv')) {
            $path = storage_path('app/stock/combinacion_fotos_faltantes.csv');
            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0775, true);
            }
            $fh = fopen($path, 'w');
            fwrite($fh, "\xEF\xBB\xBF");
            fputcsv($fh, ['combinacion_id', 'sku', 'codigo', 'descripcion', 'nombre', 'archivo_esperado', 'estado_local', 'stock_articulo'], ';');
            foreach ($faltan as $r) {
                fputcsv($fh, [
                    $r['combinacion_id'], $r['sku'], $r['codigo'], $r['descripcion'], $r['nombre'],
                    $r['foto_cargada'], $r['local'], $r['stock'],
                ], ';');
            }
            fclose($fh);
            $this->info('CSV: '.$path);
        }

        return self::SUCCESS;
    }
}
