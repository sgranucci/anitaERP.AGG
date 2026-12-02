@extends("theme.$theme.layout")
@section('titulo')
    Editar mapeo actividad ARCA
@endsection

@section('scripts')
<script src="{{ asset('assets/pages/scripts/admin/crear.js') }}" type="text/javascript"></script>
@endsection

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title">Editar mapeo actividad ARCA → ganancias</h3>
                <div class="card-tools">
                    <a href="{{ route('actividad_arca_retencion_ganancia') }}" class="btn btn-outline-info btn-sm">
                        <i class="fa fa-reply-all"></i> Volver al listado
                    </a>
                </div>
            </div>
            <div class="card-body">
                @include('compras.actividad_arca_retencion_ganancia.form')
            </div>
        </div>
    </div>
</div>
@endsection
