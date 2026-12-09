@extends("theme.$theme.layout")
@section('titulo')
    Novedades de liquidaci&oacute;n
@endsection

@section("scripts")
<script src="{{asset("assets/pages/scripts/admin/crear.js")}}" type="text/javascript"></script>
<script>
window.empleadoSueldosConsultaUrls = {
    buscar: @json(route('consulta_operativa_empleado_sueldos')),
    resolver: @json(route('resolver_operativo_empleado_sueldos'))
};
</script>
<script src="{{ asset('assets/pages/scripts/sueldos/empleado/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/sueldos/empleado/consulta.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/sueldos/concepto/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/sueldos/concepto/consulta.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/sueldos/liquidacion/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/sueldos/liquidacion/consulta.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/sueldos/novedad/form.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/sueldos/novedad/form.js')) ?: time() }}"></script>
@endsection

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title">Editar novedad #{{ $data->id }}</h3>
                <div class="card-tools">
                    <a href="{{route('consultar_novedad_sueldos')}}" class="btn btn-outline-info btn-sm">
                        <i class="fa fa-fw fa-reply-all"></i> Volver al listado
                    </a>
                </div>
            </div>
            <form action="{{route('actualizar_novedad_sueldos', ['id' => $data->id])}}" id="form-general" class="form-horizontal form--label-right" method="POST" autocomplete="off">
                @csrf @method('PUT')
                <div class="card-body">
                    @include('sueldos.novedad.form', ['data' => $data])
                </div>
                <div class="card-footer">
                    <div class="row">
                        <div class="col-lg-3"></div>
                        <div class="col-lg-6">
                            @include('includes.boton-form-editar')
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@include('includes.sueldos.modalconsultaempleado_sueldos')
@include('includes.sueldos.modalconsultaconcepto_sueldos')
@include('includes.sueldos.modalconsultaliquidacion_sueldos')
@endsection
