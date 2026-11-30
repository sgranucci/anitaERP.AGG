<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Configuracion\SircipPercepcionService;
use App\Support\Configuracion\Sircip\SircipVigenciaSupport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Modo sombra del motor SIRCIP: recalcula, solo lectura, la percepción de facturas ya emitidas
 * y la compara con lo que se cobró. No modifica ningún dato.
 *
 * Ignora la fecha de vigencia y los tildes SIRCIP a propósito: sirve para probar el motor sobre
 * facturas anteriores. Sí exige que la empresa sea agente de percepción en la jurisdicción.
 */
final class SimularPercepcionSircip extends Command
{
    protected $signature = 'sircip:simular
        {--desde= : Fecha inicial Y-m-d (default: 90 días atrás)}
        {--hasta= : Fecha final Y-m-d (default: hoy)}
        {--empresa=1 : Empresa ERP}
        {--jurisdiccion=911 : Jurisdicción a simular (la empresa debe ser agente de percepción ahí)}
        {--periodo= : Período de padrón aaaamm a usar (default: el último cargado)}
        {--detalle : Lista cada comprobante}';

    protected $description = 'Simula (solo lectura) la percepción SIRCIP sobre facturas emitidas y la compara con lo cobrado';

    private const CODIGOS_DEBITO = ['001', '201', '002', '202'];

    public function handle(SircipPercepcionService $motor): int
    {
        $desde = (string) ($this->option('desde') ?: now()->subDays(90)->toDateString());
        $hasta = (string) ($this->option('hasta') ?: now()->toDateString());
        $empresaId = (int) $this->option('empresa');
        $periodoForzado = trim((string) $this->option('periodo'));
        if ($periodoForzado === '') {
            // Facturas anteriores a la vigencia: se prueban con el último padrón cargado.
            $cargados = array_keys(SircipVigenciaSupport::periodosCargados());
            $periodoForzado = $cargados !== [] ? (string) end($cargados) : '';
        }

        $jurisdicciones = $this->jurisdiccionesDeLaEmpresa($empresaId, (int) $this->option('jurisdiccion'));
        if ($jurisdicciones === []) {
            $this->error('La empresa '.$empresaId.' no es agente de percepción en la jurisdicción '.$this->option('jurisdiccion').' (Configuración general → Agentes IIBB).');

            return self::FAILURE;
        }
        $this->info('Empresa '.$empresaId.' · '.$desde.' a '.$hasta.' · jurisdicción: '.implode(', ', $jurisdicciones));
        if (! SircipVigenciaSupport::hayPadronCargado()) {
            $this->error('No hay padrón SIRCIP cargado.');

            return self::FAILURE;
        }

        $ventas = DB::table('venta as v')
            ->join('tipotransaccion as tt', 'tt.id', '=', 'v.tipotransaccion_id')
            ->join('puntoventa as pv', 'pv.id', '=', 'v.puntoventa_id')
            ->join('provincia as pr', 'pr.id', '=', 'v.provincia_id')
            ->where('pv.empresa_id', $empresaId)
            ->whereBetween('v.fecha', [$desde.' 00:00:00', $hasta.' 23:59:59'])
            ->whereIn('tt.codigo', self::CODIGOS_DEBITO)
            ->whereIn('pr.jurisdiccion', array_map('strval', $jurisdicciones))
            ->orderBy('v.id')
            ->get(['v.id', 'v.fecha', 'v.nroinscripcion', 'v.provincia_id', 'v.total', 'v.numerocomprobante', 'tt.abreviatura', 'pr.nombre as provincia']);

        $tot = ['comprobantes' => 0, 'no_aplica' => 0, 'cobrado' => 0.0, 'sircip' => 0.0, 'tipos' => []];
        $filas = [];
        foreach ($ventas as $v) {
            $fecha = substr((string) $v->fecha, 0, 10);
            $base = (float) DB::table('venta_impuesto')
                ->where('venta_id', $v->id)
                ->where('concepto', 'like', 'Gravado%')
                ->sum('importe');
            $cobrado = (float) DB::table('venta_impuesto')
                ->where('venta_id', $v->id)
                ->where('provincia_id', $v->provincia_id)
                ->where('concepto', 'like', 'Perc.%')
                ->sum('importe');

            $res = $motor->evaluar($empresaId, $periodoForzado !== '' ? $periodoForzado.'01' : $fecha, (string) $v->nroinscripcion, (int) $v->provincia_id, $base, true);
            $tot['comprobantes']++;
            if (! $res['aplica']) {
                $tot['no_aplica']++;
                $filas[] = [$v->id, $fecha, $v->abreviatura, $v->nroinscripcion, number_format($base, 2, ',', '.'), number_format($cobrado, 2, ',', '.'), '— '.$res['motivo'], '', ''];

                continue;
            }
            $sircip = 0.0;
            $tipos = [];
            foreach ($res['registros'] as $r) {
                $sircip += (float) $r['importe'];
                $tipos[] = $r['tipo_registro'].':'.($r['alicuota_letra'] ?? '-').' '.rtrim(rtrim(number_format((float) $r['alicuota'], 4, '.', ''), '0'), '.').'%';
                $tot['tipos'][$r['tipo_registro']] = ($tot['tipos'][$r['tipo_registro']] ?? 0) + 1;
            }
            $tot['cobrado'] += $cobrado;
            $tot['sircip'] += $sircip;
            $filas[] = [$v->id, $fecha, $v->abreviatura, $v->nroinscripcion, number_format($base, 2, ',', '.'), number_format($cobrado, 2, ',', '.'), implode(' + ', $tipos), number_format($sircip, 2, ',', '.'), number_format($sircip - $cobrado, 2, ',', '.')];
        }

        if ($this->option('detalle')) {
            $this->table(['venta', 'fecha', 'tipo', 'CUIT', 'base', 'cobrado', 'SIRCIP', 'simulado', 'dif.'], $filas);
        }

        $this->newLine();
        $this->info('Comprobantes a las jurisdicciones SIRCIP: '.$tot['comprobantes'].' · fuera del alcance del motor: '.$tot['no_aplica']);
        ksort($tot['tipos']);
        $this->line('Registros por tipo: '.json_encode($tot['tipos']));
        $this->line('Cobrado hoy (Perc. de la provincia): $ '.number_format($tot['cobrado'], 2, ',', '.'));
        $this->line('Con SIRCIP:                          $ '.number_format($tot['sircip'], 2, ',', '.'));
        $this->line('Diferencia:                          $ '.number_format($tot['sircip'] - $tot['cobrado'], 2, ',', '.'));
        $this->comment('Solo lectura: no se modificó ningún dato.');

        return self::SUCCESS;
    }

    /**
     * @return list<int>
     */
    private function jurisdiccionesDeLaEmpresa(int $empresaId, int $jurisdiccion): array
    {
        return DB::table('empresa_jurisdiccion_iibb as ej')
            ->join('provincia as p', 'p.id', '=', 'ej.provincia_id')
            ->where('ej.empresa_id', $empresaId)
            ->where('ej.es_agente_percepcion', 1)
            ->where('p.jurisdiccion', (string) $jurisdiccion)
            ->pluck('p.jurisdiccion')
            ->map(static fn ($j) => (int) $j)
            ->unique()
            ->values()
            ->all();
    }
}
