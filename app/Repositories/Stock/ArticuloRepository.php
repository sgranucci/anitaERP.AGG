<?php

namespace App\Repositories\Stock;

use App\Models\Stock\Articulo_Caja;
use App\Models\Stock\Articulo;
use App\Support\Stock\ArticuloListadoColumnas;
use App\Support\Stock\ArticuloListadoCuentasSupport;
use App\Support\Stock\ArticuloListadoSaldoSupport;
use App\Support\Stock\ArticuloProveedorRelacion;
use App\Support\Stock\ArticuloListadoFiltros;
use App\Models\Stock\Color;
use App\Models\Stock\Tipoliquido;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Carbon\Carbon;
use App\ApiAnita;
use Auth;

class ArticuloRepository implements ArticuloRepositoryInterface
{
    protected $model;

    /**
     * PostRepository constructor.
     *
     * @param Post $post
     */
    public function __construct(Articulo $articulo)
    {
        $this->model = $articulo;
    }

    public function all()
    {
        $hay_articulo_cajas = $this->model->first();

        $ret = $this->model->get();

        return $ret;
    }

    public function create(array $data)
    {
        $data = ArticuloListadoFiltros::normalizarEmpresaIdEnData($data);

        return $this->model->create($data);
    }

    public function find($id)
    {
        $query = $this->model->where('id', $id)
                                ->with('categorias')->with('unidadesdemedidas')
                                ->with('categorias')->with('subcategorias')->with('lineas')->with('mventas')->with('impuestos')
								->with('unidadesdemedidas')->with('unidadesdemedidasalternativas')->with('usoarticulos')
                                ->with('articulo_estados')->with('articulo_archivos')->with('articulo_cuentacontables')
                                ->with('articulo_proveedores.proveedores')
                                ->with('articulo_proveedores.unidadesmedidacompra');

        if (config('app.empresa') === 'FRASLE') {
            $query = $query->with('tipoproductos')->with('capacidades')->with('colores')->with('tipoliquidos');
        }

        if (null == $articulo = $query->first()) {
            throw new ModelNotFoundException("Registro no encontrado");
        }

        return $articulo;
    }

   	public function findPorSku($codigo, ?int $empresaId = null)
    {
        $query = $this->model->where('sku', $codigo)
            ->with('categorias')
            ->with('unidadesdemedidas')
            ->with('unidadesdemedidasalternativas')
            ->with('impuestos')
            ->with('subcategorias')
            ->with('lineas')
            ->with('mventas');

        if (ArticuloListadoFiltros::filtroEmpresaActivo() && $empresaId !== null && $empresaId > 0) {
            $query->paraEmpresa($empresaId);
        }

        if (config('app.empresa') === 'FRASLE') {
            $query = $query->with('tipoproductos')->with('capacidades')->with('colores')->with('tipoliquidos');
        }

        return $query->first();
    }

	public function leeArticulo($filtros, $flPaginando = null)
    {
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        if (is_string($filtros)) {
            $texto = trim($filtros);
            $filtros = [
                'modo' => ArticuloListadoFiltros::MODO_TODOS,
                'campo' => 'descripcion',
                'operador' => 'contiene',
                'valor' => $texto,
                'valor_hasta' => '',
                'busqueda' => $texto,
                'estado' => ArticuloListadoFiltros::ESTADO_ACTIVO,
            ];
        } elseif (! is_array($filtros)) {
            $filtros = ArticuloListadoFiltros::filtrosVacios();
        } elseif (! array_key_exists('estado', $filtros)) {
            $filtros['estado'] = ArticuloListadoFiltros::ESTADO_ACTIVO;
        }

        $articulo = $this->queryArticuloListado($filtros);

        if (isset($flPaginando)) {
            if ($flPaginando) {
                $perPage = (int) ($filtros['_per_page'] ?? 10);
                if ($perPage < 1 || $perPage > 50) {
                    $perPage = 10;
                }
                $articulo = $articulo->paginate($perPage);
            } else {
                $articulo = $articulo->get();
            }
        } else {
            $articulo = $articulo->get();
        }

        return $articulo;
    }

    public function queryArticuloListado(array $filtros): \Illuminate\Database\Eloquent\Builder
    {
        $select = [
            'articulo.id as id',
            'articulo.sku as codigoarticulo',
            'articulo.codigobarra as codigobarra',
            'articulo.descripcion as descripcion',
            'unidadmedida.nombre as nombreunidadmedida',
            'categoria.nombre as nombrecategoria',
            'tipoarticulo.nombre as nombretipoarticulo',
            'usoarticulo.nombre as nombreusoarticulo',
            'articulo.empresa_id as empresa_id',
            'empresa.nombre as nombreempresa',
            'articulo.numeroparte as numeroparte',
            'articulo.ubicacionparte as ubicacionparte',
            'articulo.depositoentrega_id as depositoentrega_id',
            'articulo.nofactura',
            'articulo.skualternativo as skualternativo',
            'articulo.unidadesxenvase as unidadesxenvase',
            'articulo.peso as peso',
            'articulo.coeficienteconversion as coeficienteconversion',
            'articulo.formula as formula',
            'articulo.fl_precio_promedio_transferencia',
            'articulo.estado as estado',
            'articulo.created_at as created_at',
            'articulo.updated_at as updated_at',
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('articulo', 'estado_fabrica')) {
            $select[] = 'articulo.estado_fabrica as estado_fabrica';
            $select[] = 'articulo.estado_local as estado_local';
        }

        $articulo = $this->model->select($select)
            ->leftJoin('categoria', 'articulo.categoria_id', '=', 'categoria.id')
            ->leftJoin('unidadmedida', 'articulo.unidadmedida_id', '=', 'unidadmedida.id')
            ->leftJoin('tipoarticulo', 'articulo.tipoarticulo_id', '=', 'tipoarticulo.id')
            ->leftJoin('usoarticulo', 'articulo.usoarticulo_id', '=', 'usoarticulo.id')
            ->leftJoin('empresa', 'empresa.id', '=', 'articulo.empresa_id');

        if (ArticuloListadoSaldoSupport::debeAplicar($filtros)) {
            ArticuloListadoSaldoSupport::aplicar(
                $articulo,
                ArticuloListadoSaldoSupport::requiereJoin($filtros)
            );
        }
        if (ArticuloProveedorRelacion::debeAplicarColumnas($filtros)) {
            ArticuloProveedorRelacion::aplicarColumnas($articulo);
        }

        if (ArticuloListadoCuentasSupport::debeAplicar($filtros)) {
            $empresaCuentas = null;
            if (ArticuloListadoFiltros::filtroEmpresaActivo() && ($filtros['empresa_scope'] ?? 'una') !== 'todas') {
                $empresaCuentas = (int) ($filtros['empresa_id'] ?? 0);
                if ($empresaCuentas <= 0) {
                    $empresaCuentas = null;
                }
            }
            ArticuloListadoCuentasSupport::aplicar($articulo, $empresaCuentas);
        }

        ArticuloListadoFiltros::aplicar($articulo, $filtros);
        ArticuloListadoFiltros::aplicarOrden($articulo, $filtros);

        if (ArticuloListadoFiltros::filtroCanalActivo()) {
            $articulo->with(['canales' => function ($q) {
                $q->select('canal.id', 'canal.codigo', 'canal.nombre');
            }]);
        }

        return $articulo;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public function cortesArticulo(array $filtros): array
    {
        $campos = ArticuloListadoFiltros::camposOrdenables();
        $agrupar = \App\Support\Listado\ListadoAgrupacionSupport::normalizar($filtros['agrupar'] ?? [], $campos);
        $etiquetas = \App\Support\Listado\ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
            ArticuloListadoColumnas::RECURSO,
            ArticuloListadoColumnas::catalogoActivo()
        );

        return \App\Support\Listado\ListadoCortesSupport::calcular(
            $this->queryArticuloListado($filtros),
            $agrupar,
            $campos,
            'articulo.id',
            static fn (object $row, string $key): string => ArticuloListadoColumnas::valorCelda($row, $key),
            static fn (string $key): ?array => ArticuloListadoColumnas::sqlAgrupacion($key),
            $etiquetas,
            ArticuloListadoSaldoSupport::debeAplicar($filtros) ? ArticuloListadoSaldoSupport::medidas() : []
        );
    }

    public function leeColores()
    {
        return Color::orderBy('nombre')->get();
    }

    public function leeTipoliquidos()
    {
        return Tipoliquido::orderBy('nombre')->get();
    }
}

