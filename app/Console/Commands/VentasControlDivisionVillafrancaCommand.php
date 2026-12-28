<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Ventas\Puntoventa;
use App\Models\Ventas\Venta;
use App\Services\Ventas\FacturacionService;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\PedidoFacturaAnitaArchivosSupport;
use App\Support\Ventas\VillafrancaFacturacionSupport;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Throwable;

/**
 * El Bierzo, solo lectura: controla que la división Bierzo/Villafranca y el reparto 101 sigan emitiendo.
 * Obligatorio tras tocar facturación (regla elbierzo-facturacion-division-control).
 */
class VentasControlDivisionVillafrancaCommand extends Command
{
    protected $signature = 'ventas:control-division-villafranca
                            {--fecha= : Día a controlar (Y-m-d, default hoy)}
                            {--regresion=12 : Pares Bierzo/Villafranca reales a recalcular}';

    protected $description = 'El Bierzo: controla patas Villafranca faltantes, 101 sin factura o facturado en Bierzo, anulaciones de una sola pata, rollbacks y regresión del cálculo. No graba nada.';

    private int $fallas = 0;

    public function handle(FacturacionService $facturacionService): int
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            $this->error('Solo El Bierzo.');

            return self::FAILURE;
        }

        $fecha = Carbon::parse((string) ($this->option('fecha') ?: Carbon::today()->toDateString()))->toDateString();
        $pvDivision = PedidoFacturaAnitaArchivosSupport::idsPuntoVentaDivision();
        $this->info("Control división Villafranca · {$fecha} · solo lectura");

        $this->controlContratoArca($facturacionService, $pvDivision);
        $this->controlPatasFaltantes($fecha, $pvDivision);
        $this->controlReparto101SinFactura($fecha);
        $this->controlRollbacksLog($fecha);
        $this->controlRegresionCalculo($facturacionService, max(0, (int) $this->option('regresion')));
        $this->controlAnulacionDespareja($fecha, $pvDivision);
        $this->controlReparto101FacturadoEnBierzo($fecha, $pvDivision);

        $this->newLine();
        if ($this->fallas > 0) {
            $this->error("FALLA: {$this->fallas} control(es) con problemas.");

            return self::FAILURE;
        }
        $this->info('OK: todos los controles pasaron.');

        return self::SUCCESS;
    }

    /** Los PV Villafranca (modo M) pasan por solicitaComprobanteARCA y tienen que salir sin error ni CAE. */
    private function controlContratoArca(FacturacionService $facturacionService, array $pvDivision): void
    {
        $this->line('1) PV Villafranca no piden CAE');
        $metodo = new ReflectionMethod($facturacionService, 'solicitaComprobanteARCA');
        $metodo->setAccessible(true);
        foreach (Puntoventa::query()->whereIn('id', $pvDivision)->get() as $pv) {
            try {
                $metodo->invoke($facturacionService, null, '001', 'FAC', 'A', $pv, 0, Carbon::today()->format('Ymd'), [], 0);
                $this->line("   OK  {$pv->codigo} {$pv->nombre}");
            } catch (Throwable $e) {
                $this->fallas++;
                $this->error("   FALLA {$pv->codigo} {$pv->nombre}: ".$e->getMessage());
            }
        }
    }

    /** FAC Bierzo de reparto Divide con cliente 0 < % < 100 sin su FAC Villafranca. */
    private function controlPatasFaltantes(string $fecha, array $pvDivision): void
    {
        $this->line('2) Facturas Bierzo divididas sin pata Villafranca');
        $faltantes = DB::table('venta as v')
            ->join('tipotransaccion as tt', 'tt.id', '=', 'v.tipotransaccion_id')
            ->join('transporte as t', 't.id', '=', 'v.transporte_id')
            ->join('cliente as c', 'c.id', '=', 'v.cliente_id')
            ->join('coeficiente as co', 'co.id', '=', 'c.coeficiente_id')
            ->whereDate('v.fecha', $fecha)
            ->whereIn('tt.codigo', ['001', '201'])
            ->whereNotIn('v.puntoventa_id', $pvDivision)
            ->whereNull('v.venta_origen_id')
            ->where('t.tipoexpreso', '3')
            ->where('co.porcentajedivision', '>', 0)
            ->where('co.porcentajedivision', '<', 100)
            ->whereExists(fn ($q) => $q->from('venta_emision as e')
                ->leftJoin('articulo as a', 'a.id', '=', 'e.articulo_id')
                ->whereColumn('e.venta_id', 'v.id')
                ->where(fn ($w) => $w->whereNull('a.divide')->orWhere('a.divide', '!=', 'NO DIVIDE')))
            ->whereNotExists(fn ($q) => $q->from('venta as p')
                ->whereColumn('p.venta_origen_id', 'v.id')
                ->whereColumn('p.tipotransaccion_id', 'v.tipotransaccion_id')
                ->whereIn('p.puntoventa_id', $pvDivision))
            ->orderBy('v.id')
            ->get(['v.id', 'v.codigo', 'v.pedido_id', 't.codigo as reparto', 'v.nombre']);

        if ($faltantes->isEmpty()) {
            $this->line('   OK');

            return;
        }
        $this->fallas++;
        $this->error("   FALLA {$faltantes->count()} sin pata (completar con ventas:emitir-division-villafranca-pendiente, dry-run primero):");
        $this->table(['venta', 'comprobante', 'pedido', 'reparto', 'cliente'], $faltantes->map(fn ($r) => [
            $r->id, $r->codigo, $r->pedido_id ?? '-', $r->reparto, mb_substr((string) $r->nombre, 0, 30),
        ])->all());
    }

    /** Remito de pedido Solo Remito (101) sin FAC Villafranca 00001: se vinculan por pedido, no por remito.venta_id. */
    private function controlReparto101SinFactura(string $fecha): void
    {
        $this->line('3) Reparto 101: remitos de pedido sin factura');
        $pv101 = VillafrancaFacturacionSupport::idPuntoVentaReparto101();
        $remitos = DB::table('remito as r')
            ->join('transporte as t', 't.id', '=', 'r.transporte_id')
            ->whereDate('r.fecha', $fecha)
            ->where('t.tipoexpreso', VillafrancaFacturacionSupport::TIPOEXPRESO_REPARTO_101)
            ->where('r.origen', 'pedido')
            ->whereNull('r.venta_id')
            ->whereNotExists(fn ($q) => $q->from('venta as f')
                ->whereColumn('f.pedido_id', 'r.pedido_id')
                ->where('f.puntoventa_id', $pv101))
            ->orderBy('r.id')
            ->get(['r.id', 'r.codigo', 'r.pedido_id', 't.codigo as reparto']);

        if ($remitos->isEmpty()) {
            $this->line('   OK');

            return;
        }
        $this->fallas++;
        $this->error("   FALLA {$remitos->count()} remito(s) 101 sin factura:");
        $this->table(['remito', 'código', 'pedido', 'reparto'], $remitos->map(fn ($r) => [
            $r->id, $r->codigo, $r->pedido_id ?? '-', $r->reparto,
        ])->all());
    }

    private function controlRollbacksLog(string $fecha): void
    {
        $this->line('4) Rollbacks de emisión en el log del día');
        $archivo = storage_path('logs/laravel-'.$fecha.'.log');
        if (! is_file($archivo)) {
            $this->line('   (sin log del día)');

            return;
        }
        $lineas = [];
        $fh = fopen($archivo, 'r');
        while (($linea = fgets($fh)) !== false) {
            if (str_contains($linea, 'facturacion.pedido.emision_rollback')) {
                $lineas[] = mb_substr(trim($linea), 0, 220);
            }
        }
        fclose($fh);

        if ($lineas === []) {
            $this->line('   OK');

            return;
        }
        $this->fallas++;
        $this->error('   FALLA '.count($lineas).' rollback(s):');
        foreach (array_slice($lineas, -10) as $l) {
            $this->line('   '.$l);
        }
    }

    /** Recalcula la pata Villafranca de pares reales ya emitidos: el total tiene que dar igual. */
    private function controlRegresionCalculo(FacturacionService $facturacionService, int $cantidad): void
    {
        $this->line("5) Regresión del cálculo Villafranca ({$cantidad} pares reales)");
        if ($cantidad === 0) {
            return;
        }
        $pares = DB::table('venta as v')
            ->join('venta as o', 'o.id', '=', 'v.venta_origen_id')
            ->where('v.puntoventa_id', (int) config('facturacion.PUNTOVENTA_DIVISION_ID'))
            ->where('v.tipotransaccion_id', DB::raw('o.tipotransaccion_id'))
            ->whereNotNull('o.pedido_id')
            ->orderByDesc('v.id')
            ->limit($cantidad)
            ->get(['v.id as villa_id', 'v.total as villa_total', 'o.id as origen_id']);

        $diferencias = 0;
        foreach ($pares as $par) {
            $origen = Venta::find($par->origen_id);
            $data = $origen ? VentasEmitirDivisionVillafrancaPendienteCommand::payloadDesdeVenta($origen) : null;
            if ($data === null) {
                continue;
            }
            if ((int) $origen->usuario_id > 0) {
                Auth::onceUsingId((int) $origen->usuario_id);
            }
            try {
                $r = $facturacionService->pataDivisionMostradorDesdeFactura($origen, $data, true, true);
                $total = isset($r['totalcomprobante']) ? (float) $r['totalcomprobante'] : null;
                $error = $r['error'] ?? null;
            } catch (Throwable $e) {
                $total = null;
                $error = $e->getMessage();
            }
            if ($total === null || abs($total - (float) $par->villa_total) > 0.05) {
                $diferencias++;
                $this->error("   FALLA venta {$par->villa_id}: real ".number_format((float) $par->villa_total, 2, ',', '.')
                    .' vs recalculado '.($total === null ? (string) $error : number_format($total, 2, ',', '.')));
            }
        }

        if ($diferencias > 0) {
            $this->fallas++;

            return;
        }
        $this->line('   OK '.$pares->count().' pares iguales al centavo');
    }

    /**
     * NC del día sobre una factura dividida que anula una sola pata. La NC Villafranca
     * referencia a la FAC Bierzo (o a la pata) en venta_origen_id.
     */
    private function controlAnulacionDespareja(string $fecha, array $pvDivision): void
    {
        $this->line('6) Facturas divididas anuladas en una sola pata');
        $ncDelDia = DB::table('venta as nc')
            ->join('tipotransaccion as tt', 'tt.id', '=', 'nc.tipotransaccion_id')
            ->where('tt.operacion', 'C')
            ->whereDate('nc.fecha', $fecha)
            ->whereNotNull('nc.venta_origen_id')
            ->get(['nc.id', 'nc.codigo', 'nc.puntoventa_id', 'nc.venta_origen_id']);

        $desparejas = [];
        foreach ($ncDelDia as $nc) {
            $origen = DB::table('venta')->where('id', $nc->venta_origen_id)
                ->first(['id', 'codigo', 'puntoventa_id', 'venta_origen_id']);
            if ($origen === null) {
                continue;
            }
            $bierzoId = in_array((int) $origen->puntoventa_id, $pvDivision, true) && $origen->venta_origen_id
                ? (int) $origen->venta_origen_id
                : (int) $origen->id;
            $pata = DB::table('venta as p')
                ->join('tipotransaccion as tt', 'tt.id', '=', 'p.tipotransaccion_id')
                ->where('p.venta_origen_id', $bierzoId)
                ->whereIn('p.puntoventa_id', $pvDivision)
                ->where('tt.operacion', '!=', 'C')
                ->first(['p.id', 'p.codigo']);
            if ($pata === null) {
                continue;
            }
            $origenes = [$bierzoId, (int) $pata->id];
            $ncBierzo = DB::table('venta as n')
                ->join('tipotransaccion as tt', 'tt.id', '=', 'n.tipotransaccion_id')
                ->where('tt.operacion', 'C')->whereIn('n.venta_origen_id', $origenes)
                ->whereNotIn('n.puntoventa_id', $pvDivision)->exists();
            $ncVilla = DB::table('venta as n')
                ->join('tipotransaccion as tt', 'tt.id', '=', 'n.tipotransaccion_id')
                ->where('tt.operacion', 'C')->whereIn('n.venta_origen_id', $origenes)
                ->whereIn('n.puntoventa_id', $pvDivision)->exists();
            if ($ncBierzo !== $ncVilla) {
                $desparejas[$bierzoId] = [
                    DB::table('venta')->where('id', $bierzoId)->value('codigo'),
                    $pata->codigo,
                    $ncBierzo ? 'sí' : 'NO',
                    $ncVilla ? 'sí' : 'NO',
                ];
            }
        }

        if ($desparejas === []) {
            $this->line('   OK');

            return;
        }
        $this->fallas++;
        $this->error('   FALLA '.count($desparejas).' factura(s) con NC en una sola pata (decidir con el operador la NC que falta):');
        $this->table(['FAC Bierzo', 'pata Villafranca', 'NC Bierzo', 'NC Villafranca'], array_values($desparejas));
    }

    /** Un pedido Solo Remito (101) nunca factura en Bierzo: solo REM Bierzo + FAC Villafranca 00001. */
    private function controlReparto101FacturadoEnBierzo(string $fecha, array $pvDivision): void
    {
        $this->line('7) Pedidos 101 facturados en Bierzo');
        $tipo101 = VillafrancaFacturacionSupport::TIPOEXPRESO_REPARTO_101;
        $ventas = DB::table('venta as v')
            ->join('tipotransaccion as tt', 'tt.id', '=', 'v.tipotransaccion_id')
            ->leftJoin('pedido as p', 'p.id', '=', 'v.pedido_id')
            ->leftJoin('transporte as tv', 'tv.id', '=', 'v.transporte_id')
            ->leftJoin('transporte as tp', 'tp.id', '=', 'p.transporte_id')
            ->whereDate('v.fecha', $fecha)
            ->where('tt.operacion', 'V')
            ->whereNotIn('v.puntoventa_id', $pvDivision)
            ->where(fn ($w) => $w->where('tv.tipoexpreso', $tipo101)->orWhere('tp.tipoexpreso', $tipo101))
            ->orderBy('v.id')
            ->get(['v.id', 'v.codigo', 'v.pedido_id', 'p.codigo as pedido', 'tv.codigo as rep_venta', 'tp.codigo as rep_pedido']);

        if ($ventas->isEmpty()) {
            $this->line('   OK');

            return;
        }
        $this->fallas++;
        $this->error("   FALLA {$ventas->count()} factura(s) Bierzo de reparto 101:");
        $this->table(['venta', 'comprobante', 'pedido', 'rep. venta', 'rep. pedido'], $ventas->map(fn ($r) => [
            $r->id, $r->codigo, $r->pedido ?? '-', $r->rep_venta ?? '-', $r->rep_pedido ?? '-',
        ])->all());
    }
}
