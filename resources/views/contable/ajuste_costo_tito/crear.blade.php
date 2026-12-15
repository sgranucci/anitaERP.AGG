@extends("theme.$theme.layout")
@section('titulo')
    Nuevo ajuste costo TITO
@endsection

@section('contenido')
@include('includes.proceso_overlay_aviso', [
    'overlayId' => 'ajuste-costo-tito-overlay',
    'tituloId' => 'ajuste-costo-tito-titulo',
    'subtituloId' => 'ajuste-costo-tito-subtitulo',
    'titulo' => 'Procesando…',
    'subtitulo' => 'Armando preview o aplicando el ajuste. No cierre la página.',
])

@php
    $colLabel = 'col-lg-2 control-label text-right pr-2';
    $colInput = 'col-lg-4';
@endphp

<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')
        @if (session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title">Nuevo ajuste de costo TITO</h3>
                <div class="card-tools">
                    <a href="{{ route('ajuste_costo_tito') }}" class="btn btn-outline-info btn-sm">
                        <i class="fa fa-reply-all"></i> Volver al listado
                    </a>
                </div>
            </div>
            <form method="post" action="{{ route('aplicar_ajuste_costo_tito') }}" id="form-ajuste-costo-tito"
                  data-enter-campos="1" novalidate>
                @csrf
                <div class="card-body">
                    <p class="small text-muted mb-3">
                        1) Completá cabecera → 2) <strong>Previsualizar</strong> → 3) revisá COM/TRA → 4) <strong>Aplicar ajuste</strong>.
                        Actualiza precios COM (ERP + Anita), genera asiento y opcionalmente TRA del
                        <strong>mes de la fecha</strong> (mes abierto). No reabre TRA de meses cerrados.
                    </p>

                    <div class="form-group row">
                        <label class="{{ $colLabel }} requerido">Empresa</label>
                        <div class="{{ $colInput }}">
                            @include('includes.form-empresa-asignada-control', [
                                'empresa_query' => $empresa_query,
                                'empresa_id' => $filtros['empresa_id'] ?? null,
                                'solo_lectura' => false,
                            ])
                        </div>
                        <label for="fecha" class="{{ $colLabel }} requerido">Fecha ajuste</label>
                        <div class="{{ $colInput }}">
                            <input type="date" name="fecha" id="fecha" class="form-control" required
                                   value="{{ $filtros['fecha'] ?? date('Y-m-d') }}">
                        </div>
                    </div>

                    @include('produccion.partials.campo_consulta_articulo', [
                        'prefix' => 'tito',
                        'label' => 'Artículo TITO',
                        'inputName' => 'articulo_id',
                        'inputId' => 'articulo_id',
                        'articuloId' => $articulo['id'] ?? ($filtros['articulo_id'] ?? ''),
                        'codigo' => $articulo['codigo'] ?? '',
                        'descripcion' => $articulo['descripcion'] ?? '',
                        'required' => true,
                        'col_label' => $colLabel,
                        'col_input' => 'col-lg-10',
                        'help' => 'Debe tener «Precio promedio transferencia TRCONT». F1 / lupa.',
                    ])

                    <div class="form-group row">
                        <label for="importe" class="{{ $colLabel }} requerido">Importe</label>
                        <div class="{{ $colInput }}">
                            <input type="number" step="0.01" min="0.01" name="importe" id="importe"
                                   class="form-control text-right" required
                                   value="{{ $filtros['importe'] ?? '' }}">
                        </div>
                        <label for="sentido" class="{{ $colLabel }} requerido">Sentido</label>
                        <div class="{{ $colInput }}">
                            <select name="sentido" id="sentido" class="form-control" required>
                                @foreach ($sentidos as $valor => $nombre)
                                    <option value="{{ $valor }}" @selected(($filtros['sentido'] ?? '') === $valor)>{{ $nombre }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    @include('sueldos.partials.campo_consulta_cuentacontable', [
                        'label' => 'Cuenta Debe (provisión)',
                        'inputName' => 'cuentacontable_debe_id',
                        'inputId' => 'cuentacontable_debe_id',
                        'cuentaId' => $cuentaDebe['id'] ?? ($filtros['cuentacontable_debe_id'] ?? ''),
                        'codigo' => $cuentaDebe['codigo'] ?? '',
                        'descripcion' => $cuentaDebe['nombre'] ?? '',
                        'required' => true,
                        'col_label' => $colLabel,
                        'col_input' => 'col-lg-10',
                    ])
                    @include('sueldos.partials.campo_consulta_cuentacontable', [
                        'label' => 'Cuenta Haber (inventario)',
                        'inputName' => 'cuentacontable_haber_id',
                        'inputId' => 'cuentacontable_haber_id',
                        'cuentaId' => $cuentaHaber['id'] ?? ($filtros['cuentacontable_haber_id'] ?? ''),
                        'codigo' => $cuentaHaber['codigo'] ?? '',
                        'descripcion' => $cuentaHaber['nombre'] ?? '',
                        'required' => true,
                        'col_label' => $colLabel,
                        'col_input' => 'col-lg-10',
                    ])

                    <div class="form-group row">
                        <label for="observacion" class="{{ $colLabel }}">Observación</label>
                        <div class="col-lg-10">
                            <input type="text" name="observacion" id="observacion" class="form-control"
                                   maxlength="255" value="{{ $filtros['observacion'] ?? '' }}">
                        </div>
                    </div>

                    <div class="mb-3">
                        <button type="button" class="btn btn-primary btn-sm" id="btn-preview-ajuste-costo-tito">
                            <i class="fa fa-search"></i> Previsualizar
                        </button>
                        <span class="small text-muted ml-2" id="act-preview-hint"></span>
                    </div>

                    <div id="act-error" class="alert alert-danger d-none py-2 small"></div>

                    {{-- Bloque 2: COM --}}
                    <div class="card card-outline card-info mb-3 d-none" id="act-bloque-com">
                        <div class="card-header py-2">
                            <strong>1. COM a modificar</strong>
                            <span class="small text-muted ml-2">Prorrateo por importe en pesos. Desmarcar las que no deben tocarse.</span>
                        </div>
                        <div class="card-body py-2">
                            <div class="mb-1">
                                <button type="button" class="btn btn-outline-secondary btn-xs btn-sm py-0" id="act-com-todas">Todas</button>
                                <button type="button" class="btn btn-outline-secondary btn-xs btn-sm py-0" id="act-com-ninguna">Ninguna</button>
                            </div>
                            <div class="table-responsive" style="max-height: 16rem;">
                                <table class="table table-sm table-bordered mb-0">
                                    <thead style="background:#85C1E9;color:#17202A;">
                                        <tr>
                                            <th style="width:2rem"></th>
                                            <th>Fecha</th>
                                            <th>COM</th>
                                            <th class="text-right">Cantidad</th>
                                            <th class="text-right">$/u antes</th>
                                            <th class="text-right">Ajuste</th>
                                            <th class="text-right">$/u después</th>
                                            <th class="text-right">Importe $ después</th>
                                        </tr>
                                    </thead>
                                    <tbody id="act-com-tbody"></tbody>
                                </table>
                            </div>
                            <p class="small mb-0 mt-2" id="act-promedio-resumen"></p>
                        </div>
                    </div>

                    {{-- Bloque 3: TRA --}}
                    <div class="card card-outline card-warning mb-3 d-none" id="act-bloque-tra">
                        <div class="card-header py-2">
                            <strong>2. TRA del mes de la fecha</strong>
                            <span class="small text-muted ml-2" id="act-tra-rango"></span>
                        </div>
                        <div class="card-body py-2">
                            <p class="small text-muted" id="act-tra-aviso"></p>
                            <div class="mb-1">
                                <button type="button" class="btn btn-outline-secondary btn-xs btn-sm py-0" id="act-tra-cambios">Solo con diferencias</button>
                                <button type="button" class="btn btn-outline-secondary btn-xs btn-sm py-0" id="act-tra-todas">Todas</button>
                                <button type="button" class="btn btn-outline-secondary btn-xs btn-sm py-0" id="act-tra-ninguna">Ninguna (solo COM)</button>
                            </div>
                            <div class="table-responsive" style="max-height: 16rem;">
                                <table class="table table-sm table-bordered mb-0">
                                    <thead style="background:#85C1E9;color:#17202A;">
                                        <tr>
                                            <th style="width:2rem"></th>
                                            <th>Fecha</th>
                                            <th>TRA</th>
                                            <th class="text-right">Cantidad</th>
                                            <th class="text-right">Precio</th>
                                            <th class="text-right">Nuevo</th>
                                            <th class="text-right">Importe nuevo</th>
                                        </tr>
                                    </thead>
                                    <tbody id="act-tra-tbody"></tbody>
                                </table>
                            </div>
                            <p class="small mb-0 mt-2 text-muted" id="act-tra-vacio"></p>
                        </div>
                    </div>

                    {{-- Asiento preview --}}
                    <div class="card card-outline card-secondary mb-2 d-none" id="act-bloque-asiento">
                        <div class="card-header py-2"><strong>3. Asiento a generar</strong></div>
                        <div class="card-body py-2">
                            <table class="table table-sm table-bordered mb-0" style="max-width:40rem;">
                                <thead style="background:#85C1E9;color:#17202A;">
                                    <tr>
                                        <th>D/H</th>
                                        <th>Cuenta</th>
                                        <th class="text-right">Importe</th>
                                    </tr>
                                </thead>
                                <tbody id="act-asiento-tbody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="card-footer">
                    <button type="button" class="btn btn-primary btn-sm" id="btn-preview-ajuste-costo-tito-footer">
                        <i class="fa fa-search"></i> Previsualizar
                    </button>
                    <button type="submit" class="btn btn-success btn-sm" id="btn-aplicar-ajuste-costo-tito">
                        <i class="fa fa-check"></i> Aplicar ajuste
                    </button>
                    <span class="small text-muted ml-2" id="act-aplicar-hint">Primero Previsualizar; después Aplicar.</span>
                </div>
            </form>
        </div>
    </div>
</div>

@include('includes.stock.modalconsultaarticulo')
@include('includes.contable.modalconsultacuentacontable')
@endsection

@section('styles')
<style>
    /* SKU TITO tipo 100000-006 no entra en el ancho default del partial */
    #form-ajuste-costo-tito .tm-articulo-campo .codigoarticulo {
        width: 9.5rem !important;
    }
</style>
@endsection

@section('scripts')
<script>
window.ajusteCostoTitoUrls = {
    preview: @json(route('preview_ajuste_costo_tito')),
    sugerirCuentas: @json(route('sugerir_cuentas_ajuste_costo_tito')),
};
</script>
<script src="{{ asset('assets/pages/scripts/stock/articulo/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/stock/articulo/consulta.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/contable/cuentacontable/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/contable/cuentacontable/consulta.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/contable/ajuste_costo_tito/form.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/contable/ajuste_costo_tito/form.js')) ?: time() }}"></script>
@endsection
