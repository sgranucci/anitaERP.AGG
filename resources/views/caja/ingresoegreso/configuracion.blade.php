@extends("theme.$theme.layout")

@section('titulo')
    Configuración de ingresos y egresos
@endsection

@section('scripts')
<script src="{{ asset('assets/pages/scripts/admin/crear.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/caja/cuentacaja/consulta.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/caja/cuentacaja/consulta.js')) ?: time() }}"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof activa_eventos_consultacuentacaja === 'function') {
        activa_eventos_consultacuentacaja();
    }
    var sel = document.getElementById('muestra_multicheque');
    var bloque = document.getElementById('bloque-cuenta-multicheque');
    if (sel && bloque) {
        var sync = function () {
            bloque.style.display = sel.value === '1' ? '' : 'none';
        };
        sel.addEventListener('change', sync);
        sync();
    }
});
</script>
@endsection

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.form-error')
        @include('includes.mensaje')
        <div class="card card-primary">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between">
                <h3 class="card-title mb-0">Configuración de ingresos y egresos</h3>
                <div class="card-tools ml-auto">
                    @include('includes.caja.boton-manual-ingresoegreso')
                </div>
            </div>
            <form action="{{ route('actualizar_configuracion_ingresoegreso') }}" id="form-general" class="form-horizontal form--label-right" method="POST" autocomplete="off" data-enter-campos="1">
                @csrf
                @method('PUT')
                <div class="card-body">
                    @php
                        $valorCobranza = old('muestra_cobranza_tarjeta', $muestraCobranzaTarjeta ?? '0');
                        $valorCobranza = (string) $valorCobranza === '1' ? '1' : '0';
                    @endphp
                    <div class="form-group row">
                        <label for="muestra_cobranza_tarjeta" class="col-lg-4 control-label text-right pr-2">Cobranza de tarjeta</label>
                        <div class="col-lg-4">
                            <select class="form-control" name="muestra_cobranza_tarjeta" id="muestra_cobranza_tarjeta" required>
                                <option value="1" @selected($valorCobranza === '1')>Visible</option>
                                <option value="0" @selected($valorCobranza === '0')>Oculta</option>
                            </select>
                            <small class="form-text text-muted">
                                Visible: al cargar un ingreso o egreso aparece la opción Cobranza de tarjeta.
                                Oculta: esa opción no se ofrece. Un movimiento que ya la tiene se puede seguir editando.
                            </small>
                        </div>
                    </div>

                    @php
                        $valorMulticheque = old('muestra_multicheque', $muestraMulticheque ?? '0');
                        $valorMulticheque = (string) $valorMulticheque === '1' ? '1' : '0';
                        $cuentaMhId = (int) old('multicheque_cuentacaja_id', $multichequeCuentacajaId ?? 0);
                        $cuentaMh = $multichequeCuenta ?? null;
                        if ($cuentaMhId > 0 && (! $cuentaMh || (int) $cuentaMh->id !== $cuentaMhId)) {
                            $cuentaMh = \App\Models\Caja\Cuentacaja::query()->find($cuentaMhId);
                        }
                    @endphp
                    <div class="form-group row">
                        <label for="muestra_multicheque" class="col-lg-4 control-label text-right pr-2">Ingreso Multicheque</label>
                        <div class="col-lg-4">
                            <select class="form-control" name="muestra_multicheque" id="muestra_multicheque" required>
                                <option value="1" @selected($valorMulticheque === '1')>Visible</option>
                                <option value="0" @selected($valorMulticheque === '0')>Oculta</option>
                            </select>
                            <small class="form-text text-muted">
                                Visible: al cargar un ingreso o egreso aparece la opción Ingreso Multicheque (IMC).
                                Oculta: esa opción no se ofrece. Un movimiento que ya es IMC se puede seguir editando.
                            </small>
                        </div>
                    </div>
                    <div id="bloque-cuenta-multicheque" @if ($valorMulticheque !== '1') style="display:none;" @endif>
                    @include('caja.partials.campo_consulta_cuentacaja', [
                        'prefix' => 'multicheque_cfg',
                        'layout' => 'form_row',
                        'label' => 'Cuenta Multicheque',
                        'inputName' => 'multicheque_cuentacaja_id',
                        'inputId' => 'multicheque_cuentacaja_id',
                        'cuentacajaId' => $cuentaMhId ?: '',
                        'codigo' => $cuentaMh->codigo ?? '',
                        'nombre' => $cuentaMh->nombre ?? '',
                        'col_label' => 'col-lg-4 control-label text-right pr-2',
                        'col_input' => 'col-lg-7',
                        'required' => false,
                        'ayuda' => 'Clearing de cobranzas Multicheque y contrapartida Haber del I/E IMC. Default sugerido: código 341.',
                    ])
                    </div>

                    @php
                        $valorOpv = old('muestra_operacion_varia', $muestraOperacionVaria ?? '0');
                        $valorOpv = (string) $valorOpv === '1' ? '1' : '0';
                    @endphp
                    <div class="form-group row">
                        <label for="muestra_operacion_varia" class="col-lg-4 control-label text-right pr-2">Operación varia</label>
                        <div class="col-lg-4">
                            <select class="form-control" name="muestra_operacion_varia" id="muestra_operacion_varia" required>
                                <option value="1" @selected($valorOpv === '1')>Visible</option>
                                <option value="0" @selected($valorOpv === '0')>Oculta</option>
                            </select>
                            <small class="form-text text-muted">
                                Visible: al cargar un ingreso o egreso aparece la opción Operación varia (OPV), solo asiento contable sin cuentas de caja.
                                Oculta: esa opción no se ofrece. Un movimiento que ya es OPV se puede seguir editando.
                            </small>
                        </div>
                    </div>
                </div>
                <div class="card-footer">
                    <div class="row">
                        <div class="col-lg-4"></div>
                        <div class="col-lg-6">
                            @if (can('actualizar-configuracion-ingresoegreso', false))
                                @include('includes.boton-form-editar')
                            @endif
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@include('includes.caja.modalconsultacuentacaja')
@endsection
