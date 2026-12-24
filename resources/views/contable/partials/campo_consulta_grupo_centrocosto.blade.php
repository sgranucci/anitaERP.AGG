{{--
    Campo grupo de centros de costo: ID oculto + codigo + descripcion + modal.
    Textos visibles con entidades HTML para encoding.
--}}
@php
    $prefix = $prefix ?? 'grupocc';
    $label = $label ?? 'Grupo';
    $grupoId = $grupoId ?? '';
    $codigo = $codigo ?? '';
    $descripcion = $descripcion ?? '';
    $inputName = $inputName ?? 'centrocosto_grupo_id';
    $inputId = $inputId ?? ('centrocosto_grupo_'.$prefix.'_id');
    $soloLectura = $solo_lectura ?? false;
    $required = $required ?? false;
    $mostrarEditar = $mostrar_editar ?? true;
    $colLabel = $col_label ?? 'col-lg-3';
    $colInput = $col_input ?? 'col-lg-6';
    $puedeAbrirAbm = can('editar-centrocosto-grupo', false) || can('listar-centrocosto-grupo', false);
    $editUrl = ((int) $grupoId > 0 && $puedeAbrirAbm)
        ? route('editar_centrocosto_grupo', ['id' => (int) $grupoId, 'origen' => 'modal_consulta', 'vista' => 'consulta'])
        : '#';
@endphp
<div class="form-group row tm-grupocc-campo mb-2" id="tm_grupocc_{{ $prefix }}">
    <label for="{{ $inputId }}_codigo" class="{{ $colLabel }} control-label text-right pr-2 {{ $required ? 'requerido' : '' }}">{{ $label }}</label>
    <div class="{{ $colInput }}">
        <div class="d-flex flex-nowrap align-items-center tm-grupocc-campo-inputs w-100" style="gap: 4px;">
            <input type="hidden" name="{{ $inputName }}" id="{{ $inputId }}" class="centrocosto_grupo_id"
                value="{{ $grupoId }}" @if ($required && ! $soloLectura) required @endif>
            @if ($soloLectura)
                <input type="text" class="form-control codigogrupocc"
                    id="{{ $inputId }}_codigo" value="{{ $codigo }}" readonly style="width: 5.5rem; flex-shrink: 0;">
                <input type="text" class="form-control descripciongrupocc text-truncate"
                    id="{{ $inputId }}_descripcion" value="{{ $descripcion }}" readonly
                    style="min-width: 0; flex: 1 1 auto;">
            @else
                <button type="button" title="Consulta grupos (F1)" class="btn-accion-tabla consultagrupocc flex-shrink-0">
                    <i class="fa fa-search text-primary"></i>
                </button>
                @if ($mostrarEditar && $puedeAbrirAbm)
                    <a href="{{ $editUrl }}" target="_blank" rel="noopener"
                        class="btn-accion-tabla btn-link-editar-grupocc tooltipsC flex-shrink-0 {{ (int) $grupoId > 0 ? '' : 'd-none' }}"
                        title="Abrir grupo en ABM">
                        <i class="fa fa-edit"></i>
                    </a>
                @endif
                <input type="text" class="form-control codigogrupocc"
                    id="{{ $inputId }}_codigo" value="{{ $codigo }}"
                    placeholder="C&oacute;d." autocomplete="off"
                    style="width: 5.5rem; flex-shrink: 0;">
                <input type="text" class="form-control descripciongrupocc text-truncate"
                    id="{{ $inputId }}_descripcion" value="{{ $descripcion }}"
                    placeholder="Descripci&oacute;n" readonly
                    style="min-width: 0; flex: 1 1 auto;">
            @endif
        </div>
        <small class="form-text text-muted">Vac&iacute;o = sin grupo.</small>
    </div>
</div>
