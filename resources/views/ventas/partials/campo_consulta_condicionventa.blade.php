{{--
    Condición de venta: ID oculto + código + nombre + lupa/F1.
    Requiere includes.ventas.modalconsultacondicionventa + ventas/condicionventa/consulta.js
--}}
@php
    $prefix = $prefix ?? 'condicionventa';
    $condicionventaId = $condicionventaId ?? '';
    $codigo = $codigo ?? '';
    $nombre = $nombre ?? '';
    $abreCobranza = ! empty($abreCobranza);
    $label = $label ?? 'Condición de venta';
    $inputName = $inputName ?? 'condicionventa_id';
    $inputId = $inputId ?? 'condicionventa_id';
    $required = ! empty($required);
    $colLabel = $col_label ?? 'col-lg-3 control-label text-right pr-2';
    $colInput = $col_input ?? 'col-lg-8';
    $puedeAbrirAbm = can('editar-condiciones-de-venta', false) || can('listar-condiciones-de-venta', false);
    $editUrl = ((int) $condicionventaId > 0 && $puedeAbrirAbm)
        ? route('editar_condicionventa', ['id' => (int) $condicionventaId, 'origen' => 'modal_consulta', 'vista' => 'consulta'])
        : '#';
@endphp
<div class="form-group row tm-condicionventa-campo" data-condicionventa-campo="1">
    <label for="{{ $inputId }}_codigo" class="{{ $colLabel }} {{ $required ? 'requerido' : '' }}">{{ $label }}</label>
    <div class="{{ $colInput }}">
        <div class="d-flex flex-nowrap align-items-center w-100" style="gap: 4px;">
            <input type="hidden" name="{{ $inputName }}" id="{{ $inputId }}" class="condicionventa_id"
                   value="{{ $condicionventaId }}"
                   data-abre-cobranza="{{ $abreCobranza ? '1' : '0' }}">
            <button type="button" title="Consulta condiciones de venta (F1)"
                    class="btn-accion-tabla consultacondicionventa flex-shrink-0 factura-carga-bloqueable">
                <i class="fa fa-search text-primary"></i>
            </button>
            @if ($puedeAbrirAbm)
                <a href="{{ $editUrl }}" target="_blank" rel="noopener"
                   class="btn-accion-tabla btn-link-editar-condicionventa tooltipsC flex-shrink-0 {{ (int) $condicionventaId > 0 ? '' : 'd-none' }}"
                   title="Abrir condición de venta en ABM">
                    <i class="fa fa-edit"></i>
                </a>
            @endif
            <input type="text" class="form-control codigocondicionventa factura-carga-bloqueable"
                   id="{{ $inputId }}_codigo" value="{{ $codigo }}"
                   placeholder="C&oacute;d." title="C&oacute;digo; Enter avanza; F1 consulta" autocomplete="off"
                   style="width: 5.5rem; flex-shrink: 0;">
            <input type="text" class="form-control nombrecondicionventa text-truncate"
                   id="{{ $inputId }}_nombre" value="{{ $nombre }}"
                   placeholder="Descripci&oacute;n" readonly
                   style="min-width: 0; flex: 1 1 auto;">
        </div>
    </div>
</div>
