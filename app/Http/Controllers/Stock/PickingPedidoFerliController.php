<?php

namespace App\Http\Controllers\Stock;

use App\Exports\Stock\PickingPedidoFerliExport;
use App\Http\Controllers\Controller;
use App\Models\Stock\Depmae;
use App\Queries\Ventas\ClienteQueryInterface;
use App\Repositories\Ventas\FormapagoRepositoryInterface;
use App\Repositories\Ventas\IncotermRepositoryInterface;
use App\Repositories\Ventas\PuntoventaRepositoryInterface;
use App\Repositories\Ventas\TipotransaccionRepositoryInterface;
use App\Repositories\Ventas\TransporteRepositoryInterface;
use App\Services\Ventas\FacturacionServiceFerli;
use App\Services\Ventas\PedidoServiceFerli;
use App\Support\Stock\DepmaeDisponibleVentaSupport;
use App\Support\Stock\MovimientoStockFerliSupport;
use App\Support\Stock\ReporteStockOtDepositoAmbitoSupport;
use App\Support\Ventas\PedidoPickingFerliSupport;
use Illuminate\Http\Request;

class PickingPedidoFerliController extends Controller
{
    public function __construct(
        private ClienteQueryInterface $clienteQuery,
        private PuntoventaRepositoryInterface $puntoventaRepository,
        private TipotransaccionRepositoryInterface $tipotransaccionRepository,
        private FormapagoRepositoryInterface $formapagoRepository,
        private IncotermRepositoryInterface $incotermRepository,
        private TransporteRepositoryInterface $transporteRepository,
    ) {}

    public function index(Request $request)
    {
        $this->assertFerli();
        can('listar-reporte-picking-pedido');

        $clienteId = (int) $request->input('cliente_id', 0);
        $depositoId = (int) $request->input('deposito_id', 0);
        if ($depositoId > 0 && ! PedidoPickingFerliSupport::depositoPermitidoParaPicking($depositoId)) {
            $depositoId = 0;
        }
        $loteDesde = trim((string) $request->input('lote_desde', ''));
        $loteHasta = trim((string) $request->input('lote_hasta', ''));
        $pickingId = (int) $request->input('picking_id', 0);
        $pickingCodigo = (int) $request->input('picking_codigo', 0);
        $estado = PedidoPickingFerliSupport::normalizarEstadoConsulta(
            (string) $request->input('estado', PedidoPickingFerliSupport::ESTADO_PENDIENTES)
        );

        $resuelto = PedidoPickingFerliSupport::resolverPickingConsulta(
            $pickingId > 0 ? $pickingId : null,
            $pickingCodigo > 0 ? $pickingCodigo : null,
        );
        $pickingActivo = $resuelto['picking'];
        $pickingId = (int) ($resuelto['id'] ?? 0);
        $pickingCodigo = (int) ($resuelto['codigo'] ?? 0);
        if ($pickingActivo) {
            PedidoPickingFerliSupport::setPickingActivoId($pickingId);
        }

        $lineas = PedidoPickingFerliSupport::lineasPendientes(
            $clienteId > 0 ? $clienteId : null,
            $depositoId > 0 ? $depositoId : null,
            $loteDesde !== '' ? $loteDesde : null,
            $loteHasta !== '' ? $loteHasta : null,
            $pickingId > 0 ? $pickingId : null,
            $pickingId <= 0 && $pickingCodigo > 0 ? $pickingCodigo : null,
            false,
            $estado,
        );

        $clienteSeleccionado = $clienteId > 0
            ? $this->clienteQuery->traeClienteporId($clienteId, ['id', 'codigo', 'nombre'])
            : null;
        if ($clienteId > 0 && ! $clienteSeleccionado) {
            $clienteId = 0;
        }
        $depositoQuery = Depmae::query()->paraUsuarioAutorizado()->orderBy('nombre');
        ReporteStockOtDepositoAmbitoSupport::aplicarSobreMaestro(
            $depositoQuery,
            ReporteStockOtDepositoAmbitoSupport::FABRICA
        );
        DepmaeDisponibleVentaSupport::aplicarSoloVendibles($depositoQuery);
        $deposito_query = $depositoQuery->get();
        $puntoventa_query = $this->puntoventaRepository->all('A');
        $tipotransaccion_query = $this->tipotransaccionRepository->all(['V'], ['A']);
        $formapago_query = $this->formapagoRepository->all();
        $incoterm_query = $this->incotermRepository->all();
        $transporte_query = $this->transporteRepository->all();

        return view('stock.picking_pedido.index', [
            'lineas' => $lineas,
            'consultar' => true,
            'cliente_id' => $clienteId,
            'cliente_codigo' => $clienteSeleccionado->codigo ?? '',
            'cliente_nombre' => $clienteSeleccionado->nombre ?? '',
            'deposito_id' => $depositoId,
            'lote_desde' => $loteDesde,
            'lote_hasta' => $loteHasta,
            'estado' => $estado,
            'picking_id' => $pickingId,
            'picking_codigo' => $pickingCodigo > 0 ? $pickingCodigo : '',
            'picking_no_encontrado' => $pickingCodigo > 0 && $pickingActivo === null,
            'puede_borrar_picking' => PedidoPickingFerliSupport::puedeBorrarPicking($pickingId),
            'deposito_query' => $deposito_query,
            'puntoventa_query' => $puntoventa_query,
            'tipotransaccion_query' => $tipotransaccion_query,
            'formapago_query' => $formapago_query,
            'incoterm_query' => $incoterm_query,
            'transporte_query' => $transporte_query,
            'puede_facturar' => can('facturar-picking-pedido', false),
            'picking_actual' => PedidoPickingFerliSupport::findPicking(PedidoPickingFerliSupport::pickingActivoId()),
        ]);
    }

    public function prefactura(Request $request)
    {
        $this->assertFerli();
        can('listar-reporte-picking-pedido');

        $ids = array_values(array_filter(
            array_map('intval', (array) $request->input('pedido_combinacion_id', [])),
            static fn (int $id) => $id > 0
        ));

        return app(PedidoServiceFerli::class)->listarPreFacturaPicking(
            $ids,
            $request->input('descuentolinea'),
            (int) $request->input('picking_codigo', 0),
        );
    }

    public function exportarExcel(Request $request)
    {
        $this->assertFerli();
        can('listar-reporte-picking-pedido');

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $clienteId = (int) $request->input('cliente_id', 0);
        $depositoId = (int) $request->input('deposito_id', 0);
        if ($depositoId > 0 && ! PedidoPickingFerliSupport::depositoPermitidoParaPicking($depositoId)) {
            $depositoId = 0;
        }
        $loteDesde = trim((string) $request->input('lote_desde', ''));
        $loteHasta = trim((string) $request->input('lote_hasta', ''));
        $resuelto = PedidoPickingFerliSupport::resolverPickingConsulta(
            (int) $request->input('picking_id', 0) ?: null,
            (int) $request->input('picking_codigo', 0) ?: null,
        );
        $pickingId = (int) ($resuelto['id'] ?? 0);
        $pickingCodigo = (int) ($resuelto['codigo'] ?? 0);
        $estado = PedidoPickingFerliSupport::normalizarEstadoConsulta(
            (string) $request->input('estado', PedidoPickingFerliSupport::ESTADO_PENDIENTES)
        );

        $lineas = PedidoPickingFerliSupport::lineasPendientes(
            $clienteId > 0 ? $clienteId : null,
            $depositoId > 0 ? $depositoId : null,
            $loteDesde !== '' ? $loteDesde : null,
            $loteHasta !== '' ? $loteHasta : null,
            $pickingId > 0 ? $pickingId : null,
            $pickingId <= 0 && $pickingCodigo > 0 ? $pickingCodigo : null,
            false,
            $estado,
        );

        $idsSeleccion = array_values(array_filter(
            array_map('intval', (array) $request->input('pedido_combinacion_id', [])),
            static fn (int $id) => $id > 0
        ));
        if ($idsSeleccion !== []) {
            $idsFlip = array_flip($idsSeleccion);
            $lineas = $lineas
                ->filter(static fn ($linea) => isset($idsFlip[(int) $linea->id]))
                ->values();
            if ($lineas->isEmpty()) {
                return redirect()
                    ->route('picking_pedido', $request->except('pedido_combinacion_id'))
                    ->with('error', 'Ninguna de las líneas seleccionadas está disponible para exportar.');
            }
        }

        $picking = $resuelto['picking'];
        $filas = PedidoPickingFerliSupport::filasExcelFragola($lineas);
        $encabezado = PedidoPickingFerliSupport::encabezadoExcel(
            $filas,
            $picking,
            $this->subtituloFiltrosExtra($request),
        );

        return (new PickingPedidoFerliExport(
            $filas,
            $encabezado['titulo'],
            $encabezado['lineas'],
        ))->download('picking_pedido.xlsx');
    }

    public function payloadFactura(Request $request)
    {
        $this->assertFerli();
        can('facturar-picking-pedido');

        $ids = (array) $request->input('pedido_combinacion_id', []);
        $payload = PedidoPickingFerliSupport::payloadModalFactura($ids);

        if (! empty($payload['error'])) {
            return response()->json($payload, 422);
        }

        return response()->json($payload);
    }

    public function previewTotalesFactura(Request $request)
    {
        $this->assertFerli();
        can('facturar-picking-pedido');

        $resultado = app(FacturacionServiceFerli::class)->previewTotalesPickingPedido($request->all());
        if (! empty($resultado['error'])) {
            return response()->json($resultado, 422);
        }

        return response()->json($resultado);
    }

    public function marcar(Request $request)
    {
        $this->assertFerli();
        can('listar-reporte-picking-pedido');

        $id = (int) $request->input('pedido_combinacion_id', 0);
        $lote = (string) $request->input('picking_lote_codigo', '');
        $depositoId = (int) $request->input('picking_deposito_id', 0);
        $ordentrabajoId = (int) $request->input('picking_ordentrabajo_id', 0);
        $pickingId = (int) $request->input('picking_id', 0);
        $pickingCodigo = (int) $request->input('picking_codigo', 0);

        $result = PedidoPickingFerliSupport::marcar(
            $id,
            $lote,
            $depositoId > 0 ? $depositoId : null,
            $pickingId > 0 ? $pickingId : null,
            $pickingCodigo > 0 ? $pickingCodigo : null,
            $ordentrabajoId > 0 ? $ordentrabajoId : null,
        );

        if (! empty($result['error'])) {
            return response()->json($result, 422);
        }

        return response()->json($result);
    }

    public function abiertosParaAsignar()
    {
        $this->assertFerli();
        can('listar-reporte-picking-pedido');

        return response()->json([
            'filas' => PedidoPickingFerliSupport::pickingsAbiertosParaAsignar(),
        ]);
    }

    public function cambiarPicking(Request $request)
    {
        $this->assertFerli();
        can('listar-reporte-picking-pedido');

        $ids = array_map('intval', (array) $request->input('pedido_combinacion_ids', []));
        $pickingId = (int) $request->input('picking_id', 0);
        $result = PedidoPickingFerliSupport::cambiarPickingLineas($ids, $pickingId);

        if (! empty($result['error'])) {
            return response()->json($result, 422);
        }

        return response()->json($result);
    }

    public function crearPicking(Request $request)
    {
        $this->assertFerli();
        can('listar-reporte-picking-pedido');

        $fecha = trim((string) $request->input('fecha', ''));
        $obs = trim((string) $request->input('observacion', ''));
        $picking = PedidoPickingFerliSupport::crearPicking(
            $fecha !== '' ? $fecha : null,
            $obs !== '' ? $obs : null,
        );

        return response()->json([
            'ok' => true,
            'id' => (int) $picking->id,
            'codigo' => (int) $picking->codigo,
            'fecha' => $picking->fecha?->format('Y-m-d'),
        ]);
    }

    public function consultaPickingsDia(Request $request)
    {
        $this->assertFerli();
        can('listar-reporte-picking-pedido');

        $fecha = trim((string) $request->input('fecha', now()->toDateString()));
        $texto = trim((string) $request->input('texto', ''));
        $estado = PedidoPickingFerliSupport::normalizarEstadoConsulta(
            (string) $request->input('estado', PedidoPickingFerliSupport::ESTADO_PENDIENTES)
        );

        return response()->json([
            'filas' => PedidoPickingFerliSupport::listarPendientesDia(
                $fecha !== '' ? $fecha : null,
                $texto !== '' ? $texto : null,
                $estado,
            ),
            'fecha' => $fecha !== '' ? $fecha : now()->toDateString(),
            'estado' => $estado,
        ]);
    }

    public function consultaLotesStock(Request $request)
    {
        $this->assertFerli();
        can('listar-reporte-picking-pedido');

        $articuloId = (int) $request->input('articulo_id', 0);
        $combinacionId = (int) $request->input('combinacion_id', 0);
        $moduloId = (int) $request->input('modulo_id', 0);
        $texto = trim((string) $request->input('texto', $request->input('consulta', '')));
        $soloModuloLinea = $request->boolean('solo_modulo_linea');
        $pedidoId = (int) $request->input('pedido_id', 0);

        $result = PedidoPickingFerliSupport::consultaLotesStockPendientes(
            $articuloId,
            $combinacionId,
            $soloModuloLinea && $moduloId > 0 ? $moduloId : null,
            $texto !== '' ? $texto : null,
            $pedidoId,
        );

        if (! empty($result['error'])) {
            return response()->json($result, 422);
        }

        return response()->json($result);
    }

    public function desmarcar(Request $request)
    {
        $this->assertFerli();
        can('listar-reporte-picking-pedido');

        $id = (int) $request->input('pedido_combinacion_id', 0);
        $result = PedidoPickingFerliSupport::desmarcar($id);

        if (! empty($result['error'])) {
            return response()->json($result, 422);
        }

        return response()->json($result);
    }

    public function borrar(Request $request)
    {
        $this->assertFerli();
        can('listar-reporte-picking-pedido');

        $pickingId = (int) $request->input('picking_id', 0);
        $pickingCodigo = (int) $request->input('picking_codigo', 0);
        $result = PedidoPickingFerliSupport::borrarPicking(
            $pickingId > 0 ? $pickingId : null,
            $pickingCodigo > 0 ? $pickingCodigo : null,
        );

        if (! empty($result['error'])) {
            return response()->json($result, 422);
        }

        return response()->json($result);
    }

    private function assertFerli(): void
    {
        if (! PedidoPickingFerliSupport::habilitado() && ! MovimientoStockFerliSupport::esCalzadosFerli()) {
            abort(404);
        }
    }

    private function subtituloFiltrosExtra(Request $request): string
    {
        $partes = [];
        if ((int) $request->input('deposito_id') > 0) {
            $partes[] = 'Depósito #'.(int) $request->input('deposito_id');
        }
        $desde = trim((string) $request->input('lote_desde', ''));
        $hasta = trim((string) $request->input('lote_hasta', ''));
        if ($desde !== '' || $hasta !== '') {
            $partes[] = 'Lote '.$desde.' / '.$hasta;
        }

        return implode(' | ', $partes);
    }
}
