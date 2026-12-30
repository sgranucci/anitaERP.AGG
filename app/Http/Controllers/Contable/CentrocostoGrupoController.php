<?php

namespace App\Http\Controllers\Contable;

use App\Exports\Contable\CentrocostoGrupoListadoExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\ValidacionCentrocostoGrupo;
use App\Repositories\Contable\CentrocostoGrupoRepositoryInterface;
use App\Support\Contable\CentrocostoGrupoListadoFiltros;
use App\Support\Contable\CentrocostoGrupoSupport;
use App\Support\Listado\ListadoFiltrosMemoriaSupport;
use App\Support\Listado\QueryRetornoListado;
use App\Support\Reportes\DompdfListadoSupport;
use Illuminate\Http\Request;

class CentrocostoGrupoController extends Controller
{
    private const MEMORIA_FILTROS = 'filtros_centrocosto_grupo';

    public function __construct(private CentrocostoGrupoRepositoryInterface $repository)
    {
    }

    public function index(Request $request)
    {
        can('listar-centrocosto-grupo');

        if (ListadoFiltrosMemoriaSupport::solicitudLimpia($request) || $request->boolean('limpiar_filtros')) {
            ListadoFiltrosMemoriaSupport::olvidar(self::MEMORIA_FILTROS);

            return redirect()->route('centrocosto_grupo');
        }
        if (! ListadoFiltrosMemoriaSupport::requestTraeFiltros($request)) {
            $guardados = ListadoFiltrosMemoriaSupport::restaurar(self::MEMORIA_FILTROS);
            if ($guardados !== []) {
                return redirect()->route('centrocosto_grupo', $guardados);
            }
        }

        $filtros = CentrocostoGrupoListadoFiltros::resolverDesdeRequest($request);
        $filtrosQuery = CentrocostoGrupoListadoFiltros::paraQueryString($filtros);
        ListadoFiltrosMemoriaSupport::persistir(self::MEMORIA_FILTROS, $filtrosQuery);

        $datas = $this->repository->leeCentrocostoGrupo($filtros, true);
        foreach ($datas as $row) {
            $row->cantidad_centros = CentrocostoGrupoSupport::cantidadCentros((int) $row->id);
        }

        return view('contable.centrocosto_grupo.index', [
            'datas' => $datas,
            'filtros' => $filtros,
            'filtrosQuery' => $filtrosQuery,
            'camposFiltro' => CentrocostoGrupoListadoFiltros::CAMPOS,
        ]);
    }

    public function listar(Request $request, $formato = null, $busqueda = null)
    {
        can('listar-centrocosto-grupo');
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = CentrocostoGrupoListadoFiltros::resolverDesdeRequest($request, $busqueda);

        switch ($formato) {
            case 'PDF':
                $datas = $this->repository->leeCentrocostoGrupo($filtros, false);
                foreach ($datas as $row) {
                    $row->cantidad_centros = CentrocostoGrupoSupport::cantidadCentros((int) $row->id);
                }
                $html = view('contable.centrocosto_grupo.listado', compact('datas'))->render();
                $ruta = storage_path('pdf/listados/listado_centrocosto_grupo.pdf');
                DompdfListadoSupport::guardarLegalLandscape($html, $ruta, [
                    'titulo_corto' => 'Grupos de centros de costo',
                ]);

                return response()->download($ruta);

            case 'EXCEL':
                return (new CentrocostoGrupoListadoExport($this->repository))
                    ->parametros($filtros)
                    ->download('centrocosto_grupo.xlsx');

            case 'CSV':
                return (new CentrocostoGrupoListadoExport($this->repository))
                    ->parametros($filtros)
                    ->download('centrocosto_grupo.csv', \Maatwebsite\Excel\Excel::CSV);
        }

        return redirect()->route('centrocosto_grupo', CentrocostoGrupoListadoFiltros::paraQueryString($filtros));
    }

    public function crear(Request $request)
    {
        can('crear-centrocosto-grupo');
        $filtrosQuery = QueryRetornoListado::desdeRequest($request, CentrocostoGrupoListadoFiltros::class);

        return view('contable.centrocosto_grupo.crear', compact('filtrosQuery'));
    }

    public function guardar(ValidacionCentrocostoGrupo $request)
    {
        can('crear-centrocosto-grupo');
        $grupo = $this->repository->create($request->validated());

        return redirect()->route('editar_centrocosto_grupo', ['id' => $grupo->id] + QueryRetornoListado::desdeRequest($request, CentrocostoGrupoListadoFiltros::class))
            ->with('mensaje', 'Grupo de centros de costo creado con éxito. Asigne los centros en la solapa correspondiente.');
    }

    public function editar(Request $request, $id)
    {
        $consulta = $request->query('origen') === 'modal_consulta'
            || $request->query('vista') === 'consulta';
        if ($consulta) {
            if (! can('listar-centrocosto-grupo', false)
                && ! can('editar-centrocosto-grupo', false)
                && ! can('actualizar-centrocosto-grupo', false)) {
                can('listar-centrocosto-grupo');
            }
        } else {
            can('editar-centrocosto-grupo');
        }

        $data = $this->repository->findOrFail($id);
        $soloConsulta = $consulta && ! can('actualizar-centrocosto-grupo', false);
        $filtrosQuery = QueryRetornoListado::desdeRequest($request, CentrocostoGrupoListadoFiltros::class);
        $centrosAsignados = CentrocostoGrupoSupport::listarCentrosDelGrupo((int) $data->id);
        $cantidadCentros = count($centrosAsignados);

        return view('contable.centrocosto_grupo.editar', compact(
            'data',
            'soloConsulta',
            'filtrosQuery',
            'cantidadCentros',
            'centrosAsignados',
            'consulta'
        ));
    }

    public function actualizar(ValidacionCentrocostoGrupo $request, $id)
    {
        can('actualizar-centrocosto-grupo');
        $this->repository->update($request->validated(), $id);

        $query = QueryRetornoListado::desdeRequest($request, CentrocostoGrupoListadoFiltros::class);
        if ($request->query('origen') === 'modal_consulta' || $request->query('vista') === 'consulta') {
            $query['origen'] = 'modal_consulta';
            $query['vista'] = 'consulta';

            return redirect()->route('editar_centrocosto_grupo', ['id' => $id] + $query)
                ->with('mensaje', 'Grupo de centros de costo actualizado con éxito');
        }

        return redirect()->route('centrocosto_grupo', $query)
            ->with('mensaje', 'Grupo de centros de costo actualizado con éxito');
    }

    public function eliminar(Request $request, $id)
    {
        can('borrar-centrocosto-grupo');

        if ($request->ajax()) {
            if (CentrocostoGrupoSupport::cantidadCentros((int) $id) > 0) {
                return response()->json(['mensaje' => 'ng', 'error' => 'El grupo tiene centros de costo asignados']);
            }
            if ($this->repository->delete($id)) {
                return response()->json(['mensaje' => 'ok']);
            }

            return response()->json(['mensaje' => 'ng']);
        }

        abort(404);
    }
}
