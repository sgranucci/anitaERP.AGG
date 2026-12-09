<div class="modal fade" id="facturarPedidoModal" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title" id="exampleModalLabel">Facturaci&oacute;n de Pedido</h5>
            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
            <span aria-hidden="true">&times;</span>
            </button>
        </div>
        <div class="modal-body">
            <form>
                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group row">
                            <label for="fecha" class="col-lg-4 col-form-label requerido">Fecha</label>
                            <div class="col-lg-4">
                                <input type="date" id="fechafactura" name="fechafactura" class="form-control" readonly>
                            </div>
                        </div>
                        <div class="form-group row" id="tipotransaccion">
                            <label for="recipient-name" class="col-lg-4 col-form-label requerido">Tipo de transacci&oacute;n</label>
                            <select name="tipotransaccion_id" id="tipotransaccion_id" data-placeholder="Tipo de transacci&oacute;n" class="col-lg-6 form-control required" data-fouc>
                            </select>
                            <div class="col-lg-8 offset-lg-4">
                                <small id="aviso-tipo-fce" class="form-text text-info d-none"></small>
                            </div>
                        </div>
                        <div class="form-group row" id="puntoventa">
                            <label for="recipient-name" class="col-lg-4 col-form-label requerido">Punto de venta</label>
                            <select name="puntoventa_id" id="puntoventa_id" data-placeholder="Punto de venta" class="col-lg-5 form-control required" data-fouc>
                            </select>
                        </div>
                        <div class="form-group row">
                            <label for="recipient-name" class="col-lg-4 col-form-label">Cliente</label>
                            <input type="text" id="nombrecliente" name="nombrecliente" class="col-lg-7 form-control" value=""></input>
                        </div>
                        <div class="form-group row" id="div-lugarentrega-factura-pedido">
                            <label for="factura_pedido_lugarentrega" id="label-factura-pedido-lugarentrega" class="col-lg-4 col-form-label">Lugar de entrega</label>
                            <div class="col-lg-7">
                                <select id="factura_pedido_cliente_entrega_id" class="form-control mb-1" style="display: none;">
                                    <option value="">-- Seleccionar --</option>
                                </select>
                                <input type="text" id="factura_pedido_lugarentrega" class="form-control" placeholder="Lugar de entrega" autocomplete="off">
                                <small id="aviso-lugarentrega-factura-pedido" class="form-text text-muted"></small>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group row" id="puntoventaremito">
                            <label for="recipient-name" class="col-lg-4 col-form-label requerido">Pto.venta del remito</label>
                            <select name="puntoventaremito_id" id="puntoventaremito_id" data-placeholder="Punto de venta del remito" class="col-lg-5 form-control required" data-fouc>
                            </select>
                        </div>
                        <div class="form-group row" id="actividad_arca">
                            <label for="recipient-name" class="col-lg-4 col-form-label requerido">Actividad</label>
                            <input type="hidden" id="actividad_arcadefault_id" class="form-control" value="{{old('actividad_arcadefault_id', optional(optional($data ?? null)->puntoventas)->actividad_arca_id ?? '')}}" />
                            <select name="actividad_arca_id" id="actividad_arca_id" data-placeholder="Actividad ARCA" class="col-lg-6 form-control required" data-fouc>
                                <option value="">-- Seleccionar Actividad ARCA --</option>
                                @foreach($actividad_arca_query as $key => $value)
                                    @if( (int) $value->id == (int) old('actividad_arca_id', optional($data ?? null)->actividad_arca_id ?? ''))
                                        <option value="{{ $value->id }}" selected="select">{{ $value->nombre }}</option>    
                                    @else
                                        <option value="{{ $value->id }}">{{ $value->nombre }}</option>    
                                    @endif
                                @endforeach					
                            </select>                            
                        </div>
                        <div class="form-group row d-none" id="div-factura-pedido-moneda-cotizacion">
                            <label for="factura_pedido_moneda_id_modal" class="col-lg-4 col-form-label">Moneda</label>
                            <select id="factura_pedido_moneda_id_modal" class="col-lg-4 form-control" title="Moneda de facturación">
                                <option value="">-- Seleccionar --</option>
                                @foreach (($moneda_query ?? []) as $monedaOpt)
                                    <option value="{{ $monedaOpt->id }}"
                                            data-abreviatura="{{ $monedaOpt->abreviatura ?? '' }}">
                                        {{ trim(($monedaOpt->abreviatura ?? '').' — '.($monedaOpt->nombre ?? ''), ' —') }}
                                    </option>
                                @endforeach
                            </select>
                            <label for="factura_pedido_cotizacion_modal" class="col-lg-2 col-form-label text-right pr-2">Cotiz.</label>
                            <input type="number" id="factura_pedido_cotizacion_modal" class="col-lg-2 form-control"
                                   value="" min="0" step="0.000001" title="Cotización de facturación">
                        </div>
                    </div>
                </div>
                <div id="aviso-deposito-facturacion-pedido" class="aviso-deposito-facturacion small text-muted d-none mb-2" role="status" style="font-size: 11px; line-height: 1.3;"></div>
                <div id="alert-preview-factura-pedido" class="alert alert-warning d-none mb-2" role="alert"></div>
                <div class="form-group">
                    <div class="d-flex flex-wrap align-items-center justify-content-between mb-1">
                        <label for="recipient-name" class="col-form-label mb-0">Items a Facturar</label>
                        @if (\App\Support\Ventas\PedidoFacturaFleteSupport::habilitado())
                            <button type="button" class="btn btn-outline-primary btn-sm" id="btn-agregar-flete-factura-pedido" title="Agrega el artículo de flete configurado">
                                <i class="fa fa-truck"></i> Agregar flete
                            </button>
                        @endif
                    </div>
                    <table class="table table-sm" id="factura-pedido-table">
                        <thead>
                            <tr>
                                <th style="width: 15%;">Art&iacute;culo</th>
                                <th style="width: 25%;">Descripción Artículo</th>
                                <th style="width: 8%;">UMD</th>
                                <th class="th-fac-caja" style="width: 10%;">Cajas</th>
                                <th class="th-fac-pieza" style="width: 10%;">Piezas</th>
                                <th class="th-fac-cantidad" style="width: 10%;">Pesada</th>
                                <th style="width: 10%;">Bonificación</th>
                                <th style="width: 10%;">Precio</th>
                            </tr>
                        </thead>
                        <tbody id="tbody-tabla-factura"> 
                        </tbody>
                    </table>
                </div>
                <div id="factura-pedido-descuentos" class="border-top pt-2 mt-1 mb-2">
                    @if (config('app.empresa') == "EL BIERZO")
                        <div class="form-group row mb-1">
                            <label for="descuentopie" class="col-lg-3 col-form-label text-right pr-2">Descuento</label>
                            <div class="col-lg-3">
                                <input type="number" id="descuentopie" name="descuentopie" class="form-control" value="" step="0.01" min="0" title="Descuento al pie. Se carga al terminar los productos.">
                            </div>
                            <input type="hidden" id="descuentolinea" name="descuentolinea" value="">
                            <input type="hidden" id="descuentoimportepie" name="descuentoimportepie" value="">
                        </div>
                    @else
                        <div class="form-group row mb-1">
                            <label for="descuentolinea" class="col-lg-3 col-form-label text-right pr-2">Descuento de l&iacute;nea</label>
                            <div class="col-lg-3">
                                <input type="number" id="descuentolinea" name="descuentolinea" class="form-control" value="" step="0.01">
                            </div>
                        </div>
                        <div class="form-group row mb-1">
                            <label for="descuentopie" class="col-lg-3 col-form-label text-right pr-2">Descuento pie factura</label>
                            <div class="col-lg-3">
                                <input type="number" id="descuentopie" name="descuentopie" class="form-control" value="" step="0.01">
                            </div>
                        </div>
                        <div class="form-group row mb-1">
                            <label for="descuentoimportepie" class="col-lg-3 col-form-label text-right pr-2">Descuento pie importe</label>
                            <div class="col-lg-3">
                                <input type="number" id="descuentoimportepie" name="descuentoimportepie" class="form-control" value="" step="0.01">
                            </div>
                        </div>
                    @endif
                </div>
                <div class="row">
                    <div class="col-sm-6">
                    </div>
                    <div class="col-sm-6">
                        <table class="table table-sm" id="total-factura-pedido-table">
                            <thead>
                                <th style="width: 25%;"></th>
                                <th style="width: 10%;"></th>
                                <th style="width: 15%;"></th>
                            </thead>
                            <tbody id="tbody-tabla-total-factura">

                            </tbody>
                        </table>
                    </div>                        
                </div>
                <div class="form-group row">
                    <label for="cantidadbulto" class="col-lg-4 col-form-label">Cantidad de bultos</label>
                    <input type="number" id="cantidadbulto" name="cantidadbulto" value="" min="0" step="1" inputmode="numeric">
                </div>
                <div class="form-group row" id="div_peso_neto_exportacion" style="display:none;">
                    <label for="peso_neto" class="col-lg-4 col-form-label">Peso neto (KG)</label>
                    <input type="number" id="peso_neto" name="peso_neto" value="" min="0" step="0.01" inputmode="decimal">
                </div>
            </form>
            <!-- textarea -->
            <div class="form-group" id="div_leyendafacturacion">
                <label>Leyenda</label>
                <textarea id="leyendafactura" class="form-control" cols="40" rows="4" placeholder="Leyenda del comprobante..."></textarea>
            </div>
            <div id="datos-exportacion" style="display: none">
                <div class="form-group" id="div_leyendaexportacion">
                    <label>Leyenda exportaci&oacute;n</label>
                    <textarea id="leyendaexportacion" class="form-control" cols="90" rows="4" placeholder="Texto de la factura de exportaci&oacute;n..."></textarea>
                </div>
                <div class="form-group row" id="div_incoterm">
                    <label for="recipient-name" class="col-lg-4 col-form-label requerido">Condiciones de venta (incoterms)</label>
                    <select name="incoterm_id" id="incoterm_id" data-placeholder="Incoterms" class="col-lg-5 form-control required" data-fouc>
                    </select>
                </div>
                <div class="form-group row" id="div_formapago">
                    <label for="recipient-name" class="col-lg-4 col-form-label requerido">Forma de pago</label>
                    <select name="formapago_id" id="formapago_id" data-placeholder="Forma de pago" class="col-lg-5 form-control required" data-fouc>
                    </select>
                </div>
                <div class="form-group row" id="div_mercaderia">
                    <label for="recipient-name" class="col-lg-4 col-form-label">Mercader&iacute;a</label>
                    <input type="text" class="col-lg-5 form-control" id="mercaderia" name="marcaderia" value="" maxlength="60" title="Descripci&oacute;n corta del tipo de mercader&iacute;a (no es la leyenda de la FAE)">
                    <small class="col-lg-12 form-text text-muted">Descripci&oacute;n corta del bien exportado (no reemplaza la leyenda de exportaci&oacute;n).</small>
                </div>
            </div>
            @include('ventas.pedido.templatefacturapedido')
            @include('ventas.pedido.templatetotalitemfacturapedido')
            @include('ventas.pedido.templatetotalfacturapedido')
        </div>
        <div class="modal-footer">
            <button type="button" id="cierraFacturarOrdenTrabajoModal" class="btn btn-secondary" data-dismiss="modal">Cierra</button>
            <button type="button" id="aceptaFacturarOrdenTrabajoModal" class="btn btn-primary" data-padron-accion-factura="1">Genera Factura</button>
        </div>
    </div>
  </div>
</div>
@if (\App\Support\Ventas\PedidoFacturaFleteSupport::habilitado())
    @include('ventas.pedido.partials.modal_agregar_flete')
    <script>
        window.pedidoFacturaFlete = {
            habilitado: true,
            sku: @json(\App\Support\Ventas\PedidoFacturaFleteSupport::skuConfigurado())
        };
    </script>
@endif
