@php
    use App\Support\Configuracion\EntornoEmpresaSupport;
    $esFerli = EntornoEmpresaSupport::esFerli();
    $incluye = (string) old('incluyeimpuesto', $data->incluyeimpuesto ?? '');
    $tipoNumeracionId = old('tiponumeracion_id', $data->tiponumeracion_id ?? '');
@endphp
<div class="form-group row">
    <label for="nombre" class="col-lg-3 control-label text-right pr-2 requerido">Nombre</label>
    <div class="col-lg-8">
        <input type="text" name="nombre" id="nombre" class="form-control" value="{{ old('nombre', $data->nombre ?? '') }}" required>
    </div>
</div>
<div class="form-group row">
    <label for="formula" class="col-lg-3 control-label text-right pr-2 requerido">Fórmula</label>
    <div class="col-lg-8">
        <input type="text" name="formula" id="formula" class="form-control" value="{{ old('formula', $data->formula ?? '') }}" required>
    </div>
</div>
<div class="form-group row">
    <label for="incluyeimpuesto" class="col-lg-3 control-label text-right pr-2 requerido">Incluye impuestos</label>
    <div class="col-lg-3">
        <select name="incluyeimpuesto" id="incluyeimpuesto" class="form-control" required>
            <option value="">Elija</option>
            <option value="1" @if ($incluye === '1') selected @endif>S</option>
            <option value="2" @if ($incluye === '2') selected @endif>N</option>
        </select>
    </div>
</div>
<div class="form-group row">
    <label for="codigo" class="col-lg-3 control-label text-right pr-2 requerido">Código ANITA</label>
    <div class="col-lg-4">
        <input type="number" name="codigo" id="codigo" class="form-control" value="{{ old('codigo', $data->codigo ?? '') }}" required>
    </div>
</div>
@if ($esFerli)
    <div class="form-group row">
        <label for="desdetalle" class="col-lg-3 control-label text-right pr-2 requerido">Desde talle</label>
        <div class="col-lg-2">
            <input type="text" name="desdetalle" id="desdetalle" class="form-control" value="{{ old('desdetalle', $data->desdetalle ?? '') }}" required>
        </div>
    </div>
    <div class="form-group row">
        <label for="hastatalle" class="col-lg-3 control-label text-right pr-2 requerido">Hasta talle</label>
        <div class="col-lg-2">
            <input type="text" name="hastatalle" id="hastatalle" class="form-control" value="{{ old('hastatalle', $data->hastatalle ?? '') }}" required>
        </div>
    </div>
    <div class="form-group row">
        <label for="tiponumeracion_id" class="col-lg-3 control-label text-right pr-2 requerido">Tipo de numeración</label>
        <div class="col-lg-4">
            <select name="tiponumeracion_id" id="tiponumeracion_id" class="form-control" required>
                <option value="">Elija tipo de numeración</option>
                @foreach ($tiponumeracion_query as $tiponumeracion)
                    <option value="{{ $tiponumeracion->id }}" @if ((string) $tipoNumeracionId === (string) $tiponumeracion->id) selected @endif>
                        {{ $tiponumeracion->nombre }}
                    </option>
                @endforeach
            </select>
        </div>
    </div>
@endif
