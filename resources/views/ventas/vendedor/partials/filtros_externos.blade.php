@php
    use App\Support\Ventas\VendedorListadoFiltros;

    $estadoActual = (string) ($filtros['estado'] ?? VendedorListadoFiltros::ESTADO_DEFAULT);
    $empresaScope = $filtros['empresa_scope'] ?? VendedorListadoFiltros::SCOPE_TODAS;
    $empresaActual = (int) ($filtros['empresa_id'] ?? 0);
    $baseQ = $filtrosQuery ?? [];
    unset($baseQ['page']);
    $rutaIndex = 'vendedor';
    $hayVariasEmpresas = count($empresa_query ?? []) > 1;

    // '' = todos los estados; el default (Activo) no viaja en la query.
    $urlEstado = function (string $cod) use ($baseQ, $rutaIndex) {
        $q = $baseQ;
        unset($q['filtro_estado']);
        if ($cod === '') {
            $q['filtro_estado'] = 'TODOS';
        } elseif ($cod !== VendedorListadoFiltros::ESTADO_DEFAULT) {
            $q['filtro_estado'] = $cod;
        }

        return route($rutaIndex, $q);
    };

    $urlEmpresa = function ($id) use ($baseQ, $rutaIndex) {
        $q = $baseQ;
        unset($q['empresa_id'], $q['empresa_todas']);
        if ($id === 'todas') {
            $q['empresa_todas'] = 1;
        } else {
            $q['empresa_id'] = $id;
        }

        return route($rutaIndex, $q);
    };
@endphp
<div class="card-body py-2 border-bottom bg-white">
    <div class="d-flex flex-wrap align-items-center">
        <div class="mr-4 mb-1">
            <span class="text-muted small mr-2"><i class="fa fa-filter"></i> Estado:</span>
            <div class="btn-group btn-group-sm" role="group" aria-label="Filtro de estado">
                <a href="{{ $urlEstado(VendedorListadoFiltros::ESTADO_DEFAULT) }}"
                   class="btn {{ $estadoActual === VendedorListadoFiltros::ESTADO_DEFAULT ? 'btn-success' : 'btn-outline-success' }}">
                    <i class="fa fa-check"></i> Activos
                </a>
                <a href="{{ $urlEstado(VendedorListadoFiltros::ESTADO_NO_CARGA) }}"
                   class="btn {{ $estadoActual === VendedorListadoFiltros::ESTADO_NO_CARGA ? 'btn-secondary' : 'btn-outline-secondary' }}">
                    No carga clientes
                </a>
                <a href="{{ $urlEstado('') }}"
                   class="btn {{ $estadoActual === '' ? 'btn-primary' : 'btn-outline-primary' }}">
                    Todos
                </a>
            </div>
        </div>
        @if ($hayVariasEmpresas)
            <div class="mr-4 mb-1">
                <span class="text-muted small mr-2"><i class="fa fa-building"></i> Empresa:</span>
                <div class="btn-group btn-group-sm flex-wrap" role="group" aria-label="Filtro de empresa">
                    @foreach ($empresa_query ?? [] as $emp)
                        <a href="{{ $urlEmpresa($emp->id) }}"
                           class="btn {{ ($empresaScope !== VendedorListadoFiltros::SCOPE_TODAS && $empresaActual === (int) $emp->id) ? 'btn-info' : 'btn-outline-info' }}">
                            {{ $emp->nombre }}
                        </a>
                    @endforeach
                    <a href="{{ $urlEmpresa('todas') }}"
                       class="btn {{ $empresaScope === VendedorListadoFiltros::SCOPE_TODAS ? 'btn-primary' : 'btn-outline-primary' }}">
                        Todas mis empresas
                    </a>
                </div>
            </div>
        @endif
        <div class="mb-1 ml-auto">
            @include('includes.exportar-tabla-queryparams', [
                'ruta' => 'lista_vendedor',
                'queryparams' => $filtrosQuery ?? [],
                'variant' => 'compact',
            ])
        </div>
    </div>
</div>
