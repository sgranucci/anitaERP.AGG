@extends("theme.$theme.layout")

@section('titulo')
    Vínculo #{{ $vinculo->id }}
@endsection

@section('scripts')
<script src="{{ asset('assets/pages/scripts/admin/crear.js') }}" type="text/javascript"></script>
@endsection

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')

        @if ($aviso_cuit)
            <div class="alert alert-warning">{{ $aviso_cuit }}</div>
        @endif

        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title">Vínculo #{{ $vinculo->id }}</h3>
                <div class="card-tools">
                    <a href="{{ route('compensacion_vinculos') }}" class="btn btn-outline-light btn-sm">
                        <i class="fa fa-reply-all"></i> Volver
                    </a>
                </div>
            </div>
            <form action="{{ route('actualizar_compensacion_vinculo', $vinculo->id) }}" method="POST" class="form-horizontal" id="form-general" data-enter-campos="1">
                @csrf
                @method('PUT')
                <div class="card-body">
                    <div class="form-group row">
                        <label class="col-lg-4 control-label text-right pr-2">Cliente</label>
                        <div class="col-lg-7">
                            <input type="text" class="form-control" readonly
                                   value="{{ $vinculo->cliente->codigo ?? '' }} — {{ $vinculo->cliente->nombre ?? '' }} ({{ $vinculo->cliente->numerodocumento ?? '' }})">
                        </div>
                    </div>
                    <div class="form-group row">
                        <label class="col-lg-4 control-label text-right pr-2">Proveedor</label>
                        <div class="col-lg-7">
                            <input type="text" class="form-control" readonly
                                   value="{{ $vinculo->proveedor->codigo ?? '' }} — {{ $vinculo->proveedor->nombre ?? '' }} ({{ $vinculo->proveedor->nroinscripcion ?? '' }})">
                        </div>
                    </div>
                    <div class="form-group row">
                        <label class="col-lg-4 control-label text-right pr-2">Activo</label>
                        <div class="col-lg-3">
                            <select name="activo" class="form-control">
                                <option value="1" @selected(old('activo', $vinculo->activo ? '1' : '0') === '1')>Sí</option>
                                <option value="0" @selected(old('activo', $vinculo->activo ? '1' : '0') === '0')>No</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group row">
                        <label class="col-lg-4 control-label text-right pr-2">Observaciones</label>
                        <div class="col-lg-7">
                            <textarea name="observaciones" class="form-control" rows="2">{{ old('observaciones', $vinculo->observaciones) }}</textarea>
                        </div>
                    </div>
                </div>
                <div class="card-footer">
                    <div class="row">
                        <div class="col-lg-4"></div>
                        <div class="col-lg-6">
                            @include('includes.boton-form-editar')
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <div class="card card-outline card-info mt-3">
            <div class="card-header">
                <h3 class="card-title">Acuerdos</h3>
            </div>
            <div class="card-body">
                <table class="table table-sm table-bordered">
                    <thead style="background:#85C1E9;color:#17202A;">
                        <tr>
                            <th>ID</th>
                            <th>Estado</th>
                            <th>Vigencia</th>
                            <th>Archivos</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($vinculo->acuerdos as $a)
                            <tr>
                                <td>{{ $a->id }}</td>
                                <td>{{ $a->estado }}</td>
                                <td>
                                    {{ optional($a->vigente_desde)->format('d/m/Y') }}
                                    —
                                    {{ $a->vigente_hasta ? $a->vigente_hasta->format('d/m/Y') : 'sin fin' }}
                                </td>
                                <td>
                                    @foreach ($a->archivos as $arch)
                                        <a href="{{ route('descargar_compensacion_acuerdo_archivo', [$vinculo->id, $a->id, $arch->id]) }}" class="d-block small">
                                            {{ $arch->nombrearchivo }}
                                        </a>
                                    @endforeach
                                    @if ($a->archivos->isEmpty())
                                        <span class="text-danger small">Sin archivo</span>
                                    @endif
                                </td>
                                <td class="text-nowrap">
                                    @if ($a->estado === 'BORRADOR' || $a->estado === 'SUSPENDIDO')
                                        <form action="{{ route('activar_compensacion_acuerdo', [$vinculo->id, $a->id]) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-success btn-sm">Activar</button>
                                        </form>
                                    @endif
                                    @if ($a->estado === 'ACTIVO')
                                        <form action="{{ route('suspender_compensacion_acuerdo', [$vinculo->id, $a->id]) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-warning btn-sm">Suspender</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-muted text-center">Sin acuerdos.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card card-outline card-primary mt-3">
            <div class="card-header">
                <h3 class="card-title">Nuevo acuerdo (borrador)</h3>
            </div>
            <form action="{{ route('guardar_compensacion_acuerdo', $vinculo->id) }}" method="POST" enctype="multipart/form-data" class="form-horizontal" data-enter-campos="1">
                @csrf
                <div class="card-body">
                    <div class="form-group row">
                        <label class="col-lg-4 control-label text-right pr-2 requerido">Vigente desde</label>
                        <div class="col-lg-3">
                            <input type="date" name="vigente_desde" class="form-control" value="{{ old('vigente_desde', now()->toDateString()) }}" required>
                        </div>
                    </div>
                    <div class="form-group row">
                        <label class="col-lg-4 control-label text-right pr-2">Vigente hasta</label>
                        <div class="col-lg-3">
                            <input type="date" name="vigente_hasta" class="form-control" value="{{ old('vigente_hasta') }}">
                            <small class="form-text text-muted">Vacío = sin vencimiento</small>
                        </div>
                    </div>
                    <div class="form-group row">
                        <label class="col-lg-4 control-label text-right pr-2">Archivo acuerdo (PDF)</label>
                        <div class="col-lg-7">
                            <input type="file" name="nombrearchivos[]" class="form-control" accept=".pdf,image/*">
                            <small class="form-text text-muted">Obligatorio para activar. UI completa de galería en la siguiente iteración.</small>
                        </div>
                    </div>
                    <div class="form-group row">
                        <label class="col-lg-4 control-label text-right pr-2">Observaciones</label>
                        <div class="col-lg-7">
                            <textarea name="observaciones" class="form-control" rows="2">{{ old('observaciones') }}</textarea>
                        </div>
                    </div>
                </div>
                <div class="card-footer">
                    <button type="submit" class="btn btn-primary btn-sm">Guardar borrador de acuerdo</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
