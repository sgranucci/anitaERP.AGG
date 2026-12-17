<?php

namespace App\Repositories\Stock;

use App\Models\Stock\Recepcion_Proveedor;
use App\Support\Stock\RecepcionProveedorAnitaColisionSupport;
use App\Support\Stock\RecepcionProveedorAnitaNumeracionSupport;
use App\Support\Stock\AnitaStkmovClaveErpSupport;
use App\Support\Stock\RecepcionProveedorAnitaClaveSupport;
use App\Support\Stock\RecepcionProveedorIntercompanySupport;
use App\Support\Listado\ListadoAgrupacionSupport;
use App\Support\Listado\ListadoColumnaEtiquetaSupport;
use App\Support\Listado\ListadoCortesSupport;
use App\Support\Stock\RecepcionCircuitoRelacion;
use App\Support\Stock\RecepcionProveedorDevolucionDisponibleSupport;
use App\Support\Stock\RecepcionProveedorListadoColumnas;
use App\Support\Stock\RecepcionProveedorListadoFiltros;
use App\Support\Stock\RecepcionProveedorVisibilidadSupport;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class Recepcion_ProveedorRepository implements Recepcion_ProveedorRepositoryInterface
{
    public function __construct(private Recepcion_Proveedor $model)
    {
    }

    public function create(array $data): Recepcion_Proveedor
    {
        if (empty($data['numerorecepcion'])) {
            $data['numerorecepcion'] = $this->siguienteNumero((int) ($data['empresa_id'] ?? 0));
        }

        $cfg = config('recepcion_proveedor.anita');

        $data['anita_tipo'] = $data['anita_tipo'] ?? $cfg['recepcion_tipo'];
        $data['anita_letra'] = AnitaStkmovClaveErpSupport::letra();
        $data['anita_sucursal'] = $data['anita_sucursal'] ?? RecepcionProveedorAnitaClaveSupport::sucursalDesdeEmpresaId((int) ($data['empresa_id'] ?? 0));
        $data['anita_nro'] = $data['anita_nro'] ?? (int) $data['numerorecepcion'];

        return $this->model->create($data);
    }

    public function update(array $data, int $id): bool
    {
        return (bool) $this->model->findOrFail($id)->update($data);
    }

    public function find(int $id): Recepcion_Proveedor
    {
        $row = $this->model->with([
            'ordencompras.proveedores', 'ordencompras.empresas',
            'empresas', 'proveedores', 'monedas', 'asientos', 'depositos',
            'recepcion_proveedor_articulos.articulos',
            'recepcion_proveedor_articulos.articulo_stock',
            'recepcion_proveedor_articulos.monedas',
            'recepcion_proveedor_articulos.depositos',
            'recepcion_proveedor_articulos.centrocostos',
            'recepcion_proveedor_articulos.ordencompra_articulos',
            'recepcion_proveedor_articulos.color',
            'recepcion_proveedor_articulos.talle',
            'recepcion_proveedor_partes_unicas.recepcion_proveedor_articulos.articulos',
            'recepcion_proveedor_estados.usuarios',
            'recepcion_proveedor_archivos',
            'creousuarios',
            'recepcion_referencia',
            'devoluciones_confirmadas',
        ])->find($id);

        if (! $row) {
            throw new ModelNotFoundException('Recepción de proveedor no encontrada');
        }

        return $row;
    }

    public function leeRecepciones(array|string|null $filtros, bool $paginar = true)
    {
        $query = $this->consultaRecepciones($filtros);

        if ($paginar) {
            $perPage = is_array($filtros) ? (int) ($filtros['_per_page'] ?? 10) : 10;
            if ($perPage < 1) {
                $perPage = 10;
            }
            /** @var LengthAwarePaginator $page */
            $page = $query->paginate($perPage);
            RecepcionProveedorDevolucionDisponibleSupport::adjuntarDepsConfirmadasAlListado($page->getCollection());

            return $page;
        }

        /** @var Collection<int, object> $rows */
        $rows = $query->get();
        RecepcionProveedorDevolucionDisponibleSupport::adjuntarDepsConfirmadasAlListado($rows);

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public function cortesRecepciones(array $filtros): array
    {
        $campos = RecepcionProveedorListadoFiltros::camposOrdenables();
        $etiquetas = ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
            RecepcionProveedorListadoColumnas::RECURSO,
            RecepcionProveedorListadoColumnas::catalogoActivo()
        );

        return ListadoCortesSupport::calcular(
            $this->consultaRecepciones($filtros),
            ListadoAgrupacionSupport::normalizar($filtros['agrupar'] ?? [], $campos),
            $campos,
            'recepcion_proveedor.id',
            static fn (object $row, string $key): string => RecepcionProveedorListadoColumnas::valorCelda($row, $key),
            static fn (string $key): ?array => RecepcionProveedorListadoColumnas::sqlAgrupacion($key),
            $etiquetas
        );
    }

    /**
     * @param  array<string, mixed>|string|null  $filtros
     */
    private function consultaRecepciones(array|string|null $filtros)
    {
        $query = $this->model->query()
            ->select([
                'recepcion_proveedor.*',
                'empresa.nombre as nombreempresa',
                'proveedor.nombre as nombreproveedor',
                'ordencompra.numeroordencompra',
                'rp_origen.numerorecepcion as numerorecepcion_origen',
            ])
            ->selectRaw(RecepcionProveedorIntercompanySupport::selectEsIntercompanySql().' as es_intercompany')
            ->join('empresa', 'empresa.id', '=', 'recepcion_proveedor.empresa_id')
            ->join('proveedor', 'proveedor.id', '=', 'recepcion_proveedor.proveedor_id')
            ->join('ordencompra', 'ordencompra.id', '=', 'recepcion_proveedor.ordencompra_id')
            ->leftJoin('recepcion_proveedor as rp_origen', 'rp_origen.id', '=', 'recepcion_proveedor.recepcion_referencia_id');

        if (is_string($filtros)) {
            $texto = trim($filtros);
            $filtros = array_merge(RecepcionProveedorListadoFiltros::filtrosVacios(), [
                'valor' => $texto,
                'busqueda' => $texto,
                'busqueda_rapida' => true,
                'empresa_scope' => 'todas',
            ]);
        } elseif (! is_array($filtros)) {
            $filtros = RecepcionProveedorListadoFiltros::filtrosVacios();
        }

        if (RecepcionCircuitoRelacion::debeAplicarColumnas($filtros)) {
            RecepcionCircuitoRelacion::aplicarColumnas($query);
        }

        RecepcionProveedorVisibilidadSupport::aplicarFiltroListado($query);

        RecepcionProveedorListadoFiltros::aplicar($query, $filtros);
        RecepcionProveedorListadoFiltros::aplicarOrden($query, $filtros);

        return $query;
    }

    public function siguienteNumero(int $empresaId): int
    {
        if ($empresaId <= 0) {
            throw new \InvalidArgumentException('empresa_id requerido para numerorecepcion.');
        }

        return RecepcionProveedorAnitaNumeracionSupport::asignarNumeroComGlobalLibre();
    }

    /**
     * Renumera un borrador cuyo COM ya existe en Anita (otra empresa). Numerador único global.
     */
    public function renumerarBorradorSiColisionaGlobal(int $id): int
    {
        $recepcion = $this->model->findOrFail($id);
        if ($recepcion->estado !== Recepcion_Proveedor::ESTADO_BORRADOR) {
            return (int) $recepcion->numerorecepcion;
        }

        if (! RecepcionProveedorAnitaColisionSupport::colisionaNumeradorGlobalConAnita($recepcion)) {
            return (int) $recepcion->numerorecepcion;
        }

        $actual = (int) $recepcion->numerorecepcion;
        $nuevo = RecepcionProveedorAnitaNumeracionSupport::asignarNumeroComGlobalLibre($id, $actual);

        $recepcion->update([
            'numerorecepcion' => $nuevo,
            'anita_nro' => $nuevo,
        ]);

        Log::info('RecepcionProveedor: borrador renumerado (COM único global)', [
            'recepcion_id' => $id,
            'anterior' => $actual,
            'nuevo' => $nuevo,
        ]);

        return $nuevo;
    }
}
