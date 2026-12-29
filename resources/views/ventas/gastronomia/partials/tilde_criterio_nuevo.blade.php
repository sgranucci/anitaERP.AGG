{{-- Tilde «criterio nuevo». Sin tildar = método anterior. Recibe $filtros y $ayuda. --}}
@php
    $campoCriterio = \App\Support\Ventas\GastronomiaCriterioNuevoSupport::CAMPO;
@endphp
<div class="custom-control custom-checkbox">
    <input type="checkbox"
           class="custom-control-input"
           name="{{ $campoCriterio }}"
           id="{{ $campoCriterio }}"
           value="1"
           @checked(\App\Support\Ventas\GastronomiaCriterioNuevoSupport::activo($filtros ?? []))>
    <label class="custom-control-label" for="{{ $campoCriterio }}">Usar criterio nuevo</label>
    <small class="form-text text-muted mt-0">{{ $ayuda ?? '' }} Sin tildar sale con el m&eacute;todo anterior.</small>
</div>
