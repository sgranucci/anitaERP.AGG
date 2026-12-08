@extends("theme.$theme.layout")
@section('titulo')
    Programa de pagos #{{ $data->id }}
@endsection

@section('styles')
<style>
    /* Solo se desplaza el cuerpo de proveedores; los totales van al final del scroll (no fijos). */
    .pp-matriz-wrap {
        overflow: auto;
        overscroll-behavior: contain;
        -webkit-overflow-scrolling: touch;
        border: 1px solid #dee2e6;
        border-radius: 4px;
        max-height: 70vh;
    }
    .pp-matriz {
        margin-bottom: 0;
        min-width: 900px;
        border-collapse: separate;
        border-spacing: 0;
    }
    .pp-matriz thead th,
    .pp-matriz tbody td,
    .pp-matriz tfoot td {
        border-width: 0 1px 1px 0;
        border-style: solid;
        border-color: #dee2e6;
    }
    .pp-matriz thead th:first-child,
    .pp-matriz tbody td:first-child,
    .pp-matriz tfoot td:first-child {
        border-left-width: 1px;
    }
    .pp-matriz thead th {
        border-top-width: 1px;
        white-space: nowrap;
        background: #85C1E9;
        color: #17202A;
        position: sticky;
        top: 0;
        z-index: 4;
    }
    .pp-matriz .pp-col-proveedor { min-width: 220px; background: #fff; }
    .pp-matriz .pp-monto { width: 100px; text-align: right; }
    .pp-matriz .pp-obs { min-width: 120px; }
    .pp-matriz tfoot td {
        font-weight: 600;
        background: #f8f9fa;
    }
    .pp-matriz tr.pp-fila-activa > td { background: #D6EAF8 !important; }
    .pp-matriz tr.pp-fila-pendiente .pp-col-proveedor { border-left: 4px solid #95a5a6; }
    .pp-matriz tr.pp-fila-parcial .pp-col-proveedor { border-left: 4px solid #f39c12; }
    .pp-matriz tr.pp-fila-completo .pp-col-proveedor { border-left: 4px solid #27ae60; }
    .pp-matriz tr.pp-fila-activa .pp-col-proveedor { background: #D6EAF8; }
    .pp-barra {
        position: sticky;
        top: 0;
        z-index: 20;
        background: #f4f9fc;
        border: 1px solid #aed6f1;
        border-radius: 4px;
        padding: 0.35rem 0.5rem;
        margin-bottom: 0.35rem;
    }
    .pp-barra .pp-nombre-activo { font-weight: 600; font-size: 1rem; line-height: 1.15; }
    .pp-barra .pp-btns .btn { margin: 0 0.2rem 0 0; }
    .pp-barra .custom-checkbox { margin-bottom: 0; padding-top: 0.15rem; }
    .pp-meses-chips { display: flex; flex-wrap: wrap; align-items: center; }
    .pp-meses-chips .btn {
        margin: 0 0.2rem 0.2rem 0;
        min-width: 4.6rem;
    }
    .pp-meses-chips .btn.pp-chip-on {
        background: #2471A3;
        border-color: #2471A3;
        color: #fff;
        font-weight: 600;
    }
    .pp-prorrateo-preview {
        font-size: 0.85rem;
        color: #1B4F72;
        background: #D6EAF8;
        border-radius: 3px;
        padding: 0.25rem 0.5rem;
        display: inline-block;
    }
    .pp-matriz thead th.pp-th-seleccionada {
        box-shadow: inset 0 -3px 0 #2471A3;
    }
    .pp-cheques-celda {
        font-size: 0.72rem;
        line-height: 1.25;
        margin-top: 0.2rem;
        color: #1B4F72;
        white-space: nowrap;
    }
    .pp-cheques-celda .pp-ch-dif-falta { color: #c0392b; font-weight: 600; }
    .pp-cheques-celda .pp-ch-dif-sobra { color: #b9770e; font-weight: 600; }
    .pp-cheques-celda .pp-ch-dif-ok { color: #1e8449; font-weight: 600; }
    #pp-cheques-asignados tr.pp-cheque-foco > td { background: #D6EAF8; }
    tr.pp-fila-op-emitida > td { background: #eafaf1; }
    tr.pp-fila-op-emitida.pp-fila-activa > td { background: #d5f5e3; }
</style>
@endsection

@section('scripts')
@php
    $ppColumnasJs = collect($matriz['columnas'] ?? [])->map(function ($c) {
        return [
            'clave' => $c['clave'],
            'etiqueta' => $c['etiqueta'],
            'anio_mes' => $c['anio_mes'] ?? null,
        ];
    })->values()->all();
@endphp
<script>
window.programaPagoCfg = {
    columnas: @json($ppColumnasJs),
    tieneTransf: @json((bool) ($data->incluye_transf ?? true)),
    urlAsignarCheques: @json(route('asignar_cheques_programa_pago', $data->id)),
    mostrarResultadoAsignacion: @json(session()->has('pp_asignacion_cheques')),
    programaId: @json((int) $data->id),
    focoLinea: @json((int) request()->query('linea', session('pp_foco_linea', 0))),
    efectivoMaximo: @json(\App\Support\Caja\ProgramaPagoAsignarChequesSupport::efectivoMaximo()),
    anticipoMaximo: @json(\App\Support\Caja\ProgramaPagoAsignarChequesSupport::anticipoMaximo())
};
</script>
<script src="{{ asset('assets/pages/scripts/compras/proveedor/consulta.js') }}"></script>
<script src="{{ asset('assets/pages/scripts/compras/programa_pago/form.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/compras/programa_pago/form.js')) ?: time() }}"></script>
@endsection

@section('contenido')
@php
    $columnas = $matriz['columnas'] ?? [];
    $filas = $matriz['filas'] ?? [];
    $totales = $matriz['totales_asignacion'] ?? [];
    $cheques = $matriz['cheques']['por_clave'] ?? [];
    $diferencia = $matriz['diferencia'] ?? [];
    $chequesAsignados = $matriz['cheques_asignados'] ?? [];
    $chequesPorCelda = [];
    $chequesPorLinea = [];
    foreach ($chequesAsignados as $asigCh) {
        $lidCh = (int) ($asigCh['linea_id'] ?? 0);
        $claveCh = (string) ($asigCh['clave'] ?? '');
        $chequesPorCelda[$lidCh][$claveCh][] = $asigCh;
        $chequesPorLinea[$lidCh] = ($chequesPorLinea[$lidCh] ?? 0) + 1;
    }
    $resultadoAsignacion = session('pp_asignacion_cheques');
    $propuestasAdelanto = session('pp_propuestas_cheques.'.$data->id, []);
    if (! is_array($propuestasAdelanto)) {
        $propuestasAdelanto = [];
    }
    $puedeGenerarOp = $puedeEditar && can('crear-pagoproveedor', false);
@endphp
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        @include('includes.form-error')
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title">
                    {{ $data->titulo ?: 'Programa #'.$data->id }}
                    <small class="ml-2">{{ $data->estado }} · {{ optional($data->fecha_base)->format('d/m/Y') }} · {{ $data->empresas->nombre ?? '' }}</small>
                </h3>
                <div class="card-tools">
                    @if ($puedeGenerarOp)
                        <a href="{{ route('resultado_op_programa_pago', $data->id) }}" class="btn btn-outline-secondary btn-sm mr-1">
                            Órdenes generadas
                        </a>
                    @endif
                    <a href="{{ route('programa_pago') }}" class="btn btn-outline-info btn-sm">
                        <i class="fa fa-reply-all"></i> Volver al listado
                    </a>
                </div>
            </div>

            @if ($puedeEditar && count($propuestasAdelanto) > 0)
                <div class="card card-outline card-warning m-2" id="pp-propuestas-adelanto">
                    <div class="card-header py-2">
                        <h3 class="card-title">Cheques de meses posteriores para aceptar</h3>
                    </div>
                    <div class="card-body py-2">
                        @include('compras.programa_pago.partials.propuestas_cheques_adelantados', [
                            'propuestas' => $propuestasAdelanto,
                            'programaId' => $data->id,
                            'formId' => 'form-aceptar-adelanto-pagina',
                        ])
                    </div>
                </div>
            @endif

            <form id="form-programa-pago" method="POST" action="{{ route('actualizar_programa_pago', $data->id) }}">
                @csrf
                @method('PUT')
                <div class="card-body py-2">
                    <div class="form-row align-items-end mb-1">
                        <div class="form-group col-md-3 mb-1">
                            <label class="small mb-0">Título</label>
                            <input type="text" name="titulo" class="form-control form-control-sm" maxlength="120"
                                   value="{{ old('titulo', $data->titulo) }}" @disabled(! $puedeEditar)>
                        </div>
                        <div class="form-group col-md-6 mb-1">
                            <label class="small mb-0">Detalle</label>
                            <input type="text" name="detalle" class="form-control form-control-sm" maxlength="2000"
                                   value="{{ old('detalle', $data->detalle) }}" @disabled(! $puedeEditar)>
                        </div>
                        <div class="form-group col-md-3 mb-1 d-flex justify-content-md-end">
                            <span class="d-inline-flex align-items-center flex-nowrap" role="group" aria-label="Exportar programa">
                                <a href="{{ route('exportar_matriz_programa_pago', ['id' => $data->id, 'formato' => 'PDF']) }}"
                                   class="btn btn-sm bg-danger mr-1" target="_blank" rel="noopener" title="Exportar PDF">
                                    <i class="fas fa-file-pdf"></i> Pdf
                                </a>
                                <a href="{{ route('exportar_matriz_programa_pago', ['id' => $data->id, 'formato' => 'EXCEL']) }}"
                                   class="btn btn-sm bg-success mr-1" title="Exportar Excel">
                                    <i class="fas fa-file-excel"></i> Excel
                                </a>
                                <a href="{{ route('exportar_matriz_programa_pago', ['id' => $data->id, 'formato' => 'CSV']) }}"
                                   class="btn btn-sm bg-warning" title="Exportar CSV">
                                    <i class="fas fa-file-csv"></i> Csv
                                </a>
                            </span>
                        </div>
                    </div>

                    @if ($puedeEditar)
                        <div class="pp-barra" id="pp-barra-herramientas">
                            <div class="d-flex flex-wrap align-items-start">
                                <div class="d-flex align-items-center mr-3 mb-1">
                                    <button type="button" class="btn btn-sm btn-outline-secondary mr-1" id="pp-btn-prev" title="Anterior">
                                        <i class="fa fa-chevron-left"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary mr-2" id="pp-btn-next" title="Siguiente">
                                        <i class="fa fa-chevron-right"></i>
                                    </button>
                                    <div>
                                        <span class="text-muted small" id="pp-asistente-pos">—</span>
                                        <div class="pp-nombre-activo" id="pp-asistente-proveedor">—</div>
                                        <div class="small text-muted">
                                            Saldo <strong id="pp-asistente-saldo">—</strong>
                                            · Cargado <strong id="pp-asistente-asignado">—</strong>
                                            · Resta <strong id="pp-asistente-resto">—</strong>
                                        </div>
                                    </div>
                                </div>
                                <div class="pp-lado-meses flex-grow-1 mb-1" style="min-width: 280px;">
                                    <div class="d-flex flex-wrap align-items-center">
                                        <div class="pp-meses-chips" id="pp-meses-chips"></div>
                                        <span class="pp-prorrateo-preview" id="pp-prorrateo-preview">Seleccioná uno o más períodos</span>
                                    </div>
                                    <div class="small text-muted text-right" id="pp-progreso-texto">—</div>
                                </div>
                            </div>

                            <div class="d-flex flex-wrap align-items-center pp-btns">
                                <button type="button" class="btn btn-sm btn-primary" id="pp-btn-partir-igual"
                                        title="Reparte el saldo en partes iguales entre los períodos marcados">
                                    Partir igual
                                </button>
                                <button type="button" class="btn btn-sm btn-info" id="pp-btn-todo-seleccion"
                                        title="Pone todo el saldo en el único período marcado (si hay más de uno, usa el primero)">
                                    Todo en marcado
                                </button>
                                <button type="button" class="btn btn-sm btn-success" id="pp-btn-partir-y-seguir"
                                        title="Partir igual y pasar al siguiente pendiente">
                                    Partir y siguiente
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="pp-btn-limpiar-chips"
                                        title="Desmarcar períodos">
                                    Desmarcar meses
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-danger" id="pp-btn-limpiar"
                                        title="Limpiar montos del proveedor activo">
                                    Limpiar montos
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="pp-btn-asistente-saltar">
                                    Siguiente sin marcar
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-dark" id="pp-btn-asignar-cheques-activo"
                                        title="Asigna CHT al neto del proveedor activo. Si un mes no cuadra, corre la diferencia al mes siguiente para que el efectivo no pase {{ number_format(\App\Support\Caja\ProgramaPagoAsignarChequesSupport::efectivoMaximo(), 0, ',', '.') }} (anticipo ≤{{ number_format(\App\Support\Caja\ProgramaPagoAsignarChequesSupport::anticipoMaximo(), 0, ',', '.') }}). El resto queda en TRANSF">
                                    <i class="fa fa-money-check"></i> Cheques (este)
                                </button>
                                <button type="button" class="btn btn-sm btn-dark" id="pp-btn-asignar-cheques-todos"
                                        title="Asigna CHT al neto de todos los programados. Si un mes no cuadra, corre la diferencia al mes siguiente para que el efectivo no pase {{ number_format(\App\Support\Caja\ProgramaPagoAsignarChequesSupport::efectivoMaximo(), 0, ',', '.') }} por proveedor (anticipo ≤{{ number_format(\App\Support\Caja\ProgramaPagoAsignarChequesSupport::anticipoMaximo(), 0, ',', '.') }}). El resto queda en TRANSF">
                                    <i class="fa fa-money-check-alt"></i> Cheques (todos programados)
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-danger" id="pp-btn-quitar-cheques-activo"
                                        title="Quita los cheques asignados al proveedor activo. No toca los montos">
                                    Quitar cheques (este)
                                </button>
                                @if (count($chequesAsignados) > 0)
                                    <button type="button" class="btn btn-sm btn-outline-danger" id="pp-btn-quitar-cheques-todos"
                                            title="Quita todos los cheques asignados del programa. No toca los montos">
                                        Quitar cheques (todos)
                                    </button>
                                @endif
                                @if (count($chequesAsignados) > 0)
                                    <a href="#pp-cheques-asignados" class="btn btn-sm btn-outline-info"
                                       title="Lista de los cheques ya tomados para este programa">
                                        <i class="fa fa-list"></i> {{ count($chequesAsignados) }} cheques asignados
                                    </a>
                                @endif
                                @if ($puedeGenerarOp)
                                    <button type="submit" form="form-generar-op-pp" class="btn btn-sm btn-success"
                                            title="Pide fecha y cuenta, y genera una OP completa por proveedor">
                                        <i class="fa fa-file-invoice-dollar"></i> Generar OP
                                    </button>
                                @endif
                                <div class="custom-control custom-checkbox ml-md-auto">
                                    <input type="checkbox" class="custom-control-input" id="pp-solo-pendientes">
                                    <label class="custom-control-label" for="pp-solo-pendientes">Ocultar ya marcados</label>
                                </div>
                            </div>
                        </div>
                    @endif

                    <div class="pp-matriz-wrap table-responsive">
                        <table class="table table-sm table-bordered table-hover pp-matriz mb-0" id="tabla-programa-pago">
                            <thead style="background:#85C1E9;color:#17202A;">
                                <tr>
                                    @if ($puedeGenerarOp)
                                        <th style="width:36px;" title="Tildar para generar la orden de pago">
                                            <input type="checkbox" id="pp-op-todos" title="Tildar todos">
                                        </th>
                                    @endif
                                    <th class="pp-col-proveedor">Proveedor</th>
                                    <th class="text-right">Saldo</th>
                                    @foreach($columnas as $col)
                                        <th class="text-right" data-clave="{{ $col['clave'] }}" title="Clic para marcar/desmarcar en el prorrateo" style="cursor:pointer;">
                                            {{ $col['etiqueta'] }}
                                        </th>
                                    @endforeach
                                    <th class="text-right">Total</th>
                                    <th>Obs.</th>
                                    @if ($puedeEditar)
                                        <th style="width:36px;"></th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody id="tbody-programa-pago">
                                @foreach($filas as $idx => $fila)
                                    @php
                                        $opEmitidaId = (int) ($fila['pagoproveedor_id'] ?? 0);
                                        $opEmitida = $opEmitidaId > 0;
                                    @endphp
                                    <tr data-linea-id="{{ $fila['id'] }}"
                                        @if ($opEmitida) data-op-emitida="1" class="pp-fila-op-emitida" @endif>
                                        @if ($puedeGenerarOp)
                                            <td class="text-center">
                                                @if ($opEmitida)
                                                    <input type="checkbox" class="pp-op-check" disabled title="Ya tiene orden de pago">
                                                @else
                                                    <input type="checkbox" name="linea_ids[]" value="{{ $fila['id'] }}"
                                                           form="form-generar-op-pp" class="pp-op-check">
                                                @endif
                                            </td>
                                        @endif
                                        <td class="pp-col-proveedor">
                                            <input type="hidden" name="lineas[{{ $idx }}][id]" value="{{ $fila['id'] }}">
                                            <input type="hidden" name="lineas[{{ $idx }}][proveedor_id]" value="{{ $fila['proveedor_id'] }}">
                                            <input type="hidden" name="lineas[{{ $idx }}][saldo_adeudado]" value="{{ $fila['saldo_adeudado'] }}">
                                            <span class="badge badge-secondary pp-badge-estado">Pendiente</span>
                                            <span class="pp-nombre-proveedor"><strong>{{ $fila['codigo'] }}</strong> {{ $fila['nombre'] }}</span>
                                            @php
                                                $aceptaFisico = (bool) ($fila['acepta_cheque_fisico'] ?? true);
                                                $aceptaEcheq = (bool) ($fila['acepta_echeq'] ?? true);
                                            @endphp
                                            @if (! $aceptaFisico || ! $aceptaEcheq)
                                                <span class="text-muted small ml-1" title="CHT que acepta el proveedor">
                                                    @if ($aceptaFisico)<span class="badge badge-light border">F&iacute;sico</span>@endif
                                                    @if ($aceptaEcheq)<span class="badge badge-light border">e-cheq</span>@endif
                                                    @if (! $aceptaFisico && ! $aceptaEcheq)<span class="badge badge-light border text-danger">Sin CHT</span>@endif
                                                </span>
                                            @endif
                                            @if ($opEmitida)
                                                <div class="mt-1">
                                                    <a class="badge badge-success"
                                                       href="{{ route('editar_pagoproveedor', ['id' => $opEmitidaId, 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}"
                                                       target="_blank" rel="noopener"
                                                       title="Abrir orden de pago emitida">
                                                        <i class="fa fa-check"></i>
                                                        {{ $fila['op_etiqueta'] ?: ('OP #'.$fila['op_numero']) }}
                                                    </a>
                                                </div>
                                            @endif
                                            @if (($chequesPorLinea[$fila['id']] ?? 0) > 0)
                                                <div>
                                                    <a href="#pp-cheques-asignados" class="badge badge-info">
                                                        {{ $chequesPorLinea[$fila['id']] }} cheques
                                                    </a>
                                                </div>
                                            @endif
                                        </td>
                                        <td class="text-right text-nowrap">{{ number_format($fila['saldo_adeudado'], 2, ',', '.') }}</td>
                                        @foreach($columnas as $col)
                                            @php
                                                $chsCelda = $chequesPorCelda[$fila['id']][$col['clave']] ?? [];
                                                $sumaChCelda = 0.0;
                                                foreach ($chsCelda as $chCelda) {
                                                    $sumaChCelda += (float) ($chCelda['monto'] ?? 0);
                                                }
                                                $progCelda = (float) ($fila['asignaciones'][$col['clave']] ?? 0);
                                                $difCelda = round($sumaChCelda - $progCelda, 2);
                                            @endphp
                                            <td>
                                                <input type="number" step="0.01" class="form-control form-control-sm pp-monto pp-asig"
                                                       name="lineas[{{ $idx }}][asignaciones][{{ $col['clave'] }}]"
                                                       value="{{ $fila['asignaciones'][$col['clave']] ?? 0 }}"
                                                       data-clave="{{ $col['clave'] }}"
                                                       @disabled(! $puedeEditar)>
                                                @if (count($chsCelda) > 0)
                                                    <div class="pp-cheques-celda">
                                                        @foreach ($chsCelda as $chCelda)
                                                            @php
                                                                $mesPago = ! empty($chCelda['fechapago'])
                                                                    ? \Carbon\Carbon::parse($chCelda['fechapago'])->format('Y-m')
                                                                    : '';
                                                            @endphp
                                                            <div title="{{ $chCelda['banco'] ?? '' }}">
                                                                @if ($mesPago !== '' && $mesPago !== (string) $col['clave'])
                                                                    <span class="badge badge-warning">Adelanto</span>
                                                                @endif
                                                                int {{ $chCelda['nro_interno_anita'] ?? '—' }}
                                                                · {{ number_format((float) $chCelda['monto'], 2, ',', '.') }}
                                                            </div>
                                                        @endforeach
                                                        <div class="{{ $difCelda < -0.009 ? 'pp-ch-dif-falta' : ($difCelda > 0.009 ? 'pp-ch-dif-sobra' : 'pp-ch-dif-ok') }}">
                                                            {{ count($chsCelda) }} ch
                                                            @if (abs($difCelda) >= 0.01)
                                                                · dif {{ number_format($difCelda, 2, ',', '.') }}
                                                            @endif
                                                        </div>
                                                        @if ($puedeEditar)
                                                            <button type="button" class="btn btn-link btn-sm p-0 pp-quitar-cheques-celda"
                                                                    data-linea-id="{{ $fila['id'] }}" data-clave="{{ $col['clave'] }}">
                                                                Quitar cheques
                                                            </button>
                                                        @endif
                                                    </div>
                                                @endif
                                            </td>
                                        @endforeach
                                        <td class="text-right text-nowrap pp-total-fila">{{ number_format($fila['total_fila'], 2, ',', '.') }}</td>
                                        <td>
                                            <input type="text" class="form-control form-control-sm pp-obs"
                                                   name="lineas[{{ $idx }}][observacion]"
                                                   value="{{ $fila['observacion'] }}"
                                                   @disabled(! $puedeEditar)>
                                        </td>
                                        @if ($puedeEditar)
                                            <td class="text-center">
                                                <button type="button" class="btn-accion-tabla pp-quitar-fila" title="Quitar">
                                                    <i class="fa fa-times-circle text-danger"></i>
                                                </button>
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    @if ($puedeGenerarOp)
                                        <td></td>
                                    @endif
                                    <td class="pp-col-proveedor text-right">Totales programa</td>
                                    <td class="text-right" id="pp-total-saldo">{{ number_format($matriz['total_saldo'] ?? 0, 2, ',', '.') }}</td>
                                    @foreach($columnas as $col)
                                        <td class="text-right pp-total-col" data-clave="{{ $col['clave'] }}">
                                            {{ number_format($totales[$col['clave']] ?? 0, 2, ',', '.') }}
                                        </td>
                                    @endforeach
                                    <td class="text-right" id="pp-total-programa">{{ number_format($matriz['total_programa'] ?? 0, 2, ',', '.') }}</td>
                                    <td @if($puedeEditar) colspan="2" @endif></td>
                                </tr>
                                <tr>
                                    @if ($puedeGenerarOp)
                                        <td></td>
                                    @endif
                                    <td class="pp-col-proveedor text-right">Cheques en cartera</td>
                                    <td></td>
                                    @foreach($columnas as $col)
                                        <td class="text-right">
                                            @if ($col['anio_mes'] ?? null)
                                                {{ number_format($cheques[$col['clave']] ?? 0, 2, ',', '.') }}
                                            @else
                                                —
                                            @endif
                                        </td>
                                    @endforeach
                                    <td class="text-right">{{ number_format($matriz['cheques']['total'] ?? 0, 2, ',', '.') }}</td>
                                    <td @if($puedeEditar) colspan="2" @endif></td>
                                </tr>
                                <tr>
                                    @if ($puedeGenerarOp)
                                        <td></td>
                                    @endif
                                    <td class="pp-col-proveedor text-right">Diferencia (CHT − pagos)</td>
                                    <td></td>
                                    @foreach($columnas as $col)
                                        @php $dif = (float) ($diferencia[$col['clave']] ?? 0); @endphp
                                        <td class="text-right {{ $dif < 0 ? 'text-danger' : '' }}">
                                            {{ number_format($dif, 2, ',', '.') }}
                                        </td>
                                    @endforeach
                                    <td></td>
                                    <td @if($puedeEditar) colspan="2" @endif></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </form>

            <div class="card-footer d-flex flex-wrap align-items-center">
                @if ($puedeEditar)
                    <button type="submit" form="form-programa-pago" class="btn btn-success mr-2">
                        <i class="fa fa-save"></i> Guardar
                    </button>
                    <button type="button" class="btn btn-outline-secondary mr-2" data-toggle="collapse"
                            data-target="#pp-collapse-agregar-proveedor" aria-expanded="false"
                            aria-controls="pp-collapse-agregar-proveedor">
                        <i class="fa fa-plus"></i> Agregar proveedor
                    </button>
                    <form action="{{ route('refrescar_saldos_programa_pago', $data->id) }}" method="POST" class="d-inline mr-2">
                        @csrf
                        <button type="submit" class="btn btn-outline-secondary" onclick="return confirm('¿Actualizar saldos y agregar proveedores nuevos con deuda?');">
                            <i class="fa fa-sync"></i> Refrescar saldos
                        </button>
                    </form>
                    <form action="{{ route('refrescar_cheques_programa_pago', $data->id) }}" method="POST" class="d-inline mr-2">
                        @csrf
                        <button type="submit" class="btn btn-outline-info" onclick="return confirm('¿Actualizar la fila de cheques en cartera con los cheques del ERP?');">
                            <i class="fa fa-sync"></i> Refrescar cheques
                        </button>
                    </form>
                    <form action="{{ route('cerrar_programa_pago', $data->id) }}" method="POST" class="d-inline mr-2">
                        @csrf
                        <button type="submit" class="btn btn-outline-warning" onclick="return confirm('¿Cerrar el programa? Quedará solo lectura.');">
                            <i class="fa fa-lock"></i> Cerrar
                        </button>
                    </form>
                    <form id="form-asignar-cheques-pp" method="POST" action="{{ route('asignar_cheques_programa_pago', $data->id) }}" class="d-none">
                        @csrf
                        <input type="hidden" name="linea_id" id="pp-asignar-linea-id" value="">
                    </form>
                    <form id="form-desasignar-cheques-pp" method="POST" action="{{ route('desasignar_cheques_programa_pago', $data->id) }}" class="d-none">
                        @csrf
                        <input type="hidden" name="alcance" id="pp-desasignar-alcance" value="">
                        <input type="hidden" name="linea_id" id="pp-desasignar-linea-id" value="">
                        <input type="hidden" name="clave" id="pp-desasignar-clave" value="">
                        <input type="hidden" name="asignacion_id" id="pp-desasignar-id" value="">
                    </form>
                    @if ($puedeGenerarOp)
                        <form id="form-generar-op-pp" method="POST" action="{{ route('preparar_op_programa_pago', $data->id) }}" class="d-none">
                            @csrf
                        </form>
                    @endif
                @elseif (can('actualizar-programa-pago', false) && $data->estado === 'CERRADO')
                    <form action="{{ route('reabrir_programa_pago', $data->id) }}" method="POST" class="d-inline mr-2">
                        @csrf
                        <button type="submit" class="btn btn-outline-secondary">
                            <i class="fa fa-unlock"></i> Reabrir
                        </button>
                    </form>
                @endif
            </div>

            @if ($puedeEditar)
                <div id="pp-collapse-agregar-proveedor" class="collapse border-top">
                    <div class="card-body py-2">
                        <form method="POST" action="{{ route('agregar_proveedor_programa_pago', $data->id) }}" class="form-horizontal" id="form-agregar-proveedor-pp">
                            @csrf
                            <input type="hidden" name="empresa_id" id="empresa_id" value="{{ $data->empresa_id }}">
                            <div class="form-group row mb-2">
                                <label for="codigoproveedor" class="col-lg-3 control-label text-right pr-2 requerido">Proveedor</label>
                                <div class="col-lg-7">
                                    <div class="input-group">
                                        <input type="hidden" name="proveedor_id" id="proveedor_id" class="proveedor_id" value="">
                                        <input type="text" class="form-control form-control-sm codigoproveedor" id="codigoproveedor" name="codigoproveedor"
                                               placeholder="Código" autocomplete="off" style="max-width:110px;">
                                        <div class="input-group-append">
                                            <button type="button" class="btn btn-info btn-sm consultaproveedor" title="Consultar (F1)"><i class="fa fa-search"></i></button>
                                        </div>
                                        <input type="text" class="form-control form-control-sm nombreproveedor" id="nombreproveedor" readonly
                                               placeholder="Descripción" autocomplete="off">
                                    </div>
                                </div>
                            </div>
                            <div class="form-group row mb-2">
                                <label class="col-lg-3 control-label text-right pr-2">Observación</label>
                                <div class="col-lg-7">
                                    <input type="text" name="observacion" class="form-control form-control-sm" maxlength="500">
                                </div>
                            </div>
                            <button type="submit" class="btn btn-outline-primary btn-sm">
                                <i class="fa fa-plus"></i> Agregar
                            </button>
                        </form>
                    </div>
                </div>
                @include('includes.compras.modalconsultaproveedor')
            @endif
        </div>

        @if (count($chequesAsignados) > 0)
            <div class="card card-outline card-info mt-3" id="pp-cheques-asignados">
                <div class="card-header">
                    <h3 class="card-title">Cheques asignados ({{ count($chequesAsignados) }})</h3>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-0">
                            <thead style="background:#85C1E9;color:#17202A;">
                                <tr>
                                    <th>Mes</th>
                                    <th>Proveedor</th>
                                    <th>Nº interno</th>
                                    <th>Nº cheque</th>
                                    <th>Fecha pago</th>
                                    <th>Banco</th>
                                    <th class="text-right">Monto cheque</th>
                                    <th class="text-right">Programado</th>
                                    @if ($puedeEditar)
                                        <th style="width:36px;"></th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($chequesAsignados as $asigCh)
                                    @php
                                        $mesPagoLista = ! empty($asigCh['fechapago'])
                                            ? \Carbon\Carbon::parse($asigCh['fechapago'])->format('Y-m')
                                            : '';
                                    @endphp
                                    <tr data-linea-id="{{ $asigCh['linea_id'] }}" class="{{ (int) session('pp_foco_linea', 0) === (int) $asigCh['linea_id'] ? 'pp-cheque-foco' : '' }}">
                                        <td>
                                            {{ $asigCh['clave'] }}
                                            @if ($mesPagoLista !== '' && $mesPagoLista !== (string) $asigCh['clave'])
                                                <span class="badge badge-warning">Adelanto</span>
                                            @endif
                                        </td>
                                        <td>{{ $asigCh['proveedor'] }}</td>
                                        <td>{{ $asigCh['nro_interno_anita'] ?? '—' }}</td>
                                        <td>{{ $asigCh['numerocheque'] }}</td>
                                        <td>{{ $asigCh['fechapago'] ? \Carbon\Carbon::parse($asigCh['fechapago'])->format('d/m/Y') : '' }}</td>
                                        <td>{{ $asigCh['banco'] }}</td>
                                        <td class="text-right">{{ number_format($asigCh['monto'], 2, ',', '.') }}</td>
                                        <td class="text-right">{{ number_format($asigCh['monto_programado'], 2, ',', '.') }}</td>
                                        @if ($puedeEditar)
                                            <td class="text-center">
                                                <button type="button" class="btn-accion-tabla pp-quitar-cheque" title="Quitar este cheque"
                                                        data-id="{{ $asigCh['id'] }}" data-linea-id="{{ $asigCh['linea_id'] }}">
                                                    <i class="fa fa-times-circle text-danger"></i>
                                                </button>
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif

    </div>
</div>

@if (is_array($resultadoAsignacion))
    @php
        $ppAsignados = $resultadoAsignacion['asignados'] ?? [];
        $ppDiscrepancias = $resultadoAsignacion['discrepancias'] ?? [];
        $ppResumen = $resultadoAsignacion['resumen'] ?? [];
        $ppCorrimientos = $resultadoAsignacion['corrimientos'] ?? [];
    @endphp
    <div class="modal fade" id="ppAsignacionChequesModal" tabindex="-1" role="dialog" aria-labelledby="ppAsignacionChequesTitulo" aria-hidden="true">
        <div class="modal-dialog modal-xl" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="ppAsignacionChequesTitulo">Resultado asignación de cheques</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <p class="mb-2">
                        Cheques asignados: <strong>{{ (int) ($ppResumen['asignados'] ?? 0) }}</strong>
                        · Monto: <strong>{{ number_format((float) ($ppResumen['monto_asignado'] ?? 0), 2, ',', '.') }}</strong>
                        · Discrepancias: <strong class="{{ ((int) ($ppResumen['discrepancias'] ?? 0)) > 0 ? 'text-danger' : '' }}">{{ (int) ($ppResumen['discrepancias'] ?? 0) }}</strong>
                        @if ((float) ($ppResumen['monto_sin_cubrir'] ?? 0) > 0)
                            · Efectivo sobre el tope: <strong class="text-danger">{{ number_format((float) $ppResumen['monto_sin_cubrir'], 2, ',', '.') }}</strong>
                        @endif
                    </p>
                    <p class="mb-2">
                        Efectivo / transferencia que queda:
                        <strong>{{ number_format((float) ($ppResumen['efectivo_total'] ?? 0), 2, ',', '.') }}</strong>
                        · Tope por proveedor: {{ number_format((float) ($ppResumen['efectivo_maximo'] ?? \App\Support\Caja\ProgramaPagoAsignarChequesSupport::efectivoMaximo()), 2, ',', '.') }}
                        · Anticipo ≤{{ number_format(\App\Support\Caja\ProgramaPagoAsignarChequesSupport::anticipoMaximo(), 2, ',', '.') }}
                    </p>
                    <p class="small text-muted">
                        Cada proveedor se planifica completo: si un mes no cuadra con ningún cheque, se paga el paquete
                        más cercano y la diferencia pasa al mes siguiente. Si con los meses del programa queda más efectivo
                        que el tope, se proponen cheques posteriores; esos no se graban hasta aceptarlos.
                    </p>

                    @if (count($ppCorrimientos) > 0)
                        <h6>Montos corridos entre meses</h6>
                        <div class="table-responsive mb-3">
                            <table class="table table-sm table-bordered">
                                <thead style="background:#85C1E9;color:#17202A;">
                                    <tr>
                                        <th>Proveedor</th>
                                        <th>Mes</th>
                                        <th class="text-right">Programado neto</th>
                                        <th class="text-right">En cheques</th>
                                        <th class="text-right">Pasa al mes siguiente</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($ppCorrimientos as $corr)
                                        <tr>
                                            <td>{{ $corr['proveedor'] ?? '' }}</td>
                                            <td>{{ $corr['clave'] ?? '' }}</td>
                                            <td class="text-right">{{ number_format((float) ($corr['objetivo'] ?? 0), 2, ',', '.') }}</td>
                                            <td class="text-right">{{ number_format((float) ($corr['cheques'] ?? 0), 2, ',', '.') }}</td>
                                            <td class="text-right {{ ((float) ($corr['diferencia'] ?? 0)) < 0 ? 'text-success' : '' }}">{{ number_format((float) ($corr['diferencia'] ?? 0), 2, ',', '.') }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    @if (count($propuestasAdelanto) > 0)
                        @include('compras.programa_pago.partials.propuestas_cheques_adelantados', [
                            'propuestas' => $propuestasAdelanto,
                            'programaId' => $data->id,
                            'formId' => 'form-aceptar-adelanto-modal',
                        ])
                    @endif

                    @if (count($ppDiscrepancias) > 0)
                        <h6 class="text-danger">Discrepancias</h6>
                        <div class="table-responsive mb-3">
                            <table class="table table-sm table-bordered">
                                <thead style="background:#85C1E9;color:#17202A;">
                                    <tr>
                                        <th>Proveedor</th>
                                        <th>Mes</th>
                                        <th class="text-right">Programado</th>
                                        <th class="text-right">Asignado</th>
                                        <th class="text-right">Propuesto</th>
                                        <th>Detalle</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($ppDiscrepancias as $disc)
                                        <tr>
                                            <td>{{ $disc['proveedor'] ?? '' }}</td>
                                            <td>{{ $disc['clave'] ?? '' }}</td>
                                            <td class="text-right">{{ number_format((float) ($disc['monto_programado'] ?? 0), 2, ',', '.') }}</td>
                                            <td class="text-right">{{ number_format((float) ($disc['monto_asignado'] ?? 0), 2, ',', '.') }}</td>
                                            <td class="text-right">{{ number_format((float) ($disc['monto_propuesto'] ?? 0), 2, ',', '.') }}</td>
                                            <td>{{ $disc['detalle'] ?? '' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    @if (count($ppAsignados) > 0)
                        <h6>Cheques asignados en esta corrida</h6>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered">
                                <thead style="background:#85C1E9;color:#17202A;">
                                    <tr>
                                        <th>Proveedor</th>
                                        <th>Mes</th>
                                        <th>Nº int.</th>
                                        <th>Nº cheque</th>
                                        <th>Fecha</th>
                                        <th class="text-right">Monto</th>
                                        <th class="text-right">Programado</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($ppAsignados as $asig)
                                        <tr>
                                            <td>{{ $asig['proveedor'] ?? '' }}</td>
                                            <td>{{ $asig['clave'] ?? '' }}</td>
                                            <td>{{ $asig['nro_interno_anita'] ?? '—' }}</td>
                                            <td>{{ $asig['numerocheque'] ?? '' }}</td>
                                            <td>{{ ! empty($asig['fechapago']) ? \Carbon\Carbon::parse($asig['fechapago'])->format('d/m/Y') : '' }}</td>
                                            <td class="text-right">{{ number_format((float) ($asig['monto'] ?? 0), 2, ',', '.') }}</td>
                                            <td class="text-right">{{ number_format((float) ($asig['monto_programado'] ?? 0), 2, ',', '.') }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>
@endif
@endsection
