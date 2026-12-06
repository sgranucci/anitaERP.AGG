@extends("theme.$theme.layout")

@section('titulo')
    Saldo Multicheque
@endsection

@section('scripts')
<script src="{{ asset('assets/pages/scripts/admin/index.js') }}" type="text/javascript"></script>
@endsection

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        @include('includes.form-error')
        <div class="card card-info">
            <div class="card-header">
                <h3 class="card-title">Saldo Multicheque (clearing)</h3>
                <div class="card-tools d-flex flex-wrap align-items-center" style="gap:.4rem;">
                    @include('includes.caja.boton-manual-ingresoegreso')
                    <a href="{{ route('ingresoegreso') }}" class="btn btn-outline-light btn-sm">
                        <i class="fa fa-reply-all"></i> Ingresos y Egresos
                    </a>
                </div>
            </div>
            <div class="card-body">
                <form method="get" action="{{ route('saldo_multicheque') }}" class="form-horizontal mb-3" id="form-saldo-multicheque">
                    <input type="hidden" name="consultar" value="1">
                    @include('includes.form-empresa-asignada', [
                        'empresa_query' => $empresa_query,
                        'empresa_id' => $filtros['empresa_id'] ?? null,
                        'col_label' => 'col-lg-2 control-label text-right pr-2',
                        'col_input' => 'col-lg-4',
                    ])
                    <div class="form-group row">
                        <label for="fecha_desde" class="col-lg-2 control-label text-right pr-2">Desde</label>
                        <div class="col-lg-2">
                            <input type="date" class="form-control" name="fecha_desde" id="fecha_desde"
                                   value="{{ $filtros['fecha_desde'] ?? '' }}" required>
                        </div>
                        <label for="fecha_hasta" class="col-lg-1 control-label text-right pr-2">Hasta</label>
                        <div class="col-lg-2">
                            <input type="date" class="form-control" name="fecha_hasta" id="fecha_hasta"
                                   value="{{ $filtros['fecha_hasta'] ?? '' }}" required>
                        </div>
                        <div class="col-lg-3">
                            <button type="submit" class="btn btn-primary btn-sm">
                                <i class="fa fa-search"></i> Consultar
                            </button>
                        </div>
                    </div>
                </form>

                @if (! empty($consultar) && empty($resultado['cuenta']))
                    <div class="alert alert-warning">
                        No hay cuenta Multicheque configurada.
                        Defínala en Configuración de ingresos y egresos.
                    </div>
                @elseif (! empty($consultar) && ! empty($resultado))
                    @php
                        $cuenta = $resultado['cuenta'];
                    @endphp
                    <div class="mb-2 d-flex flex-wrap align-items-center justify-content-between">
                        <div>
                            <strong>Cuenta:</strong>
                            {{ $cuenta->codigo }} — {{ $cuenta->nombre }}
                            @if ($cuenta->cuentacontables ?? $cuenta->cuentacontable_id)
                                <span class="text-muted">(contable id {{ $cuenta->cuentacontable_id }})</span>
                            @endif
                        </div>
                        @include('includes.exportar-tabla-queryparams', [
                            'ruta' => 'listar_saldo_multicheque',
                            'queryparams' => $filtrosQuery ?? [],
                            'variant' => 'compact',
                        ])
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-0" id="tabla-paginada">
                            <thead style="background:#85C1E9;color:#17202A;">
                                <tr>
                                    <th>Fecha</th>
                                    <th>Comprobante</th>
                                    <th>Detalle</th>
                                    <th class="text-right">Debe</th>
                                    <th class="text-right">Haber</th>
                                    <th class="text-right">Saldo</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($resultado['filas'] as $fila)
                                    <tr>
                                        <td>{{ \Carbon\Carbon::parse($fila['fecha'])->format('d/m/Y') }}</td>
                                        <td>{{ $fila['comprobante'] }}</td>
                                        <td>{{ $fila['detalle'] }}</td>
                                        <td class="text-right">
                                            {{ $fila['debe'] > 0 ? number_format($fila['debe'], 2, ',', '.') : '' }}
                                        </td>
                                        <td class="text-right">
                                            {{ $fila['haber'] > 0 ? number_format($fila['haber'], 2, ',', '.') : '' }}
                                        </td>
                                        <td class="text-right">{{ number_format($fila['saldo'], 2, ',', '.') }}</td>
                                        <td>
                                            @if (! empty($fila['caja_movimiento_id']) && can('editar-ingresos-egresos-caja', false))
                                                <a class="btn-accion-tabla tooltipsC text-primary"
                                                   href="{{ route('editar_ingresoegreso', [
                                                       'id' => $fila['caja_movimiento_id'],
                                                       'origen' => 'modal_consulta',
                                                       'vista' => 'consulta',
                                                   ]) }}"
                                                   target="_blank" rel="noopener" title="Ver movimiento">
                                                    <i class="fa fa-edit"></i>
                                                </a>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center text-muted">Sin movimientos en el período.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            <tfoot>
                                <tr style="font-weight:600;background:#f5f5f5;">
                                    <td colspan="3" class="text-right">Totales</td>
                                    <td class="text-right">{{ number_format($resultado['total_debe'], 2, ',', '.') }}</td>
                                    <td class="text-right">{{ number_format($resultado['total_haber'], 2, ',', '.') }}</td>
                                    <td class="text-right">{{ number_format($resultado['saldo_final'], 2, ',', '.') }}</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <p class="text-muted small mt-2 mb-0">
                        El saldo debería tender a cero cuando las cobranzas Multicheque y los IMC están al día.
                    </p>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
