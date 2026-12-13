@extends("theme.$theme.layout")
@section('titulo')
    Clientes Congelados
@endsection

@section("scripts")
<script src="{{asset("assets/pages/scripts/admin/index.js")}}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/uif/cliente_congelado_uif/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/uif/cliente_congelado_uif/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script>
    $(function () {
        if (typeof activa_eventos_consultacliente_congelado_uif === 'function') {
            activa_eventos_consultacliente_congelado_uif();
        }
    });
</script>
@endsection

<?php use App\Helpers\biblioteca ?>

@section('contenido')
@include('includes.uif.modalconsultacliente_congelado_uif')
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title">Clientes Congelados</h3>
                <div class="card-tools">
                    @include('includes.uif.boton-manual')
                    <button type="button" class="btn btn-outline-info btn-sm consultacliente_congelado_uif" title="Buscar en el padrón (Enter elige / Consultar abre ABM)">
                        <i class="fa fa-search"></i> Consultar padrón
                    </button>
                    <a href="{{route('crear_importacion_cliente_congelado_uif')}}" class="btn btn-outline-secondary btn-sm">
                       	@if (can('importar-cliente-congelado-uif', false))
                        	<i class="fa fa-fw fa-file-excel"></i> Importa clientes congelados
						@endif
                    </a>                    
                    <a href="{{route('crea_cliente_congelado_uif')}}" class="btn btn-outline-secondary btn-sm">
                       	@if (can('crear-cliente-congelado-uif', false))
                        	<i class="fa fa-fw fa-plus-circle"></i> Nuevo registro
						@endif
                    </a>
                </div>
            </div>
            <div class="card-body table-responsive p-0">
                <table class="table table-striped table-bordered table-hover" id="tabla-data">
                    <thead>
                        <tr>
                            <th class="width20">ID</th>
                            <th>Nombre</th>
                            <th>Nro.Documento</th>
                            <th>Resolución</th>
                            <th>Fecha Caducidad</th>
                            <th class="width80" data-orderable="false"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($datas as $data)
                        <tr>
                            <td>{{$data->id}}</td>
                            <td>{{$data->nombre}}</td>
                            <td>{{$data->numerodocumento}}</td>
                            <td>{{$data->resolucion}}</td>
                            <td>{{date("d/m/Y", strtotime($data->fechacaducidad ?? ''))}}</td>
                            <td>
                       			@if (can('editar-cliente-congelado-uif', false))
                                	<a href="{{route('edita_cliente_congelado_uif', ['id' => $data->id])}}" class="btn-accion-tabla tooltipsC" title="Editar este registro">
                                    <i class="fa fa-edit"></i>
                                	</a>
								@endif
                       			@if (can('borrar-cliente-congelado-uif', false))
                                <form action="{{route('elimina_cliente_congelado_uif', ['id' => $data->id])}}" class="d-inline form-eliminar" method="POST">
                                    @csrf @method("delete")
                                    <button type="submit" class="btn-accion-tabla eliminar tooltipsC" title="Eliminar este registro">
                                        <i class="fa fa-times-circle text-danger"></i>
                                    </button>
                                </form>
								@endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
