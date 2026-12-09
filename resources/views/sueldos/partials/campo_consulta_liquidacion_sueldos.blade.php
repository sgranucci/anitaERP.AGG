@php
    $liquidacionId = $liquidacionId ?? '';
    $numero = $numero ?? '';
    $descripcion = $descripcion ?? '';
    $label = $label ?? 'Liquidaci&oacute;n';
    $inputName = $inputName ?? 'liquidacion_id';
    $inputId = $inputId ?? 'liquidacion_sueldos_id';
    $required = ! empty($required);
    $empresaIdFiltro = $empresaIdFiltro ?? null;
    $empresaSelector = $empresaSelector ?? null;
    $labelClass = $labelClass ?? 'd-block';
    $layout = $layout ?? 'compact';
    $esFormRow = $layout === 'form_row';
    $colLabel = $col_label ?? 'col-lg-3 control-label text-right pr-2';
    $colInput = $col_input ?? 'col-lg-6';
    $controlClass = $esFormRow ? 'form-control' : 'form-control form-control-sm';
    $ayuda = $ayuda ?? '';
    $titleNumero = 'N&uacute;mero + Enter para validar; F1 o lupa para buscar';
@endphp

<div class="{{ $esFormRow ? 'form-group row' : 'form-group mb-0' }} tm-liquidacion-sueldos-campo" data-liquidacion-sueldos-campo="1"
     @if ($empresaIdFiltro !== null && $empresaIdFiltro !== '') data-empresa-id="{{ $empresaIdFiltro }}" @endif
     @if (! empty($empresaSelector)) data-empresa-selector="{{ $empresaSelector }}" @endif>
    @if ($esFormRow)
        @if ($label !== '')
            <label class="{{ $colLabel }}{{ $required ? ' requerido' : '' }}" for="{{ $inputId }}_numero" title="{!! $titleNumero !!}">{!! $label !!}</label>
        @endif
        <div class="{{ $colInput }}">
    @elseif ($label !== '')
        <label class="{{ $labelClass }}" for="{{ $inputId }}_numero" title="{!! $titleNumero !!}">
            {!! $label !!}@if($required)<span class="text-danger">*</span>@endif
        </label>
    @endif
    <div class="d-flex flex-nowrap align-items-center w-100" style="gap:4px;">
        <input type="hidden" name="{{ $inputName }}" id="{{ $inputId }}"
               class="liquidacion_sueldos_id" value="{{ $liquidacionId }}"
               {{ $required ? 'required' : '' }}>
        <button type="button" class="btn-accion-tabla consultaliquidacion_sueldos flex-shrink-0"
                title="Consultar liquidaciones (F1)">
            <i class="fa fa-search text-primary"></i>
        </button>
        <input type="text" class="{{ $controlClass }} numeroliquidacion_sueldos"
               id="{{ $inputId }}_numero" value="{{ $numero }}"
               placeholder="N&deg;" autocomplete="off" title="{!! $titleNumero !!}"
               style="width:6.5rem;flex-shrink:0;">
        <input type="text" class="{{ $controlClass }} nombreliquidacion_sueldos text-truncate"
               id="{{ $inputId }}_nombre" value="{{ $descripcion }}"
               placeholder="Per&iacute;odo y descripci&oacute;n" readonly
               style="min-width:0;flex:1 1 auto;">
    </div>
    @if ($ayuda !== '')
        <small class="form-text text-muted">{!! $ayuda !!}</small>
    @endif
    @if ($esFormRow)
        </div>
    @endif
</div>



