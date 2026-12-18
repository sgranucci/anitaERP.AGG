@extends("theme.$theme.layout")
@section('titulo')
Usuarios
@endsection

@section("scripts")
<script src="{{asset("assets/pages/scripts/admin/index.js")}}" type="text/javascript"></script>
@endsection

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title">Usuarios</h3>
                <div class="card-tools">
                    @if (can('importar-usuarios', false))
                        <a href="{{ route('crear_importacion_usuario') }}" class="btn btn-outline-success btn-sm">
                            <i class="fa fa-fw fa-file-excel"></i> Carga masiva Excel
                        </a>
                    @endif
                    <a href="{{route('crear_usuario')}}" class="btn btn-outline-secondary btn-sm">
                        <i class="fa fa-fw fa-plus-circle"></i> Nuevo registro
                    </a>
                </div>
            </div>
            <div class="card-body table-responsive p-0">
                <table class="table table-striped table-bordered table-hover tabla-acciones-fijas" id="tabla-data">
                    <thead>
                        <tr>
                            <th class="width20">ID</th>
                            <th>Usuario</th>
                            <th>Nombre</th>
                            <th>Foto</th>
                            <th>Email</th>
                            <th class="text-center">Estado</th>
                            <th>Roles</th>
                            <th>Empresas</th>
                            <th>Centro de costo</th>
                            <th>Sector legajo compras</th>
                            <th class="width80 col-acciones-tabla"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($datas as $data)
                        <tr>
                            <td>{{$data->id}}</td>
                            <td>{{$data->usuario}}</td>
                            <td>{{$data->nombre}}</td>
                            @php $fotoUsuario = \App\Models\Seguridad\Usuario::fotoArchivoValido($data->foto ?? null); @endphp
                            <td><img width=50px src="{{ $fotoUsuario ? asset('storage/imagenes/fotos_usuarios/'.$fotoUsuario) : asset('assets/'.$theme.'/dist/img/user2-160x160.jpg') }}"></td>
                            <td>{{$data->email}}</td>
                            <td class="text-center">
                                @if ($data->suspendido)
                                    <span class="badge badge-danger">Suspendido</span>
                                @else
                                    <span class="badge badge-success">Activo</span>
                                @endif
                            </td>
                            <td>
                                @foreach ($data->roles as $rol)
                                    {{$loop->last ? $rol->nombre : $rol->nombre . ', '}}
                                @endforeach
                            </td>
                            <td>
                                @foreach ($data->usuario_empresas as $empresa)
                                    {{$loop->last ? $empresa->nombre : $empresa->nombre . ', '}}
                                @endforeach
                            </td>
                            <td><small>{{ trim(($data->centrocostos->nombre ?? '').' ('.($data->centrocostos->codigo ?? '').')') }}</small></td>
                            <td><small>{{ $data->sectorLegajocompra?->nombre ?? '—' }}</small></td>
                            <td class="col-acciones-tabla">
                                <a href="{{route('editar_usuario', ['id' => $data->id])}}" class="btn-accion-tabla tooltipsC" title="Editar este registro">
                                    <i class="fa fa-edit"></i>
                                </a>
                                <form action="{{route('eliminar_usuario', ['id' => $data->id])}}" class="d-inline form-eliminar" method="POST">
                                    @csrf @method("delete")
                                    <button type="submit" class="btn-accion-tabla eliminar tooltipsC" title="Eliminar este registro">
                                        <i class="fa fa-times-circle text-danger"></i>
                                    </button>
                                </form>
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
