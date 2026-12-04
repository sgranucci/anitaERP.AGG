@php
    $formId = $formId ?? 'fl-consulta-form';
    $puedeConsultarArticulo = \App\Support\Stock\ArticuloConsultaDesdeModal::puedeConsultar();
    $localesMeta = ($locales ?? collect())->map(static function ($loc) {
        $lista = $loc->listaprecio;
        $dep = $loc->deposito;

        return [
            'id' => (int) $loc->id,
            'codigo' => (string) ($loc->codigo ?? ''),
            'nombre' => (string) ($loc->nombre ?? ''),
            'listaprecio_id' => (int) ($loc->listaprecio_id ?? 0),
            'lista_codigo' => $lista ? (string) ($lista->codigo ?? '') : '',
            'lista_nombre' => $lista ? trim((string) (($lista->codigo ?? '').' '.($lista->nombre ?? ''))) : '',
            'deposito_id' => (int) ($loc->deposito_id ?? 0),
            'deposito_codigo' => $dep ? (string) ($dep->codigo ?? '') : '',
            'deposito_nombre' => $dep ? (string) ($dep->nombre ?? '') : '',
            'anita_servidor' => (string) ($loc->anita_servidor ?? ''),
        ];
    })->values()->all();
    $localSeleccionado = ($locales ?? collect())->firstWhere('id', (int) ($localId ?? 0))
        ?? ($locales ?? collect())->first();
    $depositoInicialId = (int) ($localSeleccionado->deposito_id ?? 0);
    $depositoInicialCodigo = (string) ($localSeleccionado->deposito->codigo ?? '');
    $depositoInicialNombre = (string) ($localSeleccionado->deposito->nombre ?? '');
@endphp
<form id="{{ $formId }}" class="fl-consulta-form" autocomplete="off" onsubmit="return false;">
    <div class="fl-consulta-bar">
        <div class="fl-consulta-bar-local">
            <label class="fl-consulta-label" for="{{ $formId }}-local">Local</label>
            <select name="local_id" id="{{ $formId }}-local" class="form-control form-control-lg fl-consulta-local" required>
                @foreach ($locales as $loc)
                    <option value="{{ $loc->id }}"
                        data-listaprecio-id="{{ (int) ($loc->listaprecio_id ?? 0) }}"
                        data-lista-nombre="{{ $loc->listaprecio ? trim(($loc->listaprecio->codigo ?? '').' '.($loc->listaprecio->nombre ?? '')) : '' }}"
                        data-deposito-id="{{ (int) ($loc->deposito_id ?? 0) }}"
                        data-deposito-codigo="{{ $loc->deposito->codigo ?? '' }}"
                        data-deposito-nombre="{{ $loc->deposito->nombre ?? '' }}"
                        @if ((int) $localId === (int) $loc->id) selected @endif>
                        {{ $loc->codigo }} — {{ $loc->nombre }}
                    </option>
                @endforeach
            </select>
            <div class="fl-consulta-lista-chip" id="{{ $formId }}-lista-chip" aria-live="polite">
                <i class="fa fa-tags"></i>
                <span class="fl-consulta-lista-chip-txt">Lista del local</span>
            </div>
        </div>

        <div class="fl-consulta-bar-deposito">
            <label class="fl-consulta-label" for="{{ $formId }}-deposito_id_codigo">Dep&oacute;sito</label>
            @include('stock.partials.campo_consulta_deposito', [
                'prefix' => $formId,
                'layout' => 'inline',
                'label' => '',
                'required' => false,
                'mostrar_editar' => false,
                'inputName' => 'deposito_id',
                'inputId' => $formId.'-deposito_id',
                'depositoId' => $depositoInicialId > 0 ? $depositoInicialId : '',
                'codigo' => $depositoInicialCodigo,
                'descripcion' => $depositoInicialNombre,
            ])
            <p class="fl-consulta-hint mb-0 mt-1">
                Al elegir el local se completa su dep&oacute;sito. Vac&iacute;o = todos los locales
                ({{ \App\Support\Ventas\FacturacionLocal\StockLocalErpMovimientosSupport::etiquetaCodigosDepositoLocal() }}).
            </p>
        </div>

        <div class="fl-consulta-bar-articulo tm-articulo-campo" id="{{ $formId }}-articulo-campo">
            <label class="fl-consulta-label">Art&iacute;culo</label>
            <div class="d-flex flex-nowrap align-items-center w-100" style="gap: 6px;">
                <input type="hidden" name="articulo_id" id="{{ $formId }}-articulo_id" class="articulo_id" value="">
                <button type="button"
                        title="Consulta art&iacute;culos (F1)"
                        class="btn btn-outline-primary consultaarticulo tooltipsC flex-shrink-0 fl-consulta-lupa"
                        id="{{ $formId }}-lupa">
                    <i class="fa fa-search"></i>
                </button>
                @if ($puedeConsultarArticulo)
                    <a href="#"
                       target="_blank"
                       rel="noopener"
                       class="btn-accion-tabla btn-link-articulo tooltipsC flex-shrink-0 d-none"
                       title="Consultar art&iacute;culo en ABM">
                        <i class="fa fa-edit"></i>
                    </a>
                @endif
                <input type="text"
                       class="form-control form-control-lg codigoarticulo flex-shrink-0"
                       id="{{ $formId }}-codigo"
                       name="codigo"
                       value=""
                       placeholder="SKU"
                       autocomplete="off"
                       autofocus
                       style="width: 8rem;">
                <input type="text"
                       class="form-control form-control-lg descripcionarticulo"
                       id="{{ $formId }}-descripcion"
                       value=""
                       placeholder="Descripci&oacute;n"
                       readonly
                       tabindex="-1"
                       style="min-width: 0; flex: 1 1 auto;">
                <button type="button"
                        class="btn btn-primary btn-lg flex-shrink-0"
                        id="{{ $formId }}-btn"
                        title="Consultar (Enter)">
                    <i class="fa fa-bolt"></i> Consultar
                </button>
            </div>
            <p class="fl-consulta-hint mb-0 mt-1">
                <kbd>F1</kbd> o lupa abre el modal &middot; <kbd>Enter</kbd> resuelve el SKU y consulta &middot; el local define la lista de precios
            </p>
        </div>
    </div>
</form>
<script>
window.flLocalesMeta = @json($localesMeta);
window.flDepositosAlcance = @json(\App\Support\Ventas\FacturacionLocal\StockLocalErpMovimientosSupport::etiquetaCodigosDepositoLocal());
</script>
