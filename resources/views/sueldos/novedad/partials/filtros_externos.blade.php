@php
    use App\Support\Sueldos\NovedadSueldosListadoFiltros;

    $empresaScope = $filtros['empresa_scope'] ?? NovedadSueldosListadoFiltros::SCOPE_TODAS;
    $empresaActual = (int) ($filtros['empresa_id'] ?? 0);
    $baseQ = $filtrosQuery ?? [];
    $rutaIndex = 'consultar_novedad_sueldos';

    $urlEmpresa = function ($id) use ($baseQ, $rutaIndex) {
        $q = $baseQ;
        unset($q['empresa_id'], $q['empresa_todas'], $q['empresa_scope'], $q['page']);
        if ($id === 'todas') {
            $q['empresa_todas'] = 1;
        } else {
            $q['empresa_id'] = $id;
        }

        return route($rutaIndex, $q);
    };

    $empresasChips = collect($empresa_query ?? []);
    $mostrarEmpresas = $empresasChips->count() > 1;
@endphp
<div class="card-body py-2 border-bottom bg-white d-flex flex-wrap align-items-center justify-content-between" style="gap:.5rem;">
    <div class="mb-0">
        @if ($mostrarEmpresas)
            <span class="text-muted small mr-2"><i class="fa fa-building"></i> Empresa:</span>
            <div class="btn-group btn-group-sm flex-wrap" role="group" aria-label="Filtro de empresa">
                @foreach ($empresasChips as $emp)
                    <a href="{{ $urlEmpresa($emp->id) }}"
                       class="btn {{ ($empresaScope !== NovedadSueldosListadoFiltros::SCOPE_TODAS && $empresaActual === (int) $emp->id) ? 'btn-info' : 'btn-outline-info' }}">
                        {{ $emp->nombre }}
                    </a>
                @endforeach
                <a href="{{ $urlEmpresa('todas') }}"
                   class="btn {{ $empresaScope === NovedadSueldosListadoFiltros::SCOPE_TODAS ? 'btn-primary' : 'btn-outline-primary' }}">
                    Todas mis empresas
                </a>
            </div>
        @endif
    </div>
    <div class="ml-auto">
        @include('includes.exportar-tabla-queryparams', [
            'ruta' => 'lista_novedad_sueldos',
            'queryparams' => $filtrosQuery ?? [],
            'variant' => 'compact',
        ])
    </div>
</div>
