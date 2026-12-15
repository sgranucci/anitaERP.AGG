@extends("theme.$theme.layout")
@section('titulo')
    Ajuste costo TITO #{{ $ajuste->id }}
@endsection

@section('contenido')
@php
    use App\Services\Contable\AjusteCostoTitoService;
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        @if (session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title">Ajuste #{{ $ajuste->id }}</h3>
                <div class="card-tools">
                    <a href="{{ route('ajuste_costo_tito') }}" class="btn btn-outline-info btn-sm">
                        <i class="fa fa-reply-all"></i> Volver al listado
                    </a>
                </div>
            </div>
            <div class="card-body">
                <div class="row mb-3">
                    <div class="col-md-3"><strong>Fecha:</strong> {{ optional($ajuste->fecha)->format('d/m/Y') }}</div>
                    <div class="col-md-3"><strong>Empresa:</strong> {{ $ajuste->empresa->nombre ?? '' }}</div>
                    <div class="col-md-3">
                        <strong>Estado:</strong>
                        @if ($ajuste->estado === AjusteCostoTitoService::ESTADO_ANULADO)
                            <span class="badge badge-secondary">Anulado</span>
                        @else
                            <span class="badge badge-success">Aplicado</span>
                        @endif
                    </div>
                    <div class="col-md-3"><strong>Sentido:</strong> {{ $ajuste->sentido === 'alta' ? 'Alta' : 'Baja' }}</div>
                </div>
                <div class="row mb-3">
                    <div class="col-md-6">
                        <strong>Artículo:</strong>
                        {{ $ajuste->articulo->sku ?? '' }} — {{ $ajuste->articulo->descripcion ?? '' }}
                    </div>
                    <div class="col-md-3">
                        <strong>Importe:</strong>
                        {{ number_format((float) $ajuste->importe, 2, ',', '.') }}
                    </div>
                    <div class="col-md-3">
                        <strong>Usuario:</strong>
                        {{ $ajuste->usuario->nombre ?? $ajuste->usuario->usuario ?? '—' }}
                    </div>
                </div>
                <div class="row mb-3">
                    <div class="col-md-6">
                        <strong>Debe:</strong>
                        {{ $ajuste->cuentaDebe->codigo ?? '' }} — {{ $ajuste->cuentaDebe->nombre ?? '' }}
                    </div>
                    <div class="col-md-6">
                        <strong>Haber:</strong>
                        {{ $ajuste->cuentaHaber->codigo ?? '' }} — {{ $ajuste->cuentaHaber->nombre ?? '' }}
                    </div>
                </div>
                <p class="mb-3"><strong>Observación:</strong> {{ $ajuste->observacion ?: '—' }}</p>
                <p class="mb-3">
                    <strong>Asiento:</strong>
                    @if ($ajuste->asiento_id)
                        <a class="text-primary" target="_blank" rel="noopener"
                           href="{{ route('editar_asiento', ['id' => $ajuste->asiento_id, 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}">
                            {{ $ajuste->asiento->numeroasiento ?? $ajuste->asiento_id }}
                        </a>
                    @else
                        <span class="text-muted">Sin asiento (anulado o no generado)</span>
                    @endif
                </p>

                <h5 class="mt-4">COM afectadas</h5>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered">
                        <thead style="background:#85C1E9;color:#17202A;">
                            <tr>
                                <th>COM</th>
                                <th>Fecha</th>
                                <th class="text-right">Cantidad</th>
                                <th class="text-right">Precio antes</th>
                                <th class="text-right">Precio después</th>
                                <th class="text-right">Ajuste $</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($ajuste->coms as $com)
                                <tr>
                                    <td>{{ $com->recepcion->numerorecepcion ?? $com->recepcion_proveedor_id }}</td>
                                    <td>{{ optional(optional($com->recepcion)->fecha)->format('d/m/Y') ?? '' }}</td>
                                    <td class="text-right">{{ number_format((float) $com->cantidad, 0, ',', '.') }}</td>
                                    <td class="text-right">{{ number_format((float) $com->precio_antes, 6, ',', '.') }}</td>
                                    <td class="text-right">{{ number_format((float) $com->precio_despues, 6, ',', '.') }}</td>
                                    <td class="text-right">{{ number_format((float) $com->importe_ajuste, 2, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-muted">Sin COM</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <h5 class="mt-3">TRA recalculadas</h5>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered">
                        <thead style="background:#85C1E9;color:#17202A;">
                            <tr>
                                <th>TRA</th>
                                <th>Fecha</th>
                                <th class="text-right">Precio antes</th>
                                <th class="text-right">Precio después</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($ajuste->tras as $tra)
                                @php $tm = optional($tra->lineaTra)->transferencias; @endphp
                                <tr>
                                    <td>{{ $tm->codigo ?? $tra->transferencia_mercaderia_articulo_id }}</td>
                                    <td>
                                        @if ($tm && $tm->fecha)
                                            {{ is_string($tm->fecha) ? \Illuminate\Support\Str::substr($tm->fecha, 0, 10) : $tm->fecha->format('d/m/Y') }}
                                        @endif
                                    </td>
                                    <td class="text-right">{{ number_format((float) $tra->precio_antes, 6, ',', '.') }}</td>
                                    <td class="text-right">{{ number_format((float) $tra->precio_despues, 6, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-muted">Sin TRA</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer">
                @if (can('actualizar-ajuste-costo-tito', false))
                    <a href="{{ route('editar_ajuste_costo_tito', $ajuste->id) }}" class="btn btn-primary btn-sm">
                        <i class="fa fa-edit"></i> Editar observación
                    </a>
                @endif
                @if ($ajuste->estado === AjusteCostoTitoService::ESTADO_APLICADO && can('anular-ajuste-costo-tito', false))
                    <form action="{{ route('anular_ajuste_costo_tito', $ajuste->id) }}" method="POST" class="d-inline"
                          onsubmit="return confirm('¿Anular este ajuste? Restaura COM/TRA y elimina el asiento.');">
                        @csrf
                        <button type="submit" class="btn btn-warning btn-sm">
                            <i class="fa fa-ban"></i> Anular
                        </button>
                    </form>
                @endif
                @if ($ajuste->estado === AjusteCostoTitoService::ESTADO_ANULADO && can('borrar-ajuste-costo-tito', false))
                    <form action="{{ route('eliminar_ajuste_costo_tito', $ajuste->id) }}" method="POST" class="d-inline"
                          onsubmit="return confirm('¿Eliminar definitivamente?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger btn-sm">
                            <i class="fa fa-times-circle"></i> Eliminar
                        </button>
                    </form>
                @endif
                @if (can('ejecutar-ajuste-costo-tito', false))
                    <a href="{{ route('crear_ajuste_costo_tito') }}" class="btn btn-success btn-sm">
                        <i class="fa fa-plus"></i> Nuevo ajuste
                    </a>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
