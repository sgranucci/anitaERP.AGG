@php
    use App\Support\Listado\ListadoGrillaConfigSupport as LwGrilla;
    use App\Support\Listado\ListadoOrdenamientoSupport;
    $titulo = $tituloOverride ?? (($etiquetasColumnas ?? [])[$key] ?? $key);
    $cfg = ($layoutPorKey ?? [])[$key] ?? [];
    $meta = ($catalogoColumnas ?? [])[$key] ?? [];
    $alineaCfg = $cfg['alinea'] ?? ($meta['alinea'] ?? null);
    $clsAlinea = $alineaCfg ? LwGrilla::claseAlineacion($alineaCfg) : '';
    $claseCol = trim($clsAlinea.' lw-col lw-th-drag'.($key === 'id' ? ' width20' : ''));
    $camposOrden = $camposOrdenablesThead ?? [];
    $ordenActual = $ordenActualThead ?? [];
    $esOrdenable = isset($camposOrden[$key]);
    $dirCol = $esOrdenable
        ? ListadoOrdenamientoSupport::direccionDeCampo($ordenActual, $key)
        : null;
    $idxCol = $esOrdenable
        ? ListadoOrdenamientoSupport::indiceDeCampo($ordenActual, $key)
        : null;
    $titleTh = $titulo.' — arrastrá para mover · × para ocultar';
    if ($esOrdenable) {
        $claseCol = trim($claseCol.' lw-col-sortable'.($dirCol ? ' lw-col-sorted' : ''));
        $titleTh .= ' · clic para ordenar';
        $qsSort = $filtrosQuery ?? [];
        unset($qsSort['sort']);
        // Conserva filtro_orden (Por reparto / Por ID) para no apagar el modo ni los subtotales.
        $qsSort = array_merge(
            $qsSort,
            ListadoOrdenamientoSupport::paraQueryString(
                ListadoOrdenamientoSupport::togglePrimario($ordenActual, $key, $camposOrden)
            )
        );
    }
    $styleAttr = trim((string) ($styleCol ?? ''));
@endphp
<th class="{{ $claseCol }}"
    @if ($styleAttr !== '') style="{{ $styleAttr }}" @endif
    title="{{ $titleTh }}"
    data-col-key="{{ $key }}"
    draggable="true">
    <span class="lw-th-drag-handle" title="Arrastrar columna" aria-hidden="true"><i class="fa fa-grip-vertical"></i></span>
    @if ($esOrdenable)
        <a href="{{ route('factura', $qsSort) }}" class="lw-sort-link" draggable="false">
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
