@extends("theme.$theme.layout")

@section('titulo')
    Vínculos compensación cliente-proveedor
@endsection

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title">Vínculos cliente ↔ proveedor</h3>
                <div class="card-tools">
                    <a href="{{ route('compensacion_cliente_proveedor') }}" class="btn btn-outline-light btn-sm">
                        <i class="fa fa-reply-all"></i> Compensaciones
                    </a>
                    @if (can('administrar-vinculo-compensacion', false))
                        <a href="{{ route('crear_compensacion_vinculo', array_filter(['empresa_id' => $empresa_id])) }}" class="btn btn-primary btn-sm">
                            <i class="fa fa-plus"></i> Nuevo vínculo
                        </a>
                    @endif
                </div>
            </div>
            <div class="card-body">
                @php
                    $filtroActivo = $filtro_activo ?? '1';
                    $chipBase = array_filter([
                        'empresa_id' => $empresa_id,
                    ], static fn ($v) => $v !== null && $v !== '');
                @endphp

                <div class="d-flex flex-wrap align-items-center mb-3" style="gap:.5rem;">
                    @if ($empresa_query->count() > 1)
                        <span class="text-muted small mr-1">Empresa</span>
                        <a href="{{ route('compensacion_vinculos', ['filtro_activo' => $filtroActivo]) }}"
                           class="btn btn-sm {{ empty($empresa_id) ? 'btn-info' : 'btn-outline-secondary' }}">Todas</a>
                        @foreach ($empresa_query as $emp)
                            <a href="{{ route('compensacion_vinculos', array_merge($chipBase, ['filtro_activo' => $filtroActivo, 'empresa_id' => $emp->id])) }}"
                               class="btn btn-sm {{ (int) $empresa_id === (int) $emp->id ? 'btn-info' : 'btn-outline-secondary' }}">
                                {{ $emp->nombre }}
                            </a>
                        @endforeach
                        <span class="mx-2 text-muted">|</span>
                    @endif
                    <span class="text-muted small mr-1">Estado</span>
                    <a href="{{ route('compensacion_vinculos', array_merge($chipBase, ['filtro_activo' => '1'])) }}"
                       class="btn btn-sm {{ $filtroActivo === '1' ? 'btn-info' : 'btn-outline-secondary' }}">Activos</a>
                    <a href="{{ route('compensacion_vinculos', array_merge($chipBase, ['filtro_activo' => '0'])) }}"
                       class="btn btn-sm {{ $filtroActivo === '0' ? 'btn-info' : 'btn-outline-secondary' }}">Inactivos</a>
                    <a href="{{ route('compensacion_vinculos', array_merge($chipBase, ['filtro_activo' => 'todos'])) }}"
                       class="btn btn-sm {{ $filtroActivo === 'todos' ? 'btn-info' : 'btn-outline-secondary' }}">Todos</a>
                </div>

                <div class="tabla-ancha-grilla" data-tabla-ancha>
                    <div class="tabla-ancha-scroll-top" hidden>
                        <div class="tabla-ancha-scroll-top-inner"></div>
                    </div>
                    <div class="tabla-ancha-wrap">
                        <table class="table table-sm table-bordered mb-0 tabla-ancha" id="tabla-paginada">
                            <thead style="background:#85C1E9;color:#17202A;">
                                <tr>
                                    <th>ID</th>
                                    <th>Empresa</th>
                                    <th>Cliente</th>
                                    <th>Proveedor</th>
                                    <th>CUIT cli / prov</th>
                                    <th>Activo</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($vinculos as $v)
                                    <tr>
                                        <td>{{ $v->id }}</td>
                                        <td>{{ $v->empresa->nombre ?? $v->empresa_id }}</td>
                                        <td>{{ $v->cliente->codigo ?? '' }} — {{ $v->cliente->nombre ?? '' }}</td>
                                        <td>{{ $v->proveedor->codigo ?? '' }} — {{ $v->proveedor->nombre ?? '' }}</td>
                                        <td class="small">
                                            {{ $v->cliente->numerodocumento ?? '' }}
                                            /
                                            {{ $v->proveedor->nroinscripcion ?? '' }}
                                        </td>
                                        <td>
                                            @if ($v->activo)
                                                <span class="badge badge-success">Sí</span>
                                            @else
                                                <span class="badge badge-secondary">No</span>
                                            @endif
                                        </td>
                                        <td>
                                            <a href="{{ route('editar_compensacion_vinculo', $v->id) }}" class="btn btn-accion-tabla" title="Editar / acuerdo">
                                                <i class="fa fa-edit"></i>
                                            </a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center text-muted">No hay vínculos.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="mt-2">{{ $vinculos->links() }}</div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<link rel="stylesheet" href="{{ asset('assets/css/tabla-ancha-reporte.css') }}?v={{ @filemtime(public_path('assets/css/tabla-ancha-reporte.css')) ?: time() }}">
<script src="{{ asset('assets/pages/scripts/admin/tabla-ancha-reporte.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/admin/tabla-ancha-reporte.js')) ?: time() }}"></script>
@endsection
