@php
    use App\Support\Compras\OrdencompraEstados;
    use App\Support\Compras\OrdencompraListadoFiltros;
    use App\Support\Compras\OrdencompraUiConfigSupport;
    use App\Support\Configuracion\EntornoEmpresaSupport;

    $esCrown = EntornoEmpresaSupport::esCrown();
    $empresaScope = $filtros['empresa_scope'] ?? 'una';
    $empresaActual = (int) ($filtros['empresa_id'] ?? 0);
    $salaScope = $filtros['sala_scope'] ?? 'todas';
    $salaActual = (int) ($filtros['sala_id'] ?? 0);
    $presupuestoActivo = (string) ($filtros['presupuesto'] ?? '');
    $cambioPrecioActivo = (string) ($filtros['cambio_precio'] ?? '');
    $cambioCantidadActivo = (string) ($filtros['cambio_cantidad'] ?? '');
    $cambioItemsActivo = (string) ($filtros['cambio_items'] ?? '');
    $cambioCondicionesActivo = (string) ($filtros['cambio_condiciones'] ?? '');
    $estadoActivo = OrdencompraListadoFiltros::normalizarEstadoExterno($filtros['estado'] ?? '');
    $porEstado = $resumen['por_estado'] ?? [];
    $pedirPresupuesto = OrdencompraUiConfigSupport::pedirPartidaCapex();
    $baseQ = $filtrosQuery ?? [];
    $rutaIndex = $rutaIndex ?? 'consultar_ordencompra';

    $urlCon = function (array $cambios) use ($baseQ, $rutaIndex) {
        $q = $baseQ;
        unset($q['page']);
        foreach ($cambios as $clave => $valor) {
            unset($q[$clave]);
            if ($valor !== null && $valor !== '') {
                $q[$clave] = $valor;
            }
        }

        return route($rutaIndex, $q);
    };

    $urlEmpresa = function ($id) use ($urlCon) {
        return $id === 'todas'
            ? $urlCon(['empresa_id' => null, 'empresa_todas' => 1])
            : $urlCon(['empresa_todas' => null, 'empresa_id' => $id]);
    };

    $urlSala = function ($id) use ($urlCon) {
        return $id === 'todas'
            ? $urlCon(['sala_id' => null, 'sala_todas' => 1])
            : $urlCon(['sala_todas' => null, 'sala_id' => $id]);
    };

    $mostrarEmpresas = \App\Support\Configuracion\EmpresaFiltroExternoSupport::mostrarChips();
    $mostrarSalas = $esCrown && ($sala_query ?? collect())->count() > 0;
    $mostrarExport = ! empty($exportRuta);
    $mostrarEstadoOc = $mostrarEstadoOc ?? true;
    $mostrarNovedadesOc = $mostrarNovedadesOc ?? true;

    $segmentos = [
        '' => 'Todas',
        OrdencompraEstados::PENDIENTE => 'Pendientes',
        OrdencompraEstados::APROBADA => 'Aprobadas',
        OrdencompraEstados::CUMPLIDA => 'Cumplidas',
        OrdencompraEstados::SUSPENDIDA => 'Suspendidas',
        OrdencompraEstados::CERRADA => 'Cerradas',
    ];
    $novedades = [
        'cambio_precio' => ['activo' => $cambioPrecioActivo, 'label' => 'Precio', 'title' => 'Órdenes con precio modificado'],
        'cambio_cantidad' => ['activo' => $cambioCantidadActivo, 'label' => 'Cantidad', 'title' => 'Órdenes con cantidad modificada después del alta'],
        'cambio_items' => ['activo' => $cambioItemsActivo, 'label' => 'Ítems', 'title' => 'Órdenes con ítems agregados, quitados o reemplazados'],
        'cambio_condiciones' => ['activo' => $cambioCondicionesActivo, 'label' => 'Condiciones', 'title' => 'Órdenes con proveedor, pago, descuento o anticipo modificado'],
    ];
@endphp
<div class="oc-empresas oc-filtros-chips card-body">
    <div class="oc-filtros-fila">
        @if ($mostrarEstadoOc)
        <div class="oc-seg oc-seg-compact" role="group" aria-label="Filtro por estado">
            @foreach ($segmentos as $clave => $label)
                @php
                    $conteo = $clave === '' ? ($resumen['total'] ?? null) : ($porEstado[$clave] ?? 0);
                @endphp
                <a href="{{ $urlCon(['estado' => $clave]) }}"
                   class="{{ $estadoActivo === $clave ? 'oc-activo' : '' }}"
                   title="{{ $clave === '' ? 'Ver todas las órdenes' : 'Filtrar por '.$label }}">
                    {{ $label }}
                    @if ($conteo !== null)
                        <span class="oc-conteo">{{ number_format((int) $conteo, 0, ',', '.') }}</span>
                    @endif
                </a>
            @endforeach
        </div>
        @endif

        @if ($mostrarSalas)
        <div class="oc-seg oc-seg-compact" role="group" aria-label="Filtro de sala">
            @foreach ($sala_query as $sala)
                <a href="{{ $urlSala($sala->id) }}"
                   class="{{ ($salaScope !== 'todas' && $salaActual === (int) $sala->id) ? 'oc-activo' : '' }}">
                    {{ $sala->codigo }}
                </a>
            @endforeach
            <a href="{{ $urlSala('todas') }}" class="{{ $salaScope === 'todas' ? 'oc-activo' : '' }}">Salas</a>
        </div>
        @endif

        @if ($mostrarEmpresas)
        <div class="oc-seg oc-seg-compact" role="group" aria-label="Filtro de empresa">
            @foreach ($empresa_query as $emp)
                <a href="{{ $urlEmpresa($emp->id) }}"
                   class="{{ ($empresaScope !== 'todas' && $empresaActual === (int) $emp->id) ? 'oc-activo' : '' }}">
                    {{ $emp->nombre }}
                </a>
            @endforeach
            <a href="{{ $urlEmpresa('todas') }}" class="{{ $empresaScope === 'todas' ? 'oc-activo' : '' }}">Empresas</a>
        </div>
        @endif

        @if ($pedirPresupuesto)
        <div class="oc-seg oc-seg-compact" role="group" aria-label="Filtro de partida de presupuesto">
            <a href="{{ $urlCon(['presupuesto' => null]) }}" class="{{ $presupuestoActivo === '' ? 'oc-activo' : '' }}">Presup.</a>
            <a href="{{ $urlCon(['presupuesto' => 'con']) }}" class="{{ $presupuestoActivo === 'con' ? 'oc-activo' : '' }}">Con partida</a>
            <a href="{{ $urlCon(['presupuesto' => 'sin']) }}" class="{{ $presupuestoActivo === 'sin' ? 'oc-activo' : '' }}">Sin partida</a>
        </div>
        @endif

        @if ($mostrarNovedadesOc)
        <div class="oc-seg oc-seg-compact" role="group" aria-label="Filtro de novedades">
            @foreach ($novedades as $clave => $chip)
                @php $prendido = $chip['activo'] === '1'; @endphp
                <a href="{{ $urlCon([$clave => $prendido ? null : '1']) }}"
                   class="{{ $prendido ? 'oc-activo oc-novedad' : '' }}"
                   title="{{ $chip['title'] }}">
                    {{ $chip['label'] }}
                </a>
            @endforeach
        </div>
        @endif

        @if ($mostrarExport)
        <div class="oc-empresas-export">
            @include('includes.exportar-tabla-queryparams', [
                'ruta' => $exportRuta,
                'queryparams' => $exportQueryparams ?? $filtrosQuery ?? [],
                'variant' => 'compact',
            ])
        </div>
        @endif
    </div>
</div>
