<?php

declare(strict_types=1);

/**
 * Revalúa las TRCONT Titos BSA de noviembre al promedio acordado con Contaduría:
 * 10.7305 = (10.557 + 10.8173 + 10.8173) / 3
 *   COM 166932 sin ajuste; 169299/169301 con Dif. FNB 47.100 prorrateada x cantidad.
 *
 * Un solo costo para PROGRAMA (100000-006) y VIP (201421).
 *
 * Uso:
 *   php scripts/fix_titos_noviembre_bsa_promedio.php
 *   php scripts/fix_titos_noviembre_bsa_promedio.php apply
 */

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Contable\Asiento;
use App\Repositories\Contable\AsientoRepository;
use App\Support\Contable\PeriodoContableCierreSupport;
use Illuminate\Support\Facades\DB;

$apply = in_array('apply', $argv ?? [], true);

/** Precio unitario acordado */
const PRECIO = 10.7305;

/** @var list<int> */
$tmIds = [2310, 2514, 2675];

/** SKUs TITO admitidos en estas TRA */
const SKUS = ['100000-006', '201421'];

$fmt = static fn (float $v): string => number_format($v, 6, '.', '');
$fmt2 = static fn (float $v): string => number_format($v, 2, ',', '.');

echo '=== Revaluación Titos BSA noviembre a '.PRECIO.' ('.($apply ? 'APLICAR' : 'DRY-RUN').") ===\n\n";

$tms = DB::table('transferencia_mercaderia as tm')
    ->leftJoin('tipotransaccion_stock as tt', 'tt.id', '=', 'tm.tipotransaccion_stock_id')
    ->leftJoin('asiento as asi', 'asi.id', '=', 'tm.asiento_id')
    ->whereIn('tm.id', $tmIds)
    ->where('tm.estado', 'CONFIRMADA')
    ->where('tm.empresa_id', 1)
    ->where('tt.maneja_contabilidad', 1)
    ->whereNotNull('tm.asiento_id')
    ->orderBy('tm.id')
    ->get([
        'tm.id', 'tm.codigo', 'tm.fecha', 'tm.empresa_id', 'tm.asiento_id',
        'tm.movimientostock_salida_id', 'tm.movimientostock_entrada_id',
        'asi.numeroasiento', 'asi.empresa_id as asiento_empresa_id',
    ]);

if ($tms->count() !== count($tmIds)) {
    fwrite(STDERR, 'Se esperaban '.count($tmIds).' TRA y vinieron '.$tms->count().".\n");
    exit(1);
}

$ajustes = [];
foreach ($tms as $tm) {
    $tmId = (int) $tm->id;
    $fecha = substr((string) $tm->fecha, 0, 10);
    if ($fecha < '2026-11-01' || $fecha > '2026-11-30') {
        throw new RuntimeException('Guarda: TM#'.$tmId.' fecha '.$fecha);
    }

    $lineas = DB::table('transferencia_mercaderia_articulo as tma')
        ->join('articulo as a', 'a.id', '=', 'tma.articulo_origen_id')
        ->where('tma.transferencia_mercaderia_id', $tmId)
        ->orderBy('tma.id')
        ->get([
            'tma.id as linea_id',
            'tma.articulo_origen_id',
            'a.sku',
            'tma.cantidad_origen',
            'tma.precio_costo_origen',
            'tma.precio_costo_destino',
        ]);

    if ($lineas->isEmpty()) {
        throw new RuntimeException('TM#'.$tmId.' sin líneas.');
    }

    $lineasAj = [];
    $importeObjTotal = 0.0;
    $cantTotal = 0.0;
    foreach ($lineas as $lin) {
        $sku = (string) $lin->sku;
        if (! in_array($sku, SKUS, true)) {
            throw new RuntimeException('Guarda: TM#'.$tmId.' sku '.$sku.' no esperado.');
        }
        $cant = (float) $lin->cantidad_origen;
        $importeObj = round($cant * PRECIO, 2);
        $importeObjTotal += $importeObj;
        $cantTotal += $cant;
        $lineasAj[] = [
            'linea_id' => (int) $lin->linea_id,
            'articulo_id' => (int) $lin->articulo_origen_id,
            'sku' => $sku,
            'cantidad' => $cant,
            'precio_actual' => (float) $lin->precio_costo_origen,
            'importe_objetivo' => $importeObj,
        ];
    }
    $importeObjTotal = round($importeObjTotal, 2);

    $movsAsiento = DB::table('asiento_movimiento')
        ->where('asiento_id', $tm->asiento_id)
        ->orderBy('id')
        ->get(['id', 'monto']);
    if ($movsAsiento->count() !== 2) {
        throw new RuntimeException('Asiento #'.$tm->asiento_id.' no tiene exactamente 2 líneas (tiene '.$movsAsiento->count().').');
    }
    $montoActual = (float) $movsAsiento->first(static fn ($m) => (float) $m->monto > 0)->monto;

    $ajustes[] = [
        'tm_id' => $tmId,
        'codigo' => (string) $tm->codigo,
        'fecha' => $fecha,
        'empresa_id' => (int) $tm->empresa_id,
        'asiento_id' => (int) $tm->asiento_id,
        'asiento_empresa_id' => (int) $tm->asiento_empresa_id,
        'numeroasiento' => (string) $tm->numeroasiento,
        'salida_id' => (int) ($tm->movimientostock_salida_id ?? 0),
        'entrada_id' => (int) ($tm->movimientostock_entrada_id ?? 0),
        'cantidad_total' => $cantTotal,
        'importe_actual' => $montoActual,
        'importe_objetivo' => $importeObjTotal,
        'lineas' => $lineasAj,
        'asiento_mov_ids' => $movsAsiento->pluck('id')->all(),
    ];

    echo sprintf(
        "BSA %s %s cant=%s imp=%s→%s asiento#%s nro=%s\n",
        $tm->codigo,
        $fecha,
        $fmt($cantTotal),
        $fmt2($montoActual),
        $fmt2($importeObjTotal),
        $tm->asiento_id,
        $tm->numeroasiento
    );
    foreach ($lineasAj as $la) {
        echo sprintf(
            "  sku=%s cant=%s p=%s→%s imp→%s\n",
            $la['sku'],
            $fmt($la['cantidad']),
            $fmt($la['precio_actual']),
            $fmt(PRECIO),
            $fmt2($la['importe_objetivo'])
        );
    }
}

if (! $apply) {
    echo "\nDRY-RUN: no se persistió nada. Ejecutar con 'apply' para grabar ERP + ctamov.\n";
    exit(0);
}

echo "\n=== APLICANDO ===\n";
$repo = app(AsientoRepository::class);

DB::transaction(function () use ($ajustes) {
    foreach ($ajustes as $aj) {
        foreach ($aj['lineas'] as $la) {
            DB::table('transferencia_mercaderia_articulo')->where('id', $la['linea_id'])->update([
                'precio_costo_origen' => PRECIO,
                'precio_costo_destino' => PRECIO,
                'updated_at' => now(),
            ]);

            foreach (['salida_id', 'entrada_id'] as $key) {
                $movId = $aj[$key];
                if ($movId <= 0) {
                    continue;
                }
                $n = DB::table('articulo_movimiento')
                    ->where('movimientostock_id', $movId)
                    ->where('articulo_id', $la['articulo_id'])
                    ->update([
                        'precio' => PRECIO,
                        'costo' => PRECIO,
                        'updated_at' => now(),
                    ]);
                if ($n !== 1) {
                    throw new RuntimeException(
                        'TM#'.$aj['tm_id'].' movimiento '.$key.' art '.$la['articulo_id'].' actualizó '.$n.' filas.'
                    );
                }
            }
        }

        $importe = $aj['importe_objetivo'];
        $movs = DB::table('asiento_movimiento')
            ->where('asiento_id', $aj['asiento_id'])
            ->orderBy('id')
            ->get(['id', 'monto']);

        foreach ($movs as $mov) {
            $nuevo = ((float) $mov->monto) >= 0 ? $importe : -1 * $importe;
            DB::table('asiento_movimiento')->where('id', $mov->id)->update([
                'monto' => $nuevo,
                'updated_at' => now(),
            ]);
        }

        echo "ERP TM#{$aj['tm_id']}: p=".PRECIO." importe={$importe}\n";
    }
});

echo "\n=== Sync ctamov Anita ===\n";
foreach ($ajustes as $aj) {
    $asiento = Asiento::with(['asiento_movimientos.monedas'])->findOrFail($aj['asiento_id']);
    $payload = $repo->armarPayloadAnitaDesdeModelo($asiento);
    $payload['omitir_validacion'] = true;
    $payload['alcance_cierre_contable'] = PeriodoContableCierreSupport::ALCANCE_TRANSFERENCIA;
    if (empty($payload['sistema_ctav'])) {
        $payload['sistema_ctav'] = 'S';
    }
    if (empty($payload['tipo'])) {
        $payload['tipo'] = 'TRA';
        $payload['letra'] = ' ';
        $payload['sucursal'] = 0;
        if (preg_match('/(\d{6,})$/', $aj['codigo'], $m)) {
            $payload['nro'] = (int) substr($m[1], -8);
        }
    }

    $repo->sincronizarCtamovAnita($payload);
    echo "ctamov emp={$aj['asiento_empresa_id']} nro={$aj['numeroasiento']} OK (importe {$aj['importe_objetivo']})\n";
}

echo "\n=== Verificación ERP ===\n";
foreach ($ajustes as $aj) {
    $ok = true;
    foreach ($aj['lineas'] as $la) {
        $pLin = (float) DB::table('transferencia_mercaderia_articulo')->where('id', $la['linea_id'])->value('precio_costo_origen');
        $pStock = (float) DB::table('articulo_movimiento')
            ->where('movimientostock_id', $aj['salida_id'])
            ->where('articulo_id', $la['articulo_id'])
            ->value('costo');
        $lineOk = abs($pLin - PRECIO) < 0.000001 && abs($pStock - PRECIO) < 0.000001;
        echo sprintf(
            "TM#%d sku=%s p=%s stock=%s %s\n",
            $aj['tm_id'],
            $la['sku'],
            $fmt($pLin),
            $fmt($pStock),
            $lineOk ? 'OK' : 'FALLA'
        );
        $ok = $ok && $lineOk;
    }
    $monto = (float) DB::table('asiento_movimiento')
        ->where('asiento_id', $aj['asiento_id'])
        ->where('monto', '>', 0)
        ->value('monto');
    $impOk = abs($monto - $aj['importe_objetivo']) < 0.01;
    echo sprintf("TM#%d imp=%s %s\n", $aj['tm_id'], $fmt2($monto), $impOk ? 'OK' : 'FALLA');
    if (! $ok || ! $impOk) {
        exit(1);
    }
}

echo "Listo.\n";
