{{-- Local / Fábrica / Tienda / Todos (solo Ferli). Va en la fila de transporte y fechas. --}}
@php
    use App\Support\Ventas\FacturaListadoFiltros;

    $canalActual = FacturaListadoFiltros::normalizarCanal($filtros['canal'] ?? null);
    $baseCanal = $filtrosQuery ?? [];
    unset($baseCanal['filtro_canal'], $baseCanal['page'], $baseCanal['numero_comprobante']);
@endphp
@if (FacturaListadoFiltros::filtroCanalActivo())
    <div class="form-group col-md-auto mb-2 mb-md-0 ml-md-2">
        <label class="small mb-1 d-block"><i class="fa fa-store"></i> Canal</label>
        <div class="btn-group btn-group-sm" role="group" aria-label="Filtro de canal">
            @foreach (FacturaListadoFiltros::CANALES as $codCanal => $etiquetaCanal)
                <a href="{{ route('factura', $baseCanal + ['filtro_canal' => $codCanal]) }}"
                   class="btn {{ $canalActual === $codCanal ? 'btn-warning' : 'btn-outline-warning' }}">
                    {{ $etiquetaCanal }}
                </a>
            @endforeach
            <a href="{{ route('factura', $baseCanal) }}"
               class="btn {{ $canalActual === FacturaListadoFiltros::CANAL_TODOS ? 'btn-primary' : 'btn-outline-primary' }}">
                Todos
            </a>
        </div>
    </div>
@endif
