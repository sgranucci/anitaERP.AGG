@php
    use App\Support\Configuracion\EntornoEmpresaSupport;
    use App\Support\Ventas\Ferli\NotaCreditoMotivoFabricaSupport;
    $esFerli = EntornoEmpresaSupport::esFerli();
    $muestraNcMotivo = NotaCreditoMotivoFabricaSupport::habilitado();
    $vuelve = (bool) old('vuelve_stock', $data->vuelve_stock ?? true);
    $activo = (bool) old('activo', $data->activo ?? true);
    $aplicaFabrica = (bool) old('aplica_fabrica', $data->aplica_fabrica ?? false);
    $depositoIdMotivo = old('deposito_id', $data->deposito_id ?? '');
    $depositoMotivo = null;
    if ($muestraNcMotivo && (int) $depositoIdMotivo > 0) {
        $depositoMotivo = \App\Models\Stock\Depmae::query()->find((int) $depositoIdMotivo);
    }
@endphp
<div class="form-group row">
    <label for="codigo" class="col-lg-3 control-label text-right pr-2 requerido">Código</label>
    <div class="col-lg-6">
        <input type="text" name="codigo" id="codigo" class="form-control" maxlength="40" required
               value="{{ old('codigo', $data->codigo ?? '') }}" autocomplete="off">
        <small class="form-text text-muted">Clave interna. No se reutiliza si el motivo ya tiene historial.</small>
    </div>
</div>
<div class="form-group row">
    <label for="nombre" class="col-lg-3 control-label text-right pr-2 requerido">Nombre</label>
    <div class="col-lg-6">
        <input type="text" name="nombre" id="nombre" class="form-control" maxlength="120" required
               value="{{ old('nombre', $data->nombre ?? '') }}">
    </div>
</div>
<div class="form-group row">
    <label for="orden" class="col-lg-3 control-label text-right pr-2">Orden</label>
    <div class="col-lg-3">
        <input type="number" name="orden" id="orden" class="form-control" min="0" max="9999"
               value="{{ old('orden', $data->orden ?? 0) }}">
    </div>
</div>
<div class="form-group row">
    <label class="col-lg-3 control-label text-right pr-2" for="vuelve_stock">Stock</label>
    <div class="col-lg-8">
    <input type="hidden" name="vuelve_stock" value="0">
        <div class="form-check">
            <input type="checkbox" name="vuelve_stock" id="vuelve_stock" class="form-check-input" value="1" {{ $vuelve ? 'checked' : '' }}>
            @if ($esFerli)
                <label class="form-check-label" for="vuelve_stock">El par vuelve al stock vendible</label>
            @else
                <label class="form-check-label" for="vuelve_stock">Vuelve al stock</label>
            @endif
        </div>
        @if ($esFerli)
            <small class="form-text text-muted">Como en Oracle: tildado vuelve al stock vendible. Destildado (Fallado, Dañado, Usado) el par no entra al stock.</small>
        @else
            <small class="form-text text-muted">Tildado: el reingreso suma stock. Destildado: el motivo no reingresa mercadería.</small>
        @endif
    </div>
</div>
@if ($muestraNcMotivo && \Illuminate\Support\Facades\Schema::hasColumn('motivo_devolucion', 'aplica_fabrica'))
<div class="form-group row">
    <label class="col-lg-3 control-label text-right pr-2" for="aplica_fabrica">NC mostrador</label>
    <div class="col-lg-8">
        <input type="hidden" name="aplica_fabrica" value="0">
        <div class="form-check">
            <input type="checkbox" name="aplica_fabrica" id="aplica_fabrica" class="form-check-input" value="1" {{ $aplicaFabrica ? 'checked' : '' }}>
            <label class="form-check-label" for="aplica_fabrica">Se ofrece en NC de mostrador</label>
        </div>
    </div>
</div>
@endif
@if ($muestraNcMotivo && \Illuminate\Support\Facades\Schema::hasColumn('motivo_devolucion', 'deposito_id'))
@include('stock.partials.campo_consulta_deposito', [
    'prefix' => 'motivo_devolucion',
    'layout' => 'form_row',
    'inputName' => 'deposito_id',
    'inputId' => 'deposito_id',
    'depositoId' => $depositoIdMotivo,
    'codigo' => old('deposito_codigo', $depositoMotivo->codigo ?? ''),
    'descripcion' => old('deposito_descripcion', $depositoMotivo->nombre ?? ''),
    'col_label' => 'col-lg-3 control-label text-right pr-2',
    'col_input' => 'col-lg-8',
    'required' => false,
    'ayuda' => 'Vacío = reingreso al depósito del formulario. Si elige un depósito, la NC dirige ahí.',
])
@endif
<div class="form-group row">
    <label class="col-lg-3 control-label text-right pr-2" for="activo">Activo</label>
    <div class="col-lg-8">
        <input type="hidden" name="activo" value="0">
        <div class="form-check">
            <input type="checkbox" name="activo" id="activo" class="form-check-input" value="1" {{ $activo ? 'checked' : '' }}>
            @if ($esFerli)
                <label class="form-check-label" for="activo">Se ofrece en POS, notas de crédito y Tienda Nube</label>
            @else
                <label class="form-check-label" for="activo">Motivo disponible para usar</label>
            @endif
        </div>
    </div>
</div>
