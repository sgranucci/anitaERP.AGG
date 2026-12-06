<div class="form-group row">
    <label for="nombre" class="col-lg-3 control-label text-right pr-2 requerido">Nombre</label>
    <div class="col-lg-8">
        <input type="text" name="nombre" id="nombre" class="form-control" value="{{ old('nombre', $data->nombre ?? '') }}" required/>
    </div>
</div>
<div class="form-group row">
    <label for="comisionventa" class="col-lg-3 control-label text-right pr-2">Comisión ventas</label>
    <div class="col-lg-3">
        <input type="number" step="0.01" name="comisionventa" id="comisionventa" class="form-control" value="{{ old('comisionventa', $data->comisionventa ?? '') }}" required/>
    </div>
</div>
<div class="form-group row">
    <label for="comisioncobranza" class="col-lg-3 control-label text-right pr-2">Comisión cobranzas</label>
    <div class="col-lg-3">
        <input type="number" step="0.01" name="comisioncobranza" id="comisioncobranza" class="form-control" value="{{ old('comisioncobranza', $data->comisioncobranza ?? '') }}" required/>
    </div>
</div>
<div class="form-group row">
    <label for="aplicasobre" class="col-lg-3 control-label text-right pr-2">Aplica sobre</label>
    <div class="col-lg-3">
        <select name="aplicasobre" id="aplicasobre" class="form-control" required>
            @foreach ($aplicasobre_enum as $value)
                <option value="{{ $value['nombre'] }}" @if (($value['nombre'] ?? '') == old('aplicasobre', $data->aplicasobre ?? '')) selected @endif>
                    {{ $value['nombre'] }}
                </option>
            @endforeach
        </select>
    </div>
</div>
@include('includes.form-empresa-asignada', [
    'empresa_query' => $empresa_query,
    'empresa_id' => $data->empresa_id ?? null,
    'required' => false,
    'permite_vacio' => true,
    'opcion_vacia' => '— Sin empresa —',
    'mostrar_id' => true,
    'col_label' => 'col-lg-3 control-label text-right pr-2',
    'col_input' => 'col-lg-8',
])
<div class="form-group row">
    <label for="legajo_id" class="col-lg-3 control-label text-right pr-2">Legajo</label>
    <div class="col-lg-3">
        <input type="number" name="legajo_id" id="legajo_id" class="form-control" value="{{ old('legajo_id', $data->legajo_id ?? '') }}" required/>
    </div>
</div>
<div class="form-group row">
    <label for="email" class="col-lg-3 control-label text-right pr-2">Email</label>
    <div class="col-lg-8">
        <div class="input-group">
            <div class="input-group-prepend">
                <span class="input-group-text"><i class="fas fa-envelope"></i></span>
            </div>
            <input type="text" name="email" id="email" class="form-control"
                value="{{ old('email', $data->email ?? '') }}"
                placeholder="{{ \App\Support\Mail\EmailsMultiplesSupport::PLACEHOLDER }}"
                title="{{ \App\Support\Mail\EmailsMultiplesSupport::TITLE }}"
                autocomplete="off" maxlength="255">
        </div>
    </div>
</div>
<div class="form-group row">
    <label for="codigo" class="col-lg-3 control-label text-right pr-2">Código Anita</label>
    <div class="col-lg-3">
        <input type="text" name="codigo" id="codigo" class="form-control"
            value="{{ old('codigo', $data->codigo ?? '') }}"
            @if (isset($data->id)) readonly @endif maxlength="10"/>
    </div>
</div>
<div class="form-group row">
    <label for="estado" class="col-lg-3 control-label text-right pr-2">Estado</label>
    <div class="col-lg-3">
        <select name="estado" id="estado" class="form-control" required>
            @foreach ($estado_enum as $value)
                <option value="{{ $value['nombre'] }}" @if (($value['nombre'] ?? '') == old('estado', $data->estado ?? '')) selected @endif>
                    {{ $value['nombre'] }}
                </option>
            @endforeach
        </select>
    </div>
</div>
