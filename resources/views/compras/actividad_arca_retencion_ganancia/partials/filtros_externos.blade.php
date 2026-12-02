@php
    use App\Models\Compras\Actividad_Arca_Retencion_Ganancia;
    use App\Support\Compras\ActividadArcaRetencionGananciaListadoColumnas;
    use App\Support\Compras\ActividadArcaRetencionGananciaListadoFiltros;

    $tipoActual = (string) ($filtros['tipo_persona'] ?? '');
    $retieneActual = (string) ($filtros['retiene'] ?? '');
    $accionActual = (string) ($filtros['accion'] ?? '');
    $activoActual = (string) ($filtros['activo'] ?? ActividadArcaRetencionGananciaListadoFiltros::ACTIVO_DEFAULT);
    $baseQ = $filtrosQuery ?? [];
    unset($baseQ['page']);

    // Un chip pasa a valor ('' = todos): saca su clave de la query y la vuelve a poner si hace falta.
    $urlChip = function (string $param, string $valor) use ($baseQ) {
        $q = $baseQ;
        unset($q[$param]);
        if ($valor !== '') {
            $q[$param] = $valor;
        }

        return route('actividad_arca_retencion_ganancia', $q);
    };
    $urlActivo = function (string $valor) use ($baseQ) {
        $q = $baseQ;
        unset($q['filtro_activo']);
        if ($valor === '') {
            $q['filtro_activo'] = 'TODOS';
        } elseif ($valor !== ActividadArcaRetencionGananciaListadoFiltros::ACTIVO_DEFAULT) {
            $q['filtro_activo'] = $valor;
        }

        return route('actividad_arca_retencion_ganancia', $q);
    };
@endphp
<div class="card-body py-2 border-bottom bg-white">
    <div class="d-flex flex-wrap align-items-center">
        <div class="mr-4 mb-1">
            <span class="text-muted small mr-2"><i class="fa fa-user"></i> Tipo persona:</span>
            <div class="btn-group btn-group-sm" role="group" aria-label="Filtro de tipo de persona">
                <a href="{{ $urlChip('filtro_tipo_persona', '') }}" class="btn {{ $tipoActual === '' ? 'btn-primary' : 'btn-outline-primary' }}">Todos</a>
                @foreach (ActividadArcaRetencionGananciaListadoColumnas::TIPOS_PERSONA as $cod => $nombre)
                    <a href="{{ $urlChip('filtro_tipo_persona', $cod) }}" class="btn {{ $tipoActual === $cod ? 'btn-info' : 'btn-outline-info' }}">{{ $nombre }}</a>
                @endforeach
            </div>
        </div>
        <div class="mr-4 mb-1">
            <span class="text-muted small mr-2"><i class="fa fa-percent"></i> Retiene:</span>
            <div class="btn-group btn-group-sm" role="group" aria-label="Filtro de retiene">
                <a href="{{ $urlChip('filtro_retiene', '') }}" class="btn {{ $retieneActual === '' ? 'btn-primary' : 'btn-outline-primary' }}">Todos</a>
                @foreach (ActividadArcaRetencionGananciaListadoColumnas::RETIENE as $cod => $nombre)
                    <a href="{{ $urlChip('filtro_retiene', $cod) }}" class="btn {{ $retieneActual === $cod ? 'btn-info' : 'btn-outline-info' }}">{{ $nombre }}</a>
                @endforeach
            </div>
        </div>
        <div class="mr-4 mb-1">
            <span class="text-muted small mr-2"><i class="fa fa-bolt"></i> Acción:</span>
            <div class="btn-group btn-group-sm" role="group" aria-label="Filtro de acción">
                <a href="{{ $urlChip('filtro_accion', '') }}" class="btn {{ $accionActual === '' ? 'btn-primary' : 'btn-outline-primary' }}">Todos</a>
                <a href="{{ $urlChip('filtro_accion', Actividad_Arca_Retencion_Ganancia::ACCION_NORMAL) }}"
                   class="btn {{ $accionActual === Actividad_Arca_Retencion_Ganancia::ACCION_NORMAL ? 'btn-info' : 'btn-outline-info' }}">Normal</a>
                <a href="{{ $urlChip('filtro_accion', Actividad_Arca_Retencion_Ganancia::ACCION_ALTA_PENDIENTE) }}"
                   class="btn {{ $accionActual === Actividad_Arca_Retencion_Ganancia::ACCION_ALTA_PENDIENTE ? 'btn-warning' : 'btn-outline-warning' }}">Alta pendiente</a>
            </div>
        </div>
        <div class="mr-4 mb-1">
            <span class="text-muted small mr-2"><i class="fa fa-filter"></i> Estado:</span>
            <div class="btn-group btn-group-sm" role="group" aria-label="Filtro de activo">
                <a href="{{ $urlActivo('1') }}" class="btn {{ $activoActual === '1' ? 'btn-success' : 'btn-outline-success' }}">Activos</a>
                <a href="{{ $urlActivo('0') }}" class="btn {{ $activoActual === '0' ? 'btn-danger' : 'btn-outline-danger' }}">Inactivos</a>
                <a href="{{ $urlActivo('') }}" class="btn {{ $activoActual === '' ? 'btn-primary' : 'btn-outline-primary' }}">Todos</a>
            </div>
        </div>
        <div class="mb-1 ml-auto">
            @include('includes.exportar-tabla-queryparams', [
                'ruta' => 'lista_actividad_arca_retencion_ganancia',
                'queryparams' => $filtrosQuery ?? [],
                'variant' => 'compact',
            ])
        </div>
    </div>
</div>
