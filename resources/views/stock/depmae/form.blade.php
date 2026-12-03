@php
    use App\Support\Configuracion\EntornoEmpresaSupport;
    use App\Support\Stock\DepmaeCanalSupport;
    $esFerli = EntornoEmpresaSupport::esFerli();
@endphp
@if (!empty($data->id))
    <input type="hidden" id="depmae_registro_id" value="{{ $data->id }}">
@endif

@include('includes.form-empresa-asignada', [
    'empresa_query' => $empresa_query,
    'empresa_id' => $data->empresa_id ?? null,
    'col_label' => 'col-lg-3 text-right pr-2',
    'col_input' => 'col-lg-5',
])

@if (!empty($esCrown))
    @include('includes.form-sala-asignada', [
        'sala_query' => $sala_query ?? collect(),
        'sala_id' => $data->sala_id ?? null,
        'required' => true,
        'col_label' => 'col-lg-3 text-right pr-2',
        'col_input' => 'col-lg-4',
        'ayuda' => 'En Crown el código del depósito es único por sala (puede repetirse entre salas).',
    ])
@endif

<div class="form-group row">
    <label for="codigo" class="col-lg-3 control-label text-right pr-2 requerido">Código</label>
    <div class="col-lg-2">
        <input type="text" name="codigo" id="codigo" class="form-control"
            value="{{ old('codigo', $data->codigo ?? '') }}" required maxlength="10" autocomplete="off"
            pattern="[A-Za-z0-9._ -]+" title="Letras, números, espacios, punto, guión o guión bajo (máx. 10).">
        <small class="form-text text-muted">Código del depósito en el ERP (alfanumérico, máx. 10). No se replica a Anita desde este ABM.</small>
    </div>
</div>
<div class="form-group row">
    <label for="nombre" class="col-lg-3 control-label text-right pr-2 requerido">Descripción</label>
    <div class="col-lg-8">
        <input type="text" name="nombre" id="nombre" class="form-control"
            value="{{ old('nombre', $data->nombre ?? '') }}" required maxlength="50"
            placeholder="Descripción">
        <small class="form-text text-muted">Descripción = depm_desc.</small>
    </div>
</div>
<div class="form-group row">
    <label for="tipodeposito" class="col-lg-3 control-label text-right pr-2 requerido">Tipo de depósito</label>
    <div class="col-lg-4">
        <select id="tipodeposito" name="tipodeposito" class="form-control" required>
            <option value="">-- Elija tipo de depósito --</option>
            @foreach ($tipodeposito_enum as $tipodeposito)
                @if ($tipodeposito['nombre'] == old('tipodeposito', $data->tipodeposito ?? ''))
                    <option value="{{ $tipodeposito['nombre'] }}" selected>{{ $tipodeposito['nombre'] }}</option>
                @else
                    <option value="{{ $tipodeposito['nombre'] }}">{{ $tipodeposito['nombre'] }}</option>
                @endif
            @endforeach
        </select>
    </div>
</div>
@if ($esFerli)
<div class="form-group row">
    <label for="canal" class="col-lg-3 control-label text-right pr-2 requerido">Canal</label>
    <div class="col-lg-4">
        <select id="canal" name="canal" class="form-control" required>
            @foreach (DepmaeCanalSupport::opciones() as $codigoCanal => $etiquetaCanal)
                @if ($codigoCanal === old('canal', $data->canal ?? DepmaeCanalSupport::FABRICA))
                    <option value="{{ $codigoCanal }}" selected>{{ $etiquetaCanal }}</option>
                @else
                    <option value="{{ $codigoCanal }}">{{ $etiquetaCanal }}</option>
                @endif
            @endforeach
        </select>
        <small class="form-text text-muted">Mismo corte que los artículos. El stock por OT separa Locales y Fábrica con este dato.</small>
    </div>
</div>
@if (\Illuminate\Support\Facades\Schema::hasColumn('depmae', 'disponible_venta'))
@php
    $disponibleVenta = (bool) old('disponible_venta', $data->disponible_venta ?? true);
@endphp
<div class="form-group row">
    <label class="col-lg-3 control-label text-right pr-2" for="disponible_venta">Disponible para venta</label>
    <div class="col-lg-8">
        <input type="hidden" name="disponible_venta" value="0">
        <div class="form-check">
            <input type="checkbox" name="disponible_venta" id="disponible_venta" class="form-check-input" value="1" {{ $disponibleVenta ? 'checked' : '' }}>
            <label class="form-check-label" for="disponible_venta">El saldo de este depósito cuenta para picking y venta</label>
        </div>
        <small class="form-text text-muted">Destildar en depósitos de donación u otros no vendibles (siguen en kardex / tracking).</small>
    </div>
</div>
@endif
@endif
