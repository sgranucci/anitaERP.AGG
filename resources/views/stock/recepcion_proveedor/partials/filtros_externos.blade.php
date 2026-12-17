@php
    use App\Support\Stock\RecepcionProveedorEstados;

    $empresaScope = $filtros['empresa_scope'] ?? 'una';
    $empresaActual = (int) ($filtros['empresa_id'] ?? 0);
    $estadoActual = (string) ($filtros['estado'] ?? RecepcionProveedorEstados::FILTRO_TODOS);
    $baseQ = $filtrosQuery ?? [];
    $rutaIndex = 'recepcion_proveedor';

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

    $urlEstado = function ($estado) use ($baseQ, $rutaIndex) {
        $q = $baseQ;
        unset($q['estado'], $q['estado_todas']);
        if ($estado === RecepcionProveedorEstados::FILTRO_TODOS) {
            $q['estado_todas'] = 1;
        } else {
            $q['estado'] = $estado;
        }

        return route($rutaIndex, $q);
    };
@endphp
<div class="card-body py-2 border-bottom bg-white">
    <div class="d-flex flex-wrap align-items-center" style="gap:.35rem .85rem;">
        @if (\App\Support\Configuracion\EmpresaFiltroExternoSupport::mostrarChips())
        <div class="d-flex flex-wrap align-items-center">
            <span class="text-muted small mr-2"><i class="fa fa-building"></i> Empresa:</span>
            <div class="btn-group btn-group-sm flex-wrap" role="group" aria-label="Filtro de empresa">
                @foreach ($empresa_query as $emp)
                    <a href="{{ $urlEmpresa($emp->id) }}"
                       class="btn {{ ($empresaScope !== 'todas' && $empresaActual === (int) $emp->id) ? 'btn-info' : 'btn-outline-info' }}">
                        {{ $emp->nombre }}
                    </a>
                @endforeach
                <a href="{{ $urlEmpresa('todas') }}"
                   class="btn {{ $empresaScope === 'todas' ? 'btn-primary' : 'btn-outline-primary' }}">
                    Todas mis empresas
                </a>
            </div>
        </div>
        @endif
        <div class="d-flex flex-wrap align-items-center">
            <span class="text-muted small mr-2"><i class="fa fa-filter"></i> Estado:</span>
            <div class="btn-group btn-group-sm flex-wrap" role="group" aria-label="Filtro de estado">
                @foreach (RecepcionProveedorEstados::opcionesFiltroListado() as $codEstado => $etiquetaEstado)
                    <a href="{{ $urlEstado($codEstado) }}"
                       class="btn {{ RecepcionProveedorEstados::filtroBotonClases($codEstado, $estadoActual === $codEstado) }}">
                        {{ $etiquetaEstado }}
                    </a>
                @endforeach
                <a href="{{ $urlEstado(RecepcionProveedorEstados::FILTRO_TODOS) }}"
                   class="btn {{ RecepcionProveedorEstados::filtroBotonClases(RecepcionProveedorEstados::FILTRO_TODOS, $estadoActual === RecepcionProveedorEstados::FILTRO_TODOS) }}">
                    Todos
                </a>
            </div>
        </div>
        <span class="ml-auto">
            @include('includes.exportar-tabla-queryparams', [
                'ruta' => 'lista_recepcion_proveedor',
                'queryparams' => $filtrosQuery ?? [],
                'variant' => 'compact',
            ])
        </span>
    </div>
</div>
