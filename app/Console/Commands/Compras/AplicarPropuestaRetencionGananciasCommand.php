<?php

declare(strict_types=1);

namespace App\Console\Commands\Compras;

use App\Models\Compras\Proveedor;
use App\Services\Compras\ProveedorControlGananciasReporteService;
use App\Support\Compras\ProveedorControlGananciasReporteFiltros;
use App\Support\Compras\ProveedorRetencionGananciasCargaMasivaSupport;
use App\Support\Configuracion\ParametroSistemaSupport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Fase 3: impacto / aplicación de propuestas actividad ARCA → ABM retención ganancias.
 * Dry-run por defecto. Solo Activos salvo --estado=.
 */
class AplicarPropuestaRetencionGananciasCommand extends Command
{
    protected $signature = 'compras:aplicar-propuesta-retencion-ganancias
        {--estado=Activo : Estado de proveedores a incluir}
        {--empresa=0 : Empresa id (0 = todas / null)}
        {--limite=0 : Límite de proveedores (0 = todos)}
        {--sin-arca : No consulta ARCA (usa solo ABM; no aplica cambios útiles)}
        {--solo-discrepancias : Solo filas con discrepancia (default true en informe)}
        {--todas : Incluye filas sin discrepancia en el informe}
        {--ejecutar : Graba ABM (sin esto es dry-run)}';

    protected $description = 'Fase 3: dry-run / aplica propuestas de retención ganancias a proveedores (solo Activos por defecto).';

    public function handle(ProveedorControlGananciasReporteService $reporteService): int
    {
        @ini_set('memory_limit', '-1');
        @set_time_limit(0);

        $ejecutar = (bool) $this->option('ejecutar');
        $estado = trim((string) $this->option('estado'));
        $empresaId = (int) $this->option('empresa');
        $limite = (int) $this->option('limite');
        $consultarArca = ! (bool) $this->option('sin-arca');
        $soloDiscrepancias = (bool) $this->option('solo-discrepancias')
            || ! (bool) $this->option('todas');
        if ((bool) $this->option('todas')) {
            $soloDiscrepancias = false;
        }

        $flagMapeo = ParametroSistemaSupport::retencionGananciasMapeoActividadArcaHabilitado();
        if (! $flagMapeo) {
            $this->warn('Flag «Retención ganancias: mapear actividad ARCA» está APAGADO en Configuración general.');
            $this->warn('El mapeo se carga por instalación; tipificaciones (Factura A con leyenda) valen igual.');
        }
        if ($ejecutar && ! $flagMapeo) {
            $this->error('No se graba con el flag apagado. Prendelo en Configuración general y repetí con --ejecutar.');

            return self::FAILURE;
        }

        $filtros = array_merge(ProveedorControlGananciasReporteFiltros::defaults(), [
            'empresa_id' => $empresaId,
            'estado' => $estado,
            'segmento' => ProveedorControlGananciasReporteFiltros::SEGMENTO_TODOS,
            'limite' => $limite,
            'consultar_arca' => $consultarArca,
            'solo_discrepancias' => false, // evaluamos todos; filtramos al aplicar
        ]);

        $this->info(($ejecutar ? 'EJECUTAR' : 'DRY-RUN').' · estado='.($estado !== '' ? $estado : 'todos')
            .' · ARCA='.($consultarArca ? 'si' : 'no')
            .' · limite='.($limite > 0 ? $limite : 'todos'));

        $totalAbm = Proveedor::query()
            ->when($estado !== '', fn ($q) => $q->where('estado', $estado))
            ->when($empresaId > 0, function ($q) use ($empresaId) {
                $q->where(function ($qq) use ($empresaId) {
                    $qq->where('empresa_id', $empresaId)->orWhereNull('empresa_id');
                });
            })
            ->count();
        $this->line('Proveedores en universo ABM: '.$totalAbm);

        $resultado = $reporteService->generar($filtros, function (int $procesados, int $total): void {
            if ($procesados === 1 || $procesados % 50 === 0 || $procesados === $total) {
                $this->line("ARCA/evaluación {$procesados}/{$total}");
            }
        });

        $filas = $resultado['filas'] ?? [];
        $stats = [
            'evaluados' => (int) ($resultado['stats']['proveedores_evaluados'] ?? 0),
            'aplicables' => 0,
            'actualizados' => 0,
            'omitidos' => [],
        ];

        $detalle = [];
        foreach ($filas as $fila) {
            if ($soloDiscrepancias && empty($fila['discrepancia']) && empty($fila['retencion_factura_a_leyenda'])) {
                // Igual evaluar: puede haber tipificados sin discrepancia.
            }

            $row = ProveedorRetencionGananciasCargaMasivaSupport::aplicarFila($fila, $ejecutar);
            $detalle[] = $row;

            if ($row['aplica']) {
                $stats['aplicables']++;
                if (! empty($row['actualizado'])) {
                    $stats['actualizados']++;
                }
            } else {
                $motivo = (string) ($row['motivo'] ?? 'otro');
                $stats['omitidos'][$motivo] = ($stats['omitidos'][$motivo] ?? 0) + 1;
            }
        }

        $this->table(
            ['Métrica', 'Valor'],
            [
                ['Evaluados', $stats['evaluados']],
                ['Aplicables (cambiarían ABM)', $stats['aplicables']],
                ['Actualizados', $ejecutar ? $stats['actualizados'] : 0],
                ['Consultas ARCA nuevas', (int) ($resultado['stats']['consultas_arca'] ?? 0)],
            ]
        );

        if ($stats['omitidos'] !== []) {
            $this->line('Omitidos:');
            foreach ($stats['omitidos'] as $motivo => $cant) {
                $this->line("  - {$motivo}: {$cant}");
            }
        }

        $stamp = now()->format('Ymd_His');
        $path = "compras/retencion_ganancias_fase3_{$stamp}.json";
        Storage::disk('local')->put($path, json_encode([
            'ejecutar' => $ejecutar,
            'filtros' => $filtros,
            'stats' => $stats,
            'advertencias' => $resultado['advertencias'] ?? [],
            'detalle' => $detalle,
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $this->info('Detalle: storage/app/'.$path);

        if (! $ejecutar && $stats['aplicables'] > 0) {
            $this->warn('Dry-run OK. Para grabar: repetir con --ejecutar');
        }

        return self::SUCCESS;
    }
}
