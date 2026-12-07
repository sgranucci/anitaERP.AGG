<?php

namespace App\Support\Stock;

use App\Models\Stock\Articulo;
use App\Services\Stock\Articulo_MovimientoService;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Ferli: consolida el stock disponible de artículos COLEGIAL hacia el lote único
 * por artículo+combinación (FerliLoteUnicoColegialSupport).
 *
 * Por cada bucket con saldo positivo que no sea ya el lote único:
 * CONOT del origen + ALTAP al lote único (mismas talles y depósito).
 * Omite OT aún EN PRODUCCION (siguen en rojo hasta fin de empaque).
 */
final class FerliLoteUnicoColegialConsolidarSupport
{
    public const DB_PERMITIDA = 'anitaERP_l12';

    public const CONCEPTO_SALIDA = 'Consolidar lote colegial (salida bucket origen)';

    public const CONCEPTO_ENTRADA = 'Consolidar lote colegial (alta lote unico)';

    /**
     * @param  array{sku?: string, articulo_id?: int, deposito_id?: int}  $filtros
     * @return array{
     *   articulos: int,
     *   buckets_ok: int,
     *   buckets_omitidos_produccion: int,
     *   buckets_omitidos_negativos: int,
     *   buckets_mover: int,
     *   pares_mover: float,
     *   pares_ya_en_lote_unico: float,
     *   pares_omitidos_produccion: float,
     *   errores: list<string>,
     *   mover: list<array<string, mixed>>,
     *   ok: list<array<string, mixed>>,
     *   omitidos_produccion: list<array<string, mixed>>
     * }
     */
    public static function planificar(array $filtros = []): array
    {
        self::assertEntorno();
        FerliLoteUnicoColegialSupport::olvidarCache();
        OtBucketStockSupport::olvidarCache();

        $articuloIds = self::articuloIdsColegial($filtros);
        if ($articuloIds === []) {
            return self::planVacio();
        }

        $rows = self::filasSaldoTalle($articuloIds, (int) ($filtros['deposito_id'] ?? 0));
        OtBucketStockSupport::precargar($rows);

        /** @var array<string, array<string, mixed>> $buckets */
        $buckets = [];
        foreach ($rows as $row) {
            $articuloId = (int) $row->articulo_id;
            $combinacionId = (int) $row->combinacion_id;
            $depositoId = (int) $row->deposito_id;
            $talleId = (int) $row->talle_id;
            $cant = (float) $row->cantidad;
            if ($articuloId <= 0 || $combinacionId <= 0 || $depositoId <= 0 || $talleId <= 0) {
                continue;
            }

            $otBucket = OtBucketStockSupport::ordentrabajoIdDelBucket(
                $row->lote,
                (int) ($row->ordentrabajo_id ?? 0),
                $articuloId,
                $combinacionId
            );
            $clave = OtBucketStockSupport::claveDesdeOtResuelta($row->lote, $otBucket);
            $k = $articuloId.'|'.$combinacionId.'|'.$clave.'|D:'.$depositoId;

            if (! isset($buckets[$k])) {
                $loteGrabar = $otBucket > 0 ? 0 : trim((string) $row->lote);
                $buckets[$k] = [
                    'clave' => $clave,
                    'articulo_id' => $articuloId,
                    'combinacion_id' => $combinacionId,
                    'sku' => (string) ($row->sku ?? ''),
                    'combinacion_codigo' => (string) ($row->combinacion_codigo ?? ''),
                    'combinacion_nombre' => (string) ($row->combinacion_nombre ?? ''),
                    'deposito_id' => $depositoId,
                    'deposito_codigo' => (string) ($row->deposito_codigo ?? ''),
                    'lote_origen' => $otBucket > 0 ? 0 : $loteGrabar,
                    'ordentrabajo_id_origen' => $otBucket,
                    'ordentrabajo_codigo' => (string) ($row->ordentrabajo_codigo ?? ''),
                    'precio' => (float) ($row->precio ?? 0),
                    'modulo_id' => (int) ($row->modulo_id ?? 0),
                    'pares' => 0.0,
                    'talles' => [],
                ];
            }

            $buckets[$k]['pares'] += $cant;
            if (! isset($buckets[$k]['talles'][$talleId])) {
                $buckets[$k]['talles'][$talleId] = [
                    'talle_id' => $talleId,
                    'talle' => (string) ($row->talle_nombre ?? ''),
                    'cantidad' => 0.0,
                    'precio' => (float) ($row->precio_talle ?? $row->precio ?? 0),
                ];
            }
            $buckets[$k]['talles'][$talleId]['cantidad'] += $cant;
            if ((float) ($buckets[$k]['precio'] ?? 0) <= 0 && (float) ($row->precio ?? 0) > 0) {
                $buckets[$k]['precio'] = (float) $row->precio;
            }
            if (($buckets[$k]['ordentrabajo_codigo'] ?? '') === '' && (string) ($row->ordentrabajo_codigo ?? '') !== '') {
                $buckets[$k]['ordentrabajo_codigo'] = (string) $row->ordentrabajo_codigo;
            }
            if (($buckets[$k]['modulo_id'] ?? 0) <= 0 && (int) ($row->modulo_id ?? 0) > 0) {
                $buckets[$k]['modulo_id'] = (int) $row->modulo_id;
            }
        }

        $otIds = [];
        foreach ($buckets as $b) {
            if ((int) $b['ordentrabajo_id_origen'] > 0) {
                $otIds[] = (int) $b['ordentrabajo_id_origen'];
            }
        }
        $situaciones = ReporteStockOtSituacionSupport::situacionesPorOrdentrabajoIds($otIds);

        $mover = [];
        $ok = [];
        $omitidosProduccion = [];
        $omitidosNegativos = 0;
        $paresMover = 0.0;
        $paresOk = 0.0;
        $paresProd = 0.0;
        $errores = [];

        foreach ($buckets as $b) {
            $pares = (float) $b['pares'];
            if ($pares <= 0.0001) {
                $omitidosNegativos++;
                continue;
            }

            try {
                $loteUnico = FerliLoteUnicoColegialSupport::loteUnicoDeArticuloCombinacion(
                    (int) $b['articulo_id'],
                    (int) $b['combinacion_id']
                );
            } catch (RuntimeException $e) {
                $errores[] = $e->getMessage();
                continue;
            }

            $claveUnico = 'L:'.$loteUnico;
            $resumen = [
                'sku' => $b['sku'],
                'combinacion' => trim($b['combinacion_codigo'].' '.$b['combinacion_nombre']),
                'deposito' => $b['deposito_codigo'],
                'clave_origen' => $b['clave'],
                'ot' => $b['ordentrabajo_codigo'] !== '' ? $b['ordentrabajo_codigo'] : (string) $b['ordentrabajo_id_origen'],
                'lote_origen' => $b['lote_origen'],
                'lote_unico' => $loteUnico,
                'pares' => $pares,
            ];

            if ($b['clave'] === $claveUnico) {
                $ok[] = $resumen;
                $paresOk += $pares;
                continue;
            }

            $otId = (int) $b['ordentrabajo_id_origen'];
            if ($otId > 0 && ! empty($situaciones[$otId]['en_produccion'])) {
                $omitidosProduccion[] = $resumen + [
                    'situacion' => (string) ($situaciones[$otId]['situacion'] ?? ''),
                ];
                $paresProd += $pares;
                continue;
            }

            $tallesPos = [];
            foreach ($b['talles'] as $t) {
                $cant = (float) ($t['cantidad'] ?? 0);
                if ($cant <= 0.0001) {
                    continue;
                }
                $tallesPos[] = [
                    'id' => null,
                    'talle_id' => (int) $t['talle_id'],
                    'talle' => (string) ($t['talle'] ?? ''),
                    'cantidad' => $cant,
                    'precio' => (float) ($t['precio'] ?? $b['precio']),
                ];
            }
            if ($tallesPos === []) {
                $omitidosNegativos++;
                continue;
            }

            $paresMove = 0.0;
            foreach ($tallesPos as $t) {
                $paresMove += (float) $t['cantidad'];
            }

            $mover[] = [
                'sku' => $b['sku'],
                'articulo_id' => (int) $b['articulo_id'],
                'combinacion_id' => (int) $b['combinacion_id'],
                'combinacion_codigo' => $b['combinacion_codigo'],
                'combinacion_nombre' => $b['combinacion_nombre'],
                'deposito_id' => (int) $b['deposito_id'],
                'deposito_codigo' => $b['deposito_codigo'],
                'clave_origen' => $b['clave'],
                'lote_origen' => $b['lote_origen'],
                'ordentrabajo_id_origen' => $otId,
                'ordentrabajo_codigo' => $b['ordentrabajo_codigo'],
                'lote_unico' => $loteUnico,
                'pares' => $paresMove,
                'precio' => (float) $b['precio'],
                'modulo_id' => (int) $b['modulo_id'],
                'talles' => $tallesPos,
            ];
            $paresMover += $paresMove;
        }

        usort($mover, static fn ($a, $b) => [$a['sku'], $a['combinacion_codigo'], $a['clave_origen']]
            <=> [$b['sku'], $b['combinacion_codigo'], $b['clave_origen']]);

        return [
            'articulos' => count($articuloIds),
            'buckets_ok' => count($ok),
            'buckets_omitidos_produccion' => count($omitidosProduccion),
            'buckets_omitidos_negativos' => $omitidosNegativos,
            'buckets_mover' => count($mover),
            'pares_mover' => $paresMover,
            'pares_ya_en_lote_unico' => $paresOk,
            'pares_omitidos_produccion' => $paresProd,
            'errores' => array_values(array_unique($errores)),
            'mover' => $mover,
            'ok' => $ok,
            'omitidos_produccion' => $omitidosProduccion,
        ];
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array{salidas: int, entradas: int, pares: float}
     */
    public static function ejecutar(array $plan): array
    {
        self::assertEntorno();

        $movService = app(Articulo_MovimientoService::class);
        $tipoAlta = (int) config('consprod.TIPOTRANSACCION_ALTA_PRODUCCION', 3);
        $tipoConot = (int) config('consprod.TIPOTRANSACCION_CONSUME_OT', 4);
        $ahora = Carbon::now();
        $salidas = 0;
        $entradas = 0;
        $pares = 0.0;

        DB::transaction(function () use ($plan, $movService, $tipoAlta, $tipoConot, $ahora, &$salidas, &$entradas, &$pares) {
            foreach ($plan['mover'] as $item) {
                $talles = [];
                $cant = 0.0;
                foreach ($item['talles'] as $t) {
                    $c = (float) ($t['cantidad'] ?? 0);
                    if ($c <= 0.0001) {
                        continue;
                    }
                    $talles[] = [
                        'id' => null,
                        'talle_id' => (int) $t['talle_id'],
                        'cantidad' => $c,
                        'precio' => (float) ($t['precio'] ?? $item['precio']),
                    ];
                    $cant += $c;
                }
                if ($cant <= 0.0001 || $talles === []) {
                    continue;
                }

                $otOrigen = (int) ($item['ordentrabajo_id_origen'] ?? 0);
                $loteOrigen = $item['lote_origen'];
                if ($otOrigen > 0) {
                    $loteOrigen = 0;
                }

                $base = [
                    'fecha' => $ahora,
                    'fechajornada' => $ahora,
                    'pedido_combinacion_id' => null,
                    'articulo_id' => (int) $item['articulo_id'],
                    'combinacion_id' => (int) $item['combinacion_id'],
                    'modulo_id' => ((int) ($item['modulo_id'] ?? 0)) > 0 ? (int) $item['modulo_id'] : null,
                    'cantidad' => $cant,
                    'precio' => (float) ($item['precio'] ?? 0),
                    'costo' => 0,
                    'descuento' => null,
                    'descuentointegrado' => null,
                    'moneda_id' => null,
                    'incluyeimpuesto' => null,
                    'listaprecio_id' => null,
                    'deposito_id' => (int) $item['deposito_id'],
                ];

                $movService->guardaArticuloMovimiento('create', array_merge($base, [
                    'tipotransaccion_id' => $tipoConot,
                    'concepto' => self::CONCEPTO_SALIDA,
                    'ordentrabajo_id' => $otOrigen > 0 ? $otOrigen : null,
                    'lote' => $loteOrigen === '' || $loteOrigen === null ? 0 : $loteOrigen,
                ]), $talles);

                $movService->guardaArticuloMovimiento('create', array_merge($base, [
                    'tipotransaccion_id' => $tipoAlta,
                    'concepto' => self::CONCEPTO_ENTRADA,
                    'ordentrabajo_id' => null,
                    'lote' => (int) $item['lote_unico'],
                ]), $talles);

                $salidas++;
                $entradas++;
                $pares += $cant;
            }
        });

        return ['salidas' => $salidas, 'entradas' => $entradas, 'pares' => $pares];
    }

    public static function assertEntorno(): void
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            throw new RuntimeException('Solo Calzados Ferli. EMPRESA='.config('app.empresa'));
        }
        $db = (string) config('database.connections.'.config('database.default').'.database');
        if ($db !== self::DB_PERMITIDA) {
            throw new RuntimeException('Solo '.self::DB_PERMITIDA.'. DB actual='.$db);
        }
        if (FerliLoteUnicoColegialSupport::subcategoriaColegialId() <= 0) {
            throw new RuntimeException('No se encontró la subcategoría COLEGIAL.');
        }
    }

    /**
     * @param  array{sku?: string, articulo_id?: int}  $filtros
     * @return list<int>
     */
    private static function articuloIdsColegial(array $filtros): array
    {
        $subId = FerliLoteUnicoColegialSupport::subcategoriaColegialId();
        $q = Articulo::query()->where('subcategoria_id', $subId);
        $articuloId = (int) ($filtros['articulo_id'] ?? 0);
        if ($articuloId > 0) {
            $q->whereKey($articuloId);
        }
        $sku = trim((string) ($filtros['sku'] ?? ''));
        if ($sku !== '') {
            $q->where('sku', $sku);
        }

        return $q->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @param  list<int>  $articuloIds
     * @return \Illuminate\Support\Collection<int, object>
     */
    private static function filasSaldoTalle(array $articuloIds, int $depositoId)
    {
        $q = DB::table('articulo_movimiento as am')
            ->join('articulo_movimiento_talle as amt', 'amt.articulo_movimiento_id', '=', 'am.id')
            ->join('articulo as a', 'a.id', '=', 'am.articulo_id')
            ->join('talle as t', 't.id', '=', 'amt.talle_id')
            ->leftJoin('combinacion as c', 'c.id', '=', 'am.combinacion_id')
            ->leftJoin('depmae as d', 'd.id', '=', 'am.deposito_id')
            ->leftJoin('ordentrabajo as ot', 'ot.id', '=', 'am.ordentrabajo_id')
            ->whereIn('am.articulo_id', $articuloIds);

        if ($depositoId > 0) {
            $q->where('am.deposito_id', $depositoId);
        }

        OtClienteCompartidoStockSupport::excluirConsumoFacturaCompanero($q, 'am');

        return $q->groupBy(
            'am.articulo_id',
            'a.sku',
            'am.combinacion_id',
            'c.codigo',
            'c.nombre',
            'am.lote',
            'am.ordentrabajo_id',
            'ot.codigo',
            'am.deposito_id',
            'd.codigo',
            'amt.talle_id',
            't.nombre'
        )
            ->select([
                'am.articulo_id',
                'a.sku',
                'am.combinacion_id',
                'c.codigo as combinacion_codigo',
                'c.nombre as combinacion_nombre',
                'am.lote',
                'am.ordentrabajo_id',
                'ot.codigo as ordentrabajo_codigo',
                'am.deposito_id',
                'd.codigo as deposito_codigo',
                'amt.talle_id',
                't.nombre as talle_nombre',
                DB::raw('SUM(amt.cantidad) as cantidad'),
                DB::raw('MAX(am.precio) as precio'),
                DB::raw('MAX(amt.precio) as precio_talle'),
                DB::raw('MAX(am.modulo_id) as modulo_id'),
            ])
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    private static function planVacio(): array
    {
        return [
            'articulos' => 0,
            'buckets_ok' => 0,
            'buckets_omitidos_produccion' => 0,
            'buckets_omitidos_negativos' => 0,
            'buckets_mover' => 0,
            'pares_mover' => 0.0,
            'pares_ya_en_lote_unico' => 0.0,
            'pares_omitidos_produccion' => 0.0,
            'errores' => [],
            'mover' => [],
            'ok' => [],
            'omitidos_produccion' => [],
        ];
    }
}
