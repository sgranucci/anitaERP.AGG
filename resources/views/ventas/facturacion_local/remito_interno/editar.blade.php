@extends("theme.$theme.layout")
@section('titulo')
    Remito interno Nº {{ $data->numero }}
@endsection
@section('scripts')
<script>
window.RI_CFG = {
    urls: {
        buscar: @json(route('api_buscar_articulo_remito_interno')),
        variantes: @json(url('ventas/facturacion-local/remitos-internos/api/variantes')),
        precio: @json(route('api_precio_remito_interno')),
        actualizar: @json(route('actualizar_remito_interno', $data->id)),
        confirmar: @json(route('confirmar_remito_interno', $data->id))
    },
    csrf: @json(csrf_token()),
    editable: @json((bool) ($editable ?? false)),
    usocuentacajaLocalId: @json((int) ($usocuentacajaLocalId ?? 0))
};
</script>
<script src="{{ asset('assets/pages/scripts/caja/cuentacaja/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/caja/cuentacaja/consulta.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/admin/crear.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/facturacion_local/remito_interno/form.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/ventas/facturacion_local/remito_interno/form.js')) ?: time() }}"></script>
@if ($puede_cambiar_medio_pago ?? false)
    @include('ventas.facturacion_local.remito_interno.partials.script_cambiar_medio_pago')
@endif
@endsection

@php
    use App\Support\Ventas\FacturacionLocal\RemitoInternoEstadosSupport;
    use App\Support\Ventas\FacturacionLocal\RemitoInternoTiposSupport;
@endphp

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        @include('includes.form-error')
        <div class="card card-primary">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
                <h3 class="card-title mb-0">
                    Remito interno Nº {{ $data->numero }}
                    <small class="ml-2 text-white-50">{{ RemitoInternoEstadosSupport::etiqueta($data->estado) }}</small>
                </h3>
                <div class="card-tools ml-auto d-flex flex-wrap align-items-center justify-content-end">
                    @if ($puede_cambiar_medio_pago ?? false)
                        <button type="button"
                                class="btn btn-outline-warning btn-sm mr-1 js-ri-cambiar-medio-pago"
                                data-remito-id="{{ $data->id }}"
                                title="Cambiar cuenta de caja del cobro (sin modificar montos)">
                            <i class="fa fa-exchange-alt"></i> Cambiar medio de pago
                        </button>
                    @endif
                    @if ($data->estado !== RemitoInternoEstadosSupport::BORRADOR && can('pdf-remito-interno-facturacion-local', false))
                        <a href="{{ route('pdf_remito_interno', $data->id) }}" class="btn btn-outline-light btn-sm mr-1" target="_blank" rel="noopener">
                            <i class="fa fa-file-pdf-o"></i> PDF
                        </a>
                    @endif
                    <a href="{{ route('facturacion_local_remitos_internos') }}" class="btn btn-outline-light btn-sm">
                        <i class="fa fa-reply-all"></i> Volver al listado
                    </a>
                </div>
            </div>

            @if ($editable)
            <form action="{{ route('actualizar_remito_interno', $data->id) }}" method="POST" id="form-remito-interno" class="form-horizontal" autocomplete="off" data-enter-campos="1">
                @csrf
                @method('PUT')
                <div class="card-body">
                    @include('ventas.facturacion_local.remito_interno.partials.form', [
                        'data' => $data,
                        'locales' => $locales,
                        'editable' => true,
                    ])
                </div>
            </form>
            @else
            <div class="card-body">
                @include('ventas.facturacion_local.remito_interno.partials.form', [
                    'data' => $data,
                    'locales' => $locales,
                    'editable' => false,
                ])
            </div>
            @endif

            @php
                $puedeAnular = in_array($data->estado, [RemitoInternoEstadosSupport::BORRADOR, RemitoInternoEstadosSupport::CONFIRMADO], true)
                    && can('anular-remito-interno-facturacion-local', false);
                $esRex = RemitoInternoTiposSupport::normalizar((string) $data->tipo) === RemitoInternoTiposSupport::REX;
            @endphp
            @if ($editable || $puedeAnular)
            <div class="card-footer">
                <div class="d-flex flex-wrap justify-content-end align-items-center">
                    @if ($puedeAnular)
                        <form action="{{ route('anular_remito_interno', $data->id) }}" method="POST" class="d-inline mr-2"
                              onsubmit="return confirm('{{ $data->estado === RemitoInternoEstadosSupport::CONFIRMADO ? ($esRex ? '¿Anular remito y revertir stock y cobro?' : '¿Anular remito y revertir el stock?') : '¿Anular este borrador? No tiene movimiento de stock.' }}');">
                            @csrf
                            <button type="submit" class="btn btn-outline-danger">
                                <i class="fa fa-times"></i> Anular
                            </button>
                        </form>
                    @endif
                    @if ($editable && can('confirmar-remito-interno-facturacion-local', false))
                        <button type="button" class="btn btn-success mr-2" id="ri-btn-confirmar"
                                data-confirm="{{ $esRex ? '¿Confirmar REX, salir stock y registrar cobro en caja (sin venta/contabilidad)?' : '¿Confirmar remito y generar movimiento de stock?' }}">
                            <i class="fa fa-check"></i> Confirmar
                        </button>
                    @endif
                    @if ($editable)
                        <button type="submit" class="btn btn-primary" form="form-remito-interno">
                            <i class="fa fa-save"></i> Actualizar
                        </button>
                    @endif
                </div>
            </div>
            @endif
        </div>
    </div>
</div>
@if ($puede_cambiar_medio_pago ?? false)
    @include('ventas.facturacion_local.remito_interno.partials.modal_cambiar_medio_pago')
@endif
@endsection
