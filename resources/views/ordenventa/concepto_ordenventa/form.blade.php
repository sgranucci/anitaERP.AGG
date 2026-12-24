<div class="form1">
    <div class="form-group row">
        <label for="nombre" class="col-lg-3 col-form-label requerido">Nombre</label>
        <div class="col-lg-4">
        <input type="text" name="nombre" id="nombre" class="form-control" value="{{old('nombre', $data->nombre ?? '')}}" required/>
        </div>
    </div>
    <div class="form-group row">
        <label for="tipo_iva" class="col-lg-3 col-form-label requerido">Tipo de IVA</label>
        <div class="col-lg-4">
            @php
                $tipoIvaSel = \App\Support\Ordenventa\ConceptoOrdenventaIvaSupport::opcionFormulario($data ?? null, old('tipo_iva'));
            @endphp
            <select name="tipo_iva" id="tipo_iva" class="form-control" required>
                @foreach ($impuesto_query ?? [] as $impuesto)
                    <option value="{{ $impuesto->id }}" {{ (string) $tipoIvaSel === (string) $impuesto->id ? 'selected' : '' }}>
                        {{ $impuesto->nombre }}
                    </option>
                @endforeach
                <option value="nogravado" {{ $tipoIvaSel === 'nogravado' ? 'selected' : '' }}>No Gravado</option>
            </select>
            <small class="form-text text-muted">
                En la factura, Exento y No Gravado salen sin IVA. Sellos suele ir en uno de esos dos.
            </small>
        </div>
    </div>
    <div class="form-group row">
        <label class="col-lg-3 col-form-label">Percepción de IVA</label>
        <div class="col-lg-5">
            <input type="hidden" name="incluye_percepcion_iva" value="0">
            <div class="custom-control custom-checkbox pt-2">
                <input type="checkbox" class="custom-control-input" name="incluye_percepcion_iva" id="incluye_percepcion_iva" value="1"
                    {{ old('incluye_percepcion_iva', isset($data) ? (bool) $data->incluye_percepcion_iva : true) ? 'checked' : '' }}>
                <label class="custom-control-label" for="incluye_percepcion_iva">Va a percepción de IVA</label>
            </div>
            <small class="form-text text-muted">
                Si está marcado, el concepto entra en la base de percepción de IVA de la orden y de la factura.
            </small>
        </div>
    </div>
    <div class="form-group row">
        <label class="col-lg-3 col-form-label">Percepción de IIBB</label>
        <div class="col-lg-5">
            <input type="hidden" name="incluye_percepcion_iibb" value="0">
            <div class="custom-control custom-checkbox pt-2">
                <input type="checkbox" class="custom-control-input" name="incluye_percepcion_iibb" id="incluye_percepcion_iibb" value="1"
                    {{ old('incluye_percepcion_iibb', isset($data) ? (bool) $data->incluye_percepcion_iibb : true) ? 'checked' : '' }}>
                <label class="custom-control-label" for="incluye_percepcion_iibb">Va a percepción de IIBB</label>
            </div>
            <small class="form-text text-muted">
                Si está marcado, el concepto entra en la base de percepción de IIBB de la orden y de la factura.
            </small>
        </div>
    </div>
    <div class="form-group row">
        <!-- textarea -->
        <label class="col-lg-3 col-form-label requerido">Observaciones</label>
        <div class="col-lg-5">
            <textarea id="detalle" name="observacion" class="form-control" rows="3" required placeholder="Detalle ...">{{old('observacion', $data->observacion ?? '')}}</textarea>
        </div>
    </div>
    <input type="hidden" name="creousuario_id" class="form-control" value="{{ auth()->id() }}"/>
</div>