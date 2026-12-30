@extends("theme.$theme.layout")
@section('titulo')
    Centros de Costo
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
                <h3 class="card-title">Centros de Costo</h3>
                <div class="card-tools">
                    <a href="{{route('crear_centrocosto')}}" class="btn btn-outline-secondary btn-sm">
                       	@if (can('crear-centro-costo', false))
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
                            <th>Código</th>
                            <th>Abreviatura</th>
                            <th>Grupo</th>
                            <th>Tipo de iva</th>
                            <th class="width80" data-orderable="false"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($datas as $data)
                        <tr>
                            <td>{{$data->id}}</td>
                            <td>{{$data->nombre}}</td>
                            <td>{{$data->codigo}}</td>
                            <td>{{$data->abreviatura}}</td>
                            <td>
                                @if ($data->grupo)
                                    {{ $data->grupo->codigo }}{{ $data->grupo->nombre !== '' ? ' — '.$data->grupo->nombre : '' }}
                                @else
                                    <span class="text-muted">Sin grupo</span>
                                @endif
                            </td>
                            <td>{{$data->tipoiva ?? ''}}</td>
                            <td>
                       			@if (can('editar-centro-costo', false))
                                	<a href="{{route('editar_centrocosto', ['id' => $data->id])}}" class="btn-accion-tabla tooltipsC" title="Editar este registro">
                                    <i class="fa fa-edit"></i>
                                	</a>
								@endif
                       			@if (can('borrar-centro-costo', false))
                                <form action="{{route('eliminar_centrocosto', ['id' => $data->id])}}" class="d-inline form-eliminar" method="POST">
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
