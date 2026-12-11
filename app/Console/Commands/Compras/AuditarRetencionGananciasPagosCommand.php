<?php

declare(strict_types=1);

namespace App\Console\Commands\Compras;

use App\Exports\Compras\AuditoriaRetencionGananciasPagosExport;
use App\Models\Compras\Pagoproveedor;
use App\Models\Compras\Pagoproveedor_Retencion;
use App\Models\Compras\Proveedor;
use App\Services\Compras\RetencionesPagoCalculator;
use App\Services\Compras\RetencionesPagoContextoBuilder;
use App\Support\Compras\PagoproveedorImputacionApSupport;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Solo lectura: recalcula Ganancias de las OP sin retención G grabada y lista
 * las que hoy darían retención (régimen y acumulado vigentes).
 *
 * El faltante del mes por proveedor/empresa es el de la última OP sin retención:
 * el método acumulativo ya arrastra lo no retenido en las anteriores.
 */
class AuditarRetencionGananciasPagosCommand extends Command
{
    protected $signature = 'compras:auditar-retencion-ganancias-pagos
        {--desde= : Fecha desde (Y-m-d). Default: inicio del mes actual}
        {--hasta= : Fecha hasta (Y-m-d). Default: hoy}
        {--empresa=* : Empresa id (repetible; vacío = todas)}
        {--excel : Graba el detalle (.xlsx) en storage/app/compras/}';

    protected $description = 'Lista OP sin retención de ganancias que según el cálculo vigente debían retener (no modifica nada).';

    public function handle(RetencionesPagoContextoBuilder $builder, RetencionesPagoCalculator $calculator): int
    {
        @set_time_limit(0);

        $desde = Carbon::parse((string) ($this->option('desde') ?: now()->startOfMonth()->toDateString()))->toDateString();
        $hasta = Carbon::parse((string) ($this->option('hasta') ?: now()->toDateString()))->toDateString();
        $empresas = array_values(array_filter(array_map('intval', (array) $this->option('empresa'))));

        $pagos = Pagoproveedor::query()
            ->whereBetween('fecha', [$desde, $hasta])
            ->whereIn('tipocomprobante', ['OPP', 'OPA'])
            ->whereNotIn('estado', [...PagoproveedorImputacionApSupport::ESTADOS_ANULADOS, 'ANULADA', 'PRE CARGA'])
            ->whereNotExists(function ($q) {
                $q->selectRaw('1')
                    ->from('pagoproveedor_retencion as r')
                    ->whereColumn('r.pagoproveedor_id', 'pagoproveedor.id')
                    ->where('r.tiporetencion', Pagoproveedor_Retencion::TIPO_GANANCIAS)
                    ->where('r.importe', '>', 0);
            })
            ->when($empresas !== [], fn ($q) => $q->whereIn('empresa_id', $empresas))
            ->with(['pagoproveedor_comprobantes', 'empresas:id,nombre'])
            ->orderBy('fecha')
            ->orderBy('id')
            ->get();

        $this->info("OP sin retención de ganancias entre {$desde} y {$hasta}: ".$pagos->count());

        $proveedores = Proveedor::query()
            ->with(['condicionivas', 'condicionIIBBs'])
            ->whereIn('id', $pagos->pluck('proveedor_id')->unique()->filter())
            ->get()
            ->keyBy('id');

        $filas = [];
        $ultimoPorGrupo = [];
        foreach ($pagos as $pago) {
            $proveedor = $proveedores->get((int) $pago->proveedor_id);
            if ($proveedor === null) {
                continue;
            }

            $aplicaciones = [];
            foreach ($pago->pagoproveedor_comprobantes as $pc) {
                if ((int) $pc->proveedor_cuentacorriente_id <= 0) {
                    continue;
                }
                $aplicaciones[] = [
                    'proveedor_cuentacorriente_id' => (int) $pc->proveedor_cuentacorriente_id,
                    'montoaplicado' => (float) $pc->montoaplicado,
                    'cotizacion_aplicada' => (float) $pc->cotizacion_aplicada,
                    'moneda_id' => $pc->moneda_id ? (int) $pc->moneda_id : null,
                ];
            }

            try {
                $ctx = $builder->armarInput(
                    proveedor: $proveedor,
                    aplicaciones: $aplicaciones,
                    fecha: $pago->fecha?->format('Y-m-d'),
                    empresaId: (int) $pago->empresa_id ?: null,
                    monedaPagoId: (int) ($pago->moneda_id ?: 1),
                    cotizacionPago: (float) ($pago->cotizacion ?: 0) ?: null,
                    excluirPagoproveedorId: (int) $pago->id,
                    importeNetoFallback: $pago->retencion_activa
                        ? (float) $pago->retencion_neto_gravado
                        : (float) $pago->monto,
                    importeIvaFallback: $pago->retencion_activa ? (float) $pago->retencion_importe_iva : 0.0,
                    iibbSobreNetoInformado: (bool) $pago->retencion_activa,
                );
                $ganancias = $calculator->calcular($ctx['input'])->ganancias;
            } catch (\Throwable $e) {
                $this->warn("OP {$pago->numerotransaccion} (id {$pago->id}): {$e->getMessage()}");

                continue;
            }

            if (! $ganancias->aplica || $ganancias->importeRetencion <= 0) {
                continue;
            }

            $grupo = $pago->empresa_id.'|'.$pago->proveedor_id.'|'.$pago->fecha?->format('Y-m');
            $filas[] = [
                'grupo' => $grupo,
                'empresa' => (string) optional($pago->empresas)->nombre,
                'op' => $pago->etiquetaComprobante(),
                'fecha' => $pago->fecha?->format('d/m/Y'),
                'codigo' => (string) $proveedor->codigo,
                'cuit' => (string) $proveedor->nroinscripcion,
                'proveedor' => (string) $proveedor->nombre,
                'neto_periodo' => (float) $ganancias->baseCalculo,
                'retencion' => (float) $ganancias->importeRetencion,
                'regimen' => trim((string) ($ganancias->detalle['codigo'] ?? '')),
                'origen' => (string) ($ganancias->detalle['regimen_origen'] ?? ''),
                // El recálculo usa el ABM de hoy: si cambió después de la OP, revisar a mano.
                'abm_posterior' => $proveedor->updated_at !== null && $pago->created_at !== null
                    && $proveedor->updated_at->gt($pago->created_at) ? 'SI' : '',
            ];
            $ultimoPorGrupo[$grupo] = count($filas) - 1;
        }

        if ($filas === []) {
            $this->info('Sin diferencias.');

            return self::SUCCESS;
        }

        $faltanteTotal = 0.0;
        foreach ($filas as $i => $fila) {
            $esUltima = ($ultimoPorGrupo[$fila['grupo']] ?? null) === $i;
            $filas[$i]['faltante_mes'] = $esUltima ? $fila['retencion'] : null;
            if ($esUltima) {
                $faltanteTotal += $fila['retencion'];
            }
        }

        $this->table(
            ['Empresa', 'OP', 'Fecha', 'Cód.', 'CUIT', 'Proveedor', 'Neto período', 'Retención', 'Faltante mes', 'Rég.', 'Origen', 'ABM posterior'],
            array_map(fn (array $f) => [
                $f['empresa'],
                $f['op'],
                $f['fecha'],
                $f['codigo'],
                $f['cuit'],
                mb_substr($f['proveedor'], 0, 30),
                number_format($f['neto_periodo'], 2, ',', '.'),
                number_format($f['retencion'], 2, ',', '.'),
                $f['faltante_mes'] !== null ? number_format($f['faltante_mes'], 2, ',', '.') : '',
                $f['regimen'],
                $f['origen'],
                $f['abm_posterior'],
            ], $filas),
        );
        $this->info('Proveedores/mes con faltante: '.count($ultimoPorGrupo)
            .' · Faltante estimado total: '.number_format($faltanteTotal, 2, ',', '.'));

        if ((bool) $this->option('excel')) {
            $path = 'compras/auditoria_retencion_ganancias_'.now()->format('Ymd_His').'.xlsx';
            Excel::store(new AuditoriaRetencionGananciasPagosExport($filas), $path);
            $this->info('Excel: '.Storage::path($path));
        }

        return self::SUCCESS;
    }
}
