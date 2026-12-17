@php
    use App\Support\Caja\CobranzaListadoFiltros;
    use App\Support\Ventas\VentasListadoEtiquetasSupport;

    $empresaScope = $filtros['empresa_scope'] ?? 'una';
    $empresaActual = (int) ($filtros['empresa_id'] ?? 0);
    $estadoActual = (string) ($filtros['estado'] ?? '');
    $baseQ = $filtrosQuery ?? [];
    $rutaIndex = 'cobranza';
    $muestraReparto = CobranzaListadoFiltros::muestraFiltroReparto();
    $ordenActual = CobranzaListadoFiltros::normalizarOrden($filtros['orden'] ?? null);
    $etiqTransporte = VentasListadoEtiquetasSupport::etiquetaTransporte();
    $etiqTransporteLc = mb_strtolower($etiqTransporte);
    $filtroReparto = (string) ($filtros['filtro_reparto'] ?? '');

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

    $urlEstado = function (string $estado) use ($baseQ, $rutaIndex) {
        $q = $baseQ;
        // «Todos» va como estado= vacío: así la URL "trae filtros" y no se restaura el estado recordado en sesión.
        $q['estado'] = $estado;

        return route($rutaIndex, $q);
    };

    $qsOrdenReparto = array_merge($baseQ, CobranzaListadoFiltros::paraQueryString(
        CobranzaListadoFiltros::conOrden($filtros ?? [], CobranzaListadoFiltros::ORDEN_REPARTO)
    ));
    $qsOrdenId = array_merge($baseQ, CobranzaListadoFiltros::paraQueryString(
        CobranzaListadoFiltros::conOrden($filtros ?? [], CobranzaListadoFiltros::ORDEN_ID)
    ));
    $qsOrdenReparto['filtro_orden'] = CobranzaListadoFiltros::ORDEN_REPARTO;
    unset($qsOrdenId['filtro_orden']);
@endphp
<div class="card-body py-2 border-bottom bg-white">
    <div class="d-flex flex-wrap align-items-center" style="gap:.35rem;">
        @if (\App\Support\Configuracion\EmpresaFiltroExternoSupport::mostrarChips())
            <span class="text-muted small mr-1"><i class="fa fa-building"></i> Empresa:</span>
            @foreach (($empresa_query ?? []) as $emp)
                <a href="{{ $urlEmpresa($emp->id) }}"
                   class="btn btn-sm {{ ($empresaScope !== 'todas' && $empresaActual === (int) $emp->id) ? 'btn-info' : 'btn-outline-info' }}">
                    {{ $emp->nombre }}
                </a>
            @endforeach
            <a href="{{ $urlEmpresa('todas') }}"
               class="btn btn-sm {{ $empresaScope === 'todas' ? 'btn-primary' : 'btn-outline-primary' }}">
                Todas mis empresas
            </a>
        @endif
        <span class="text-muted small ml-1 mr-1"><i class="fa fa-flag"></i> Estado:</span>
        <a href="{{ $urlEstado('') }}"
           class="btn btn-sm {{ $estadoActual === '' ? 'btn-info' : 'btn-outline-info' }}">
            Todos
        </a>
        @foreach (CobranzaListadoFiltros::ESTADOS_FICHA as $claveEstado => $etiquetaEstado)
            <a href="{{ $urlEstado($claveEstado) }}"
               class="btn btn-sm {{ $estadoActual === $claveEstado ? 'btn-info' : 'btn-outline-info' }}">
                {{ $etiquetaEstado }}
            </a>
        @endforeach
        @if ($muestraReparto)
            <span class="text-muted small ml-1 mr-1"><i class="fa fa-sort"></i> Orden:</span>
            <div class="btn-group btn-group-sm" role="group" aria-label="Orden del listado">
                <a href="{{ route($rutaIndex, $qsOrdenReparto) }}"
                   class="btn {{ $ordenActual === CobranzaListadoFiltros::ORDEN_REPARTO ? 'btn-warning' : 'btn-outline-secondary' }}"
                   title="Agrupar por código de {{ $etiqTransporteLc }} (mayor a menor)">
                    <i class="fa fa-truck"></i> {{ VentasListadoEtiquetasSupport::porTransporte() }}
                </a>
                <a href="{{ route($rutaIndex, $qsOrdenId) }}"
                   class="btn {{ $ordenActual === CobranzaListadoFiltros::ORDEN_ID ? 'btn-warning' : 'btn-outline-secondary' }}"
                   title="Últimas cobranzas primero (ID mayor a menor)">
                    <i class="fa fa-sort-numeric-down"></i> Por ID
                </a>
            </div>
        @endif
        @unless ($muestraReparto)
            <span class="ml-auto" id="exportar-cobranza">
                @include('includes.exportar-tabla-queryparams', [
                    'ruta' => 'lista_cobranza',
                    'queryparams' => $filtrosQuery ?? [],
                    'variant' => 'compact',
                ])
            </span>
        @endunless
    </div>
    @if ($muestraReparto)
        <div class="d-flex flex-wrap align-items-end mt-2" style="gap:.5rem;" data-listado-filtros-externos>
            <input type="hidden" name="filtro_orden" id="filtro_orden" value="{{ $ordenActual }}">
            <div class="form-group mb-0" style="min-width:14rem;max-width:18rem;">
                <label class="small mb-1" for="filtro_reparto">{{ $etiqTransporte }}</label>
                <div class="listado-reparto-campo">
                    <div class="input-group input-group-sm">
                        <input type="text"
                               name="filtro_reparto"
                               id="filtro_reparto"
                               class="form-control codigoreparto"
                               value="{{ $filtroReparto }}"
                               placeholder="Ej: 1,3,5 ó 10/20"
                               autocomplete="off"
                               title="Coma = lista; barra / = rango. Vacío = todos. Enter aplica. F1 o lupa consulta.">
                        <div class="input-group-append">
                            <button type="button"
                                    class="btn btn-outline-secondary consultareparto tooltipsC"
                                    title="Consulta {{ $etiqTransporteLc }} (F1)">
                                <i class="fa fa-search"></i>
                            </button>
                        </div>
                    </div>
                    <input type="text"
                           id="filtro_reparto_nombre"
                           class="form-control form-control-sm nombrereparto mt-1"
                           readonly
                           tabindex="-1"
                           placeholder="Nombre {{ $etiqTransporteLc }}"
                           value="">
                </div>
            </div>
            <div class="form-group mb-0">
                <button type="submit" class="btn btn-outline-primary btn-sm" data-aplicar-filtros-panel="1"
                        title="Aplicar {{ $etiqTransporteLc }}">
                    <i class="fa fa-filter"></i> Aplicar
                </button>
            </div>
            @if ($filtroReparto !== '')
                @php
                    $qsSinReparto = $baseQ;
                    unset($qsSinReparto['filtro_reparto']);
                @endphp
                <div class="form-group mb-0">
                    <a href="{{ route($rutaIndex, $qsSinReparto) }}" class="btn btn-outline-warning btn-sm">
                        <i class="fa fa-eraser"></i> Quitar {{ $etiqTransporteLc }}
                    </a>
                </div>
            @endif
            <span class="ml-auto align-self-end mb-0" id="exportar-cobranza">
                @include('includes.exportar-tabla-queryparams', [
                    'ruta' => 'lista_cobranza',
                    'queryparams' => $filtrosQuery ?? [],
                    'variant' => 'compact',
                ])
            </span>
        </div>
        @if (CobranzaListadoFiltros::formatearRepartoTexto($filtros ?? []) !== '')
            <div class="text-muted small mt-1">
                <i class="fa fa-truck"></i> {{ CobranzaListadoFiltros::formatearRepartoTexto($filtros ?? []) }}
            </div>
        @endif
    @endif
</div>
