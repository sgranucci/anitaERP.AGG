<?php

namespace App\Console\Commands\Compras;

use App\Services\Compras\ProveedorCuentacorrienteFichaAnitaHistorialService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ProveedorCuentacorrienteFichaAnitaHistorialCommand extends Command
{
    protected $signature = 'proveedor-cuentacorriente:ficha-anita-historial
                            {--csv= : Ruta al CSV l-ctacte Anita}
                            {--empresa=1 : Empresa ERP}
                            {--proveedor= : Código(s) separados por coma (opcional)}
                            {--desde=2026-01-01 : Fecha desde}
                            {--hasta=2026-12-31 : Fecha hasta}
                            {--usuario-id=1 : usuario_id auditoría}
                            {--tipico : Solo proveedores tipico (cuentas 310101000/310120000), excl. Tierras/Galeno/Casino}
                            {--incluir-aplicaciones : Incluye APA/NCI Anita (espejo 1:1 de la ficha)}
                            {--control-cortes : Solo control de saldos por fin de mes (no importa)}
                            {--revertir= : ID de lote a revertir}
                            {--dry-run : Analiza (default si no hay --ejecutar)}
                            {--ejecutar : Persiste CC marcadas con lote (revertible)}';

    protected $description = 'Importa historial de ficha Anita (CSV) a CC ERP sin tocar deuda abierta; revertible por lote';

    public function handle(ProveedorCuentacorrienteFichaAnitaHistorialService $service): int
    {
        $revertirId = (int) ($this->option('revertir') ?: 0);
        if ($revertirId > 0) {
            $this->warn("Revertir lote {$revertirId}: borra CC/apps creadas por ese lote.");
            $out = $service->revertir($revertirId);
            $this->table(['Métrica', 'Valor'], [
                ['lote', $out['lote_id']],
                ['cc_borradas', $out['cc_borradas']],
                ['apps_borradas', $out['apps_borradas']],
                ['ya_revertido', ! empty($out['ya_revertido']) ? 'sí' : 'no'],
            ]);

            return self::SUCCESS;
        }

        $csv = trim((string) ($this->option('csv') ?: ''));
        if ($csv === '') {
            $csv = '/home/sergio/tmp/l_ctacte-20265906_125923763050100.csv';
        }
        if (! is_readable($csv)) {
            $this->error('CSV no legible: '.$csv);

            return self::FAILURE;
        }

        $empresaId = max(1, (int) $this->option('empresa'));
        $desde = (string) $this->option('desde');
        $hasta = (string) $this->option('hasta');
        $usuarioId = max(1, (int) $this->option('usuario-id'));
        $ejecutar = (bool) $this->option('ejecutar');
        if ($ejecutar && (bool) $this->option('dry-run')) {
            $this->error('No combine --ejecutar con --dry-run.');

            return self::FAILURE;
        }
        $dryRun = ! $ejecutar;

        $solo = null;
        $provOpt = trim((string) ($this->option('proveedor') ?: ''));
        if ($provOpt !== '') {
            $solo = array_values(array_filter(array_map('trim', explode(',', $provOpt))));
        } elseif ((bool) $this->option('tipico')) {
            $solo = $this->codigosTipico();
            $this->line('Filtro tipico: '.count($solo).' proveedores');
        }

        $incluirAplicaciones = (bool) $this->option('incluir-aplicaciones');
        $this->line('CSV: '.$csv);
        $this->line(sprintf(
            'Empresa %d | %s → %s | %s | %s',
            $empresaId,
            $desde,
            $hasta,
            $dryRun ? 'DRY-RUN' : 'EJECUTAR',
            $incluirAplicaciones ? 'CON APA/NCI' : 'sin APA/NCI'
        ));

        $deudaAntes = $service->snapshotDeudaAbierta($empresaId);
        $this->line(sprintf(
            'Deuda abierta tipico ANTES: %s (%d movs)',
            number_format($deudaAntes['erp_deuda'], 2, ',', '.'),
            $deudaAntes['n_abiertas']
        ));

        $plan = $service->planificar($csv, $empresaId, $solo, $desde, $hasta, $incluirAplicaciones);
        $st = $plan['stats'];
        $this->table(['Métrica', 'Cantidad'], [
            ['Proveedores CSV', $st['proveedores_csv']],
            ['Proveedores con plan', $st['proveedores_plan']],
            ['Movs CSV', $st['movs_csv']],
            ['Offset apertura (TRA−ERP prev)', $st['offset_apertura'] ?? 0],
            ['Espejos CC ERP del rango', $st['espejos_erp'] ?? 0],
            ['Movs Anita a crear', $st['movs_a_crear']],
            ['  de los cuales APA/NCI', $st['aplicaciones_a_crear'] ?? 0],
            ['Omitidos APA/NCI', $st['omitidos_aplicacion'] ?? 0],
            ['Sin proveedor ERP', $st['omitidos_sin_proveedor_erp']],
            ['Sin deuda (000000)', $st['omitidos_sin_deuda']],
            ['Fuera de rango', $st['omitidos_fuera_rango']],
            ['Importe neto plan', number_format((float) $st['importe_neto_plan'], 2, ',', '.')],
        ]);
        $this->comment('TRA (offset) + espejo nativos/copias del rango + alta Anita. Sin FK → deuda intacta.');

        $cortes = [];
        for ($m = 1; $m <= 12; $m++) {
            $cortes[] = sprintf('%s-%02d-%s', substr($desde, 0, 4), $m, $m === 12 ? '11' : cal_days_in_month(CAL_GREGORIAN, $m, (int) substr($desde, 0, 4)));
        }
        // diciembre: usar hasta del plan si es anterior
        $cortes[11] = min($cortes[11], $hasta);

        $ctrlAntes = $service->controlarCortes($plan, $cortes, false);
        $ctrlSim = $service->controlarCortes($plan, $cortes, true);
        $this->line(sprintf(
            'Cortes mes (actual): OK=%d GAP=%d sum|d|=%s',
            $ctrlAntes['resumen']['ok'],
            $ctrlAntes['resumen']['descuadres'],
            number_format((float) $ctrlAntes['resumen']['sum_abs'], 2, ',', '.')
        ));
        $this->line(sprintf(
            'Cortes mes (simulado post-import): OK=%d GAP=%d sum|d|=%s',
            $ctrlSim['resumen']['ok'],
            $ctrlSim['resumen']['descuadres'],
            number_format((float) $ctrlSim['resumen']['sum_abs'], 2, ',', '.')
        ));

        if ($ctrlSim['descuadres'] !== []) {
            $this->warn('Top descuadres simulados:');
            $this->table(
                ['Prov', 'Nombre', 'Corte', 'Anita', 'ERP+plan', 'Diff'],
                array_map(static fn (array $r) => [
                    $r['codigo'],
                    mb_substr($r['nombre'], 0, 28),
                    $r['corte'],
                    number_format($r['anita'], 2, ',', '.'),
                    number_format($r['erp'], 2, ',', '.'),
                    number_format($r['diff'], 2, ',', '.'),
                ], array_slice($ctrlSim['descuadres'], 0, 25))
            );
        }

        if ((bool) $this->option('control-cortes')) {
            $this->comment('Solo control: no se importó nada.');

            return self::SUCCESS;
        }

        $out = $service->ejecutar($plan, $usuarioId, $dryRun);
        if ($dryRun) {
            $this->comment('Dry-run: no se grabó nada. Para persistir: --ejecutar (queda lote revertible).');
            if ($out['muestra'] !== []) {
                $this->line('Muestra plan:');
                $this->table(
                    ['Prov', 'Kind', 'Fecha', 'Tipo', 'Nro', 'Total'],
                    array_map(static fn (array $r) => [
                        $r['codigo'], $r['kind'], $r['fecha'], $r['tipo'], $r['nro'],
                        number_format((float) $r['total'], 2, ',', '.'),
                    ], $out['muestra'])
                );
            }

            return self::SUCCESS;
        }

        $this->info('Lote creado: '.$out['lote_id'].' | CC creadas: '.$out['cc_creadas']);
        $this->line('Revertir: php artisan proveedor-cuentacorriente:ficha-anita-historial --revertir='.$out['lote_id']);

        $deudaDespues = $service->snapshotDeudaAbierta($empresaId);
        $this->line(sprintf(
            'Deuda abierta tipico DESPUÉS: %s (%d movs) | delta=%s',
            number_format($deudaDespues['erp_deuda'], 2, ',', '.'),
            $deudaDespues['n_abiertas'],
            number_format($deudaDespues['erp_deuda'] - $deudaAntes['erp_deuda'], 2, ',', '.')
        ));
        if (abs($deudaDespues['erp_deuda'] - $deudaAntes['erp_deuda']) >= 1) {
            $this->error('La deuda abierta cambió. Revisar o revertir el lote '.$out['lote_id']);
        }

        $ctrlPost = $service->controlarCortes($plan, $cortes, false);
        $this->line(sprintf(
            'Cortes mes (post): OK=%d GAP=%d sum|d|=%s',
            $ctrlPost['resumen']['ok'],
            $ctrlPost['resumen']['descuadres'],
            number_format((float) $ctrlPost['resumen']['sum_abs'], 2, ',', '.')
        ));

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function codigosTipico(): array
    {
        $cuentas = DB::table('cuentacontable')->whereIn('codigo', ['310101000', '310120000'])->pluck('id');

        return DB::table('proveedor')->whereNull('deleted_at')
            ->where(function ($q) use ($cuentas) {
                $q->whereIn('cuentacontable_id', $cuentas)->orWhereIn('cuentacontableme_id', $cuentas);
            })
            ->whereNotIn('codigo', ['1821', '3022', '599', '0', '000000'])
            ->pluck('codigo')
            ->map(static fn ($c) => (string) $c)
            ->all();
    }
}
