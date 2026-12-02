<?php

declare(strict_types=1);

namespace App\Http\Controllers\Contable;

use App\Exports\Contable\CalendarioImpositivoKpiExport;
use App\Http\Controllers\Controller;
use App\Models\Contable\Calendario_Impositivo_Carga;
use App\Models\Contable\Calendario_Impositivo_Colaboradora;
use App\Models\Contable\Calendario_Impositivo_Dia_No_Laborable;
use App\Models\Contable\Calendario_Impositivo_Motivo;
use App\Models\Contable\Calendario_Impositivo_Sp_Parametro;
use App\Models\Contable\Calendario_Impositivo_Tarea;
use App\Models\Seguridad\Usuario;
use App\Services\Contable\CalendarioImpositivo\CalendarioImpositivoConfigService;
use App\Services\Contable\CalendarioImpositivo\CalendarioImpositivoDiasHabilesService;
use App\Services\Contable\CalendarioImpositivo\CalendarioImpositivoImportService;
use App\Services\Contable\CalendarioImpositivo\CalendarioImpositivoKpiService;
use App\Support\Contable\CalendarioImpositivoAccessSupport as Access;
use App\Support\Contable\CalendarioImpositivoPeriodoSupport as Periodo;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class CalendarioImpositivoController extends Controller
{
    public function __construct(
        private readonly CalendarioImpositivoKpiService $kpi,
        private readonly CalendarioImpositivoImportService $import,
        private readonly CalendarioImpositivoConfigService $config,
        private readonly CalendarioImpositivoDiasHabilesService $dias,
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

        // Responsable puede ver otra colaboradora
        if (Access::esResponsable() && $request->filled('usuario_id')) {
            $usuarioId = (int) $request->query('usuario_id');
        }

        $tareas = $this->kpi->tareasPeriodo($periodo, $usuarioId);
        $periodos = $this->periodosCargados();
        $feriados = array_flip($this->dias->feriadosSector());
        $colaboradoras = Access::esResponsable() ? $this->kpi->colaboradoras() : collect();
        $hoy = Carbon::today()->toDateString();
        $diaSel = $request->query('dia');

        return view('contable.calendario_impositivo.mis_tareas', compact(
            'periodo',
            'periodos',
            'tareas',
            'feriados',
            'colaboradoras',
            'usuarioId',
            'hoy',
            'diaSel',
        ));
    }

    public function cerrarTarea(Request $request, int $id)
    {
        Access::assertPuede('cerrar');

        $tarea = Calendario_Impositivo_Tarea::query()->findOrFail($id);
        if (! Access::esResponsable() && (int) $tarea->usuario_id !== Access::usuarioId()) {
            abort(403, 'Solo puede cerrar sus propias tareas.');
        }

        $data = $request->validate([
            'tipo_cierre' => 'required|in:payment,filing',
            'nro_presentacion' => 'nullable|string|max:120',
            'observaciones' => 'nullable|string|max:2000',
        ]);

        if ($data['tipo_cierre'] === Calendario_Impositivo_Tarea::CIERRE_FILING
            && trim((string) ($data['nro_presentacion'] ?? '')) === '') {
            return response()->json(['ok' => false, 'mensaje' => 'Ingresá el Nº de presentación.'], 422);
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
        ]);

        return response()->json(['ok' => true, 'mensaje' => 'Tarea marcada como pendiente.']);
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
                $m = $tareas->where('usuario_id', $col->usuario_id);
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
        $spParams = Calendario_Impositivo_Sp_Parametro::query()
            ->with('usuario:id,usuario,nombre')
            ->orderBy('orden')
            ->get();
        $usuarios = Usuario::query()
            ->whereIn('id', $colaboradoras->pluck('usuario_id')->all())
            ->orWhereIn('usuario', ['gsurace', 'mgonzalez', 'agodino', 'gdominick'])
            ->orderBy('nombre')
            ->get(['id', 'usuario', 'nombre']);

        return view('contable.calendario_impositivo.cargar', compact(
            'cargas',
            'stats',
            'diasNoLaborables',
            'colaboradoras',
            'medirDesde',
            'horasDia',
            'spParams',
            'usuarios',
        ));
    }

    public function importar(Request $request)
    {
        Access::assertPuede('cargar');

        $request->validate([
            'archivo' => 'required|file|mimes:xlsx,xls',
            'reemplazar' => 'nullable|boolean',
        ]);

        try {
            $result = $this->import->importar(
                $request->file('archivo'),
                Access::usuarioId(),
                (bool) $request->boolean('reemplazar'),
            );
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

    public function guardarDias(Request $request)
    {
        Access::assertPuede('admin');

        $data = $request->validate([
            'feriados' => 'nullable|string',
            'no_trabaja' => 'nullable|array',
            'no_trabaja.*' => 'nullable|string',
            'medir_desde' => 'nullable|date',
            'horas_dia' => 'nullable|numeric|min:1|max:24',
        ]);

        if (isset($data['medir_desde'])) {
            $this->config->set('medir_desde', $data['medir_desde'] ?: null);
        }
        if (isset($data['horas_dia'])) {
            $this->config->set('horas_dia', (string) $data['horas_dia']);
        }

        // Reemplaza feriados/empresa cerrada del sector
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
        ));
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
