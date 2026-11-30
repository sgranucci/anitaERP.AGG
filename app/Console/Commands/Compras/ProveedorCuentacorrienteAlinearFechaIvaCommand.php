<?php

namespace App\Console\Commands\Compras;

use App\Support\Contable\PeriodoContableCierreSupport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Alinea proveedor_cuentacorriente.fecha con comprobante_proveedor.fechaiva.
 *
 * La fecha de IVA es la fecha contable (misma del asiento y de promov.prov_fecha en Anita);
 * la fecha impresa (fechacomprobante) solo define el libro IVA compras. Las CC importadas de Anita
 * quedaron con la fecha impresa y la deuda "a fecha" no cierra contra la contabilidad.
 *
 * Alcance: filas de la factura/NC/ND (comprobante_proveedor_id informado y SIN pagoproveedor_id).
 * No toca filas de pagos ni aplicaciones (llevan la fecha del pago/aplicación).
 * Solo escribe proveedor_cuentacorriente.fecha: no toca asientos ni Anita (Anita ya tiene la fecha de IVA).
 * Dry-run por defecto; --ejecutar persiste y deja un CSV de respaldo para --revertir.
 */
class ProveedorCuentacorrienteAlinearFechaIvaCommand extends Command
{
    protected $signature = 'compras:alinear-fecha-cc-con-iva
        {--proveedor= : ID de proveedor ERP (opcional)}
        {--empresa= : ID de empresa ERP (opcional)}
        {--desde= : Fecha ISO mínima de la fecha IVA (opcional)}
        {--hasta= : Fecha ISO máxima de la fecha IVA (opcional)}
        {--muestra=15 : Filas de muestra en pantalla}
        {--ejecutar : Persiste. Sin este flag es dry-run}
        {--revertir= : Ruta de un CSV de respaldo generado por este comando: restaura fecha_anterior}';

    protected $description = 'Alinea la fecha de la CC de proveedores (facturas/NC/ND) con la fecha de IVA/contable (dry-run por defecto)';

    public function handle(): int
    {
        $revertir = trim((string) $this->option('revertir'));
        if ($revertir !== '') {
            return $this->revertir($revertir);
        }

        $ejecutar = (bool) $this->option('ejecutar');

        $query = DB::table('proveedor_cuentacorriente as cc')
            ->join('comprobante_proveedor as c', 'c.id', '=', 'cc.comprobante_proveedor_id')
            ->whereNull('cc.pagoproveedor_id')
            ->whereNotNull('c.fechaiva')
            ->whereColumn('cc.fecha', '<>', 'c.fechaiva');

        if ($this->option('proveedor') !== null && $this->option('proveedor') !== '') {
            $query->where('cc.proveedor_id', (int) $this->option('proveedor'));
        }
        if ($this->option('empresa') !== null && $this->option('empresa') !== '') {
            $query->where('cc.empresa_id', (int) $this->option('empresa'));
        }
        if ($this->option('desde')) {
            $query->where('c.fechaiva', '>=', (string) $this->option('desde'));
        }
        if ($this->option('hasta')) {
            $query->where('c.fechaiva', '<=', (string) $this->option('hasta'));
        }

        $filas = $query
            ->orderBy('cc.id')
            ->get([
                'cc.id',
                'cc.proveedor_id',
                'cc.empresa_id',
                'cc.fecha as fecha_anterior',
                'c.fechaiva as fecha_nueva',
                'c.fechacomprobante',
                'c.origen_entrada',
                'cc.total',
            ]);

        $this->line($ejecutar ? 'EJECUTAR' : 'DRY-RUN');
        $this->line('CC a alinear: '.$filas->count());
        if ($filas->isEmpty()) {
            return self::SUCCESS;
        }

        $ids = $filas->pluck('id')->all();
        $nuevaPorId = $filas->pluck('fecha_nueva', 'id')->all();

        // Aplicaciones de esa CC con fecha anterior a la nueva fecha contable (deuda "negativa" en el tiempo).
        $appsAnteriores = 0;
        $ccConAppAnterior = [];
        foreach (array_chunk($ids, 2000) as $lote) {
            $apps = DB::table('proveedor_cuentacorriente_aplicacion')
                ->whereIn('proveedor_cuentacorriente_id', $lote)
                ->get(['proveedor_cuentacorriente_id', 'fecha']);
            foreach ($apps as $a) {
                $nueva = (string) ($nuevaPorId[$a->proveedor_cuentacorriente_id] ?? '');
                if ($nueva !== '' && substr((string) $a->fecha, 0, 10) < $nueva) {
                    $appsAnteriores++;
                    $ccConAppAnterior[$a->proveedor_cuentacorriente_id] = true;
                }
            }
        }

        // Cambios de mes (afectan los cortes de deuda) y fecha nueva en período cerrado (informativo).
        $cambiaMes = 0;
        $enCerrado = 0;
        $cierres = [];
        foreach ($filas as $f) {
            if (substr((string) $f->fecha_anterior, 0, 7) !== substr((string) $f->fecha_nueva, 0, 7)) {
                $cambiaMes++;
            }
            $emp = (int) $f->empresa_id;
            if (! array_key_exists($emp, $cierres)) {
                $cierres[$emp] = PeriodoContableCierreSupport::fechaCierreVigente($emp, PeriodoContableCierreSupport::ALCANCE_GENERAL)
                    ?->format('Y-m-d');
            }
            if ($cierres[$emp] !== null && (string) $f->fecha_nueva <= $cierres[$emp]) {
                $enCerrado++;
            }
        }

        $this->table(['Origen', 'Cantidad'], $filas->groupBy('origen_entrada')->map(fn ($g, $k) => [$k ?: '(sin)', $g->count()])->values()->all());
        $this->table(['Métrica', 'Cantidad'], [
            ['Cambian de mes (afectan cortes de deuda)', $cambiaMes],
            ['Fecha nueva en período contable cerrado (informativo; solo cambia la CC, no el asiento)', $enCerrado],
            ['Aplicaciones con fecha anterior a la nueva fecha de CC', $appsAnteriores.' en '.count($ccConAppAnterior).' CC'],
        ]);

        $muestra = max(0, (int) $this->option('muestra'));
        if ($muestra > 0) {
            $this->line('Muestra:');
            $this->table(
                ['CC', 'Prov', 'Emp', 'Fecha CC hoy', 'Fecha IVA (nueva)', 'Fecha impresa', 'Total', 'Origen'],
                $filas->take($muestra)->map(fn ($f) => [
                    $f->id, $f->proveedor_id, $f->empresa_id,
                    substr((string) $f->fecha_anterior, 0, 10), substr((string) $f->fecha_nueva, 0, 10),
                    substr((string) $f->fechacomprobante, 0, 10),
                    number_format((float) $f->total, 2, ',', '.'), $f->origen_entrada,
                ])->all(),
            );
        }

        if (! $ejecutar) {
            $this->warn('Dry-run: no se modificó nada. Use --ejecutar para persistir.');

            return self::SUCCESS;
        }

        $dir = storage_path('app/backups_fecha_cc');
        File::ensureDirectoryExists($dir);
        $ruta = $dir.'/fecha_cc_'.date('Ymd_His').'.csv';
        $fh = fopen($ruta, 'w');
        fputcsv($fh, ['id', 'fecha_anterior', 'fecha_nueva']);
        foreach ($filas as $f) {
            fputcsv($fh, [$f->id, substr((string) $f->fecha_anterior, 0, 10), substr((string) $f->fecha_nueva, 0, 10)]);
        }
        fclose($fh);
        $this->info('Respaldo: '.$ruta);

        $actualizadas = 0;
        DB::transaction(function () use ($filas, &$actualizadas): void {
            foreach ($filas->chunk(500) as $lote) {
                foreach ($lote as $f) {
                    // Update directo: solo la fecha; sin observers ni updated_at.
                    $actualizadas += DB::table('proveedor_cuentacorriente')
                        ->where('id', $f->id)
                        ->update(['fecha' => substr((string) $f->fecha_nueva, 0, 10)]);
                }
            }
        });
        $this->info("CC actualizadas: {$actualizadas}");
        $this->line('Revertir: php artisan compras:alinear-fecha-cc-con-iva --revertir='.$ruta.' --ejecutar');

        return self::SUCCESS;
    }

    private function revertir(string $ruta): int
    {
        if (! is_file($ruta)) {
            $this->error('No existe el archivo: '.$ruta);

            return self::FAILURE;
        }
        $ejecutar = (bool) $this->option('ejecutar');
        $fh = fopen($ruta, 'r');
        $cab = fgetcsv($fh);
        if ($cab !== ['id', 'fecha_anterior', 'fecha_nueva']) {
            fclose($fh);
            $this->error('Formato de CSV inesperado.');

            return self::FAILURE;
        }
        $pares = [];
        while (($r = fgetcsv($fh)) !== false) {
            $pares[] = ['id' => (int) $r[0], 'anterior' => $r[1], 'nueva' => $r[2]];
        }
        fclose($fh);

        $this->line(($ejecutar ? 'REVERTIR' : 'DRY-RUN revertir').': '.count($pares).' CC');
        if (! $ejecutar) {
            $this->warn('Dry-run: use --ejecutar para restaurar.');

            return self::SUCCESS;
        }

        $n = 0;
        DB::transaction(function () use ($pares, &$n): void {
            foreach ($pares as $p) {
                // Solo si sigue con la fecha que dejó este comando.
                $n += DB::table('proveedor_cuentacorriente')
                    ->where('id', $p['id'])
                    ->whereDate('fecha', $p['nueva'])
                    ->update(['fecha' => $p['anterior']]);
            }
        });
        $this->info("CC restauradas: {$n}");

        return self::SUCCESS;
    }
}
