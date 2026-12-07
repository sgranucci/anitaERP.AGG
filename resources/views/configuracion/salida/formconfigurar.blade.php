@php
    $salidaSeleccionadaId = old('salida_id', $datas['salida_id'] ?? '');
    $salidaSeleccionada = $salidas_query->firstWhere('id', (int) $salidaSeleccionadaId);
    $salidaSeleccionadaTexto = $salidaSeleccionada
        ? $salidaSeleccionada->nombre . ' — ' . (
            $salidaSeleccionada->sin_impresion
                ? 'No imprime'
                : ($salidaSeleccionada->envio_mail ? 'Mail al cliente' : $salidaSeleccionada->ubicacion)
        )
        : '';
    $salidaUbicacionHintClase = $salidaSeleccionada ? '' : 'd-none';
@endphp
<div class="form-group row">
    <label for="salida_seleccionada_texto" class="col-lg-3 col-form-label text-right pr-2 requerido">Salida</label>
    <div class="col-lg-6">
        <input type="hidden" name="salida_id" id="salida_id" value="{{ $salidaSeleccionadaId }}" required>
        <div class="input-group">
            <input type="text"
                   id="salida_seleccionada_texto"
                   class="form-control"
                   readonly
                   value="{{ $salidaSeleccionadaTexto }}"
                   placeholder="Seleccione una impresora…">
            <div class="input-group-append">
                <button type="button" class="btn btn-outline-primary" id="btn_abrir_modal_salida" title="Buscar impresora">
                    <i class="fa fa-search"></i> Buscar
                </button>
            </div>
        </div>
        <small class="form-text text-muted {{ $salidaUbicacionHintClase }}" id="salida_ubicacion_hint">
            @if ($salidaSeleccionada)
                @if ($salidaSeleccionada->sin_impresion)
                    Esta salida no envía el pedido a ninguna impresora.
                @elseif ($salidaSeleccionada->envio_mail)
                    Esta salida envía el PDF por mail al cliente (programa de impresión).
                @else
                    Ubicación: {{ $salidaSeleccionada->ubicacion }}
                @endif
            @endif
        </small>
    </div>
</div>
@include('includes.configuracion.modal-seleccion-salida', ['salidas' => $salidas_query])
<input type="hidden" name="programa" id="programa" class="form-control" value="{{ $programa }}"/>
<input type="hidden" name="urlretorno" id="urlretorno" class="form-control" value="{{ $urlRetorno ?? '' }}"/>
@if (in_array($programa ?? '', [
    \App\Support\Configuracion\SeteoSalidaProgramaSupport::VENTAS_FACTURA,
    \App\Support\Configuracion\SeteoSalidaProgramaSupport::VENTAS_COMPROBANTES,
], true))
<div class="form-group row">
    <label class="col-lg-3 col-form-label text-right pr-2">Al grabar factura</label>
    <div class="col-lg-6">
        <div class="form-check">
            <input type="checkbox" name="disparar_al_grabar" id="disparar_al_grabar" class="form-check-input" value="1"
                {{ !empty($datas['disparar_al_grabar']) ? 'checked' : '' }}>
            <label class="form-check-label" for="disparar_al_grabar">
                Al facturar, abrir la impresión en la impresora seteada de este usuario
            </label>
            <p class="text-muted small mb-0">
                Se graba con Actualizar y queda solo para el usuario que está logueado.
                La impresora de arriba es la cola que recibe ese papel.
            </p>
        </div>
    </div>
</div>
@endif
