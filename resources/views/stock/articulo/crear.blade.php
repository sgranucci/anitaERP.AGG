@extends("theme.$theme.layout")
@section('titulo')
    Artículos
@endsection

@section("scripts")
<script src="{{asset("assets/pages/scripts/admin/crear.js")}}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/stock/articulo/contable.js")}}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/stock/articulo/consulta.js")}}" type="text/javascript"></script>
<script src="{{asset("assets/pages/scripts/contable/cuentacontable/consulta.js")}}" type="text/javascript"></script>
<script src="{{asset('assets/pages/scripts/stock/articulo/crear.js')}}?v={{ @filemtime(public_path('assets/pages/scripts/stock/articulo/crear.js')) ?: time() }}" type="text/javascript"></script>
@if (can('editar-compras-articulos', false) || can('actualizar-compras-articulos', false))
<script src="{{ asset('assets/pages/scripts/compras/proveedor/consulta.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/articulo/proveedores.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/articulo/proveedores.js')) ?: time() }}" type="text/javascript"></script>
@endif
@if (config('app.empresa') == 'INTERFORMING')
<script src="{{ asset('assets/pages/scripts/stock/sifab_maestro/consulta.js') }}?v=20260727" type="text/javascript"></script>
@endif
@if (config('app.empresa') == 'EL BIERZO')
<script src="{{ asset('assets/pages/scripts/stock/codigosenasa/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/codigosenasa/consulta.js')) ?: time() }}" type="text/javascript"></script>
@endif
@if (\App\Support\Stock\ArticuloMarketplaceGrillaSupport::uiActiva())
<script src="{{ asset('assets/pages/scripts/stock/combinacion/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/combinacion/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/stock/articulo/marketplace.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/articulo/marketplace.js')) ?: time() }}" type="text/javascript"></script>
@endif
@if (\App\Support\Logistica\ArticuloCatalogoLogisticaSupport::uiActiva())
<script src="{{ asset('assets/pages/scripts/contable/centrocosto/consulta.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/admin/usuario/consulta.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/logistica/catalogo.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/logistica/catalogo.js')) ?: time() }}" type="text/javascript"></script>
@endif
@if (can('listar-formula-articulo', false) || can('listar-articulos', false))
<script>
window.consultaFormulaArticuloConfig = {
    urlResolverBase: @json(url('stock/formula-articulo/resolver-por-articulo')),
    urlFormulaBase: @json(url('stock/formula-articulo')),
    puedeEditar: @json(can('editar-formula-articulo', false))
};
</script>
<script src="{{ asset('assets/pages/scripts/stock/articulo/formula-modal.js') }}" type="text/javascript"></script>
@endif
@if (\App\Support\Stock\ArticuloWaitrySupport::puedeOperar())
<script src="{{ asset('assets/pages/scripts/stock/articulo/waitry.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/articulo/waitry.js')) ?: time() }}" type="text/javascript"></script>
@endif
@endsection

@section('contenido')
@php
    $volverListadoUrl = route('articulo', $filtrosQuery ?? []);
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title">Crear Artículo</h3>
                <div class="card-tools">
                    @if (isset($urlOrigen))
                        <a href="javascript:history.back()" class="btn btn-outline-info btn-sm">
                            <i class="fa fa-fw fa-reply-all"></i> Volver atrás
                        </a>
                    @else
                        <a href="{{ $volverListadoUrl }}" class="btn btn-outline-info btn-sm">
                            <i class="fa fa-fw fa-reply-all"></i> Volver al listado
                        </a>
                    @endif
                </div>
            </div>
            <form action="{{ route('guardar_articulo', $filtrosQuery ?? []) }}" id="form-general" enctype="multipart/form-data" class="form-horizontal form--label-right" method="POST" autocomplete="off">
                @csrf
                @include('stock.articulo.partials.tabs_header', [
                    'tabsArticuloActiva' => 'datos',
                    'mostrarPartesUnicas' => false,
                ])
                <div class="card-body" style="padding-bottom: 0; padding-top: 5px;">
                    @include('stock.articulo.form')
                    @include('stock.articulo.form2')
                    @include('stock.articulo.form3')
                    @include('stock.articulo.form4')
                    @include('stock.articulo.form5')
                    @include('stock.articulo.form6')
                    @include('stock.articulo.form7')
                    @if (can('editar-compras-articulos', false) || can('actualizar-compras-articulos', false))
                        @include('stock.articulo.form8')
                    @endif
                    @include('stock.articulo.form10_marketplace')
                    @include('stock.articulo.form11_catalogo_logistica')
                    @if (\App\Support\Stock\ArticuloDatoImportacionSupport::uiActiva())
                        @include('stock.articulo.form13_dato_importacion')
                    @endif
                </div>
                <div class="card-footer">
                	<div class="row">
                        @include('includes.boton-form-crear')
            		</div>
            	</div>
            </form>
        </div>
    </div>
</div>
@include('includes.contable.modalconsultacuentacontable')
@include('stock.formula_articulo.partials.modal_ver_formula_articulo')
@include('includes.stock.modal_articulo_similares_descripcion')
<input type="hidden" id="articulo-buscar-similares-descripcion-url"
    value="{{ route('buscar_similares_descripcion_articulo') }}">
@if (can('editar-compras-articulos', false) || can('actualizar-compras-articulos', false))
@include('includes.compras.modalconsultaproveedor')
@endif
@if (config('app.empresa') == 'INTERFORMING')
@include('includes.stock.modalconsultasifabmaestro')
@endif
@if (config('app.empresa') == 'EL BIERZO')
@include('includes.stock.modalconsultacodigosenasa')
@endif
@if (\App\Support\Stock\ArticuloMarketplaceGrillaSupport::uiActiva())
@include('includes.ventas.modalconsultamarketplace')
@include('includes.stock.modalconsultacombinacion')
<input type="hidden" id="articulo-marketplace-consulta-url" value="{{ route('consulta_marketplace') }}">
<input type="hidden" id="articulo-marketplace-resolver-url" value="{{ route('resolver_marketplace') }}">
<script>
window.otCombinacionesLista = @json($articuloCombinacionesLista ?? []);
</script>
<style>#seleccionartodascombinacionModal{display:none;}</style>
@endif
@if (\App\Support\Logistica\ArticuloCatalogoLogisticaSupport::uiActiva())
@include('includes.contable.modalconsultacentrocosto')
@include('includes.admin.modalconsultausuario')
@include('includes.logistica.modales_catalogo')
@endif
@if (\App\Support\Stock\ArticuloWaitrySupport::puedeOperar())
@include('stock.articulo.partials.modal_waitry')
@endif
@endsection
