@extends("theme.$theme.layout")
@section('titulo')
    Tipo de articulos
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
                <h3 class="card-title">Tipo de articulos</h3>
                <div class="card-tools">
                    <a href="{{route('crear_tipoarticulo')}}" class="btn btn-outline-secondary btn-sm">
                       	@if (can('crear-tipo-articulo', false))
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
                            <th>Abreviatura</th>
                            <th>Letra compra</th>
                            <th>Control cigarrillos</th>
                            <th>Mueve stock</th>
                            <th class="width80" data-orderable="false"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($datas as $data)
                        <tr>
                            <td>{{$data->id}}</td>
                            <td>{{$data->nombre}}</td>
                            <td>{{$data->abreviatura}}</td>
                            <td>
                                {{ $data->letra_comprobante_compra ?: '—' }}
                                @if (! empty($data->comprobante_compra_iva_indirecto))
                                    <span class="text-muted">indirecto</span>
                                @endif
                            </td>
                            <td>{{ ! empty($data->usa_control_contable_cigarrillos) ? 'Sí' : 'No' }}</td>
                            <td>{{ ($data->mueve_stock ?? true) ? 'Sí' : 'No' }}</td>
                            <td>
                       			@if (can('editar-tipo-articulo', false))
                                	<a href="{{route('editar_tipoarticulo', ['id' => $data->id])}}" class="btn-accion-tabla tooltipsC" title="Editar este registro">
                                    <i class="fa fa-edit"></i>
                                	</a>
								@endif
                       			@if (can('borrar-tipo-articulo', false))
                                <form action="{{route('eliminar_tipoarticulo', ['id' => $data->id])}}" class="d-inline form-eliminar" method="POST">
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
