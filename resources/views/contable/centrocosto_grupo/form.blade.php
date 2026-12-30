<div class="form-group row">
    <label for="codigo" class="col-lg-3 control-label text-right pr-2 requerido">C&oacute;digo</label>
    <div class="col-lg-2">
        <input type="text" name="codigo" id="codigo" class="form-control" maxlength="10"
               value="{{ old('codigo', $data->codigo ?? '') }}" required>
    </div>
</div>
<div class="form-group row">
    <label for="nombre" class="col-lg-3 control-label text-right pr-2 requerido">Nombre</label>
    <div class="col-lg-5">
        <input type="text" name="nombre" id="nombre" class="form-control" maxlength="80"
               value="{{ old('nombre', $data->nombre ?? '') }}" required>
    </div>
</div>
