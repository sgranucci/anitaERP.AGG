@extends("theme.$theme.layout")
@section('titulo')
Clientes
@endsection

@section("styles")
<link rel="stylesheet" href="{{ asset('assets/css/listado-workbench.css') }}?v={{ filemtime(public_path('assets/css/listado-workbench.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/tabla-ancha-reporte.css') }}?v={{ @filemtime(public_path('assets/css/tabla-ancha-reporte.css')) ?: time() }}">
@endsection

@section("scripts")
<script src="{{asset("assets/pages/scripts/admin/index.js")}}" type="text/javascript"></script>
@php
    use App\Support\Configuracion\EntornoEmpresaSupport as EntornoScripts;
    use App\Support\Ventas\ClienteEtiquetaBierzoSupport as EtiquetaBierzoScripts;
    $clienteWorkbenchJs = public_path('assets/pages/scripts/ventas/cliente/workbench.js');
    $qbeGruposJs = public_path('assets/pages/scripts/listado/workbench-qbe-grupos.js');
    $ordenJs = public_path('assets/pages/scripts/listado/workbench-orden.js');
    $agruparJs = public_path('assets/pages/scripts/listado/workbench-agrupar.js');
    $disenadorJs = public_path('assets/pages/scripts/listado/workbench-disenador-preview.js');
    $vistaGuardarJs = public_path('assets/pages/scripts/listado/workbench-vista-guardar.js');
    $columnasDndJs = public_path('assets/pages/scripts/listado/workbench-columnas-dnd.js');
    $tablaAnchaJs = public_path('assets/pages/scripts/admin/tabla-ancha-reporte.js');
    $etiquetaBierzoJs = public_path('assets/pages/scripts/ventas/cliente/etiqueta-bierzo.js');
    $mostrarEtiquetaBierzoScripts = EntornoScripts::esElBierzo()
        && can(EtiquetaBierzoScripts::PERMISO, false);
@endphp
<script src="{{ asset('assets/pages/scripts/listado/workbench-qbe-grupos.js') }}?v={{ file_exists($qbeGruposJs) ? filemtime($qbeGruposJs) : time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/listado/workbench-orden.js') }}?v={{ file_exists($ordenJs) ? filemtime($ordenJs) : time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/listado/workbench-agrupar.js') }}?v={{ file_exists($agruparJs) ? filemtime($agruparJs) : time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/listado/workbench-disenador-preview.js') }}?v={{ file_exists($disenadorJs) ? filemtime($disenadorJs) : time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/listado/workbench-vista-guardar.js') }}?v={{ file_exists($vistaGuardarJs) ? filemtime($vistaGuardarJs) : time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/ventas/cliente/workbench.js') }}?v={{ file_exists($clienteWorkbenchJs) ? filemtime($clienteWorkbenchJs) : time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/listado/workbench-columnas-dnd.js') }}?v={{ file_exists($columnasDndJs) ? filemtime($columnasDndJs) : time() }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/admin/tabla-ancha-reporte.js') }}?v={{ file_exists($tablaAnchaJs) ? filemtime($tablaAnchaJs) : time() }}"></script>
@if ($mostrarEtiquetaBierzoScripts)
<script src="{{ asset('assets/pages/scripts/configuracion/configurar_salida.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/pages/scripts/configuracion/configurar_modeloetiqueta.js') }}" type="text/javascript"></script>
<script>
window.seteoSalidaPrograma = @json(\App\Support\Configuracion\SeteoSalidaProgramaSupport::VENTAS_CLIENTE_ETIQUETA);
window.seteoModeloEtiquetaPrograma = @json(\App\Support\Configuracion\SeteoSalidaProgramaSupport::VENTAS_CLIENTE_ETIQUETA);
</script>
<script src="{{ asset('assets/pages/scripts/ventas/cliente/etiqueta-bierzo.js') }}?v={{ file_exists($etiquetaBierzoJs) ? filemtime($etiquetaBierzoJs) : time() }}" type="text/javascript"></script>
@endif
@endsection

@php
    use App\Helpers\biblioteca;
    use App\Support\Ventas\ClienteListadoFiltros;
    use App\Support\Ventas\ClienteListadoColumnas;
    use App\Support\Ventas\ClienteEtiquetaBierzoSupport;
    use App\Support\Configuracion\EntornoEmpresaSupport;

    $retornoListadoQuery = \App\Support\Listado\QueryRetornoListado::retornoLinksDesdeFiltrosQuery($filtrosQuery ?? []);
    $retornoCc = \App\Support\Listado\QueryRetornoListado::queryStringDesdeRequestActual();
    $limpiarUrl = route('cliente', ['limpiar_filtros' => 1]);
    $esBierzo = EntornoEmpresaSupport::esElBierzo();
    $puedeImprimirEtiquetaCliente = $esBierzo && can(ClienteEtiquetaBierzoSupport::PERMISO, false);
    $filtroCodigo = trim((string) ($filtros['codigo'] ?? ''));
    // Sin trim: la consulta Anita tipéa espacios (ej. "SAN ") y no deben perderse al recargar.
    $filtroNombre = (string) ($filtros['nombre'] ?? '');
    if (trim($filtroNombre) === '') {
        $filtroNombre = '';
    }
    $columnasVisibles = $columnasVisibles ?? ClienteListadoColumnas::defaultsVisibles();
    $catalogoColumnas = $catalogoColumnas ?? ClienteListadoColumnas::catalogoActivo();
    $etiquetasColumnas = $etiquetasColumnas ?? [];
    $qbe = (array) ($filtros['qbe'] ?? []);
    $tieneQbe = ClienteListadoFiltros::tieneCriteriosAplicados($filtros ?? []);
    $vistasListado = $vistasListado ?? collect();
    $vistaActiva = $vistaActiva ?? null;
    $workbenchListo = $workbenchListo ?? false;
    $camposOrdenablesTheadBarra = \App\Support\Ventas\ClienteListadoFiltros::camposOrdenables();
    $ordenActualThead = \App\Support\Listado\ListadoOrdenamientoSupport::normalizar(
        $filtros['orden'] ?? [],
        $camposOrdenablesTheadBarra
    );
    $qsQuitarOrden = $filtrosQuery ?? [];
    unset($qsQuitarOrden['sort'], $qsQuitarOrden['page']);
    $qsQuitarOrden['quitar_orden'] = 1;
    $urlQuitarOrden = route('cliente', $qsQuitarOrden);

@endphp

@section('contenido')
<div class="row">
    <div class="col-lg-12">
        @include('includes.mensaje')

        <div class="card card-info lw-workbench shadow-sm">
            <div class="card-header lw-header d-flex flex-wrap align-items-center justify-content-between">
                <h3 class="card-title mb-0">
                    <i class="fa fa-users mr-1"></i> Clientes
                    <small class="ml-2" style="opacity:.85;font-weight:400;">Workbench · consulta multi-campo</small>
                </h3>
                @if ($puedeImprimirEtiquetaCliente)
                    @include('includes.configurar-salida')
                    @include('includes.configurar-modeloetiqueta')
                @endif
                <div class="card-tools ml-auto d-flex flex-wrap align-items-center justify-content-end" style="gap:.4rem;">
                    @if ($puedeImprimirEtiquetaCliente)
                        <a href="#" onclick="configurarSalida(); return false;" class="btn btn-outline-light btn-sm">
                            <i class="fa fa-fw fa-cog"></i> Configura salida
                        </a>
                        <a href="#" onclick="configurarModeloEtiqueta(); return false;" class="btn btn-success btn-sm">
                            <i class="fa fa-fw fa-print"></i> Configura etiqueta
                        </a>
                    @endif
                    @if (can('crear-clientes', false))
                        <a href="{{ route('crear_cliente', $retornoListadoQuery) }}" class="btn btn-light btn-sm">
                            <i class="fa fa-plus"></i> Nuevo cliente
                        </a>
                    @endif
                </div>
            </div>

            @if (! $workbenchListo)
                <div class="alert alert-warning lw-aviso-migracion mb-0">
                    <strong>Migración pendiente.</strong>
                    Para vistas y configuración de grilla hace falta la tabla <code>listado_vista</code>.
                </div>
            @endif

            <form method="get" action="{{ route('cliente') }}" id="form-filtros-cliente" class="mb-0">
                <input type="hidden" name="filtro_busqueda_rapida" id="filtro_busqueda_rapida" value="">
                <input type="hidden" name="filtro_modo" id="filtro_modo" value="{{ $filtros['modo'] ?? 'todos' }}">
                <input type="hidden" name="filtro_valor" id="filtro_valor" value="{{ $filtros['valor'] ?? '' }}">
                <input type="hidden" name="columnas" id="lw_columnas_csv" value="{{ implode(',', $columnasVisibles) }}">
                @if ($vistaActiva)
                    <input type="hidden" name="vista_id" value="{{ $vistaActiva->id }}">
                @endif

                <div class="lw-toolbar lw-toolbar-clientes">
                    <div class="lw-toolbar-vista">
                        <select id="lw-vista-select" class="form-control form-control-sm lw-vista-select"
                                data-base-url="{{ route('cliente') }}"
                                title="Vistas guardadas"
                                @if (! $workbenchListo) disabled @endif>
                            <option value="">Vista estándar</option>
                            @foreach ($vistasListado as $vista)
                                <option value="{{ $vista->id }}" @if ($vistaActiva && (int) $vistaActiva->id === (int) $vista->id) selected @endif>
                                    {{ $vista->nombre }}
                                    @if ($vista->es_default)
                                        ★
                                    @endif
                                    @if ($vista->compartida)
                                        (compartida)
                                    @endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="lw-toolbar-main">
                        <div class="lw-toolbar-acciones">
                        <button type="button" class="btn btn-sm btn-primary" data-toggle="modal" data-target="#modal-lw-grilla"
                                @if (! $workbenchListo) disabled title="Requiere migración" @endif>
                            <i class="fa fa-th"></i> Diseñar vista
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-info collapsed" data-toggle="collapse" data-target="#lw-qbe-panel" aria-expanded="false" aria-controls="lw-qbe-panel">
                            <i class="fa fa-filter"></i> QBE
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-info collapsed" data-toggle="collapse" data-target="#lw-analisis-panel" aria-expanded="false" title="Gráfico">
                            <i class="fa fa-bar-chart"></i> Visual
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-toggle="modal" data-target="#modal-lw-etiquetas"
                                @if (! $workbenchListo) disabled title="Requiere migración" @endif>
                            <i class="fa fa-font"></i> Defaults instalación
                        </button>
                        </div>
                    <div class="lw-toolbar-right lw-toolbar-busqueda">
                        @if ($esBierzo)
                            <input type="text" name="filtro_codigo" id="filtro_codigo"
                                   class="form-control form-control-sm"
                                   style="width:110px;"
                                   value="{{ $filtroCodigo }}"
                                   placeholder="Código"
                                   autocomplete="off"
                                   title="Filtrar por código de cliente">
                        @endif
                        <input type="text" name="filtro_nombre" id="filtro_nombre"
                               class="form-control form-control-sm"
                               style="width:220px;"
                               value="{{ $filtroNombre }}"
                               placeholder="Nombre empieza con… (F1)"
                               autocomplete="off"
                               title="Consulta Anita: filtra el listado por nombre que empieza con lo tipeado. F1 enfoca este campo."
                               @if ($filtroNombre !== '') autofocus @endif>
                        <input type="search" id="lw-search-rapida" class="form-control form-control-sm lw-search-rapida"
                               value="{{ ($filtros['modo'] ?? '') !== 'qbe' ? ($filtros['valor'] ?? '') : '' }}"
                               placeholder="Búsqueda rápida (Enter)…"
                               autocomplete="off">
                        <button type="button" id="btn-lw-buscar-rapida" class="btn btn-sm btn-primary">
                            <i class="fa fa-search"></i>
                        </button>
                        {{-- Contenedor fijo: el fetch de consulta Anita reemplaza este HTML sin tocar el input. --}}
                        <span id="lw-acciones-filtro-dinamicas" class="d-inline-flex flex-wrap align-items-center" style="gap:.4rem;">
                            @if ($tieneQbe || (($filtros['valor'] ?? '') !== '') || $filtroCodigo !== '' || $filtroNombre !== '')
                                <a href="{{ $limpiarUrl }}" id="btn-lw-limpiar-filtros" class="btn btn-sm btn-outline-warning">
                                    <i class="fa fa-eraser"></i> Limpiar filtros
                                </a>
                            @endif
                            @if (($ordenActualThead ?? []) !== [])
                                <a href="{{ $urlQuitarOrden }}" class="btn btn-sm btn-outline-secondary" title="Vuelve al orden de instalación y lo saca de la vista">
                                    <i class="fa fa-undo"></i> Orden estándar
                                </a>
                            @endif
                        </span>

                    </div>
                    </div>
                    <div class="lw-toolbar-export">
                        @include('includes.exportar-tabla-queryparams', [
                            'ruta' => 'lista_cliente',
                            'queryparams' => $filtrosQuery ?? [],
                            'variant' => 'compact',
                        ])
                    </div>
                </div>

                @include('ventas.cliente.partials.workbench_qbe')
                @php
                    $ejesVisual = \App\Support\Ventas\ClienteListadoFiltros::camposOrdenables();
                    $medidasVisual = \App\Support\Listado\ListadoVisualSupport::medidasDisponibles($ejesVisual);
                    $lienzoVisual = true;
                @endphp
                @include('includes.listado.workbench_visual')

                @if ($tieneQbe || $filtroCodigo !== '' || $filtroNombre !== '' || (($filtros['valor'] ?? '') !== ''))
                    <div class="lw-chips" id="lw-chips-cliente">
                        @if ($filtroCodigo !== '')
                            <span class="lw-chip"><strong>Código</strong> {{ $filtroCodigo }}</span>
                        @endif
                        @if ($filtroNombre !== '')
                            <span class="lw-chip"><strong>Nombre empieza</strong> {{ $filtroNombre }}</span>
                        @endif
                        @if (($filtros['modo'] ?? '') === 'qbe')
                            @php
                                $qbeChip = \App\Support\Listado\ListadoQbeSupport::paraUi($filtros['qbe'] ?? []);
                            @endphp
                            @foreach ($qbeChip['grupos'] as $gi => $grupo)
                                @if ($gi > 0)
                                    <span class="lw-chip lw-chip-logic">{{ ($qbeChip['entre_grupos'] ?? 'and') === 'or' ? 'O' : 'Y' }}</span>
                                @endif
                                @if (! empty($grupo['not']))
                                    <span class="lw-chip lw-chip-logic">NOT</span>
                                @endif
                                <span class="lw-chip lw-chip-logic">{{ ($grupo['logic'] ?? 'and') === 'or' ? 'Alguno' : 'Todos' }}</span>
                                @foreach (($grupo['criterios'] ?? []) as $c)
                                    @if (($c['op'] ?? '') === 'vacio' || ($c['op'] ?? '') === 'entre' || trim((string) ($c['valor'] ?? '')) !== '')
                                        <span class="lw-chip">
                                            <strong>{{ $etiquetasColumnas[$c['campo'] ?? ''] ?? ($c['campo'] ?? '') }}</strong>
                                            {{ $c['op'] ?? 'contiene' }}
                                            @if (($c['op'] ?? '') === 'entre')
                                                «{{ $c['valor'] ?? '' }}»…«{{ $c['valor_hasta'] ?? '' }}»
                                            @elseif (($c['op'] ?? '') !== 'vacio')
                                                «{{ $c['valor'] ?? '' }}»
                                            @endif
                                        </span>
                                    @endif
                                @endforeach
                            @endforeach
                        @elseif (($filtros['valor'] ?? '') !== '')
                            <span class="lw-chip">
                                <strong>Texto</strong> {{ $filtros['valor'] }}
                            </span>
                        @endif
                        @php
                            $ordenChips = \App\Support\Listado\ListadoOrdenamientoSupport::normalizar(
                                $filtros['orden'] ?? [],
                                ClienteListadoFiltros::camposOrdenables()
                            );
                        @endphp
                        @foreach ($ordenChips as $oc)
                            <span class="lw-chip">
                                <i class="fa fa-sort"></i>
                                <strong>{{ $etiquetasColumnas[$oc['campo']] ?? $oc['campo'] }}</strong>
                                {{ $oc['dir'] === 'desc' ? '↓' : '↑' }}
                            </span>
                        @endforeach
                        @php
                            $agruparChips = \App\Support\Listado\ListadoAgrupacionSupport::normalizar(
                                $filtros['agrupar'] ?? [],
                                ClienteListadoFiltros::camposOrdenables()
                            );
                        @endphp
                        @foreach ($agruparChips as $ac)
                            <span class="lw-chip">
                                <i class="fa fa-object-group"></i>
                                <strong>{{ $etiquetasColumnas[$ac] ?? $ac }}</strong>
                            </span>
                        @endforeach
                    </div>
                @endif
            </form>
            @include('includes.listado.workbench_grafico', [
                'recursoVisual' => \App\Support\Ventas\ClienteListadoColumnas::RECURSO,
                'rutaListadoVisual' => 'cliente',
            ])

            @php
                use App\Support\Listado\ListadoGrillaConfigSupport as LwGrilla;
                $layoutPorKey = [];
                foreach (($grillaLayout ?? []) as $filaLayout) {
                    $layoutPorKey[$filaLayout['key']] = $filaLayout;
                }
                $layoutPantalla = LwGrilla::escalarAnchosParaPantalla($grillaLayout ?? []);
                $layoutPantallaPorKey = [];
                foreach ($layoutPantalla as $filaP) {
                    $layoutPantallaPorKey[$filaP['key']] = $filaP;
                }
                $sumaAnchosPantalla = max(1, LwGrilla::sumaAnchosVisibles($layoutPantalla));
                $usaScrollHorizontal = LwGrilla::debeUsarScrollHorizontal($grillaLayout ?? []);
                $anchoAcciones = LwGrilla::ANCHO_COL_ACCIONES;
                $pctDatosDisponible = $usaScrollHorizontal
                    ? 100.0
                    : round(100 * $sumaAnchosPantalla / ($sumaAnchosPantalla + $anchoAcciones), 2);
                $camposOrdenablesThead = ClienteListadoFiltros::camposOrdenables();
                $ordenActualThead = \App\Support\Listado\ListadoOrdenamientoSupport::normalizar(
                    $filtros['orden'] ?? [],
                    $camposOrdenablesThead
                );
            @endphp
            <div class="px-3 pt-2">
                @include('includes.listado.workbench_cortes', ['cortes' => $cortes ?? []])
            </div>
            <div class="tabla-ancha-grilla" data-tabla-ancha>
                <div class="tabla-ancha-scroll-top" hidden>
                    <div class="tabla-ancha-scroll-top-inner"></div>
                </div>
                <div class="tabla-ancha-wrap card-body p-0 lw-table-wrap {{ $usaScrollHorizontal ? 'table-responsive lw-table-scroll' : 'lw-table-fit' }}">
                    <table class="tabla-ancha table table-striped table-bordered table-hover mb-0 lw-tabla-grilla" id="tabla-paginada">
                    <thead style="background:#85C1E9;color:#17202A;">
                        <tr>
                            @foreach ($columnasVisibles as $key)
                                @php
                                    $cfg = $layoutPorKey[$key] ?? null;
                                    $cfgPantalla = $layoutPantallaPorKey[$key] ?? $cfg;
                                    $alinea = $cfg['alinea'] ?? 'izquierda';
                                    $ancho = (int) ($cfgPantalla['ancho'] ?? 100);
                                    $minLegible = LwGrilla::anchoMinimoLegible(
                                        $key,
                                        $catalogoColumnas[$key] ?? [],
                                        $etiquetasColumnas[$key] ?? ($catalogoColumnas[$key]['label'] ?? $key)
                                    );
                                    $cls = LwGrilla::claseAlineacion($alinea);
                                    $tituloCol = $etiquetasColumnas[$key] ?? ($catalogoColumnas[$key]['label'] ?? $key);
                                    if ($usaScrollHorizontal) {
                                        $styleCol = 'width:'.$ancho.'px;min-width:'.$minLegible.'px;';
                                    } else {
                                        // Fit: sin min-width (la suma de pisos empujaba Acciones fuera del viewport).
                                        $pct = round(($ancho / $sumaAnchosPantalla) * $pctDatosDisponible, 2);
                                        $styleCol = 'width:'.$pct.'%;min-width:0;';
                                    }
                                    $esOrdenable = isset($camposOrdenablesThead[$key]);
                                    $dirCol = \App\Support\Listado\ListadoOrdenamientoSupport::direccionDeCampo($ordenActualThead, $key);
                                    $idxCol = \App\Support\Listado\ListadoOrdenamientoSupport::indiceDeCampo($ordenActualThead, $key);
                                    $qsSort = $filtrosQuery ?? [];
                                    unset($qsSort['sort']);
                                    if ($esOrdenable) {
                                        $ordenToggle = \App\Support\Listado\ListadoOrdenamientoSupport::togglePrimario(
                                            $ordenActualThead,
                                            $key,
                                            $camposOrdenablesThead
                                        );
                                        $qsSort = array_merge(
                                            $qsSort,
                                            \App\Support\Listado\ListadoOrdenamientoSupport::paraQueryString($ordenToggle)
                                        );
                                    }
                                @endphp
                                <th class="{{ $cls }} lw-col lw-th-drag {{ $esOrdenable ? 'lw-col-sortable' : '' }} {{ $dirCol ? 'lw-col-sorted' : '' }}"
                                    style="{{ $styleCol }}"
                                    title="{{ $tituloCol }} — arrastrá para mover · × para ocultar (con confirmación){{ $esOrdenable ? ' · clic para ordenar filas' : '' }}"
                                    data-col-key="{{ $key }}"
                                    draggable="true">
                                    <span class="lw-th-drag-handle" title="Arrastrar columna" aria-hidden="true"><i class="fa fa-grip-vertical"></i></span>
                                    @if ($esOrdenable)
                                        <a href="{{ route('cliente', $qsSort) }}" class="lw-sort-link" draggable="false">
                                            <span class="lw-th-label">{{ $tituloCol }}</span>
                                            @if ($dirCol === 'asc')
                                                <i class="fa fa-sort-up lw-sort-icon"></i>
                                            @elseif ($dirCol === 'desc')
                                                <i class="fa fa-sort-down lw-sort-icon"></i>
                                            @else
                                                <i class="fa fa-sort lw-sort-icon lw-sort-muted"></i>
                                            @endif
                                            @if ($idxCol !== null && count($ordenActualThead) > 1)
                                                <sup class="lw-sort-prio">{{ $idxCol + 1 }}</sup>
                                            @endif
                                        </a>
                                    @else
                                        <span class="lw-th-titulo">{{ $tituloCol }}</span>
                                    @endif
                                    <button type="button" class="lw-th-hide" title="Ocultar columna (pide confirmación)" aria-label="Ocultar columna" draggable="false">
                                        <i class="fa fa-times" aria-hidden="true"></i>
                                    </button>
                                </th>
                            @endforeach
                            <th class="lw-col-acciones" data-orderable="false"
                                style="width:{{ $anchoAcciones }}px;min-width:{{ $anchoAcciones }}px;max-width:{{ $anchoAcciones }}px;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php
                            $agruparActivo = \App\Support\Listado\ListadoAgrupacionSupport::normalizar(
                                $filtros['agrupar'] ?? [],
                                $camposOrdenablesThead
                            );
                            $filasVista = \App\Support\Listado\ListadoAgrupacionSupport::segmentar(
                                $clientes,
                                $agruparActivo,
                                static fn ($row, string $campo): string => ClienteListadoColumnas::valorCelda($row, $campo),
                                $etiquetasColumnas,
                                ! empty($cortes['por_clave']) ? $cortes['por_clave'] : null
                            );
                            $colspanGrilla = count($columnasVisibles) + 1;
                        @endphp
                        @forelse ($filasVista as $filaVista)
                            @if (($filaVista['type'] ?? '') === 'header')
                                <tr class="lw-group-header lw-group-nivel-{{ (int) ($filaVista['nivel'] ?? 0) }}">
                                    <td colspan="{{ $colspanGrilla }}">
                                        <i class="fa fa-folder-open-o"></i>
                                        <strong>{{ $filaVista['label'] }}:</strong>
                                        {{ $filaVista['valor'] }}
                                        <span class="lw-group-count" title="{{ ! empty($filaVista['count_universo']) ? 'Universo filtrado' : 'Página visible' }}">
                                            {{ number_format((int) ($filaVista['count'] ?? 0), 0, ',', '.') }}
                                        </span>
                                    </td>
                                </tr>
                            @else
                                @php $data = $filaVista['row']; @endphp
                                <tr @if ($data->estado == '1') class="table-danger" @elseif ($data->estado == 'R') class="table-warning" @endif>
                                    @foreach ($columnasVisibles as $key)
                                        @include('ventas.cliente.partials.workbench_celda', [
                                            'key' => $key,
                                            'data' => $data,
                                            'cfg' => $layoutPorKey[$key] ?? null,
                                        ])
                                    @endforeach
                                    <td class="lw-col-acciones text-nowrap"
                                        style="width:{{ $anchoAcciones }}px;min-width:{{ $anchoAcciones }}px;max-width:{{ $anchoAcciones }}px;">
                                        <div class="lw-acciones-inner">
                                            @if (can('editar-clientes', false))
                                                <a href="{{ route('editar_cliente', ['id' => $data->id] + $retornoListadoQuery) }}" class="btn-accion-tabla tooltipsC" title="Editar este registro">
                                                    <i class="fa fa-edit"></i>
                                                </a>
                                            @endif
                                            @if (can('listar-cuentacorriente-cliente', false))
                                                <a href="{{ route('listar_cuentacorriente_cliente', array_merge(['id' => $data->id], $retornoCc !== '' ? ['retorno' => $retornoCc] : [])) }}" class="btn-accion-tabla tooltipsC" title="Cuenta Corriente">
                                                    <i class="fa fa-folder-open"></i>
                                                </a>
                                            @endif
                                            @if ($puedeImprimirEtiquetaCliente)
                                                <button type="button"
                                                    class="btn-accion-tabla btn-imprimir-etiqueta-cliente-bierzo tooltipsC"
                                                    title="Imprimir etiqueta Zebra"
                                                    data-cliente-id="{{ $data->id }}"
                                                    data-cliente-codigo="{{ $data->codigo }}"
                                                    data-cliente-nombre="{{ $data->nombre }}"
                                                    data-fuerza-villa="{{ \App\Support\Ventas\ClienteEtiquetaBierzoSupport::fuerzaVillaBierzoSolo($data) ? '1' : '0' }}"
                                                    data-max-cantidad="{{ \App\Support\Ventas\ClienteEtiquetaBierzoSupport::MAX_ETIQUETAS }}">
                                                    <i class="fa fa-barcode"></i>
                                                </button>
                                            @endif
                                            @if (can('borrar-clientes', false))
                                                <form action="{{ route('eliminar_cliente', ['id' => $data->id]) }}" class="d-inline-flex form-eliminar mb-0" method="POST">
                                                    @csrf @method('delete')
                                                    <button type="submit" class="btn-accion-tabla eliminar tooltipsC" title="Eliminar este registro">
                                                        <i class="fa fa-times-circle text-danger"></i>
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endif
                        @empty
                            <tr>
                                <td colspan="{{ count($columnasVisibles) + 1 }}">
                                    <div class="lw-empty">
                                        <div><i class="fa fa-search"></i></div>
                                        <div>Sin resultados con esos criterios.</div>
                                        <div class="small mt-1">Probá ampliar el QBE o usar la búsqueda rápida.</div>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                @if ($agruparActivo !== [])
                    <div class="lw-group-note">
                        @if (! empty($cortes['activo']))
                            Conteos de cabecera = universo del filtro (Pack C).
                            @if (! empty($cortes['truncado']))
                                Panel de cortes truncado a {{ \App\Support\Listado\ListadoCortesSupport::MAX_FILAS }} filas.
                            @endif
                        @else
                            Conteo de grupos sobre la página visible.
                        @endif
                    </div>
                @endif
                </div>
            </div>
        </div>
    </div>
</div>
<div id="cliente-listado-paginacion">
    {{ $clientes->appends($filtrosQuery ?? [])->links() }}
</div>
{{-- Reordenar/ocultar columnas en thead; agregar = Diseñar vista. --}}
@include('includes.listado.workbench_columnas_dnd', [
    'rutaGuardarColumnasDnd' => 'guardar_columnas_listado_cliente',
    'paraQueryStringDnd' => [\App\Support\Ventas\ClienteListadoFiltros::class, 'paraQueryString'],
    'filtrosDnd' => $filtros ?? [],
])
@include('ventas.cliente.partials.workbench_modales')
@if ($puedeImprimirEtiquetaCliente)
    @include('includes.ventas.modal_etiqueta_cliente_bierzo')
    @include('includes.proceso_overlay_aviso', [
        'overlayId' => 'cliente-etiqueta-imprimiendo-overlay',
        'tituloId' => 'cliente-etiqueta-imprimiendo-titulo',
        'subtituloId' => 'cliente-etiqueta-imprimiendo-subtitulo',
        'titulo' => 'Imprimiendo etiqueta…',
        'subtitulo' => 'Se está enviando la etiqueta a la impresora Zebra. No cierre la página.',
    ])
@endif
@endsection
