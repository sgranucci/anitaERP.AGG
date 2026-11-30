<?php

namespace App\Http\Controllers\Contable;

use App\Http\Controllers\Controller;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Services\Configuracion\SircipDdjjService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Throwable;

/**
 * Presentación mensual SIRCIP (DDJJ de percepciones): consulta del período y descarga del ZIP con el TXT.
 */
class SircipDdjjController extends Controller
{
    private const POR_PAGINA = 50;

    public function __construct(
        private readonly SircipDdjjService $servicio,
        private readonly EmpresaRepositoryInterface $empresaRepository,
    ) {
    }

    public function index(Request $request)
    {
        can('listar-sircip-ddjj');

        $empresaQuery = $this->empresaRepository->allFiltrado();
        $filtros = $this->filtros($request, $empresaQuery);
        $resultado = null;
        $filas = null;

        if ($request->boolean('consultar') && $filtros['empresa_id']) {
            ini_set('memory_limit', '-1');
            ini_set('max_execution_time', '0');
            try {
                $resultado = $this->servicio->generar((int) $filtros['empresa_id'], $filtros['periodo']);
            } catch (Throwable $e) {
                return back()->withInput()->withErrors(['periodo' => $e->getMessage()]);
            }
            $pagina = max(1, (int) $request->input('page', 1));
            $lineas = $resultado['lineas'];
            $filas = new LengthAwarePaginator(
                array_map(static fn (string $l) => explode(',', $l), array_slice($lineas, ($pagina - 1) * self::POR_PAGINA, self::POR_PAGINA)),
                count($lineas),
                self::POR_PAGINA,
                $pagina,
                ['path' => route('sircip_ddjj'), 'query' => $this->query($filtros)],
            );
        }

        return view('contable.sircip_ddjj.index', [
            'empresa_query' => $empresaQuery,
            'filtros' => $filtros,
            'resultado' => $resultado,
            'filas' => $filas,
            'filtrosQuery' => $this->query($filtros),
        ]);
    }

    public function exportar(Request $request)
    {
        can('exportar-sircip-ddjj');

        $empresaQuery = $this->empresaRepository->allFiltrado();
        $filtros = $this->filtros($request, $empresaQuery);
        if (! $filtros['empresa_id']) {
            return $this->volver($filtros, 'Debe indicar la empresa.');
        }

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');
        try {
            $resultado = $this->servicio->generar((int) $filtros['empresa_id'], $filtros['periodo']);
            $zip = $this->servicio->escribirZip($resultado, storage_path('app/sircip/ddjj'));
        } catch (Throwable $e) {
            return $this->volver($filtros, $e->getMessage());
        }

        return response()->download($zip, basename($zip));
    }

    private function volver(array $filtros, string $mensaje): RedirectResponse
    {
        return redirect()->route('sircip_ddjj', $this->query($filtros) + ['consultar' => 1])->withErrors(['periodo' => $mensaje]);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, mixed>  $empresaQuery
     * @return array{empresa_id: ?int, mes: int, anio: int, periodo: string}
     */
    private function filtros(Request $request, $empresaQuery): array
    {
        $empresaId = $request->filled('empresa_id') ? (int) $request->input('empresa_id') : null;
        if ($empresaId === null && $empresaQuery->count() === 1) {
            $empresaId = (int) $empresaQuery->first()->id;
        }
        if ($empresaId !== null && ! $empresaQuery->contains('id', $empresaId)) {
            $empresaId = null;
        }
        $anterior = strtotime('first day of last month');
        $mes = min(12, max(1, (int) $request->input('mes', (int) date('n', $anterior))));
        $anio = min(2100, max(2000, (int) $request->input('anio', (int) date('Y', $anterior))));

        return [
            'empresa_id' => $empresaId,
            'mes' => $mes,
            'anio' => $anio,
            'periodo' => sprintf('%04d%02d', $anio, $mes),
        ];
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, int|null>
     */
    private function query(array $filtros): array
    {
        return ['empresa_id' => $filtros['empresa_id'], 'mes' => $filtros['mes'], 'anio' => $filtros['anio'], 'consultar' => 1];
    }
}
