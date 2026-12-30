<?php

namespace App\Http\Controllers\Produccion;

use App\Http\Controllers\Controller;
use App\Models\Produccion\PlanProduccionCalculoDist;
use App\Models\Produccion\PlanProduccionCalculoNota;
use App\Models\Produccion\PlanProduccionCatalogo;
use App\Models\Produccion\PlanProduccionColumna;
use App\Models\Produccion\PlanProduccionSemana;
use App\Services\Produccion\PlanProduccionSecosService;
use App\Services\Produccion\PlanProduccionService;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Reportes\DompdfListadoSupport;
use Illuminate\Http\Request;

class PlanProduccionController extends Controller
{
    public function __construct(
        private PlanProduccionService $service,
        private PlanProduccionSecosService $secos,
    ) {}

    public function index()
    {
        $this->asegurarEntorno();
        can('listar-plan-produccion');
        if (! $this->service->tablasListas()) {
            return view('produccion.planificacion.sin_tablas');
        }

        $semanas = PlanProduccionSemana::query()
            ->with('responsable:id,nombre')
            ->orderByDesc('fecha_desde')
            ->paginate(12);

        return view('produccion.planificacion.index', compact('semanas'));
    }

    public function crear(Request $request)
    {
        $this->asegurarEntorno();
        can('crear-plan-produccion');
        $fecha = (string) $request->input('fecha', now()->toDateString());
        $semana = $this->service->crearSemana($fecha, auth()->id());

        return redirect()->route('plan_produccion_organizacion', $semana->id)
            ->with('mensaje', 'Semana lista para cargar.');
    }

    public function organizacion(int $id)
    {
        $this->asegurarEntorno();
        can('listar-plan-produccion');
        $semana = $this->semana($id);

        return view('produccion.planificacion.organizacion', $this->datosOrganizacion($semana));
    }

    public function guardarOrganizacion(Request $request, int $id)
    {
        $this->asegurarEntorno();
        can('editar-plan-produccion');
        $semana = $this->semana($id);
        try {
            $this->service->guardarOrganizacion(
                $semana,
                (array) $request->input('n', []),
                $request->input('observacion')
            );
        } catch (\RuntimeException $e) {
            return back()->with('errores', [$e->getMessage()]);
        }

        return redirect()->route('plan_produccion_organizacion', $semana->id)->with('mensaje', 'Organización guardada.');
    }

    public function actualizarAnita(Request $request, int $id)
    {
        $this->asegurarEntorno();
        can('editar-plan-produccion');
        $semana = $this->semana($id);
        if (! $semana->esBorrador()) {
            return back()->with('errores', ['La semana está confirmada.']);
        }
        $this->service->actualizarVentaYStock($semana, $request->boolean('pisar'));

        return back()->with('mensaje', 'Venta actualizada.');
    }

    public function propuesta(int $id)
    {
        $this->asegurarEntorno();
        can('listar-plan-produccion');
        $semana = $this->semana($id);

        return view('produccion.planificacion.propuesta', $this->datosPropuesta($semana));
    }

    public function guardarPropuesta(Request $request, int $id)
    {
        $this->asegurarEntorno();
        can('editar-plan-produccion');
        $semana = $this->semana($id);
        try {
            $this->service->guardarPropuesta($semana, (array) $request->input('n', []));
        } catch (\RuntimeException $e) {
            return back()->with('errores', [$e->getMessage()]);
        }

        return redirect()->route('plan_produccion_propuesta', $semana->id)->with('mensaje', 'Propuesta guardada.');
    }

    public function calculo(Request $request, int $id)
    {
        $this->asegurarEntorno();
        can('listar-plan-produccion');
        $semana = $this->semana($id);
        $fechas = $this->service->fechasOrganizacion($semana);
        $fecha = (string) $request->query('fecha', $fechas[0]);
        if (! in_array($fecha, $fechas, true)) {
            $fecha = $fechas[0];
        }

        return view('produccion.planificacion.calculo', $this->datosCalculo($semana, $fecha));
    }

    public function guardarCalculo(Request $request, int $id)
    {
        $this->asegurarEntorno();
        can('editar-plan-produccion');
        $semana = $this->semana($id);
        $fecha = (string) $request->input('fecha');
        try {
            $this->service->guardarCalculo(
                $semana,
                $fecha,
                (array) $request->input('piezas', []),
                (array) $request->input('picadas', []),
                (array) $request->input('dist', []),
                (array) $request->input('nota', [])
            );
        } catch (\RuntimeException $e) {
            return back()->with('errores', [$e->getMessage()]);
        }

        return redirect()->route('plan_produccion_calculo', ['id' => $semana->id, 'fecha' => $fecha])
            ->with('mensaje', 'Cálculo diario guardado.');
    }

    public function secos(int $id)
    {
        $this->asegurarEntorno();
        can('listar-plan-produccion');

        return view('produccion.planificacion.secos', $this->datosSecos($this->semana($id)));
    }

    public function guardarSecos(Request $request, int $id)
    {
        $this->asegurarEntorno();
        can('editar-plan-produccion');
        $semana = $this->semana($id);
        try {
            $this->secos->guardar($semana, (array) $request->input('n', []), (array) $request->input('secadero', []));
        } catch (\RuntimeException $e) {
            return back()->with('errores', [$e->getMessage()]);
        }

        return redirect()->route('plan_produccion_secos', $semana->id)->with('mensaje', 'Producción y venta de secos guardada.');
    }

    public function actualizarVentaSecos(Request $request, int $id)
    {
        $this->asegurarEntorno();
        can('editar-plan-produccion');
        try {
            $aviso = $this->secos->actualizarVentas($this->semana($id), $request->boolean('pisar'));
        } catch (\RuntimeException $e) {
            $aviso = $e->getMessage();
        }

        return $aviso !== ''
            ? back()->with('errores', [$aviso])
            : back()->with('mensaje', 'Venta diaria actualizada.');
    }

    public function confirmar(int $id)
    {
        $this->asegurarEntorno();
        can('editar-plan-produccion');
        $semana = $this->semana($id);
        try {
            $this->service->confirmar($semana);
        } catch (\RuntimeException $e) {
            return back()->with('errores', [$e->getMessage()]);
        }

        return back()->with('mensaje', 'Semana confirmada.');
    }

    public function reabrir(int $id)
    {
        $this->asegurarEntorno();
        can('editar-plan-produccion');
        $this->service->reabrir($this->semana($id));

        return back()->with('mensaje', 'Semana reabierta.');
    }

    public function pdf(int $id, string $hoja)
    {
        $this->asegurarEntorno();
        can('listar-plan-produccion');
        $semana = $this->semana($id);
        $vista = match ($hoja) {
            'propuesta' => 'produccion.planificacion.pdf_propuesta',
            'calculo' => 'produccion.planificacion.pdf_calculo',
            'secos' => 'produccion.planificacion.pdf_secos',
            default => 'produccion.planificacion.pdf_organizacion',
        };
        $datos = match ($hoja) {
            'propuesta' => $this->datosPropuesta($semana),
            'calculo' => $this->datosCalculo($semana, (string) request('fecha', $this->service->fechasOrganizacion($semana)[0])),
            'secos' => $this->datosSecos($semana),
            default => $this->datosOrganizacion($semana),
        };
        $html = view($vista, $datos)->render();
        $ruta = storage_path('pdf/listados/plan_produccion_'.$hoja.'_'.$semana->id.'.pdf');
        DompdfListadoSupport::guardarLegalLandscape($html, $ruta, [
            'titulo_corto' => 'Producción '.$semana->fecha_desde->format('d/m/Y'),
        ]);

        return response()->download($ruta);
    }

    private function semana(int $id): PlanProduccionSemana
    {
        if (! $this->service->tablasListas()) {
            abort(503, 'Falta crear las tablas de planificación. Pedí correr la migración.');
        }
        $semana = PlanProduccionSemana::query()->findOrFail($id);
        $this->service->asegurarNumeros($semana);

        return $semana;
    }

    /** @return array<string, mixed> */
    private function datosOrganizacion(PlanProduccionSemana $semana): array
    {
        $mapa = $this->service->mapaNumeros($semana->id);

        return [
            'semana' => $semana,
            'fechas' => $this->service->fechasOrganizacion($semana),
            'feriados' => $this->feriados($semana),
            'feriadoNombres' => $this->feriadoNombres($semana),
            'catalogo' => PlanProduccionCatalogo::query()->where('activo', true)->orderBy('orden')->get(),
            'mapa' => $mapa,
            'service' => $this->service,
            'puedeEditar' => $semana->esBorrador() && can('editar-plan-produccion', false),
        ];
    }

    /** @return array<string, mixed> */
    private function datosPropuesta(PlanProduccionSemana $semana): array
    {
        return [
            'semana' => $semana,
            'fechas' => $this->service->fechasSemana($semana),
            'feriados' => $this->feriados($semana),
            'feriadoNombres' => $this->feriadoNombres($semana),
            'columnas' => PlanProduccionColumna::query()->where('activo', true)->orderBy('orden')->get(),
            'mapa' => $this->service->mapaNumeros($semana->id),
            'service' => $this->service,
            'puedeEditar' => $semana->esBorrador() && can('editar-plan-produccion', false),
        ];
    }

    /** @return array<string, mixed> */
    private function datosCalculo(PlanProduccionSemana $semana, string $fecha): array
    {
        $catalogo = PlanProduccionCatalogo::query()
            ->where('activo', true)
            ->where('abre_calculo', true)
            ->orderBy('orden')
            ->get()
            ->groupBy('bloque_calculo');

        return [
            'semana' => $semana,
            'fecha' => $fecha,
            'fechas' => $this->service->fechasOrganizacion($semana),
            'grupos' => $catalogo,
            'mapa' => $this->service->mapaNumeros($semana->id),
            'service' => $this->service,
            'distribucion' => PlanProduccionCalculoDist::query()
                ->where('semana_id', $semana->id)
                ->whereDate('fecha', $fecha)
                ->orderBy('id')
                ->get()
                ->groupBy('catalogo_id'),
            'notas' => PlanProduccionCalculoNota::query()
                ->where('semana_id', $semana->id)
                ->whereDate('fecha', $fecha)
                ->get()
                ->keyBy('linea'),
            'puedeEditar' => $semana->esBorrador() && can('editar-plan-produccion', false),
            'feriados' => $this->feriados($semana),
            'feriadoNombres' => $this->feriadoNombres($semana),
            'productoFoco' => (int) request('catalogo', 0),
            'secaderos' => $this->secos->secaderos($semana),
        ];
    }

    /** @return array<string, mixed> */
    private function datosSecos(PlanProduccionSemana $semana): array
    {
        return [
            'semana' => $semana,
            'fechas' => $this->secos->fechas($semana),
            'grupos' => $this->secos->filas($semana),
            'titulos' => PlanProduccionSecosService::BLOQUES,
            'secaderos' => $this->secos->secaderos($semana),
            'secaderosListos' => $this->secos->secaderosListos(),
            'service' => $this->service,
            'puedeEditar' => $semana->esBorrador() && can('editar-plan-produccion', false),
            'feriadoNombres' => $this->feriadoNombres($semana),
        ];
    }

    /** @return list<string> */
    private function feriados(PlanProduccionSemana $semana): array
    {
        return array_keys($this->feriadoNombres($semana));
    }

    /** @return array<string, string> */
    private function feriadoNombres(PlanProduccionSemana $semana): array
    {
        $fechas = $this->service->fechasOrganizacion($semana);

        return $this->service->feriadosDelSistema($fechas[0], $fechas[count($fechas) - 1]);
    }

    private function asegurarEntorno(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            abort(404);
        }
    }
}
