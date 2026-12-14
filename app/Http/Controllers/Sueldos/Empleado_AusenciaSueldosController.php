<?php

namespace App\Http\Controllers\Sueldos;

use App\Http\Controllers\Controller;
use App\Support\Sueldos\EmpleadoLegajoVisualizacion;
use App\Http\Requests\ValidacionEmpleadoAusencia_Sueldos;
use App\Models\Sueldos\Empleado_Ausencia_Sueldos;
use App\Models\Sueldos\Empleado_Sueldos;
use App\Models\Sueldos\Novedad_Sueldos;
use App\Models\Sueldos\Tipo_Ausencia_Sueldos;
use App\Services\Sueldos\AusenciaNovedadSyncService;
use App\Services\Sueldos\DevengamientoVacacionesService;
use App\Services\Sueldos\NovedadMultiempresaReplicatorService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class Empleado_AusenciaSueldosController extends Controller
{
    private DevengamientoVacacionesService $devengamiento;

    private AusenciaNovedadSyncService $novedadSync;

    private NovedadMultiempresaReplicatorService $replicator;

    public function __construct(
        DevengamientoVacacionesService $devengamiento,
        AusenciaNovedadSyncService $novedadSync,
        NovedadMultiempresaReplicatorService $replicator
    ) {
        $this->devengamiento = $devengamiento;
        $this->novedadSync = $novedadSync;
        $this->replicator = $replicator;
    }

    /**
     * Panel HTML de la solapa (saldos + eventos + form).
     * Solo lectura del ledger: el motor corre al abrir/guardar el empleado o al mutar ausencias.
     */
    public function panel($empleadoId)
    {
        EmpleadoLegajoVisualizacion::autorizarComoEdicion();
        $empleado = Empleado_Sueldos::findOrFail($empleadoId);

        return $this->responderPanel($empleado);
    }

    public function guardar(ValidacionEmpleadoAusencia_Sueldos $request, $empleadoId)
    {
        can('actualizar-empleado-sueldos');
        $empleado = Empleado_Sueldos::findOrFail($empleadoId);

        $datos = $this->normalizar($request, $empleado);
        $ausencia = Empleado_Ausencia_Sueldos::create($datos);

        $this->devengamiento->recalcularEmpleado($empleado, $this->usuarioId());
        $this->novedadSync->sincronizar($ausencia->fresh(['tipo.concepto', 'empleado']));
        $this->replicator->replicarAusencia($ausencia->fresh(['tipo.concepto', 'empleado']));

        return $this->responderPanel($empleado, 'Ausencia registrada con éxito');
    }

    public function actualizar(ValidacionEmpleadoAusencia_Sueldos $request, $id)
    {
        can('actualizar-empleado-sueldos');
        $ausencia = Empleado_Ausencia_Sueldos::findOrFail($id);
        $empleado = Empleado_Sueldos::findOrFail($ausencia->empleado_id);

        $ausencia->update($this->normalizar($request, $empleado));

        $this->devengamiento->recalcularEmpleado($empleado, $this->usuarioId());
        $this->novedadSync->sincronizar($ausencia->fresh(['tipo.concepto', 'empleado']));
        $this->replicator->replicarAusencia($ausencia->fresh(['tipo.concepto', 'empleado']));

        return $this->responderPanel($empleado, 'Ausencia actualizada con éxito');
    }

    public function eliminar(Request $request, $id)
    {
        can('actualizar-empleado-sueldos');
        $ausencia = Empleado_Ausencia_Sueldos::findOrFail($id);
        $empleado = Empleado_Sueldos::findOrFail($ausencia->empleado_id);
        $ausenciaId = (int) $ausencia->id;
        $this->replicator->eliminarAusenciaHermanas($ausencia);
        $ausencia->delete();

        $this->novedadSync->anularPorAusencia($ausenciaId);
        $this->devengamiento->recalcularEmpleado($empleado, $this->usuarioId());

        return $this->responderPanel($empleado, 'Ausencia eliminada');
    }

    /**
     * Asigna Plus / Adelanto a varias vacaciones del empleado (las importadas de Anita vienen sin definir).
     * Solo cambia la modalidad. Si la ausencia ya tenía novedad de liquidación, la actualiza (422 / 420);
     * no genera novedades nuevas, para no reabrir períodos ya liquidados.
     */
    public function modalidad(Request $request, $empleadoId)
    {
        can('actualizar-empleado-sueldos');
        $empleado = Empleado_Sueldos::findOrFail($empleadoId);

        $datos = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'integer',
            'modalidad_vacaciones' => 'required|integer|in:'.implode(',', array_keys(Empleado_Ausencia_Sueldos::MODALIDADES_VACACIONES)),
        ]);

        $ausencias = Empleado_Ausencia_Sueldos::query()
            ->with('tipo.concepto')
            ->where('empleado_id', $empleado->id)
            ->whereIn('id', $datos['ids'])
            ->get()
            ->filter(fn ($a) => $a->tipo && $a->tipo->esVacaciones());

        $conNovedad = Novedad_Sueldos::query()
            ->whereIn('ausencia_id', $ausencias->pluck('id'))
            ->pluck('ausencia_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        foreach ($ausencias as $ausencia) {
            $ausencia->update(['modalidad_vacaciones' => (int) $datos['modalidad_vacaciones']]);
            if (in_array((int) $ausencia->id, $conNovedad, true)) {
                $this->novedadSync->sincronizar($ausencia->fresh(['tipo.concepto', 'empleado']));
            }
        }

        $etiqueta = Empleado_Ausencia_Sueldos::MODALIDADES_VACACIONES[(int) $datos['modalidad_vacaciones']];

        return $this->responderPanel($empleado, sprintf('%d vacación(es) marcadas como %s', $ausencias->count(), $etiqueta));
    }

    public function devengar(Request $request, $empleadoId)
    {
        can('actualizar-empleado-sueldos');
        $empleado = Empleado_Sueldos::findOrFail($empleadoId);
        $this->devengamiento->recalcularEmpleado($empleado, $this->usuarioId());

        return $this->responderPanel($empleado, 'Saldos de vacaciones recalculados');
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizar(ValidacionEmpleadoAusencia_Sueldos $request, Empleado_Sueldos $empleado): array
    {
        $tipo = Tipo_Ausencia_Sueldos::findOrFail($request->input('tipo_ausencia_id'));

        $desde = Carbon::parse($request->input('fecha_desde'));
        $hasta = Carbon::parse($request->input('fecha_hasta'));
        $tipoDias = $request->input('tipo_dias') ?: $tipo->tipo_dias ?: 'corridos';

        $dias = $request->input('dias');
        if ($dias === null || $dias === '' || (float) $dias <= 0) {
            $dias = DevengamientoVacacionesService::contarDias($desde, $hasta, $tipoDias);
        }

        $anioImputacion = $request->input('anio_imputacion');
        if ($tipo->esVacaciones() && ! $anioImputacion) {
            $anioImputacion = (int) $desde->year;
        }

        $modalidad = null;
        if ($tipo->esVacaciones()) {
            $modalidadRaw = (int) $request->input('modalidad_vacaciones', Empleado_Ausencia_Sueldos::MODALIDAD_VACACIONES_PLUS);
            $modalidad = isset(Empleado_Ausencia_Sueldos::MODALIDADES_VACACIONES[$modalidadRaw])
                ? $modalidadRaw
                : Empleado_Ausencia_Sueldos::MODALIDAD_VACACIONES_PLUS;
        }

        return [
            'empleado_id' => $empleado->id,
            'tipo_ausencia_id' => $tipo->id,
            'anio_imputacion' => $anioImputacion ? (int) $anioImputacion : null,
            'fecha_desde' => $desde->toDateString(),
            'fecha_hasta' => $hasta->toDateString(),
            'fecha_programada' => $this->fechaOpcional($request->input('fecha_programada')),
            'fecha_real' => $this->fechaOpcional($request->input('fecha_real')),
            'dias' => (float) $dias,
            'tipo_dias' => $tipoDias,
            'modalidad_vacaciones' => $modalidad,
            'estado' => $request->input('estado'),
            'observacion' => $request->input('observacion'),
            'usuario_id' => $this->usuarioId(),
        ];
    }

    private function fechaOpcional(mixed $valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        return Carbon::parse($valor)->toDateString();
    }

    private function responderPanel(Empleado_Sueldos $empleado, ?string $mensaje = null)
    {
        $resumen = $this->devengamiento->resumen($empleado);
        $ausencias = $empleado->ausencias()->with('tipo')->get();
        $tipos = Tipo_Ausencia_Sueldos::query()->activos()->orderBy('orden')->orderBy('nombre')->get();

        $html = view('sueldos.empleado.partials.ausencias', [
            'empleado' => $empleado,
            'resumen' => $resumen,
            'ausencias' => $ausencias,
            'tipos' => $tipos,
            'puedeEditar' => EmpleadoLegajoVisualizacion::puedeMutar(can('actualizar-empleado-sueldos', false)),
        ])->render();

        return response()->json(['html' => $html, 'mensaje' => $mensaje, 'resumen' => $resumen]);
    }

    private function usuarioId(): ?int
    {
        $id = auth()->id();

        return $id !== null ? (int) $id : null;
    }
}
