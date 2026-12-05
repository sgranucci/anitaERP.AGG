<?php

namespace App\Http\Controllers\Caja;

use App\Http\Controllers\Controller;
use App\Models\Caja\CompensacionAcuerdo;
use App\Models\Caja\CompensacionVinculo;
use App\Repositories\Configuracion\EmpresaRepository;
use App\Services\Caja\CompensacionVinculoService;
use App\Support\Caja\CompensacionCuitVinculoSupport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class CompensacionVinculoController extends Controller
{
    public function __construct(
        private EmpresaRepository $empresaRepository,
        private CompensacionVinculoService $vinculoService,
    ) {
    }

    public function index(Request $request)
    {
        can('administrar-vinculo-compensacion');

        $empresaQuery = $this->empresaRepository->allFiltrado();
        $empresaId = (int) ($request->input('empresa_id') ?: ($empresaQuery->count() === 1 ? $empresaQuery->first()->id : 0));
        if ($empresaId > 0 && ! $this->empresaRepository->empresaIdPermitida($empresaId)) {
            abort(403);
        }

        $filtroActivo = trim((string) $request->input('filtro_activo', '1'));
        if (! in_array($filtroActivo, ['1', '0', 'todos'], true)) {
            $filtroActivo = '1';
        }

        $query = CompensacionVinculo::query()
            ->with(['cliente:id,codigo,nombre,numerodocumento', 'proveedor:id,codigo,nombre,nroinscripcion', 'empresa:id,nombre']);
        if ($empresaId > 0) {
            $query->where('empresa_id', $empresaId);
        } else {
            $this->empresaRepository->aplicarFiltroEmpresasAsignadas($query);
        }
        if ($filtroActivo === '1') {
            $query->where('activo', true);
        } elseif ($filtroActivo === '0') {
            $query->where('activo', false);
        }
        $vinculos = $query->orderByDesc('id')->paginate(20)->appends($request->query());

        return view('caja.compensacion.vinculos.index', [
            'vinculos' => $vinculos,
            'empresa_query' => $empresaQuery,
            'empresa_id' => $empresaId > 0 ? $empresaId : null,
            'filtro_activo' => $filtroActivo,
        ]);
    }

    public function crear(Request $request)
    {
        can('administrar-vinculo-compensacion');
        $empresaQuery = $this->empresaRepository->allFiltrado();

        return view('caja.compensacion.vinculos.crear', [
            'empresa_query' => $empresaQuery,
            'empresa_id' => $request->input('empresa_id') ?: ($empresaQuery->count() === 1 ? $empresaQuery->first()->id : null),
            'aviso_cuit' => null,
        ]);
    }

    public function guardar(Request $request)
    {
        can('administrar-vinculo-compensacion');
        $data = $request->validate([
            'empresa_id' => 'required|integer|min:1',
            'cliente_id' => 'required|integer|min:1',
            'proveedor_id' => 'required|integer|min:1',
            'activo' => 'nullable|in:0,1',
            'observaciones' => 'nullable|string|max:2000',
            'confirmar_cuit_distinto' => 'nullable|in:1',
        ]);
        if (! $this->empresaRepository->empresaIdPermitida((int) $data['empresa_id'])) {
            abort(403);
        }

        $aviso = $this->vinculoService->cuitCoincideWarning((int) $data['cliente_id'], (int) $data['proveedor_id']);
        if ($aviso && empty($data['confirmar_cuit_distinto'])) {
            return redirect()
                ->route('crear_compensacion_vinculo')
                ->withInput()
                ->withErrors(['cliente_id' => $aviso.' Marque la confirmación para continuar.']);
        }

        try {
            $vinculo = $this->vinculoService->crearVinculo([
                'empresa_id' => (int) $data['empresa_id'],
                'cliente_id' => (int) $data['cliente_id'],
                'proveedor_id' => (int) $data['proveedor_id'],
                'activo' => ($data['activo'] ?? '1') === '1',
                'observaciones' => $data['observaciones'] ?? null,
            ]);
        } catch (RuntimeException $e) {
            return redirect()->back()->withInput()->withErrors(['cliente_id' => $e->getMessage()]);
        }

        return redirect()
            ->route('editar_compensacion_vinculo', $vinculo->id)
            ->with('mensaje', 'Vínculo creado. Cargue y active el acuerdo para poder compensar.');
    }

    public function editar($id)
    {
        can('administrar-vinculo-compensacion');
        $vinculo = CompensacionVinculo::query()
            ->with([
                'cliente:id,codigo,nombre,numerodocumento',
                'proveedor:id,codigo,nombre,nroinscripcion',
                'acuerdos.archivos',
            ])
            ->findOrFail($id);
        if (! $this->empresaRepository->empresaIdPermitida((int) $vinculo->empresa_id)) {
            abort(403);
        }

        return view('caja.compensacion.vinculos.editar', [
            'vinculo' => $vinculo,
            'aviso_cuit' => $this->vinculoService->cuitCoincideWarning(
                (int) $vinculo->cliente_id,
                (int) $vinculo->proveedor_id
            ),
        ]);
    }

    public function actualizar(Request $request, $id)
    {
        can('administrar-vinculo-compensacion');
        $vinculo = CompensacionVinculo::query()->findOrFail($id);
        if (! $this->empresaRepository->empresaIdPermitida((int) $vinculo->empresa_id)) {
            abort(403);
        }
        $data = $request->validate([
            'activo' => 'required|in:0,1',
            'observaciones' => 'nullable|string|max:2000',
        ]);
        $this->vinculoService->actualizarVinculo($vinculo, [
            'activo' => $data['activo'] === '1',
            'observaciones' => $data['observaciones'] ?? null,
        ]);

        return redirect()
            ->route('compensacion_vinculos')
            ->with('mensaje', 'Vínculo actualizado.');
    }

    public function guardarAcuerdo(Request $request, $id)
    {
        can('administrar-vinculo-compensacion');
        $vinculo = CompensacionVinculo::query()->findOrFail($id);
        if (! $this->empresaRepository->empresaIdPermitida((int) $vinculo->empresa_id)) {
            abort(403);
        }
        $data = $request->validate([
            'vigente_desde' => 'required|date',
            'vigente_hasta' => 'nullable|date|after_or_equal:vigente_desde',
            'observaciones' => 'nullable|string|max:2000',
            'permite_no_vencidas' => 'nullable|in:0,1',
            'nombrearchivos' => 'nullable|array',
            'nombrearchivos.*' => 'nullable|file|max:10240',
        ]);

        $archivos = array_values(array_filter($request->file('nombrearchivos', []) ?: []));
        $this->vinculoService->crearAcuerdoBorrador($vinculo, [
            'vigente_desde' => $data['vigente_desde'],
            'vigente_hasta' => $data['vigente_hasta'] ?? null,
            'observaciones' => $data['observaciones'] ?? null,
            'permite_no_vencidas' => isset($data['permite_no_vencidas']) ? $data['permite_no_vencidas'] === '1' : null,
        ], $archivos);

        return redirect()
            ->route('editar_compensacion_vinculo', $vinculo->id)
            ->with('mensaje', 'Acuerdo en borrador. Adjunte el PDF (si falta) y actívelo.');
    }

    public function activarAcuerdo($vinculoId, $acuerdoId)
    {
        can('administrar-vinculo-compensacion');
        $vinculo = CompensacionVinculo::query()->findOrFail($vinculoId);
        if (! $this->empresaRepository->empresaIdPermitida((int) $vinculo->empresa_id)) {
            abort(403);
        }
        $acuerdo = CompensacionAcuerdo::query()
            ->where('vinculo_id', $vinculo->id)
            ->findOrFail($acuerdoId);
        try {
            $this->vinculoService->activarAcuerdo($acuerdo);
        } catch (RuntimeException $e) {
            return redirect()->back()->withErrors(['acuerdo' => $e->getMessage()]);
        }

        return redirect()
            ->route('editar_compensacion_vinculo', $vinculo->id)
            ->with('mensaje', 'Acuerdo activado.');
    }

    public function suspenderAcuerdo($vinculoId, $acuerdoId)
    {
        can('administrar-vinculo-compensacion');
        $vinculo = CompensacionVinculo::query()->findOrFail($vinculoId);
        if (! $this->empresaRepository->empresaIdPermitida((int) $vinculo->empresa_id)) {
            abort(403);
        }
        $acuerdo = CompensacionAcuerdo::query()
            ->where('vinculo_id', $vinculo->id)
            ->findOrFail($acuerdoId);
        $this->vinculoService->suspenderAcuerdo($acuerdo);

        return redirect()
            ->route('editar_compensacion_vinculo', $vinculo->id)
            ->with('mensaje', 'Acuerdo suspendido.');
    }

    public function sugerirCuit(Request $request)
    {
        can('administrar-vinculo-compensacion');
        $empresaId = (int) $request->input('empresa_id');
        if ($empresaId <= 0 || ! $this->empresaRepository->empresaIdPermitida($empresaId)) {
            return response()->json(['ok' => false, 'mensaje' => 'Empresa inválida'], 422);
        }
        $existentes = CompensacionCuitVinculoSupport::paresExistentes($empresaId)->all();
        $pares = array_values(array_filter(
            CompensacionCuitVinculoSupport::sugerirPares($empresaId, $request->input('cuit')),
            static fn (array $p) => ! in_array($p['cliente_id'].':'.$p['proveedor_id'], $existentes, true)
        ));

        return response()->json(['ok' => true, 'pares' => $pares]);
    }

    public function descargarArchivoAcuerdo($vinculoId, $acuerdoId, $archivoId)
    {
        can('administrar-vinculo-compensacion');
        $vinculo = CompensacionVinculo::query()->findOrFail($vinculoId);
        if (! $this->empresaRepository->empresaIdPermitida((int) $vinculo->empresa_id)) {
            abort(403);
        }
        $acuerdo = CompensacionAcuerdo::query()->where('vinculo_id', $vinculo->id)->findOrFail($acuerdoId);
        $archivo = $acuerdo->archivos()->whereKey($archivoId)->firstOrFail();
        $path = $archivo->storagePath();
        if (! Storage::exists($path)) {
            abort(404);
        }

        return Storage::download($path, $archivo->nombrearchivo);
    }
}
