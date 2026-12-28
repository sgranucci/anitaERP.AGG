<?php

namespace App\Queries\Ventas;

use App\Support\Database\SqlDialectSupport;
use App\Models\Ventas\Pedido;
use App\Models\Stock\Capeart;
use App\Models\Stock\Avioart;
use Illuminate\Support\Collection;
use App\Repositories\Ventas\VendedorRepositoryInterface;
use App\Support\Ventas\PedidoListadoFiltros;
use App\Support\Ventas\PedidoEstadoErpSupport;
use App\Support\Ventas\PedidoFacturaAnitaArchivosSupport;
use App\Support\Ventas\ClienteDespachoSupport;
use DB;

class PedidoQuery implements PedidoQueryInterface
{
    protected $model;
    protected $vendedorRepository;  // Repositorio de vendedores
    /**
     * PostRepository constructor.
     *
     * @param Post $post
     */
    public function __construct(Pedido $pedido, VendedorRepositoryInterface $vendedorRepository)
    {
        $this->model = $pedido;
        $this->vendedorRepository = $vendedorRepository;
    }

    public function allPedidoIndex($cliente_id, $opcion)
    {
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $pedidos = $this->model->with('clientes:id,nombre')->with('mventas:id,nombre')
                                ->orderBy('pedido.id','desc')
                                ->with('pedido_combinaciones')
                                ->with('pedido_articulos')
                                ->get();
        return $pedidos;
    }
    
    public function allPedidoIndexPaginando($busqueda, $estado, $reparto, $fechaentrega)
    {
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        return $this->aplicarOrdenIndexPorReparto(
            $this->queryPedidoIndexListado($busqueda, $estado, $reparto, $fechaentrega)
                ->with('pedido_articulos')
        )->paginate(10);
    }

    public function allPedidoIndexSinPaginar($busqueda, $estado = '', $reparto = '', $fechaentrega = '')
    {
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        return $this->aplicarOrdenIndexPorReparto(
            $this->queryPedidoIndexListado($busqueda, $estado, $reparto, $fechaentrega)
                ->with('pedido_articulos')
        )->get();
    }

    public function allPedidoIndexListadoCursor($busqueda, $estado = '', $reparto = '', $fechaentrega = '')
    {
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        return $this->aplicarOrdenIndexPorReparto(
            $this->queryPedidoIndexListado($busqueda, $estado, $reparto, $fechaentrega)
        )->cursor();
    }

    /**
     * Index con filtros inteligentes (El Bierzo / AGG).
     *
     * @param  array<string, mixed>  $filtros
     */
    public function allPedidoIndexFiltros(array $filtros, bool $flPaginando = true)
    {
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $query = $this->aplicarOrdenIndexPorReparto(
            $this->queryPedidoIndexFiltros($filtros)
                ->with('pedido_articulos')
                ->with(['clientes' => static function ($clientes): void {
                    $clientes->select('id', 'codigo', 'nombre', 'estado', 'tiposuspension_id', 'leyenda');
                }])
                ->with(['ventas' => static function ($ventas): void {
                    $ventas->select('id', 'pedido_id', 'codigo', 'puntoventa_id');
                }])
                ->with(['remitos' => static function ($remitos): void {
                    $remitos->select('id', 'pedido_id', 'codigo', 'numero', 'letra', 'tipocomprobante');
                }])
        );

        return $flPaginando ? $query->paginate(10) : $query->get();
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function allPedidoIndexFiltrosCursor(array $filtros)
    {
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        return $this->aplicarOrdenIndexPorReparto(
            $this->queryPedidoIndexFiltros($filtros)
        )->cursor();
    }

    /**
     * Totales de kilos y cantidad por reparto (mismos filtros que el index).
     * `ultimo_pedido_id` es el último del grupo en el orden del listado (código DESC, id DESC).
     *
     * @param  array<string, mixed>  $filtros
     * @return Collection<string, object>
     */
    public function totalesPedidoIndexPorReparto(array $filtros): Collection
    {
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        return $this->queryPedidoIndexFiltros($filtros)
            ->leftJoin('pedido_articulo', 'pedido_articulo.pedido_id', '=', 'pedido.id')
            ->select(
                'pedido.transporte_id',
                'transporte.codigo as codigotransporte',
                'transporte.nombre as nombretransporte',
                DB::raw('COUNT(DISTINCT pedido.id) as cantidad_pedidos'),
                DB::raw('COALESCE(SUM(pedido_articulo.caja), 0) as caja'),
                DB::raw('COALESCE(SUM(pedido_articulo.pieza), 0) as pieza'),
                DB::raw('COALESCE(SUM(pedido_articulo.kilo), 0) as kilo'),
                DB::raw('COALESCE(SUM(pedido_articulo.pesada), 0) as pesada'),
                DB::raw('MIN(pedido.id) as ultimo_pedido_id'),
            )
            ->groupBy('pedido.transporte_id', 'transporte.codigo', 'transporte.nombre')
            ->get()
            ->keyBy(static fn ($row) => (string) ((int) ($row->transporte_id ?? 0)));
    }

    /**
     * Conteos de facturas visibles y pedidos facturables por reparto (mismos filtros del index).
     *
     * @param  array<string, mixed>  $filtros
     * @return Collection<string, object>
     */
    public function accionesPedidoIndexPorReparto(array $filtros): Collection
    {
        $base = $this->queryPedidoIndexFiltros($filtros);
        $idsDivision = PedidoFacturaAnitaArchivosSupport::idsPuntoVentaDivision();
        $clienteDespachoId = ClienteDespachoSupport::circuitoHabilitado()
            ? ClienteDespachoSupport::id()
            : 0;

        $ventas = (clone $base)
            ->join('venta', 'venta.pedido_id', '=', 'pedido.id')
            ->where('venta.codigo', 'like', 'FAC%')
            ->when($idsDivision !== [], static function ($q) use ($idsDivision): void {
                $q->whereNotIn('venta.puntoventa_id', $idsDivision);
            })
            ->select(
                'pedido.transporte_id',
                DB::raw('COUNT(DISTINCT venta.id) as cantidad_ventas')
            )
            ->groupBy('pedido.transporte_id')
            ->get()
            ->keyBy(static fn ($row) => (string) ((int) ($row->transporte_id ?? 0)));

        $facturables = (clone $base)
            ->join('pedido_articulo', 'pedido_articulo.pedido_id', '=', 'pedido.id')
            ->where('pedido.estadopedido', 'Pendiente')
            ->where('pedido.estado', '!=', PedidoEstadoErpSupport::TRANSFERIDO)
            ->when($clienteDespachoId > 0, static function ($q) use ($clienteDespachoId): void {
                $q->where('pedido.cliente_id', '!=', $clienteDespachoId);
            })
            ->where(function ($q): void {
                $q->where('pedido_articulo.estado', PedidoEstadoErpSupport::PENDIENTE)
                    ->orWhere('pedido_articulo.estado', '0');
            })
            ->where('pedido_articulo.pesada', '>', 0)
            ->select(
                'pedido.transporte_id',
                DB::raw('COUNT(DISTINCT pedido.id) as cantidad_facturables'),
                DB::raw('MIN(pedido.id) as pedido_id_desde'),
                DB::raw('MAX(pedido.id) as pedido_id_hasta'),
                DB::raw('MIN(pedido.codigo) as codigo_desde'),
                DB::raw('MAX(pedido.codigo) as codigo_hasta')
            )
            ->groupBy('pedido.transporte_id')
            ->get()
            ->keyBy(static fn ($row) => (string) ((int) ($row->transporte_id ?? 0)));

        $claves = $ventas->keys()->merge($facturables->keys())->unique();

        return $claves->mapWithKeys(function ($clave) use ($ventas, $facturables) {
            $v = $ventas->get($clave);
            $f = $facturables->get($clave);

            return [
                (string) $clave => (object) [
                    'transporte_id' => (int) $clave,
                    'cantidad_ventas' => (int) ($v->cantidad_ventas ?? 0),
                    'cantidad_facturables' => (int) ($f->cantidad_facturables ?? 0),
                    'pedido_id_desde' => (int) ($f->pedido_id_desde ?? 0),
                    'pedido_id_hasta' => (int) ($f->pedido_id_hasta ?? 0),
                    'codigo_desde' => (string) ($f->codigo_desde ?? ''),
                    'codigo_hasta' => (string) ($f->codigo_hasta ?? ''),
                ],
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return list<int>
     */
    public function ventaIdsIndexPorReparto(array $filtros, int $transporteId): array
    {
        $idsDivision = PedidoFacturaAnitaArchivosSupport::idsPuntoVentaDivision();

        return $this->queryPedidoIndexFiltros($filtros)
            ->join('venta', 'venta.pedido_id', '=', 'pedido.id')
            ->where('pedido.transporte_id', $transporteId)
            ->where('venta.codigo', 'like', 'FAC%')
            ->when($idsDivision !== [], static function ($q) use ($idsDivision): void {
                $q->whereNotIn('venta.puntoventa_id', $idsDivision);
            })
            ->orderBy('venta.id')
            // La consulta base selecciona pedido.id as id: hay que reemplazarla para no leer el id del pedido.
            ->select('venta.id as venta_factura_id')
            ->pluck('venta_factura_id')
            ->map(static fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return list<int>
     */
    public function pedidoIdsIndexPorReparto(array $filtros, int $transporteId): array
    {
        return $this->queryPedidoIndexFiltros($filtros)
            ->where('pedido.transporte_id', $transporteId)
            ->orderBy('pedido.id')
            ->pluck('pedido.id')
            ->map(static fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function pedidosIndexPorReparto(array $filtros, int $transporteId)
    {
        $ids = $this->pedidoIdsIndexPorReparto($filtros, $transporteId);

        if ($ids === []) {
            return $this->model->newQuery()->whereRaw('1 = 0')->get();
        }

        return $this->model->newQuery()
            ->with(['pedido_articulos', 'clientes', 'transportes'])
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    private function queryPedidoIndexFiltros(array $filtros)
    {
        $vendedores = $this->vendedorRepository->leeVendedoresAsociados();

        $pedidos = $this->model->select(
            'pedido.id as id',
            'pedido.fecha as fecha',
            'pedido.fechaentrega as fechaentrega',
            'cliente.nombre as nombrecliente',
            'pedido.codigo as codigo',
            'pedido.estadopedido as estado',
            'pedido.estado as estado_erp',
            'pedido.origen as origen',
            'pedido.cliente_id as cliente_id',
            'pedido.transporte_id as transporte_id',
            'transporte.nombre as nombretransporte',
            'transporte.codigo as codigotransporte',
            DB::raw("'".addslashes((string) config('app.empresa'))."' as nombreempresa")
        )
            ->join('cliente', 'cliente.id', '=', 'pedido.cliente_id')
            ->leftJoin('transporte', 'transporte.id', '=', 'pedido.transporte_id');

        if (count($vendedores) > 0) {
            $pedidos = $pedidos->whereIn('cliente.vendedor_id', $vendedores);
        }

        PedidoListadoFiltros::aplicar($pedidos, $filtros);

        return $pedidos;
    }

    /**
     * El Bierzo procesa por reparto: código numérico de mayor a menor, sin reparto al final.
     */
    private function aplicarOrdenIndexPorReparto($query)
    {
        return $query
            ->orderByRaw(SqlDialectSupport::coalesce(
                SqlDialectSupport::castEntero('transporte.codigo'),
                '0'
            ).' DESC')
            ->orderBy('pedido.id', 'desc');
    }

    /**
     * @param  array<int, mixed>|string  $reparto
     */
    private function queryPedidoIndexListado($busqueda, $estado = '', $reparto = '', $fechaentrega = '')
    {
        $vendedores = $this->vendedorRepository->leeVendedoresAsociados();

        $pedidos = $this->model->select(
            'pedido.id as id',
            'pedido.fecha as fecha',
            'pedido.fechaentrega as fechaentrega',
            'cliente.nombre as nombrecliente',
            'pedido.codigo as codigo',
            'pedido.estadopedido as estado',
            'pedido.transporte_id as transporte_id',
            'transporte.nombre as nombretransporte',
            'transporte.codigo as codigotransporte',
            DB::raw("'".addslashes((string) config('app.empresa'))."' as nombreempresa")
        )
            ->join('cliente', 'cliente.id', '=', 'pedido.cliente_id')
            ->leftJoin('transporte', 'transporte.id', '=', 'pedido.transporte_id');

        if ($estado != '') {
            $pedidos = $pedidos->where('pedido.estadopedido', $estado);
        }

        if (count($vendedores) > 0) {
            $pedidos = $pedidos->whereIn('cliente.vendedor_id', $vendedores);
        }

        if (isset($reparto[0]) && $reparto[0] != '') {
            if (specialChars($reparto[0], '/')) {
                $repartos = explode('/', $reparto[0]);
                $pedidos = $pedidos->whereBetween('transporte.codigo', $repartos);
            } elseif (specialChars($reparto[0], ',;')) {
                $repartos = explode(',', $reparto[0]);
                if (count($repartos) == 0) {
                    $repartos = explode(';', $reparto[0]);
                }
                $pedidos = $pedidos->whereIn('transporte.codigo', $repartos);
            } else {
                $pedidos = $pedidos->where('transporte.codigo', $reparto[0]);
            }
        }

        if ($fechaentrega != '') {
            if (gettype($fechaentrega) != 'string') {
                $pedidos = $pedidos->where('pedido.fechaentrega', '>=', $fechaentrega->format('Y-m-d'));
            } else {
                $fechasEntrega = explode('/', $fechaentrega);
                $pedidos = $pedidos->whereBetween('pedido.fechaentrega', $fechasEntrega);
            }
        }

        if ($busqueda !== null && $busqueda !== '') {
            $pedidos = $pedidos->where(function ($query) use ($busqueda) {
                $query->orwhere('cliente.nombre', 'like', '%'.$busqueda.'%')
                    ->orwhere('pedido.fecha', $busqueda)
                    ->orwhere('pedido.id', $busqueda)
                    ->orWhere('pedido.estadopedido', 'like', '%'.$busqueda.'%')
                    ->orWhere('transporte.nombre', 'like', '%'.$busqueda.'%');
            });
        }

        return $pedidos;
    }
                
    public function allPendiente($cliente_id = null)
    {
		if ($cliente_id)
			$mod = $this->model->with('clientes:id,nombre')->with('mventas:id,nombre')->with('transportes:id,nombre')->with('pedido_combinaciones')->where('estado','P')->where('cliente_id',$cliente_id)->get();
		else
			$mod = $this->model->with('clientes:id,nombre')->with('mventas:id,nombre')->with('transportes:id,nombre')->with('pedido_combinaciones')->where('estado','P')->get();

		return $mod;
    }

    public function allPendienteOt($articulo_id, $combinacion_id)
    {
		$mod = $this->model->with('clientes:id,nombre')
                ->with('mventas:id,nombre')
                ->with('transportes:id,nombre')
				->withWhereHasOtArticuloCombinacion($articulo_id, $combinacion_id)
				->get();

		return $mod;
    }

    public function leePedidoporCodigo($codigo)
    {
        return $this->model->select('id')->where('codigo' , $codigo)->first();
    }

    public function leePedidoporId($id)
    {
        $mod = $this->model->with('clientes:id,nombre,codigo,coeficienteextra')->with('mventas:id,nombre')->with('transportes')->with('vendedores')->with('zonavtas')->with('pedido_articulos')->where('id',$id)->get();

        return $mod;
    }

    public function first()
    {
        return $this->model->first();
    }

    public function all()
    {
        return $this->model->with('pedido_combinaciones')->get();
    }

    public function findPorRangoFecha($tipolistado, $mventa_id, $desdefecha, $hastafecha, 
                                $desdevendedor_id, $hastavendedor_id,
                                $desdecliente_id, $hastacliente_id,
                                $desdearticulo_id, $hastaarticulo_id,
                                $desdelinea_id, $hastalinea_id,
                                $desdefondo_id, $hastafondo_id)
    {
        $pedido = $this->model
                        ->select('pedido.*','pedido_combinacion.*',
                                'pedido_combinacion.id as pedido_combinacion_id',
                                'pedido_combinacion_talle.talle_id as talle_id',
                                'talle.nombre as nombretalle',
                                'pedido_combinacion_talle.cantidad as cantidadportalle',
                                'articulo.linea_id as linea_id',
                                'articulo.sku as sku',
                                'articulo.id as articulo_id',
                                'articulo.descripcion as nombrearticulo',
                                'articulo.mventa_id as mventa_id',
                                'combinacion.nombre as nombrecombinacion',
                                'combinacion.fondo_id as fondo_id',
                                'combinacion.colorfondo_id as colorfondo_id',
                                'linea.nombre as nombrelinea',
                                'fondo.nombre as nombrefondo',
                                'cliente.id as cliente_id',
                                'cliente.nombre as nombrecliente',
                                'cliente.codigo as codigocliente',
                                'tiposuspensioncliente.nombre as estadocliente',
                                'ordentrabajo.id as ordentrabajo_id',
                                'ordentrabajo.codigo as codigoot',
                                'vendedor.id as vendedor_id',
                                'vendedor.nombre as nombrevendedor',
                                'color.nombre as nombrecolorfondo')
                        ->with('clientes:id,nombre')
                        ->with('mventas:id,nombre')
                        ->join('pedido_combinacion', 'pedido_combinacion.pedido_id', '=', 'pedido.id')
                        ->leftjoin('pedido_combinacion_talle', 'pedido_combinacion_talle.pedido_combinacion_id', '=', 'pedido_combinacion.id')
                        ->leftjoin('ordentrabajo_combinacion_talle', 'ordentrabajo_combinacion_talle.pedido_combinacion_talle_id', '=', 'pedido_combinacion_talle.id')
                        ->leftjoin('ordentrabajo', 'ordentrabajo.id', '=', 'ordentrabajo_combinacion_talle.ordentrabajo_id')
                        ->join('articulo', 'articulo.id', '=', 'pedido_combinacion.articulo_id')
                        ->join('combinacion', 'combinacion.id', '=', 'pedido_combinacion.combinacion_id')
                        ->join('linea', 'linea.id', '=', 'articulo.linea_id')
                        ->join('talle', 'talle.id', '=', 'pedido_combinacion_talle.talle_id')
                        ->leftjoin('fondo', 'fondo.id', '=', 'combinacion.fondo_id')
                        ->join('cliente', 'cliente.id', '=', 'pedido.cliente_id')
                        ->leftjoin('tiposuspensioncliente', 'tiposuspensioncliente.id', 'cliente.tiposuspension_id')
                        ->leftjoin('vendedor', 'vendedor.id', '=', 'pedido.vendedor_id')
                        ->leftjoin('color', 'color.id', '=', 'combinacion.colorfondo_id')
                        ->whereBetween('pedido.fecha', [$desdefecha, $hastafecha])
                        ->whereBetween('pedido.cliente_id', [$desdecliente_id, $hastacliente_id])
                        ->whereBetween('pedido.vendedor_id', [$desdevendedor_id, $hastavendedor_id])
                        ->whereBetween('pedido_combinacion.articulo_id', [$desdearticulo_id, $hastaarticulo_id])
                        ->whereBetween('linea.id', [$desdelinea_id, $hastalinea_id]);

        if ($desdefondo_id != 0 || $hastafondo_id != 99999999)
            $pedido = $pedido->whereBetween('combinacion.fondo_id', [$desdefondo_id, $hastafondo_id]);

        // Selecciona marca
        if ($mventa_id > 0)
            $pedido = $pedido->where('articulo.mventa_id', $mventa_id);

        switch($tipolistado)
        {
            case 'CLIENTE':
                $pedido = $pedido->orderBy('pedido.cliente_id')
                            ->orderBy('pedido_combinacion.id')->get();
                break;
            case 'ARTICULO':
                $pedido = $pedido->orderBy('sku')
                            ->orderBy('nombrecombinacion')
                            ->orderBy('pedido_combinacion.id')->get();
                break;
            case 'LINEA':
                $pedido = $pedido->orderBy('articulo.linea_id')
                            ->orderBy('pedido_combinacion.id')->get();
                break;
            case 'VENDEDOR':
                $pedido = $pedido->orderBy('pedido.vendedor_id')
                            ->orderBy('pedido_combinacion.id')->get();
                break;
            case 'FONDO':
                $pedido = $pedido->orderBy('combinacion.fondo_id')
                            ->orderBy('combinacion.colorfondo_id')
                            ->orderBy('pedido_combinacion.id')->get();
                break;
        }
        return $pedido;
    }

    // Query para reporte de consumo de materiales

    public function findPorMaterialCapellada($tipolistado, $tipocapellada, 
                                $desdefecha, $hastafecha, 
                                $desdecliente_id, $hastacliente_id,
                                $desdearticulo_id, $hastaarticulo_id,
                                $desdelinea_id, $hastalinea_id,
                                $desdecolor_id, $hastacolor_id,
                                $desdematerialcapellada_id, $hastamaterialcapellada_id)
    {
        $pedido = Capeart::select('capeart.*',
                                'pedido.id as pedido_id',
                                'pedido.fecha',
                                'pedido.cliente_id',
                                'pedido_combinacion.id as pedido_combinacion_id',
                                'pedido_combinacion.articulo_id',
                                'pedido_combinacion.combinacion_id',
                                'pedido_combinacion_talle.talle_id as talle_id',
                                'talle.nombre as nombretalle',
                                'pedido_combinacion_talle.cantidad as cantidadportalle',
                                'articulo.linea_id as linea_id',
                                'articulo.sku as sku',
                                'articulo.id as articulo_id',
                                'articulo.descripcion as nombrearticulo',
                                'combinacion.nombre as nombrecombinacion',
                                'combinacion.fondo_id as fondo_id',
                                'linea.nombre as nombrelinea',
                                'fondo.nombre as nombrefondo',
                                'cliente.id as cliente_id',
                                'cliente.nombre as nombrecliente',
                                'cliente.codigo as codigocliente',
                                'ordentrabajo.id as ordentrabajo_id',
                                'ordentrabajo.codigo as codigoot',
                                'vendedor.id as vendedor_id',
                                'vendedor.nombre as nombrevendedor',
                                'materialcapellada.id as materialcapellada_id',
                                'materialcapellada.nombre as nombrematerialcapellada',
                                'color.nombre as nombrecolor')
                        ->join('pedido_combinacion', function($join)
                            {
                                $join->on('pedido_combinacion.articulo_id', 'capeart.articulo_id')
                                     ->on('pedido_combinacion.combinacion_id', 'capeart.combinacion_id');
                            })
                        ->join('pedido_combinacion_talle', 'pedido_combinacion_talle.pedido_combinacion_id', 'pedido_combinacion.id')
                        ->join('pedido', 'pedido.id', 'pedido_combinacion.pedido_id')
                        ->leftjoin('ordentrabajo_combinacion_talle', 'ordentrabajo_combinacion_talle.pedido_combinacion_talle_id', 'pedido_combinacion_talle.id')
                        ->leftjoin('ordentrabajo', 'ordentrabajo.id', 'ordentrabajo_combinacion_talle.ordentrabajo_id')
                        ->join('articulo', 'articulo.id', 'pedido_combinacion.articulo_id')
                        ->join('combinacion', 'combinacion.id', 'pedido_combinacion.combinacion_id')
                        ->leftjoin('materialcapellada', 'materialcapellada.id', 'capeart.material_id')
                        ->join('color', 'color.id', 'capeart.color_id')
                        ->join('linea', 'linea.id', 'articulo.linea_id')
                        ->join('talle', 'talle.id', 'pedido_combinacion_talle.talle_id')
                        ->leftjoin('fondo', 'fondo.id', 'combinacion.fondo_id')
                        ->join('cliente', 'cliente.id', 'pedido.cliente_id')
                        ->leftjoin('vendedor', 'vendedor.id', '=', 'pedido.vendedor_id')
                        ->whereBetween('pedido.fecha', [$desdefecha, $hastafecha])
                        ->whereBetween('pedido.cliente_id', [$desdecliente_id, $hastacliente_id])
                        ->whereBetween('capeart.material_id', [$desdematerialcapellada_id, $hastamaterialcapellada_id])
                        ->whereBetween('capeart.color_id', [$desdecolor_id, $hastacolor_id])
                        ->whereBetween('pedido_combinacion.articulo_id', [$desdearticulo_id, $hastaarticulo_id])
                        ->whereBetween('linea.id', [$desdelinea_id, $hastalinea_id])
                        ->where(function ($query) use ($tipocapellada) {
                                if ($tipocapellada != 'TODOS')
                                    $query->where('tipo', substr($tipocapellada,0,1));
                            })
                        ->orderBy('materialcapellada.id')
                        ->orderBy('color.nombre')
                        ->orderBy('capeart.tipo')
                        ->orderBy('pedido_combinacion.id')->get();

        return $pedido;
    }

    // Query para reporte de consumo de avios

    public function findPorMaterialAvio($tipolistado, $tipoavio, 
                                $desdefecha, $hastafecha, 
                                $desdecliente_id, $hastacliente_id,
                                $desdearticulo_id, $hastaarticulo_id,
                                $desdelinea_id, $hastalinea_id,
                                $desdecolor_id, $hastacolor_id,
                                $desdematerialavio_id, $hastamaterialavio_id)
    {
        $pedido = Avioart::select('avioart.*',
                                'pedido_combinacion.*',
                                'pedido.id as pedido_id',
                                'pedido.*',
                                'pedido_combinacion.id as pedido_combinacion_id',
                                'pedido_combinacion_talle.talle_id as talle_id',
                                'talle.nombre as nombretalle',
                                'pedido_combinacion_talle.cantidad as cantidadportalle',
                                'articulo.linea_id as linea_id',
                                'articulo.sku as sku',
                                'articulo.id as articulo_id',
                                'articulo.descripcion as nombrearticulo',
                                'combinacion.nombre as nombrecombinacion',
                                'combinacion.fondo_id as fondo_id',
                                'linea.nombre as nombrelinea',
                                'fondo.nombre as nombrefondo',
                                'cliente.id as cliente_id',
                                'cliente.nombre as nombrecliente',
                                'cliente.codigo as codigocliente',
                                'ordentrabajo.id as ordentrabajo_id',
                                'ordentrabajo.codigo as codigoot',
                                'vendedor.id as vendedor_id',
                                'vendedor.nombre as nombrevendedor',
                                'materialavio.id as materialavio_id',
                                'materialavio.nombre as nombrematerialavio',
                                'color.nombre as nombrecolor')
                        ->join('pedido_combinacion', function($join)
                            {
                                $join->on('pedido_combinacion.articulo_id', 'avioart.articulo_id')
                                     ->on('pedido_combinacion.combinacion_id', 'avioart.combinacion_id');
                            })
                        ->join('pedido_combinacion_talle', 'pedido_combinacion_talle.pedido_combinacion_id', 'pedido_combinacion.id')
                        ->join('pedido', 'pedido.id', 'pedido_combinacion.pedido_id')
                        ->leftjoin('ordentrabajo_combinacion_talle', 'ordentrabajo_combinacion_talle.pedido_combinacion_talle_id', 'pedido_combinacion_talle.id')
                        ->leftjoin('ordentrabajo', 'ordentrabajo.id', 'ordentrabajo_combinacion_talle.ordentrabajo_id')
                        ->join('articulo', 'articulo.id', 'pedido_combinacion.articulo_id')
                        ->join('combinacion', 'combinacion.id', 'pedido_combinacion.combinacion_id')
                        ->leftjoin('materialavio', 'materialavio.id', 'avioart.material_id')
                        ->join('color', 'color.id', 'avioart.color_id')
                        ->join('linea', 'linea.id', 'articulo.linea_id')
                        ->join('talle', 'talle.id', 'pedido_combinacion_talle.talle_id')
                        ->leftjoin('fondo', 'fondo.id', 'combinacion.fondo_id')
                        ->join('cliente', 'cliente.id', 'pedido.cliente_id')
                        ->leftjoin('vendedor', 'vendedor.id', '=', 'pedido.vendedor_id')
                        ->whereBetween('pedido.fecha', [$desdefecha, $hastafecha])
                        ->whereBetween('pedido.cliente_id', [$desdecliente_id, $hastacliente_id])
                        ->whereBetween('avioart.material_id', [$desdematerialavio_id, $hastamaterialavio_id])
                        ->whereBetween('avioart.color_id', [$desdecolor_id, $hastacolor_id])
                        ->whereBetween('pedido_combinacion.articulo_id', [$desdearticulo_id, $hastaarticulo_id])
                        ->whereBetween('linea.id', [$desdelinea_id, $hastalinea_id])
                        ->where(function ($query) use ($tipoavio) {
                                if ($tipoavio != 'TODOS')
                                    $query->where('tipo', substr($tipoavio,0,1));
                            })
                        ->orderBy('avioart.material_id')
                        ->orderBy('color.nombre')
                        ->orderBy('avioart.tipo')
                        ->orderBy('pedido_combinacion.id')->get();

        return $pedido;
    }

    // Lee para reporte de pedidos
    
    public function findPorPedido($desdefecha, $hastafecha,
                                    $desdevendedor_id, $hastavendedor_id)
    {
        $pedido = $this->model
                        ->select('pedido.fecha as fecha',
                                \DB::raw("SUBSTR(pedido.codigo, 1, 3) as tipo"),
                                \DB::raw("SUBSTR(pedido.codigo, 5, 1) as letra"),
                                'pedido.mventa_id as sucursal',
                                \DB::raw("SUBSTR(pedido.codigo, 13, 8) as numero"),
                                'cliente.nombre as nombre',
                                'cliente.codigo as cliente',
                                'articulo.sku as sku',
                                'combinacion.codigo as combinacion',
                                'combinacion.nombre as desc_combinacion',
                                'pedido_combinacion_talle.cantidad as cantidad',
                                'pedido.estado as estado',
                                'mventa.nombre as marca',
                                'linea.nombre as linea',
                                'ordentrabajo.codigo as nro_orden',
                                'vendedor.id as vendedor',
                                'vendedor.nombre as nombre_vendedor',
                                'talle.nombre as penv_medida',
                                'ordentrabajo_tarea.tarea_id as cantfact')
                        ->join('pedido_combinacion', 'pedido_combinacion.pedido_id', '=', 'pedido.id')
                        ->join('pedido_combinacion_talle', 'pedido_combinacion_talle.pedido_combinacion_id', '=', 'pedido_combinacion.id')
                        ->join('articulo', 'articulo.id', '=', 'pedido_combinacion.articulo_id')
                        ->join('combinacion', 'combinacion.id', '=', 'pedido_combinacion.combinacion_id')
                        ->join('linea', 'linea.id', '=', 'articulo.linea_id')
                        ->join('talle', 'talle.id', '=', 'pedido_combinacion_talle.talle_id')
                        ->join('cliente', 'cliente.id', '=', 'pedido.cliente_id')
                        ->leftjoin('vendedor', 'vendedor.id', '=', 'pedido.vendedor_id')
                        ->leftjoin('color', 'color.id', '=', 'combinacion.colorfondo_id')
                        ->leftjoin('mventa', 'mventa.id', 'articulo.mventa_id')
                        ->leftjoin('ordentrabajo', 'ordentrabajo.id', 'pedido_combinacion.ot_id')
                        ->leftjoin('ordentrabajo_tarea', 'ordentrabajo_tarea.pedido_combinacion_id', 'pedido_combinacion.id')
                        ->whereBetween('pedido.fecha', [$desdefecha, $hastafecha])
                        ->whereBetween('pedido.vendedor_id', [$desdevendedor_id, $hastavendedor_id])
                        ->orderBy('vendedor')
                        ->orderBy('cliente')
                        ->orderBy('fecha')
                        ->orderBy('pedido.codigo')
                        ->orderby('sku')
                        ->orderBy('combinacion')
                        ->get();
        return $pedido;
    }

    // Lee para reporte de kilos pedidos

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function findPorKiloPedidoFiltros(array $filtros)
    {
        return $this->findPorKiloPedido(
            (string) ($filtros['tipolistado'] ?? 'TOTAL'),
            (string) ($filtros['estado'] ?? \App\Support\Ventas\KiloPedidoListadoFiltros::ESTADO_DEFAULT),
            (string) ($filtros['fecha_desde'] ?? ''),
            (string) ($filtros['fecha_hasta'] ?? ''),
            (string) ($filtros['reparto_desde'] ?? ''),
            (string) ($filtros['reparto_hasta'] ?? ''),
            (string) ($filtros['articulo_desde'] ?? ''),
            (string) ($filtros['articulo_hasta'] ?? ''),
        );
    }

    public function findPorKiloPedido($tipolistado, $estado, $desdefecha, $hastafecha,
                                    $codigodesdetransporte, $codigohastatransporte,
                                    $articulodesde = '', $articulohasta = '')
    {
        if ($tipolistado == 'TOTAL') {
            $pedido = $this->model
                        ->select('pedido.id as pedido_id',
                                'pedido.fechaentrega as fechaentrega',
                                'pedido.codigo as codigopedido',
                                'cliente.id as cliente_id',
                                'cliente.nombre as nombrecliente',
                                'cliente.codigo as codigocliente',
                                'localidad.nombre as nombrelocalidad',
                                'provincia.nombre as nombreprovincia',
                                DB::raw('SUM(pedido_articulo.caja) as total_caja'),
                                DB::raw('SUM(pedido_articulo.pieza) as total_pieza'),
                                DB::raw('SUM(pedido_articulo.kilo) as total_kilo'),
                                DB::raw('SUM(pedido_articulo.pesada) as total_pesada'),
                                'pedido.estado as estado',
                                'transporte.id as transporte_id',
                                'transporte.codigo as codigotransporte',
                                'transporte.nombre as nombretransporte');
        } else {
            $pedido = $this->model
                        ->select('pedido.fechaentrega as fechaentrega',
                                'articulo.id as articulo_id',
                                'articulo.sku as sku',
                                'articulo.descripcion as descripcion',
                                'categoria.codigo as codigocategoria',
                                DB::raw('SUM(pedido_articulo.caja) as total_caja'),
                                DB::raw('SUM(pedido_articulo.pieza) as total_pieza'),
                                DB::raw('SUM(pedido_articulo.kilo) as total_kilo'),
                                DB::raw('SUM(pedido_articulo.pesada) as total_pesada'),
                                'transporte.id as transporte_id',
                                'transporte.codigo as codigotransporte',
                                'transporte.nombre as nombretransporte');
        }

        $pedido = $pedido->join('pedido_articulo', 'pedido_articulo.pedido_id', '=', 'pedido.id')
                        ->join('articulo', 'articulo.id', '=', 'pedido_articulo.articulo_id')
                        ->leftjoin('categoria', 'categoria.id', '=', 'articulo.categoria_id')
                        ->join('cliente', 'cliente.id', '=', 'pedido.cliente_id')
                        ->leftjoin('localidad', 'localidad.id', '=', 'cliente.localidad_id')
                        ->leftjoin('provincia', 'provincia.id', '=', 'cliente.provincia_id')
                        ->leftjoin('transporte', 'transporte.id', '=', 'pedido.transporte_id')
                        ->whereBetween('pedido.fechaentrega', [$desdefecha, $hastafecha]);

        \App\Support\Ventas\KiloPedidoListadoFiltros::aplicarFiltroEstadoEnQuery($pedido, (string) $estado);

        $codigodesdetransporte = trim((string) $codigodesdetransporte);
        $codigohastatransporte = trim((string) $codigohastatransporte);

        \App\Support\Ventas\KiloPedidoListadoFiltros::aplicarFiltroRepartoEnQuery(
            $pedido,
            $codigodesdetransporte,
            $codigohastatransporte,
        );

        \App\Support\Ventas\KiloPedidoListadoFiltros::aplicarFiltroVendedorUsuarioEnQuery(
            $pedido,
            $this->vendedorRepository->leeVendedoresAsociados(),
        );

        \App\Support\Ventas\KiloPedidoListadoFiltros::aplicarFiltroArticuloEnQuery(
            $pedido,
            (string) $articulodesde,
            (string) $articulohasta,
        );

        if ($tipolistado == 'TOTAL') {
            return $pedido->orderByRaw(SqlDialectSupport::castEntero('transporte.codigo'))
                    ->orderBy('pedido.codigo')
                    ->groupBy(
                        'pedido.id',
                        'pedido.fechaentrega',
                        'pedido.codigo',
                        'cliente.id',
                        'cliente.nombre',
                        'cliente.codigo',
                        'localidad.nombre',
                        'provincia.nombre',
                        'pedido.estado',
                        'transporte.id',
                        'transporte.codigo',
                        'transporte.nombre',
                    )
                    ->get();
        }

        return $pedido->orderByRaw(SqlDialectSupport::castEntero('transporte.codigo'))
                ->orderBy('articulo.sku')
                ->groupBy(
                    'transporte.id',
                    'transporte.codigo',
                    'transporte.nombre',
                    'articulo.id',
                    'articulo.sku',
                    'articulo.descripcion',
                    'categoria.codigo',
                    'pedido.fechaentrega',
                )
                ->get();
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function findPorKiloCategoriaFiltros(array $filtros)
    {
        $desdefecha = (string) ($filtros['fecha_desde'] ?? '');
        $hastafecha = (string) ($filtros['fecha_hasta'] ?? '');
        $estado = (string) ($filtros['estado'] ?? \App\Support\Ventas\KiloPedidoListadoFiltros::ESTADO_DEFAULT);
        $codigodesdetransporte = trim((string) ($filtros['reparto_desde'] ?? ''));
        $codigohastatransporte = trim((string) ($filtros['reparto_hasta'] ?? ''));

        $pedido = $this->model
            ->select(
                'categoria.id as categoria_id',
                'categoria.codigo as codigocategoria',
                'categoria.nombre as nombrecategoria',
                'articulo.id as articulo_id',
                'articulo.sku as sku',
                'articulo.descripcion as descripcion',
                DB::raw('SUM(pedido_articulo.caja) as total_caja'),
                DB::raw('SUM(pedido_articulo.pieza) as total_pieza'),
                DB::raw('SUM(pedido_articulo.kilo) as total_kilo'),
            )
            ->join('pedido_articulo', 'pedido_articulo.pedido_id', '=', 'pedido.id')
            ->join('articulo', 'articulo.id', '=', 'pedido_articulo.articulo_id')
            ->join('cliente', 'cliente.id', '=', 'pedido.cliente_id')
            ->leftJoin('categoria', 'categoria.id', '=', 'articulo.categoria_id')
            ->leftJoin('transporte', 'transporte.id', '=', 'pedido.transporte_id')
            ->whereBetween('pedido.fechaentrega', [$desdefecha, $hastafecha]);

        \App\Support\Ventas\KiloPedidoListadoFiltros::aplicarFiltroEstadoEnQuery($pedido, $estado);

        \App\Support\Ventas\KiloPedidoListadoFiltros::aplicarFiltroRepartoEnQuery(
            $pedido,
            $codigodesdetransporte,
            $codigohastatransporte,
        );

        \App\Support\Ventas\KiloPedidoListadoFiltros::aplicarFiltroVendedorUsuarioEnQuery(
            $pedido,
            $this->vendedorRepository->leeVendedoresAsociados(),
        );

        return $pedido
            ->orderBy('categoria.codigo')
            ->orderBy('articulo.sku')
            ->groupBy(
                'categoria.id',
                'categoria.codigo',
                'categoria.nombre',
                'articulo.id',
                'articulo.sku',
                'articulo.descripcion',
            )
            ->get();
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function findKilosPorRepartoFiltros(array $filtros)
    {
        $desdefecha = (string) ($filtros['fecha_desde'] ?? '');
        $hastafecha = (string) ($filtros['fecha_hasta'] ?? '');
        $estado = (string) ($filtros['estado'] ?? \App\Support\Ventas\KiloPedidoListadoFiltros::ESTADO_DEFAULT);
        $codigodesdetransporte = trim((string) ($filtros['reparto_desde'] ?? ''));
        $codigohastatransporte = trim((string) ($filtros['reparto_hasta'] ?? ''));

        $pedido = $this->model
            ->select(
                'transporte.id as transporte_id',
                'transporte.codigo as codigotransporte',
                'transporte.nombre as nombretransporte',
                DB::raw('SUM(pedido_articulo.kilo) as total_kilo'),
                DB::raw('SUM(pedido_articulo.pieza) as total_pieza'),
                DB::raw('SUM(pedido_articulo.caja) as total_caja'),
            )
            ->join('pedido_articulo', 'pedido_articulo.pedido_id', '=', 'pedido.id')
            ->join('articulo', 'articulo.id', '=', 'pedido_articulo.articulo_id')
            ->join('cliente', 'cliente.id', '=', 'pedido.cliente_id')
            ->leftJoin('transporte', 'transporte.id', '=', 'pedido.transporte_id')
            ->whereBetween('pedido.fechaentrega', [$desdefecha, $hastafecha]);

        \App\Support\Ventas\KiloPedidoListadoFiltros::aplicarFiltroEstadoEnQuery($pedido, $estado);

        \App\Support\Ventas\KiloPedidoListadoFiltros::aplicarFiltroRepartoEnQuery(
            $pedido,
            $codigodesdetransporte,
            $codigohastatransporte,
        );

        \App\Support\Ventas\KiloPedidoListadoFiltros::aplicarFiltroVendedorUsuarioEnQuery(
            $pedido,
            $this->vendedorRepository->leeVendedoresAsociados(),
        );

        return $pedido
            ->groupBy('transporte.id', 'transporte.codigo', 'transporte.nombre')
            ->orderByRaw(SqlDialectSupport::ordenCodigoAsc('transporte.codigo'))
            ->get();
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function findLineasKilosPedidosMailFiltros(array $filtros)
    {
        $desdefecha = (string) ($filtros['fecha_desde'] ?? '');
        $hastafecha = (string) ($filtros['fecha_hasta'] ?? '');
        $estado = (string) ($filtros['estado'] ?? \App\Support\Ventas\KiloPedidoListadoFiltros::ESTADO_DEFAULT);
        $codigodesdetransporte = trim((string) ($filtros['reparto_desde'] ?? ''));
        $codigohastatransporte = trim((string) ($filtros['reparto_hasta'] ?? ''));

        $pedido = $this->model
            ->select(
                'pedido.id as pedido_id',
                'pedido.codigo as codigo',
                'transporte.codigo as codigotransporte',
                'transporte.nombre as nombretransporte',
                'categoria.id as categoria_id',
                'categoria.codigo as codigocategoria',
                'categoria.nombre as nombrecategoria',
                'articulo.id as articulo_id',
                'articulo.sku as sku',
                'articulo.descripcion as descripcion',
                DB::raw('SUM(pedido_articulo.caja) as total_caja'),
                DB::raw('SUM(pedido_articulo.pieza) as total_pieza'),
                DB::raw('SUM(pedido_articulo.kilo) as total_kilo'),
            )
            ->join('pedido_articulo', 'pedido_articulo.pedido_id', '=', 'pedido.id')
            ->join('articulo', 'articulo.id', '=', 'pedido_articulo.articulo_id')
            ->join('cliente', 'cliente.id', '=', 'pedido.cliente_id')
            ->leftJoin('categoria', 'categoria.id', '=', 'articulo.categoria_id')
            ->leftJoin('transporte', 'transporte.id', '=', 'pedido.transporte_id')
            ->whereBetween('pedido.fechaentrega', [$desdefecha, $hastafecha]);

        \App\Support\Ventas\KiloPedidoListadoFiltros::aplicarFiltroEstadoEnQuery($pedido, $estado);

        \App\Support\Ventas\KiloPedidoListadoFiltros::aplicarFiltroRepartoEnQuery(
            $pedido,
            $codigodesdetransporte,
            $codigohastatransporte,
        );

        \App\Support\Ventas\KiloPedidoListadoFiltros::aplicarFiltroVendedorUsuarioEnQuery(
            $pedido,
            $this->vendedorRepository->leeVendedoresAsociados(),
        );

        \App\Support\Ventas\KiloPedidoListadoFiltros::aplicarFiltroArticuloEnQuery(
            $pedido,
            (string) ($filtros['articulo_desde'] ?? ''),
            (string) ($filtros['articulo_hasta'] ?? ''),
        );

        return $pedido
            ->groupBy(
                'pedido.id',
                'pedido.codigo',
                'transporte.id',
                'transporte.codigo',
                'transporte.nombre',
                'categoria.id',
                'categoria.codigo',
                'categoria.nombre',
                'articulo.id',
                'articulo.sku',
                'articulo.descripcion',
            )
            ->get();
    }
}
