@php
    use App\Support\Sueldos\NovedadSueldosCatalogo;
    $d = $data ?? null;
    $empresaId = old('empresa_id', $d->empresa_id ?? optional($liquidacionPrefill ?? null)->empresa_id);
    $liqSel = $liquidacionSeleccionada ?? null;
    $liqEstado = $liqSel ? (\App\Models\Sueldos\Liquidacion_Sueldos::ESTADOS[$liqSel->estado] ?? (string) ($liqSel->estado ?? '')) : '';
    $liqDesc = trim((string) ($liqSel->descripcion ?? ''));
    $liqTexto = $liqSel
        ? trim(($liqSel->periodo ?? '').($liqDesc !== '' ? ' · '.$liqDesc : '').($liqEstado !== '' ? ' ('.$liqEstado.')' : ''))
        : '';
@endphp

@include('includes.form-empresa-asignada', [
    'empresa_query' => $empresas ?? $empresa_query ?? collect(),
    'empresa_id' => $empresaId,
    'col_label' => 'col-lg-3 control-label text-right pr-2',
    'col_input' => 'col-lg-6',
    'required' => true,
])

@include('sueldos.partials.campo_consulta_liquidacion_sueldos', [
    'layout' => 'form_row',
    'label' => 'Corrida de liquidaci&oacute;n',
    'inputName' => 'liquidacion_id',
    'inputId' => 'liquidacion_sueldos_id',
    'liquidacionId' => $liqSel->id ?? '',
    'numero' => $liqSel->numero ?? '',
    'descripcion' => $liqTexto,
    'required' => false,
    'empresaSelector' => '#empresa_id',
    'col_label' => 'col-lg-3 control-label text-right pr-2',
    'col_input' => 'col-lg-6',
    'ayuda' => 'Vac&iacute;o = sin corrida (solo per&iacute;odo). N&uacute;mero + Enter, o F1 / lupa para buscar.',
])

@if (!empty($liquidacionPrefill))
    <input type="hidden" name="retorno_liquidacion_id" value="{{ $liquidacionPrefill->id }}">
@endif

@include('sueldos.partials.campo_consulta_empleado_sueldos', [
    'layout' => 'form_row',
    'prefix' => 'novedad_empleado',
    'idInputName' => 'empleado_id',
    'empleadoId' => optional($empleadoSeleccionado ?? null)->id ?? '',
    'legajo' => optional($empleadoSeleccionado ?? null)->legajo ?? '',
    'nombre' => optional($empleadoSeleccionado ?? null)->nombre ?? '',
    'required' => true,
    'label' => 'Empleado',
    'col_label' => 'col-lg-3 control-label text-right pr-2',
    'col_input' => 'col-lg-6',
    'nextFocus' => '#concepto_sueldos_id_codigo',
])

@include('sueldos.partials.campo_consulta_concepto_sueldos', [
    'layout' => 'form_row',
    'label' => 'Concepto',
    'inputName' => 'concepto_id',
    'inputId' => 'concepto_sueldos_id',
    'conceptoId' => old('concepto_id', $d->concepto_id ?? ''),
    'codigo' => old('concepto_codigo', optional($d->concepto ?? null)->codigo ?? ''),
    'descripcion' => old('concepto_descripcion', optional($d->concepto ?? null)->descripcion ?? ''),
    'required' => true,
    'col_label' => 'col-lg-3',
    'col_input' => 'col-lg-6',
])

<div class="form-group row">
    <label for="valor1" class="col-lg-3 col-form-label">Valor 1 <small class="text-muted">(V)</small></label>
    <div class="col-lg-3">
        <input type="number" step="0.0001" name="valor1" id="valor1" class="form-control"
               value="{{ old('valor1', $d->valor1 ?? 0) }}">
    </div>
    <label for="valor2" class="col-lg-2 col-form-label">Valor 2 <small class="text-muted">(P)</small></label>
    <div class="col-lg-3">
        <input type="number" step="0.0001" name="valor2" id="valor2" class="form-control"
               value="{{ old('valor2', $d->valor2 ?? 0) }}">
    </div>
</div>

<div class="form-group row">
    <label for="estado" class="col-lg-3 col-form-label requerido">Estado</label>
    <div class="col-lg-3">
        <select name="estado" id="estado" class="form-control" required>
            @foreach(($estados ?? NovedadSueldosCatalogo::ESTADOS) as $cod => $label)
                <option value="{{ $cod }}" {{ old('estado', NovedadSueldosCatalogo::normalizarEstado($d->estado ?? null)) === $cod ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <label for="fecha_vto" class="col-lg-2 col-form-label">Fecha vto.</label>
    <div class="col-lg-3">
        <input type="date" name="fecha_vto" id="fecha_vto" class="form-control"
               value="{{ old('fecha_vto', isset($d->fecha_vto) && $d->fecha_vto ? \Illuminate\Support\Carbon::parse($d->fecha_vto)->format('Y-m-d') : '') }}">
    </div>
</div>

<div class="form-group row">
    <label for="fecha_desde" class="col-lg-3 col-form-label">Vigente desde</label>
    <div class="col-lg-3">
        <input type="date" name="fecha_desde" id="fecha_desde" class="form-control"
               value="{{ old('fecha_desde', isset($d->fecha_desde) && $d->fecha_desde ? \Illuminate\Support\Carbon::parse($d->fecha_desde)->format('Y-m-d') : '') }}">
        <small class="form-text text-muted">Si completa &laquo;desde&raquo;, se repite en cada corrida (tipo SAP 0014). Sin fechas = solo esta corrida/per&iacute;odo.</small>
    </div>
    <label for="fecha_hasta" class="col-lg-2 col-form-label">Vigente hasta</label>
    <div class="col-lg-3">
        <input type="date" name="fecha_hasta" id="fecha_hasta" class="form-control"
               value="{{ old('fecha_hasta', isset($d->fecha_hasta) && $d->fecha_hasta ? \Illuminate\Support\Carbon::parse($d->fecha_hasta)->format('Y-m-d') : '') }}">
        <small class="form-text text-muted">Vac&iacute;o = sin corte (ongoing).</small>
    </div>
</div>

<div class="form-group row">
    <label for="nro_interno" class="col-lg-3 col-form-label">Nro. interno</label>
    <div class="col-lg-3">
        <input type="number" min="0" name="nro_interno" id="nro_interno" class="form-control"
               value="{{ old('nro_interno', $d->nro_interno ?? 0) }}">
    </div>
    <label for="origen" class="col-lg-2 col-form-label">Origen</label>
    <div class="col-lg-3">
        <select name="origen" id="origen" class="form-control">
            @foreach(($origenes ?? NovedadSueldosCatalogo::ORIGENES) as $cod => $label)
                <option value="{{ $cod }}" {{ old('origen', $d->origen ?? 'manual') === $cod ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>
    </div>
</div>

<div class="form-group row">
    <label for="observacion" class="col-lg-3 col-form-label">Observaci&oacute;n</label>
    <div class="col-lg-8">
        <input type="text" name="observacion" id="observacion" class="form-control" maxlength="500"
               value="{{ old('observacion', $d->observacion ?? '') }}">
    </div>
</div>
