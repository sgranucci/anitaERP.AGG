@extends("theme.$theme.layout")
@section('titulo')
    Cheques
@endsection

@section("scripts")
<script src="{{ asset('assets/pages/scripts/contable/cuentacontable/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/contable/cuentacontable/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/caja/cuentacaja/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/caja/cuentacaja/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/caja/chequera/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/caja/chequera/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/caja/conceptogasto/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/caja/conceptogasto/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/contable/centrocosto/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/contable/centrocosto/consulta.js')) ?: time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/caja/ingresoegreso/cheques.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/caja/ingresoegreso/cheques.js')) ?: time() }}" type="text/javascript"></script>
@include('includes.contable.asiento_montos_formato_js')
<script src="{{ asset('assets/pages/scripts/contable/asiento/asiento_externo.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/contable/asiento/asiento_externo.js')) ?: time() }}" type="text/javascript"></script>
<script>
    var urlAsientoChequeEmitido = @json(route('asiento_cheque_emitido'));
    var ceMonedas = @json(collect($moneda_query)->map(fn ($m) => ['id' => $m->id, 'abreviatura' => $m->abreviatura])->values());
</script>
<script src="{{ asset('assets/pages/scripts/caja/cheque/crear_emitido.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/caja/cheque/crear_emitido.js')) ?: time() }}" type="text/javascript"></script>
@endsection

@section('contenido')
@php
    $chequesEmitidos = [null];
@endphp
@include('includes.tabs-activas-estilos')
<div class="row" id="crear">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')
        <div id="ce-errores" class="alert alert-danger d-none" role="alert"></div>
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title"><i class="fa fa-money-check"></i> Crear cheque por conceptos varios</h3>
                <div class="card-tools">
                    <a href="{{ route('cheque') }}" class="btn btn-outline-info btn-sm">
                        <i class="fa fa-fw fa-reply-all"></i> Volver al listado
                    </a>
                </div>
            </div>
            <form action="{{ route('guardar_cheque') }}" id="form-general" class="form-horizontal form--label-right" method="POST" autocomplete="off" novalidate>
                @csrf
                <div class="tabs-activas px-3 pt-2">
                    <ul class="nav nav-tabs" id="ce-tabs" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link active" href="#" id="ce-tab-datos" role="tab" data-panel="#ce-panel-datos">
                                <i class="fa fa-info-circle"></i> Operaci&oacute;n y cheque
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="#" id="ce-tab-asiento" role="tab" data-panel="#ce-panel-asiento">
                                <i class="fa fa-book"></i> Asiento contable
                            </a>
                        </li>
                    </ul>
                </div>
                <div class="card-body">
                    <div id="ce-panel-datos" class="ce-panel">
                        <div class="alert alert-light border py-2 small mb-3">
                            <i class="fa fa-info-circle text-info"></i>
                            Se genera una operaci&oacute;n de <strong>Ingresos/Egresos</strong> (egreso de caja) con el cheque emitido:
                            movimiento de caja, asiento contable (cheque al Haber; el Debe lo completás en la solapa Asiento) y registro en Anita.
                        </div>
                        <div class="row">
                            <div class="col-lg-6">
                                @include('includes.form-empresa-asignada', [
                                    'empresa_query' => $empresa_query,
                                    'empresa_id' => session('empresa_id'),
                                    'mostrar_id' => true,
                                    'solo_lectura' => $ieEmpresaSoloLectura,
                                    'col_label' => 'col-lg-4 control-label text-right pr-2',
                                    'col_input' => 'col-lg-8',
                                ])
                                <div class="form-group row">
                                    <label for="fecha" class="col-lg-4 control-label text-right pr-2 requerido">Fecha</label>
                                    <div class="col-lg-5">
                                        <input type="date" name="fecha" id="fecha" class="form-control" value="{{ old('fecha', date('Y-m-d')) }}">
                                    </div>
                                </div>
                                <div class="form-group row">
                                    <label for="conceptogasto_id" class="col-lg-4 control-label text-right pr-2">Concepto de gasto</label>
                                    <div class="col-lg-8">
                                        <div class="input-group">
                                            <input type="text" class="form-control conceptogasto_id" id="conceptogasto_id" name="conceptogasto_id"
                                                value="{{ old('conceptogasto_id') }}" placeholder="C&oacute;d. (F1)" autocomplete="off" style="max-width:6rem;">
                                            <input type="text" class="form-control nombreconceptogasto" id="nombreconceptogasto" name="nombreconceptogasto"
                                                value="{{ old('nombreconceptogasto') }}" readonly placeholder="Descripci&oacute;n">
                                            <div class="input-group-append">
                                                <button type="button" title="Consulta conceptos (F1)" class="btn btn-outline-secondary consultaconceptogasto tooltipsC">
                                                    <i class="fa fa-search text-primary"></i>
                                                </button>
                                            </div>
                                        </div>
                                        <small class="text-muted">Opcional. Si tiene cuenta para la empresa, se propone al Debe; si no, la elegís en la solapa Asiento.</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-lg-6">
                                @include('contable.partials.campo_consulta_centrocosto', [
                                    'prefix' => 'cheque_emitido',
                                    'layout' => 'form_row',
                                    'inputId' => 'centrocosto_id',
                                    'centrocostoId' => old('centrocosto_id', ''),
                                    'codigo' => '',
                                    'descripcion' => '',
                                    'required' => false,
                                    'col_label' => 'col-lg-4',
                                    'col_input' => 'col-lg-8',
                                    'ayuda' => 'Opcional. Se aplica a las cuentas del asiento que manejan centro de costo.',
                                ])
                                <div class="form-group row">
                                    <label for="detalle" class="col-lg-4 control-label text-right pr-2">Detalle</label>
                                    <div class="col-lg-8">
                                        <input type="text" name="detalle" id="detalle" class="form-control" maxlength="200"
                                            value="{{ old('detalle') }}" placeholder="Motivo del cheque">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="card card-outline card-info mt-2 mb-0">
                            <div class="card-header py-2">
                                <h3 class="card-title mb-0"><i class="fa fa-money-check"></i> Cheque a emitir</h3>
                            </div>
                            <div class="card-body">
                                @include('caja.ingresoegreso.partials.tabla_cheques_emitidos')
                                <div class="text-right mt-2">
                                    <strong>Total: </strong><span id="ce-total">0,00</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div id="ce-panel-asiento" class="ce-panel d-none">
                        <p class="text-muted small mb-2">
                            Asiento que se graba con la operaci&oacute;n. Parte del cheque al Haber (y del concepto de gasto, si lo elegiste);
                            complet&aacute; las cuentas del Debe, centros de costo e importes, y agreg&aacute; los renglones que hagan falta. Debe balancear para guardar. Si despu&eacute;s cambi&aacute;s empresa, fecha, concepto,
                            centro de costo o cheque, se vuelve a armar.
                        </p>
                        <div id="ce-asiento-aviso" class="alert alert-warning d-none"></div>
                        @include('includes.contable.formasientoexterno', ['moneda_query' => $moneda_query])
                    </div>
                </div>
                <div class="card-footer">
                    <button type="submit" class="btn btn-success btn-sm" id="ce-guardar"><i class="fa fa-save"></i> Guardar</button>
                    <a href="{{ route('cheque') }}" class="btn btn-outline-secondary btn-sm">Cancelar</a>
                    <span id="ce-guardando" class="text-muted ml-2 d-none"><i class="fa fa-spinner fa-spin"></i> Guardando operaci&oacute;n de caja&hellip;</span>
                </div>
            </form>
        </div>
    </div>
</div>
@include('includes.caja.modalconsultacuentacaja')
@include('includes.caja.modalconsultachequera')
@include('includes.caja.modalconsultagasto')
@include('includes.contable.modalconsultacentrocosto')
@include('includes.contable.modalconsultacuentacontable')
@endsection
