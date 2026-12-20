<?php

namespace App\Queries\Stock;

use App\Models\Stock\Articulo_Movimiento;
use App\Support\Database\ConsultaTmpAmpliaSupport;
use App\Support\Stock\MovimientoStockClaveFerliSupport;
use App\Support\Stock\OtBucketStockSupport;
use App\Support\Stock\OtClienteCompartidoStockSupport;
use App\Support\Stock\ReporteStockOtDepositoAmbitoSupport;
use App\Support\Stock\ReporteStockOtSituacionSupport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Articulo_MovimientoQuery implements Articulo_MovimientoQueryInterface
{
    protected $model;

    /**
     * PostRepository constructor.
     *
     * @param  Articulo_Movimiento  $articulo_movimiento
     */
    public function __construct(Articulo_Movimiento $articulo_movimiento)
    {
        $this->model = $articulo_movimiento;
    }

    public function generaDatosRepStockOt($estado, $mventa_id,
                                            $desdearticulo, $hastaarticulo,
                                            $desdelinea_id, $hastalinea_id,
                                            $desdecategoria_id, $hastacategoria_id,
                                            $desdelote, $hastalote, $deposito_id,
                                            $apertura = 'TOTALIZADO',
                                            $ambitoDeposito = 'TODOS')
    {
        $agrupaModulo = $apertura === 'MOVIMIENTOS';
        // Totalizado: el alta y el consumo de la misma OT ya vienen resueltos en
        // ot_bucket_id. Agrupar por ese bucket baja ~184 mil filas a ~26 mil.
        // Si queda alguna fila sin bucket, se mantiene el agrupado por lote y OT.
        $agrupaBucket = ! $agrupaModulo
            && MovimientoStockClaveFerliSupport::columnasDisponibles()
            && ! DB::table('articulo_movimiento')->whereNull('ot_bucket_id')->exists();

        // Agrupa por ids. Nombres, foto y códigos se completan después: el GROUP BY
        // sobre combinacion.foto y textos armaba un temporal enorme (~14 s, digest 18/12).
        $select = [
            'articulo_movimiento.deposito_id as deposito_id',
            'articulo_movimiento.articulo_id as articulo_id',
            'articulo_movimiento.combinacion_id as combinacion_id',
            'articulo_movimiento_talle.talle_id as talle_id',
            DB::raw('SUM(articulo_movimiento_talle.cantidad) as cantidad'),
            DB::raw('MAX(articulo_movimiento_talle.precio) as precio'),
            DB::raw('MAX(articulo_movimiento.pedido_combinacion_id) as pedido_combinacion_id'),
            DB::raw('MAX(articulo_movimiento.id) as id'),
            DB::raw('MAX(articulo_movimiento_talle.id) as idmov'),
            DB::raw("MAX(CASE WHEN articulo_movimiento.concepto LIKE 'Reemplazo stock Excel Ferli L12 (ALTAP%' THEN 1 ELSE 0 END) as es_altap_excel"),
            $agrupaModulo
                ? 'articulo_movimiento.modulo_id as modulo_id'
                : DB::raw('MAX(articulo_movimiento.modulo_id) as modulo_id'),
        ];
        if ($agrupaBucket) {
            $select[] = DB::raw('CASE WHEN articulo_movimiento.ot_bucket_id > 0 THEN articulo_movimiento.ot_bucket_id ELSE 0 END as ordentrabajo_id');
            $select[] = DB::raw('CASE WHEN articulo_movimiento.ot_bucket_id > 0 THEN 0 ELSE articulo_movimiento.lote END as lote');
            $select[] = 'articulo_movimiento.ot_bucket_id as ot_bucket_id';
        } else {
            $select[] = 'articulo_movimiento.ordentrabajo_id as ordentrabajo_id';
            $select[] = 'articulo_movimiento.lote as lote';
            if (MovimientoStockClaveFerliSupport::columnasDisponibles()) {
                $select[] = 'articulo_movimiento.ot_bucket_id as ot_bucket_id';
            }
        }

        // Los inner join de combinación, línea, marca y talle no entran al GROUP BY,
        // pero siguen sacando movimientos sin combinación, sin marca o con talle huérfano.
        $articulo_query = $this->model->select($select)
            ->join('articulo', 'articulo.id', 'articulo_movimiento.articulo_id')
            ->join('combinacion', 'combinacion.id', 'articulo_movimiento.combinacion_id')
            ->join('linea', 'linea.id', 'articulo.linea_id')
            ->join('mventa', 'mventa.id', 'articulo.mventa_id')
            ->join('articulo_movimiento_talle', 'articulo_movimiento_talle.articulo_movimiento_id',
                'articulo_movimiento.id')
            ->join('talle', 'talle.id', 'articulo_movimiento_talle.talle_id')
            ->whereBetween('articulo.linea_id', [$desdelinea_id, $hastalinea_id])
            ->whereBetween('articulo.categoria_id', [$desdecategoria_id, $hastacategoria_id]);

        $articulo_query
            // El filtro de OT del cliente STOCK va por bucket, en el servicio
            // (OtBucketSaldoSupport::bucketVisibleEnStockPorOt): por fila deja afuera el
            // alta de una OT comercial pero no su consumo con lote = código.
            ->where(function ($q) {
                $q->where('articulo_movimiento.lote', '>', '0')
                    ->orWhere('articulo_movimiento.ordentrabajo_id', '>', 0);
            });

        // Factura de otro cliente de la misma OT: sus pares ya se enviaron.
        // No restan el alta a STOCK del cliente que anuló.
        OtClienteCompartidoStockSupport::excluirConsumoFacturaCompanero($articulo_query);

        if ($desdearticulo != '' && $hastaarticulo != '') {
            $articulo_query = $articulo_query->whereBetween('articulo.descripcion', [$desdearticulo, $hastaarticulo]);
        }

        if ($mventa_id != 0) {
            $articulo_query = $articulo_query->where('articulo.mventa_id', $mventa_id);
        }

        $articulo_query = ReporteStockOtDepositoAmbitoSupport::aplicar(
            $articulo_query,
            (string) $ambitoDeposito,
            (int) $deposito_id
        );

        switch ($estado) {
            case 'ACTIVAS':
                $articulo_query = $articulo_query->where(
                    \App\Support\Stock\CombinacionEstadoCanalSupport::columnaPorAmbito(
                        \App\Support\Stock\CombinacionEstadoCanalSupport::AMBITO_FABRICA
                    ),
                    'A'
                );
                break;
            case 'INACTIVAS':
                $articulo_query = $articulo_query->where(
                    \App\Support\Stock\CombinacionEstadoCanalSupport::columnaPorAmbito(
                        \App\Support\Stock\CombinacionEstadoCanalSupport::AMBITO_FABRICA
                    ),
                    'I'
                );
                break;
        }

        if ($desdelote != '') {
            $articulo_query = $articulo_query->where(function ($q) use ($desdelote, $hastalote) {
                $q->whereBetween('articulo_movimiento.lote', [$desdelote, $hastalote])
                    ->orWhereIn('articulo_movimiento.ordentrabajo_id', function ($sub) use ($desdelote, $hastalote) {
                        $sub->select('id')
                            ->from('ordentrabajo')
                            ->whereBetween('codigo', [$desdelote, $hastalote]);
                    });
            });
        }

        if ($agrupaBucket) {
            $groupBy = [
                'articulo_movimiento.ot_bucket_id',
                DB::raw('CASE WHEN articulo_movimiento.ot_bucket_id > 0 THEN 0 ELSE articulo_movimiento.lote END'),
                'articulo_movimiento.deposito_id',
                'articulo_movimiento.articulo_id',
                'articulo_movimiento.combinacion_id',
                'articulo_movimiento_talle.talle_id',
            ];
        } else {
            $groupBy = [
                'articulo_movimiento.ordentrabajo_id',
                'articulo_movimiento.deposito_id',
                'articulo_movimiento.articulo_id',
                'articulo_movimiento.combinacion_id',
                'articulo_movimiento.lote',
                'articulo_movimiento_talle.talle_id',
            ];
            if (MovimientoStockClaveFerliSupport::columnasDisponibles()) {
                $groupBy[] = 'articulo_movimiento.ot_bucket_id';
            }
        }
        if ($agrupaModulo) {
            // Una fila por movimiento: el alta y cada picking (pedido) no se netean entre sí.
            $groupBy[] = 'articulo_movimiento.modulo_id';
            $groupBy[] = 'articulo_movimiento.id';
        }

        // El GROUP BY de todos los talles desborda el temporal de 16 MB y pasa a disco.
        $filas = ConsultaTmpAmpliaSupport::durante(function () use ($articulo_query, $groupBy) {
            return $articulo_query
                ->groupBy($groupBy)
                ->havingRaw('ABS(SUM(articulo_movimiento_talle.cantidad)) > 0.0001')
                ->toBase()
                ->get();
        });

        // MOVIMIENTOS deja una fila por movimiento (~225 mil). El map anterior
        // retenía la colección cruda y la enriquecida a la vez y cortaba en 512 MB.
        $enriquecidas = $this->enriquecerFilasRepStockOt($filas);
        unset($filas);

        return $enriquecidas;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, object>  $filas
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function enriquecerFilasRepStockOt($filas)
    {
        if ($filas->isEmpty()) {
            return collect();
        }

        $articuloIds = $filas->pluck('articulo_id')->unique()->filter()->values()->all();
        $combinacionIds = $filas->pluck('combinacion_id')->unique()->filter()->values()->all();
        $talleIds = $filas->pluck('talle_id')->unique()->filter()->values()->all();
        $depositoIds = $filas->pluck('deposito_id')->unique()->filter()->values()->all();
        $otIds = $filas->pluck('ordentrabajo_id')->unique()->filter()->values()->all();
        $pcIds = $filas->pluck('pedido_combinacion_id')->unique()->filter()->values()->all();

        $articulos = $articuloIds === [] ? collect() : DB::table('articulo')->whereIn('id', $articuloIds)->get(['id', 'sku', 'linea_id', 'mventa_id'])->keyBy('id');
        $lineas = DB::table('linea')->whereIn('id', $articulos->pluck('linea_id')->unique()->filter()->all() ?: [0])->pluck('nombre', 'id');
        $marcas = DB::table('mventa')->whereIn('id', $articulos->pluck('mventa_id')->unique()->filter()->all() ?: [0])->pluck('nombre', 'id');
        $combinaciones = $combinacionIds === [] ? collect() : DB::table('combinacion')->whereIn('id', $combinacionIds)->get(['id', 'foto', 'codigo', 'nombre', 'estado'])->keyBy('id');
        $talles = $talleIds === [] ? collect() : DB::table('talle')->whereIn('id', $talleIds)->pluck('nombre', 'id');
        $depositos = $depositoIds === [] ? collect() : DB::table('depmae')->whereIn('id', $depositoIds)->get(['id', 'codigo', 'nombre'])->keyBy('id');
        $ots = $otIds === [] ? collect() : DB::table('ordentrabajo')->whereIn('id', $otIds)->pluck('codigo', 'id');
        $pedidos = $pcIds === [] ? collect() : DB::table('pedido_combinacion')->whereIn('id', $pcIds)->pluck('pedido_id', 'id');

        $salida = [];
        foreach ($filas as $row) {
            $articulo = $articulos->get((int) $row->articulo_id);
            $combinacion = $combinaciones->get((int) $row->combinacion_id);
            $deposito = $depositos->get((int) $row->deposito_id);
            $pcId = (int) ($row->pedido_combinacion_id ?? 0);

            $salida[] = [
                'ordentrabajo_id' => (int) ($row->ordentrabajo_id ?? 0),
                'ordentrabajo_codigo' => $ots->get((int) ($row->ordentrabajo_id ?? 0)),
                'deposito_id' => (int) ($row->deposito_id ?? 0),
                'foto' => $combinacion?->foto,
                'nombrelinea' => $articulo ? ($lineas[$articulo->linea_id] ?? '') : '',
                'sku' => $articulo?->sku ?? '',
                'combinacion_id' => (int) ($row->combinacion_id ?? 0),
                'codigocombinacion' => $combinacion?->codigo ?? '',
                'nombrecombinacion' => $combinacion?->nombre ?? '',
                'nombremarca' => $articulo ? ($marcas[$articulo->mventa_id] ?? '') : '',
                'estado' => $combinacion?->estado ?? '',
                'lote' => $row->lote,
                'talle_id' => (int) ($row->talle_id ?? 0),
                'nombretalle' => $talles[(int) ($row->talle_id ?? 0)] ?? '',
                'depositocodigo' => $deposito?->codigo ?? '',
                'depositonombre' => $deposito?->nombre ?? '',
                'articulo_id' => (int) ($row->articulo_id ?? 0),
                'cantidad' => (float) ($row->cantidad ?? 0),
                'precio' => $row->precio,
                'pedido' => $pcId > 0 ? ($pedidos[$pcId] ?? null) : null,
                'id' => (int) ($row->id ?? 0),
                'idmov' => (int) ($row->idmov ?? 0),
                'es_altap_excel' => (int) ($row->es_altap_excel ?? 0),
                'modulo_id' => (int) ($row->modulo_id ?? 0),
                'ot_bucket_id' => isset($row->ot_bucket_id) ? (int) $row->ot_bucket_id : null,
            ];
        }

        return collect($salida);
    }

    public function generaDatosOtEnProduccion(
        $estado,
        $mventa_id,
        $desdearticulo,
        $hastaarticulo,
        $desdelinea_id,
        $hastalinea_id,
        $desdecategoria_id,
        $hastacategoria_id,
        $desdelote,
        $hastalote,
        array $ordentrabajoIdsYaIncluidos
    ): Collection {
        $idsCierre = ReporteStockOtSituacionSupport::idsTareasCierre();
        $idsSinAvance = ReporteStockOtSituacionSupport::idsTareasSinAvanceFabricacion();

        // El overlay mira pocas OT sin movimiento. Resolver esos ids primero evita
        // recorrer combinaciones y tareas de toda la planta (~4 s, digest 18/12).
        $otIds = $this->idsOtEnProduccionSinMovimiento(
            $idsCierre,
            $idsSinAvance,
            $desdelote,
            $hastalote,
            $ordentrabajoIdsYaIncluidos
        );
        if ($otIds === []) {
            return collect();
        }

        $query = DB::table('ordentrabajo as ot')
            ->select(
                'ot.id as ordentrabajo_id',
                DB::raw('0 as deposito_id'),
                'combinacion.foto as foto',
                'linea.nombre as nombrelinea',
                'articulo.id as articulo_id',
                'articulo.sku as sku',
                'combinacion.id as combinacion_id',
                'combinacion.codigo as codigocombinacion',
                'combinacion.nombre as nombrecombinacion',
                'ot.codigo as ordentrabajo_codigo',
                DB::raw('0 as lote'),
                'pc.modulo_id as modulo_id',
                'pct.talle_id as talle_id',
                'talle.nombre as nombretalle',
                'pc.pedido_id as pedido',
                DB::raw('(ot.id * 100000 + pct.id) as id'),
                'pct.cantidad as cantidad',
                'pct.precio as precio'
            )
            ->join('ordentrabajo_combinacion_talle as oct', 'oct.ordentrabajo_id', '=', 'ot.id')
            ->join('pedido_combinacion_talle as pct', 'pct.id', '=', 'oct.pedido_combinacion_talle_id')
            ->join('pedido_combinacion as pc', 'pc.id', '=', 'pct.pedido_combinacion_id')
            ->join('articulo', 'articulo.id', '=', 'pc.articulo_id')
            ->join('combinacion', 'combinacion.id', '=', 'pc.combinacion_id')
            ->join('linea', 'linea.id', '=', 'articulo.linea_id')
            ->join('talle', 'talle.id', '=', 'pct.talle_id')
            // Solo OT del cliente STOCK (clientes comerciales no van al stock).
            ->whereIn('ot.id', $otIds)
            ->where('oct.cliente_id', ReporteStockOtSituacionSupport::clienteStockId())
            // Solo fabricación real en planta (no tipoot stock, no solo «pendiente»).
            ->whereRaw("UPPER(TRIM(COALESCE(ot.tipoot, ''))) <> 'S'")
            ->whereExists(function ($sub) use ($idsSinAvance) {
                $sub->select(DB::raw('1'))
                    ->from('ordentrabajo_tarea as ott')
                    ->whereColumn('ott.ordentrabajo_id', 'ot.id')
                    ->whereNotIn('ott.tarea_id', $idsSinAvance);
            })
            ->whereNotExists(function ($sub) use ($idsCierre) {
                $sub->select(DB::raw('1'))
                    ->from('ordentrabajo_tarea as ottc')
                    ->whereColumn('ottc.ordentrabajo_id', 'ot.id')
                    ->whereIn('ottc.tarea_id', $idsCierre);
            });
        // EMPAQUE cerrado (OT 29885): ya no está en planta.
        ReporteStockOtSituacionSupport::aplicarExcluirEmpaqueFinalizado($query, 'ot.id');
        $query
            // Ya tiene movimiento de stock (evita duplicar; sin IN gigante).
            ->whereNotExists(function ($sub) {
                $sub->select(DB::raw('1'))
                    ->from('articulo_movimiento as am')
                    ->whereColumn('am.ordentrabajo_id', 'ot.id');
            })
            ->whereBetween('articulo.linea_id', [$desdelinea_id, $hastalinea_id])
            ->whereBetween('articulo.categoria_id', [$desdecategoria_id, $hastacategoria_id]);

        if ($desdearticulo != '' && $hastaarticulo != '') {
            $query->whereBetween('articulo.descripcion', [$desdearticulo, $hastaarticulo]);
        }
        if ((int) $mventa_id !== 0) {
            $query->where('articulo.mventa_id', $mventa_id);
        }
        switch ($estado) {
            case 'ACTIVAS':
                $query->where(
                    \App\Support\Stock\CombinacionEstadoCanalSupport::columnaPorAmbito(
                        \App\Support\Stock\CombinacionEstadoCanalSupport::AMBITO_FABRICA
                    ),
                    'A'
                );
                break;
            case 'INACTIVAS':
                $query->where(
                    \App\Support\Stock\CombinacionEstadoCanalSupport::columnaPorAmbito(
                        \App\Support\Stock\CombinacionEstadoCanalSupport::AMBITO_FABRICA
                    ),
                    'I'
                );
                break;
        }
        if ($desdelote != '') {
            $query->whereBetween('ot.codigo', [$desdelote, $hastalote]);
        }

        return $query->get()->map(static function ($row) {
            return [
                'ordentrabajo_id' => (int) $row->ordentrabajo_id,
                'articulo_id' => (int) ($row->articulo_id ?? 0),
                'deposito_id' => 0,
                'foto' => $row->foto,
                'nombrelinea' => $row->nombrelinea,
                'sku' => $row->sku,
                'combinacion_id' => (int) ($row->combinacion_id ?? 0),
                'codigocombinacion' => $row->codigocombinacion,
                'nombrecombinacion' => $row->nombrecombinacion,
                'ordentrabajo_codigo' => $row->ordentrabajo_codigo,
                'lote' => 0,
                'modulo_id' => (int) $row->modulo_id,
                'talle_id' => (int) $row->talle_id,
                'nombretalle' => $row->nombretalle,
                'pedido' => $row->pedido,
                'id' => (int) $row->id,
                'cantidad' => (float) $row->cantidad,
                'precio' => $row->precio,
                'en_produccion_forzada' => true,
                'depositocodigo' => '',
                'depositonombre' => '',
            ];
        });
    }

    /**
     * @param  list<int>  $idsCierre
     * @param  list<int>  $idsSinAvance
     * @param  list<int>  $yaIncluidos
     * @return list<int>
     */
    private function idsOtEnProduccionSinMovimiento(
        array $idsCierre,
        array $idsSinAvance,
        $desdelote,
        $hastalote,
        array $yaIncluidos
    ): array {
        $query = DB::table('ordentrabajo as ot')
            ->whereRaw("UPPER(TRIM(COALESCE(ot.tipoot, ''))) <> 'S'")
            ->whereExists(function ($sub) {
                $sub->select(DB::raw('1'))
                    ->from('ordentrabajo_combinacion_talle as oct')
                    ->whereColumn('oct.ordentrabajo_id', 'ot.id')
                    ->where('oct.cliente_id', ReporteStockOtSituacionSupport::clienteStockId());
            })
            ->whereExists(function ($sub) use ($idsSinAvance) {
                $sub->select(DB::raw('1'))
                    ->from('ordentrabajo_tarea as ott')
                    ->whereColumn('ott.ordentrabajo_id', 'ot.id')
                    ->whereNotIn('ott.tarea_id', $idsSinAvance);
            })
            ->whereNotExists(function ($sub) use ($idsCierre) {
                $sub->select(DB::raw('1'))
                    ->from('ordentrabajo_tarea as ottc')
                    ->whereColumn('ottc.ordentrabajo_id', 'ot.id')
                    ->whereIn('ottc.tarea_id', $idsCierre);
            })
            // Subconsulta materializada: el NOT EXISTS correlacionado recorría
            // articulo_movimiento una vez por OT (~1 s).
            ->whereNotIn('ot.id', function ($sub) {
                $sub->select('ordentrabajo_id')
                    ->from('articulo_movimiento')
                    ->where('ordentrabajo_id', '>', 0);
            });
        ReporteStockOtSituacionSupport::aplicarExcluirEmpaqueFinalizado($query, 'ot.id');
        if ($desdelote != '') {
            $query->whereBetween('ot.codigo', [$desdelote, $hastalote]);
        }
        $yaIncluidos = array_values(array_filter(array_map('intval', $yaIncluidos)));
        if ($yaIncluidos !== []) {
            $query->whereNotIn('ot.id', $yaIncluidos);
        }

        return $query->pluck('ot.id')->map(static fn ($id) => (int) $id)->all();
    }

    public function leeStockPorLote($lote, $articulo_id, $combinacion_id)
    {
        $articulo_query = $this->model->select('articulo_movimiento.ordentrabajo_id as ordentrabajo_id',
            'articulo.sku as sku',
            'combinacion.id as combinacion_id',
            'combinacion.codigo as codigocombinacion',
            'combinacion.nombre as nombrecombinacion',
            'mventa.nombre as nombremarca',
            'combinacion.estado as estado',
            'articulo_movimiento.lote as lote',
            'articulo_movimiento.modulo_id as modulo_id',
            'articulo_movimiento_talle.talle_id as talle_id',
            'talle.nombre as nombretalle',
            'articulo_movimiento.tipotransaccion_id as tipotransaccion_id',
            'articulo_movimiento.deposito_id as deposito_id',
            'articulo_movimiento_talle.cantidad as cantidad',
            'articulo_movimiento_talle.precio as precio')
            ->join('articulo', 'articulo.id', 'articulo_movimiento.articulo_id')
            ->join('combinacion', 'combinacion.id', 'articulo_movimiento.combinacion_id')
            ->join('mventa', 'mventa.id', 'articulo.mventa_id')
            ->join('articulo_movimiento_talle', 'articulo_movimiento_talle.articulo_movimiento_id', 'articulo_movimiento.id')
            ->join('talle', 'talle.id', 'articulo_movimiento_talle.talle_id')
            ->where('articulo.id', '=', $articulo_id)
            ->where('combinacion.id', '=', $combinacion_id);

        // El alta de la OT puede estar en lote (hasta 24/09/2026) o en ordentrabajo_id
        // con lote 0. Leer una sola columna deja afuera la mitad del saldo del bucket.
        $otId = OtBucketStockSupport::otIdDeLote($lote, (int) $articulo_id, (int) $combinacion_id);
        $articulo_query->where(function ($q) use ($lote, $otId) {
            $q->where('articulo_movimiento.lote', '=', $lote);
            if ($otId > 0) {
                $q->orWhere(function ($w) use ($otId) {
                    $w->where('articulo_movimiento.ordentrabajo_id', $otId)
                        ->where('articulo_movimiento.lote', '=', 0);
                });
            }
        });

        return $articulo_query->orderBy('lote', 'ASC')->get();
    }

    public function leeMovimientosLotesArticuloCombinacion(int $articuloId, int $combinacionId, ?int $moduloId = null, ?string $texto = null)
    {
        $q = $this->model->select(
            'articulo_movimiento.lote as lote',
            'articulo_movimiento.ordentrabajo_id as ordentrabajo_id',
            'ordentrabajo.codigo as ordentrabajo_codigo',
            'articulo_movimiento.modulo_id as modulo_id',
            'articulo_movimiento.tipotransaccion_id as tipotransaccion_id',
            'articulo_movimiento.deposito_id as deposito_id',
            'articulo_movimiento_talle.cantidad as cantidad',
            'talle.nombre as nombretalle',
            'modulo.codigo as modulo_codigo',
            'modulo.nombre as modulo_nombre',
            'depmae.codigo as deposito_codigo',
            'depmae.nombre as deposito_nombre'
        )
            ->join('articulo_movimiento_talle', 'articulo_movimiento_talle.articulo_movimiento_id', 'articulo_movimiento.id')
            ->leftJoin('talle', 'talle.id', 'articulo_movimiento_talle.talle_id')
            ->leftJoin('modulo', 'modulo.id', 'articulo_movimiento.modulo_id')
            ->leftJoin('depmae', 'depmae.id', 'articulo_movimiento.deposito_id')
            ->leftJoin('ordentrabajo', 'ordentrabajo.id', 'articulo_movimiento.ordentrabajo_id')
            ->where('articulo_movimiento.articulo_id', $articuloId)
            ->where('articulo_movimiento.combinacion_id', $combinacionId);

        OtClienteCompartidoStockSupport::excluirConsumoFacturaCompanero($q);

        $q->where(function ($w) {
                $w->where(function ($l) {
                    $l->whereNotNull('articulo_movimiento.lote')
                        ->where('articulo_movimiento.lote', '<>', '')
                        ->where('articulo_movimiento.lote', '<>', '0');
                })->orWhere('articulo_movimiento.ordentrabajo_id', '>', 0);
            })
            ->orderBy('articulo_movimiento.lote')
            ->orderBy('articulo_movimiento.modulo_id');

        if ($moduloId && $moduloId > 0) {
            $q->where('articulo_movimiento.modulo_id', $moduloId);
        }

        $texto = trim((string) $texto);
        if ($texto !== '') {
            $like = '%'.$texto.'%';
            $q->where(function ($w) use ($like, $texto) {
                $w->where('articulo_movimiento.lote', 'like', $like)
                    ->orWhere('ordentrabajo.codigo', 'like', $like)
                    ->orWhere('modulo.codigo', 'like', $like)
                    ->orWhere('modulo.nombre', 'like', $like);
                if (ctype_digit($texto)) {
                    $w->orWhere('articulo_movimiento.lote', $texto)
                        ->orWhere('ordentrabajo.codigo', $texto);
                }
            });
        }

        return $q->get();
    }

    public function buscaLoteImportacion($lotestock_id)
    {
        $articulo_movimiento = $this->model->select('articulo_movimiento.loteimportacion_id as loteimportacion_id')
            ->where('articulo_movimiento.lote', '=', $lotestock_id)
            ->where('articulo_movimiento.loteimportacion_id', '>', 0)
            ->orderBy('articulo_movimiento.loteimportacion_id', 'ASC')
            ->get();

        return $articulo_movimiento;
    }
}
