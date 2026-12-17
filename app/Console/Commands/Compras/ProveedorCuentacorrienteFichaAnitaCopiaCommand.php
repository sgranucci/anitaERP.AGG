<?php

namespace App\Console\Commands\Compras;

use App\Services\Compras\ProveedorCuentacorrienteFichaAnitaCopiaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ProveedorCuentacorrienteFichaAnitaCopiaCommand extends Command
{
    protected $signature = 'proveedor-cuentacorriente:ficha-anita-copia
                            {--csv= : Ruta al CSV l-ctacte Anita}
                            {--empresa=1 : Empresa ERP}
                            {--proveedor= : Código(s) separados por coma (opcional)}
                            {--desde=2026-01-01 : Fecha desde}
                            {--hasta=2026-10-31 : Fecha hasta (Anita viejo)}
                            {--usuario-id=1 : usuario_id auditoría}
                            {--tipico : Solo tipico 310101000/310120000 (excl. Tierras/Galeno/Casino)}
                            {--solo-tra : Solo completa TRA (31/12) hasta igualar Anita; no borra ni alta otros tipos}
                            {--incluir-aplicaciones : Incluye APA/NCI Anita en la ficha (sin FK; no entran a deuda)}
                            {--revertir= : ID de lote a revertir}
                            {--dry-run : Analiza (default si no hay --ejecutar)}
                            {--ejecutar : Persiste CC (revertible por lote)}';

    protected $description = 'Copia sencilla ficha Anita→CC ERP (sin ESP). Omite lo ya existente. No toca deuda.';

    public function handle(ProveedorCuentacorrienteFichaAnitaCopiaService $service): int
    {
        $revertirId = (int) ($this->option('revertir') ?: 0);
        if ($revertirId > 0) {
            $out = $service->revertir($revertirId);
            $this->table(['Métrica', 'Valor'], [
                ['lote', $out['lote_id']],
                ['cc_borradas', $out['cc_borradas']],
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

        $soloTra = (bool) $this->option('solo-tra');
        $incluirAplicaciones = (bool) $this->option('incluir-aplicaciones');
        $this->line('CSV: '.$csv);
        $this->line(sprintf(
            'Empresa %d | %s → %s | %s | %s | %s | sin ESP',
            $empresaId,
            $desde,
            $hasta,
            $dryRun ? 'DRY-RUN' : 'EJECUTAR',
            $soloTra ? 'SOLO-TRA' : 'ficha completa',
            $incluirAplicaciones ? 'CON APA/NCI' : 'sin APA/NCI'
        ));

        $deudaAntes = $service->snapshotDeudaAbierta($empresaId);
        $this->line(sprintf(
            'Deuda abierta tipico ANTES: %s (%d movs)',
            number_format($deudaAntes['erp_deuda'], 2, ',', '.'),
            $deudaAntes['n_abiertas']
        ));

        $plan = $service->planificar($csv, $empresaId, $solo, $desde, $hasta, $soloTra, $incluirAplicaciones);
        $st = $plan['stats'];
        $filasTipo = [];
        foreach ($st['por_tipo'] as $tipo => $cant) {
            $filasTipo[] = [$tipo, $cant];
        }

        $this->table(['Métrica', 'Cantidad'], [
            ['Modo', $st['modo'] ?? 'solo_altas_sin_fk_deuda_intacta'],
            ['Proveedores CSV', $st['proveedores_csv']],
            ['Proveedores en plan', $st['proveedores_plan']],
            ['Movs CSV (rango)', $st['movs_csv']],
            ['Copias Anita a reemplazar', $st['cc_a_borrar'] ?? 0],
            ['A crear (sin FK)', $st['movs_a_crear']],
            ['  de los cuales TRA', $st['tra_a_crear']],
            ['  de los cuales APA/NCI', $st['aplicaciones_a_crear'] ?? 0],
            ['Omitidos: ya en ficha', $st['omitidos_ya_en_erp']],
            ['Omitidos: APA/NCI Anita', $st['omitidos_aplicacion_anita'] ?? 0],
            ['Omitidos: TRA con historial <31/12', $st['omitidos_tra_con_historial'] ?? 0],
            ['CC deuda abierta (intocables)', $st['cc_deuda_abierta_protegidas'] ?? 0],
            ['Sin proveedor ERP', $st['omitidos_sin_proveedor_erp']],
            ['Importe neto altas', number_format((float) $st['importe_neto_plan'], 2, ',', '.')],
        ]);
        if ($soloTra) {
            $this->comment('SOLO-TRA: TRA Anita completa al 31/12 solo sin CC previa. No borra. Si deuda cambia → rollback.');
        } elseif ($incluirAplicaciones) {
            $this->comment('FICHA COMPLETA + APA/NCI: espejo Anita en ficha sin FK. No toca deuda. Si deuda cambia → rollback.');
        } else {
            $this->comment('DEUDA INTACTA: no se borran nativos/FK. Solo altas sin FK + limpia copias Anita previas. Si deuda cambia → rollback.');
        }
        if ($filasTipo !== []) {
            $this->line('Altas por tipo:');
            $this->table(['Tipo', 'N'], $filasTipo);
        }

        $out = $service->ejecutar($plan, $usuarioId, $dryRun);
        if ($dryRun) {
            $this->comment('Dry-run: no se grabó. Para persistir: --ejecutar');
            if ($out['muestra'] !== []) {
                $this->table(
                    ['Prov', 'Fecha', 'Tipo', 'Nro', 'Total'],
                    array_map(static fn (array $r) => [
                        $r['codigo'], $r['fecha'], $r['tipo'], $r['nro'],
                        number_format((float) $r['total'], 2, ',', '.'),
                    ], $out['muestra'])
                );
            }

            return self::SUCCESS;
        }

        $this->info(sprintf(
            'Lote %s | CC creadas: %d | CC borradas (no deuda): %d',
            $out['lote_id'],
            $out['cc_creadas'],
            $out['cc_borradas'] ?? 0
        ));
        $this->line('Revertir altas: php artisan proveedor-cuentacorriente:ficha-anita-copia --revertir='.$out['lote_id']);
        $this->comment('Nota: el revertir solo borra las altas del lote; no restaura CC no-deuda borradas.');

        $deudaDespues = $service->snapshotDeudaAbierta($empresaId);
        $delta = $deudaDespues['erp_deuda'] - $deudaAntes['erp_deuda'];
        $this->line(sprintf(
            'Deuda tipico DESPUÉS: %s | delta=%s',
            number_format($deudaDespues['erp_deuda'], 2, ',', '.'),
            number_format($delta, 2, ',', '.')
        ));
        if (abs($delta) >= 1) {
            $this->error('La deuda abierta cambió. Revisar o revertir lote '.$out['lote_id']);

            return self::FAILURE;
        }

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
