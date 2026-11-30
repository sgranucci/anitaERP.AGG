<?php

namespace App\Http\Controllers\Sueldos;

use App\Http\Controllers\Controller;
use App\Models\Sueldos\Empleado_Sueldos;
use App\Models\Sueldos\Liquidacion_Recibo_Sueldos;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Services\Sueldos\ReciboLotePdfService;
use App\Support\Sueldos\LiquidacionConfidencialSeguridadSupport;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Listado de recibos de UN empleado en un rango de fechas, y su PDF unificado.
 * Se invoca desde el index de empleados (acción por fila o modal con selector F1).
 */
class ReciboEmpleado_SueldosController extends Controller
{
    public const FECHA_LIQUIDACION = 'liquidacion';

    public const FECHA_PAGO = 'pago';

    /** Tope para el PDF unificado: cada recibo se renderiza en DomPDF. */
    public const MAX_PDF_RECIBOS = 300;

    public function __construct(
        private readonly EmpresaRepositoryInterface $empresaRepository,
    ) {}

    public function index(Request $request)
    {
        can('listar-liquidacion-sueldos');

        $f = $this->resolverFiltro($request);

        $totales = $this->consultaRecibos($f)->selectRaw(
            'COUNT(*) as cantidad,
             COALESCE(SUM(liquidacion_recibo_sueldos.total_bruto),0) as bruto,
             COALESCE(SUM(liquidacion_recibo_sueldos.total_descuentos),0) as descuentos,
             COALESCE(SUM(liquidacion_recibo_sueldos.neto_a_pagar),0) as neto'
        )->first();

        $recibos = $this->consultaRecibos($f)
            ->select([
                'liquidacion_recibo_sueldos.*',
                'l.numero as liq_numero',
                'l.descripcion as liq_descripcion',
                'l.tipo as liq_tipo',
                'l.periodo as liq_periodo',
                'l.estado as liq_estado',
                'l.fecha_liquidacion as liq_fecha_liquidacion',
                'l.fecha_pago as liq_fecha_pago',
            ])
            ->orderBy('l.fecha_liquidacion')
            ->orderBy('l.numero')
            ->orderBy('liquidacion_recibo_sueldos.id')
            ->paginate(50)
            ->appends($this->parametrosLista($request));

        return view('sueldos.recibo_empleado.index', [
            'empleado' => $f['empleado'],
            'desde' => $f['desde'],
            'hasta' => $f['hasta'],
            'fechaTipo' => $f['fechaTipo'],
            'recibos' => $recibos,
            'totales' => $totales,
            'maxPdf' => self::MAX_PDF_RECIBOS,
        ]);
    }

    /**
     * PDF unificado de todos los recibos del listado (mismo filtro, sin paginar).
     */
    public function pdf(Request $request, ReciboLotePdfService $pdfService)
    {
        can('listar-liquidacion-sueldos');

        $f = $this->resolverFiltro($request);

        $recibos = $this->consultaRecibos($f)
            ->select('liquidacion_recibo_sueldos.*')
            ->with(['detalles', 'empleado', 'liquidacion.empresa'])
            ->orderBy('l.fecha_liquidacion')
            ->orderBy('l.numero')
            ->orderBy('liquidacion_recibo_sueldos.id')
            ->get();

        $volver = fn (string $mensaje) => redirect()
            ->route('recibos_empleado_sueldos', $this->parametrosLista($request))
            ->with('error', $mensaje);

        if ($recibos->isEmpty()) {
            return $volver('No hay recibos de este empleado en el rango de fechas indicado.');
        }
        if ($recibos->count() > self::MAX_PDF_RECIBOS) {
            return $volver('El rango tiene '.$recibos->count().' recibos; el PDF admite hasta '
                .self::MAX_PDF_RECIBOS.'. Reduzca el rango de fechas.');
        }

        try {
            $out = $pdfService->generarDesdeRecibos(
                $recibos,
                false,
                'recibos_'.$f['empleado']->legajo.'_'.$f['desde'].'_'.$f['hasta'],
            );
        } catch (\Throwable $e) {
            return $volver($e->getMessage());
        }

        return response()->file($out['ruta'], [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$out['nombre'].'"',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Valida el request y resuelve empleado, rango y tipo de fecha.
     *
     * @return array{empleado:Empleado_Sueldos,desde:string,hasta:string,fechaTipo:string}
     */
    private function resolverFiltro(Request $request): array
    {
        $request->validate([
            'empleado_id' => 'required|integer',
            'fecha_desde' => 'required|date',
            'fecha_hasta' => 'required|date|after_or_equal:fecha_desde',
            'fecha_tipo' => 'nullable|in:'.self::FECHA_LIQUIDACION.','.self::FECHA_PAGO,
        ], [
            'empleado_id.required' => 'Seleccione un empleado.',
            'fecha_desde.required' => 'Ingrese la fecha desde.',
            'fecha_hasta.required' => 'Ingrese la fecha hasta.',
            'fecha_hasta.after_or_equal' => 'La fecha hasta no puede ser anterior a la fecha desde.',
        ]);

        $empleado = Empleado_Sueldos::query()->with('empresa')->find((int) $request->input('empleado_id'));
        if (! $empleado) {
            abort(404);
        }
        if (! $this->empresaRepository->empresaIdPermitida((int) $empleado->empresa_id)) {
            abort(403, 'No tiene acceso a la empresa de este empleado.');
        }

        return [
            'empleado' => $empleado,
            'desde' => Carbon::parse($request->input('fecha_desde'))->toDateString(),
            'hasta' => Carbon::parse($request->input('fecha_hasta'))->toDateString(),
            'fechaTipo' => $request->input('fecha_tipo') === self::FECHA_PAGO
                ? self::FECHA_PAGO
                : self::FECHA_LIQUIDACION,
        ];
    }

    /**
     * Recibos del empleado en corridas no anuladas, de empresas asignadas y visibles.
     * Sin select: quien la use define columnas.
     */
    private function consultaRecibos(array $f)
    {
        $query = Liquidacion_Recibo_Sueldos::query()
            ->join('liquidacion_sueldos as l', 'l.id', '=', 'liquidacion_recibo_sueldos.liquidacion_id')
            ->where('liquidacion_recibo_sueldos.empleado_id', $f['empleado']->id)
            ->where('l.estado', '!=', 'anulada');

        $this->empresaRepository->aplicarFiltroEmpresasAsignadas($query, 'l.empresa_id');

        if ($f['fechaTipo'] === self::FECHA_PAGO) {
            $query->whereBetween('l.fecha_pago', [$f['desde'], $f['hasta']]);
        } else {
            $query->whereRaw('COALESCE(l.fecha_liquidacion, l.periodo_hasta) BETWEEN ? AND ?', [$f['desde'], $f['hasta']]);
        }

        LiquidacionConfidencialSeguridadSupport::aplicarVisibilidadRecibos($query);

        return $query;
    }

    private function parametrosLista(Request $request): array
    {
        return $request->only(['empleado_id', 'fecha_desde', 'fecha_hasta', 'fecha_tipo']);
    }
}
