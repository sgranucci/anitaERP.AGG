@php
    use App\Support\Stock\ArticuloConsultaDesdeModal;

    $esEdicion = $esEdicion ?? !empty($precio?->id);
    $articuloIdValor = old('articulo_id', $precio->articulo_id ?? '');
    $articuloSku = trim((string) ($precio?->articulos?->sku ?? ''));
    $articuloDescripcion = trim((string) ($precio?->articulos?->descripcion ?? ''));
    if ($articuloDescripcion === '') {
        $articuloDescripcion = trim((string) ($precio?->articulos?->detalle ?? ''));
    }
    if ($articuloIdValor && ($articuloSku === '' || $articuloDescripcion === '')) {
        $articuloResuelto = \App\Models\Stock\Articulo::query()
            ->select('id', 'sku', 'descripcion', 'detalle')
            ->find($articuloIdValor);
        if ($articuloResuelto) {
            if ($articuloSku === '') {
                $articuloSku = trim((string) $articuloResuelto->sku);
            }
            if ($articuloDescripcion === '') {
                $articuloDescripcion = trim((string) $articuloResuelto->descripcion);
                if ($articuloDescripcion === '') {
                    $articuloDescripcion = trim((string) $articuloResuelto->detalle);
                }
            }
        }
    }
    if ($articuloDescripcion === '' && $articuloSku !== '') {
        $articuloDescripcion = $articuloSku;
    }
    $puedeConsultarArticulo = ArticuloConsultaDesdeModal::puedeConsultar();
    $urlConsultaArticulo = ((int) $articuloIdValor > 0 && $puedeConsultarArticulo)
        ? ArticuloConsultaDesdeModal::urlEditar((int) $articuloIdValor)
        : '#';

    $listaIdValor = old('listaprecio_id', $precio->listaprecio_id ?? optional($precio->listaprecios)->id ?? '');
    $listaCodigo = trim((string) old('codigolistaprecio', optional($precio->listaprecios)->codigo ?? ''));
    $listaNombre = trim((string) old('nombrelistaprecio', optional($precio->listaprecios)->nombre ?? ''));
    if ((int) $listaIdValor > 0 && ($listaCodigo === '' || $listaNombre === '')) {
        $listaResuelta = \App\Models\Stock\Listaprecio::query()
            ->select('id', 'codigo', 'nombre')
            ->find($listaIdValor);
        if ($listaResuelta) {
            if ($listaCodigo === '') {
                $listaCodigo = trim((string) $listaResuelta->codigo);
            }
            if ($listaNombre === '') {
                $listaNombre = trim((string) $listaResuelta->nombre);
            }
        }
    }

    $fechaVigenciaRaw = old('fechavigencia', !empty($precio?->fechavigencia)
        ? $precio->fechavigencia
        : date('Y-m-d'));
    try {
        $fechaVigenciaValor = \Carbon\Carbon::parse($fechaVigenciaRaw)->format('Y-m-d');
    } catch (\Throwable $e) {
        try {
            $fechaVigenciaValor = \Carbon\Carbon::createFromFormat('d-m-Y', (string) $fechaVigenciaRaw)->format('Y-m-d');
        } catch (\Throwable $e2) {
            $fechaVigenciaValor = date('Y-m-d');
        }
    }

    $monedaIdFallback = $precio->moneda_id ?? null;
    if (! $monedaIdFallback && $precio->monedas) {
        $monedaIdFallback = $precio->monedas->id;
    }
    $monedaIdValor = (int) old('moneda_id', $monedaIdFallback ?? 0);
    $monedaCodigo = '';
    $monedaNombre = '';
    if ($monedaIdValor > 0) {
        $monedaModelo = ($precio->monedas && (int) $precio->monedas->id === $monedaIdValor)
            ? $precio->monedas
            : \App\Models\Configuracion\Moneda::query()->select('id', 'codigo', 'abreviatura', 'nombre')->find($monedaIdValor);
        if ($monedaModelo) {
            $monedaCodigo = trim((string) ($monedaModelo->codigo ?? ''));
            if ($monedaCodigo === '') {
                $monedaCodigo = trim((string) ($monedaModelo->abreviatura ?? ''));
            }
            $monedaNombre = trim((string) ($monedaModelo->nombre ?? ''));
        }
    }
@endphp
<div class="form-group row tm-articulo-campo">
    <label for="codigoarticulo" class="col-lg-3 control-label text-right pr-2 requerido">Art&iacute;culo</label>
    <div class="col-lg-8">
        @if ($esEdicion)
            <input type="hidden" name="articulo_id" id="articulo_id" class="articulo_id" value="{{ $articuloIdValor }}">
            <div class="d-flex flex-nowrap align-items-center w-100" style="gap: 4px;">
                @if ($puedeConsultarArticulo)
                    <a href="{{ $urlConsultaArticulo }}" target="_blank" rel="noopener"
                        class="btn-accion-tabla btn-link-articulo tooltipsC flex-shrink-0"
                        title="Consultar art&iacute;culo en ABM">
                        <i class="fa fa-edit"></i>
                    </a>
                @endif
                <input type="text" id="codigoarticulo" class="form-control codigoarticulo bg-light flex-shrink-0"
                    value="{{ $articuloSku }}" readonly tabindex="-1" title="SKU" style="width: 5.5rem;">
                <input type="text" id="descripcionarticulo" class="form-control descripcionarticulo bg-light"
                    value="{{ $articuloDescripcion }}" readonly tabindex="-1" style="min-width: 0; flex: 1 1 auto;">
            </div>
        @else
            <div class="d-flex flex-nowrap align-items-center w-100" style="gap: 4px;">
                <input type="hidden" name="articulo_id" id="articulo_id" class="articulo_id"
                    value="{{ $articuloIdValor }}" required>
                <button type="button" title="Consulta art&iacute;culos" class="btn-accion-tabla consultaarticulo tooltipsC flex-shrink-0">
                    <i class="fa fa-search text-primary"></i>
                </button>
                @if ($puedeConsultarArticulo)
                    <a href="{{ $urlConsultaArticulo }}" target="_blank" rel="noopener"
                        class="btn-accion-tabla btn-link-articulo tooltipsC flex-shrink-0 {{ (int) $articuloIdValor > 0 ? '' : 'd-none' }}"
                        title="Consultar art&iacute;culo en ABM">
                        <i class="fa fa-edit"></i>
                    </a>
                @endif
                <input type="text" class="form-control codigoarticulo flex-shrink-0" id="codigoarticulo"
                    value="{{ $articuloSku }}" placeholder="SKU" autocomplete="off" style="width: 5.5rem;">
                <input type="text" class="form-control descripcionarticulo" id="descripcionarticulo"
                    value="{{ $articuloDescripcion }}" placeholder="Descripci&oacute;n" readonly
                    style="min-width: 0; flex: 1 1 auto;">
            </div>
        @endif
    </div>
</div>
@include('stock.partials.campo_consulta_listaprecio', [
    'prefix' => 'precio',
    'label' => 'Lista de precios',
    'listaprecioId' => $listaIdValor,
    'codigo' => $listaCodigo,
    'nombre' => $listaNombre,
    'inputName' => 'listaprecio_id',
    'inputId' => 'listaprecio_id',
    'required' => true,
    'siguiente' => '#fechavigencia',
    'col_label' => 'col-lg-3 control-label text-right pr-2',
    'col_input' => 'col-lg-8',
])
<div class="form-group row">
    <label for="fechavigencia" class="col-lg-3 control-label text-right pr-2 requerido">Fecha de vigencia</label>
    <div class="col-lg-8">
        <input type="date" name="fechavigencia" id="fechavigencia" class="form-control"
            value="{{ $fechaVigenciaValor }}" required>
        @if ($esEdicion ?? false)
            <small class="form-text text-muted">Si modifica el precio sin cambiar la fecha de vigencia se actualiza este registro. Si cambia la fecha de vigencia se crea un registro nuevo y el anterior permanece en el historial.</small>
        @endif
    </div>
</div>
@include('configuracion.partials.campo_consulta_moneda', [
    'prefix' => 'precio',
    'label' => 'Moneda',
    'monedaId' => $monedaIdValor,
    'codigo' => $monedaCodigo,
    'nombre' => $monedaNombre,
    'inputName' => 'moneda_id',
    'inputId' => 'moneda_id',
    'required' => true,
    'siguiente' => '#precio',
    'col_label' => 'col-lg-3 control-label text-right pr-2',
    'col_input' => 'col-lg-8',
])
<div class="form-group row">
    <label for="precio" class="col-lg-3 control-label text-right pr-2 requerido">Precio</label>
    <div class="col-lg-8">
        <input type="number" name="precio" id="precio" class="form-control" step="any" min="0"
            value="{{ old('precio', $precio->precio ?? '') }}" required>
        <small class="form-text text-muted">Hasta 6 decimales (p. ej. impuesto interno 0,7234).</small>
    </div>
</div>
