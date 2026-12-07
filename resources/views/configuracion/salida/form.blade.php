<div class="form-group row">
    <label for="nombre" class="col-lg-3 col-form-label requerido">Nombre</label>
    <div class="col-lg-8">
    <input type="text" name="nombre" id="nombre" class="form-control" value="{{old('nombre', $data->nombre ?? '')}}" required/>
    </div>
</div>
<div class="form-group row">
    <label for="ubicacion_impresora_id" class="col-lg-3 col-form-label requerido">Ubicaci&oacute;n</label>
    <div class="col-lg-8">
        <select name="ubicacion_impresora_id" id="ubicacion_impresora_id" class="form-control" required>
            <option value="">Seleccione ubicaci&oacute;n…</option>
            @foreach ($ubicacion_impresora_query ?? [] as $ubicacion)
                <option value="{{ $ubicacion->id }}"
                    title="{{ $ubicacion->descripcion }}"
                    {{ (int) old('ubicacion_impresora_id', $data->ubicacion_impresora_id ?? 0) === (int) $ubicacion->id ? 'selected' : '' }}>
                    {{ $ubicacion->nombre }}
                </option>
            @endforeach
        </select>
    </div>
</div>
<div class="form-group row">
    <label for="comando" class="col-lg-3 col-form-label requerido">Comando de salida</label>
    <div class="col-lg-8">
    <input type="text" name="comando" id="comando" class="form-control" value="{{old('comando', $data->comando ?? '')}}" required/>
        <small class="form-text text-muted">
            Pedidos PDF (CUPS local): <code>{{ config('pedido.imprimir_script', base_path('bin/imprimir-pedido.sh')) }} "%s" NOMBRE_COLA</code>.
            Emisión OT / láser PDF (JetDirect, sin CUPS): <code>{{ base_path('bin/imprimir-pdf-laser.sh') }} "%s" IP</code>
            — OT Diego <code>160.132.0.203</code>, Gaby <code>160.132.0.183</code>, Monica/P1 <code>160.132.0.201</code>, Laura <code>160.132.0.200</code>.
            Etiquetas Zebra ZPL (CUPS o IP de red): <code>{{ base_path('bin/imprimir-etiqueta-zebra.sh') }} "%s" HOST_O_COLA</code>
            (artículos y recepción Surmar).
            Tickets térmicos: <code>{{ base_path('bin/gastronomia-print-ticket.sh') }} "%s" IP_IMPRESORA 9100</code>.
        </small>
    </div>
</div>
<div class="form-group row">
    <label class="col-lg-3 col-form-label text-right pr-2" for="sin_impresion">Impresión</label>
    <div class="col-lg-8">
        <div class="form-check mt-2">
            <input type="checkbox" name="sin_impresion" id="sin_impresion" class="form-check-input" value="1"
                {{ old('sin_impresion', $data->sin_impresion ?? false) ? 'checked' : '' }}>
            <label class="form-check-label" for="sin_impresion">No imprime</label>
            <p class="text-muted small mb-0">
                El pedido se graba y no sale papel. Sirve para asignarla en Configura salida a quien no debe imprimir.
                Ubicación y comando quedan vacíos.
            </p>
        </div>
        <div class="form-check mt-2">
            <input type="checkbox" name="envio_mail" id="envio_mail" class="form-check-input" value="1"
                {{ old('envio_mail', $data->envio_mail ?? false) ? 'checked' : '' }}>
            <label class="form-check-label" for="envio_mail">Envía por mail al cliente</label>
            <p class="text-muted small mb-0">
                En el programa de impresión, la copia con esta salida manda el PDF al email del cliente (subject: factura + nombre).
                Ubicación y comando quedan vacíos.
            </p>
        </div>
    </div>
</div>
<div class="form-group row">
    <label for="uso_salida_impresora_ids" class="col-lg-3 col-form-label">Usos</label>
    <div class="col-lg-8">
        @php
            $selectedUsos = old(
                'uso_salida_impresora_ids',
                ($data->exists ?? false) ? $data->usoSalidaImpresoras->pluck('id')->all() : []
            );
        @endphp
        <select name="uso_salida_impresora_ids[]" id="uso_salida_impresora_ids" data-placeholder="Usos de la impresora" class="form-control" data-fouc multiple>
            @foreach ($uso_salida_impresora_query ?? [] as $uso)
                @if (in_array((int) $uso->id, array_map('intval', (array) $selectedUsos), true))
                    <option value="{{ $uso->id }}" selected="selected" title="{{ $uso->descripcion }}">{{ $uso->nombre }}</option>
                @else
                    <option value="{{ $uso->id }}" title="{{ $uso->descripcion }}">{{ $uso->nombre }}</option>
                @endif
            @endforeach
        </select>
        <small class="form-text text-muted">
            Sin usos seleccionados la impresora queda como <strong>uso genérico</strong> (disponible para cualquier destino).
        </small>
    </div>
</div>
<script>
(function () {
    var chk = document.getElementById('sin_impresion');
    var chkMail = document.getElementById('envio_mail');
    var comando = document.getElementById('comando');
    var ubicacion = document.getElementById('ubicacion_impresora_id');
    if (!chk || !comando || !ubicacion) {
        return;
    }
    function sync() {
        var sinCola = chk.checked || (chkMail && chkMail.checked);
        if (chk.checked && chkMail && chkMail.checked) {
            chkMail.checked = false;
            sinCola = true;
        }
        comando.required = !sinCola;
        ubicacion.required = !sinCola;
        var labelComando = comando.closest('.form-group').querySelector('label');
        var labelUbicacion = ubicacion.closest('.form-group').querySelector('label');
        if (labelComando) {
            labelComando.classList.toggle('requerido', !sinCola);
        }
        if (labelUbicacion) {
            labelUbicacion.classList.toggle('requerido', !sinCola);
        }
    }
    chk.addEventListener('change', sync);
    if (chkMail) {
        chkMail.addEventListener('change', function () {
            if (chkMail.checked) {
                chk.checked = false;
            }
            sync();
        });
    }
    sync();
})();
</script>
