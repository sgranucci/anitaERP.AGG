<?php
namespace App\Services\Stock;

use App\Repositories\Stock\ArticuloRepositoryInterface;
use App\Repositories\Stock\MovimientoStockRepositoryInterface;
use App\Services\Stock\Articulo_MovimientoService;
use App\Services\Stock\Surmar\MovimientoStockSurmarEtiquetaService;
use App\Repositories\Stock\Tipotransaccion_StockRepositoryInterface;
use App\Repositories\Ventas\PedidoRepositoryInterface;
use App\Repositories\Ventas\Pedido_ArticuloRepositoryInterface;
use App\Models\Stock\Depmae;
use App\Models\Stock\Talle;
use App\Models\Stock\MovimientoStock;
use App\Models\Stock\Tipotransaccion_Stock;
use App\Models\Ventas\Ordentrabajo;
use App\Support\Contable\PeriodoContableCierreSupport;
use App\Support\Ventas\FacturacionAnitaGrabacionSupport;
use App\Repositories\Stock\Articulo_Saldo_DepositoRepositoryInterface;
use App\Support\Stock\ArticuloEmpresaAsignacionSupport;
use App\Support\Stock\DepmaeControlStockSupport;
use App\Support\Stock\ArticuloPrecioMovimientoStockSupport;
use App\Support\Stock\AltaNpuMovimientoStockSupport;
use App\Support\Stock\BajaNpuMovimientoStockSupport;
use App\Support\Stock\MovimientoStockCambioDepositoSupport;
use App\Support\Stock\MovimientoStockCanjeSupport;
use App\Support\Stock\MovimientoStockConsumoOtAvisoSupport;
use App\Support\Stock\MovimientoStockColorTalleExclusividadSupport;
use App\Support\Stock\LoteStockCorrelativoFerliSupport;
use App\Support\Stock\MovimientoStockFerliSupport;
use App\Support\Stock\MovimientoStockLoteNumeracionSupport;
use App\Support\Stock\MovimientoStockSalidaSaldoSupport;
use App\Support\Stock\RecuentoBloqueoSalidaDepositoSupport;
use App\Support\Stock\ReporteStockOtSituacionSupport;
use App\Support\Stock\TransferenciaMercaderiaDetalleFerliSupport;
use App\Support\Ventas\PedidoPickingFerliSupport;
use App\Support\Stock\TransferenciaMercaderiaSignoSupport;
use Auth;
use DB;
use Illuminate\Support\Facades\Log;

class MovimientoStockService 
{
	protected $movimientostockRepository;
	protected $tipotransaccionStockRepository;
	protected $articulo_movimientoService;
	protected $articuloRepository;
	protected $pedidoRepository;
	protected $pedido_articuloRepository;

    public function __construct(
        MovimientoStockRepositoryInterface $movimientostockrepository,
        ArticuloRepositoryInterface $articulorepository,
        Articulo_MovimientoService $articulo_movimientoservice,
        Tipotransaccion_StockRepositoryInterface $tipotransaccionstockrepository,
        PedidoRepositoryInterface $pedidoRepository,
        Pedido_ArticuloRepositoryInterface $pedido_articuloRepository,
        private MovimientoStockAsientoService $asientoService,
        private Articulo_Saldo_DepositoRepositoryInterface $saldoDepositoRepository,
    ) {
        $this->movimientostockRepository = $movimientostockrepository;
		$this->articuloRepository = $articulorepository;
		$this->articulo_movimientoService = $articulo_movimientoservice;
		$this->tipotransaccionStockRepository = $tipotransaccionstockrepository;
		$this->pedidoRepository = $pedidoRepository;
		$this->pedido_articuloRepository = $pedido_articuloRepository;
    }

	public function estadoEnum()
	{
		return $this->movimientostockRepository->estadoEnum(); 
	}

	public function all()
	{
        return $this->movimientostockRepository->leeMovimientoStock(
            \App\Support\Stock\MovimientoStockListadoFiltros::filtrosVacios(),
            false
        );
	}

	public function leeMovimientoStockListado($filtros, bool $paginar = false)
	{
        return $this->movimientostockRepository->leeMovimientoStock($filtros, $paginar);
	}

	public function leeMovimientoStock($id)
	{
        $movimientostock = $this->movimientostockRepository->find($id);

        if (! \App\Support\Stock\MovimientoStockVisibilidadSupport::movimientoAccesible($movimientostock)) {
            throw new \Illuminate\Database\Eloquent\ModelNotFoundException('Movimiento de stock no encontrado');
        }

		return $movimientostock;
	}

	public function guardaMovimientoStock($data, $funcion, $id = null)
	{
	  	ini_set('memory_limit', '512M');

		$estadoEnum = Self::estadoEnum();
		$data['estado'] = array_search('Activa', $estadoEnum);
		$data['usuario_id'] = Auth::user()->id;
		$data['descuentointegrado'] = ' ';

		if (!array_key_exists('leyenda',$data))
			$data['leyenda'] = ' ';

		$movimientostock_id = null;
		$destinoActualizado = false;
		$asientoIdNuevo = null;
		$ctamovNuevo = null;
		$ctamovSincronizadoEnEdicion = false;
		$movimientoIdCtamovResync = null;
		$hijasApSnapshot = [];

		DB::beginTransaction();
		try 
		{
			$this->assertPeriodoContableStock($data);

			$tipotransaccionStockId = $this->resolveTipotransaccionStockId($data);
			$data['tipotransaccion_stock_id'] = $tipotransaccionStockId;

			$tipotransaccion = $this->tipotransaccionStockRepository->find($tipotransaccionStockId);

			if (!$tipotransaccion)
				throw new \Exception('No puede leer tipo de transacción de stock');

			BajaNpuMovimientoStockSupport::validarAntesDeGrabar($data, $tipotransaccion);
			BajaNpuMovimientoStockSupport::normalizarLineasParaGrabar($data, $tipotransaccion);
			AltaNpuMovimientoStockSupport::validarAntesDeGrabar($data, $tipotransaccion);
			AltaNpuMovimientoStockSupport::normalizarLineasParaGrabar($data, $tipotransaccion);

			if (MovimientoStockCanjeSupport::esTipoCanje($tipotransaccion)) {
				$data = MovimientoStockCanjeSupport::normalizarPayloadFormulario($data, $tipotransaccion);
				$checkCanje = MovimientoStockCanjeSupport::validarLineas($data);
				if (! $checkCanje['ok']) {
					throw new \Exception((string) $checkCanje['mensaje']);
				}
			}

			if ($funcion === 'update' && $id) {
				$signoPata = TransferenciaMercaderiaSignoSupport::signoCantidadDeMovimientoVinculado((int) $id);
				if ($signoPata !== null) {
					$data['signo_cantidad'] = $signoPata;
				}
				// Compensatorio de una reversión: lleva el signo opuesto a su tipo.
				// Sin esto, editarlo convierte la devolución en otro egreso (o ingreso).
				$esCompensatorio = (int) (MovimientoStock::query()->whereKey((int) $id)->value('movimientostock_origen_id') ?? 0) > 0;
				if ($signoPata === null && $esCompensatorio) {
					$data['signo_cantidad'] = ($tipotransaccion->signo ?? 'S') === 'S' ? 'R' : 'S';
				}
			}

			$signoCantidadMovimiento = $data['signo_cantidad'] ?? $tipotransaccion->signo;
			$esCanje = MovimientoStockCanjeSupport::esTipoCanje($tipotransaccion);
			$signoParaBloqueoRecuento = $esCanje
				&& MovimientoStockCanjeSupport::tieneLineasSalida(array_values((array) ($data['cantidades'] ?? [])))
				? 'R'
				: (is_string($signoCantidadMovimiento)
					? $signoCantidadMovimiento
					: (string) ($tipotransaccion->signo ?? ''));

			if (empty($data['omitir_validacion_recuento_abierto'])) {
				RecuentoBloqueoSalidaDepositoSupport::assertSalidaPermitida(
					(int) ($data['deposito_id'] ?? 0),
					isset($data['fecha']) ? (string) $data['fecha'] : null,
					$signoParaBloqueoRecuento,
				);
			}

			$existente = null;
			if ($funcion === 'update' && $id) {
				$existente = $this->leeMovimientoStock($id);
			}

			if (! $this->omitirAsientoContable($data)) {
				$this->asientoService->assertCuadreAntesDeGrabar($data, $tipotransaccion, $existente);
			}

			// Se captura antes de numerar: el alta reemplaza «LOTE DE ALTA» por último id + 500001
			// y ese número nuevo no es un lote/OT que ya tenga saldo.
			$loteIngresado = $data['lote'] ?? null;
			$loteIngresadoEsAlta = $this->loteDocumentoEsAlta($loteIngresado);
			// True solo si el número que se graba se acaba de inventar. Si en una edición
			// se conserva el lote ya guardado, el bucket de ese lote sí se controla.
			// La TRA numera antes de llegar acá (TR-00001215): ese lote no es stock.
			$omitirBucketLoteAlta = $loteIngresadoEsAlta || $this->loteTransferenciaEsNumeracionNueva($data);

			if ($funcion == 'create')
			{
				// Si no existe el codigo numera secuencial
				$ultimoMovimiento = null;
				if (!isset($data['codigo']))
				{
					$ultimoMovimiento = $this->movimientostockRepository->latest('id');

					$id = 0;
					if ($ultimoMovimiento)
						$id = $ultimoMovimiento->id;

					$data['codigo'] = $id + 1;
				}

				// Vacío, null o «LOTE DE ALTA»: articulo_movimiento.lote es NOT NULL.
				// El compare suelto `== 'LOTE DE ALTA'` no toma el null (el form lo manda vacío).
				if ($loteIngresadoEsAlta) {
					$this->asignarNumeroLoteAlta($data, $ultimoMovimiento);
				}

				// Guarda maestro de movimientostocks 
				$movimientostock = $this->movimientostockRepository->create($data);

				// Guarda remito en pendmae Anita. Apagado en pruebas de facturación El Bierzo.
				if (strtoupper(config('app.empresa') == 'EL BIERZO') && substr($data['codigo'],0,3) == 'REM'
					&& FacturacionAnitaGrabacionSupport::habilitada())
				{
					$this->pedidoRepository->guardarPedidoEnAnita($data);
				}
			}
			else
			{
				// Actualiza maestro de movimientostocks
				$movimientostock = $this->movimientostockRepository->update($data, $id);
			}

			// Guarda items
			if ($movimientostock)
			{
				$movimientostock_id = ($funcion == 'update' ? $id : $movimientostock->id);

				if ($funcion === 'update' && $this->loteDocumentoEsAlta($data['lote'] ?? null)) {
					$lotePrevio = \App\Models\Stock\Articulo_Movimiento::query()
						->where('movimientostock_id', (int) $movimientostock_id)
						->orderBy('id')
						->value('lote');
					if ($lotePrevio !== null && ! $this->loteDocumentoEsAlta($lotePrevio)) {
						$data['lote'] = $lotePrevio;
						$omitirBucketLoteAlta = false;
					} else {
						$this->asignarNumeroLoteAlta($data);
					}
				}

				// Borra los registros de movimientos antes de grabar nuevamente
				$curvasNumeracionAntes = [];
				if ($funcion == 'update')
				{
					if (MovimientoStockFerliSupport::esCalzadosFerli()) {
						$bloqueoDeposito = MovimientoStockCambioDepositoSupport::mensajeSiCambiaDeposito(
							(int) $movimientostock_id,
							(int) ($data['deposito_id'] ?? 0)
						);
						if ($bloqueoDeposito !== null) {
							throw new \Exception($bloqueoDeposito);
						}
						$curvasNumeracionAntes = MovimientoStockLoteNumeracionSupport::leerCurvasMovimiento((int) $movimientostock_id);
					}
					// Surmar: revertir piqueo antes de borrar líneas AM.
					// En AP se conservan las hijas (mismos IDs) si la emisión no cambió,
					// aunque alguna ya se haya usado en otro movimiento.
					$surmarEtiquetas = app(MovimientoStockSurmarEtiquetaService::class);
					$abrevSurmar = strtoupper(trim((string) ($tipotransaccion->abreviatura ?? '')));
					if ($abrevSurmar === 'AP') {
						$hijasApSnapshot = $surmarEtiquetas->prepararEdicionAp(
							(int) $movimientostock_id,
							$tipotransaccion,
							$data
						);
					} else {
						$surmarEtiquetas->revertirEtiquetasPorMovimientos([(int) $movimientostock_id]);
					}
					$this->articulo_movimientoService->deletePorMovimientoStockId($movimientostock_id);
				}
				$articulos = $this->normalizarArrayLineasFormulario($data['articulos_id'] ?? []);
				$skus = [];
				if (isset($data['skus']))
					$skus = $this->normalizarArrayLineasFormulario($data['skus']);
				$combinaciones = $this->normalizarArrayLineasFormulario($data['combinaciones_id'] ?? []);
				$modulos = $this->normalizarArrayLineasFormulario($data['modulos_id'] ?? []);
				$numeroitems = $data['items'] ?? count($articulos);
				$cantidades = $this->normalizarArrayLineasFormulario($data['cantidades'] ?? []);
				$cajas = $this->normalizarArrayLineasFormulario($data['cajas'] ?? array_fill(0, count($articulos), 0));
				$piezas = $this->normalizarArrayLineasFormulario($data['piezas'] ?? array_fill(0, count($articulos), 0));
				$precios = $this->normalizarArrayLineasFormulario($data['precios'] ?? []);
				$listaprecios = $this->normalizarArrayLineasFormulario($data['listasprecios_id'] ?? []);
				$incluyeimpuestos = $this->normalizarArrayLineasFormulario($data['incluyeimpuestos'] ?? []);
				$monedas = $this->normalizarArrayLineasFormulario($data['monedas_id'] ?? []);
				$descuentos = $this->normalizarArrayLineasFormulario($data['descuentos'] ?? []);
				$loteids = $this->normalizarArrayLineasFormulario($data['loteids'] ?? []);
				$medidas = $this->normalizarArrayLineasFormulario($data['medidas'] ?? []);
				$numeropartes = $this->normalizarArrayLineasFormulario($data['numeropartes'] ?? []);
				$colores = $this->normalizarArrayLineasFormulario($data['colores_id'] ?? []);
				$talles = $this->normalizarArrayLineasFormulario($data['talles_id'] ?? []);
				$sentidos = $this->normalizarArrayLineasFormulario($data['sentidos'] ?? []);
				$fechaPrecio = ! empty($data['fecha']) ? \Carbon\Carbon::parse($data['fecha']) : \Carbon\Carbon::today();

				// Ferli: si hay JSON de medidas, la suma de pares alinea cantidades[] (evita desfase vs talles).
				if (MovimientoStockFerliSupport::esCalzadosFerli()) {
					foreach ($articulos as $iLinea => $_art) {
						$sumaMed = TransferenciaMercaderiaDetalleFerliSupport::sumaCantidadDesdeMedidas($medidas[$iLinea] ?? '');
						if ($sumaMed <= 0.000001) {
							continue;
						}
						$signoCant = (float) ($cantidades[$iLinea] ?? 0);
						$cantidades[$iLinea] = $signoCant < 0 ? -abs($sumaMed) : abs($sumaMed);
					}
				}

				$ordentrabajoIdConsumo = null;
				$aplicarOtEnEgresos = false;
				$esCanjeDoc = MovimientoStockCanjeSupport::esTipoCanje($tipotransaccion);
				if (
					MovimientoStockFerliSupport::esCalzadosFerli()
					&& array_key_exists('aplicar_consumo_ot', $data)
					&& MovimientoStockConsumoOtAvisoSupport::esDocumentoEgreso(
						$tipotransaccion,
						is_string($signoCantidadMovimiento) ? $signoCantidadMovimiento : null
					)
				) {
					$loteAviso = trim((string) ($data['lote_consulta_ot'] ?? ''));
					if ($loteAviso === '') {
						// El número recién asignado al alta no es el lote que escribió el operador.
						$loteAviso = $omitirBucketLoteAlta ? '' : trim((string) ($data['lote'] ?? ''));
					}
					$avisoOt = MovimientoStockConsumoOtAvisoSupport::avisoSiLoteEsOtConStock(
						$loteAviso,
						(int) ($data['deposito_id'] ?? 0),
						MovimientoStockConsumoOtAvisoSupport::lineasDesdePayload(
							$articulos,
							$combinaciones,
							$cantidades,
							$medidas,
							$sentidos,
							$esCanjeDoc
						),
						$funcion === 'update' ? (int) $movimientostock_id : null
					);
					if ($avisoOt !== null) {
						$confirmado = filter_var($data['aplicar_consumo_ot'] ?? false, FILTER_VALIDATE_BOOLEAN);
						if (! $confirmado || (int) ($avisoOt['ordentrabajo_id'] ?? 0) <= 0) {
							throw new \Exception((string) $avisoOt['mensaje_bloqueo']);
						}
						$ordentrabajoIdConsumo = (int) $avisoOt['ordentrabajo_id'];
						$aplicarOtEnEgresos = true;
					}
				}

				if (! MovimientoStockFerliSupport::esCalzadosFerli()) {
					MovimientoStockColorTalleExclusividadSupport::validarLineas($articulos, $colores, $talles);
				}

				if (
					empty($data['omitir_validacion_saldo'])
					&& MovimientoStockSalidaSaldoSupport::esSignoRestaStock(
						is_string($signoCantidadMovimiento) ? $signoCantidadMovimiento : null
					)
					&& ! $esCanje
				) {
					MovimientoStockSalidaSaldoSupport::validarDesdeLineasFormulario(
						(int) ($data['deposito_id'] ?? 0),
						$articulos,
						$cantidades,
						$this->saldoDepositoRepository,
						$colores,
						$talles,
					);
				}

				if (empty($data['omitir_validacion_saldo']) && $esCanje) {
					[$artsSal, $cantsSal, $colsSal, $tallsSal] = MovimientoStockCanjeSupport::lineasSalidaParaSaldo(
						$articulos,
						$cantidades,
						$colores,
						$talles,
					);
					if ($artsSal !== []) {
						MovimientoStockSalidaSaldoSupport::validarDesdeLineasFormulario(
							(int) ($data['deposito_id'] ?? 0),
							$artsSal,
							$cantsSal,
							$this->saldoDepositoRepository,
							$colsSal,
							$tallsSal,
						);
					}
				}

				// «LOTE DE ALTA» numera un lote nuevo. Pedirle saldo a ese número
				// rechaza el egreso (ej. 504275 = id 4274 + 500001) aunque el depósito tenga pares.
				$validarBucketLoteOt = ! ($omitirBucketLoteAlta && ! $aplicarOtEnEgresos);
				if (
					empty($data['omitir_validacion_saldo'])
					&& $validarBucketLoteOt
					&& MovimientoStockFerliSupport::esCalzadosFerli()
					&& MovimientoStockConsumoOtAvisoSupport::esDocumentoEgreso(
						$tipotransaccion,
						is_string($signoCantidadMovimiento) ? $signoCantidadMovimiento : null
					)
				) {
					$this->validarSaldoLoteOtFerli(
						$data,
						$articulos,
						$combinaciones,
						$cantidades,
						$medidas,
						$sentidos,
						$tipotransaccion,
						is_string($signoCantidadMovimiento) ? $signoCantidadMovimiento : null,
						$aplicarOtEnEgresos,
						(int) ($ordentrabajoIdConsumo ?? 0)
					);
				}

				// Graba items. El precio vacío se resuelve una sola vez para todos los renglones.
				// En Ferli esa resolución no consulta Anita.
				$pidePrecio = (bool) ($tipotransaccion->pide_precio ?? false);
				$forzarUltimaCompra = (bool) ($tipotransaccion->baja_npu ?? false)
					|| (bool) ($tipotransaccion->alta_npu ?? false);
				$preciosResueltos = [];
				if (! $pidePrecio) {
					$idsPrecio = [];
					foreach ($articulos as $iPrecio => $artIdPrecio) {
						$precioForm = (float) str_replace(',', '', (string) ($precios[$iPrecio] ?? 0));
						if (($precioForm <= 0 || $forzarUltimaCompra) && (int) $artIdPrecio > 0) {
							$idsPrecio[] = (int) $artIdPrecio;
						}
					}
					if ($idsPrecio !== []) {
						$preciosResueltos = ArticuloPrecioMovimientoStockSupport::resolverParaArticulos(
							$idsPrecio,
							$tipotransaccion,
							$fechaPrecio
						);
					}
				}

				$dataArticuloMovimiento = [];
				for ($i = 0; $i < count($articulos); $i++)
				{
					$articuloId = (int) ($articulos[$i] ?? 0);
					$cantidadLinea = (float) ($cantidades[$i] ?? 0);
					if ($articuloId <= 0 && abs($cantidadLinea) < 1e-9) {
						continue;
					}

					$articulo = $articuloId > 0 ? $this->articuloRepository->find($articuloId) : null;

					$codigoCategoria = ''; $sku = '';
					if ($articulo)
					{
						$sku = $articulo->sku;
						$codigoCategoria = optional($articulo->categorias)->codigo ?? '';
					}
					$combinacion = null;
					if (isset($combinaciones[$i]))
						$combinacion = $combinaciones[$i];
					$modulo = null;
					if (isset($modulos[$i]))
						$modulo = $modulos[$i];

					$precioLinea = (float) str_replace(',', '', (string) ($precios[$i] ?? 0));
					// Con pide_precio el operador debe cargarlo; no completar en silencio.
					if (! $pidePrecio && ($precioLinea <= 0 || $forzarUltimaCompra) && (int) $articulos[$i] > 0) {
						$datoPrecio = $preciosResueltos[(int) $articulos[$i]] ?? [
							'precio' => 0,
							'listaprecio_id' => null,
							'moneda_id' => null,
							'incluyeimpuesto' => null,
						];
						$precioLinea = (float) ($datoPrecio['precio'] ?? 0);
						if (empty($listaprecios[$i]) && ! empty($datoPrecio['listaprecio_id'])) {
							$listaprecios[$i] = $datoPrecio['listaprecio_id'];
						}
						if (empty($monedas[$i]) && ! empty($datoPrecio['moneda_id'])) {
							$monedas[$i] = $datoPrecio['moneda_id'];
						}
						if (($incluyeimpuestos[$i] ?? '') === '' && $datoPrecio['incluyeimpuesto'] !== null) {
							$incluyeimpuestos[$i] = $datoPrecio['incluyeimpuesto'];
						}
					}

					$esLineaEgreso = MovimientoStockConsumoOtAvisoSupport::lineaEsEgreso(
						$tipotransaccion,
						is_string($signoCantidadMovimiento) ? $signoCantidadMovimiento : null,
						(float) ($cantidades[$i] ?? 0),
						(string) ($sentidos[$i] ?? '')
					);
					$loteLinea = $data['lote'] ?? null;
					if ($this->loteDocumentoEsAlta($loteLinea)) {
						throw new \Exception('No se puede grabar el movimiento: falta el lote de stock.');
					}
					$otLinea = null;
					if ($aplicarOtEnEgresos && $esLineaEgreso) {
						$loteLinea = 0;
						$otLinea = $ordentrabajoIdConsumo;
					}

					$dataArticuloMovimiento = [
						'fecha' => $data['fecha'],
						'fechajornada' => $data['fecha'],
						'signo_cantidad' => $signoCantidadMovimiento,
						'tipotransaccion_stock_id' => $tipotransaccionStockId,
						'movimientostock_id' => $movimientostock_id,
						'deposito_id' => ! empty($data['deposito_id']) ? $data['deposito_id'] : null,
						'bien_uso_id' => ! empty($data['bien_uso_id']) ? (int) $data['bien_uso_id'] : null,
						'venta_id' => null,
						'pedido_combinacion_id' => null,
						'ordentrabajo_id' => $otLinea,
						'lote' => $loteLinea,
						'articulo_id' => $articulos[$i],
						'color_id' => (($c = (int) ($colores[$i] ?? 0)) > 0) ? $c : null,
						'talle_id' => (($t = (int) ($talles[$i] ?? 0)) > 0) ? $t : null,
						'numeroparte' => ($np = trim((string) ($numeropartes[$i] ?? ''))) !== '' ? $np : null,
						'sku' => $sku,
						'combinacion_id' => $combinacion,
						'modulo_id' => $modulo,
						'concepto' => $tipotransaccion->nombre,
						'cantidad' => $cantidades[$i],
						'caja' => $cajas[$i],
						'pieza' => $piezas[$i],
						'precio' => $precioLinea,
						'costo' => ArticuloPrecioMovimientoStockSupport::usaPrecioVenta($tipotransaccion)
							? 0
							: $precioLinea,
						'descuento' => $descuentos[$i],
						'descuentopie' => 0,
						'descuentointegrado' => null,
						'moneda_id' => $monedas[$i],
						'incluyeimpuesto' => $incluyeimpuestos[$i],
						'listaprecio_id' => $listaprecios[$i],
						'loteimportacion_id' => $data['loteimportacion_id'],
						'categoria' => $codigoCategoria,
						'codigo' => $data['codigo'],
						'letra' => $data['letra'] ?? '',
						'puntoventa' => $data['puntoventa'] ?? '',
						'numerocomprobante' => $data['numerocomprobante'] ?? '',
						'item' => $i,
						'codigocliente' => $data['codigocliente'] ?? '',
						'codigotransporte' => $data['codigotransporte'] ?? '',
						'codigovendedor' => $data['codigovendedor'] ?? '',
						'codigozonavta' => $data['codigozona'] ?? '',
						'codigoprovincia' => $data['codigoprovincia'] ?? '',
						'codigosubzona' => '',
						'codigocombinacion' => '',
						'pedido' => $data['pedido'] ?? '',
						'partida' => 0,
						'empresa' => $data['empresa'] ?? config('app.empresa'),
					];
					if ($esCanje) {
						$dataArticuloMovimiento['cantidad_ya_firmada'] = true;
					}
					$dataTalle = [];
					$medidasJson = trim((string) ($medidas[$i] ?? ''));
					if ($medidasJson !== '') {
						$jtalles = json_decode($medidasJson);
						if (is_array($jtalles)) {
							$factorSignoTalle = $esCanje
								? ((float) ($cantidades[$i] ?? 0) < 0 ? -1 : 1)
								: ($signoCantidadMovimiento == 'S' ? 1 : -1);
							foreach ($jtalles as $medida) {
								$dataTalle[] = [
									'id' => null,
									'talle_id' => $medida->talle_id,
									'cantidad' => abs((float) $medida->cantidad) * $factorSignoTalle,
									'precio' => $precioLinea,
									// Ya firmada con signo_cantidad (el tipo puede ser el opuesto en una reversión).
									'cantidad_ya_firmada' => true,
								];
							}
						}
					}
					if (MovimientoStockFerliSupport::esCalzadosFerli() && (int) $combinacion > 0) {
						$errorTalles = MovimientoStockFerliSupport::errorSiTallesNoSumanCantidad(
							$i + 1,
							(float) ($cantidades[$i] ?? 0),
							array_column($dataTalle, 'cantidad')
						);
						if ($errorTalles !== null) {
							throw new \Exception($errorTalles);
						}
					}
					
					$articulo_movimiento = $this->articulo_movimientoService->
									guardaArticuloMovimiento('create',
									$dataArticuloMovimiento, $dataTalle);

					$empresaIdArticulo = (int) ($data['empresa_id'] ?? 0);
					if ($empresaIdArticulo <= 0 && ! empty($data['deposito_id'])) {
						$empresaIdArticulo = (int) (Depmae::query()->whereKey((int) $data['deposito_id'])->value('empresa_id') ?? 0);
					}
					if ($empresaIdArticulo > 0) {
						ArticuloEmpresaAsignacionSupport::asignarSiVacia((int) $articulos[$i], $empresaIdArticulo);
					}

					// Guarda remito en pendmae Anita
					//if (strtoupper(config('app.empresa') == 'EL BIERZO') && substr($data['codigo'],0,3) == 'REM')
					//{
				//		$this->pedido_articuloRepository->guardarPedidoEnAnita($dataArticuloMovimiento,
				//					$articulos[$i], 0, $i,
	  			//					0, $cantidades[$i], $precios[$i], $listaprecios[$i], $incluyeimpuestos[$i], 
	  			//					$monedas[$i], $descuentos[$i], '', $data['leyendafactura'], 'create');
				//	}									
				}

				if ($funcion == 'update' && ($curvasNumeracionAntes ?? []) !== []) {
					MovimientoStockLoteNumeracionSupport::propagarTrasGuardar(
						(int) $movimientostock_id,
						$curvasNumeracionAntes
					);
				}

				$resultadoAsiento = $this->omitirAsientoContable($data)
					? [
						'asiento_id_nuevo' => null,
						'ctamov_nuevo' => null,
						'ctamov_sincronizado_edicion' => false,
					]
					: $this->sincronizarAsientoContable($movimientostock_id, $tipotransaccion, $data);
				$asientoIdNuevo = $resultadoAsiento['asiento_id_nuevo'] ?? null;
				$ctamovNuevo = $resultadoAsiento['ctamov_nuevo'] ?? null;
				$ctamovSincronizadoEnEdicion = (bool) ($resultadoAsiento['ctamov_sincronizado_edicion'] ?? false);
				$movimientoIdCtamovResync = $ctamovSincronizadoEnEdicion ? $movimientostock_id : null;

				if (in_array($funcion, ['create', 'update'], true) && $movimientostock_id > 0) {
					if ($funcion === 'create') {
						BajaNpuMovimientoStockSupport::procesarDespuesDeGrabar(
							(int) $movimientostock_id,
							$data,
							$tipotransaccion,
						);
						AltaNpuMovimientoStockSupport::procesarDespuesDeGrabar(
							(int) $movimientostock_id,
							$data,
							$tipotransaccion,
						);
					}

					$movFresh = MovimientoStock::query()->find($movimientostock_id);
					if ($movFresh) {
						$surmarStats = app(MovimientoStockSurmarEtiquetaService::class)
							->procesarDespuesDeGrabar($movFresh, $tipotransaccion, $data, $funcion, $hijasApSnapshot);
						$data['_surmar_etiquetas'] = $surmarStats;
					}
				}
			}

			if ($funcion === 'update' && (int) ($data['deposito_entrada_id'] ?? 0) > 0) {
				$destinoActualizado = app(TransferenciaMercaderiaService::class)->cambiarDepositoDestinoPendiente(
					(int) $movimientostock_id,
					(int) $data['deposito_entrada_id']
				);
			}

			DB::commit();

			if ((int) $movimientostock_id > 0 && ! $this->omitirAsientoContable($data)) {
				try {
					$movAnita = MovimientoStock::query()
						->with(['asientos', 'tipotransaccion_stock'])
						->find($movimientostock_id);
					if ($movAnita && (int) ($movAnita->asiento_id ?? 0) > 0) {
						$this->asientoService->sincronizarCtamovAnitaMovimiento($movAnita);
					}
				} catch (\Throwable $eAnita) {
					Log::warning('MovimientoStock: ctamov Anita después del commit', [
						'movimientostock_id' => $movimientostock_id,
						'mensaje' => $eAnita->getMessage(),
					]);
				}
			}

			$asientoIdNuevo = null;
			$ctamovNuevo = null;
			$ctamovSincronizadoEnEdicion = false;
			$movimientoIdCtamovResync = null;
		} catch (\Throwable $e) 
		{
			if ($asientoIdNuevo > 0) {
				try {
					$stub = new MovimientoStock(['id' => $movimientostock_id ?? 0]);
					$stub->asiento_id = $asientoIdNuevo;
					$this->asientoService->anularAsiento($stub);
				} catch (\Throwable $rollbackAsiento) {
					report($rollbackAsiento);
					if ($ctamovNuevo) {
						try {
							$this->asientoService->revertirCtamovAnita(
								(int) $ctamovNuevo['empresa_id'],
								(string) $ctamovNuevo['numeroasiento']
							);
						} catch (\Throwable $rollbackCtamov) {
							report($rollbackCtamov);
						}
					}
				}
			}

			DB::rollBack();

			if ($ctamovSincronizadoEnEdicion && $movimientoIdCtamovResync) {
				try {
					$movResync = MovimientoStock::query()
						->with([
							'asientos',
							'tipotransaccion_stock',
							'articulos_movimiento.articulos.articulo_cuentacontables',
						])
						->find($movimientoIdCtamovResync);
					if ($movResync && (int) ($movResync->asiento_id ?? 0) > 0) {
						$this->asientoService->sincronizarCtamovAnitaMovimiento($movResync);
					}
				} catch (\Throwable $resyncCtamov) {
					Log::warning('MovimientoStock: no se pudo resincronizar ctamov Anita tras rollback', [
						'movimientostock_id' => $movimientoIdCtamovResync,
						'mensaje' => $resyncCtamov->getMessage(),
					]);
				}
			}

			throw $e;
		}
		
		$resultado = ['id' => $movimientostock_id, 'codigo' => $data['codigo']];
		if ($destinoActualizado) {
			$resultado['destino_actualizado'] = true;
		}
		$npusGenerados = $data['_npus_generados_alta'] ?? null;
		if (is_array($npusGenerados) && $npusGenerados !== []) {
			$resultado['npus_generados'] = array_values(array_map('intval', $npusGenerados));
			$resultado['mensaje'] = 'Movimiento de stock creado con éxito. NPUs generados: '
				.implode(', ', $resultado['npus_generados']).'.';
		}
		$surmar = $data['_surmar_etiquetas'] ?? null;
		$surmarHijasIds = is_array($surmar) ? array_values(array_map('intval', $surmar['hijas_ids'] ?? [])) : [];
		$surmarHijasNuevasIds = is_array($surmar) ? array_values(array_map('intval', $surmar['hijas_nuevas_ids'] ?? [])) : [];
		if (is_array($surmar) && ((int) ($surmar['consumos'] ?? 0) > 0 || $surmarHijasIds !== [])) {
			$resultado['surmar_etiquetas'] = $surmar;
			$resultado['surmar_hijas_ids'] = $surmarHijasIds;
			$resultado['surmar_hijas_nuevas_ids'] = $surmarHijasNuevasIds;
			$extra = ' Surmar: '.$surmar['consumos'].' etiqueta(s) consumida(s)';
			if ($surmarHijasNuevasIds !== []) {
				$extra .= ', '.count($surmarHijasNuevasIds).' etiqueta(s) nueva(s)';
			}
			$extra .= '.';
			$base = $funcion === 'update'
				? 'Movimiento de stock actualizado con éxito.'.($destinoActualizado ? ' El depósito destino de la transferencia quedó actualizado.' : '')
				: 'Movimiento de stock creado con éxito.';
			$resultado['mensaje'] = ($resultado['mensaje'] ?? $base).$extra;
		}

		if ($funcion === 'update' && (int) $movimientostock_id > 0) {
			try {
				app(TransferenciaMercaderiaService::class)
					->sincronizarCantidadesDesdeMovimientoStock((int) $movimientostock_id);
			} catch (\Throwable $syncTm) {
				Log::warning('MovimientoStock: no se pudo sincronizar cantidades TM tras update', [
					'movimientostock_id' => $movimientostock_id,
					'mensaje' => $syncTm->getMessage(),
				]);
			}
		}

		return $resultado;
	}

	private function resolveTipotransaccionStockId(array $data): int
	{
		if (! empty($data['tipotransaccion_stock_id'])) {
			return (int) $data['tipotransaccion_stock_id'];
		}

		if (! empty($data['tipotransaccion_id'])) {
			return (int) $data['tipotransaccion_id'];
		}

		throw new \Exception('Debe indicar tipo de transacción de stock');
	}

	public function borraMovimientoStock($id)
	{
		DB::beginTransaction();
		try {
			$movimiento = $this->leeMovimientoStock($id);
			if ((int) ($movimiento->asiento_id ?? 0) > 0) {
				$this->asientoService->anularAsiento($movimiento);
			}

			app(MovimientoStockSurmarEtiquetaService::class)
				->revertirEtiquetasPorMovimientos([(int) $id]);

			$this->articulo_movimientoService->deletePorMovimientoStockId($id);
			$movimientostock = $this->movimientostockRepository->deletePorId($id);

			DB::commit();

			return $movimientostock;
		} catch (\Throwable $e) {
			DB::rollBack();
			throw $e;
		}
	}

	/**
	 * @return array{
	 *   asiento_id_nuevo: int|null,
	 *   ctamov_nuevo: array{empresa_id: int, numeroasiento: string}|null,
	 *   ctamov_sincronizado_edicion: bool
	 * }
	 */
	private function sincronizarAsientoContable(int $movimientostockId, Tipotransaccion_Stock $tipo, array $data): array
	{
		$resultado = [
			'asiento_id_nuevo' => null,
			'ctamov_nuevo' => null,
			'ctamov_sincronizado_edicion' => false,
		];

		$movimiento = MovimientoStock::query()
			->with([
				'tipotransaccion_stock',
				'articulos_movimiento.articulos.articulo_cuentacontables',
			])
			->findOrFail($movimientostockId);

		$ccDestino = (int) ($data['centrocosto_destino_id'] ?? 0);
		if ($ccDestino > 0) {
			$movimiento->centrocosto_destino_id = $ccDestino;
			$movimiento->save();
		}

		if (! $this->asientoService->debeGenerarAsiento($tipo)) {
			if ((int) ($movimiento->asiento_id ?? 0) > 0) {
				$this->asientoService->anularAsiento($movimiento);
				$movimiento->update(['asiento_id' => null]);
			}

			return $resultado;
		}

		$this->asientoService->assertCuadreMovimiento($movimiento);

		$asientoId = (int) ($movimiento->asiento_id ?? 0);
		if ($asientoId > 0) {
			$this->asientoService->recuadrarAsientoExistente($movimiento->fresh([
				'asientos',
				'tipotransaccion_stock',
				'articulos_movimiento.articulos.articulo_cuentacontables',
			]), false);
			$resultado['ctamov_sincronizado_edicion'] = true;

			return $resultado;
		}

		$nuevoAsientoId = $this->asientoService->generarAsiento($movimiento, false);
		if ($nuevoAsientoId > 0) {
			$movimiento->update(['asiento_id' => $nuevoAsientoId]);
			$movimiento->loadMissing('asientos');
			$asiento = $movimiento->asientos;
			$resultado['asiento_id_nuevo'] = $nuevoAsientoId;
			if ($asiento) {
				$resultado['ctamov_nuevo'] = [
					'empresa_id' => (int) $asiento->empresa_id,
					'numeroasiento' => (string) $asiento->numeroasiento,
				];
			}
		}

		return $resultado;
	}

	private function omitirAsientoContable(array $data): bool
	{
		return ! empty($data['omitir_asiento_contable']);
	}

	private function assertPeriodoContableStock(array $data): void
	{
		$empresaId = (int) ($data['empresa_id'] ?? 0);
		if ($empresaId <= 0 && ! empty($data['deposito_id'])) {
			$empresaId = (int) (Depmae::query()->whereKey((int) $data['deposito_id'])->value('empresa_id') ?? 0);
		}

		if ($empresaId <= 0 || empty($data['fecha'])) {
			return;
		}

		PeriodoContableCierreSupport::assertOperacionPermitida(
			$empresaId,
			(string) $data['fecha'],
			$this->resolverAlcanceCierreStock($data)
		);
	}

	/**
	 * Indumentaria (EIND) valida bajo sueldos; el resto bajo movimientos de stock.
	 */
	private function resolverAlcanceCierreStock(array $data): string
	{
		$alcance = (string) ($data['alcance_cierre_contable'] ?? '');
		if ($alcance !== '' && PeriodoContableCierreSupport::alcanceEsValido($alcance)) {
			return $alcance;
		}

		$tipoId = 0;
		if (! empty($data['tipotransaccion_stock_id'])) {
			$tipoId = (int) $data['tipotransaccion_stock_id'];
		} elseif (! empty($data['tipotransaccion_id'])) {
			$tipoId = (int) $data['tipotransaccion_id'];
		}

		if ($tipoId > 0) {
			$abrev = strtoupper((string) (Tipotransaccion_Stock::query()->whereKey($tipoId)->value('abreviatura') ?? ''));
			if ($abrev === 'EIND') {
				return PeriodoContableCierreSupport::ALCANCE_INDUMENTARIA;
			}
		}

		return PeriodoContableCierreSupport::ALCANCE_STOCK;
	}

	/**
	 * Ferli: un egreso contra un lote/OT ya existente no puede dejar esa fila en negativo.
	 * No aplica al número que asigna «LOTE DE ALTA» (último id + 500001): ese lote todavía no existe.
	 *
	 * @param  array<string, mixed>  $data
	 * @param  list<mixed>  $articulos
	 * @param  list<mixed>  $combinaciones
	 * @param  list<mixed>  $cantidades
	 * @param  list<mixed>  $medidas
	 * @param  list<mixed>  $sentidos
	 */
	private function validarSaldoLoteOtFerli(
		array $data,
		array $articulos,
		array $combinaciones,
		array $cantidades,
		array $medidas,
		array $sentidos,
		?Tipotransaccion_Stock $tipotransaccion,
		?string $signoCantidad,
		bool $aplicarOtEnEgresos,
		int $ordentrabajoIdConsumo
	): void {
		$loteDoc = $this->loteParaValidarBucket($data, $aplicarOtEnEgresos, $ordentrabajoIdConsumo);
		if ($loteDoc === null) {
			return;
		}
		$depositoId = (int) ($data['deposito_id'] ?? 0);
		$depositoLote = $depositoId > 0 ? Depmae::query()->find($depositoId) : null;
		if (DepmaeControlStockSupport::localFerliPermiteNegativo($depositoLote)
			|| ! DepmaeControlStockSupport::manejaControlStock($depositoLote)) {
			return;
		}
		$comoOt = $aplicarOtEnEgresos && $ordentrabajoIdConsumo > 0;
		$comoLote = ! $comoOt && ReporteStockOtSituacionSupport::esLoteImportado($loteDoc);
		if ($depositoId <= 0 || (! $comoOt && ! $comoLote)) {
			return;
		}

		/** @var array<string, array{articulo_id:int, combinacion_id:int, pares:float, curva:array<string, float>}> $grupos */
		$grupos = [];
		foreach ($articulos as $i => $articuloId) {
			$articuloId = (int) $articuloId;
			$combinacionId = (int) ($combinaciones[$i] ?? 0);
			$firmada = (float) str_replace(',', '.', (string) ($cantidades[$i] ?? 0));
			if ($articuloId <= 0 || $combinacionId <= 0) {
				continue;
			}
			if (! MovimientoStockConsumoOtAvisoSupport::lineaEsEgreso($tipotransaccion, $signoCantidad, $firmada, (string) ($sentidos[$i] ?? ''))) {
				continue;
			}
			$curva = self::curvaTallesDesdeMedidas($medidas[$i] ?? null);
			$pares = 0.0;
			foreach ($curva as $cant) {
				$pares += (float) $cant;
			}
			if ($pares < 0.000001) {
				$pares = abs($firmada);
			}
			if ($pares < 0.000001 && $curva === []) {
				continue;
			}
			$clave = $articuloId.'|'.$combinacionId;
			if (! isset($grupos[$clave])) {
				$grupos[$clave] = [
					'articulo_id' => $articuloId,
					'combinacion_id' => $combinacionId,
					'pares' => 0.0,
					'curva' => [],
				];
			}
			$grupos[$clave]['pares'] += $pares;
			foreach ($curva as $nombre => $cant) {
				$grupos[$clave]['curva'][$nombre] = (float) ($grupos[$clave]['curva'][$nombre] ?? 0) + (float) $cant;
			}
		}

		$loteMensaje = $loteDoc;
		if ($comoOt) {
			$codigoOt = trim((string) (Ordentrabajo::query()->whereKey($ordentrabajoIdConsumo)->value('codigo') ?? ''));
			$loteMensaje = $codigoOt !== '' ? $codigoOt : (string) $ordentrabajoIdConsumo;
		}
		foreach ($grupos as $grupo) {
			$error = PedidoPickingFerliSupport::errorSiEgresoBucketSuperaSaldo(
				$grupo['articulo_id'],
				$grupo['combinacion_id'],
				$loteMensaje,
				$depositoId,
				$grupo['pares'],
				$grupo['curva'],
				! $comoOt,
				$comoOt ? $ordentrabajoIdConsumo : 0
			);
			if ($error !== null) {
				throw new \Exception($error);
			}
		}
	}

	/**
	 * @return array<string, float>
	 */
	private static function curvaTallesDesdeMedidas(mixed $medidas): array
	{
		if (is_string($medidas)) {
			$decoded = json_decode($medidas, true);
			$medidas = is_array($decoded) ? $decoded : [];
		}
		if (! is_array($medidas)) {
			return [];
		}

		$curva = [];
		foreach ($medidas as $m) {
			$nombre = '';
			$cant = 0.0;
			if (is_array($m)) {
				$nombre = trim((string) ($m['medida'] ?? ''));
				$cant = abs((float) ($m['cantidad'] ?? 0));
			} elseif (is_object($m)) {
				$nombre = trim((string) ($m->medida ?? ''));
				$cant = abs((float) ($m->cantidad ?? 0));
			}
			if ($nombre === '' || $cant < 0.000001) {
				continue;
			}
			$curva[$nombre] = (float) ($curva[$nombre] ?? 0) + $cant;
		}

		return $curva;
	}

	/**
	 * La TRA reserva el correlativo (1215) y lo graba como lote del comprobante.
	 * Si el operador dejó «LOTE DE ALTA», ese número no es un lote/OT con saldo.
	 * El control de pares del depósito sigue en MovimientoStockSalidaSaldoSupport.
	 *
	 * @param  array<string, mixed>  $data
	 */
	private function loteTransferenciaEsNumeracionNueva(array $data): bool
	{
		if (empty($data['lote_es_numeracion_nueva'])) {
			return false;
		}

		$loteForm = trim((string) ($data['lote_formulario'] ?? $data['lote_consulta_ot'] ?? ''));

		return $this->loteDocumentoEsAlta($loteForm);
	}

	/**
	 * null = no hay bucket previo que controlar (número recién asignado).
	 * Se controla el lote que se graba en la línea: en una TRA Ferli es el lote
	 * que escribió el operador (TransferenciaMercaderiaService ya lo puso en `lote`).
	 *
	 * @param  array<string, mixed>  $data
	 */
	private function loteParaValidarBucket(array $data, bool $aplicarOtEnEgresos, int $ordentrabajoIdConsumo): ?string
	{
		if (! empty($data['lote_es_numeracion_nueva']) && ! ($aplicarOtEnEgresos && $ordentrabajoIdConsumo > 0)) {
			$loteForm = trim((string) ($data['lote_formulario'] ?? $data['lote_consulta_ot'] ?? ''));
			if ($this->loteDocumentoEsAlta($loteForm)) {
				return null;
			}
		}

		return trim((string) ($data['lote'] ?? ''));
	}

	/**
	 * El formulario muestra «LOTE DE ALTA» cuando no hay lote. Un POST vacío llega null
	 * (ConvertEmptyStringsToNull) y la columna articulo_movimiento.lote no acepta null.
	 */
	private function loteDocumentoEsAlta(mixed $lote): bool
	{
		$texto = trim((string) ($lote ?? ''));

		return $texto === '' || strcasecmp($texto, 'LOTE DE ALTA') === 0;
	}

	/**
	 * Numeración histórica del alta: último id de movimientostock + 500001.
	 * Ferli: sin repetir un lote ya tomado por una NC sin factura (misma serie).
	 *
	 * @param  array<string, mixed>  $data
	 */
	private function asignarNumeroLoteAlta(array &$data, mixed $movimientoReferencia = null): void
	{
		$baseId = (int) (is_object($movimientoReferencia) ? ($movimientoReferencia->id ?? 0) : 0);
		if ($baseId <= 0) {
			$ultimo = $this->movimientostockRepository->latest('id');
			$baseId = $ultimo ? (int) $ultimo->id : 0;
		}

		$data['lote'] = MovimientoStockFerliSupport::esCalzadosFerli()
			? LoteStockCorrelativoFerliSupport::siguiente($baseId + LoteStockCorrelativoFerliSupport::OFFSET_ALTA)
			: $baseId + 500001;
	}

	/**
	 * @return list<mixed>
	 */
	private function normalizarArrayLineasFormulario(mixed $valor): array
	{
		if (is_array($valor)) {
			return $valor;
		}

		if ($valor === null || $valor === '') {
			return [];
		}

		return [$valor];
	}


}
