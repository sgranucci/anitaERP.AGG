@extends("theme.$theme.layout")
@section('titulo')
    Editar orden de pago
@endsection

@section('scripts')
<script src="{{ asset('assets/pages/scripts/admin/crear.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/contable/cuentacontable/consulta.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/caja/cuentacaja/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/caja/cuentacaja/consulta.js')) ?: time() }}" type="text/javascript"></script>
@include('includes.contable.asiento_montos_formato_js')
<script src="{{ asset('assets/pages/scripts/contable/asiento/asiento_externo.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/contable/asiento/asiento_externo.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/compras/proveedor/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/compras/proveedor/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/compras/proveedor/cbu_pago.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/caja/banco/consulta.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/caja/chequera/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/caja/chequera/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/caja/cheque/consulta_cartera.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/caja/cheque/consulta_cartera.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/caja/ingresoegreso/cheques.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/caja/ingresoegreso/cheques.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/compras/pagoproveedor/form.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/compras/pagoproveedor/form.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/compras/pagoproveedor/crear.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/compras/pagoproveedor/crear.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/caja/ingresoegreso/anular_revertir.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/caja/ingresoegreso/anular_revertir.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/compras/pagoproveedor/devolver-retenciones.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/compras/pagoproveedor/devolver-retenciones.js')) ?: time() }}" type="text/javascript"></script>
@include('compras.pagoproveedor.partials.documentos_relacionados_script')
<script>
    @php
        $ppOldAplicaciones = [];
        $ppIds = (array) old('idcuentacorrientes', []);
        $ppMontos = (array) old('montoaplicadocomprobantes', []);
        foreach ($ppIds as $i => $id) {
            $id = (int) $id;
            $monto = (float) ($ppMontos[$i] ?? 0);
            if ($id > 0 && $monto > 0) {
                $ppOldAplicaciones[] = ['id' => $id, 'monto' => $monto];
            }
        }
    @endphp
    window.ppOldAplicaciones = @json($ppOldAplicaciones);
    window.ppOldRetencionesJson = @json(old('pp_retenciones_json', ''));
    {{-- Total de certificados grabados: la barra no arranca en 0 antes del AJAX de recálculo. --}}
    window.ppTotalRetenciones = {{ number_format((float) ($data->totalRetenciones() ?? 0), 2, '.', '') }};
    $(function () {
        if (typeof activa_eventos_consulta_cbu_pago === 'function') {
            activa_eventos_consulta_cbu_pago();
        }
        if (typeof window.pintarResumenDesembolso === 'function') {
            window.pintarResumenDesembolso();
        }
    });
</script>
@endsection

@section('contenido')
@php
    $estado = (string) ($data->estado ?? '');
    $consultaSinEditar = ! empty($consultaSinEditar);
    $opSoloLectura = $consultaSinEditar
        || ! \App\Support\Compras\PagoproveedorEdicionCandadoSupport::esEditable($data);
    $puedeModificar = can('actualizar-pagoproveedor', false);
    $puedeActualizar = $puedeModificar
        && ! $opSoloLectura
        && ! in_array($estado, \App\Models\Compras\Pagoproveedor::estadosFinalesBloqueados(), true);
    $sinModificar = ! $consultaSinEditar && ! $opSoloLectura && ! $puedeModificar;
    $puedeConfirmar = can('confirmar-pagoproveedor', false) && ! $opSoloLectura && $estado === 'PRE CARGA';
    $puedeEliminar = can('borrar-pagoproveedor', false) && ! $opSoloLectura && $estado === 'PRE CARGA';
    $puedeAnular = can('anular-pagoproveedor', false)
        && ! $opSoloLectura
        && ! in_array($estado, ['BAJA', 'REVERTIDA'], true);
    $puedeRevertir = can('revertir-pagoproveedor', false)
        && ! $opSoloLectura
        && in_array($estado, ['CONFIRMADA', 'PAGADA', 'CONCILIADA'], true);
    $puedeDevolverRetenciones = can('devolver-retenciones-pagoproveedor', false)
        && ! $opSoloLectura
        && empty($data->pagoproveedor_origen_id)
        && in_array($estado, ['CONFIRMADA', 'PAGADA', 'CONCILIADA'], true)
        && ($data->pagoproveedor_retenciones?->where('importe', '>', 0)->count() ?? 0) > 0;
    $puedePagada = can('marcar-pagada-pagoproveedor', false) && ! $opSoloLectura && $estado === 'CONFIRMADA';
    $puedeConciliada = can('marcar-conciliada-pagoproveedor', false)
        && ! $opSoloLectura
        && in_array($estado, ['CONFIRMADA', 'PAGADA'], true);
    $cantArchivosOp = $data->pagoproveedor_archivos?->count() ?? 0;
    $syncAnitaOp = (string) ($data->anita_sync_estado ?? '');
    $anitaEnLineaOp = \App\Support\Compras\PagoproveedorAnitaBridgeGate::grabacionEnLineaHabilitada();
    $horasBridgeOp = config('pagoproveedor.sync_bridge.horas', ['13:10', '16:10']);
    if (! is_array($horasBridgeOp) || $horasBridgeOp === []) {
        $horasBridgeOp = ['13:10', '16:10'];
    }
    $textoHorasBridgeOp = implode(' y ', $horasBridgeOp);
    $textoConfirmOp = $anitaEnLineaOp
        ? '¿Confirmar esta orden de pago?'
        : '¿Confirmar esta orden de pago? Anita se graba en segundo plano.';
@endphp
<div class="row" id="editar">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')
        @if ($consultaSinEditar)
            <div class="alert alert-info">
                <strong>Solo consulta.</strong> Podés ver la orden, la factura y los certificados. No se puede modificar.
            </div>
        @elseif ($opSoloLectura)
            <div class="alert alert-warning">
                @if (! empty($data->pagoproveedor_origen_id))
                    <strong>Solo lectura:</strong> esta OP es una anulación compensatoria (AOP) y no se puede modificar.
                @else
                    <strong>Solo lectura:</strong> esta OP ya fue revertida y no se puede modificar.
                @endif
            </div>
        @elseif ($sinModificar)
            <div class="alert alert-warning">
                <strong>No se puede modificar</strong> esta orden de pago. Si hay un error, hay que revertirla.
            </div>
        @endif
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title">
                    {{ $opSoloLectura ? 'Consultar' : 'Editar' }} orden de pago — {{ $estado }}
                    @if (\App\Support\Compras\PagoproveedorAnitaSyncEstado::esPendiente($syncAnitaOp))
                        <span class="badge badge-warning ml-1" title="Se graba en Anita en segundo plano (cola; respaldo {{ $textoHorasBridgeOp }})">Anita pendiente</span>
                    @elseif (\App\Support\Compras\PagoproveedorAnitaSyncEstado::esError($syncAnitaOp))
                        <span class="badge badge-danger ml-1" title="{{ $data->anita_sync_error }}">Error Anita</span>
                    @endif
                </h3>
                <div class="card-tools">
                    <a href="{{ route('imprimir_pagoproveedor', $data->id) }}"
                       class="btn btn-outline-light btn-sm mr-1"
                       target="_blank"
                       rel="noopener"
                       title="Listado de la orden de pago">
                        <i class="fa fa-list-alt"></i> Listado
                    </a>
                    <button type="button"
                        class="btn btn-outline-light btn-sm mr-1 js-op-documentos-relacionados"
                        title="Documentos relacionados (factura, OC, COM, requisición)"
                        data-id="{{ $data->id }}"
                        data-numero="{{ $data->etiquetaComprobante() }}">
                        <i class="fa fa-sitemap"></i> Documentos
                    </button>
                    @if ($consultaSinEditar)
                        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.close();">Cerrar solapa</button>
                    @else
                        <a href="{{ route('pagoproveedor') }}" class="btn btn-outline-info btn-sm"><i class="fa fa-reply-all"></i> Volver</a>
                    @endif
                </div>
            </div>
            @if ($sinModificar)
                <style>
                    form.pp-sin-modificar input,
                    form.pp-sin-modificar select,
                    form.pp-sin-modificar textarea,
                    form.pp-sin-modificar button:not([id^="botonform"]):not(.pp-btn-ver-calculo-ret) {
                        pointer-events: none;
                    }
                </style>
            @endif
            <form action="{{ route('actualizar_pagoproveedor', $data->id) }}" method="POST" id="form-pagoproveedor" class="form-horizontal form--label-right{{ $sinModificar ? ' pp-sin-modificar' : '' }}" autocomplete="off" enctype="multipart/form-data">
                @csrf
                @method('PUT')
                <div align="center" style="margin: 5px;">
                    <button type="button" id="botonform1" class="btn btn-primary btn-sm"><i class="fa fa-user"></i> Datos / Deuda</button>
                    <button type="button" id="botonform2" class="btn btn-info btn-sm"><span class="fa fa-copy"></span> Cuentas</button>
                    <button type="button" id="botonform3" class="btn btn-info btn-sm"><span class="fa fa-copy"></span> Cheques</button>
                    <button type="button" id="botonform4" class="btn btn-info btn-sm"><span class="fa fa-copy"></span> Retenciones</button>
                    <button type="button" id="botonform5" class="btn btn-info btn-sm"><span class="fa fa-copy"></span> Historia</button>
                    <button type="button" id="botonform6" class="btn btn-info btn-sm"><span class="fa fa-copy"></span> Asiento Contable</button>
                    <button type="button" id="botonform7" class="btn btn-info btn-sm">
                        <i class="fa fa-paperclip"></i> Archivos
                        @if ($cantArchivosOp > 0)
                            <span class="badge badge-light">{{ $cantArchivosOp }}</span>
                        @endif
                    </button>
                </div>
                @include('compras.pagoproveedor.partials.resumen_desembolso')
                <div class="card-body{{ $consultaSinEditar ? ' pe-none' : '' }}">
                    @include('compras.pagoproveedor.form')
                    @include('compras.pagoproveedor.form2')
                    @include('compras.pagoproveedor.form3')
                    @include('compras.pagoproveedor.form4')
                    @include('compras.pagoproveedor.form5')
                    @include('compras.pagoproveedor.partials.solapa_archivos')
                    @include('includes.contable.formasientoexterno')
                </div>
            </form>
            <div class="card-footer">
                @if ($puedeActualizar)
                    <button type="submit" class="btn btn-success" form="form-pagoproveedor" id="botonform0">
                        <i class="fa fa-save"></i> Actualizar
                    </button>
                @endif
                @if ($puedeConfirmar)
                    <form action="{{ route('confirmar_pagoproveedor', $data->id) }}" method="POST" class="d-inline" onsubmit="return confirm('{{ $textoConfirmOp }}');">
                        @csrf
                        <button type="submit" class="btn btn-primary"><i class="fa fa-check"></i> Confirmar</button>
                    </form>
                @endif
                @if ($puedePagada)
                    <form action="{{ route('marcar_pagada_pagoproveedor', $data->id) }}" method="POST" class="d-inline" onsubmit="return confirm('¿Marcar como PAGADA? (bridge Interbanking pendiente)');">
                        @csrf
                        <button type="submit" class="btn btn-outline-success"><i class="fa fa-university"></i> Marcar pagada</button>
                    </form>
                @endif
                @if ($puedeConciliada)
                    <form action="{{ route('marcar_conciliada_pagoproveedor', $data->id) }}" method="POST" class="d-inline" onsubmit="return confirm('¿Marcar como CONCILIADA?');">
                        @csrf
                        <button type="submit" class="btn btn-outline-info"><i class="fa fa-balance-scale"></i> Marcar conciliada</button>
                    </form>
                @endif
                @if ($puedeDevolverRetenciones)
                    <button type="button"
                        class="btn btn-outline-info js-op-devolver-retenciones"
                        data-pagoproveedor-id="{{ $data->id }}">
                        <i class="fa fa-reply"></i> Devolver retenciones
                    </button>
                @endif
                @if ($puedeRevertir)
                    <form action="{{ route('revertir_pagoproveedor', $data->id) }}" method="POST" class="d-inline form-revertir-ie" data-confirm="¿Revertir esta OP? Se genera el compensatorio con la fecha indicada.">
                        @csrf
                        <button type="submit" class="btn btn-warning"><i class="fa fa-undo"></i> Revertir</button>
                    </form>
                @endif
                @if ($puedeAnular)
                    <form action="{{ route('anular_pagoproveedor', $data->id) }}" method="POST" class="d-inline" onsubmit="return confirm('¿Anular físicamente esta OP? Esta acción no se puede deshacer.');">
                        @csrf
                        <button type="submit" class="btn btn-outline-danger"><i class="fa fa-ban"></i> Anular</button>
                    </form>
                @endif
                @if ($puedeEliminar)
                    <form action="{{ route('eliminar_pagoproveedor', $data->id) }}" method="POST" class="d-inline" onsubmit="return confirm('¿Eliminar esta precarga?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger"><i class="fa fa-times-circle"></i> Eliminar</button>
                    </form>
                @endif
                <a class="btn btn-secondary" target="_blank" rel="noopener" href="{{ route('imprimir_pagoproveedor', $data->id) }}">
                    <i class="fa fa-print"></i> Imprimir
                </a>
                <button type="button"
                    class="btn btn-outline-primary js-op-documentos-relacionados"
                    title="Documentos relacionados (factura, OC, COM, requisición)"
                    data-id="{{ $data->id }}"
                    data-numero="{{ $data->etiquetaComprobante() }}">
                    <i class="fa fa-sitemap"></i> Documentos
                </button>
            </div>
        </div>
    </div>
</div>
@include('includes.compras.modalconsultaproveedor')
@include('includes.compras.modalconsultacbupago')
@include('includes.caja.modalconsultacuentacaja')
@include('includes.contable.modalconsultacuentacontable')
@include('compras.pagoproveedor.partials.documentos_relacionados_modal')
@include('compras.pagoproveedor.partials.modal_devolver_retenciones')
@include('caja.ingresoegreso.revertiringresoegresomodal')
@endsection
