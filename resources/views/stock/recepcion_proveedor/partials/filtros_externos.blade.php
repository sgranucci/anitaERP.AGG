@php
    use App\Support\Stock\RecepcionProveedorEstados;

    $empresaScope = $filtros['empresa_scope'] ?? 'una';
    $empresaActual = (int) ($filtros['empresa_id'] ?? 0);
    $estadoActual = (string) ($filtros['estado'] ?? RecepcionProveedorEstados::FILTRO_TODOS);
    $diferenciasActuales = \App\Support\Stock\RecepcionProveedorListadoFiltros::normalizarDiferencias((array) ($filtros['diferencias'] ?? []));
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

    $urlDiferencia = function (string $codigo) use ($baseQ, $rutaIndex, $diferenciasActuales) {
        $q = $baseQ;
        unset($q['diferencia']);
        if ($codigo === 'todas') {
            return route($rutaIndex, $q);
        }
        if ($codigo === \App\Support\Stock\RecepcionProveedorListadoFiltros::DIFERENCIA_CUALQUIERA) {
            $q['diferencia'] = \App\Support\Stock\RecepcionProveedorListadoFiltros::DIFERENCIA_CUALQUIERA;

            return route($rutaIndex, $q);
        }
        $sel = $diferenciasActuales;
        if (in_array(\App\Support\Stock\RecepcionProveedorListadoFiltros::DIFERENCIA_CUALQUIERA, $sel, true)) {
            $sel = [];
        }
        if (in_array($codigo, $sel, true)) {
            $sel = array_values(array_diff($sel, [$codigo]));
        } else {
            $sel[] = $codigo;
        }
        if ($sel !== []) {
            $q['diferencia'] = implode(',', $sel);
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
        <div class="d-flex flex-wrap align-items-center">
            <span class="text-muted small mr-2"><i class="fa fa-exclamation-triangle"></i> Diferencia:</span>
            <div class="btn-group btn-group-sm flex-wrap" role="group" aria-label="Filtro de diferencias">
                <a href="{{ $urlDiferencia('todas') }}"
                   class="btn {{ $diferenciasActuales === [] ? 'btn-primary' : 'btn-outline-primary' }}">
                    Todas
                </a>
                <a href="{{ $urlDiferencia(\App\Support\Stock\RecepcionProveedorListadoFiltros::DIFERENCIA_CUALQUIERA) }}"
                   class="btn {{ $diferenciasActuales === [\App\Support\Stock\RecepcionProveedorListadoFiltros::DIFERENCIA_CUALQUIERA] ? 'btn-warning' : 'btn-outline-warning' }}"
                   title="Cualquier marca de la columna Diferencias">
                    Cualquiera
                </a>
                @foreach (\App\Support\Stock\RecepcionProveedorListadoFiltros::DIFERENCIAS as $codDiff => $metaDiff)
                    @php $activaDiff = in_array($codDiff, $diferenciasActuales, true); @endphp
                    <a href="{{ $urlDiferencia($codDiff) }}"
                       class="btn {{ $activaDiff ? $metaDiff['btn'] : $metaDiff['outline'] }}"
                       title="{{ $metaDiff['title'] }}">
                        {{ $metaDiff['label'] }}
                    </a>
                @endforeach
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
