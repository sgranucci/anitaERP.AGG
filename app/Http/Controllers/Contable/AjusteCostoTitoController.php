<?php

declare(strict_types=1);

namespace App\Http\Controllers\Contable;

use App\Http\Controllers\Controller;
use App\Models\Contable\Cuentacontable;
use App\Models\Stock\Articulo;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Repositories\Contable\AjusteCostoTitoRepository;
use App\Services\Contable\AjusteCostoTitoService;
use App\Support\Contable\AjusteCostoTitoListadoFiltros;
use App\Support\Listado\ListadoFiltrosMemoriaSupport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AjusteCostoTitoController extends Controller
{
    private const MEMORIA_FILTROS = 'filtros_ajuste_costo_tito';

    public function __construct(
        private readonly AjusteCostoTitoService $service,
        private readonly AjusteCostoTitoRepository $repository,
        private readonly EmpresaRepositoryInterface $empresaRepository,
    ) {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        can('listar-ajuste-costo-tito');

        if ($request->boolean('limpiar_filtros')) {
            ListadoFiltrosMemoriaSupport::olvidar(self::MEMORIA_FILTROS);
            $filtros = AjusteCostoTitoListadoFiltros::filtrosVacios();
        } elseif (count($request->query()) === 0) {
            $restaurados = ListadoFiltrosMemoriaSupport::restaurar(self::MEMORIA_FILTROS);
            if ($restaurados !== []) {
                return redirect()->route('ajuste_costo_tito', $restaurados);
            }
            $filtros = AjusteCostoTitoListadoFiltros::filtrosVacios();
        } else {
            $filtros = AjusteCostoTitoListadoFiltros::resolverDesdeRequest($request);
            ListadoFiltrosMemoriaSupport::persistir(
                self::MEMORIA_FILTROS,
                AjusteCostoTitoListadoFiltros::paraQueryString($filtros)
            );
        }

        $empresaQuery = $this->empresaRepository->allFiltrado();
        $coleccion = $this->repository->leeListado($filtros, true);
        $filtrosQuery = AjusteCostoTitoListadoFiltros::paraQueryString($filtros);

        return view('contable.ajuste_costo_tito.index', [
            'coleccion' => $coleccion,
            'filtros' => $filtros,
            'filtrosQuery' => $filtrosQuery,
            'empresa_query' => $empresaQuery,
            'camposFiltro' => AjusteCostoTitoListadoFiltros::CAMPOS,
        ]);
    }

    public function crear(Request $request)
    {
        can('ejecutar-ajuste-costo-tito');

        $empresaQuery = $this->empresaRepository->allFiltrado();
        $filtros = $this->filtrosProcesoDesdeRequest($request, $empresaQuery);
        $articulo = $this->etiquetaArticulo($filtros['articulo_id'] ?? null);
        $cuentaDebe = $this->etiquetaCuenta($filtros['cuentacontable_debe_id'] ?? null);
        $cuentaHaber = $this->etiquetaCuenta($filtros['cuentacontable_haber_id'] ?? null);

        if (
            (int) ($filtros['empresa_id'] ?? 0) > 0
            && (int) ($filtros['articulo_id'] ?? 0) > 0
            && (empty($filtros['cuentacontable_debe_id']) || empty($filtros['cuentacontable_haber_id']))
        ) {
            $sugeridas = $this->service->sugerirCuentas(
                (int) $filtros['empresa_id'],
                (int) $filtros['articulo_id']
            );
            if (empty($filtros['cuentacontable_debe_id']) && ! empty($sugeridas['debe_id'])) {
                $filtros['cuentacontable_debe_id'] = $sugeridas['debe_id'];
                $cuentaDebe = $sugeridas['debe'];
            }
            if (empty($filtros['cuentacontable_haber_id']) && ! empty($sugeridas['haber_id'])) {
                $filtros['cuentacontable_haber_id'] = $sugeridas['haber_id'];
                $cuentaHaber = $sugeridas['haber'];
            }
        }

        return view('contable.ajuste_costo_tito.crear', [
            'filtros' => $filtros,
            'empresa_query' => $empresaQuery,
            'articulo' => $articulo,
            'cuentaDebe' => $cuentaDebe,
            'cuentaHaber' => $cuentaHaber,
            'sentidos' => [
                AjusteCostoTitoService::SENTIDO_BAJA => 'Baja de costo (Haber inventario)',
                AjusteCostoTitoService::SENTIDO_ALTA => 'Alta de costo (Debe inventario)',
            ],
        ]);
    }

    public function ver(int $id)
    {
        can('listar-ajuste-costo-tito');
        $ajuste = $this->repository->findConDetalle($id);

        return view('contable.ajuste_costo_tito.ver', [
            'ajuste' => $ajuste,
        ]);
    }

    public function editar(int $id)
    {
        can('actualizar-ajuste-costo-tito');
        $ajuste = $this->repository->findConDetalle($id);

        return view('contable.ajuste_costo_tito.editar', [
            'ajuste' => $ajuste,
        ]);
    }

    public function actualizar(Request $request, int $id)
    {
        can('actualizar-ajuste-costo-tito');

        try {
            $this->service->actualizarObservacion($id, (string) $request->input('observacion', ''));
        } catch (\Throwable $e) {
            return redirect()
                ->route('editar_ajuste_costo_tito', $id)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('ajuste_costo_tito')
            ->with('mensaje', 'Observación actualizada.');
    }

    public function preview(Request $request)
    {
        can('ejecutar-ajuste-costo-tito');

        try {
            $empresaQuery = $this->empresaRepository->allFiltrado();
            $input = $this->inputProcesoDesdeRequest($request, $empresaQuery);
            $preview = $this->service->preview($input);

            return response()->json(['ok' => true, 'preview' => $preview]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    public function sugerirCuentas(Request $request)
    {
        can('ejecutar-ajuste-costo-tito');

        $empresaId = (int) $request->input('empresa_id', 0);
        $articuloId = (int) $request->input('articulo_id', 0);
        if ($empresaId <= 0 || $articuloId <= 0) {
            return response()->json(['ok' => false, 'error' => 'Empresa y artículo requeridos.'], 422);
        }

        return response()->json([
            'ok' => true,
            'cuentas' => $this->service->sugerirCuentas($empresaId, $articuloId),
        ]);
    }

    public function aplicar(Request $request)
    {
        can('ejecutar-ajuste-costo-tito');

        $empresaQuery = $this->empresaRepository->allFiltrado();
        try {
            $input = $this->inputProcesoDesdeRequest($request, $empresaQuery);
            $resultado = $this->service->aplicar($input, (int) Auth::id());
        } catch (\Throwable $e) {
            return redirect()
                ->route('crear_ajuste_costo_tito', $this->filtrosProcesoDesdeRequest($request, $empresaQuery))
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('ver_ajuste_costo_tito', $resultado['ajuste_id'])
            ->with(
                'mensaje',
                'Ajuste aplicado. Asiento '.$resultado['numeroasiento']
                .' — COM: '.$resultado['coms']
                .' — TRA: '.$resultado['tras']
            );
    }

    public function anular(Request $request, int $id)
    {
        can('anular-ajuste-costo-tito');

        try {
            $this->service->anular($id, (int) Auth::id());
        } catch (\Throwable $e) {
            return redirect()
                ->route('ver_ajuste_costo_tito', $id)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('ver_ajuste_costo_tito', $id)
            ->with('mensaje', 'Ajuste anulado: se restauraron precios COM/TRA y se eliminó el asiento.');
    }

    public function eliminar(int $id)
    {
        can('borrar-ajuste-costo-tito');

        try {
            $this->service->eliminar($id);
        } catch (\Throwable $e) {
            return redirect()
                ->route('ver_ajuste_costo_tito', $id)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('ajuste_costo_tito')
            ->with('mensaje', 'Ajuste eliminado.');
    }

    /**
     * @param  \Illuminate\Support\Collection<int, mixed>  $empresaQuery
     * @return array<string, mixed>
     */
    private function filtrosProcesoDesdeRequest(Request $request, $empresaQuery): array
    {
        $empresaId = (int) $request->input('empresa_id', 0);
        if ($empresaId <= 0 && $empresaQuery->count() === 1) {
            $empresaId = (int) $empresaQuery->first()->id;
        }

        return [
            'empresa_id' => $empresaId,
            'articulo_id' => (int) $request->input('articulo_id', 0) ?: null,
            'fecha' => (string) $request->input('fecha', date('Y-m-d')),
            'importe' => $request->input('importe'),
            'sentido' => (string) $request->input('sentido', AjusteCostoTitoService::SENTIDO_BAJA),
            'cuentacontable_debe_id' => (int) $request->input('cuentacontable_debe_id', 0) ?: null,
            'cuentacontable_haber_id' => (int) $request->input('cuentacontable_haber_id', 0) ?: null,
            'observacion' => (string) $request->input('observacion', ''),
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, mixed>  $empresaQuery
     * @return array<string, mixed>
     */
    private function inputProcesoDesdeRequest(Request $request, $empresaQuery): array
    {
        $filtros = $this->filtrosProcesoDesdeRequest($request, $empresaQuery);
        $comIds = $request->input('com_linea_ids', []);
        if (! is_array($comIds)) {
            $comIds = [];
        }
        $traIds = $request->input('tra_linea_ids', []);
        if (! is_array($traIds)) {
            $traIds = [];
        }

        return [
            'empresa_id' => (int) ($filtros['empresa_id'] ?? 0),
            'articulo_id' => (int) ($filtros['articulo_id'] ?? 0),
            'fecha' => (string) ($filtros['fecha'] ?? ''),
            'importe' => (float) ($filtros['importe'] ?? 0),
            'sentido' => (string) ($filtros['sentido'] ?? AjusteCostoTitoService::SENTIDO_BAJA),
            'cuentacontable_debe_id' => (int) ($filtros['cuentacontable_debe_id'] ?? 0),
            'cuentacontable_haber_id' => (int) ($filtros['cuentacontable_haber_id'] ?? 0),
            'observacion' => $filtros['observacion'] ?? null,
            'com_linea_ids' => array_values(array_filter(array_map('intval', $comIds))),
            'tra_linea_ids' => array_values(array_filter(array_map('intval', $traIds))),
        ];
    }

    /**
     * @return array{id: int, codigo: string, descripcion: string}|null
     */
    private function etiquetaArticulo(int|string|null $id): ?array
    {
        $id = (int) $id;
        if ($id <= 0) {
            return null;
        }
        $a = Articulo::query()->find($id, ['id', 'sku', 'descripcion']);
        if (! $a) {
            return ['id' => $id, 'codigo' => '', 'descripcion' => ''];
        }

        return [
            'id' => (int) $a->id,
            'codigo' => (string) $a->sku,
            'descripcion' => (string) $a->descripcion,
        ];
    }

    /**
     * @return array{id: int, codigo: string, nombre: string}|null
     */
    private function etiquetaCuenta(int|string|null $id): ?array
    {
        $id = (int) $id;
        if ($id <= 0) {
            return null;
        }
        $c = Cuentacontable::query()->find($id, ['id', 'codigo', 'nombre']);
        if (! $c) {
            return ['id' => $id, 'codigo' => '', 'nombre' => ''];
        }

        return [
            'id' => (int) $c->id,
            'codigo' => (string) $c->codigo,
            'nombre' => (string) $c->nombre,
        ];
    }
}
