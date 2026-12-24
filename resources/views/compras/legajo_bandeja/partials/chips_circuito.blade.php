{{-- Chips de Estado / Ámbito / Atajos. Siempre visibles; AND con QBE. --}}
@php
    use App\Support\Compras\OrdencompraLegajoBandejaFiltros;
@endphp
<div class="lw-filtros-prefijados oc-empresas oc-filtros-chips">
    <div class="oc-filtros-fila">
        <div class="oc-seg oc-seg-compact" role="group" aria-label="Estado del legajo">
            @foreach ($vistas as $key => $label)
                <a href="{{ $qs(['vista' => $key]) }}"
                   class="{{ $vista === $key ? 'oc-activo' : '' }}"
                   title="Filtrar por {{ $label }}">{{ $label }}</a>
            @endforeach
        </div>
        <div class="oc-seg oc-seg-compact" role="group" aria-label="Ámbito gastronomía">
            <a href="{{ $qs(['tab' => OrdencompraLegajoBandejaFiltros::TAB_TODOS]) }}"
               class="{{ $tab === OrdencompraLegajoBandejaFiltros::TAB_TODOS ? 'oc-activo' : '' }}">Todas</a>
            <a href="{{ $qs(['tab' => OrdencompraLegajoBandejaFiltros::TAB_GASTRONOMIA]) }}"
               class="{{ $tab === OrdencompraLegajoBandejaFiltros::TAB_GASTRONOMIA ? 'oc-activo' : '' }}">Gastronomía</a>
            <a href="{{ $qs(['tab' => OrdencompraLegajoBandejaFiltros::TAB_RESTO]) }}"
               class="{{ $tab === OrdencompraLegajoBandejaFiltros::TAB_RESTO ? 'oc-activo' : '' }}">Resto</a>
        </div>
        <div class="oc-seg oc-seg-compact" role="group" aria-label="Atajos de documentos">
            @foreach ($atajos as $key => $label)
                <a href="{{ $qsAtajo($key) }}"
                   class="{{ $atajo === $key ? 'oc-activo' : '' }}"
                   title="{{ $label }}">{{ $label }}</a>
            @endforeach
        </div>
    </div>
</div>
