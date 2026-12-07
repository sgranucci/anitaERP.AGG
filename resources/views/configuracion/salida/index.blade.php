@extends("theme.$theme.layout")
@section('titulo')
Salidas
@endsection

@section("scripts")
<script src="{{asset("assets/pages/scripts/admin/index.js")}}" type="text/javascript"></script>
@endsection

<?php use App\Helpers\biblioteca ?>

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title">Salidas</h3>
                <div class="card-tools">
                    <a href="{{route('crear_salida')}}" class="btn btn-outline-secondary btn-sm">
                       	@if (can('crear-salidas', false))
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
                            <th>Ubicaci&oacute;n</th>
                            <th>Usos</th>
                            <th>Comando</th>
                            <th class="width80" data-orderable="false"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($datas as $data)
                        <tr>
                            <td>{{$data->id}}</td>
                            <td>{{$data->nombre}}</td>
                            <td>{{$data->ubicacion}}</td>
                            <td>{{ $data->usos_etiqueta }}</td>
                            <td>
                                @if ($data->sin_impresion)
                                    Sin impresión
                                @elseif ($data->envio_mail)
                                    Mail al cliente
                                @else
                                    {{ $data->comando }}
                                @endif
                            </td>
                            <td>
                       			@if (can('editar-salidas', false))
                                	<a href="{{route('editar_salida', ['id' => $data->id])}}" class="btn-accion-tabla tooltipsC" title="Editar este registro">
                                    <i class="fa fa-edit"></i>
                                	</a>
								@endif
                       			@if (can('borrar-salidas', false))
                                <form action="{{route('eliminar_salida', ['id' => $data->id])}}" class="d-inline form-eliminar" method="POST">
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
