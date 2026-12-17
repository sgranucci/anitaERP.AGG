{{--
    Campo lista de precios: ID oculto + codigo + nombre + modal consulta.
--}}
@php
    $prefix = $prefix ?? 'listaprecio';
    $label = $label ?? 'Lista de precios';
    $listaprecioId = $listaprecioId ?? '';
    $codigo = $codigo ?? '';
    $nombre = $nombre ?? '';
    $inputName = $inputName ?? 'listaprecio_id';
    $inputId = $inputId ?? 'listaprecio_id';
    $soloLectura = $solo_lectura ?? false;
    $required = $required ?? false;
    $mostrarEditar = $mostrar_editar ?? true;
    $colLabel = $col_label ?? 'col-lg-4 control-label text-right pr-2';
    $colInput = $col_input ?? 'col-lg-8';
    $siguiente = $siguiente ?? '';
    $puedeAbrirAbm = can('editar-listaprecio', false) || can('listar-listaprecio', false);
    $paramsEditarLista = [
        'id' => (int) $listaprecioId,
        'origen' => 'modal_consulta',
        'vista' => 'consulta',
    ];
    $retornoLista = \App\Support\Navegacion\RetornoLlamadorSupport::sanitizar(request()->getRequestUri());
    if ($retornoLista !== '') {
        $paramsEditarLista['retorno'] = $retornoLista;
    }
    $editUrl = ((int) $listaprecioId > 0 && $puedeAbrirAbm)
        ? route('editar_listaprecio', $paramsEditarLista)
        : '#';
@endphp

<div class="form-group row tm-listaprecio-campo" id="tm_listaprecio_{{ $prefix }}">
    <label for="{{ $inputId }}_codigo" class="{{ $colLabel }} {{ $required ? 'requerido' : '' }}">{{ $label }}</label>
    <div class="{{ $colInput }}">
        <div class="d-flex flex-nowrap align-items-center w-100" style="gap: 4px;">
            <input type="hidden" name="{{ $inputName }}" id="{{ $inputId }}" class="listaprecio_id"
                value="{{ $listaprecioId }}" @if ($required && ! $soloLectura) required @endif>
            @if ($soloLectura)
                <input type="text" class="form-control codigolistaprecio"
                    id="{{ $inputId }}_codigo" value="{{ $codigo }}" readonly style="width: 5.5rem; flex-shrink: 0;">
                <input type="text" class="form-control nombrelistaprecio text-truncate"
                    id="{{ $inputId }}_nombre" value="{{ $nombre }}" readonly
                    style="min-width: 0; flex: 1 1 auto;">
            @else
                <button type="button" title="Consulta listas de precios (F1)" class="btn-accion-tabla consultalistaprecio flex-shrink-0">
                    <i class="fa fa-search text-primary"></i>
                </button>
                @if ($mostrarEditar && $puedeAbrirAbm)
                    <a href="{{ $editUrl }}" target="_blank" rel="noopener"
                        class="btn-accion-tabla btn-link-editar-listaprecio tooltipsC flex-shrink-0 {{ (int) $listaprecioId > 0 ? '' : 'd-none' }}"
                        title="Abrir lista de precios en ABM">
                        <i class="fa fa-edit"></i>
                    </a>
                @endif
                <input type="text" class="form-control codigolistaprecio flex-shrink-0"
                    id="{{ $inputId }}_codigo" value="{{ $codigo }}"
                    placeholder="C&oacute;d." title="C&oacute;digo; Enter valida; F1 consulta" autocomplete="off"
                    style="width: 5.5rem;"
                    @if ($siguiente !== '') data-siguiente="{{ $siguiente }}" @endif>
                <input type="text" class="form-control nombrelistaprecio text-truncate"
                    id="{{ $inputId }}_nombre" value="{{ $nombre }}"
                    placeholder="Descripci&oacute;n" readonly tabindex="-1"
                    style="min-width: 0; flex: 1 1 auto;">
            @endif
        </div>
        @if (!empty($ayuda))
            <small class="form-text text-muted">{{ $ayuda }}</small>
        @endif
    </div>
</div>
