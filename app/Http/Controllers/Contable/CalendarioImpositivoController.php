<?php

declare(strict_types=1);

namespace App\Http\Controllers\Contable;

use App\Exports\Contable\CalendarioImpositivoKpiExport;
use App\Http\Controllers\Controller;
use App\Models\Contable\Calendario_Impositivo_Carga;
use App\Models\Contable\Calendario_Impositivo_Colaboradora;
use App\Models\Contable\Calendario_Impositivo_Dia_No_Laborable;
use App\Models\Contable\Calendario_Impositivo_Impuesto_Concepto;
use App\Models\Contable\Calendario_Impositivo_Motivo;
use App\Models\Contable\Calendario_Impositivo_Motivo_Demora;
use App\Models\Contable\Calendario_Impositivo_Sp_Parametro;
use App\Models\Contable\Calendario_Impositivo_Tarea;
use App\Models\Seguridad\Usuario;
use App\Services\Contable\CalendarioImpositivo\CalendarioImpositivoConfigService;
use App\Services\Contable\CalendarioImpositivo\CalendarioImpositivoDiasHabilesService;
use App\Services\Contable\CalendarioImpositivo\CalendarioImpositivoHistorialService;
use App\Services\Contable\CalendarioImpositivo\CalendarioImpositivoImportService;
use App\Services\Contable\CalendarioImpositivo\CalendarioImpositivoKpiService;
use App\Services\Contable\CalendarioImpositivo\CalendarioImpositivoPresencialidadService;
use App\Services\Contable\CalendarioImpositivo\ImpuestosCargaAnualService;
use App\Services\Contable\CalendarioImpositivo\ImpuestosDashboardService;
use App\Support\Contable\CalendarioImpositivoAccessSupport as Access;
use App\Support\Contable\CalendarioImpositivoImpuestosSupport as ImpuestosEmp;
use App\Support\Contable\CalendarioImpositivoPeriodoSupport as Periodo;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Maatwebsite\Excel\Facades\Excel;

class CalendarioImpositivoController extends Controller
{
    public function __construct(
        private readonly CalendarioImpositivoKpiService $kpi,
        private readonly CalendarioImpositivoImportService $import,
        private readonly CalendarioImpositivoConfigService $config,
        private readonly CalendarioImpositivoDiasHabilesService $dias,
        private readonly CalendarioImpositivoPresencialidadService $presencialidad,
        private readonly CalendarioImpositivoHistorialService $historial,
        private readonly ImpuestosDashboardService $impuestosDash,
        private readonly ImpuestosCargaAnualService $impuestosCarga,
    ) {
        $this->middleware('auth');
    }

    public function index()
    {
        if (Access::puedeVerTablero()) {
            return redirect()->route('calendario_impositivo_tablero');
        }

        return redirect()->route('calendario_impositivo_mis_tareas');
    }

    public function misTareas(Request $request)
    {
        Access::assertPuede('mis_tareas');

        $periodo = $this->resolverPeriodo($request->query('periodo'));
        $usuarioId = Access::usuarioId();

        if (Access::esResponsable() && $request->filled('usuario_id')) {
            $usuarioId = (int) $request->query('usuario_id');
        }

        $tareas = $this->kpi->tareasPeriodo($periodo, $usuarioId)
            ->filter(fn (Calendario_Impositivo_Tarea $t) => ! $t->estaAnulada())
            ->values();
        $periodos = $this->periodosCargados();
        $feriados = array_flip($this->dias->feriadosSector());
        $colaboradoras = Access::esResponsable() ? $this->kpi->colaboradoras() : collect();
        $hoy = Carbon::today()->toDateString();
        $diaSel = $request->query('dia');
        $motivosDemora = Calendario_Impositivo_Motivo_Demora::query()
            ->where('activo', true)
            ->orderBy('orden')
            ->get();
        $medirDesde = $this->config->medirDesde()?->toDateString();

        return view('contable.calendario_impositivo.mis_tareas', compact(
            'periodo',
            'periodos',
            'tareas',
            'feriados',
            'colaboradoras',
            'usuarioId',
            'hoy',
            'diaSel',
            'motivosDemora',
            'medirDesde',
        ));
    }

    public function cerrarTarea(Request $request, int $id)
    {
        Access::assertPuede('cerrar');

        $tarea = Calendario_Impositivo_Tarea::query()->findOrFail($id);
        if ($tarea->estaAnulada()) {
            return response()->json(['ok' => false, 'mensaje' => 'La tarea está anulada.'], 422);
        }
        if (! Access::esResponsable() && (int) $tarea->usuario_id !== Access::usuarioId()) {
            abort(403, 'Solo puede cerrar sus propias tareas.');
        }

        $data = $request->validate([
            'tipo_cierre' => 'required|in:payment,filing',
            'nro_presentacion' => 'nullable|string|max:120',
            'observaciones' => 'nullable|string|max:2000',
            'motivo_demora_id' => 'nullable|integer|exists:calendario_impositivo_motivo_demora,id',
            'motivo_demora_obs' => 'nullable|string|max:2000',
        ]);

        if ($data['tipo_cierre'] === Calendario_Impositivo_Tarea::CIERRE_FILING
            && trim((string) ($data['nro_presentacion'] ?? '')) === '') {
            return response()->json(['ok' => false, 'mensaje' => 'Ingresá el Nº de presentación.'], 422);
        }

        $hoy = Carbon::today()->toDateString();
        $ef = $tarea->diaAsignadoEfectivo();
        $medirDesde = $this->config->medirDesde()?->toDateString();
        // Antes de "medir desde" no cuenta demora ni pide motivo.
        $enMedicion = $ef === null || $medirDesde === null || $ef >= $medirDesde;
        $tarde = $enMedicion && $ef !== null && $ef < $hoy;
        $demoraEstado = null;
        $motivoId = null;
        $motivoObs = null;

        if ($tarde) {
            $motivoId = (int) ($data['motivo_demora_id'] ?? 0);
            if ($motivoId <= 0) {
                return response()->json(['ok' => false, 'mensaje' => 'Tenés que elegir el motivo de la demora.'], 422);
            }
            $motivo = Calendario_Impositivo_Motivo_Demora::query()->findOrFail($motivoId);
            $motivoObs = trim((string) ($data['motivo_demora_obs'] ?? ''));
            if ($motivo->requiere_obs && $motivoObs === '') {
                return response()->json(['ok' => false, 'mensaje' => 'Con ese motivo la observación es obligatoria.'], 422);
            }
            $demoraEstado = $motivo->cuenta_fallo_inmediato
                ? Calendario_Impositivo_Tarea::DEMORA_PROPIA
                : Calendario_Impositivo_Tarea::DEMORA_PENDIENTE;
        }

        $tarea->update([
            'estado' => Calendario_Impositivo_Tarea::ESTADO_DONE,
            'cerrado_at' => now(),
            'tipo_cierre' => $data['tipo_cierre'],
            'nro_presentacion' => $data['tipo_cierre'] === 'filing'
                ? trim((string) $data['nro_presentacion'])
                : null,
            'observaciones' => $data['observaciones'] ?? null,
            'cerrado_por_usuario_id' => Access::usuarioId(),
            'motivo_demora_id' => $motivoId,
            'motivo_demora_obs' => $motivoObs,
            'demora_estado' => $demoraEstado,
            'demora_aprobado_por_usuario_id' => null,
            'demora_aprobado_at' => null,
        ]);

        return response()->json(['ok' => true, 'mensaje' => 'Tarea completada.']);
    }

    public function reabrirTarea(int $id)
    {
        Access::assertPuede('cerrar');

        $tarea = Calendario_Impositivo_Tarea::query()->findOrFail($id);
        if (! Access::esResponsable() && (int) $tarea->usuario_id !== Access::usuarioId()) {
            abort(403, 'Solo puede reabrir sus propias tareas.');
        }

        $tarea->update([
            'estado' => Calendario_Impositivo_Tarea::ESTADO_PENDING,
            'cerrado_at' => null,
            'tipo_cierre' => null,
            'nro_presentacion' => null,
            'observaciones' => null,
            'cerrado_por_usuario_id' => null,
            'motivo_demora_id' => null,
            'motivo_demora_obs' => null,
            'demora_estado' => null,
            'demora_aprobado_por_usuario_id' => null,
            'demora_aprobado_at' => null,
        ]);

        return response()->json(['ok' => true, 'mensaje' => 'Tarea marcada como pendiente.']);
    }

    public function aprobarDemora(int $id)
    {
        Access::assertPuede('tablero');
        if (! Access::puedeAprobarDemoras()) {
            abort(403);
        }

        $tarea = Calendario_Impositivo_Tarea::query()->findOrFail($id);
        if ($tarea->demora_estado !== Calendario_Impositivo_Tarea::DEMORA_PENDIENTE
            && $tarea->demora_estado !== Calendario_Impositivo_Tarea::DEMORA_RECHAZADO) {
            return response()->json(['ok' => false, 'mensaje' => 'La demora no está pendiente de aprobación.'], 422);
        }

        $tarea->update([
            'demora_estado' => Calendario_Impositivo_Tarea::DEMORA_APROBADO,
            'demora_aprobado_por_usuario_id' => Access::usuarioId(),
            'demora_aprobado_at' => now(),
        ]);

        return response()->json(['ok' => true]);
    }

    public function rechazarDemora(int $id)
    {
        Access::assertPuede('tablero');
        if (! Access::puedeAprobarDemoras()) {
            abort(403);
        }

        $tarea = Calendario_Impositivo_Tarea::query()->findOrFail($id);
        $tarea->update([
            'demora_estado' => Calendario_Impositivo_Tarea::DEMORA_RECHAZADO,
            'demora_aprobado_por_usuario_id' => Access::usuarioId(),
            'demora_aprobado_at' => now(),
        ]);

        return response()->json(['ok' => true]);
    }

    public function cargar(Request $request)
    {
        Access::assertPuede('cargar');

        $cargas = Calendario_Impositivo_Carga::query()
            ->with('usuario:id,usuario,nombre')
            ->orderByDesc('periodo')
            ->get();

        $stats = [];
        foreach ($cargas as $carga) {
            $tareas = Calendario_Impositivo_Tarea::query()->where('carga_id', $carga->id)->get();
            $por = [];
            foreach ($this->kpi->colaboradoras() as $col) {
                $m = $tareas->where('usuario_id', $col->usuario_id)->where('anulada', false);
                $por[$col->hoja_nombre] = [
                    'tareas' => $m->count(),
                    'horas' => (float) $m->sum('horas'),
                ];
            }
            $stats[$carga->id] = $por;
        }

        $diasNoLaborables = $this->dias->listado();
        $colaboradoras = $this->kpi->colaboradoras();
        $medirDesde = $this->config->get('medir_desde');
        $horasDia = $this->config->horasDia();
        $alertasReferenteEmails = $this->config->get('alertas_referente_emails', '');
        $spParams = Calendario_Impositivo_Sp_Parametro::query()
            ->with('usuario:id,usuario,nombre')
            ->orderBy('orden')
            ->get();

        $responsableIds = \App\Models\Contable\Calendario_Impositivo_Perfil::query()
            ->where('perfil', \App\Models\Contable\Calendario_Impositivo_Perfil::RESPONSABLE)
            ->pluck('usuario_id')
            ->all();
        $usuarios = Usuario::query()
            ->where(function ($q) use ($colaboradoras, $responsableIds) {
                $q->whereIn('id', $colaboradoras->pluck('usuario_id')->all())
                    ->orWhereIn('id', $responsableIds);
            })
            ->orderBy('nombre')
            ->get(['id', 'usuario', 'nombre']);

        $periodoEdicion = $this->resolverPeriodo($request->query('periodo'));
        $tareasMes = Calendario_Impositivo_Tarea::query()
            ->with('usuario:id,usuario,nombre')
            ->where('periodo', $periodoEdicion)
            ->orderBy('dia_asignado')
            ->orderBy('id')
            ->get();
        $historial = $this->historial->delPeriodo($periodoEdicion);
        $periodos = $this->periodosCargados();
        $previewKey = $request->query('preview');
        $preview = $previewKey ? Cache::get($this->previewCacheKey($previewKey)) : null;

        return view('contable.calendario_impositivo.cargar', compact(
            'cargas',
            'stats',
            'diasNoLaborables',
            'colaboradoras',
            'medirDesde',
            'horasDia',
            'alertasReferenteEmails',
            'spParams',
            'usuarios',
            'periodoEdicion',
            'tareasMes',
            'historial',
            'periodos',
            'preview',
            'previewKey',
        ));
    }

    public function importar(Request $request)
    {
        Access::assertPuede('cargar');

        $request->validate([
            'archivo' => 'required|file|mimes:xlsx,xls',
            'modo' => 'nullable|in:actualizar,reemplazar',
            'reemplazar' => 'nullable|boolean',
        ]);

        $modo = $request->input('modo', $request->boolean('reemplazar') ? 'reemplazar' : 'actualizar');
        $archivo = $request->file('archivo');

        try {
            if ($modo === 'actualizar') {
                $parsed = $this->import->leer($archivo);
                $existe = Calendario_Impositivo_Carga::query()->where('periodo', $parsed['periodo'])->exists();
                if (! $existe) {
                    // Primera carga del mes: crear directo (equivalente a reemplazar vacío).
                    $result = $this->import->importar($archivo, Access::usuarioId(), false);

                    return redirect()->route('calendario_impositivo_cargar', ['periodo' => $result['periodo']])
                        ->with('mensaje', Periodo::etiqueta($result['periodo']).': '.$result['tareas'].' tareas cargadas.');
                }

                $preview = $this->import->previewActualizar($archivo);
                $key = bin2hex(random_bytes(16));
                $tmp = storage_path('app/tmp/cal_imp_'.$key.'.xlsx');
                if (! is_dir(dirname($tmp))) {
                    mkdir(dirname($tmp), 0775, true);
                }
                $archivo->move(dirname($tmp), basename($tmp));
                $serial = [
                    'periodo' => $preview['periodo'],
                    'archivo_nombre' => $preview['archivo_nombre'] ?? null,
                    'cierres_conservados' => $preview['cierres_conservados'],
                    'altas' => $preview['altas'],
                    'mods' => array_map(fn ($m) => [
                        'tarea_id' => $m['tarea']->id,
                        'cambios' => $m['cambios'],
                        'datos' => $m['datos'],
                    ], $preview['mods']),
                    'bajas' => array_map(fn ($t) => [
                        'id' => $t->id,
                        'nombre' => $t->nombre,
                        'usuario_id' => $t->usuario_id,
                    ], $preview['bajas']),
                    'tmp' => $tmp,
                ];
                Cache::put($this->previewCacheKey($key), $serial, now()->addMinutes(30));

                return redirect()->route('calendario_impositivo_cargar', [
                    'periodo' => $preview['periodo'],
                    'preview' => $key,
                ]);
            }

            $result = $this->import->importar($archivo, Access::usuarioId(), true);
        } catch (\RuntimeException $e) {
            $msg = $e->getMessage();
            if (str_starts_with($msg, 'PERIODO_EXISTE:')) {
                $periodo = substr($msg, strlen('PERIODO_EXISTE:'));

                return redirect()->back()
                    ->with('advertencia', Periodo::etiqueta($periodo).' ya está cargado. Confirmá el reemplazo (se pierden los cierres de ese mes).')
                    ->with('periodo_existe', $periodo);
            }

            return redirect()->back()->with('error', $msg);
        }

        return redirect()->route('calendario_impositivo_cargar')
            ->with('mensaje', Periodo::etiqueta($result['periodo']).': '.$result['tareas'].' tareas cargadas.');
    }

    public function confirmarActualizar(Request $request)
    {
        Access::assertPuede('cargar');

        $data = $request->validate([
            'preview_key' => 'required|string',
            'motivo' => 'required|string|max:500',
        ]);

        $serial = Cache::get($this->previewCacheKey($data['preview_key']));
        if (! is_array($serial)) {
            return redirect()->route('calendario_impositivo_cargar')
                ->with('error', 'El resumen de cambios expiró. Volvé a subir el archivo.');
        }

        $mods = [];
        foreach ($serial['mods'] as $m) {
            $tarea = Calendario_Impositivo_Tarea::query()->find($m['tarea_id']);
            if (! $tarea) {
                continue;
            }
            $mods[] = ['tarea' => $tarea, 'cambios' => $m['cambios'], 'datos' => $m['datos']];
        }
        $bajas = [];
        foreach ($serial['bajas'] as $b) {
            $t = Calendario_Impositivo_Tarea::query()->find($b['id']);
            if ($t) {
                $bajas[] = $t;
            }
        }

        $preview = [
            'periodo' => $serial['periodo'],
            'altas' => $serial['altas'],
            'mods' => $mods,
            'bajas' => $bajas,
        ];

        $result = $this->import->aplicarActualizar(
            $preview,
            Access::usuarioId(),
            trim($data['motivo']),
            $serial['archivo_nombre'] ?? null,
        );

        Cache::forget($this->previewCacheKey($data['preview_key']));
        if (! empty($serial['tmp']) && is_file($serial['tmp'])) {
            @unlink($serial['tmp']);
        }

        return redirect()->route('calendario_impositivo_cargar', ['periodo' => $result['periodo']])
            ->with('mensaje', Periodo::etiqueta($result['periodo']).': actualización aplicada ('
                .$result['altas'].' altas, '.$result['mods'].' mods, '.$result['bajas'].' bajas). Se conservaron los cierres.');
    }

    public function borrarCarga(int $id)
    {
        Access::assertPuede('cargar');

        $carga = Calendario_Impositivo_Carga::query()->findOrFail($id);
        $periodo = $carga->periodo;
        Calendario_Impositivo_Motivo::query()->where('periodo', $periodo)->delete();
        $carga->tareas()->delete();
        $carga->delete();

        return redirect()->route('calendario_impositivo_cargar')
            ->with('mensaje', 'Se borró el calendario de '.Periodo::etiqueta($periodo).'.');
    }

    public function guardarTarea(Request $request)
    {
        Access::assertPuede('cargar');

        $data = $request->validate([
            'id' => 'nullable|integer',
            'periodo' => 'required|string|max:7',
            'usuario_id' => 'required|integer|exists:usuario,id',
            'nombre' => 'required|string|max:500',
            'dia_asignado' => 'required|date',
            'vencimiento' => 'nullable|date',
            'horas' => 'nullable|numeric|min:0|max:24',
            'motivo' => 'required|string|max:500',
        ]);

        $periodo = $data['periodo'];
        $carga = Calendario_Impositivo_Carga::query()->where('periodo', $periodo)->first();
        if (! $carga) {
            return redirect()->back()->with('error', 'No hay carga para ese período.');
        }

        $hoy = Carbon::today()->toDateString();
        $motivo = trim($data['motivo']);

        if (! empty($data['id'])) {
            $tarea = Calendario_Impositivo_Tarea::query()->findOrFail((int) $data['id']);
            $cambios = [];
            $diaAct = $tarea->dia_asignado?->toDateString();
            $nuevoDia = Carbon::parse($data['dia_asignado'])->toDateString();
            $payload = [
                'usuario_id' => (int) $data['usuario_id'],
                'nombre' => trim($data['nombre']),
                'dia_asignado' => $nuevoDia,
                'vencimiento' => ! empty($data['vencimiento']) ? Carbon::parse($data['vencimiento'])->toDateString() : null,
                'horas' => (float) ($data['horas'] ?? $tarea->horas),
            ];
            if ($diaAct !== $nuevoDia) {
                $cambios[] = 'Asignada '.Carbon::parse($diaAct)->format('d/m').' → '.Carbon::parse($nuevoDia)->format('d/m');
                if ($tarea->dia_asignado_original === null
                    && $diaAct !== null
                    && $diaAct < $hoy
                    && ! $tarea->estaHecha()) {
                    $payload['dia_asignado_original'] = $diaAct;
                }
            }
            $vtoAct = $tarea->vencimiento?->toDateString();
            $vtoNuevo = $payload['vencimiento'];
            if ($vtoAct !== $vtoNuevo) {
                $cambios[] = 'Vto '.($vtoAct ? Carbon::parse($vtoAct)->format('d/m') : '—')
                    .' → '.($vtoNuevo ? Carbon::parse($vtoNuevo)->format('d/m') : '—');
            }
            if ((int) $tarea->usuario_id !== (int) $data['usuario_id']) {
                $cambios[] = 'Responsable cambiado';
            }
            if ($tarea->nombre !== $payload['nombre']) {
                $cambios[] = 'Nombre cambiado';
            }
            $tarea->update($payload);
            if ($cambios !== []) {
                $this->historial->registrar($tarea, $periodo, Access::usuarioId(), implode(' · ', $cambios), $motivo);
            }
        } else {
            $tarea = Calendario_Impositivo_Tarea::query()->create([
                'carga_id' => $carga->id,
                'periodo' => $periodo,
                'usuario_id' => (int) $data['usuario_id'],
                'nombre' => trim($data['nombre']),
                'dia_asignado' => Carbon::parse($data['dia_asignado'])->toDateString(),
                'vencimiento' => ! empty($data['vencimiento']) ? Carbon::parse($data['vencimiento'])->toDateString() : null,
                'horas' => (float) ($data['horas'] ?? 0),
                'estado' => Calendario_Impositivo_Tarea::ESTADO_PENDING,
                'anulada' => false,
            ]);
            $this->historial->registrar(
                $tarea,
                $periodo,
                Access::usuarioId(),
                'Alta: asignada '.Carbon::parse($data['dia_asignado'])->format('d/m'),
                $motivo,
            );
        }

        return redirect()->route('calendario_impositivo_cargar', ['periodo' => $periodo])
            ->with('mensaje', 'Tarea guardada.');
    }

    public function anularTarea(Request $request, int $id)
    {
        Access::assertPuede('cargar');

        $data = $request->validate([
            'motivo' => 'required|string|max:500',
        ]);

        $tarea = Calendario_Impositivo_Tarea::query()->findOrFail($id);
        $tarea->update(['anulada' => true]);
        $this->historial->registrar(
            $tarea,
            $tarea->periodo,
            Access::usuarioId(),
            'Anulada',
            trim($data['motivo']),
        );

        return redirect()->route('calendario_impositivo_cargar', ['periodo' => $tarea->periodo])
            ->with('mensaje', 'Tarea anulada.');
    }

    public function guardarDias(Request $request)
    {
        Access::assertPuede('admin');

        $data = $request->validate([
            'feriados' => 'nullable|string',
            'no_trabaja' => 'nullable|array',
            'no_trabaja.*' => 'nullable|string',
            'medir_desde' => 'nullable|date',
            'horas_dia' => 'nullable|numeric|min:1|max:24',
            'alertas_referente_emails' => 'nullable|string|max:1000',
        ]);

        if (array_key_exists('medir_desde', $data)) {
            $this->config->set('medir_desde', $data['medir_desde'] ?: null);
        }
        if (isset($data['horas_dia'])) {
            $this->config->set('horas_dia', (string) $data['horas_dia']);
        }
        if (array_key_exists('alertas_referente_emails', $data)) {
            $this->config->set('alertas_referente_emails', trim((string) $data['alertas_referente_emails']));
        }

        Calendario_Impositivo_Dia_No_Laborable::query()->whereNull('usuario_id')->delete();
        foreach ($this->parseFechas($data['feriados'] ?? '') as $f) {
            Calendario_Impositivo_Dia_No_Laborable::query()->create([
                'fecha' => $f,
                'tipo' => Calendario_Impositivo_Dia_No_Laborable::FERIADO,
                'usuario_id' => null,
            ]);
        }

        foreach ($data['no_trabaja'] ?? [] as $usuarioId => $texto) {
            $usuarioId = (int) $usuarioId;
            Calendario_Impositivo_Dia_No_Laborable::query()
                ->where('usuario_id', $usuarioId)
                ->where('tipo', Calendario_Impositivo_Dia_No_Laborable::NO_TRABAJA)
                ->delete();
            foreach ($this->parseFechas((string) $texto) as $f) {
                Calendario_Impositivo_Dia_No_Laborable::query()->create([
                    'fecha' => $f,
                    'tipo' => Calendario_Impositivo_Dia_No_Laborable::NO_TRABAJA,
                    'usuario_id' => $usuarioId,
                ]);
            }
        }

        return redirect()->route('calendario_impositivo_cargar')
            ->with('mensaje', 'Días no laborables y parámetros guardados.');
    }

    public function guardarSpParametro(Request $request)
    {
        Access::assertPuede('admin');

        $data = $request->validate([
            'id' => 'nullable|integer',
            'concepto_patron' => 'required|string|max:255',
            'es_excepcion' => 'nullable|boolean',
            'usuario_id' => 'nullable|integer',
            'orden' => 'nullable|integer|min:0',
            'activo' => 'nullable|boolean',
        ]);

        $payload = [
            'concepto_patron' => $data['concepto_patron'],
            'es_excepcion' => (bool) ($data['es_excepcion'] ?? false),
            'usuario_id' => $data['usuario_id'] ?: null,
            'orden' => (int) ($data['orden'] ?? 100),
            'activo' => array_key_exists('activo', $data) ? (bool) $data['activo'] : true,
        ];

        if (! empty($data['id'])) {
            Calendario_Impositivo_Sp_Parametro::query()->where('id', $data['id'])->update($payload);
        } else {
            Calendario_Impositivo_Sp_Parametro::query()->create($payload);
        }

        return redirect()->route('calendario_impositivo_cargar')
            ->with('mensaje', 'Parámetro de SP guardado.');
    }

    public function eliminarSpParametro(int $id)
    {
        Access::assertPuede('admin');
        Calendario_Impositivo_Sp_Parametro::query()->where('id', $id)->delete();

        return redirect()->route('calendario_impositivo_cargar')
            ->with('mensaje', 'Parámetro de SP eliminado.');
    }

    public function guardarColaboradora(Request $request)
    {
        Access::assertPuede('admin');

        $data = $request->validate([
            'id' => 'nullable|integer',
            'hoja_nombre' => 'required|string|max:80',
            'usuario_id' => 'required|integer|exists:usuario,id',
            'activo' => 'nullable|boolean',
        ]);

        Calendario_Impositivo_Colaboradora::query()->updateOrCreate(
            ['hoja_nombre' => trim($data['hoja_nombre'])],
            [
                'usuario_id' => (int) $data['usuario_id'],
                'activo' => array_key_exists('activo', $data) ? (bool) $data['activo'] : true,
            ],
        );

        return redirect()->route('calendario_impositivo_cargar')
            ->with('mensaje', 'Equivalencia hoja → usuario guardada.');
    }

    public function tablero(Request $request)
    {
        Access::assertPuede('tablero');

        $periodo = $this->resolverPeriodo($request->query('periodo'));
        $tablero = $this->kpi->tablero($periodo);
        $colaboradoras = $this->kpi->colaboradoras();
        $cerrado = Periodo::estaCerrado($periodo);
        $corte = Periodo::corte($periodo);
        $motivos = $this->kpi->motivosMap($periodo);
        $periodos = $this->periodosCargados();
        $medirDesde = $this->config->medirDesde();
        $evolucion = $this->evolucion($periodo);
        $puedeMotivos = Access::puedeEscribirMotivos();
        $puedeAprobar = Access::puedeAprobarDemoras();
        $hoy = Carbon::today()->toDateString();

        return view('contable.calendario_impositivo.tablero', compact(
            'periodo',
            'periodos',
            'tablero',
            'colaboradoras',
            'cerrado',
            'corte',
            'motivos',
            'medirDesde',
            'evolucion',
            'puedeMotivos',
            'puedeAprobar',
            'hoy',
        ));
    }

    public function presencialidad(Request $request)
    {
        Access::assertPuede('presencialidad');

        $periodo = $this->resolverPeriodo($request->query('periodo'));
        $resumen = $this->presencialidad->resumenPeriodo($periodo);
        $periodoSiguiente = $this->presencialidad->periodoSiguiente($periodo);
        $esPrueba = $this->presencialidad->esMesPrueba($periodo);
        $rangos = $this->config->presencialidadRangos();
        $rangoBase = $this->config->get('presencialidad_rango_base', '0-1');
        $rangoMedio = $this->config->get('presencialidad_rango_medio', '2-3');
        $rangoAlto = $this->config->get('presencialidad_rango_alto', '4+');
        $aplicaDesde = $this->config->presencialidadAplicaDesde();
        $periodos = $this->periodosCargados();

        return view('contable.calendario_impositivo.presencialidad', compact(
            'periodo',
            'periodos',
            'resumen',
            'periodoSiguiente',
            'esPrueba',
            'rangos',
            'rangoBase',
            'rangoMedio',
            'rangoAlto',
            'aplicaDesde',
        ));
    }

    public function guardarPresencialidadRangos(Request $request)
    {
        Access::assertPuede('presencialidad');
        if (! Access::esResponsable()) {
            abort(403);
        }

        $data = $request->validate([
            'presencialidad_rango_base' => 'required|string|max:20',
            'presencialidad_rango_medio' => 'required|string|max:20',
            'presencialidad_rango_alto' => 'required|string|max:20',
            'presencialidad_aplica_desde' => 'required|string|max:10',
        ]);

        $this->config->set('presencialidad_rango_base', trim($data['presencialidad_rango_base']));
        $this->config->set('presencialidad_rango_medio', trim($data['presencialidad_rango_medio']));
        $this->config->set('presencialidad_rango_alto', trim($data['presencialidad_rango_alto']));
        $this->config->set('presencialidad_aplica_desde', trim($data['presencialidad_aplica_desde']));

        return redirect()->route('calendario_impositivo_presencialidad')
            ->with('mensaje', 'Rangos de presencialidad guardados.');
    }

    public function impuestos(Request $request, ?string $nivel = null)
    {
        Access::assertPuede('impuestos');

        $nivel = in_array((string) $nivel, ['nacional', 'provincial', 'municipal'], true)
            ? (string) $nivel
            : 'nacional';
        $empresa = ImpuestosEmp::normalizarEmpresa($request->query('empresa'));
        $anio = (int) ($request->query('anio') ?: Carbon::today()->year);
        if ($anio < 2020 || $anio > 2100) {
            $anio = (int) Carbon::today()->year;
        }

        $data = $this->impuestosDash->armar($nivel, $empresa, $anio);
        $anios = range(max(2025, $anio - 2), max($anio, (int) Carbon::today()->year));

        return view('contable.calendario_impositivo.impuestos', compact(
            'data',
            'nivel',
            'empresa',
            'anio',
            'anios',
        ));
    }

    public function impuestosCargaAnual(Request $request)
    {
        Access::assertPuede('impuestos_carga');

        $empresa = ImpuestosEmp::normalizarEmpresa($request->query('empresa'));
        if ($empresa === ImpuestosEmp::EMPRESA_CONSOLIDADO) {
            $empresa = ImpuestosEmp::EMPRESA_BIYEMAS;
        }
        $empresaId = ImpuestosEmp::EMPRESA_IDS[$empresa];
        $periodoFiscal = (int) ($request->query('periodo_fiscal') ?: (Carbon::today()->year - 1));
        $payload = $this->impuestosCarga->obtener($empresaId, $periodoFiscal);
        $conceptos = Calendario_Impositivo_Impuesto_Concepto::query()
            ->orderBy('nivel')
            ->orderBy('orden')
            ->get();
        $empresas = array_keys(ImpuestosEmp::EMPRESA_IDS);
        $periodosFiscales = range(max(2020, $periodoFiscal - 3), max($periodoFiscal, Carbon::today()->year - 1));

        return view('contable.calendario_impositivo.impuestos_carga_anual', compact(
            'empresa',
            'empresaId',
            'periodoFiscal',
            'payload',
            'conceptos',
            'empresas',
            'periodosFiscales',
        ));
    }

    public function guardarImpuestosCargaAnual(Request $request)
    {
        Access::assertPuede('impuestos_carga');

        $data = $request->validate([
            'empresa' => 'required|string|max:40',
            'periodo_fiscal' => 'required|integer|min:2000|max:2100',
            'resultado_impositivo' => 'nullable|numeric',
            'impuesto_determinado' => 'nullable|numeric',
            'retenciones_percepciones' => 'nullable|numeric',
            'anticipos' => 'nullable|numeric',
            'saldo_favor_anterior' => 'nullable|numeric',
            'saldo_favor_dj' => 'nullable|numeric',
            'compensaciones' => 'nullable|array',
            'compensaciones.*.impuesto_destino' => 'nullable|string|max:120',
            'compensaciones.*.importe' => 'nullable|numeric',
            'compensaciones.*.fecha' => 'nullable|date',
            'quebrantos' => 'nullable|array',
            'quebrantos.*.anio_origen' => 'nullable|integer',
            'quebrantos.*.tipo' => 'nullable|string|max:20',
            'quebrantos.*.generado' => 'nullable|numeric',
            'quebrantos.*.utilizado' => 'nullable|numeric',
            'quebrantos.*.remanente' => 'nullable|numeric',
            'bp_impuesto_determinado' => 'nullable|numeric',
            'bp_compensado_ganancias' => 'nullable|numeric',
            'bp_compensado_iva' => 'nullable|numeric',
            'bp_pagado_efectivo' => 'nullable|numeric',
            'bp_periodo_anterior' => 'nullable|numeric',
        ]);

        $empresa = ImpuestosEmp::normalizarEmpresa($data['empresa']);
        if ($empresa === ImpuestosEmp::EMPRESA_CONSOLIDADO) {
            return redirect()->back()->with('error', 'La carga anual es por empresa, no consolidado.');
        }
        $empresaId = ImpuestosEmp::EMPRESA_IDS[$empresa];
        $periodoFiscal = (int) $data['periodo_fiscal'];

        $this->impuestosCarga->guardar($empresaId, $periodoFiscal, $data);

        return redirect()
            ->route('calendario_impositivo_impuestos_carga', [
                'empresa' => $empresa,
                'periodo_fiscal' => $periodoFiscal,
            ])
            ->with('mensaje', 'Declaración jurada guardada.');
    }

    public function guardarImpuestoConcepto(Request $request)
    {
        Access::assertPuede('impuestos_carga');

        $data = $request->validate([
            'id' => 'nullable|integer',
            'concepto_patron' => 'required|string|max:160',
            'linea' => 'required|string|max:80',
            'nivel' => 'required|in:provincial,municipal',
            'orden' => 'nullable|integer|min:0',
            'activo' => 'nullable|boolean',
        ]);

        $id = (int) ($data['id'] ?? 0);
        $attrs = [
            'concepto_patron' => trim($data['concepto_patron']),
            'linea' => trim($data['linea']),
            'nivel' => $data['nivel'],
            'orden' => (int) ($data['orden'] ?? 100),
            'activo' => (bool) ($data['activo'] ?? true),
        ];

        if ($id > 0) {
            Calendario_Impositivo_Impuesto_Concepto::query()->whereKey($id)->update($attrs);
        } else {
            Calendario_Impositivo_Impuesto_Concepto::query()->create($attrs);
        }

        return redirect()
            ->route('calendario_impositivo_impuestos_carga')
            ->with('mensaje', 'Concepto de SP guardado.');
    }

    public function eliminarImpuestoConcepto(int $id)
    {
        Access::assertPuede('impuestos_carga');
        Calendario_Impositivo_Impuesto_Concepto::query()->whereKey($id)->delete();

        return redirect()
            ->route('calendario_impositivo_impuestos_carga')
            ->with('mensaje', 'Concepto eliminado.');
    }

    public function guardarMotivo(Request $request)
    {
        Access::assertPuede('tablero');
        if (! Access::puedeEscribirMotivos()) {
            abort(403);
        }

        $data = $request->validate([
            'periodo' => 'required|string|max:7',
            'tipo_desvio' => 'required|string|max:40',
            'caso_tipo' => 'required|in:tarea,sp',
            'caso_id' => 'required|string|max:64',
            'motivo' => 'nullable|string|max:2000',
        ]);

        $this->kpi->guardarMotivo(
            $data['periodo'],
            $data['tipo_desvio'],
            $data['caso_tipo'],
            $data['caso_id'],
            trim((string) ($data['motivo'] ?? '')),
            Access::usuarioId(),
        );

        return response()->json(['ok' => true]);
    }

    public function exportar(Request $request)
    {
        Access::assertPuede('tablero');

        $periodo = $this->resolverPeriodo($request->query('periodo'));
        $nombre = 'Tablero KPI impositivo '.$periodo.'.xlsx';

        return Excel::download(new CalendarioImpositivoKpiExport($periodo, $this->kpi), $nombre);
    }

    private function previewCacheKey(string $key): string
    {
        return 'cal_imp_preview_'.$key;
    }

    /** @return list<string> */
    private function periodosCargados(): array
    {
        return Calendario_Impositivo_Carga::query()
            ->pluck('periodo')
            ->unique()
            ->sort(fn ($a, $b) => Periodo::orden($a) <=> Periodo::orden($b))
            ->values()
            ->all();
    }

    private function resolverPeriodo(?string $periodo): string
    {
        $periodos = $this->periodosCargados();
        if ($periodo && in_array($periodo, $periodos, true)) {
            return $periodo;
        }
        if ($periodos !== []) {
            return (string) last($periodos);
        }

        return Carbon::today()->format('m-Y');
    }

    /** @return list<string> */
    private function parseFechas(string $texto): array
    {
        $out = [];
        foreach (preg_split('/[,;\s]+/', $texto) ?: [] as $p) {
            $p = trim($p);
            if ($p === '') {
                continue;
            }
            try {
                $out[] = Carbon::parse($p)->toDateString();
            } catch (\Throwable) {
                // ignore
            }
        }

        return array_values(array_unique($out));
    }

    /** @return list<array{periodo: string, k: array, cur: bool}> */
    private function evolucion(string $periodo): array
    {
        $periodos = array_values(array_filter(
            $this->periodosCargados(),
            fn ($p) => Periodo::orden($p) <= Periodo::orden($periodo),
        ));
        $periodos = array_slice($periodos, -6);
        $out = [];
        foreach ($periodos as $p) {
            $out[] = [
                'periodo' => $p,
                'k' => $this->kpi->indicadores($p, null),
                'cur' => ! Periodo::estaCerrado($p),
            ];
        }

        return $out;
    }
}
