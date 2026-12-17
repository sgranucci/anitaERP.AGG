@php
    $titulo = ($etiquetasColumnas ?? [])[$key] ?? $key;
    $alineacion = '';
    $claseCol = 'lw-col lw-th-drag';
    $titleTh = $titulo;
    $compactas = ['id', 'numerorecepcion', 'fecha', 'tipo', 'com_origen', 'numeroordencompra', 'nombreempresa', 'estado', 'numerofactura', 'factura_numero', 'pago_numero', 'diferencias', 'fecha_alta', 'fecha_modificacion'];
    $textos = ['nombreproveedor'];
    if (in_array($key, $compactas, true)) {
        $claseCol .= ' cp-col-compacta';
    } elseif (in_array($key, $textos, true)) {
        $claseCol .= ' cp-col-texto';
    }
    if ($key === 'nombreempresa') {
        $claseCol .= ' cp-col-empresa';
    } elseif ($key === 'numerorecepcion') {
        $claseCol .= ' cp-col-numero';
        $titleTh = 'Número de recepción (COM)';
    } elseif ($key === 'fecha') {
        $claseCol .= ' cp-col-fecha';
    }
    $camposOrden = $camposOrdenablesThead ?? [];
    $ordenActual = $ordenActualThead ?? [];
    $campoSort = $key;
    $esOrdenable = isset($camposOrden[$campoSort]);
    $dirCol = $esOrdenable
        ? \App\Support\Listado\ListadoOrdenamientoSupport::direccionDeCampo($ordenActual, $campoSort)
        : null;
    $idxCol = $esOrdenable
        ? \App\Support\Listado\ListadoOrdenamientoSupport::indiceDeCampo($ordenActual, $campoSort)
        : null;
    $titleTh .= ' — arrastrá para mover · × para ocultar (con confirmación)';
    if ($esOrdenable) {
        $claseCol = trim($claseCol.' lw-col-sortable'.($dirCol ? ' lw-col-sorted' : ''));
        $titleTh .= ' · clic para ordenar filas';
        $qsSort = $filtrosQuery ?? [];
        unset($qsSort['sort']);
        $qsSort = array_merge(
            $qsSort,
            \App\Support\Listado\ListadoOrdenamientoSupport::paraQueryString(
                \App\Support\Listado\ListadoOrdenamientoSupport::togglePrimario($ordenActual, $campoSort, $camposOrden)
            )
        );
    }
    $styleAttr = trim((string) ($styleCol ?? ''));
@endphp
<th class="{{ $alineacion }} {{ $claseCol }}"
    @if ($styleAttr !== '') style="{{ $styleAttr }}" @endif
    title="{{ $titleTh }}" data-col-key="{{ $key }}" draggable="true">
    <span class="lw-th-drag-handle" title="Arrastrar columna" aria-hidden="true"><i class="fa fa-grip-vertical"></i></span>
    @if ($esOrdenable)
        <a href="{{ route('recepcion_proveedor', $qsSort) }}" class="lw-sort-link" draggable="false">
            <span class="lw-th-label">{{ $titulo }}</span>
            @if ($dirCol === 'asc')
                <i class="fa fa-sort-up lw-sort-icon"></i>
            @elseif ($dirCol === 'desc')
                <i class="fa fa-sort-down lw-sort-icon"></i>
            @else
                <i class="fa fa-sort lw-sort-icon lw-sort-muted"></i>
            @endif
            @if ($idxCol !== null && count($ordenActual) > 1)
                <sup class="lw-sort-prio">{{ $idxCol + 1 }}</sup>
            @endif
        </a>
    @else
        <span class="lw-th-titulo">{{ $titulo }}</span>
    @endif
    <button type="button" class="lw-th-hide" title="Ocultar columna (pide confirmación)" aria-label="Ocultar columna" draggable="false">
        <i class="fa fa-times" aria-hidden="true"></i>
    </button>
</th>
