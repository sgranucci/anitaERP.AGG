<?php

declare(strict_types=1);

namespace App\Console\Commands\Ventas;

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\Ferli\NotaCreditoLineasFacturadasFerliSupport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Ferli: facturas de OT cuya emisión quedó con la línea de pedido de otro renglón
 * (agrupado por artículo/combinación/precio hasta el 7/12/2026) y NC grabadas sobre ellas.
 * Solo lectura: no corrige nada.
 */
class RevisarFacturaOtAgrupadaFerliCommand extends Command
{
    protected $signature = 'ventas:revisar-factura-ot-agrupada-ferli
        {--desde=2026-09-14 : Fecha Y-m-d desde la que se revisan facturas}
        {--venta=* : Revisar solo estas ventas (id de la factura)}
        {--formato=tabla : tabla o json}';

    protected $description = 'Ferli (solo lectura): facturas de OT con emisión atribuida a otra línea de pedido y el stock que devolvió cada NC sobre ellas.';

    public function handle(): int
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            $this->warn('Solo aplica a Calzados Ferli.');

            return self::SUCCESS;
        }
        $desde = trim((string) $this->option('desde'));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
            $this->error('--desde tiene que ser Y-m-d.');

            return self::INVALID;
        }
        $formato = strtolower((string) $this->option('formato'));
        if (! in_array($formato, ['tabla', 'json'], true)) {
            $this->error('Formato inválido: tabla o json.');

            return self::INVALID;
        }
        $soloVentas = array_values(array_filter(array_map('intval', (array) $this->option('venta'))));

        ini_set('memory_limit', '1G');
        set_time_limit(0);

        DB::statement('SET SESSION TRANSACTION READ ONLY');
        DB::beginTransaction();
        try {
            $resultado = $this->revisar($desde, $soloVentas);
        } finally {
            DB::rollBack();
            DB::statement('SET SESSION TRANSACTION READ WRITE');
        }

        if ($formato === 'json') {
            $this->line(json_encode($resultado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        $this->imprimir($resultado);

        return self::SUCCESS;
    }

    /**
     * @param  list<int>  $soloVentas
     * @return array{facturas: list<array<string, mixed>>, notas: list<array<string, mixed>>}
     */
    private function revisar(string $desde, array $soloVentas): array
    {
        $facturadas = $this->lineasFacturadasPorVenta($desde, $soloVentas);

        $facturas = [];
        $notas = [];
        foreach ($facturadas as $ventaId => $lineas) {
            $emitidas = DB::table('venta_emision')
                ->where('venta_id', $ventaId)
                ->where('pedido_combinacion_id', '>', 0)
                ->groupBy('pedido_combinacion_id')
                ->pluck(DB::raw('SUM(cantidad)'), 'pedido_combinacion_id')
                ->map(fn ($c) => (float) $c)
                ->all();
            $faltan = array_values(array_diff(array_keys($lineas), array_map('intval', array_keys($emitidas))));
            if ($faltan === []) {
                continue;
            }

            $venta = DB::table('venta')->where('id', $ventaId)->first(['id', 'codigo', 'fecha', 'nombre']);
            $facturas[] = [
                'venta_id' => $ventaId,
                'codigo' => (string) ($venta->codigo ?? ''),
                'fecha' => (string) ($venta->fecha ?? ''),
                'cliente' => (string) ($venta->nombre ?? ''),
                'facturado' => $lineas,
                'emitido' => $emitidas,
                'lineas_sin_emision' => $faltan,
            ];

            foreach (DB::table('venta')->where('venta_origen_id', $ventaId)->get(['id', 'codigo', 'fecha']) as $nc) {
                $esperado = [];
                foreach (NotaCreditoLineasFacturadasFerliSupport::gruposDevolucion((int) $nc->id, array_keys($lineas)) as $pc => $grupo) {
                    $esperado[(int) $pc] = round((float) $grupo['cantidad'], 4);
                }
                $reingresado = DB::table('articulo_movimiento')
                    ->where('venta_id', (int) $nc->id)
                    ->where('cantidad', '>', 0)
                    ->groupBy('pedido_combinacion_id')
                    ->pluck(DB::raw('SUM(cantidad)'), 'pedido_combinacion_id')
                    ->map(fn ($c) => round((float) $c, 4))
                    ->all();

                $diferencias = [];
                foreach (array_unique(array_merge(array_keys($esperado), array_map('intval', array_keys($reingresado)))) as $pc) {
                    $e = (float) ($esperado[$pc] ?? 0);
                    $r = (float) ($reingresado[$pc] ?? 0);
                    if (abs($e - $r) > 0.0001) {
                        $diferencias[] = [
                            'pedido_combinacion_id' => (int) $pc,
                            'ordentrabajo_id' => (int) (DB::table('pedido_combinacion')->where('id', $pc)->value('ot_id') ?? 0),
                            'esperado' => $e,
                            'reingresado' => $r,
                            'diferencia' => round($e - $r, 4),
                        ];
                    }
                }

                $notas[] = [
                    'venta_nc_id' => (int) $nc->id,
                    'codigo' => (string) $nc->codigo,
                    'fecha' => (string) $nc->fecha,
                    'factura' => (string) ($venta->codigo ?? ''),
                    'diferencias' => $diferencias,
                ];
            }
        }

        return ['facturas' => $facturas, 'notas' => $notas];
    }

    /**
     * Líneas que cada factura facturó: tareas FACTURADA vigentes y las que una NC total borró (auditoría).
     *
     * @param  list<int>  $soloVentas
     * @return array<int, array<int, float>>  venta_id => [pedido_combinacion_id => cantidad del pedido]
     */
    private function lineasFacturadasPorVenta(string $desde, array $soloVentas): array
    {
        $tareaFacturada = (int) config('consprod.TAREA_FACTURADA');
        $pares = [];

        $vigentes = DB::table('ordentrabajo_tarea as t')
            ->join('venta as v', 'v.id', '=', 't.venta_id')
            ->where('t.tarea_id', $tareaFacturada)
            ->where('t.pedido_combinacion_id', '>', 0)
            ->where('v.fecha', '>=', $desde);
        if ($soloVentas !== []) {
            $vigentes->whereIn('t.venta_id', $soloVentas);
        }
        foreach ($vigentes->get(['t.venta_id', 't.pedido_combinacion_id']) as $fila) {
            $pares[(int) $fila->venta_id][(int) $fila->pedido_combinacion_id] = true;
        }

        $borradas = DB::table('audits')
            ->where('auditable_type', \App\Models\Ventas\Ordentrabajo_Tarea::class)
            ->where('event', 'deleted')
            ->where('created_at', '>=', $desde)
            ->get(['old_values']);
        foreach ($borradas as $audit) {
            $old = json_decode((string) $audit->old_values, true);
            if (! is_array($old) || (int) ($old['tarea_id'] ?? 0) !== $tareaFacturada) {
                continue;
            }
            $ventaId = (int) ($old['venta_id'] ?? 0);
            $pc = (int) ($old['pedido_combinacion_id'] ?? 0);
            if ($ventaId <= 0 || $pc <= 0 || ($soloVentas !== [] && ! in_array($ventaId, $soloVentas, true))) {
                continue;
            }
            $pares[$ventaId][$pc] = true;
        }

        $cantidades = DB::table('pedido_combinacion')
            ->whereIn('id', array_unique(array_merge(...array_map('array_keys', array_values($pares ?: [[]])))))
            ->pluck('cantidad', 'id')
            ->all();

        $out = [];
        ksort($pares);
        foreach ($pares as $ventaId => $pcs) {
            foreach (array_keys($pcs) as $pc) {
                $out[$ventaId][$pc] = (float) ($cantidades[$pc] ?? 0);
            }
        }

        return $out;
    }

    /**
     * @param  array{facturas: list<array<string, mixed>>, notas: list<array<string, mixed>>}  $resultado
     */
    private function imprimir(array $resultado): void
    {
        $this->info('Facturas con emisión atribuida a otra línea: '.count($resultado['facturas']));
        $this->table(
            ['Venta', 'Comprobante', 'Fecha', 'Cliente', 'Facturado (línea:pares del pedido)', 'Emitido (línea:pares)', 'Sin emisión'],
            array_map(fn (array $f) => [
                $f['venta_id'],
                $f['codigo'],
                $f['fecha'],
                mb_substr($f['cliente'], 0, 28),
                self::pares($f['facturado']),
                self::pares($f['emitido']),
                implode(', ', $f['lineas_sin_emision']),
            ], $resultado['facturas'])
        );

        $conDiferencia = array_values(array_filter($resultado['notas'], fn (array $n) => $n['diferencias'] !== []));
        $this->info('NC sobre esas facturas: '.count($resultado['notas']).' (con stock devuelto a otra línea: '.count($conDiferencia).')');
        $filas = [];
        foreach ($conDiferencia as $nc) {
            foreach ($nc['diferencias'] as $d) {
                $filas[] = [$nc['venta_nc_id'], $nc['codigo'], $nc['fecha'], $nc['factura'], $d['pedido_combinacion_id'], $d['ordentrabajo_id'], $d['esperado'], $d['reingresado'], $d['diferencia']];
            }
        }
        $this->table(['NC', 'Comprobante', 'Fecha', 'Factura', 'Línea', 'OT id', 'Debió volver', 'Volvió', 'Diferencia'], $filas);
    }

    /**
     * @param  array<int|string, float>  $porLinea
     */
    private static function pares(array $porLinea): string
    {
        $partes = [];
        foreach ($porLinea as $pc => $c) {
            $partes[] = $pc.':'.rtrim(rtrim(number_format((float) $c, 2, '.', ''), '0'), '.');
        }

        return implode(' ', $partes);
    }
}
