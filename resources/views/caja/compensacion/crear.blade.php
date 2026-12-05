@extends("theme.$theme.layout")

@section('titulo')
    Nueva compensación
@endsection

@section('styles')
<link rel="stylesheet" href="{{ asset('assets/css/tabla-ancha-reporte.css') }}?v={{ @filemtime(public_path('assets/css/tabla-ancha-reporte.css')) ?: time() }}">
@endsection

@section('scripts')
<script src="{{ asset('assets/pages/scripts/admin/crear.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/admin/tabla-ancha-reporte.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/admin/tabla-ancha-reporte.js')) ?: time() }}"></script>
<script>
window.compensacionUrls = {
    abiertos: @json(route('abiertos_compensacion')),
    preview: @json(route('preview_compensacion')),
    litigio: @json(url('caja/compensacion/cc/__TIPO__/__ID__/litigio')),
    puedeLitigio: @json(can('crear-compensacion-cliente-proveedor', false)),
};
</script>
<script src="{{ asset('assets/pages/scripts/caja/compensacion/form.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/caja/compensacion/form.js')) ?: time() }}"></script>
@endsection

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')

        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title">Nueva compensación cliente-proveedor</h3>
                <div class="card-tools">
                    <a href="{{ route('compensacion_cliente_proveedor') }}" class="btn btn-outline-light btn-sm">
                        <i class="fa fa-reply-all"></i> Volver
                    </a>
                </div>
            </div>
            <form action="{{ route('guardar_compensacion') }}" method="POST" enctype="multipart/form-data"
                  class="form-horizontal" id="form-compensacion" data-enter-campos="1">
                @csrf
                <div class="card-body">
                    <div class="form-group row">
                        <label class="col-lg-2 control-label text-right pr-2">Empresa</label>
                        <div class="col-lg-4">
                            <select name="empresa_id" id="empresa_id" class="form-control" required>
                                @if ($empresa_query->count() > 1)
                                    <option value="">Seleccione…</option>
                                @endif
                                @foreach ($empresa_query as $emp)
                                    <option value="{{ $emp->id }}" @selected((int) old('empresa_id', $empresa_id) === (int) $emp->id)>
                                        {{ $emp->nombre }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <label class="col-lg-2 control-label text-right pr-2">Fecha</label>
                        <div class="col-lg-3">
                            <input type="date" name="fecha" id="fecha" class="form-control"
                                   value="{{ old('fecha', now()->toDateString()) }}" required>
                        </div>
                    </div>
                    <div class="form-group row">
                        <label class="col-lg-2 control-label text-right pr-2">Vínculo</label>
                        <div class="col-lg-6">
                            <select name="vinculo_id" id="vinculo_id" class="form-control" required>
                                <option value="">Seleccione vínculo con acuerdo activo…</option>
                                @foreach ($vinculos as $v)
                                    <option value="{{ $v->id }}"
                                            data-cliente="{{ $v->cliente->codigo ?? '' }} — {{ $v->cliente->nombre ?? '' }}"
                                            data-proveedor="{{ $v->proveedor->codigo ?? '' }} — {{ $v->proveedor->nombre ?? '' }}"
                                            @selected((int) old('vinculo_id') === (int) $v->id)>
                                        #{{ $v->id }} · Cli {{ $v->cliente->codigo ?? '' }} / Prov {{ $v->proveedor->codigo ?? '' }}
                                    </option>
                                @endforeach
                            </select>
                            <small class="text-muted" id="vinculo-detalle"></small>
                        </div>
                        <label class="col-lg-1 control-label text-right pr-2">Moneda</label>
                        <div class="col-lg-2">
                            <select name="moneda_id" id="moneda_id" class="form-control" required>
                                @foreach ($monedas as $m)
                                    <option value="{{ $m->id }}" @selected((int) old('moneda_id', 1) === (int) $m->id)>
                                        {{ $m->abreviatura }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="form-group row">
                        <label class="col-lg-2 control-label text-right pr-2">Cotización</label>
                        <div class="col-lg-2">
                            <input type="number" step="0.000001" min="0" name="cotizacion" id="cotizacion"
                                   class="form-control" value="{{ old('cotizacion', '1') }}">
                        </div>
                        <label class="col-lg-2 control-label text-right pr-2">Modo asiento</label>
                        <div class="col-lg-2">
                            @php $modo = old('modo_asiento', $config->modo_asiento_default ?? 'PUENTE'); @endphp
                            <select name="modo_asiento" id="modo_asiento" class="form-control">
                                <option value="PUENTE" @selected($modo === 'PUENTE')>PUENTE</option>
                                <option value="DIRECTO" @selected($modo === 'DIRECTO')>DIRECTO</option>
                            </select>
                        </div>
                        <label class="col-lg-2 control-label text-right pr-2">Observaciones</label>
                        <div class="col-lg-2">
                            <input type="text" name="observaciones" class="form-control" value="{{ old('observaciones') }}">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-lg-6">
                            <h5 class="mb-2">CXC — Deudas del cliente</h5>
                            <div class="tabla-ancha-grilla" data-tabla-ancha>
                                <div class="tabla-ancha-scroll-top" hidden><div class="tabla-ancha-scroll-top-inner"></div></div>
                                <div class="tabla-ancha-wrap">
                                    <table class="table table-sm table-bordered mb-0 tabla-ancha" id="tabla-cxc">
                                        <thead style="background:#85C1E9;color:#17202A;">
                                            <tr>
                                                <th style="width:2rem;"></th>
                                                <th>Comprobante</th>
                                                <th>Vto</th>
                                                <th class="text-right">Saldo</th>
                                                <th class="text-right">Aplicar</th>
                                            </tr>
                                        </thead>
                                        <tbody id="tbody-cxc">
                                            <tr class="text-muted"><td colspan="5">Elija vínculo y moneda para cargar deudas.</td></tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <p class="mt-1 mb-0">Total CXC: <strong id="tot-cxc">0,00</strong></p>
                        </div>
                        <div class="col-lg-6">
                            <h5 class="mb-2">CXP — Deudas del proveedor</h5>
                            <div class="tabla-ancha-grilla" data-tabla-ancha>
                                <div class="tabla-ancha-scroll-top" hidden><div class="tabla-ancha-scroll-top-inner"></div></div>
                                <div class="tabla-ancha-wrap">
                                    <table class="table table-sm table-bordered mb-0 tabla-ancha" id="tabla-cxp">
                                        <thead style="background:#85C1E9;color:#17202A;">
                                            <tr>
                                                <th style="width:2rem;"></th>
                                                <th>Comprobante</th>
                                                <th>Vto</th>
                                                <th class="text-right">Saldo</th>
                                                <th class="text-right">Aplicar</th>
                                            </tr>
                                        </thead>
                                        <tbody id="tbody-cxp">
                                            <tr class="text-muted"><td colspan="5">Elija vínculo y moneda para cargar deudas.</td></tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <p class="mt-1 mb-0">Total CXP: <strong id="tot-cxp">0,00</strong></p>
                        </div>
                    </div>

                    <div class="alert alert-secondary mt-3 mb-0" id="preview-box">
                        Compensado: <strong id="tot-cmp">0,00</strong>
                        <span id="preview-msg" class="ml-2 text-muted"></span>
                    </div>

                    <div class="card card-outline card-primary mt-3 mb-0">
                        <div class="card-header py-2">
                            <h3 class="card-title mb-0"><i class="fa fa-plus-circle"></i> Archivos de la CMP</h3>
                        </div>
                        <div class="card-body">
                            <table class="table table-sm table-bordered" id="cmp-archivos-table">
                                <thead style="background:#85C1E9;color:#17202A;">
                                    <tr>
                                        <th>Archivo nuevo</th>
                                        <th style="width:5rem;">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td><input type="file" name="nombrearchivos[]" class="form-control"></td>
                                        <td>
                                            <button type="button" class="btn btn-accion-tabla js-quitar-archivo" title="Quitar">
                                                <i class="fa fa-times-circle text-danger"></i>
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                            <button type="button" class="btn btn-outline-primary btn-sm" id="cmp-agrega-archivo">
                                + Agrega renglón
                            </button>
                            <template id="cmp-template-renglon-archivo">
                                <tr>
                                    <td><input type="file" name="nombrearchivos[]" class="form-control"></td>
                                    <td>
                                        <button type="button" class="btn btn-accion-tabla js-quitar-archivo" title="Quitar">
                                            <i class="fa fa-times-circle text-danger"></i>
                                        </button>
                                    </td>
                                </tr>
                            </template>
                        </div>
                    </div>
                </div>
                <div class="card-footer">
                    <div class="row">
                        <div class="col-lg-2"></div>
                        <div class="col-lg-10">
                            <button type="submit" name="postear" value="0" class="btn btn-primary btn-sm">
                                Guardar borrador
                            </button>
                            @if (can('postear-compensacion-cliente-proveedor', false))
                                <button type="submit" name="postear" value="1" class="btn btn-success btn-sm">
                                    Guardar y postear
                                </button>
                            @endif
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
