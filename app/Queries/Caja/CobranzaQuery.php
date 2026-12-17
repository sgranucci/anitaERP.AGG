<?php

namespace App\Queries\Caja;

use App\Models\Caja\Cobranza;
use App\Repositories\Configuracion\MonedaRepositoryInterface;
use App\Support\Caja\CobranzaListadoColumnas;
use App\Support\Caja\CobranzaListadoFiltros;
use App\Support\Caja\CobranzaListadoVisual;
use App\Support\Caja\CobranzaOrigenFerliSupport;
use App\Support\Caja\CobranzaPromedioPagoSupport;
use App\Support\Database\SqlDialectSupport;
use App\Support\Listado\ListadoAgrupacionSupport;
use App\Support\Listado\ListadoCortesSupport;
use App\Support\Listado\ListadoOrdenamientoSupport;
use DB;
use Illuminate\Support\Collection;

class CobranzaQuery implements CobranzaQueryInterface
{
    protected $cobranzaModel;
    private $monedaRepository;

    /**
     * PostRepository constructor.
     *
     * @param Post $post
     */
    public function __construct(Cobranza $cobranzamodel,
                                MonedaRepositoryInterface $monedarepository)
    {
        $this->cobranzaModel = $cobranzamodel;
        $this->monedaRepository = $monedarepository;
    }

    public function first()
    {
        return $this->cobranzaModel->first();
    }

    public function all()
    {
        return $this->cobranzaModel->get();
    }

    public function allQuery(array $campos)
    {
        return $this->cobranzaModel->select($campos)->get();
    }

    // Lectura para index de cobranzas

    public function leeCobranza($busqueda, $caja_id, $flPaginando = null, ?string $fechaDesde = null, ?string $fechaHasta = null, ?array $qbe = null, string $origen = '', array $extra = [])
    {
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $cobranzas = $this->consulta($busqueda, $caja_id, $fechaDesde, $fechaHasta, $qbe, $origen, $extra);

        $sort = is_array($extra['sort'] ?? null) ? $extra['sort'] : [];
        if (CobranzaListadoFiltros::esOrdenReparto($extra)) {
            $cobranzas = $cobranzas->orderByRaw(SqlDialectSupport::coalesce(
                SqlDialectSupport::castEntero('transporte.codigo'),
                '0'
            ).' DESC');
            if ($sort !== []) {
                ListadoOrdenamientoSupport::aplicar(
                    $cobranzas,
                    $sort,
                    CobranzaListadoColumnas::camposOrdenables(),
                    null
                );
            }
            $cobranzas = $cobranzas->orderBy('cobranza.id', 'DESC');
        } elseif ($sort !== []) {
            ListadoOrdenamientoSupport::aplicar(
                $cobranzas,
                $sort,
                CobranzaListadoColumnas::camposOrdenables(),
                ['campo' => 'id', 'dir' => ListadoOrdenamientoSupport::DIR_DESC]
            );
        } else {
            $cobranzas = $cobranzas->orderby('cobranza.id', 'DESC');
        }

        if (isset($flPaginando))
        {
            if ($flPaginando)
                $cobranzas = $cobranzas->paginate(10);
            else
                $cobranzas = $cobranzas->get();
        }
        else
            $cobranzas = $cobranzas->get();

        CobranzaPromedioPagoSupport::aplicar($cobranzas);

        return $cobranzas;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public function cortes(array $filtros): array
    {
        $campos = CobranzaListadoVisual::campos();

        return ListadoCortesSupport::calcular(
            $this->consulta(
                (string) ($filtros['busqueda'] ?? ''),
                0,
                $filtros['fecha_desde'] ?? null,
                $filtros['fecha_hasta'] ?? null,
                is_array($filtros['qbe'] ?? null) ? $filtros['qbe'] : null,
                (string) ($filtros['origen'] ?? ''),
                $filtros
            ),
            ListadoAgrupacionSupport::normalizar($filtros['agrupar'] ?? [], $campos),
            $campos,
            'cobranza.id',
            static fn (object $row, string $key): string => trim((string) ($row->{$key} ?? '')),
            null,
            [],
            CobranzaListadoVisual::medidas()
        );
    }

    /**
     * Subtotales por reparto del universo filtrado (para fila amarilla al ordenar Por reparto).
     *
     * @param  array<string, mixed>  $extra
     * @return Collection<string, object>
     */
    public function totalesIndexPorReparto(string $busqueda, ?string $fechaDesde, ?string $fechaHasta, ?array $qbe, string $origen, array $extra): Collection
    {
        $query = $this->consultaAgregado($busqueda, $fechaDesde, $fechaHasta, $qbe, $origen, $extra);

        $select = [
            'cobranza.transporte_id',
            'transporte.codigo as codigotransporte',
            'transporte.nombre as nombretransporte',
            DB::raw('COUNT(DISTINCT cobranza.id) as cantidad_comprobantes'),
            DB::raw('COALESCE(SUM(cobranza.monto), 0) as monto'),
            DB::raw($this->sqlUltimoCobranzaIdPorReparto($extra).' as ultimo_cobranza_id'),
        ];

        return $query
            ->select($select)
            ->groupBy('cobranza.transporte_id', 'transporte.codigo', 'transporte.nombre')
            ->get()
            ->keyBy(static fn ($row) => (string) ((int) ($row->transporte_id ?? 0)));
    }

    /**
     * Totales del rango filtrado (todas las cobranzas del filtro, no solo la página).
     *
     * @param  array<string, mixed>  $extra
     * @return object{cantidad_comprobantes: int, monto: float}
     */
    public function totalesIndexRango(string $busqueda, ?string $fechaDesde, ?string $fechaHasta, ?array $qbe, string $origen, array $extra): object
    {
        $row = $this->consultaAgregado($busqueda, $fechaDesde, $fechaHasta, $qbe, $origen, $extra)
            ->select([
                DB::raw('COUNT(DISTINCT cobranza.id) as cantidad_comprobantes'),
                DB::raw('COALESCE(SUM(cobranza.monto), 0) as monto'),
            ])
            ->first();

        return (object) [
            'cantidad_comprobantes' => (int) ($row->cantidad_comprobantes ?? 0),
            'monto' => (float) ($row->monto ?? 0),
        ];
    }

    /**
     * Query base sin select/eager load (para agregados).
     *
     * @param  array<string, mixed>  $extra
     */
    private function consultaAgregado(string $busqueda, ?string $fechaDesde, ?string $fechaHasta, ?array $qbe, string $origen, array $extra)
    {
        $query = $this->consulta($busqueda, 0, $fechaDesde, $fechaHasta, $qbe, $origen, $extra);
        $query->getQuery()->orders = null;
        $query->setEagerLoads([]);

        return $query;
    }

    /**
     * Última cobranza del grupo en el orden visual (id DESC por defecto).
     *
     * @param  array<string, mixed>  $extra
     */
    private function sqlUltimoCobranzaIdPorReparto(array $extra): string
    {
        $ordenSql = $this->ordenSqlDentroDeReparto($extra);
        $listaIds = SqlDialectSupport::textosEnOrden('cobranza.id', $ordenSql, ',');

        if (SqlDialectSupport::esPostgres()) {
            return '(ARRAY_AGG(cobranza.id ORDER BY '.$ordenSql.'))[COUNT(cobranza.id)]';
        }

        return 'CAST(SUBSTRING_INDEX('.$listaIds.", ',', -1) AS UNSIGNED)";
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function ordenSqlDentroDeReparto(array $extra): string
    {
        $sort = is_array($extra['sort'] ?? null) ? $extra['sort'] : [];
        $campos = CobranzaListadoColumnas::camposOrdenables();
        $partes = [];
        foreach ($sort as $criterio) {
            $campo = (string) ($criterio['campo'] ?? '');
            if (! isset($campos[$campo])) {
                continue;
            }
            $columna = (string) $campos[$campo]['column'];
            if (! ListadoOrdenamientoSupport::esColumnaSqlSegura($columna)) {
                continue;
            }
            $dir = strtoupper((string) ($criterio['dir'] ?? 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
            $partes[] = $columna.' '.$dir;
        }
        $partes[] = 'cobranza.id DESC';

        return implode(', ', $partes);
    }

    private function consulta($busqueda, $caja_id, ?string $fechaDesde, ?string $fechaHasta, ?array $qbe, string $origen = '', array $extra = [])
    {
        $select = [
            'cobranza.id as id',
            'cobranza.empresa_id as empresa',
            'empresa.nombre as nombreempresa',
            'cobranza.numerotransaccion as numerotransaccion',
            'cobranza.tipotransaccion_caja_id as tipotransaccion_caja_id',
            'tipotransaccion_caja.nombre as nombretipotransaccion_caja',
            'tipotransaccion_caja.abreviatura as abreviaturatipotransaccion_caja',
            'cobranza.fecha as fecha',
            'cliente.nombre as nombrecliente',
            'cobranza.detalle as detalle',
            'cobranza.estado as estado',
            'cobranza.monto as monto',
            'cobranza.moneda_id as moneda_id',
            'moneda.abreviatura as abreviatura_moneda',
            'cobranza.transporte_id as transporte_id',
            'transporte.codigo as codigoreparto',
            'transporte.nombre as nombrereparto',
        ];

        $cobranzas = $this->cobranzaModel->select($select)
                                ->join('tipotransaccion_caja', 'tipotransaccion_caja.id', '=', 'cobranza.tipotransaccion_caja_id')
                                ->join('empresa', 'empresa.id', '=', 'cobranza.empresa_id')
                                ->leftjoin('cliente', 'cliente.id', '=', 'cobranza.cliente_id')
                                ->leftJoin('moneda', 'moneda.id', '=', 'cobranza.moneda_id')
                                ->leftJoin('transporte', 'transporte.id', '=', 'cobranza.transporte_id')
                                ->with('monedas')
                                ->with('cobranza_estados')
                                ->with('cobranza_comprobantes')
                                ->with('cobranza_retenciones')
                                ->with('caja_movimientos')
                                ->with('cheques')
                                ->with('asientos');
        if ($caja_id > 0)
        {
            $cobranzas = $cobranzas->where('cobranza.caja_id', $caja_id);
        }

        $busqueda = trim((string) $busqueda);
        if ($busqueda !== '') {
            $like = '%'.$busqueda.'%';
            $cobranzas = $cobranzas->where(function ($q) use ($busqueda, $like) {
                $q->where('empresa.nombre', 'like', $like)
                    ->orWhere('tipotransaccion_caja.nombre', 'like', $like)
                    ->orWhere('tipotransaccion_caja.abreviatura', 'like', $like)
                    ->orWhere('cobranza.estado', 'like', $like)
                    ->orWhere('cobranza.detalle', 'like', $like)
                    ->orWhere('cliente.nombre', 'like', $like)
                    ->orWhere('transporte.codigo', 'like', $like)
                    ->orWhere('transporte.nombre', 'like', $like)
                    ->orWhere('cobranza.numerotransaccion', '=', $busqueda)
                    ->orWhere('cobranza.fecha', '=', $busqueda);

                if (ctype_digit($busqueda)) {
                    $q->orWhere('transporte.codigo', '=', $busqueda);
                }
            });
        }

        if ($fechaDesde) {
            $cobranzas = $cobranzas->where('cobranza.fecha', '>=', $fechaDesde);
        }
        if ($fechaHasta) {
            $cobranzas = $cobranzas->where('cobranza.fecha', '<=', $fechaHasta);
        }

        // Un solo recorrido del árbol: claves del workbench (CobranzaListadoColumnas) y,
        // si no existen, las del click de gráfico (CobranzaListadoVisual) con igualdad exacta.
        // Aplicar además CobranzaListadoVisual::aplicarQbe duplicaría criterios (estado/moneda
        // existen en ambos) y rompería los grupos OR/NOT.
        if ($qbe === null && is_array($extra['qbe'] ?? null)) {
            $qbe = $extra['qbe'];
        }
        CobranzaListadoFiltros::aplicarQbe($cobranzas, $qbe);
        CobranzaOrigenFerliSupport::aplicar($cobranzas, $origen);
        CobranzaListadoFiltros::aplicarEmpresaEstado($cobranzas, $extra);
        CobranzaListadoFiltros::aplicarFiltroReparto($cobranzas, $extra);

        return $cobranzas;
    }

}

