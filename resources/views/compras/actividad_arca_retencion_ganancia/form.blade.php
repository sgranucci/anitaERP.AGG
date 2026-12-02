@include('includes.form-error')
@include('includes.mensaje')

@php $esEdicion = isset($data) && $data->id; @endphp

<form method="POST" data-enter-campos="1" class="form-horizontal"
      action="{{ $esEdicion ? route('actualizar_actividad_arca_retencion_ganancia', $data->id) : route('guardar_actividad_arca_retencion_ganancia') }}">
    @csrf
    @if ($esEdicion)
        @method('PUT')
    @endif

    <div class="form-group row">
        <label class="col-lg-4 control-label text-right pr-2 requerido">Id actividad ARCA</label>
        <div class="col-lg-3">
            <input type="number" name="actividad_id" class="form-control" required min="1"
                   value="{{ old('actividad_id', $data->actividad_id ?? '') }}">
        </div>
    </div>

    <div class="form-group row">
        <label class="col-lg-4 control-label text-right pr-2 requerido">Nombre actividad</label>
        <div class="col-lg-7">
            <input type="text" name="nombre" class="form-control" required maxlength="255"
                   value="{{ old('nombre', $data->nombre ?? '') }}">
        </div>
    </div>

    <div class="form-group row">
        <label class="col-lg-4 control-label text-right pr-2 requerido">Tipo persona</label>
        <div class="col-lg-5">
            <select name="tipo_persona" class="form-control" required>
                @foreach ($tipos as $id => $nombre)
                    <option value="{{ $id }}" @if (old('tipo_persona', $data->tipo_persona ?? 'A') === $id) selected @endif>{{ $nombre }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="form-group row">
        <label class="col-lg-4 control-label text-right pr-2">Retiene ganancias</label>
        <div class="col-lg-3">
            <select name="retiene" class="form-control">
                <option value="">—</option>
                <option value="S" @if (old('retiene', $data->retiene ?? '') === 'S') selected @endif>Retiene ganancias</option>
                <option value="N" @if (old('retiene', $data->retiene ?? '') === 'N') selected @endif>No retiene ganancias</option>
            </select>
        </div>
    </div>

    <div class="form-group row">
        <label class="col-lg-4 control-label text-right pr-2">Condición de ganancias</label>
        <div class="col-lg-3">
            <select name="condicion_ganancia" class="form-control">
                <option value="">—</option>
                <option value="I" @if (old('condicion_ganancia', $data->condicion_ganancia ?? '') === 'I') selected @endif>Inscripto</option>
                <option value="N" @if (old('condicion_ganancia', $data->condicion_ganancia ?? '') === 'N') selected @endif>No inscripto</option>
            </select>
        </div>
    </div>

    <div class="form-group row">
        <label class="col-lg-4 control-label text-right pr-2">Código de retención</label>
        <div class="col-lg-7">
            <select name="retencionganancia_id" class="form-control">
                <option value="">— Sin código —</option>
                @foreach ($retenciones as $ret)
                    <option value="{{ $ret->id }}"
                        @if ((string) old('retencionganancia_id', $data->retencionganancia_id ?? '') === (string) $ret->id) selected @endif>
                        {{ $ret->codigo }} — {{ $ret->nombre }}
                    </option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="form-group row">
        <label class="col-lg-4 control-label text-right pr-2 requerido">Acción</label>
        <div class="col-lg-5">
            <select name="accion" class="form-control" required>
                @foreach ($acciones as $id => $nombre)
                    <option value="{{ $id }}" @if (old('accion', $data->accion ?? 'normal') === $id) selected @endif>{{ $nombre }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="form-group row">
        <label class="col-lg-4 control-label text-right pr-2">Observación</label>
        <div class="col-lg-7">
            <textarea name="observacion" class="form-control" rows="2" maxlength="2000">{{ old('observacion', $data->observacion ?? '') }}</textarea>
        </div>
    </div>

    <div class="form-group row">
        <label class="col-lg-4 control-label text-right pr-2">Activo</label>
        <div class="col-lg-7">
            <div class="form-check mt-2">
                <input type="checkbox" class="form-check-input" name="activo" id="activo" value="1"
                       @if (old('activo', $data->activo ?? true)) checked @endif>
                <label class="form-check-label" for="activo">Activo</label>
            </div>
        </div>
    </div>

    <button type="submit" class="btn btn-primary btn-sm">{{ $esEdicion ? 'Actualizar' : 'Guardar' }}</button>
</form>
