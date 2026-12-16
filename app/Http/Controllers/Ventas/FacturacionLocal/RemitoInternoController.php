<?php

namespace App\Http\Controllers\Ventas\FacturacionLocal;

use App\Exports\Ventas\RemitoInternoListadoExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\ValidacionRemitoInterno;
use App\Models\Stock\Articulo;
use App\Models\Stock\Color;
use App\Models\Stock\Talle;
use App\Models\Ventas\LocalVenta;
use App\Models\Ventas\RemitoInterno;
use App\Services\Ventas\FacturacionLocal\RemitoInternoMedioPagoService;
use App\Services\Ventas\FacturacionLocal\RemitoInternoService;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\FacturacionLocal\ArticuloCanalSupport;
use App\Support\Ventas\FacturacionLocal\FacturacionLocalPrecioArticuloSupport;
use App\Support\Ventas\FacturacionLocal\FacturacionLocalUsoCuentacajaSupport;
use App\Support\Ventas\FacturacionLocal\FacturacionLocalVarianteArticuloSupport;
use App\Support\Ventas\FacturacionLocal\RemitoInternoEstadosSupport;
use App\Support\Ventas\FacturacionLocal\RemitoInternoListadoFiltros;
use App\Support\Ventas\FacturacionLocal\RemitoInternoMedioPagoUiSupport;
use App\Support\Ventas\FacturacionLocal\RemitoInternoTiposSupport;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use InvalidArgumentException;
use Maatwebsite\Excel\Excel as ExcelWriter;

/**
 * Remitos internos de locales — solo Facturación Local Ferli.
 */
class RemitoInternoController extends Controller
{
    public function __construct(
        private readonly RemitoInternoService $service,
        private readonly RemitoInternoMedioPagoService $medioPagoService,
    ) {
    }

    public function index(Request $request)
    {
        $this->assertFerli();
        can('listar-remito-interno-facturacion-local');

        $filtros = RemitoInternoListadoFiltros::resolverDesdeRequest($request);
        $datas = $this->service->leeListado($filtros, true);
        $locales = LocalVenta::query()->orderBy('codigo')->get(['id', 'codigo', 'nombre', 'deposito_id', 'empresa_id']);

        return view('ventas.facturacion_local.remito_interno.index', [
            'datas' => $datas,
            'filtros' => $filtros,
            'filtrosQuery' => RemitoInternoListadoFiltros::paraQueryString($filtros),
            'camposFiltro' => RemitoInternoListadoFiltros::CAMPOS,
            'locales' => $locales,
            'estados' => RemitoInternoEstadosSupport::opcionesSelect(),
            'tiposRemito' => RemitoInternoTiposSupport::opcionesSelect(),
        ]);
    }

    public function listar(Request $request, $formato = null, $busqueda = null)
    {
        $this->assertFerli();
        can('listar-remito-interno-facturacion-local');

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = RemitoInternoListadoFiltros::resolverDesdeRequest($request, $busqueda);

        switch ($formato) {
            case 'PDF':
                $datas = $this->service->leeListado($filtros, false);
                $view = View::make('ventas.facturacion_local.remito_interno.listado', compact('datas', 'filtros'))->render();
                $path = storage_path('pdf/listados');
                if (! is_dir($path)) {
                    mkdir($path, 0755, true);
                }
                $nombrePdf = 'listado_remito_interno';
                $pdf = \App::make('dompdf.wrapper');
                $pdf->setPaper('legal', 'landscape');
                $pdf->loadHTML($view)->save($path.'/'.$nombrePdf.'.pdf');

                return response()->download($path.'/'.$nombrePdf.'.pdf');

            case 'EXCEL':
                return (new RemitoInternoListadoExport($this->service))
                    ->parametros($filtros)
                    ->download('remito_interno.xlsx');

            case 'CSV':
                return (new RemitoInternoListadoExport($this->service))
                    ->parametros($filtros)
                    ->download('remito_interno.csv', ExcelWriter::CSV);
        }

        return redirect()->route(
            'facturacion_local_remitos_internos',
            RemitoInternoListadoFiltros::paraQueryString($filtros)
        );
    }

    public function crear()
    {
        $this->assertFerli();
        // Alta solo por el POS RIN/REX; el ABM clásico queda para consultar/anular.
        if (
            can('usar-remito-interno-pos-facturacion-local', false)
            || can('crear-remito-interno-facturacion-local', false)
        ) {
            return redirect()->route('facturacion_local_remito_interno_pos', array_filter([
                'tipo' => request()->input('tipo'),
                'local_id' => request()->input('local_id'),
            ]));
        }

        can('crear-remito-interno-facturacion-local');
    }

    public function guardar(ValidacionRemitoInterno $request)
    {
        $this->assertFerli();
        can('crear-remito-interno-facturacion-local');

        try {
            $remito = $this->service->crear(
                $request->validated(),
                $request->lineasNormalizadas(),
                $request->mediosNormalizados()
            );
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } catch (UniqueConstraintViolationException $e) {
            return back()->withInput()->with(
                'error',
                'No se pudo asignar el número de remito (ya existe para este local y tipo). Reintentá; si persiste, avisá a sistemas.'
            );
        }

        $tipo = RemitoInternoTiposSupport::normalizar((string) $remito->tipo);

        return redirect()
            ->route('editar_remito_interno', $remito->id)
            ->with('mensaje', $tipo.' Nº '.$remito->numero.' guardado como borrador.');
    }

    public function editar($id)
    {
        $this->assertFerli();
        can('ver-remito-interno-facturacion-local');

        $data = RemitoInterno::query()
            ->with([
                'lineas.articulo:id,sku,descripcion',
                'lineas.combinacion:id,codigo,nombre',
                'lineas.talle:id,codigo,nombre',
                'lineas.color:id,codigo,nombre',
                'medios.cuentacaja:id,codigo,nombre',
                'localVenta',
                'deposito',
                'movimientoStock',
                'cajaMovimiento',
            ])
            ->findOrFail($id);

        $editable = RemitoInternoEstadosSupport::esEditable($data->estado)
            && can('actualizar-remito-interno-facturacion-local', false);

        $payload = $this->formData($data, $editable);
        $payload['puede_cambiar_medio_pago'] = RemitoInternoMedioPagoUiSupport::puedeCambiarMedioPago($data);

        return view('ventas.facturacion_local.remito_interno.editar', $payload);
    }

    public function apiMediosPagoCambio(int $id)
    {
        $this->assertFerli();
        can('cambiar-medio-pago-facturacion-local');

        $resultado = $this->medioPagoService->datosParaCambio($id);
        if (! ($resultado['ok'] ?? false)) {
            return response()->json($resultado, 422);
        }

        return response()->json($resultado);
    }

    public function apiCuentacajaPorCodigo(int $id, string $codigo)
    {
        $this->assertFerli();
        can('cambiar-medio-pago-facturacion-local');

        $resultado = $this->medioPagoService->cuentaPorCodigo($id, $codigo);
        if ((int) ($resultado['id'] ?? 0) <= 0) {
            return response()->json($resultado, 422);
        }

        return response()->json($resultado);
    }

    public function actualizarMediosPago(Request $request, int $id)
    {
        $this->assertFerli();
        can('cambiar-medio-pago-facturacion-local');

        $request->validate([
            'cambios' => 'required|array|min:1',
            'cambios.*.caja_movimiento_cuentacaja_id' => 'required|integer|min:1',
            'cambios.*.cuentacaja_id' => 'required|integer|min:1',
            'cambios.*.monto' => 'nullable|numeric',
        ]);

        $resultado = $this->medioPagoService->aplicarCambio(
            $id,
            array_values($request->input('cambios', [])),
        );

        if (! ($resultado['ok'] ?? false)) {
            return response()->json($resultado, 422);
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json($resultado);
        }

        return redirect()
            ->route('editar_remito_interno', $id)
            ->with('mensaje', $resultado['mensaje'] ?? 'Medio de pago actualizado.');
    }

    public function actualizar(ValidacionRemitoInterno $request, $id)
    {
        $this->assertFerli();
        can('actualizar-remito-interno-facturacion-local');

        $remito = RemitoInterno::query()->findOrFail($id);

        $lineas = $request->lineasNormalizadas();
        $medios = $request->mediosNormalizados();

        try {
            if ($lineas === []) {
                $this->service->anular($remito);

                return redirect()
                    ->route('editar_remito_interno', $remito->id)
                    ->with('mensaje', 'El remito quedó sin artículos y se anuló. Un borrador no mueve stock.');
            }
            $this->service->actualizar($remito, $request->validated(), $lineas, $medios);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('editar_remito_interno', $remito->id)
            ->with('mensaje', 'Remito interno actualizado.');
    }

    public function confirmar($id)
    {
        $this->assertFerli();
        can('confirmar-remito-interno-facturacion-local');

        $remito = RemitoInterno::query()->findOrFail($id);

        try {
            $this->service->confirmar($remito);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Error al confirmar: '.$e->getMessage());
        }

        $remitoFresh = RemitoInterno::query()->find($id);
        $tipo = RemitoInternoTiposSupport::normalizar((string) ($remitoFresh->tipo ?? ''));
        $mensaje = $tipo === RemitoInternoTiposSupport::REX
            ? 'REX confirmado. Se generó el movimiento de stock y el cobro en caja (sin venta ni contabilidad).'
            : 'Remito confirmado. Se generó el movimiento de stock.';

        return redirect()
            ->route('editar_remito_interno', $id)
            ->with('mensaje', $mensaje);
    }

    public function anular($id)
    {
        $this->assertFerli();
        can('anular-remito-interno-facturacion-local');

        $remito = RemitoInterno::query()->findOrFail($id);
        $teniaStock = (int) ($remito->movimientostock_id ?: 0) > 0;
        $teniaCaja = (int) ($remito->caja_movimiento_id ?: 0) > 0;

        try {
            $this->service->anular($remito);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Error al anular: '.$e->getMessage());
        }

        if ($teniaStock && $teniaCaja) {
            $mensaje = 'Remito anulado. Se revirtió el stock y el cobro en caja.';
        } elseif ($teniaStock) {
            $mensaje = 'Remito anulado. Se revirtió el movimiento de stock.';
        } else {
            $mensaje = 'Borrador anulado. No tenía movimiento de stock.';
        }

        return redirect()
            ->route('editar_remito_interno', $id)
            ->with('mensaje', $mensaje);
    }

    public function pdf($id)
    {
        $this->assertFerli();
        can('pdf-remito-interno-facturacion-local');

        $remito = RemitoInterno::query()->findOrFail($id);
        if ($remito->estado === RemitoInternoEstadosSupport::BORRADOR) {
            return back()->with('error', 'Confirme el remito antes de imprimir el PDF.');
        }

        $archivo = $this->service->generarPdfArchivo($remito);

        $tipo = RemitoInternoTiposSupport::normalizar((string) $remito->tipo);

        return response()->download($archivo, 'remito_'.strtolower($tipo).'_'.$remito->numero.'.pdf');
    }

    public function apiBuscarArticulo(Request $request)
    {
        $this->assertFerli();
        $this->assertPuedeConsultarArticulos();

        $q = trim((string) $request->input('q', ''));
        if (strlen($q) < 2) {
            return response()->json(['data' => []]);
        }

        $query = Articulo::query()
            ->select(['id', 'sku', 'descripcion', 'maneja_stock_color_talle', 'nofactura'])
            ->where(function ($w) use ($q) {
                $w->where('sku', 'like', '%'.$q.'%')
                    ->orWhere('descripcion', 'like', '%'.$q.'%');
            });
        ArticuloCanalSupport::scopeArticulosPosLocal($query);
        $rows = $query->orderBy('sku')->limit(30)->get()->map(function (Articulo $a) {
            return [
                'id' => (int) $a->id,
                'sku' => (string) $a->sku,
                'descripcion' => (string) $a->descripcion,
                'modo_variante' => FacturacionLocalVarianteArticuloSupport::modo($a),
            ];
        });

        return response()->json(['data' => $rows]);
    }

    public function apiPrecio(Request $request)
    {
        $this->assertFerli();
        $this->assertPuedeConsultarArticulos();

        $localId = (int) $request->input('local_venta_id', 0);
        if ($localId <= 0) {
            return response()->json(['ok' => false, 'error' => 'Indique el local.', 'precio' => 0], 422);
        }

        $precio = FacturacionLocalPrecioArticuloSupport::paraLocal(
            $localId,
            (int) $request->input('articulo_id'),
            (int) $request->input('combinacion_id', 0),
            (int) $request->input('talle_id', 0),
            $request->input('fecha') ? (string) $request->input('fecha') : null,
        );

        return response()->json(array_merge(['ok' => true], $precio));
    }

    public function apiVariantesArticulo(int $articuloId)
    {
        $this->assertFerli();
        $this->assertPuedeConsultarArticulos();

        $articulo = Articulo::query()->findOrFail($articuloId);
        $modo = FacturacionLocalVarianteArticuloSupport::modo($articulo);
        if ($modo === FacturacionLocalVarianteArticuloSupport::MODO_SIN_VARIANTE) {
            return response()->json([
                'modo' => $modo,
                'talles' => [],
                'colores' => [],
                'combinaciones' => [],
            ]);
        }
        $talles = Talle::query()->orderBy('nombre')->get(['id', 'nombre', 'codigo']);
        $payload = [
            'modo' => $modo,
            'talles' => $talles,
            'colores' => [],
            'combinaciones' => [],
        ];
        if ($modo === FacturacionLocalVarianteArticuloSupport::MODO_COLOR_TALLE) {
            $payload['colores'] = Color::query()->orderBy('nombre')->limit(500)->get(['id', 'nombre', 'codigo']);
        } else {
            $payload['combinaciones'] = FacturacionLocalVarianteArticuloSupport::queryCombinacionesActivas($articuloId)
                ->get(['id', 'codigo', 'nombre', 'observacion', 'estado']);
        }

        return response()->json($payload);
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(RemitoInterno $data, bool $editable): array
    {
        $locales = LocalVenta::query()
            ->with('deposito:id,codigo,nombre')
            ->where('activo', true)
            ->orderBy('codigo')
            ->get(['id', 'codigo', 'nombre', 'deposito_id', 'empresa_id']);

        return [
            'data' => $data,
            'locales' => $locales,
            'editable' => $editable,
            'estados' => RemitoInternoEstadosSupport::opcionesSelect(),
            'tiposRemito' => RemitoInternoTiposSupport::opcionesSelect(),
            'usocuentacajaLocalId' => FacturacionLocalUsoCuentacajaSupport::resolverId(),
        ];
    }

    private function assertFerli(): void
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            abort(404);
        }
    }

    private function assertPuedeConsultarArticulos(): void
    {
        if (
            can('crear-remito-interno-facturacion-local', false)
            || can('actualizar-remito-interno-facturacion-local', false)
            || can('ver-remito-interno-facturacion-local', false)
        ) {
            return;
        }
        can('crear-remito-interno-facturacion-local');
    }
}
