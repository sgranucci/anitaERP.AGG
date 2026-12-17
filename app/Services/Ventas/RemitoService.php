<?php

namespace App\Services\Ventas;

use App\Models\Stock\Articulo;
use App\Models\Ventas\Tipotransaccion;
use App\Models\Ventas\Transporte;
use App\Queries\Ventas\ClienteQueryInterface;
use App\Queries\Ventas\PedidoQueryInterface;
use App\Queries\Ventas\RemitoQueryInterface;
use App\Queries\Stock\ArticuloQueryInterface;
use App\Repositories\Ventas\Cliente_EntregaRepositoryInterface;
use App\Repositories\Ventas\Pedido_ArticuloRepositoryInterface;
use App\Repositories\Ventas\PuntoventaRepositoryInterface;
use App\Repositories\Ventas\RemitoRepositoryInterface;
use App\Repositories\Ventas\Remito_ArticuloRepositoryInterface;
use App\Repositories\Ventas\VentaRepositoryInterface;
use App\Repositories\Stock\Tipotransaccion_StockRepositoryInterface;
use App\Services\Stock\MovimientoStockService;
use App\Models\Ventas\Venta;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Stock\ArticuloSumaKilosSupport;
use App\Support\Ventas\ClienteEntregaPedidoSupport;
use App\Support\Ventas\ClienteArticuloSuspendidoSupport;
use App\Support\Ventas\ClientePoliticaComercialSupport;
use App\Support\Ventas\ComprobanteImpresionResolverSupport;
use App\Support\Ventas\ComprobanteImpresionSesionUrlSupport;
use App\Support\Ventas\PedidoFacturaAnitaArchivosSupport;
use App\Support\Ventas\PedidoListadoSupport;
use App\Support\Ventas\RemitoValorAseguradoSupport;
use App\Support\Ventas\PedidoEstadoErpSupport;
use App\Support\Ventas\PedidoRemitoCierreSupport;
use App\Support\Ventas\PuntoventaRemitoSupport;
use App\Support\Ventas\ArticuloListaprecioLineaVentasSupport;
use App\Support\Ventas\RemitoKilosVillafrancaSupport;
use App\Support\Ventas\RemitoZSupport;
use App\Support\Ventas\UsuarioPreferenciaFacturacionSupport;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Auth;

class RemitoService
{
    private const ERROR_SIN_PESADA = 'No se puede generar remito: el pedido no tiene ítems pesados. Cargue la pesada de al menos un ítem.';

    protected $remitoRepository;

    protected $remito_articuloRepository;

    protected $remitoQuery;

    protected $clienteQuery;

    protected $cliente_entregaRepository;

    protected $ventaRepository;

    protected $puntoventaRepository;

    protected $pedidoQuery;

    protected $pedido_articuloRepository;

    protected $articuloQuery;

    protected $tipotransaccionStockRepository;

    protected $movimientoStockService;

    public function __construct(
        RemitoRepositoryInterface $remitorepository,
        Remito_ArticuloRepositoryInterface $remitoarticulorepository,
        RemitoQueryInterface $remitoquery,
        ClienteQueryInterface $clientequery,
        Cliente_EntregaRepositoryInterface $cliente_entregarepository,
        VentaRepositoryInterface $ventarepository,
        PuntoventaRepositoryInterface $puntoventarepository,
        PedidoQueryInterface $pedidoquery,
        Pedido_ArticuloRepositoryInterface $pedido_articulorepository,
        ArticuloQueryInterface $articuloquery,
        Tipotransaccion_StockRepositoryInterface $tipotransaccionstockrepository,
        MovimientoStockService $movimientoStockservice,
    ) {
        $this->remitoRepository = $remitorepository;
        $this->remito_articuloRepository = $remitoarticulorepository;
        $this->remitoQuery = $remitoquery;
        $this->clienteQuery = $clientequery;
        $this->cliente_entregaRepository = $cliente_entregarepository;
        $this->ventaRepository = $ventarepository;
        $this->puntoventaRepository = $puntoventarepository;
        $this->pedidoQuery = $pedidoquery;
        $this->pedido_articuloRepository = $pedido_articulorepository;
        $this->articuloQuery = $articuloquery;
        $this->tipotransaccionStockRepository = $tipotransaccionstockrepository;
        $this->movimientoStockService = $movimientoStockservice;
    }

    public function leeRemito($id)
    {
        try {
            return $this->remitoRepository->find($id);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return null;
        }
    }

    public function leeRemitosPorEstadoPaginando($busqueda, $estado, $reparto, $fechaentrega)
    {
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        return $this->remitoQuery->allRemitoIndexPaginando($busqueda, $estado, $reparto, $fechaentrega);
    }

    public function leeRemitosPorEstadoSinPaginar($busqueda, $estado = '', $reparto = '', $fechaentrega = '')
    {
        ini_set('memory_limit', '512M');
        ini_set('max_execution_time', '2400');

        return $this->remitoQuery->allRemitoIndexSinPaginar($busqueda, $estado, $reparto, $fechaentrega);
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function leeRemitosIndex(array $filtros, bool $flPaginando = true)
    {
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        return $this->remitoQuery->allRemitoIndexFiltros($filtros, $flPaginando);
    }

    public function listarRemitoPdf($id)
    {
        return response()->download($this->generarPdfRemitoArchivo($id));
    }

    public function generarPdfRemitoArchivo($id, string $copiaLeyenda = 'ORIGINAL'): string
    {
        ini_set('memory_limit', '512M');

        $data = $this->remitoQuery->leeRemitoporId($id);
        $remito = $data[0] ?? null;
        if (! $remito) {
            throw new \RuntimeException('Remito no encontrado');
        }

        // Ferli / El Bierzo con FAC visible: mismo layout FAC/REM Anita (formulariofactura hoja remito).
        $ventaId = (int) ($remito->venta_id ?? 0);
        if ($ventaId <= 0) {
            $ventaId = (int) (Venta::query()->where('remito_id', $id)->value('id') ?? 0);
        }
        if ($ventaId > 0
            && (EntornoEmpresaSupport::esFerli() || EntornoEmpresaSupport::esElBierzo())
            && PedidoFacturaAnitaArchivosSupport::esVentaIdVisible($ventaId)) {
            return app(FacturacionService::class)->generarPdfFacturaArchivo(
                $ventaId,
                $copiaLeyenda,
                false,
                true
            );
        }

        // El Bierzo sin FAC visible (reparto 101 / Solo Remito): mismo formulario remito,
        // numeración REM R del PV Bierzo; no usar la FAC oculta de Villafranca.
        if (EntornoEmpresaSupport::esElBierzo()) {
            return app(FacturacionService::class)->generarPdfRemitoDesdeRemitoArchivo((int) $id, $copiaLeyenda);
        }

        $nombreCliente = preg_replace('/[^\w\-]+/', '_', (string) optional($remito->clientes)->nombre);
        $nombre_pdf = 'remito-'.$id.'-'.$nombreCliente;

        $view = View::make('exports.ventas.remito', compact('remito'))->render();
        $path = storage_path('pdf/remito');
        if (! is_dir($path) && ! mkdir($path, 0777, true) && ! is_dir($path)) {
            throw new \RuntimeException('No se pudo crear el directorio de PDF de remitos.');
        }

        $pdf = App::make('dompdf.wrapper');
        $pdf->setPaper('legal', 'landscape');
        $pdf->loadHTML($view)->save($path.'/'.$nombre_pdf.'.pdf');

        return $path.'/'.$nombre_pdf.'.pdf';
    }

    public function guardaRemito($data, $funcion, $id = null)
    {
        ini_set('memory_limit', '512M');

        $cliente = $this->clienteQuery->traeClienteporId($data['cliente_id']);

        if (! $cliente) {
            return ['error' => 'Cliente inexistente'];
        }

        if ($funcion === 'create') {
            $errorPolitica = ClientePoliticaComercialSupport::errorSiNoPermite($cliente, ClientePoliticaComercialSupport::OP_BOLETA);
            if ($errorPolitica !== null) {
                return $errorPolitica;
            }
        }

        $errorEntrega = ClienteEntregaPedidoSupport::validarSeleccionParaCliente(
            (int) $data['cliente_id'],
            (int) ($data['cliente_entrega_id'] ?? 0) ?: null,
            $data['lugarentrega'] ?? null
        );
        if ($errorEntrega !== null) {
            return $errorEntrega;
        }

        $data = $this->completarListapreciosLineasRemito($data);
        $errorListaprecio = ArticuloListaprecioLineaVentasSupport::validarLineas(
            $data['articulo_ids'] ?? null,
            $data['listasprecios_id'] ?? null,
            $data['codigoarticulos'] ?? null,
        );
        if ($errorListaprecio !== null) {
            return $errorListaprecio;
        }

        $errorSuspendido = ClienteArticuloSuspendidoSupport::validarLineas(
            (int) $data['cliente_id'],
            $data['articulo_ids'] ?? null,
            $data['codigoarticulos'] ?? null,
        );
        if ($errorSuspendido !== null) {
            return $errorSuspendido;
        }

        $lineasExistentesPrecio = [];
        $puntoventaIdPrecio = (int) ($data['puntoventa_id'] ?? 0);
        if ($funcion === 'update' && $id) {
            $lineasExistentesPrecio = $this->remito_articuloRepository->findPorRemitoId($id)->toArray();
            if ($puntoventaIdPrecio <= 0) {
                $puntoventaIdPrecio = (int) ($this->remitoRepository->find($id)->puntoventa_id ?? 0);
            }
        }
        if ($puntoventaIdPrecio <= 0 && $funcion === 'create') {
            $puntoventaIdPrecio = (int) (UsuarioPreferenciaFacturacionSupport::leer()['puntoventaremito_id'] ?? 0);
        }
        $data = \App\Support\Ventas\RemitoPrecioEditableSupport::aplicarPreciosSegunPermiso(
            $data,
            $funcion,
            $lineasExistentesPrecio,
            $puntoventaIdPrecio > 0 ? $puntoventaIdPrecio : null
        );

        $entregasCliente = $this->cliente_entregaRepository->leeClienteEntrega($data['cliente_id']);
        $entrega = $entregasCliente->firstWhere('id', (int) ($data['cliente_entrega_id'] ?? 0));
        if ($entrega) {
            $data['lugarentrega'] = ClienteEntregaPedidoSupport::etiquetaEntrega($entrega);
        } elseif ((int) ($data['cliente_entrega_id'] ?? 0) <= 0) {
            $data['cliente_entrega_id'] = null;
        }

        $data['usuario_id'] = Auth::user()->id;
        $data['descuentointegrado'] = $data['descuentointegrado'] ?? ' ';

        if (! array_key_exists('leyenda', $data)) {
            $data['leyenda'] = ' ';
        }

        DB::beginTransaction();

        try {
            if ($funcion == 'create') {
                $puntoventaId = (int) ($data['puntoventa_id'] ?? 0);
                if ($puntoventaId <= 0) {
                    $puntoventaId = (int) (UsuarioPreferenciaFacturacionSupport::leer()['puntoventaremito_id'] ?? 0);
                }
                $puntoventa = $this->puntoventaRepository->find($puntoventaId);
                if (! $puntoventa) {
                    throw new \RuntimeException('Punto de venta de remito inexistente.');
                }
                if ($errorRemito = PuntoventaRemitoSupport::errorSiNoHabilitado($puntoventaId)) {
                    throw new \RuntimeException($errorRemito);
                }

                $numero = $this->ventaRepository->traeUltimoNumeroRemito('REM', 'R', $puntoventa->codigo);
                if ($numero === 'error') {
                    throw new \RuntimeException(
                        \App\Support\Ventas\FacturacionAnitaGrabacionSupport::mensajeErrorNumeradorRemito(method_exists($this->ventaRepository, 'numeradorAnitaQuedoBloqueado') && $this->ventaRepository->numeradorAnitaQuedoBloqueado())
                    );
                }

                $data['tipocomprobante'] = 'REM';
                $data['letra'] = 'R';
                $data['puntoventa_id'] = $puntoventaId;
                $data['numero'] = $numero;
                $data['codigo'] = 'REM R '.$puntoventa->codigo.'-'.$numero;
                $data['estado'] = 'P';
                $data['estadoremito'] = 'Pendiente';
                $data['origen'] = $data['origen'] ?? 'manual';
                if (RemitoZSupport::esOrigen($data['origen'] ?? null)) {
                    $data['origen'] = RemitoZSupport::ORIGEN;
                    $data['fecha'] = RemitoKilosVillafrancaSupport::fechaHoy()->toDateString();
                }

                $remito = $this->remitoRepository->create($data);
                $id = $remito->id;
            } else {
                $existente = $this->remitoRepository->find($id);
                $data['codigo'] = $data['codigo'] ?? $existente->codigo;
                $this->remitoRepository->update($data, $id);
            }

            if ($id) {
                $data['remito_id'] = $id;

                if ($funcion == 'update') {
                    $remito_articulo = $this->remito_articuloRepository->findPorRemitoId($id)->toArray();
                    $q_remito_articulo = count($remito_articulo);
                }

                if (isset($data['articulo_ids'])) {
                    $articulos = $data['articulo_ids'];
                    $unidadmedida_ids = $data['unidadmedida_ids'];
                    $numeroitems = $data['items'];
                    $cajas = $data['cajas'];
                    $piezas = $data['piezas'];
                    $kilos = $data['kilos'];
                    $precios = $data['precios'];
                    $listaprecios = $data['listasprecios_id'];
                    $incluyeimpuestos = $data['incluyeimpuestos'];
                    $monedas = $data['monedas_id'];
                    $descuentoventa_ids = $data['descuentoventaanterior_ids'];
                    $descuentos = $data['descuentos'];
                    $loteids = $data['loteids'];
                    $observaciones = $data['observaciones'];

                    if ($funcion == 'update') {
                        $_id = $remito_articulo;

                        if ($q_remito_articulo > count($articulos)) {
                            for ($d = count($articulos); $d < $q_remito_articulo; $d++) {
                                $this->remito_articuloRepository->delete($_id[$d]['id']);
                            }
                        }

                        for ($i = 0; $i < $q_remito_articulo && $i < count($articulos); $i++) {
                            $this->remito_articuloRepository->update([
                                'remito_id' => $id,
                                'articulo_id' => $articulos[$i],
                                'unidadmedida_id' => $unidadmedida_ids[$i],
                                'numeroitem' => $numeroitems[$i],
                                'caja' => $cajas[$i],
                                'pieza' => $piezas[$i],
                                'kilo' => $kilos[$i],
                                'precio' => $precios[$i] ?? 0,
                                'listaprecio_id' => $listaprecios[$i],
                                'incluyeimpuesto' => $incluyeimpuestos[$i],
                                'moneda_id' => $monedas[$i],
                                'descuentoventa_id' => $descuentoventa_ids[$i],
                                'descuento' => $descuentos[$i],
                                'descuentointegrado' => '',
                                'lote_id' => $loteids[$i],
                                'observacion' => $observaciones[$i],
                                'estado' => $data['estado'] ?? 'P',
                            ], $_id[$i]['id']);
                        }

                        if ($q_remito_articulo > count($articulos)) {
                            $i = $d;
                        }
                    } else {
                        $i = 0;
                    }

                    for ($i_movimiento = $i; $i_movimiento < count($articulos); $i_movimiento++) {
                        if ($articulos[$i_movimiento] != '') {
                            $this->remito_articuloRepository->create([
                                'remito_id' => $id,
                                'articulo_id' => $articulos[$i_movimiento],
                                'unidadmedida_id' => $unidadmedida_ids[$i_movimiento],
                                'numeroitem' => $numeroitems[$i_movimiento],
                                'caja' => $cajas[$i_movimiento],
                                'pieza' => $piezas[$i_movimiento],
                                'kilo' => $kilos[$i_movimiento],
                                'precio' => $precios[$i_movimiento] ?? 0,
                                'listaprecio_id' => $listaprecios[$i_movimiento],
                                'incluyeimpuesto' => $incluyeimpuestos[$i_movimiento],
                                'moneda_id' => $monedas[$i_movimiento],
                                'descuentoventa_id' => $descuentoventa_ids[$i_movimiento],
                                'descuento' => $descuentos[$i_movimiento],
                                'descuentointegrado' => '',
                                'lote_id' => $loteids[$i_movimiento],
                                'observacion' => $observaciones[$i_movimiento],
                                'estado' => $data['estado'] ?? 'P',
                            ]);
                        }
                    }
                } else {
                    $this->remito_articuloRepository->deleteporremito($id);
                }
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollback();

            return ['error' => $e->getMessage()];
        }

        // TODO: integrar escritura Anita (pendmae/pendmov) vía hook en RemitoRepository si se requiere sync legacy.

        return ['id' => $id, 'codigo' => $data['codigo']];
    }

    public function borraRemito($id)
    {
        $remito = $this->remitoRepository->find($id);
        if ($remito->estadoremito !== 'Pendiente') {
            return false;
        }

        $this->remito_articuloRepository->deleteporremito($id);

        return (bool) $this->remitoRepository->delete($id);
    }

    /**
     * Persiste remito ERP al facturar pedido Bierzo (numeración ya asignada en venta).
     * Solo uso administrativo Bierzo — no gastronomía ni estacionamiento.
     */
    public function persistirDesdeFactura(array $ctx): array
    {
        $ownTx = empty($ctx['sin_transaction']);

        try {
            $venta = $ctx['venta'] ?? null;
            if (! $venta || empty($ctx['numero']) || (int) $ctx['numero'] <= 0) {
                return ['error' => 'Datos insuficientes para grabar remito'];
            }

            $puntoventaId = (int) ($ctx['puntoventa_id'] ?? 0);
            $puntoventa = $this->puntoventaRepository->find($puntoventaId);
            if (! $puntoventa) {
                return ['error' => 'Punto de venta de remito inexistente'];
            }

            $origen = (string) ($ctx['origen'] ?? 'factura');
            if ($origen !== 'pedido') {
                $errorTipo = $this->errorSiVentaNoAdmiteRemito($venta, (int) ($ctx['venta_id'] ?? 0));
                if ($errorTipo !== null) {
                    return $errorTipo;
                }
            }

            $pedido = $ctx['pedido'] ?? null;
            $items = $ctx['items'] ?? [];
            if ($items === []) {
                return ['error' => 'Remito sin ítems'];
            }

            $numero = (int) $ctx['numero'];
            $codigo = 'REM R '.$puntoventa->codigo.'-'.$numero;
            $conVenta = ! empty($ctx['venta_id']) || ! empty($venta->id);

            $header = [
                'fecha' => $ctx['fecha'] ?? ($venta->fecha ?? date('Y-m-d')),
                'fechaentrega' => $ctx['fechaentrega'] ?? ($pedido->fechaentrega ?? $venta->fecha ?? date('Y-m-d')),
                'cliente_id' => $ctx['cliente_id'] ?? $venta->cliente_id,
                'condicionventa_id' => $ctx['condicionventa_id'] ?? ($pedido->condicionventa_id ?? $venta->condicionventa_id),
                'vendedor_id' => $ctx['vendedor_id'] ?? ($pedido->vendedor_id ?? $venta->vendedor_id),
                'transporte_id' => $ctx['transporte_id'] ?? ($pedido->transporte_id ?? $venta->transporte_id),
                'mventa_id' => $ctx['mventa_id'] ?? ($pedido->mventa_id ?? null),
                'zonavta_id' => $ctx['zonavta_id'] ?? ($pedido->zonavta_id ?? null),
                'cliente_entrega_id' => $ctx['cliente_entrega_id'] ?? ($pedido->cliente_entrega_id ?? $venta->cliente_entrega_id),
                'lugarentrega' => $ctx['lugarentrega'] ?? ($pedido->lugarentrega ?? $venta->lugarentrega),
                'estado' => $ctx['estado'] ?? ($conVenta ? 'F' : 'P'),
                'estadoremito' => $ctx['estadoremito'] ?? ($conVenta ? 'Facturado' : 'Pendiente'),
                'usuario_id' => Auth::id(),
                'leyenda' => $ctx['leyenda'] ?? ($pedido->leyenda ?? $venta->leyenda ?? ' '),
                'descuento' => $ctx['descuento'] ?? ($pedido->descuento ?? $venta->descuento ?? 0),
                'descuentointegrado' => $ctx['descuentointegrado'] ?? ' ',
                'codigo' => $codigo,
                'tipocomprobante' => 'REM',
                'letra' => 'R',
                'puntoventa_id' => $puntoventaId,
                'numero' => $numero,
                'pedido_id' => $ctx['pedido_id'] ?? ($pedido->id ?? null),
                'venta_id' => $ctx['venta_id'] ?? ($venta->id ?? null),
                'origen' => $ctx['origen'] ?? 'factura',
                'oblea' => $ctx['oblea'] ?? null,
            ];

            if ($ownTx) {
                DB::beginTransaction();
            }

            $remito = $this->remitoRepository->create($header);
            $nItem = 0;
            foreach ($this->expandirItemsRemitoDesdeFactura($items) as $item) {
                $kilo = (float) ($item['cantidad'] ?? $item['kilo'] ?? 0);
                $pieza = (float) ($item['pieza'] ?? 0);
                $caja = (float) ($item['caja'] ?? 0);
                if ($kilo == 0.0 && $pieza == 0.0 && $caja == 0.0) {
                    continue;
                }
                // Ferli: pares/talles viven en pieza; si solo vino cantidad, espejar a kilo/pieza.
                // Bierzo: manda kilo; no forzar pieza.
                if (EntornoEmpresaSupport::esFerli()) {
                    if ($kilo == 0.0 && $pieza > 0) {
                        $kilo = $pieza;
                    }
                    if ($pieza == 0.0 && $kilo > 0) {
                        $pieza = $kilo;
                    }
                } elseif ($kilo == 0.0) {
                    continue;
                }
                $nItem++;
                $attrs = [
                    'remito_id' => $remito->id,
                    'articulo_id' => $item['articulo_id'],
                    'unidadmedida_id' => $item['unidadmedida_id'] ?? null,
                    'numeroitem' => $item['numeroitem'] ?? $nItem,
                    'caja' => $caja,
                    'pieza' => $pieza,
                    'kilo' => $kilo,
                    'precio' => $item['preciosindescuento'] ?? $item['precio'] ?? 0,
                    'listaprecio_id' => $item['listaprecio_id'] ?? 1,
                    'incluyeimpuesto' => $item['incluyeimpuesto'] ?? 'N',
                    'moneda_id' => $item['moneda_id'] ?? ($venta->moneda_id ?? 1),
                    'descuentoventa_id' => $item['descuentoventa_id'] ?? null,
                    'descuento' => $item['descuento'] ?? 0,
                    'descuentointegrado' => $item['descuentointegrado'] ?? '',
                    'lote_id' => $item['lote_id'] ?? null,
                    'observacion' => $item['observacion'] ?? null,
                    'estado' => $header['estado'] === 'F' ? 'F' : 'P',
                    'pedido_articulo_id' => $item['pedido_articulo_id'] ?? null,
                ];
                if (\Illuminate\Support\Facades\Schema::hasColumn('remito_articulo', 'combinacion_id')) {
                    $attrs['combinacion_id'] = $item['combinacion_id'] ?? null;
                    $attrs['talle_id'] = $item['talle_id'] ?? null;
                }
                $this->remito_articuloRepository->create($attrs);
            }

            if ($nItem === 0) {
                throw new \RuntimeException('Remito sin cantidades en ítems');
            }

            if (! empty($venta->id)) {
                $this->ventaRepository->update(['remito_id' => $remito->id], $venta->id);
            }

            if ($ownTx) {
                DB::commit();
            }

            return ['id' => $remito->id, 'codigo' => $codigo];
        } catch (\Exception $e) {
            if ($ownTx) {
                DB::rollBack();
            }

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Ferli: una fila por talle (medidas[]); Bierzo/otros: el ítem tal cual.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function expandirItemsRemitoDesdeFactura(array $items): array
    {
        $out = [];
        foreach ($items as $item) {
            $medidas = $item['medidas'] ?? null;
            if (is_array($medidas) && $medidas !== []) {
                foreach ($medidas as $medida) {
                    $cant = (float) ($medida['cantidad'] ?? 0);
                    if ($cant == 0.0) {
                        continue;
                    }
                    $talleNombre = trim((string) ($medida['medida'] ?? ''));
                    $obs = trim((string) ($item['observacion'] ?? ''));
                    if ($talleNombre !== '') {
                        $obs = trim($obs.' Talle '.$talleNombre);
                    }
                    $out[] = array_merge($item, [
                        'cantidad' => $cant,
                        'pieza' => $cant,
                        'kilo' => $cant,
                        'talle_id' => $medida['talle'] ?? $medida['talle_id'] ?? null,
                        'combinacion_id' => $item['combinacion_id'] ?? null,
                        'observacion' => $obs !== '' ? $obs : null,
                        'precio' => $medida['precio'] ?? $item['precio'] ?? 0,
                    ]);
                }
                continue;
            }
            $out[] = $item;
        }

        return $out;
    }

    /**
     * Genera remito desde pedido Bierzo. Requiere pesada en al menos un ítem (igual que facturar).
     * No afecta gastronomía/estacionamiento.
     */
    public function crearDesdePedido(array $data): array
    {
        $pedidoQuery = $this->pedidoQuery->leePedidoporId($data['pedido_id'] ?? 0);
        if (! $pedidoQuery) {
            return ['error' => 'Pedido inexistente'];
        }
        $pedido = $pedidoQuery[0];

        if (in_array($pedido->estadopedido, ['Facturado', 'Suspendido', PedidoEstadoErpSupport::ETIQUETA_GENERO_REMITO], true)
            || PedidoEstadoErpSupport::esCerradoComoFacturado($pedido->estado ?? null, $pedido->estadopedido ?? null)) {
            return ['error' => 'El pedido no admite remito en estado '.$pedido->estadopedido];
        }

        $cliente = $this->clienteQuery->traeClienteporId($data['cliente_id'] ?? $pedido->cliente_id);
        if (! $cliente) {
            return ['error' => 'Cliente inexistente'];
        }

        $errorEntrega = ClienteEntregaPedidoSupport::resolverParaDocumento(
            $pedido,
            (int) $cliente->id,
            array_key_exists('cliente_entrega_id', $data) ? ((int) $data['cliente_entrega_id'] ?: null) : null,
            array_key_exists('lugarentrega', $data) ? (string) $data['lugarentrega'] : null
        );
        if ($errorEntrega !== null) {
            return $errorEntrega;
        }
        ClienteEntregaPedidoSupport::persistirDocumento($pedido);

        $ids = $data['pedido_articulo_ids'] ?? [];
        if (! is_array($ids) || $ids === []) {
            return ['error' => self::ERROR_SIN_PESADA];
        }

        $puntoventaId = (int) ($data['puntoventaremito_id'] ?? $data['puntoventa_id'] ?? 0);
        if ($puntoventaId <= 0) {
            $puntoventaId = (int) (UsuarioPreferenciaFacturacionSupport::leer()['puntoventaremito_id'] ?? 0);
        }
        $puntoventa = $this->puntoventaRepository->find($puntoventaId);
        if (! $puntoventa) {
            return ['error' => 'Punto de venta de remito inexistente'];
        }

        UsuarioPreferenciaFacturacionSupport::guardar([
            'puntoventaremito_id' => $puntoventaId,
        ]);

        $numero = $this->ventaRepository->traeUltimoNumeroRemito('REM', 'R', $puntoventa->codigo);
        if ($numero === 'error') {
            return ['error' => \App\Support\Ventas\FacturacionAnitaGrabacionSupport::mensajeErrorNumeradorRemito(method_exists($this->ventaRepository, 'numeradorAnitaQuedoBloqueado') && $this->ventaRepository->numeradorAnitaQuedoBloqueado())];
        }

        $articulos_id = [];
        $skus = [];
        $numeroitems = [];
        $cantidades = [];
        $piezas = [];
        $cajas = [];
        $precios = [];
        $listaprecios_id = [];
        $incluyeimpuestos = [];
        $monedas_id = [];
        $descuentos = [];
        $lineasRemito = [];
        $totalCaja = $totalKilo = $totalPieza = $totalNeto = 0.0;
        $nItem = 0;

        foreach ($ids as $pedidoArticuloId) {
            $pa = $this->pedido_articuloRepository->find($pedidoArticuloId);
            if (! $pa || $pa->pedido_id != $pedido->id || ! PedidoEstadoErpSupport::esItemPendienteFacturable($pa->estado ?? null)) {
                continue;
            }
            if ((float) $pa->pesada <= 0) {
                continue;
            }
            $kilo = (float) $pa->pesada;

            $nItem++;
            $articulos_id[] = $pa->articulo_id;
            $skus[] = $pa->articulos->sku ?? '';
            $numeroitems[] = $nItem;
            $cantidades[] = $kilo;
            $piezas[] = $pa->pieza;
            $cajas[] = $pa->caja;
            $precios[] = $pa->precio;
            $listaprecios_id[] = $pa->listaprecio_id;
            $incluyeimpuestos[] = $pa->incluyeimpuesto;
            $monedas_id[] = $pa->moneda_id;
            $descuentos[] = $pa->descuento;

            $totalCaja += (float) $pa->caja;
            $totalPieza += (float) $pa->pieza;
            // Flete / ítems sin suma_kilos: van en el remito (importe) pero no en totalkilo.
            $totalKilo += ArticuloSumaKilosSupport::kilosSiSuma($pa->articulos ?? null, $kilo);
            $totalNeto += $kilo * (float) $pa->precio;

            $lineasRemito[] = [
                'articulo_id' => $pa->articulo_id,
                'unidadmedida_id' => $pa->unidadmedida_id,
                'cantidad' => $kilo,
                'pieza' => $pa->pieza,
                'caja' => $pa->caja,
                'preciosindescuento' => $pa->precio,
                'incluyeimpuesto' => $pa->incluyeimpuesto,
                'listaprecio_id' => $pa->listaprecio_id,
                'moneda_id' => $pa->moneda_id,
                'descuento' => $pa->descuento,
                'descuentoventa_id' => $pa->descuentoventa_id,
                'lote_id' => $pa->lote_id,
                'pedido_articulo_id' => $pa->id,
            ];
        }

        if ($lineasRemito === []) {
            return ['error' => self::ERROR_SIN_PESADA];
        }

        $leyendaRemito = trim((string) ($data['leyendafactura'] ?? $data['leyenda'] ?? ''));
        if ($leyendaRemito === '') {
            $leyendaRemito = trim((string) ($pedido->leyenda ?? ''));
        }

        DB::beginTransaction();
        try {
            $dummyVenta = (object) [
                'id' => null,
                'fecha' => $data['fecharemito'] ?? date('Y-m-d'),
                'cliente_id' => $pedido->cliente_id,
                'condicionventa_id' => $pedido->condicionventa_id,
                'vendedor_id' => $pedido->vendedor_id,
                'transporte_id' => $pedido->transporte_id,
                'cliente_entrega_id' => $pedido->cliente_entrega_id,
                'lugarentrega' => $pedido->lugarentrega,
                'leyenda' => $leyendaRemito !== '' ? $leyendaRemito : ' ',
                'descuento' => $pedido->descuento,
                'moneda_id' => $lineasRemito[0]['moneda_id'] ?? 1,
            ];

            $persist = $this->persistirDesdeFactura([
                'venta' => $dummyVenta,
                'pedido' => $pedido,
                'puntoventa_id' => $puntoventaId,
                'numero' => $numero,
                'items' => $lineasRemito,
                'origen' => 'pedido',
                'estadoremito' => 'Pendiente',
                'estado' => 'P',
                'venta_id' => null,
                'pedido_id' => $pedido->id,
                'leyenda' => $leyendaRemito !== '' ? $leyendaRemito : ' ',
                'sin_transaction' => true,
            ]);
            if (! empty($persist['error'])) {
                throw new \RuntimeException($persist['error']);
            }

            // Espejo Anita pendmae/pendmov vía movimiento stock (solo Bierzo admin/pedido).
            $stockData = [
                'tipotransaccion_stock_id' => $this->tipotransaccionStockRepository
                    ->findIdPorAbreviatura(config('facturacion.TIPO_REMITO')),
                'lote' => '',
                'articulos_id' => $articulos_id,
                'skus' => $skus,
                'combinaciones_id' => null,
                'modulos_id' => null,
                'items' => $numeroitems,
                'cantidades' => $cantidades,
                'piezas' => $piezas,
                'cajas' => $cajas,
                'precios' => $precios,
                'listasprecios_id' => $listaprecios_id,
                'incluyeimpuestos' => $incluyeimpuestos,
                'monedas_id' => $monedas_id,
                'descuentos' => $descuentos,
                'loteids' => null,
                'medidas' => [],
                'fecha' => $dummyVenta->fecha,
                'fechaentrega' => $pedido->fechaentrega ?? $dummyVenta->fecha,
                'deposito_id' => config('facturacion.DEPOSITO_VENTA_ID'),
                'loteimportacion_id' => null,
                'codigo' => $persist['codigo'],
                'letra' => 'R',
                'puntoventa' => $puntoventa->codigo,
                'numerocomprobante' => $numero,
                'item' => 0,
                'tipofactura' => 'PED',
                'letrafactura' => 'X',
                'sucursalfactura' => '1',
                'numerofactura' => $pedido->codigo,
                'cliente_id' => (int) $cliente->id,
                'codigocliente' => $cliente->codigo,
                'codigotransporte' => $pedido->transportes->codigo ?? 0,
                'codigovendedor' => $pedido->vendedores->codigo ?? 0,
                'codigozona' => $pedido->zonavtas->codigo ?? 0,
                'codigoprovincia' => $cliente->provincias->codigo ?? 0,
                'codigosubzona' => $cliente->subzonavtas->id ?? '0',
                'condicionventa_id' => $cliente->condicionventa_id ?? 0,
                'vendedor_id' => $pedido->vendedor_id,
                'lugarentrega' => $pedido->lugarentrega,
                'transporte_id' => $pedido->transporte_id,
                'codigocombinacion' => '',
                'pedido' => $pedido->codigo,
                'partida' => 0,
                'empresa' => $puntoventa->empresas->codigo ?? config('app.empresa'),
                'codigoabasto' => $cliente->abastos->codigo ?? 0,
                'totalseguro' => RemitoValorAseguradoSupport::desdeNeto($totalNeto),
                'totalneto' => $totalNeto,
                'totalcaja' => $totalCaja,
                'totalkilo' => $totalKilo,
                'totalpieza' => $totalPieza,
                'subzona' => $cliente->subzona_id ?? 0,
                'oblea' => '',
                'cantidadmodificada' => $totalKilo,
                'usuarioalta' => Auth::user()->name ?? Auth::user()->usuario ?? 'ERP',
                'omitir_stkmov_anita' => true,
                'omitir_validacion_saldo' => true,
            ];
            $this->movimientoStockService->guardaMovimientoStock($stockData, 'create');

            PedidoRemitoCierreSupport::marcarTrasRemitoDesdePedido(
                (int) $pedido->id,
                array_map('intval', $ids)
            );

            DB::commit();

            return $this->anexarImpresionRemitoDesdePedido($persist, $pedido->id, $data);
        } catch (\Exception $e) {
            DB::rollBack();

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Misma ruta que facturar: sesión de impresión y retorno al index de pedidos.
     *
     * @param  array<string, mixed>  $persist
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function anexarImpresionRemitoDesdePedido(array $persist, int $pedidoId, array $data): array
    {
        $remitoId = (int) ($persist['id'] ?? 0);
        if ($remitoId <= 0) {
            return $persist;
        }

        $retornoIndex = trim((string) ($data['retorno_index'] ?? ''));
        if ($retornoIndex === '') {
            $retornoIndex = PedidoListadoSupport::pathRetornoIndex();
        }

        if (! ComprobanteImpresionResolverSupport::dispararProcesoImpresionAlFacturar(0, $remitoId, $pedidoId)) {
            return $persist;
        }

        $autoEnviar = ComprobanteImpresionResolverSupport::enviarAutomaticoAlFacturar(0, $remitoId, $pedidoId);
        $url = ComprobanteImpresionSesionUrlSupport::postFacturacion(
            0,
            $remitoId,
            $pedidoId,
            $retornoIndex,
            $autoEnviar
        );
        if ($url !== null && $url !== '') {
            $persist['impresion_url'] = $url;
        }

        return $persist;
    }

    /**
     * F5 remito Z: kilos de hoy en Villafranca desde el ERP (venta/venta_emision).
     * FAC y ND suman, NC resta. No lee Anita.
     */
    public function asignarKilosVillafranca(int $transporteId, float $porcentaje, int $clienteId = 0): array
    {
        if ($transporteId <= 0) {
            return ['error' => 'Reparto inválido'];
        }
        if ($porcentaje < 0 || $porcentaje > 100) {
            return ['error' => 'Porcentaje inválido'];
        }

        $transporte = Transporte::query()->find($transporteId);
        $codigoReparto = (int) ($transporte->codigo ?? 0);
        if (! $transporte || $codigoReparto <= 0) {
            return ['error' => 'Reparto sin código'];
        }

        $leido = RemitoKilosVillafrancaSupport::agregarKilosDelDia($transporteId);
        if (! ($leido['ok'] ?? false)) {
            return ['error' => (string) ($leido['error'] ?? 'No se pudieron leer los kilos de Villafranca')];
        }

        $clienteIdOpcional = $clienteId > 0 ? $clienteId : null;
        $fechaKilos = $leido['fecha'] ?? null;
        $listaCabecera = ArticuloListaprecioLineaVentasSupport::resolverListaCabecera($clienteIdOpcional);

        $articulos = $this->resolverArticulosPorSku(
            array_map(static fn (array $row): string => (string) $row['sku'], $leido['items'])
        );

        $items = [];
        $omitidos = [];
        foreach ($leido['items'] as $row) {
            $sku = (string) $row['sku'];
            $articulo = $articulos[$sku] ?? $articulos[strtolower($sku)] ?? null;
            if ($articulo === null) {
                $omitidos[] = $sku;

                continue;
            }
            $articuloId = (int) $articulo->id;
            $listaprecioId = ArticuloListaprecioLineaVentasSupport::resolverFallback(
                $articuloId,
                $clienteIdOpcional,
                $fechaKilos
            );
            if ($listaprecioId <= 0) {
                $listaprecioId = $listaCabecera;
            }
            $items[] = [
                'articulo_id' => $articuloId,
                'sku' => (string) ($articulo->sku ?? $sku),
                'descripcion' => (string) ($articulo->descripcion ?? $row['descripcion'] ?? ''),
                'kilo' => (float) $row['kilo'],
                'pieza' => (float) ($row['pieza'] ?? 0),
                'caja' => (float) ($row['caja'] ?? 0),
                'precio' => (float) ($row['precio'] ?? 0),
                'incluyeimpuesto' => $row['incluyeimpuesto'] ?? 'N',
                'moneda_id' => 1,
                'listaprecio_id' => $listaprecioId > 0 ? $listaprecioId : null,
                'descuento' => 0.0,
                'unidadmedida_id' => $articulo->unidadmedida_id ?? null,
            ];
        }

        if ($items === []) {
            $detalle = $omitidos !== []
                ? 'Ningún SKU de Villafranca existe en el ERP ('.implode(', ', $omitidos).')'
                : 'Sin kilos resultantes';

            return ['error' => $detalle];
        }

        $kilosBase = round(array_sum(array_map(
            static fn (array $row): float => (float) ($row['kilo'] ?? 0),
            $items
        )), 1);
        $piezasBase = round(array_sum(array_map(
            static fn (array $row): float => (float) ($row['pieza'] ?? 0),
            $items
        )), 1);

        $items = RemitoKilosVillafrancaSupport::aplicarPorcentaje($items, $porcentaje);
        if ($items === []) {
            return ['error' => 'Sin kilos resultantes tras aplicar el porcentaje'];
        }

        $kilosAsignados = round(array_sum(array_map(
            static fn (array $row): float => (float) ($row['kilo'] ?? 0),
            $items
        )), 1);
        $piezasAsignadas = round(array_sum(array_map(
            static fn (array $row): float => (float) ($row['pieza'] ?? 0),
            $items
        )), 1);

        usort($items, static function ($a, $b) {
            return strcmp((string) $a['sku'], (string) $b['sku']);
        });

        return [
            'transporte_id' => $transporteId,
            'transporte_codigo' => (string) ($transporte->codigo ?? ''),
            'transporte_nombre' => (string) ($transporte->nombre ?? ''),
            'porcentaje' => $porcentaje,
            'fecha' => $leido['fecha'],
            'origen' => RemitoZSupport::ORIGEN,
            'fuente' => 'erp_venta_villafranca',
            'comprobantes' => (int) ($leido['comprobantes'] ?? 0),
            'kilos_base' => $kilosBase,
            'piezas_base' => $piezasBase,
            'kilos_asignados' => $kilosAsignados,
            'piezas_asignadas' => $piezasAsignadas,
            'omitidos' => $omitidos,
            'items' => $items,
        ];
    }

    /**
     * Completa listaprecio_id vacío en líneas (F5 u otros precargados) antes de validar.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function completarListapreciosLineasRemito(array $data): array
    {
        $articuloIds = $data['articulo_ids'] ?? null;
        if (! is_array($articuloIds) || $articuloIds === []) {
            return $data;
        }

        $listas = is_array($data['listasprecios_id'] ?? null) ? $data['listasprecios_id'] : [];
        $clienteId = (int) ($data['cliente_id'] ?? 0);
        $clienteIdOpcional = $clienteId > 0 ? $clienteId : null;
        $fecha = $data['fecha'] ?? null;
        $listaCabecera = null;
        $cambio = false;

        foreach ($articuloIds as $i => $articuloId) {
            $articuloId = (int) $articuloId;
            if ($articuloId <= 0) {
                continue;
            }
            $listaActual = $listas[$i] ?? null;
            if (ArticuloListaprecioLineaVentasSupport::listaprecioIdValido($listaActual)) {
                continue;
            }
            $listaId = ArticuloListaprecioLineaVentasSupport::resolverFallback(
                $articuloId,
                $clienteIdOpcional,
                $fecha
            );
            if ($listaId <= 0) {
                if ($listaCabecera === null) {
                    $listaCabecera = ArticuloListaprecioLineaVentasSupport::resolverListaCabecera($clienteIdOpcional);
                }
                $listaId = $listaCabecera;
            }
            if ($listaId > 0) {
                $listas[$i] = $listaId;
                $cambio = true;
            }
        }

        if ($cambio) {
            $data['listasprecios_id'] = $listas;
        }

        return $data;
    }

    /**
     * @param  list<string>  $skus
     * @return array<string, Articulo>
     */
    private function resolverArticulosPorSku(array $skus): array
    {
        $skus = array_values(array_unique(array_filter(array_map('strval', $skus))));
        if ($skus === []) {
            return [];
        }

        $variantes = [];
        foreach ($skus as $sku) {
            $variantes[] = $sku;
            $padded = str_pad($sku, 13, '0', STR_PAD_LEFT);
            if ($padded !== $sku) {
                $variantes[] = $padded;
            }
        }

        $encontrados = Articulo::query()
            ->whereIn('sku', $variantes)
            ->get(['id', 'sku', 'descripcion', 'unidadmedida_id']);

        $porSku = [];
        foreach ($encontrados as $articulo) {
            $sku = (string) $articulo->sku;
            $porSku[$sku] = $articulo;
            $porSku[RemitoKilosVillafrancaSupport::normalizarSku($sku)] = $articulo;
        }

        return $porSku;
    }

    /**
     * @return array{error: string}|null
     */
    private function errorSiVentaNoAdmiteRemito(mixed $venta, int $ventaIdFallback = 0): ?array
    {
        $tipoId = 0;
        if (is_object($venta)) {
            $tipoId = (int) ($venta->tipotransaccion_id ?? 0);
        }
        if ($tipoId <= 0 && $ventaIdFallback > 0) {
            $ventaErp = $this->ventaRepository->find($ventaIdFallback);
            $tipoId = (int) ($ventaErp?->tipotransaccion_id ?? 0);
        }
        if ($tipoId <= 0) {
            return null;
        }

        $tipo = Tipotransaccion::query()->find($tipoId);
        if ($tipo && ! $tipo->correspondeRemito()) {
            return ['error' => 'El remito solo se genera con factura (FAC / FCE / FAF).'];
        }

        return null;
    }

    public function marcarFacturado(int $remitoId, int $ventaId): void
    {
        $errorTipo = $this->errorSiVentaNoAdmiteRemito(null, $ventaId);
        if ($errorTipo !== null) {
            throw new \RuntimeException($errorTipo['error']);
        }

        $this->remitoRepository->update([
            'estadoremito' => \App\Support\Ventas\RemitoEstadosSupport::ESTADOREMITO_FACTURADO,
            'estado' => 'F',
            'venta_id' => $ventaId,
        ], $remitoId);

        foreach ($this->remito_articuloRepository->findPorRemitoId($remitoId) as $linea) {
            $this->remito_articuloRepository->update([
                'estado' => \App\Support\Ventas\RemitoEstadosSupport::LINEA_FACTURADA,
            ], $linea->id);
        }

        $this->ventaRepository->update(['remito_id' => $remitoId], $ventaId);
    }
}
