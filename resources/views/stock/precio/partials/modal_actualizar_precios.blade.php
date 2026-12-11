@php
    $ajusteFecha = $fechaVigenciaFiltro ?? date('Y-m-d');
    $ajusteAbrir = (int) request('abrir_ajuste_precios') === 1;
    $ajusteEsGrupo = \App\Support\Configuracion\EntornoEmpresaSupport::esElBierzo();
    $ajusteCat = $ajusteEsGrupo ? 'grupo' : 'categoría';
    $ajusteCatTitulo = $ajusteEsGrupo ? 'Grupo' : 'Categoría';
    $ajusteCatPlural = $ajusteEsGrupo ? 'Grupos' : 'Categorías';
    $ajusteCatNoEncontrada = $ajusteEsGrupo ? 'Grupo no encontrado' : 'Categoría no encontrada';
    $colLabel = 'col-lg-3 control-label text-right pr-2';
    $colInput = 'col-lg-9';
@endphp
<style>
    .ajuste-pills { display: flex; flex-wrap: wrap; gap: 0.35rem; }
    .ajuste-pill {
        border: 1px solid #2471A3;
        background: #fff;
        color: #1B4F72;
        border-radius: 999px;
        padding: 0.2rem 0.8rem;
        font-size: 0.85rem;
        line-height: 1.4;
    }
    .ajuste-pill.is-activa { background: #2471A3; color: #fff; }
    #modal-ajuste-precios .ajuste-preview-wrap { max-height: 16rem; overflow: auto; }
</style>
<div class="modal fade" id="modal-ajuste-precios" tabindex="-1" role="dialog" aria-labelledby="modalAjustePreciosTitulo" aria-hidden="true"
    data-abrir="{{ $ajusteAbrir ? '1' : '0' }}">
    <div class="modal-dialog modal-xl" role="document">
        <form id="form-ajuste-precios" class="form-horizontal" autocomplete="off" data-enter-campos="1"
            data-categoria-plural="{{ $ajusteCatPlural }}"
            data-categoria-no-encontrada="{{ $ajusteCatNoEncontrada }}">
            @csrf
            <div class="modal-content">
                <div class="modal-header" style="background:#2471A3;color:#fff;">
                    <h5 class="modal-title" id="modalAjustePreciosTitulo">Actualizar precios por porcentaje</h5>
                    <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-3">
                        Calcula precios nuevos sobre los vigentes a la fecha de referencia.
                        Los registros anteriores quedan en el historial. Solo entran artículos facturables.
                        Enter valida el código y pasa al campo siguiente. F1 o la lupa abren la consulta.
                    </p>
                    <div class="form-group row">
                        <label class="{{ $colLabel }}" id="ajuste-alcance-label">Alcance</label>
                        <div class="{{ $colInput }}">
                            <input type="hidden" name="alcance" id="ajuste-alcance" value="categoria">
                            <div class="ajuste-pills" data-ajuste-pills="alcance" role="radiogroup" aria-labelledby="ajuste-alcance-label">
                                <button type="button" class="ajuste-pill is-activa" data-value="categoria" aria-pressed="true">Por {{ $ajusteCat }}</button>
                                <button type="button" class="ajuste-pill" data-value="articulo" aria-pressed="false" tabindex="-1">Por artículo</button>
                            </div>
                        </div>
                    </div>
                    <div class="form-group row">
                        <label class="{{ $colLabel }}" id="ajuste-criterio-label">Selección</label>
                        <div class="{{ $colInput }}">
                            <input type="hidden" name="criterio" id="ajuste-criterio" value="rango">
                            <div class="ajuste-pills" data-ajuste-pills="criterio" role="radiogroup" aria-labelledby="ajuste-criterio-label">
                                <button type="button" class="ajuste-pill is-activa" data-value="rango" aria-pressed="true">Rango</button>
                                <button type="button" class="ajuste-pill" data-value="lista" aria-pressed="false" tabindex="-1">Lista</button>
                            </div>
                            <small class="form-text text-muted" id="ajuste-criterio-ayuda">Un extremo vacío no limita de ese lado. Hace falta al menos uno.</small>
                        </div>
                    </div>
                    <div id="ajuste-rango-categoria" class="ajuste-panel">
                        @include('stock.partials.campo_consulta_categoria', [
                            'prefix' => 'ajuste_cat_desde',
                            'label' => 'Desde '.$ajusteCat,
                            'inputName' => 'categoria_desde_id',
                            'inputId' => 'ajuste_categoria_desde_id',
                            'siguiente' => '#ajuste_categoria_hasta_id_codigo',
                            'col_label' => $colLabel,
                            'col_input' => $colInput,
                            'titulo_consulta' => 'Consulta '.$ajusteCatPlural.' (F1)',
                            'titulo_editar' => 'Abrir '.$ajusteCat.' en ABM',
                            'placeholder_nombre' => $ajusteCatTitulo,
                            'ayuda' => 'Vacío = desde la primera. F1 consulta. Enter valida y pasa al hasta.',
                        ])
                        @include('stock.partials.campo_consulta_categoria', [
                            'prefix' => 'ajuste_cat_hasta',
                            'label' => 'Hasta '.$ajusteCat,
                            'inputName' => 'categoria_hasta_id',
                            'inputId' => 'ajuste_categoria_hasta_id',
                            'siguiente' => '#ajuste_listaprecio_desde_id_codigo',
                            'col_label' => $colLabel,
                            'col_input' => $colInput,
                            'titulo_consulta' => 'Consulta '.$ajusteCatPlural.' (F1)',
                            'titulo_editar' => 'Abrir '.$ajusteCat.' en ABM',
                            'placeholder_nombre' => $ajusteCatTitulo,
                            'ayuda' => 'Vacío = hasta el último. Enter valida y pasa a las listas de precios.',
                        ])
                    </div>
                    <div id="ajuste-rango-articulo" class="ajuste-panel d-none is-off">
                        @include('produccion.partials.campo_consulta_articulo', [
                            'prefix' => 'ajuste_art_desde',
                            'label' => 'Desde artículo',
                            'inputName' => 'articulo_desde_id',
                            'inputId' => 'ajuste_articulo_desde_id',
                            'col_label' => $colLabel,
                            'col_input' => $colInput,
                            'solo_facturable' => true,
                            'help' => 'Vacío = desde el primero. F1 consulta. Enter valida el SKU y pasa al hasta.',
                        ])
                        @include('produccion.partials.campo_consulta_articulo', [
                            'prefix' => 'ajuste_art_hasta',
                            'label' => 'Hasta artículo',
                            'inputName' => 'articulo_hasta_id',
                            'inputId' => 'ajuste_articulo_hasta_id',
                            'col_label' => $colLabel,
                            'col_input' => $colInput,
                            'solo_facturable' => true,
                            'help' => 'Vacío = hasta el último. Enter valida el SKU y pasa a las listas de precios.',
                        ])
                    </div>
                    <div id="ajuste-lista" class="ajuste-panel d-none is-off">
                        <div class="form-group row">
                            <label class="{{ $colLabel }}">Códigos</label>
                            <div class="{{ $colInput }}">
                                <div id="ajuste-lista-codigos"></div>
                                <button type="button" class="btn btn-outline-primary btn-sm" id="btn-ajuste-agregar-codigo">
                                    <i class="fa fa-plus"></i> Agregar código
                                </button>
                                <small class="form-text text-muted">Hasta 200 códigos. Enter valida y pasa al siguiente. En el último, pasa a las listas de precios.</small>
                            </div>
                        </div>
                    </div>
                    @include('stock.partials.campo_consulta_listaprecio', [
                        'prefix' => 'ajuste_desde',
                        'label' => 'Desde lista',
                        'inputName' => 'listaprecio_desde_id',
                        'inputId' => 'ajuste_listaprecio_desde_id',
                        'listaprecioId' => ($listaprecioIdFiltro ?? null) ? (int) $listaprecioIdFiltro : '',
                        'codigo' => $listaFiltroCodigo ?? '',
                        'nombre' => $listaFiltroNombre ?? '',
                        'siguiente' => '#ajuste_listaprecio_hasta_id_codigo',
                        'col_label' => $colLabel,
                        'col_input' => $colInput,
                        'ayuda' => 'Opcional. Los dos vacíos = todas las listas. Si completás uno solo, es esa lista.',
                    ])
                    @include('stock.partials.campo_consulta_listaprecio', [
                        'prefix' => 'ajuste_hasta',
                        'label' => 'Hasta lista',
                        'inputName' => 'listaprecio_hasta_id',
                        'inputId' => 'ajuste_listaprecio_hasta_id',
                        'siguiente' => '#ajuste_porcentaje',
                        'col_label' => $colLabel,
                        'col_input' => $colInput,
                        'ayuda' => 'Opcional. Completá desde y hasta para un rango inclusive.',
                    ])
                    <div class="form-group row">
                        <label for="ajuste_porcentaje" class="{{ $colLabel }} requerido">Porcentaje de ajuste</label>
                        <div class="{{ $colInput }}">
                            <div class="input-group">
                                <input type="number" name="porcentaje" id="ajuste_porcentaje" class="form-control"
                                    step="0.01" required placeholder="10 para +10%, -5 para -5%">
                                <div class="input-group-append"><span class="input-group-text">%</span></div>
                            </div>
                        </div>
                    </div>
                    <div class="form-group row">
                        <label for="ajuste_fecha_referencia" class="{{ $colLabel }} requerido">Precios vigentes al</label>
                        <div class="col-lg-4">
                            <input type="date" name="fecha_referencia" id="ajuste_fecha_referencia" class="form-control"
                                value="{{ $ajusteFecha }}" required>
                            <small class="form-text text-muted">Fecha del precio actual de cada artículo y lista.</small>
                        </div>
                    </div>
                    <div class="form-group row mb-2">
                        <label for="ajuste_nueva_fechavigencia" class="{{ $colLabel }} requerido">Nueva vigencia</label>
                        <div class="col-lg-4">
                            <input type="date" name="nueva_fechavigencia" id="ajuste_nueva_fechavigencia" class="form-control"
                                value="{{ $ajusteFecha }}" required>
                            <small class="form-text text-muted">Igual o posterior a la fecha de referencia. Enter pasa a Previsualizar.</small>
                        </div>
                    </div>
                    <div id="ajuste-preview" class="d-none mt-3">
                        <div class="alert alert-secondary py-2 mb-2" id="ajuste-preview-resumen"></div>
                        <div class="ajuste-preview-wrap">
                            <table class="table table-sm table-bordered mb-1">
                                <thead style="background:#85C1E9;color:#17202A;">
                                    <tr>
                                        <th>SKU</th>
                                        <th>Artículo</th>
                                        <th>Lista</th>
                                        <th class="text-right">Precio actual</th>
                                        <th class="text-right">Precio nuevo</th>
                                    </tr>
                                </thead>
                                <tbody id="ajuste-preview-body"></tbody>
                            </table>
                        </div>
                        <p class="small text-muted mb-0" id="ajuste-preview-nota"></p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
                    <button type="submit" class="btn btn-outline-primary btn-sm" id="btn-ajuste-preview">
                        <i class="fa fa-search"></i> Previsualizar
                    </button>
                    <button type="button" class="btn btn-warning btn-sm" id="btn-ajuste-aplicar" disabled>
                        <i class="fa fa-calculator"></i> Aplicar actualización
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
<template id="tpl-ajuste-categoria">
    <div class="ajuste-codigo-fila tm-categoria-campo mb-2">
        <div class="d-flex flex-nowrap align-items-center w-100" style="gap: 4px;">
            <input type="hidden" class="categoria_id" value="">
            <button type="button" title="Consulta {{ $ajusteCatPlural }} (F1)" class="btn-accion-tabla consultacategoria flex-shrink-0">
                <i class="fa fa-search text-primary"></i>
            </button>
            <a href="#" target="_blank" rel="noopener" class="btn-accion-tabla btn-link-editar-categoria d-none" title="Abrir {{ $ajusteCat }} en ABM">
                <i class="fa fa-edit"></i>
            </a>
            <input type="text" class="form-control codigocategoria flex-shrink-0" placeholder="C&oacute;d." autocomplete="off"
                title="C&oacute;digo. F1 consulta. Enter valida y pasa al siguiente." style="width: 5.5rem;">
            <input type="text" class="form-control nombrecategoria text-truncate" placeholder="{{ $ajusteCatTitulo }}" readonly tabindex="-1"
                style="min-width: 0; flex: 1 1 auto;">
            <button type="button" class="btn-accion-tabla ajuste-quitar-codigo" title="Quitar">
                <i class="fa fa-times-circle text-danger"></i>
            </button>
        </div>
    </div>
</template>
<template id="tpl-ajuste-articulo">
    <div class="ajuste-codigo-fila tm-articulo-campo mb-2">
        <div class="d-flex flex-nowrap align-items-center w-100" style="gap: 4px;">
            <input type="hidden" class="articulo_id" value="">
            <button type="button" title="Consulta art&iacute;culos (F1)" class="btn-accion-tabla consultaarticulo flex-shrink-0" data-solo-facturable="1">
                <i class="fa fa-search text-primary"></i>
            </button>
            <a href="#" target="_blank" rel="noopener" class="btn-accion-tabla btn-link-articulo d-none" title="Consultar art&iacute;culo en ABM">
                <i class="fa fa-edit"></i>
            </a>
            <input type="text" class="form-control codigoarticulo flex-shrink-0" placeholder="SKU" autocomplete="off"
                title="SKU. F1 consulta. Enter valida y pasa al siguiente." style="width: 7rem;">
            <input type="text" class="form-control descripcionarticulo text-truncate" placeholder="Descripci&oacute;n" readonly tabindex="-1"
                style="min-width: 0; flex: 1 1 auto;">
            <button type="button" class="btn-accion-tabla ajuste-quitar-codigo" title="Quitar">
                <i class="fa fa-times-circle text-danger"></i>
            </button>
        </div>
    </div>
</template>
