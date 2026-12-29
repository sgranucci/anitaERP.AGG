@php
	$layoutItemsPedido = $layoutItemsPedido ?? facturaUsaLayoutItemsPedido();
	$tipotransaccionSeleccionada = old('tipotransaccion_id', $data->tipotransaccion_id ?? ($tipotransacciondefault_id ?? ''));
	if (! empty($flGeneraNotaDeCredito) && ! old('tipotransaccion_id')) {
		$primeroNcTipo = collect($tipotransaccion_query ?? [])->first();
		if ($primeroNcTipo) {
			$tipotransaccionSeleccionada = $primeroNcTipo->id;
		}
	}
	if (! empty($flGeneraNotaDeDebito) && ! old('tipotransaccion_id') && ! empty($tipoNd)) {
		$tipotransaccionSeleccionada = $tipoNd->id;
	}
	$unidadmedida_query = $unidadmedida_query ?? [];
	$impuesto_query = $impuesto_query ?? collect();
	$descuentoventa_query = $descuentoventa_query ?? collect();
	$clienteIdFactura = old('cliente_id', $data->cliente_id ?? '');
	$clienteCodigoFactura = old('codigocliente', isset($data->clientes) ? ($data->clientes->codigo ?? '') : '');
	$clienteNombreFactura = old('nombrecliente', (isset($data->clientes) ? ($data->clientes->nombre ?? '') : null) ?? ($data->nombrecliente ?? ''));
	$vendedorIdFactura = old('vendedor_id', $data->vendedor_id ?? '');
	$vendedorSel = collect($vendedor_query ?? [])->firstWhere('id', (int) $vendedorIdFactura);
	$transporteIdFactura = old('transporte_id', $data->transporte_id ?? '');
	$transporteFactura = collect($transporte_query ?? [])->firstWhere('id', (int) $transporteIdFactura);
	$puedeAbrirAbmCliente = can('editar-clientes', false) || can('listar-clientes', false);
	$puedeAbrirAbmVendedor = can('editar-vendedores', false) || can('listar-vendedores', false);
	$tipotransaccionSel = collect($tipotransaccion_query ?? [])->firstWhere('id', (int) $tipotransaccionSeleccionada);
	$conceptoTipoFactura = $tipotransaccionSel?->conceptoVenta;
	$conceptoAsignadoTipo = (int) ($tipotransaccionSel->concepto_venta_id ?? 0);
	$mostrarConceptoCabecera = $conceptoAsignadoTipo > 0;
	$conceptoCabeceraId = old('concepto_venta_id', $mostrarConceptoCabecera ? $conceptoAsignadoTipo : '');
	$conceptoCabeceraCodigo = old('concepto_venta_codigo', $mostrarConceptoCabecera ? ($tipotransaccionSel->conceptoVenta->codigo ?? '') : '');
	$conceptoCabeceraNombre = old('concepto_venta_nombre', $mostrarConceptoCabecera ? ($tipotransaccionSel->conceptoVenta->nombre ?? '') : '');
	$letraClienteFactura = '';
	if (isset($data) && ! empty($data->clientes)) {
		$letraClienteFactura = strtoupper(trim((string) (
			optional($data->clientes->condicionivas)->letra
			?? ''
		)));
	}
@endphp
<style>
	#itemspedido-table thead th,
	#total-factura-table thead th {
		background: #85C1E9;
		color: #17202A;
	}
	#itemspedido-table thead th {
		white-space: nowrap;
		vertical-align: middle;
	}
	.factura-items-wrap {
		overflow-x: auto;
	}
	#itemspedido-table {
		table-layout: fixed;
		width: 100%;
		margin-bottom: 0;
	}
	#itemspedido-table td,
	#total-factura-table td {
		vertical-align: middle;
	}
	#itemspedido-table.table-sm td,
	#itemspedido-table.table-sm th {
		padding: 0.3rem 0.35rem;
	}
	#itemspedido-table input.form-control,
	#itemspedido-table select.form-control,
	#itemspedido-table textarea.form-control {
		min-width: 0;
		width: 100%;
		max-width: 100%;
		box-sizing: border-box;
	}
	#itemspedido-table.factura-grilla-concepto tr td {
		vertical-align: top;
	}
	#itemspedido-table .descripcionarticulo {
		width: 100%;
		min-width: 0;
		height: calc(2.25rem + 2px);
	}
	#itemspedido-table .descripcionarticulo.factura-detalle-concepto {
		width: 100%;
		min-width: 0;
		min-height: 2.75rem;
		height: auto;
		max-height: 6.5rem;
		resize: vertical;
		line-height: 1.3;
	}
	#itemspedido-table th.factura-col-item,
	#itemspedido-table td.factura-col-item {
		width: 3.4rem;
	}
	#itemspedido-table .item {
		padding-left: 0.2rem;
		padding-right: 0.2rem;
		text-align: center;
	}
	#itemspedido-table th.factura-col-articulo,
	#itemspedido-table td.factura-col-articulo {
		width: 12.5rem;
	}
	#itemspedido-table th.factura-col-detalle,
	#itemspedido-table td.factura-col-detalle {
		width: auto;
	}
	#itemspedido-table.factura-grilla-concepto th.factura-col-detalle,
	#itemspedido-table.factura-grilla-concepto td.factura-col-detalle {
		width: 52%;
	}
	#itemspedido-table th.factura-col-cantidad,
	#itemspedido-table td.factura-col-cantidad,
	#itemspedido-table th.factura-col-kilo,
	#itemspedido-table td.factura-col-kilo,
	#itemspedido-table th.factura-col-caja,
	#itemspedido-table td.factura-col-caja,
	#itemspedido-table th.factura-col-pieza,
	#itemspedido-table td.factura-col-pieza {
		width: 5.6rem;
	}
	#itemspedido-table th.factura-col-iva,
	#itemspedido-table td.factura-col-iva {
		width: 7.2rem;
	}
	#itemspedido-table th.factura-col-precio,
	#itemspedido-table td.factura-col-precio {
		width: 7.2rem;
	}
	#itemspedido-table .precio.precio-nc-editable,
	#itemspedido-table .precio.precio-factura-editable {
		background-color: #fffde7;
		border-color: #f1c40f;
		cursor: text;
	}
	#itemspedido-table th.factura-col-descuento,
	#itemspedido-table td.factura-col-descuento {
		width: 5.6rem;
	}
	#itemspedido-table th.factura-col-umd,
	#itemspedido-table td.factura-col-umd {
		width: 4.6rem;
	}
	#itemspedido-table th.factura-col-acciones,
	#itemspedido-table td.factura-col-acciones {
		width: 6.5rem;
		text-align: center;
		white-space: nowrap;
	}
	#itemspedido-table td.factura-col-acciones .btn-accion-tabla {
		min-width: 1.25rem;
		padding-left: 2px;
		padding-right: 2px;
	}
	#itemspedido-table.factura-grilla-concepto th.factura-col-descuento,
	#itemspedido-table.factura-grilla-concepto td.factura-col-descuento {
		width: 4.5%;
		max-width: 4.2rem;
	}
	#itemspedido-table.factura-grilla-concepto td.factura-col-descuento .descuentoventa_id {
		max-width: 4.2rem;
		padding-left: 2px;
		padding-right: 2px;
	}
	#itemspedido-table tr.item-concepto-venta .factura-abrir-leyenda-linea,
	#itemspedido-table tr.item-concepto-venta .factura-leyenda-badge {
		display: none;
	}
	#itemspedido-table .factura-leyenda-badge {
		font-size: 0.75rem;
		color: #495057;
		line-height: 1.25;
		margin-top: 4px;
		white-space: pre-wrap;
		overflow: hidden;
		max-width: 100%;
		max-height: 2.6em;
	}
	#itemspedido-table .factura-abrir-leyenda-linea.tiene-leyenda {
		color: #007bff;
	}
	#itemspedido-table .factura-abrir-ot-pedido.tiene-ot,
	#itemspedido-table .factura-abrir-picking-pedido.tiene-picking {
		color: #1B4F72;
	}
	#itemspedido-table .factura-ot-badge {
		font-size: 0.75rem;
		color: #1B4F72;
		line-height: 1.25;
		margin-top: 2px;
	}
	#itemspedido-table .factura-ot-badge:empty {
		display: none;
	}
	#itemspedido-table tr.item-concepto-venta .factura-abrir-ot-pedido,
	#itemspedido-table tr.item-concepto-venta .factura-abrir-picking-pedido {
		display: none;
	}
	#itemspedido-table .factura-leyenda-badge:empty {
		display: none;
	}
	#itemspedido-table.factura-grilla-concepto th.factura-col-caja,
	#itemspedido-table.factura-grilla-concepto td.factura-col-caja,
	#itemspedido-table.factura-grilla-concepto th.factura-col-pieza,
	#itemspedido-table.factura-grilla-concepto td.factura-col-pieza,
	#itemspedido-table.factura-grilla-concepto th.factura-col-umd,
	#itemspedido-table.factura-grilla-concepto td.factura-col-umd,
	#itemspedido-table.factura-grilla-concepto .caja,
	#itemspedido-table.factura-grilla-concepto .pieza {
		display: none;
	}
	#itemspedido-table:not(.factura-grilla-con-iva) th.factura-col-iva,
	#itemspedido-table:not(.factura-grilla-con-iva) td.factura-col-iva {
		display: none;
	}
	#itemspedido-table tr:not(.item-pide-iva) td.factura-col-iva .factura-iva-linea {
		visibility: hidden;
	}
	#itemspedido-table .factura-iva-linea.is-invalid {
		border-color: #dc3545;
	}
	#itemspedido-table .factura-sku-campo {
		display: flex;
		flex-wrap: nowrap;
		align-items: center;
		gap: 4px;
		margin: 0;
		min-width: 0;
	}
	#itemspedido-table .factura-sku-campo .btn-accion-tabla {
		flex-shrink: 0;
		line-height: 1;
	}
	#itemspedido-table .factura-sku-campo .codigoarticulo {
		width: auto;
		min-width: 0;
		flex: 1 1 auto;
		height: calc(2.25rem + 2px);
	}
	.factura-datos-compactos .form-group {
		margin-bottom: 0.35rem;
	}
	.factura-datos-compactos .form-text {
		margin-top: 0.1rem;
		line-height: 1.2;
	}
	.factura-datos-compactos .alert {
		padding: 0.35rem 0.6rem;
		margin-bottom: 0.35rem;
	}
	#itemspedido-table tr.nc-linea-excluida {
		opacity: 0.45;
		background: #f4f6f7;
	}
	#itemspedido-table .nc-devolver-col {
		width: 2.6rem;
		text-align: center;
	}
	#itemspedido-table .nc-devolver-col .nc-devolver-mismo-modulo {
		display: block;
		margin: 2px auto 0;
	}
	#itemspedido-table .nc-linea-meta {
		display: flex;
		align-items: flex-start;
		gap: 0.25rem;
		margin-top: 2px;
	}
	#itemspedido-table .nc-linea-extra {
		display: block;
		font-size: 0.75rem;
		color: #5d6d7e;
		line-height: 1.25;
		white-space: normal;
	}
	#itemspedido-table .nc-consultar-color {
		flex: 0 0 auto;
		margin-top: 1px;
	}
</style>
<div class="form1">
<div class="card card-outline card-info mb-3">
	<div class="card-header py-2">
		<h3 class="card-title mb-0">Datos del comprobante</h3>
	</div>
	<div class="card-body pb-2 factura-datos-compactos">
<div class="row">
	<div class="col-sm-6" id="datosfactura" data-puntoventa="{{$puntoventa_query}}" data-tipotransaccion="{{$tipotransaccion_query}}" data-incoterm="{{$incoterm_query ?? ''}}" data-formapago="{{$formapago_query ?? ''}}" data-layout-items-pedido="{{ $layoutItemsPedido ? '1' : '0' }}" data-circuito-elegir-export="1">
		<input type="hidden" id="letra_cliente_factura" value="{{ $letraClienteFactura }}">
		<input type="hidden" id="codigofactura" class="form-control" value="{{old('codigofactura', $data->codigo ?? '')}}" />
		@include('ventas.partials.campo_consulta_tipotransaccion', [
			'prefix' => 'factura',
			'label' => 'Tipo de transacci&oacute;n',
			'tipoId' => (int) $tipotransaccionSeleccionada,
			'abreviatura' => (string) ($tipotransaccionSel?->abreviatura ?? ''),
			'nombre' => (string) ($tipotransaccionSel?->nombre ?? ''),
			'codigo' => (string) ($tipotransaccionSel?->codigo ?? ''),
			'operacion' => (string) ($tipotransaccionSel?->operacion ?? ''),
			'concepto_venta_id' => (string) ($tipotransaccionSel?->concepto_venta_id ?? ''),
			'concepto_codigo' => (string) ($conceptoTipoFactura?->codigo ?? ''),
			'concepto_nombre' => (string) ($conceptoTipoFactura?->nombre ?? ''),
			'concepto_descripcion' => (string) ($conceptoTipoFactura?->descripcion ?? ''),
			'concepto_impuesto_id' => (string) ($conceptoTipoFactura?->impuesto_id ?? ''),
			'inputName' => 'tipotransaccion_id',
			'inputId' => 'tipotransaccion_id',
			'required' => true,
			'solo_lectura' => ! empty($flGeneraNotaDeDebito),
			'col_label' => 'col-lg-3 control-label text-right pr-2',
			'col_input' => 'col-lg-8',
			'aviso_id' => 'aviso-tipo-fce',
		])
		<div class="form-group row tm-cliente-campo">
   			<label for="codigocliente" class="col-lg-3 control-label text-right pr-2 requerido">Cliente</label>
			<div class="col-lg-8">
				<div class="d-flex flex-nowrap align-items-center w-100" style="gap: 4px;">
					<input type="hidden" class="cliente_id" id="cliente_id" name="cliente_id" value="{{ $clienteIdFactura }}">
					<button type="button" title="Consulta clientes (F1)" class="btn-accion-tabla consultacliente tooltipsC flex-shrink-0">
						<i class="fa fa-search text-primary"></i>
					</button>
					@if ($puedeAbrirAbmCliente)
						<a href="{{ ((int) $clienteIdFactura > 0) ? route('editar_cliente', ['id' => (int) $clienteIdFactura, 'origen' => 'modal_consulta', 'vista' => 'consulta']) : '#' }}"
							id="link-editar-cliente-factura" target="_blank" rel="noopener"
							class="btn-accion-tabla tooltipsC flex-shrink-0 {{ ((int) $clienteIdFactura > 0) ? '' : 'd-none' }}"
							title="Consultar cliente en ABM">
							<i class="fa fa-edit"></i>
						</a>
					@endif
					@if ($datos['funcion'] == 'crear')
						<a href="{{route('crear_cliente', ['tipoalta' => 'P'])}}" id="clienteprovisorio" class="btn-accion-tabla tooltipsC flex-shrink-0" title="Crear cliente provisorio">
							<i class="fa fa-user"></i>
						</a>
					@endif
					<input type="text" class="form-control codigocliente flex-shrink-0" id="codigocliente" name="codigocliente"
						value="{{ $clienteCodigoFactura }}" placeholder="C&oacute;d." autocomplete="off"
						title="C&oacute;digo; Enter valida; F1 consulta" style="width: 5.5rem;">
					<input type="text" class="form-control nombrecliente text-truncate" id="nombrecliente" name="nombrecliente"
						value="{{ $clienteNombreFactura }}" placeholder="Descripci&oacute;n" readonly style="min-width: 0; flex: 1 1 auto;">
				</div>
				<label id="nombretiposuspension" class="text-danger small mb-0"></label>
			</div>
		</div>
		<div id="aviso-padron-operacion-factura" class="alert d-none col-12" role="alert"></div>
		@include('ventas.cliente.partials.arca_apoc_operacion_support')
		@php
			$ncOrigenEsFce = ! empty($ncOrigenEsFce);
			$fceComprobanteReferenciado = old('fce_comprobante_referenciado', $fceComprobanteReferenciado ?? '');
			$fceAnulacion = old('fce_anulacion', $fceAnulacion ?? '');
		@endphp
		@if (! empty($flGeneraNotaDeDebito))
			<input type="hidden" name="reversion_nota_credito" value="1">
		@endif
		<div id="fce-nc-mostrador-wrap" class="{{ ($ncOrigenEsFce || ! empty($modoNc) || ! empty($flGeneraNotaDeCredito) || ! empty($flGeneraNotaDeDebito)) ? '' : 'd-none' }}"
			data-nc-origen-fce="{{ $ncOrigenEsFce ? '1' : '0' }}"
			data-limite-fce="{{ \App\Support\Configuracion\ParametroSistemaSupport::limiteFce() }}">
			<div class="form-group row tm-fce-referencia-campo">
				<label for="fce_comprobante_referenciado" id="fce_comprobante_referenciado_label" class="col-lg-3 control-label text-right pr-2" title="Obligatorio en NCE/NDE. En NCG/NC FE es optativo (vac&iacute;o = per&iacute;odo ARCA).">Comprobante ref.</label>
				<div class="col-lg-8">
					<div class="d-flex flex-nowrap align-items-center w-100" style="gap: 4px;">
						<button type="button" title="Consulta comprobantes del cliente (F1)" class="btn-accion-tabla consultafacturareferencia tooltipsC flex-shrink-0">
							<i class="fa fa-search text-primary"></i>
						</button>
						<input type="text" name="fce_comprobante_referenciado" id="fce_comprobante_referenciado"
							class="form-control"
							value="{{ $fceComprobanteReferenciado }}"
							placeholder="Vac&iacute;o = per&iacute;odo (NCG) o FCE A-…"
							title="NCE: FCE obligatoria. NCG/NC: opcional; vac&iacute;o = per&iacute;odo ARCA sin CbteAsoc."
							autocomplete="off"
							@if (! empty($flGeneraNotaDeDebito)) readonly @endif>
					</div>
					<small class="form-text text-muted">NCG sin factura origen: deje el comprobante vac&iacute;o (ARCA usa per&iacute;odo). NCE s&iacute; exige FCE asociada.</small>
				</div>
			</div>
			@if (empty($flGeneraNotaDeDebito))
				@include('ventas.factura.partials.panel_devolucion_nc')
			@endif
			<div class="form-group row" id="fce-anulacion-wrap">
				<label for="fce_anulacion" class="col-lg-3 control-label text-right pr-2" id="fce_anulacion_label" title="Obligatorio si asocia FCE o emite NCE (opcional ARCA 22).">Anulaci&oacute;n FCE</label>
				<select name="fce_anulacion" id="fce_anulacion" class="col-lg-8 form-control" data-fouc>
					<option value="">-- Seleccionar --</option>
					<option value="N" @if ($fceAnulacion === 'N') selected @endif>N — No es anulación</option>
					<option value="S" @if ($fceAnulacion === 'S') selected @endif>S — Anulación FCE rechazada</option>
				</select>
			</div>
		</div>
		<div id="concepto-venta-comprobante-wrap" class="{{ $mostrarConceptoCabecera ? '' : 'd-none' }}">
			@include('ventas.partials.campo_consulta_concepto_venta', [
				'conceptoId' => $conceptoCabeceraId,
				'codigo' => $conceptoCabeceraCodigo,
				'descripcion' => $conceptoCabeceraNombre,
				'required' => false,
				'label' => 'Concepto',
				'inputId' => 'concepto_venta_comprobante_id',
				'inputName' => 'concepto_venta_id',
				'ayuda_tooltip' => 'Default del tipo si tiene concepto asignado. En FAC se puede cambiar o elegir otro en el renglón.',
			])
		</div>
		<div class="form-group row" id="puntoventa">
			<label for="puntoventa_id" class="col-lg-3 control-label text-right pr-2 requerido">Punto de venta</label>
			<input type="hidden" id="puntoventadefault_id" class="form-control" value="{{old('puntoventadefault_id', $puntoventadefault_id ?? ($data->puntoventa_id ?? ''))}}" />
			<select name="puntoventa_id" id="puntoventa_id" data-placeholder="Punto de venta" class="col-lg-5 form-control required" data-fouc>
			</select>
			<label for="actividad_arca_id" class="col-lg-2 control-label text-right pr-2 requerido">Actividad</label>
			<input type="hidden" id="actividad_arcadefault_id" class="form-control" value="{{old('actividad_arcadefault_id', $data->puntoventas->actividad_arca_id ?? '')}}" />
			<select name="actividad_arca_id" id="actividad_arca_id" data-placeholder="Actividad ARCA" class="col-lg-2 form-control required" data-fouc>
				<option value="">-- Seleccionar --</option>
				@foreach($actividad_arca_query as $key => $value)
					@if( (int) $value->id == (int) old('actividad_arca_id', $data->actividad_arca_id ?? ''))
						<option value="{{ $value->id }}" selected="select">{{ $value->nombre }}</option>    
					@else
						<option value="{{ $value->id }}">{{ $value->nombre }}</option>    
					@endif
				@endforeach					
			</select>
		</div>
		<div class="form-group row tm-vendedor-campo">
   			<label for="codigovendedor" class="col-lg-3 control-label text-right pr-2 requerido">Vendedor</label>
			<div class="col-lg-8">
				<div class="d-flex flex-nowrap align-items-center w-100" style="gap: 4px;">
					<input type="hidden" class="vendedor_id" name="vendedor_id" id="vendedor_id" value="{{ $vendedorIdFactura }}" required>
					<button type="button" title="Consulta vendedores (F1)" class="btn-accion-tabla consultavendedor tooltipsC flex-shrink-0 factura-carga-bloqueable">
						<i class="fa fa-search text-primary"></i>
					</button>
					@if ($puedeAbrirAbmVendedor)
						<a href="{{ ((int) $vendedorIdFactura > 0) ? route('editar_vendedor', ['id' => (int) $vendedorIdFactura, 'origen' => 'modal_consulta', 'vista' => 'consulta']) : '#' }}"
							target="_blank" rel="noopener"
							class="btn-accion-tabla btn-link-editar-vendedor tooltipsC flex-shrink-0 {{ ((int) $vendedorIdFactura > 0) ? '' : 'd-none' }}"
							title="Consultar vendedor en ABM">
							<i class="fa fa-edit"></i>
						</a>
					@endif
					<input type="text" class="form-control codigovendedor factura-carga-bloqueable flex-shrink-0" id="codigovendedor" name="codigovendedor"
						value="{{ old('codigovendedor', $vendedorSel?->codigo ?? '') }}"
						placeholder="C&oacute;d." title="C&oacute;digo; Enter valida; F1 consulta" autocomplete="off" style="width: 5.5rem;">
					<input type="text" class="form-control nombrevendedor text-truncate" id="nombrevendedor" name="nombrevendedor"
						value="{{ old('nombrevendedor', $vendedorSel?->nombre ?? '') }}"
						placeholder="Descripci&oacute;n" readonly style="min-width: 0; flex: 1 1 auto;">
				</div>
			</div>
		</div>
		<div class="form-group row" id="divlugar">
    		<label for="lugarentrega" class="col-lg-3 control-label text-right pr-2">Lugar de entrega</label>
    		<div class="col-lg-8">
    			<input type="text" name="lugarentrega" id="lugarentrega" class="form-control" value="{{old('lugarentrega', $data->lugarentrega ?? '')}}">
    		</div>
		</div>
		<div class="form-group row" id="divcodigoentrega" style="display:none">
        	<label for="cliente_entrega_id" class="col-lg-3 control-label text-right pr-2">Entrega en</label>
        	<select name="cliente_entrega_id" id='cliente_entrega_id' data-placeholder="Entrega" class="col-lg-8 form-control" data-fouc>
        		@if($data->cliente_entrega_id ?? '')
					@if($data->cliente_entrega_id == "")
        				<option selected></option>
        			@else
        				<option value="{{old('cliente_entrega_id', $data->cliente_entrega_id)}}" selected>{{$data->lugarentrega}}</option>
					@endif
        		@endif
        	</select>
        	<input type="hidden" id="cliente_entrega_id_previa" name="cliente_entrega_id_previa" value="{{old('cliente_entrega_id', $data->cliente_entrega_id ?? '')}}" >
        	<input type="hidden" id="entrega_nombre" name="entrega_nombre" value="{{old('entrega_nombre', $data->lugarentrega ?? '')}}" >
        </div>
	</div>
	<div class="col-sm-6">
		<div class="form-group row">
			<label for="fechafactura" class="col-lg-3 control-label text-right pr-2 requerido">Fecha</label>
			@if (! empty($consultaFacturasDia))
				@php
					$fechaVenta = old('fechafactura', $data->fecha ?? date('Y-m-d'));
					$fechaVentaYmd = substr((string) $fechaVenta, 0, 10);
				@endphp
				<div class="col-lg-3">
					<input type="text" id="fechafactura_display" class="form-control" readonly
					       value="{{ $fechaVentaYmd !== '' ? \Illuminate\Support\Carbon::parse($fechaVentaYmd)->format('d-m-Y') : '' }}">
					<input type="hidden" name="fechafactura" id="fechafactura" value="{{ $fechaVentaYmd }}">
				</div>
				<label for="hora_creacion_factura" class="col-lg-2 control-label text-right pr-2">Hora</label>
				<div class="col-lg-4">
					<input type="text" id="hora_creacion_factura" class="form-control" readonly
					       value="{{ $data->created_at ? $data->created_at->format('H:i:s') : '—' }}">
				</div>
			@else
				<div class="col-lg-3">
					<input type="date" name="fechafactura" id="fechafactura" class="form-control" value="{{substr(old('fechafactura', $data->fecha ?? date('Y-m-d')),0,10)}}" required>
				</div>
				<label for="moneda_id" class="col-lg-2 control-label text-right pr-2 requerido">Moneda</label>
				<select name="moneda_id" id="moneda_id" data-placeholder="Moneda" class="col-lg-4 form-control required" data-fouc>
					<option value="">-- Seleccionar --</option>
					@foreach($moneda_query as $key => $value)
						@if( (int) $value->id == (int) old('moneda_id', $data->moneda_id ?? '1'))
							<option value="{{ $value->id }}" selected="select">{{ $value->nombre }}</option>
						@else
							<option value="{{ $value->id }}">{{ $value->nombre }}</option>
						@endif
					@endforeach
				</select>
			@endif
		</div>
		@if (! empty($consultaFacturasDia))
		<div class="form-group row">
			<label for="moneda_id" class="col-lg-3 control-label text-right pr-2 requerido">Moneda</label>
			<select name="moneda_id" id="moneda_id" data-placeholder="Moneda" class="col-lg-5 form-control required" data-fouc>
				<option value="">-- Seleccionar --</option>
				@foreach($moneda_query as $key => $value)
					@if( (int) $value->id == (int) old('moneda_id', $data->moneda_id ?? '1'))
						<option value="{{ $value->id }}" selected="select">{{ $value->nombre }}</option>
					@else
						<option value="{{ $value->id }}">{{ $value->nombre }}</option>
					@endif
				@endforeach
			</select>
		</div>
		@endif
		<div class="form-group row">
			<label for="descuentolinea" class="col-lg-3 control-label text-right pr-2">Dto. l&iacute;nea</label>
			<div class="col-lg-3">
				<input type="number" id="descuentolinea" name="descuentolinea" class="form-control" value="">
			</div>
			<label for="descuentopie" class="col-lg-3 control-label text-right pr-2">Dto. pie</label>
			<div class="col-lg-3">
				<input type="number" id="descuentopie" name="descuentopie" class="form-control" value="{{$data->descuento ?? ''}}" @if (! empty($flGeneraNotaDeDebito)) readonly @endif>
				<input type="hidden" id="descuentoimportepie" name="descuentoimportepie" value="">
			</div>
		</div>
		<div class="form-group row tm-transporte-campo">
			<label for="codigotransporte" class="col-lg-3 control-label text-right pr-2 {{ \App\Support\Ventas\RepartoObligatorioMostradorSupport::aplica() ? 'requerido' : '' }}">{{ \App\Support\Ventas\VentasListadoEtiquetasSupport::etiquetaTransporte() }}</label>
			<div class="col-lg-8">
				<div class="d-flex flex-nowrap align-items-center w-100" style="gap: 4px;">
					<input type="hidden" class="transporte_id" id="transporte_id" name="transporte_id" value="{{ $transporteIdFactura }}" data-obligatorio="{{ \App\Support\Ventas\RepartoObligatorioMostradorSupport::aplica() ? '1' : '0' }}">
					<button type="button" title="Consulta {{ mb_strtolower(\App\Support\Ventas\VentasListadoEtiquetasSupport::etiquetaTransportePlural()) }} (F1)" class="btn-accion-tabla consultatransporte tooltipsC flex-shrink-0 factura-carga-bloqueable">
						<i class="fa fa-search text-primary"></i>
					</button>
					<input type="text" class="form-control codigotransporte factura-carga-bloqueable flex-shrink-0" id="codigotransporte" name="codigotransporte"
						value="{{ old('codigotransporte', $transporteFactura?->codigo ?? '') }}"
						placeholder="C&oacute;d." title="C&oacute;digo; Enter valida; F1 consulta" autocomplete="off" style="width: 5.5rem;">
					<input type="text" class="form-control nombretransporte text-truncate" id="nombretransporte" name="nombretransporte"
						value="{{ old('nombretransporte', $transporteFactura?->nombre ?? '') }}"
						placeholder="Descripci&oacute;n" readonly style="min-width: 0; flex: 1 1 auto;">
				</div>
				<div id="aviso-deposito-facturacion-factura" class="aviso-deposito-facturacion small text-muted d-none mt-1 mb-0" role="status" style="font-size: 11px; line-height: 1.3;"></div>
			</div>
		</div>
		<div class="form-group row" id="puntoventaremito">
			<label for="puntoventaremito_id" class="col-lg-3 control-label text-right pr-2 requerido">Pto. venta remito</label>
			<input type="hidden" id="puntoventaremitoori_id" class="form-control" value="{{old('puntoventaremitoori_id', $data->puntoventaremito_id ?? '')}}" />
			<select name="puntoventaremito_id" id="puntoventaremito_id" data-placeholder="Punto de venta del remito" class="col-lg-8 form-control required" data-fouc>
			</select>
		</div>
		@php
			$condicionventaIdFactura = old('condicionventa_id', $data->condicionventa_id ?? '');
			$condicionventaFactura = collect($condicionventa_query ?? [])->firstWhere('id', (int) $condicionventaIdFactura);
		@endphp
		@include('ventas.partials.campo_consulta_condicionventa', [
			'condicionventaId' => $condicionventaIdFactura,
			'codigo' => old('codigocondicionventa', $condicionventaFactura->codigo ?? ''),
			'nombre' => old('nombrecondicionventa', $condicionventaFactura->nombre ?? ''),
			'abreCobranza' => (bool) ($condicionventaFactura->abre_cobranza ?? false),
			'required' => false,
			'col_label' => 'col-lg-3 control-label text-right pr-2',
			'col_input' => 'col-lg-8',
		])
		@if (! \App\Support\Configuracion\EntornoEmpresaSupport::esFerli())
		<input type="hidden" id="cantidadbulto" name="cantidadbulto" value="0">
		@endif
		@php
			$depositoIdDefault = (int) config('facturacion.DEPOSITO_VENTA_ID', 1);
			$depositoIdDesdeEmision = null;
			if (! empty($data->venta_emisiones[0] ?? null)) {
				$depositoIdDesdeEmision = $data->venta_emisiones[0]->deposito_id ?? null;
			}
			$depositoIdSeleccionado = old('deposito_id', $data->deposito_id ?? $depositoIdDesdeEmision ?? $depositoIdDefault);
			$depositoSeleccionado = collect($deposito_query ?? [])->firstWhere('id', (int) $depositoIdSeleccionado);
			$pvIdEmpresa = (int) old('puntoventa_id', $data->puntoventa_id ?? ($puntoventadefault_id ?? 0));
			$pvEmpresa = ($pvIdEmpresa > 0 && isset($puntoventa_query))
				? collect($puntoventa_query)->firstWhere('id', $pvIdEmpresa)
				: null;
			$empresaIdFactura = $pvEmpresa?->empresa_id
				?? (isset($data->puntoventas) ? $data->puntoventas->empresa_id : '');
		@endphp
		<input type="hidden" id="empresa_id" value="{{ $empresaIdFactura }}">
		@include('stock.partials.campo_consulta_deposito', [
			'prefix' => 'factura',
			'layout' => 'form_row',
			'inputName' => 'deposito_id',
			'inputId' => 'deposito_id',
			'depositoId' => $depositoIdSeleccionado,
			'codigo' => old('deposito_codigo', $depositoSeleccionado?->codigo ?? ''),
			'descripcion' => old('deposito_descripcion', $depositoSeleccionado?->nombre ?? ''),
			'col_label' => 'col-lg-3 control-label text-right pr-2',
			'col_input' => 'col-lg-8',
			'codigoExtraClass' => 'factura-carga-bloqueable',
		])
		@if (\App\Support\Ventas\Ferli\NotaCreditoMotivoFabricaSupport::habilitado())
			@php
				$motivosNcFabrica = \App\Support\Ventas\FacturacionLocal\MotivoDevolucionSupport::paraFabrica();
				$motivoNcSel = (int) old('motivo_devolucion_id', $data->motivo_devolucion_id ?? 0);
				$abrevTipoNc = strtoupper(trim((string) ($tipotransaccionSel->abreviatura ?? '')));
				// NCP = descuento de cobranza / crédito financiero: sin motivo ni reingreso de stock.
				$esNcStockMostrador = (! empty($modoNc) || ! empty($flGeneraNotaDeCredito)
					|| (isset($tipotransaccionSel) && strtoupper((string) ($tipotransaccionSel->operacion ?? '')) === 'C'))
					&& $abrevTipoNc !== 'NCP';
				$mostrarMotivoNc = $esNcStockMostrador;
			@endphp
			<div class="form-group row {{ $mostrarMotivoNc ? '' : 'd-none' }}" id="nc-motivo-fabrica-wrap">
				<label for="motivo_devolucion_id" class="col-lg-3 control-label text-right pr-2 requerido">Motivo devoluci&oacute;n</label>
				<div class="col-lg-8">
					<select name="motivo_devolucion_id" id="motivo_devolucion_id" class="form-control" data-fouc>
						<option value="">-- Seleccionar motivo --</option>
						@foreach ($motivosNcFabrica as $motivoNc)
							<option
								value="{{ $motivoNc['id'] }}"
								data-vuelve-stock="{{ $motivoNc['vuelve_stock'] ? '1' : '0' }}"
								data-deposito-id="{{ $motivoNc['deposito_id'] ?? '' }}"
								data-deposito-codigo="{{ $motivoNc['deposito_codigo'] }}"
								data-deposito-nombre="{{ $motivoNc['deposito_nombre'] }}"
								@selected($motivoNcSel === (int) $motivoNc['id'])
							>{{ $motivoNc['nombre'] }}</option>
						@endforeach
					</select>
					<small class="form-text text-muted">Define el destino del reingreso (dep&oacute;sito del formulario o el fijado en el motivo) y queda para estad&iacute;stica.</small>
				</div>
			</div>
		@endif
	</div>
</div>
	</div>
</div>

<div class="card card-outline card-info" id="factura-carga-contenido">
    <div class="card-header py-2">
        <h3 class="card-title mb-0">&Iacute;tems</h3>
		@if (! empty($flGeneraNotaDeCredito))
			<div class="card-tools">
				<input type="hidden" id="nc-devolver-modulo-ref" value="0">
				<input type="hidden" id="nc-devolver-comb-ref" value="0">
				<button type="button" id="nc-devolver-todo" class="btn btn-outline-secondary btn-sm">Devolver todo</button>
				<button type="button" id="nc-devolver-articulo" class="btn btn-outline-secondary btn-sm">Solo art&iacute;culo buscado</button>
				<button type="button" id="nc-devolver-ninguno" class="btn btn-outline-secondary btn-sm">Ninguno</button>
			</div>
		@elseif (empty($flGeneraNotaDeDebito))
			@php
				$conceptoPrecioNetoMarcado = (string) old('concepto_precio_neto', ($conceptoPrecioNeto ?? false) ? '1' : '0') === '1';
				$mostrarKilosFinalesBonificacion = \App\Support\Configuracion\EntornoEmpresaSupport::esElBierzo()
					&& ($layoutItemsPedido ?? facturaUsaLayoutItemsPedido());
				$kilosFinalesBonificacionMarcado = (string) old(
					'kilos_finales_bonificacion',
					($kilosFinalesBonificacion ?? true) ? '1' : '0'
				) === '1';
			@endphp
			<div class="card-tools d-flex align-items-center flex-wrap" style="gap:.75rem;">
				<input type="hidden" name="concepto_precio_neto" id="factura_concepto_precio_neto_valor" value="{{ $conceptoPrecioNetoMarcado ? '1' : '0' }}">
				<div class="custom-control custom-checkbox mb-0" title="Tildado: el precio tipeado (concepto o artículo a mano) es neto y el IVA se suma. Sin tildar: el precio ya incluye el IVA. No pisa renglones de picking/OT/pedido. Se recuerda para este usuario.">
					<input type="checkbox" class="custom-control-input" id="factura_concepto_precio_neto" onchange="if (window.facturaAlCambiarPrecioNeto) { window.facturaAlCambiarPrecioNeto(); }" @checked($conceptoPrecioNetoMarcado)>
					<label class="custom-control-label font-weight-normal" for="factura_concepto_precio_neto">Precio neto</label>
				</div>
				@if ($mostrarKilosFinalesBonificacion)
					<input type="hidden" name="kilos_finales_bonificacion" id="factura_kilos_finales_bonificacion_valor" value="{{ $kilosFinalesBonificacionMarcado ? '1' : '0' }}">
					<div class="custom-control custom-checkbox mb-0" title="Tildado: lo que tipean en kilos, piezas o cajas ya es el total a entregar (bonificación incluida); al elegir el descuento el sistema detrae y reaplica el mismo cálculo. Sin tildar: lo tipeado es lo vendido y la bonificación se suma arriba, como en el pedido. Se recuerda para este usuario.">
						<input type="checkbox" class="custom-control-input" id="factura_kilos_finales_bonificacion" onchange="if (window.facturaAlCambiarKilosFinalesBonificacion) { window.facturaAlCambiarKilosFinalesBonificacion(); }" @checked($kilosFinalesBonificacionMarcado)>
						<label class="custom-control-label font-weight-normal" for="factura_kilos_finales_bonificacion">Kilos finales con bonificaci&oacute;n incluida</label>
					</div>
				@endif
			</div>
		@endif
    </div>
    <div class="card-body">
		@php
			$emisionesFactura = $data->venta_emisiones ?? [];
			$grillaSoloConcepto = false;
			$grillaConIva = false;
			if (($emisionesFactura[0] ?? '')) {
				$grillaSoloConcepto = (bool) $layoutItemsPedido;
				foreach ($emisionesFactura as $emCheck) {
					$esConceptoCheck = empty($emCheck->articulo_id) && ! empty($emCheck->concepto_venta_id);
					$precioCheck = abs((float) ($emCheck->precio ?? 0));
					$detalleCheck = trim((string) ($emCheck->detalle ?? ''));
					if ($esConceptoCheck || (empty($emCheck->articulo_id) && ($precioCheck > 0.00001 || $detalleCheck !== ''))) {
						$grillaConIva = true;
					}
					if ($layoutItemsPedido && (! empty($emCheck->articulo_id) || empty($emCheck->concepto_venta_id))) {
						$grillaSoloConcepto = false;
					}
				}
				if (! $layoutItemsPedido) {
					$grillaSoloConcepto = false;
				}
			}
		@endphp
		<div class="table-responsive factura-items-wrap">
    	<table class="table table-sm table-bordered table-hover{{ $grillaSoloConcepto ? ' factura-grilla-concepto' : '' }}{{ $grillaConIva ? ' factura-grilla-con-iva' : '' }}" id="itemspedido-table">
    		<thead style="background:#85C1E9;color:#17202A;">
    			<tr>
					@if (! empty($flGeneraNotaDeCredito))
					<th class="nc-devolver-col" title="Incluir en la nota de cr&eacute;dito">Dev.</th>
					@endif
    				<th class="factura-col-item">Item</th>
    				<th class="factura-col-articulo">Art&iacute;culo / concepto</th>
					@if ($layoutItemsPedido)
					<th class="factura-col-detalle">Detalle</th>
					<th class="factura-col-iva">IVA</th>
					<th class="factura-col-umd">UMD</th>
    				<th class="factura-col-caja">Cajas</th>
    				<th class="factura-col-pieza">Piezas</th>
    				<th class="factura-col-kilo">{{ $grillaSoloConcepto ? 'Cantidad' : 'Kilos' }}</th>
					<th class="factura-col-descuento">Dto.</th>
					@else
					<th class="factura-col-detalle">Detalle</th>
					<th class="factura-col-iva">IVA</th>
    				<th class="factura-col-cantidad">Cantidad</th>
					<th class="factura-col-descuento">Descuento</th>
					@endif
    				<th class="factura-col-precio text-right">Precio</th>
					<th class="factura-col-acciones"></th>
    			</tr>				
    		</thead>
    		<tbody id="tbody-tabla">
		 		@if ($data->venta_emisiones[0] ?? '') 
					@foreach ($data->venta_emisiones as $item)
						@php
							$articuloItem = $item->articulos;
							$sumaKilosItem = \App\Support\Stock\ArticuloSumaKilosSupport::articuloSuma($articuloItem);
							$unidadMedidaIdItem = old('unidadmedida_ids.'.$loop->index, $articuloItem?->unidadmedida_id ?? '');
							$unidadMedidaAbrevItem = $articuloItem?->unidadesdemedidas?->abreviatura ?? '';
							$kiloItem = old('kilos.'.$loop->index, old('cantidades.'.$loop->index, $item->cantidad ?? 0));
							$cajaItem = old('cajas.'.$loop->index, $item->caja ?? 0);
							$piezaItem = old('piezas.'.$loop->index, $item->pieza ?? 0);
							if (old('cajas.'.$loop->index) === null && old('piezas.'.$loop->index) === null
								&& (float) $cajaItem == 0.0 && (float) $piezaItem == 0.0 && (float) $kiloItem != 0.0) {
								$pesoArt = (float) ($articuloItem?->peso ?? 0);
								$uxenvArt = (float) ($articuloItem?->unidadesxenvase ?? 0);
								if ($pesoArt > 0) {
									$piezaItem = round(((float) $kiloItem) / $pesoArt, 2);
									if ($uxenvArt > 0) {
										$cajaItem = round($piezaItem / $uxenvArt, 2);
									}
								}
							}
							$descuentoPctItem = abs((float) ($item->descuento ?? 0));
							$descuentoVentaIdItem = old('descuentoventa_ids.'.$loop->index, '');
							if (($descuentoVentaIdItem === '' || $descuentoVentaIdItem === null)
								&& $descuentoPctItem > 0.0001) {
								$descuentoVentaIdItem = \App\Support\Ventas\DescuentoventaPorcentajeSupport::idActivoPorPorcentaje($descuentoPctItem) ?? '';
							}
							$valorOldIndice = static function (string $campo, int $indice, $default = '') {
								$valor = old($campo.'.'.$indice);
								if ($valor === null) {
									$valor = old($campo, $default);
								}
								if (is_array($valor)) {
									$valor = $valor[$indice] ?? $default;
								}
								if (is_array($valor) || is_object($valor)) {
									$valor = $default;
								}

								return $valor ?? $default;
							};
							$numeroOldIndice = static function (string $campo, int $indice, $default = 0) use ($valorOldIndice): float {
								$valor = $valorOldIndice($campo, $indice, $default);
								if ($valor === null || $valor === '') {
									$valor = $default;
								}
								if (is_string($valor)) {
									$valor = str_replace([' ', ','], '', $valor);
								}

								return (float) $valor;
							};
							if (! empty($flGeneraNotaDeDebito)) {
								$kiloItem = abs((float) $kiloItem);
								$cajaItem = abs((float) $cajaItem);
								$piezaItem = abs((float) $piezaItem);
							}
							$idxItem = (int) $loop->index;
							$conceptoItem = $item->conceptoVenta;
							$esLineaConcepto = empty($item->articulo_id) && ! empty($item->concepto_venta_id);
							$codigoItemMostrar = $item->articulos->sku
								?? ($conceptoItem->codigo ?? '');
							$descArticuloMostrar = trim((string) ($articuloItem->descripcion ?? ''));
							$detalleEmision = trim((string) ($item->detalle ?? ''));
							$leyendaLineaItem = '';
							if (! $esLineaConcepto && $detalleEmision !== '' && $detalleEmision !== $descArticuloMostrar) {
								$leyendaLineaItem = $detalleEmision;
							}
							$leyendaLineaItem = trim((string) $valorOldIndice('leyendas_linea', $idxItem, $leyendaLineaItem));
							$textoDetalleMostrar = $esLineaConcepto
								? $detalleEmision
								: ($descArticuloMostrar !== '' ? $descArticuloMostrar : $detalleEmision);
							$ncPendientesPorEmision = $ncPendientesPorEmision ?? [];
							$articuloNcFiltro = (int) ($articuloNcFiltro ?? 0);
							$pendNc = $ncPendientesPorEmision[(int) ($item->id ?? 0)] ?? null;
							$cantidadOriginalNc = (float) ($item->cantidad ?? 0);
							$cantidadPendienteNc = isset($pendNc['pendiente']) ? (float) $pendNc['pendiente'] : $cantidadOriginalNc;
							$yaAcreditadaNc = (float) ($pendNc['acreditada'] ?? 0);
							$marcarDevolverNc = empty($flGeneraNotaDeCredito)
								|| $articuloNcFiltro <= 0
								|| (int) ($item->articulo_id ?? 0) === $articuloNcFiltro;
							if (! empty($flGeneraNotaDeCredito) && $cantidadPendienteNc <= 0) {
								$marcarDevolverNc = false;
							}
							if (! empty($flGeneraNotaDeCredito)
								&& $articuloNcFiltro > 0
								&& $marcarDevolverNc
								&& old('cantidades.'.$loop->index) === null
								&& old('kilos.'.$loop->index) === null) {
								$kiloItem = $cantidadPendienteNc;
							}
							$extraNcPartes = [];
							$combCodigoNc = trim((string) ($item->combinaciones?->codigo ?? ''));
							$combNombreNc = trim((string) ($item->combinaciones?->nombre ?? ''));
							$colorFondoNc = trim((string) ($item->combinaciones?->coloresfondos?->nombre ?? ''));
							$colorForroNc = trim((string) ($item->combinaciones?->coloresforros?->nombre ?? ''));
							$colorVisibleNc = $combNombreNc !== '' ? $combNombreNc : $colorFondoNc;
							$combinacionIdNc = (int) ($item->combinacion_id ?? 0);
							$consultaColorPartes = [];
							if ($combNombreNc !== '') {
								$consultaColorPartes[] = 'Color: '.$combNombreNc;
							}
							if ($colorFondoNc !== '') {
								$consultaColorPartes[] = 'Fondo: '.$colorFondoNc;
							}
							if ($colorForroNc !== '') {
								$consultaColorPartes[] = 'Forro: '.$colorForroNc;
							}
							$consultaColorNcTitle = $consultaColorPartes !== []
								? implode('. ', $consultaColorPartes)
								: 'Consultar combinación';
							if ($combCodigoNc !== '') {
								$textoCombNc = 'Comb. '.$combCodigoNc;
								if ($colorVisibleNc !== '' && strcasecmp($colorVisibleNc, $combCodigoNc) !== 0) {
									$textoCombNc .= ' · '.$colorVisibleNc;
								}
								$extraNcPartes[] = $textoCombNc;
							}
							$modCodigoNc = trim((string) ($item->modulos?->codigo ?? ''));
							$modNombreNc = trim((string) ($item->modulos?->nombre ?? ''));
							if ($modCodigoNc !== '') {
								$extraNcPartes[] = 'Mód. '.$modCodigoNc;
							} elseif ($modNombreNc !== '') {
								$extraNcPartes[] = 'Mód. '.$modNombreNc;
							}
							$talleNc = trim((string) ($item->talles?->nombre ?? ''));
							if ($talleNc === '') {
								$talleNc = trim((string) ($item->talles?->codigo ?? ''));
							}
							if ($talleNc !== '') {
								$extraNcPartes[] = 'Talle '.$talleNc;
							}
							if ($yaAcreditadaNc > 0.0001) {
								$extraNcPartes[] = 'Ya NC '.number_format($yaAcreditadaNc, 2, ',', '.')
									.' · pend. '.number_format($cantidadPendienteNc, 2, ',', '.');
							}
							$extraNcTexto = implode(' · ', $extraNcPartes);
							$precioItemNum = (float) str_replace([',', ' '], '', (string) $valorOldIndice('precios', $idxItem, optional($item)->precio ?? 0));
							$sinCargoOld = (string) $valorOldIndice('sincargos', $idxItem, '');
							$sinCargoItem = 'N';
							if ($layoutItemsPedido && empty($flGeneraNotaDeCredito) && ! $esLineaConcepto) {
								if ($sinCargoOld === 'S' || $sinCargoOld === 'N') {
									$sinCargoItem = $sinCargoOld;
								} elseif (! empty($item->articulo_id) && abs($precioItemNum) < 0.00001) {
									$sinCargoItem = 'S';
								}
							}
							$trNcClass = (! empty($flGeneraNotaDeCredito) ? ' nc-linea-origen' : '')
								.((! empty($flGeneraNotaDeCredito) && ! $marcarDevolverNc) ? ' nc-linea-excluida' : '');
							$pideIvaLinea = empty($item->articulo_id) && (
								$esLineaConcepto
								|| abs($precioItemNum) > 0.00001
								|| trim((string) $textoDetalleMostrar) !== ''
							);
						@endphp
            			<tr class="{{ $layoutItemsPedido ? 'item-pedido' : 'item-factura' }}{{ $esLineaConcepto ? ' item-concepto-venta' : '' }}{{ $pideIvaLinea ? ' item-pide-iva' : '' }}{{ $trNcClass }}"
							data-suma-kilos="{{ $sumaKilosItem ? '1' : '0' }}"
							data-articulo-id="{{ (int) ($item->articulo_id ?? 0) }}"
							data-combinacion-id="{{ (int) ($item->combinacion_id ?? 0) }}"
							data-modulo-id="{{ (int) ($item->modulo_id ?? 0) }}"
							data-talle-id="{{ (int) ($item->talle_id ?? 0) }}"
							data-cantidad-original="{{ number_format((float) $cantidadOriginalNc, 4, '.', '') }}"
							data-cantidad-pendiente="{{ number_format((float) $cantidadPendienteNc, 4, '.', '') }}">
							@if (! empty($flGeneraNotaDeCredito))
							<td class="nc-devolver-col">
								<input type="checkbox" class="nc-devolver" title="Devolver esta l&iacute;nea"
									@if ($marcarDevolverNc)
										checked
									@endif
									@if ($cantidadPendienteNc <= 0)
										disabled
									@endif>
								@if ((int) ($item->modulo_id ?? 0) > 0 || (int) ($item->combinacion_id ?? 0) > 0)
									<button type="button" class="btn-accion-tabla nc-devolver-mismo-modulo tooltipsC" title="Marcar todo el m&oacute;dulo / combinaci&oacute;n">
										<i class="fa fa-th"></i>
									</button>
								@endif
							</td>
							@endif
               				<td class="factura-col-item">
               					<input type="text" name="items[]" class="form-control item" value="{{ $loop->index+1 }}" readonly>
                				@php
                					$listaPrecioLineaForm = $valorOldIndice('listasprecios_id', $idxItem, $item->listaprecio_id ?? '');
                					if (($listaPrecioLineaForm === '' || $listaPrecioLineaForm === null)
                						&& (! empty($flGeneraNotaDeCredito) || ! empty($flGeneraNotaDeDebito))
                					) {
                						$listaPrecioLineaForm = $data->clientes->listaprecio_id
                							?? \App\Support\Ventas\ArticuloListaprecioLineaVentasSupport::resolverListaCabecera(
                								(int) ($data->cliente_id ?? 0)
                							);
                					}
                				@endphp
                				<input type="hidden" name="listasprecios_id[]" class="form-control listaprecio_id" readonly value="{{ $listaPrecioLineaForm }}" />
                				<input type="hidden" name="monedas_id[]" class="form-control moneda_id" readonly value="{{ $valorOldIndice('monedas_id', $idxItem, $item->moneda_id ?? '') }}" />
                				<input type="hidden" name="incluyeimpuestos[]" class="form-control incluyeimpuesto" readonly value="{{ $valorOldIndice('incluyeimpuestos', $idxItem, $item->incluyeimpuesto ?? '') }}" />
                				<input type="hidden" name="ids[]" class="form-control ids" value="{{$item->id??''}}" />
								<input type="hidden" name="loteids[]" class="form-control loteids" value="{{ $item->lotes?->id ?? '' }}" />
								@include('ventas.factura.partials.ot_pedido_campos', [
									'otIdLinea' => $valorOldIndice('ordentrabajo_ids', $idxItem, $item->ordentrabajo_id ?? ''),
									'pedidoCombinacionIdLinea' => $valorOldIndice('pedido_combinacion_ids', $idxItem, $item->pedido_combinacion_id ?? ''),
									'otGrupoIndiceLinea' => $valorOldIndice('ot_grupo_indices', $idxItem, ''),
									'pickingPedidoCombinacionIdLinea' => $valorOldIndice('picking_pedido_combinacion_ids', $idxItem, ''),
									'pickingGrupoIndiceLinea' => $valorOldIndice('picking_grupo_indices', $idxItem, ''),
									'combinacionIdLinea' => $valorOldIndice('combinacion_ids', $idxItem, $item->combinacion_id ?? ''),
									'talleIdLinea' => $valorOldIndice('talle_ids', $idxItem, $item->talle_id ?? ''),
									'moduloIdLinea' => $valorOldIndice('modulo_ids', $idxItem, $item->modulo_id ?? ''),
									'loteStockLinea' => $valorOldIndice('lotes_stock', $idxItem, ''),
									'depositoLinea' => $valorOldIndice('depositos_linea', $idxItem, $item->deposito_id ?? ''),
									'curvaStockLinea' => $valorOldIndice('curvas_stock', $idxItem, ''),
								])
								@if ($layoutItemsPedido)
									<input type="hidden" name="cantidades[]" class="form-control cantidad" value="{{ number_format((float) $kiloItem, 2, '.', '') }}" />
									<input type="hidden" name="descuentos[]" class="form-control descuento" value="{{ number_format($descuentoPctItem, 2, '.', '') }}" />
								@endif
                			</td>
                            <td class="factura-col-articulo">
                                <div class="factura-sku-campo" id="articulo">
                                    <input type="hidden" name="articulo[]" class="form-control iiarticulo" readonly value="{{ $loop->index+1 }}" />
                                    <input type="hidden" class="articulo_id" name="articulo_ids[]" value="{{$item->articulo_id ?? ''}}" >
                                    <input type="hidden" class="concepto_venta_id" name="concepto_venta_ids[]" value="{{ $valorOldIndice('concepto_venta_ids', $idxItem, $item->concepto_venta_id ?? '') }}" >
                                    <input type="hidden" class="articulo_id_previa" name="articulo_id_previa[]" value="{{$item->articulo_id ?? ''}}" >
                                    <input type="hidden" class="articulo_id_previo" name="articulo_id_previo[]" value="{{$item->articulo_id ?? ''}}" >
									<input type="hidden" class="categoria_id" name="categoria_ids[]" value="{{$item->articulos->categoria_id ?? ''}}" >
									<input type="hidden" class="subcategoria_id" name="subcategoria_ids[]" value="{{$item->articulos->subcategoria_id ?? ''}}" >
                                    <button type="button" title="Consulta art&iacute;culos (F1)" class="btn-accion-tabla consultaarticulo tooltipsC" data-solo-facturable="1">
                                            <i class="fa fa-search text-primary"></i>
                                    </button>
                                    <button type="button" title="Concepto sin artículo (F1). Después complete el detalle y el precio." class="btn-accion-tabla consultaconceptoventa tooltipsC">
                                            <i class="fa fa-file-text-o text-info"></i>
                                    </button>
                                    <input type="text" class="codigoarticulo codigoarticulolocal form-control" name="codigoarticulos[]" value="{{ $codigoItemMostrar }}" >
                                    <input type="hidden" class="codigo_previo_articulo" name="codigo_previo_articulos[]" value="{{ $codigoItemMostrar }}" >
                                </div>
                            </td>		
                            <td class="factura-col-detalle">
								@if ($esLineaConcepto && $grillaSoloConcepto)
                                <textarea class="descripcionarticulo form-control factura-detalle-concepto" name="descripcionarticulos[]" rows="2" placeholder="Detalle (ej. AUTO FIAT UNO dominio XXX)">{{ $textoDetalleMostrar }}</textarea>
								@else
                                <input type="text" class="descripcionarticulo form-control" name="descripcionarticulos[]" value="{{ $textoDetalleMostrar }}" @if($layoutItemsPedido && ! $esLineaConcepto) readonly @endif>
								@endif
								<textarea name="leyendas_linea[]" class="d-none factura-ta-leyenda-linea" aria-hidden="true">{{ $leyendaLineaItem }}</textarea>
								<div class="factura-leyenda-badge" title="{{ $leyendaLineaItem }}">{{ $leyendaLineaItem !== '' ? $leyendaLineaItem : '' }}</div>
								<div class="factura-ot-badge"></div>
								@if ($extraNcTexto !== '' || $combinacionIdNc > 0)
									<div class="nc-linea-meta">
										@if ($extraNcTexto !== '')
											<span class="nc-linea-extra">{{ $extraNcTexto }}</span>
										@endif
										@if ($combinacionIdNc > 0)
											<a href="{{ route('combinacion.edit', ['id' => $combinacionIdNc]) }}"
												class="btn-accion-tabla nc-consultar-color tooltipsC"
												target="_blank"
												rel="noopener"
												title="{{ $consultaColorNcTitle }}">
												<i class="fa fa-paint-brush"></i>
											</a>
										@endif
									</div>
								@endif
                            </td>
							<td class="factura-col-iva">
								@include('ventas.factura.partials.select_iva_linea', [
									'impuestoIdSeleccionado' => $valorOldIndice('impuesto_ids', $idxItem, $item->impuesto_id ?? optional($conceptoItem)->impuesto_id ?? 0),
								])
							</td>
							@if ($layoutItemsPedido)
							<td class="factura-col-umd">
								<select name="unidadmedida_ids[]" data-placeholder="Unidad de Medida" class="unidadmedida_id form-control" data-fouc>
									@foreach($unidadmedida_query as $key => $value)
										@if ((int) $value['id'] == (int) $unidadMedidaIdItem)
											<option value="{{ $value['id'] }}" selected="select">{{ $value['abreviatura'] }}</option>
										@else
											<option value="{{ $value['id'] }}">{{ $value['abreviatura'] }}</option>
										@endif
									@endforeach
								</select>
								<input type="hidden" name="unidadmedidas[]" class="form-control unidadmedida" value="{{ $unidadMedidaAbrevItem }}" />
							</td>
							<td class="factura-col-caja">
								<input type="text" name="cajas[]" class="form-control caja" value="{{ number_format((float) $cajaItem, 2, '.', '') }}" @if($esLineaConcepto || ! empty($flGeneraNotaDeDebito)) readonly @endif />
							</td>
							<td class="factura-col-pieza">
								<input type="text" name="piezas[]" class="form-control pieza" value="{{ number_format((float) $piezaItem, 2, '.', '') }}" @if($esLineaConcepto || ! empty($flGeneraNotaDeDebito)) readonly @endif />
							</td>
							<td class="factura-col-kilo">
								<input type="text" name="kilos[]" class="form-control kilo" value="{{ number_format((float) $kiloItem, 2, '.', '') }}" @if($esLineaConcepto) title="Cantidad" placeholder="Cant." @endif @if(! empty($flGeneraNotaDeDebito)) readonly @endif />
							</td>
							<td class="factura-col-descuento">
								<select name="descuentoventa_ids[]" data-placeholder="Descuento" class="descuentoventa_id form-control" data-fouc>
									<option value="">-Descuento-</option>
									@foreach($descuentoventa_query as $key => $value)
										@if ((string) $value->id === (string) $descuentoVentaIdItem)
											<option value="{{ $value->id }}" selected="select">{{ $value->nombre }}</option>
										@else
											<option value="{{ $value->id }}">{{ $value->nombre }}</option>
										@endif
									@endforeach
								</select>
								<input type="hidden" name="descuentoventaanterior_ids[]" class="form-control descuentoventaanterior_id" value="{{ $descuentoVentaIdItem }}" />
							</td>
							@else
							<td class="factura-col-cantidad">
								@php
									$cantidadLinea = $numeroOldIndice('cantidades', $idxItem, optional($item)->cantidad ?? 0);
									if (! empty($flGeneraNotaDeDebito)) {
										$cantidadLinea = abs($cantidadLinea);
									}
								@endphp
								<input type="text" name="cantidades[]" class="form-control cantidad" value="{{ number_format($cantidadLinea, 2) }}" @if(! empty($flGeneraNotaDeDebito)) readonly @endif />
                			</td>		
							<td class="factura-col-descuento">
								<input type="text" name="descuentos[]" class="form-control descuento" value="{{ number_format($numeroOldIndice('descuentos', $idxItem, optional($item)->descuento ?? 0), 2) }}" @if(! empty($flGeneraNotaDeDebito)) readonly @endif />
                			</td>
							@endif								
                			<td class="factura-col-precio">
								@php
									$precioLineaMostrar = \App\Support\Ventas\VentaNotaCreditoPrecioLiteralSupport::formatLiteral(
										$valorOldIndice('precios', $idxItem, optional($item)->precio ?? 0)
									);
									$precioLineaEditableNc = ! empty($puedeModificarPrecioNc);
									$precioLineaEditableFac = ! empty($puedeModificarPrecioFactura);
									$precioLineaReadonly = ! $esLineaConcepto && ! $precioLineaEditableNc && ! $precioLineaEditableFac;
								@endphp
                				<input
									type="text"
									style="text-align: right;"
									name="precios[]"
									class="form-control precio{{ $precioLineaEditableNc ? ' precio-nc-editable' : '' }}{{ $precioLineaEditableFac ? ' precio-factura-editable' : '' }}"
									value="{{ $precioLineaMostrar }}"
									data-precio-origen="{{ $precioLineaMostrar }}"
									@if ($precioLineaEditableNc)
										title="Precio editable en la nota de crédito"
									@elseif ($precioLineaEditableFac)
										title="Precio editable en la factura"
									@endif
									@if ($precioLineaReadonly)
										readonly
									@endif
								/>
                			</td>							
                			<td class="text-nowrap factura-col-acciones">
								<button type="button" title="Leyenda / comentario de la l&iacute;nea" class="btn-accion-tabla factura-abrir-leyenda-linea tooltipsC{{ $leyendaLineaItem !== '' ? ' tiene-leyenda' : '' }}">
									<i class="fa fa-align-left"></i>
								</button>
								@include('ventas.factura.partials.boton_ot_pedido')
								@include('ventas.factura.partials.boton_picking_pedido')
								@include('ventas.factura.partials.boton_stock_lote')
								@include('ventas.factura.partials.boton_nc_sin_factura')
								@if (empty($flGeneraNotaDeDebito))
								<button type="button" title="Elimina esta l&iacute;nea" class="btn-accion-tabla eliminar tooltipsC">
                            		<i class="fa fa-times-circle text-danger"></i>
								</button>
								@endif
								@if ($layoutItemsPedido && can('entregar-articulo-sin-cargo-pedido-venta', false) && empty($flGeneraNotaDeCredito) && ! $esLineaConcepto)
									<button type="button" title="Art&iacute;culo sin cargo" style="padding:0;" class="btn-accion-tabla botonsincargo tooltipsC">
										<i class="fa fa-gift {{ $sinCargoItem === 'S' ? 'text-success' : 'text-primary' }}"></i>
									</button>
								@endif
								@if ($layoutItemsPedido)
									<input type="hidden" name="sincargos[]" class="form-control sincargo" value="{{ $sinCargoItem }}" />
								@endif
                			</td>
                		</tr>
           			@endforeach
				@endif
       		</tbody>
       	</table>
		</div>
		@if ($layoutItemsPedido)
			<input type="hidden" id="categoria_secos_id" class="form-control" value="{{config('cliente.CATEGORIA_SECOS_ID')}}" />
			<input type="hidden" id="subcategoria_maquina_id" class="form-control" value="{{config('cliente.SUBCATEGORIA_MAQUINA_ID')}}" />
			<input type="hidden" id="subcategoria_tira_id" class="form-control" value="{{config('cliente.SUBCATEGORIA_TIRA_ID')}}" />
			<input type="hidden" id="topedescuento" class="form-control" value="{{config('cliente.TOPE_DESCUENTO')}}" />
			@include('ventas.factura.template_bierzo')
		@else
			@include('ventas.factura.template')
		@endif
	    <div class="mb-3">
			@if (empty($flGeneraNotaDeDebito))
        	<button type="button" id="agrega_renglon" class="btn btn-outline-primary btn-sm factura-carga-bloqueable">
				<i class="fa fa-plus"></i> Agregar rengl&oacute;n
			</button>
			@endif
			@include('ventas.factura.partials.boton_copiar_items')
			<small class="form-text text-muted d-inline-block ml-2">
				Mercader&iacute;a: lupa o F1 en el c&oacute;digo. Comentario de la l&iacute;nea: &iacute;cono de p&aacute;rrafo (como en OC). Sin art&iacute;culo: en cada rengl&oacute;n con precio eleg&iacute; la al&iacute;cuota (Exento, 10,5% o 21%). El &iacute;cono de documento, o F1 en el detalle, carga un concepto.
				@if (\App\Support\Configuracion\EntornoEmpresaSupport::esFerli() && empty($flGeneraNotaDeCredito) && empty($flGeneraNotaDeDebito) && empty($modoNc))
					OT de un pedido: &iacute;cono #. Picking pendiente: &iacute;cono de lista. Lote y curva: &iacute;cono de cubos.
				@endif
				@if (\App\Support\Configuracion\EntornoEmpresaSupport::esFerli() && ! empty($modoNc))
					NC sin factura: &iacute;cono de cubos para combinaci&oacute;n y talles (sube stock).
				@endif
				@if ($layoutItemsPedido && can('entregar-articulo-sin-cargo-pedido-venta', false) && empty($flGeneraNotaDeCredito))
					Regalo: &iacute;cono de regalo (art&iacute;culo sin cargo).
				@endif
			</small>
		</div>
		@if ($layoutItemsPedido)
		<div class="d-flex flex-wrap align-items-center mb-3" id="factura-totales-cantidad" style="gap: 1.25rem;">
			<div class="d-flex align-items-center">
				<label for="totalcajasfactura" class="mb-0 mr-2 font-weight-bold">Total cajas</label>
				<input type="text" id="totalcajasfactura" class="form-control form-control-sm text-right font-weight-bold" style="width: 7rem;" readonly value="0.00">
			</div>
			<div class="d-flex align-items-center">
				<label for="totalunidadesfactura" class="mb-0 mr-2 font-weight-bold">Total unidades</label>
				<input type="text" id="totalunidadesfactura" class="form-control form-control-sm text-right font-weight-bold" style="width: 7rem;" readonly value="0.00">
			</div>
			<div class="d-flex align-items-center">
				<label for="totalkilosfactura" class="mb-0 mr-2 font-weight-bold">Total kilos</label>
				<input type="text" id="totalkilosfactura" class="form-control form-control-sm text-right font-weight-bold" style="width: 7rem;" readonly value="0.00">
			</div>
		</div>
		@endif
		<div class="row">
			<div class="col-sm-6">
				@if (\App\Support\Configuracion\EntornoEmpresaSupport::esFerli())
					@php
						$cantidadBultoMostrada = old('cantidadbulto', $data->cantidadbulto ?? '');
						if ($cantidadBultoMostrada === 0 || $cantidadBultoMostrada === '0') {
							$cantidadBultoMostrada = '';
						}
					@endphp
					<div class="form-group mb-2 d-flex align-items-center">
						<label for="cantidadbulto" class="mb-0 mr-2 font-weight-bold">Cantidad de bultos</label>
						<input type="number" id="cantidadbulto" name="cantidadbulto" class="form-control form-control-sm"
							style="max-width:6rem;" value="{{ $cantidadBultoMostrada }}" min="0" step="1" inputmode="numeric">
					</div>
				@endif
               	<!-- textarea -->
			   <div class="form-group" id="div_leyendafacturacion">
	                <label>Leyendas</label>
    	            <textarea id="leyendafactura" name="leyendafactura" class="form-control factura-carga-bloqueable" cols="80" rows="6" placeholder="Leyendas de factura ...">{{$data->leyenda ?? ''}}</textarea>
            	</div>
			</div>
			<div class="col-sm-6">
				@if (\App\Support\Configuracion\EntornoEmpresaSupport::esFerli())
					<div class="form-group mb-2 d-flex align-items-center justify-content-end">
						<label for="TotalCantidadFactura" class="mb-0 mr-2 font-weight-bold">
							@if (! empty($flGeneraNotaDeCredito))
								Pares a devolver
							@else
								Total pares
							@endif
						</label>
						<input type="text" id="TotalCantidadFactura" name="TotalCantidadFactura" class="form-control form-control-sm text-right font-weight-bold" style="max-width:6rem;" readonly value="" />
						@if (! empty($flGeneraNotaDeCredito))
							<span id="nc-pares-factura" class="text-muted small ml-2"></span>
						@endif
					</div>
				@endif
				<div class="form-group mb-2 d-flex align-items-center justify-content-end">
					<label for="descuentopie_abajo" class="mb-0 mr-2 font-weight-bold">Dto. pie</label>
					<input type="number" id="descuentopie_abajo" class="form-control form-control-sm text-right"
						style="max-width:6rem;" step="0.01" inputmode="decimal"
						value="{{ $data->descuento ?? '' }}"
						title="Mismo descuento de pie de arriba. Se aplica al comprobante."
						@if (! empty($flGeneraNotaDeDebito)) readonly @endif>
					<span class="ml-1">%</span>
				</div>
				<table class="table table-sm table-bordered" id="total-factura-table">
					<thead style="background:#85C1E9;color:#17202A;">
						<tr>
							<th style="width: 25%;">Concepto</th>
							<th style="width: 10%;">Tasa</th>
							<th style="width: 15%;">Importe</th>
						</tr>
					</thead>
					<tbody id="tbody-tabla-total-factura">
						@php
							$filasPieFactura = [];
							foreach ($data->venta_impuestos ?? [] as $impuestoPie) {
								$filasPieFactura[] = [
									'concepto' => $impuestoPie->concepto,
									'tasa' => $impuestoPie->tasa,
									'importe' => $impuestoPie->importe,
									'baseimponible' => $impuestoPie->baseimponible,
									'provincia_id' => $impuestoPie->provincia_id,
									'impuesto_id' => $impuestoPie->impuesto_id,
								];
							}
							if (\App\Support\Configuracion\EntornoEmpresaSupport::esElBierzo() && $filasPieFactura !== []) {
								$filasPieFactura = \App\Support\Ventas\LogisticaBierzoSupport::prepararConceptosTotalesParaImpresion($filasPieFactura);
							}
						@endphp
						@if ($filasPieFactura !== [])
							@foreach ($filasPieFactura as $filaPie)
								@php $impuesto = (object) $filaPie; @endphp
								<tr class="item-total-factura">
									<td>
										<input type="text" style="" class="conceptototal form-control" name="conceptototales[]" value="{{$impuesto->concepto}}" readonly>
									</td>	
									<td>
										@if ($impuesto->tasa != 0)
											<input type="text" style="text-align:right;" name="tasatotales[]" class="form-control tasatotal" value="{{ number_format($impuesto->tasa, 2, ',', '.') }}" readonly/>
										@else
											<input type="text" style="text-align:right;" name="tasatotales[]" class="form-control tasatotal" value="" readonly/>
										@endif
									</td>			
									<td>
										@if ($impuesto->concepto == 'Total')
											<input type="text" style="text-align:right; font-weight: bold;" name="montototales[]" class="form-control importetotal" value="{{ number_format($impuesto->importe, 2, ',', '.') }}" readonly/>
										@else
											<input type="text" style="text-align:right;" name="montototales[]" class="form-control importetotal" value="{{ number_format($impuesto->importe, 2, ',', '.') }}" readonly/>
										@endif
										<input type="hidden" name="baseimponibles[]" class="baseimponible" value="{{$impuesto->baseimponible}}"/>
										<input type="hidden" name="provincia_ids[]" class="provincia_id" value="{{$impuesto->provincia_id}}"/>
										<input type="hidden" name="impuestototal_ids[]" class="impuestototal_id" value="{{$impuesto->impuesto_id}}"/>
									</td>
								</tr>
							@endforeach
						@endif
					</tbody>
				</table>
			</div>                        
		</div>
		<div class="row col-md-12" id="datos_exportacion" style="display: none">
			<div class="col-md-6">
				<div class="form-group" id="div_leyendaexportacion">
                	<label>Leyenda Exportaci&oacute;n</label>
                	<textarea id="leyendaexportacion" name="leyendaexportacion" class="form-control" cols="90" rows="6" placeholder="Leyendas de exportación ..."></textarea>
				</div>
			</div>
			<div class="col-md-4">
				<div class="form-group row" id="div_incoterm">
					<label for="incoterm_id" class="col-lg-4 control-label text-right pr-2 requerido">Condiciones de venta (incoterms)</label>
					<select name="incoterm_id" id="incoterm_id" data-placeholder="Incoterms" class="col-lg-6 form-control required" data-fouc>
					</select>
				</div>
				<div class="form-group row" id="div_formapago">
					<label for="formapago_id" class="col-lg-4 control-label text-right pr-2 requerido">Forma de pago</label>
					<select name="formapago_id" id="formapago_id" data-placeholder="Forma de pago" class="col-lg-6 form-control required" data-fouc>
					</select>
				</div>
				<div class="form-group row" id="div_mercaderia">
					<label for="mercaderia" class="col-lg-4 control-label text-right pr-2">Mercader&iacute;a</label>
					<input type="text" class="col-lg-6 form-control" id="mercaderia" name="mercaderia" value="" maxlength="60" title="Descripci&oacute;n corta del tipo de mercader&iacute;a">
				</div>
			</div>
        </div>
    </div>
</div>
</div>
<input type="hidden" id="csrf_token" class="form-control" value="{{csrf_token()}}" />
<input type="hidden" id="tipotransacciondefault_id" name="tipotransacciondefault_id" class="form-control" value="{{$tipotransacciondefault_id}}" />
<input type="hidden" id="puntoventaremitodefault_id" class="form-control" value="{{ $puntoventaremitodefault_id ?? '' }}">
<input type="hidden" id="modofacturacion" name="modofacturacion" class="form-control" value="{{$data->puntoventas->modofacturacion ?? ''}}" />
<input type="hidden" id="ordenventa_id" name="ordenventa_id" class="form-control" value="{{$data->ordenventa_id ?? ''}}" />
<input type="hidden" id="estadocliente" value="{{ $data->clientes->estado ?? '' }}">
@php
	$ncPercepcionesOrigen = ['filas' => [], 'neto' => 0, 'jurisdiccion_buenos_aires' => 902, 'jurisdiccion_caba' => 901, 'fecha_origen' => null];
	if (! empty($flGeneraNotaDeCredito) && (int) ($data->id ?? 0) > 0) {
		$ncPercepcionesOrigen = \App\Support\Ventas\NotaCreditoPercepcionIibbSupport::payloadPreview((int) $data->id);
	}
@endphp
<script>
window.ncPercepcionesOrigen = @json($ncPercepcionesOrigen);
</script>

<div class="modal fade" id="modalFacturaLeyendaLinea" tabindex="-1" role="dialog" aria-labelledby="modalFacturaLeyendaLineaLabel" aria-hidden="true">
	<div class="modal-dialog modal-lg" role="document">
		<div class="modal-content">
			<div class="modal-header py-2">
				<h5 class="modal-title" id="modalFacturaLeyendaLineaLabel">Leyenda de la l&iacute;nea</h5>
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
			</div>
			<div class="modal-body">
				<p class="small text-muted mb-2">Texto adicional de esta l&iacute;nea de art&iacute;culo (aparece debajo en el comprobante).</p>
				<textarea id="factura_leyenda_linea_editor" class="form-control" rows="6" placeholder="Comentario o leyenda de esta l&iacute;nea…"></textarea>
			</div>
			<div class="modal-footer py-2">
				<button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
				<button type="button" class="btn btn-primary btn-sm" id="factura_leyenda_linea_guardar">Guardar</button>
			</div>
		</div>
	</div>
</div>

<div class="modal fade" id="modalFacturaConceptoTags" tabindex="-1" role="dialog" aria-labelledby="modalFacturaConceptoTagsLabel" aria-hidden="true" data-backdrop="static">
	<div class="modal-dialog" role="document">
		<div class="modal-content">
			<div class="modal-header py-2">
				<h5 class="modal-title" id="modalFacturaConceptoTagsLabel">Completar detalle del concepto</h5>
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
			</div>
			<div class="modal-body">
				<p class="small text-muted mb-2">Complete los datos para armar el texto ARCA de la l&iacute;nea.</p>
				<div id="factura_concepto_tags_campos"></div>
				<div class="form-group mb-0 mt-3">
					<label class="small font-weight-bold">Vista previa</label>
					<textarea id="factura_concepto_tags_preview" class="form-control" rows="3" readonly></textarea>
					<small class="text-muted" id="factura_concepto_tags_aviso_largo"></small>
				</div>
			</div>
			<div class="modal-footer py-2">
				<button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancelar</button>
				<button type="button" class="btn btn-primary btn-sm" id="factura_concepto_tags_aplicar">Aplicar al detalle</button>
			</div>
		</div>
	</div>
</div>
@include('ventas.factura.partials.modal_ot_pedido')
@include('ventas.factura.partials.modal_picking_pedido')
@include('ventas.factura.partials.modal_copiar_items')
@include('ventas.factura.partials.modal_nc_sin_factura')
@include('ventas.factura.partials.modal_stock_lote')
@if (\App\Support\Configuracion\EntornoEmpresaSupport::esFerli())
@include('includes.stock.modalconsultacombinacion')
@endif
@include('ventas.factura.modal')
@include('ventas.factura.templatetotalfactura')
@include('includes.stock.modalconsultaarticulo')
@include('includes.stock.modalconsultadeposito')
@include('includes.ventas.modalconsultacliente')
@include('includes.ventas.modal_aviso_cliente_emite_nc')
@include('includes.ventas.modalconsultavendedor')
@include('includes.ventas.modalconsultatransporte')
@include('includes.ventas.modalconsultaconceptoventa')
@include('includes.ventas.modalconsultacontratoventa')
@include('includes.ventas.modalconsultafactura_referencia')
@include('includes.ventas.modalconsultafacturas_articulo')
<script src="{{ asset('assets/pages/scripts/ventas/contrato_venta/consulta.js') }}" type="text/javascript"></script>
