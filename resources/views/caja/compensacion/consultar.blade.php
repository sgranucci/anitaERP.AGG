@extends("theme.$theme.layout")

@section('titulo')
    {{ $data->numeroFormateado() }}
@endsection

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')

        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title">{{ $data->numeroFormateado() }} · {{ $data->estado }}</h3>
                <div class="card-tools">
                    <a href="{{ route('pdf_compensacion', $data->id) }}" class="btn btn-outline-light btn-sm" target="_blank" rel="noopener">
                        <i class="fa fa-file-pdf"></i> PDF
                    </a>
                    <a href="{{ route('compensacion_cliente_proveedor') }}" class="btn btn-outline-light btn-sm">
                        <i class="fa fa-reply-all"></i> Volver
                    </a>
                </div>
            </div>
            <div class="card-body">
                <div class="row mb-3">
                    <div class="col-md-6">
                        <p class="mb-1"><strong>Fecha:</strong> {{ optional($data->fecha)->format('d/m/Y') }}</p>
                        <p class="mb-1"><strong>Cliente:</strong> {{ $data->cliente->codigo ?? '' }} — {{ $data->cliente->nombre ?? '' }}</p>
                        <p class="mb-1"><strong>Proveedor:</strong> {{ $data->proveedor->codigo ?? '' }} — {{ $data->proveedor->nombre ?? '' }}</p>
                        <p class="mb-1"><strong>Importe:</strong> {{ number_format((float) $data->importe_compensado, 2, ',', '.') }} {{ $data->moneda->abreviatura ?? '' }}</p>
                    </div>
                    <div class="col-md-6">
                        <p class="mb-1"><strong>Modo:</strong> {{ $data->modo_asiento }}</p>
                        <p class="mb-1"><strong>Asiento:</strong>
                            @if ($data->asiento)
                                {{ $data->asiento->numeroasiento }}
                            @else
                                —
                            @endif
                        </p>
                        <p class="mb-1"><strong>Anita:</strong> {{ $data->anita_estado }}
                            @if ($data->anita_intentos)
                                <span class="text-muted">(intentos {{ $data->anita_intentos }})</span>
                            @endif
                        </p>
                        @if ($data->anita_ultimo_error)
                            <p class="mb-1 text-danger small">{{ $data->anita_ultimo_error }}</p>
                        @endif
                        <p class="mb-1"><strong>Obs:</strong> {{ $data->observaciones ?: '—' }}</p>
                        @if (! empty($residual['tiene']))
                            <p class="mb-1 text-warning">
                                Residual {{ number_format((float) $residual['importe'], 2, ',', '.') }}
                                ({{ ($residual['lado'] ?? '') === 'cliente' ? 'CXC → COB' : 'CXP → OP' }})
                            </p>
                        @endif
                    </div>
                </div>

                <div class="btn-toolbar mb-3" role="toolbar">
                    @if ($puede_aprobar)
                        <form method="POST" action="{{ route('aprobar_compensacion', $data->id) }}" class="mr-2">
                            @csrf
                            <button type="submit" class="btn btn-success btn-sm">Aprobar y postear</button>
                        </form>
                    @elseif ($puede_postear)
                        <form method="POST" action="{{ route('postear_compensacion', $data->id) }}" class="mr-2">
                            @csrf
                            <button type="submit" class="btn btn-success btn-sm">Postear</button>
                        </form>
                    @endif
                    @if (! empty($puede_residual))
                        <form method="POST" action="{{ route('borrador_residual_compensacion', $data->id) }}" class="mr-2">
                            @csrf
                            <button type="submit" class="btn btn-outline-primary btn-sm">
                                Generar borrador residual
                            </button>
                        </form>
                    @endif
                    @if (! empty($puede_reintentar_anita))
                        <form method="POST" action="{{ route('reintentar_anita_compensacion', $data->id) }}" class="mr-2">
                            @csrf
                            <button type="submit" class="btn btn-outline-secondary btn-sm">Reintentar Anita</button>
                        </form>
                    @endif
                    @if ($puede_anular)
                        <form method="POST" action="{{ route('revertir_compensacion', $data->id) }}" class="mr-2"
                              onsubmit="return confirm('¿Revertir esta compensación (asiento reverso + desaplicar CC)?');">
                            @csrf
                            <button type="submit" class="btn btn-outline-danger btn-sm">Revertir</button>
                        </form>
                    @endif
                    @if (! empty($puede_anular_fisica))
                        <form method="POST" action="{{ route('anular_compensacion', $data->id) }}"
                              onsubmit="return confirm('¿Anular físicamente (solo mes corriente)?');">
                            @csrf
                            <button type="submit" class="btn btn-danger btn-sm">Anular física</button>
                        </form>
                    @endif
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <h5>Líneas CXC</h5>
                        <table class="table table-sm table-bordered">
                            <thead style="background:#85C1E9;color:#17202A;">
                                <tr><th>CC</th><th class="text-right">Importe</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($data->lineasCliente as $l)
                                    <tr>
                                        <td>#{{ $l->cliente_cuentacorriente_id }}
                                            {{ $l->cuentacorriente->ventas->codigo ?? $l->cuentacorriente->leyenda ?? '' }}
                                        </td>
                                        <td class="text-right">{{ number_format((float) $l->importe_aplicado, 2, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="col-md-6">
                        <h5>Líneas CXP</h5>
                        <table class="table table-sm table-bordered">
                            <thead style="background:#85C1E9;color:#17202A;">
                                <tr><th>CC</th><th class="text-right">Importe</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($data->lineasProveedor as $l)
                                    <tr>
                                        <td>#{{ $l->proveedor_cuentacorriente_id }}</td>
                                        <td class="text-right">{{ number_format((float) $l->importe_aplicado, 2, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                @if (!empty($movimientos_arbol) && $movimientos_arbol->isNotEmpty())
                    <div class="card card-outline card-secondary mt-3">
                        <div class="card-header py-2">
                            <h3 class="card-title mb-0"><i class="fa fa-sitemap"></i> Árbol de aprobación</h3>
                        </div>
                        <div class="card-body p-0">
                            <table class="table table-sm table-bordered mb-0">
                                <thead style="background:#85C1E9;color:#17202A;">
                                    <tr>
                                        <th>Nivel</th>
                                        <th>Destinatario</th>
                                        <th>Estado</th>
                                        <th>Envío</th>
                                        <th>Proceso</th>
                                        <th>Obs.</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($movimientos_arbol as $mov)
                                        <tr>
                                            <td>{{ $mov->nivel }}</td>
                                            <td>{{ $mov->destinatariousuarios->nombre ?? $mov->destinatariousuario_id }}</td>
                                            <td>{{ $mov->estado }}</td>
                                            <td>{{ optional($mov->fechaenvio)->format('d/m/Y H:i') }}</td>
                                            <td>{{ optional($mov->fechaproceso)->format('d/m/Y H:i') ?: '—' }}</td>
                                            <td>{{ $mov->observacion ?: '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                <div class="card card-outline card-info mt-3">
                    <div class="card-header py-2">
                        <h3 class="card-title mb-0"><i class="fa fa-paperclip"></i> Archivos asociados</h3>
                    </div>
                    <div class="card-body">
                        @include('caja.compensacion.partials.archivos_adjuntos', [
                            'data' => $data,
                            'ocultarInputsConservar' => true,
                        ])
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
