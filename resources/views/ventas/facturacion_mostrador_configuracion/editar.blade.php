@extends("theme.$theme.layout")
@section('titulo')
    Cobranza contado mostrador
@endsection

@section('scripts')
<script src="{{ asset('assets/pages/scripts/admin/crear.js') }}" type="text/javascript"></script>
@endsection

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')
        <div class="card card-primary">
            <div class="card-header">
                <h3 class="card-title"><i class="fa fa-cash-register"></i> Cobranza al contado en facturaci&oacute;n mostrador</h3>
            </div>
            <form method="POST" action="{{ route('actualizar_facturacion_mostrador_configuracion') }}" class="form-horizontal" autocomplete="off" data-enter-campos="1">
                @csrf
                @method('PUT')
                <div class="card-body">
                    <div class="alert alert-info py-2 mb-3">
                        Si est&aacute; habilitado y la condici&oacute;n de venta tiene el tilde &laquo;Abre cobranza&raquo;,
                        al grabar la factura se abre un modal de medios (efectivo / cheques).
                        El segundo flag define si la factura abre cuenta corriente y climov (asiento VTA + TES)
                        o si el asiento va directo a los medios (como gastronom&iacute;a / locales).
                    </div>

                    <div class="form-group row">
                        <label class="col-lg-3 control-label text-right pr-2" for="empresa_id">Empresa</label>
                        <div class="col-lg-4">
                            <select name="empresa_id" id="empresa_id" class="form-control"
                                onchange="window.location='{{ route('facturacion_mostrador_configuracion') }}?empresa_id='+this.value">
                                @foreach ($empresa_query as $e)
                                    <option value="{{ $e->id }}" @selected((int) $empresa_id === (int) $e->id)>{{ $e->nombre }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="form-group row">
                        <label class="col-lg-3 control-label text-right pr-2">Cobranza contado</label>
                        <div class="col-lg-6">
                            <div class="form-check">
                                <input type="checkbox" class="form-check-input" name="cobranza_contado_habilitada" id="cobranza_contado_habilitada" value="1"
                                    @checked(old('cobranza_contado_habilitada', $config->cobranza_contado_habilitada))>
                                <label class="form-check-label" for="cobranza_contado_habilitada">
                                    Abrir modal de cobranza al facturar con condici&oacute;n &laquo;abre cobranza&raquo;
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="form-group row">
                        <label class="col-lg-3 control-label text-right pr-2">CC / climov</label>
                        <div class="col-lg-6">
                            <div class="form-check">
                                <input type="checkbox" class="form-check-input" name="contado_genera_cc_climov" id="contado_genera_cc_climov" value="1"
                                    @checked(old('contado_genera_cc_climov', $config->contado_genera_cc_climov))>
                                <label class="form-check-label" for="contado_genera_cc_climov">
                                    Factura contado genera cuenta corriente ERP + climov Anita (cliente no eventual); cobranza aplica la factura (VTA + TES)
                                </label>
                            </div>
                            <small class="form-text text-muted">
                                Sin este flag el asiento de la factura usa los medios de cobro directo (un solo asiento VTA).
                            </small>
                        </div>
                    </div>

                    <div class="form-group row">
                        <label class="col-lg-3 control-label text-right pr-2" for="usocuentacaja_id">Uso de cuentas de caja</label>
                        <div class="col-lg-5">
                            <select name="usocuentacaja_id" id="usocuentacaja_id" class="form-control">
                                <option value="">— Sin uso —</option>
                                @foreach ($usos as $uso)
                                    <option value="{{ $uso->id }}" @selected((int) old('usocuentacaja_id', $config->usocuentacaja_id) === (int) $uso->id)>
                                        {{ $uso->nombre }}
                                    </option>
                                @endforeach
                            </select>
                            <small class="form-text text-muted">
                                Las cuentas asignadas a este uso aparecen como botones r&aacute;pidos en el modal (ABM Uso de cuenta de caja).
                            </small>
                        </div>
                    </div>

                    <div class="form-group row">
                        <label class="col-lg-3 control-label text-right pr-2" for="tipotransaccion_caja_id">Tipo transacci&oacute;n caja</label>
                        <div class="col-lg-5">
                            <select name="tipotransaccion_caja_id" id="tipotransaccion_caja_id" class="form-control">
                                <option value="">— Elegir —</option>
                                @foreach ($tiposCaja as $tipo)
                                    <option value="{{ $tipo->id }}" @selected((int) old('tipotransaccion_caja_id', $config->tipotransaccion_caja_id) === (int) $tipo->id)>
                                        {{ $tipo->abreviatura }} — {{ $tipo->nombre }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="form-group row">
                        <label class="col-lg-3 control-label text-right pr-2" for="tolerancia_redondeo">Redondeo m&aacute;ximo ($)</label>
                        <div class="col-lg-5">
                            <input type="number" class="form-control" name="tolerancia_redondeo" id="tolerancia_redondeo"
                                step="0.01" min="0" required style="max-width: 10rem;"
                                value="{{ old('tolerancia_redondeo', number_format($toleranciaRedondeo, 2, '.', '')) }}"
                                @disabled(! $toleranciaEditable)>
                            <small class="form-text text-muted">
                                Hasta esta diferencia, el medio de cobro se ajusta al total de la factura.
                            </small>
                        </div>
                    </div>
                </div>
                <div class="card-footer">
                    <button type="submit" class="btn btn-success">
                        <i class="fa fa-save"></i> Guardar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
