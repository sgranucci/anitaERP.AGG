@extends("theme.$theme.layout")
@section('titulo')
    Organización semanal
@endsection
@section('scripts')
<link rel="stylesheet" href="{{ asset('assets/css/tabla-ancha-reporte.css') }}?v={{ @filemtime(public_path('assets/css/tabla-ancha-reporte.css')) ?: time() }}">
<link rel="stylesheet" href="{{ asset('assets/css/plan-produccion.css') }}?v={{ @filemtime(public_path('assets/css/plan-produccion.css')) ?: time() }}">
<script src="{{ asset('assets/pages/scripts/admin/tabla-ancha-reporte.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/admin/tabla-ancha-reporte.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/produccion/planificacion/grilla.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/produccion/planificacion/grilla.js')) ?: time() }}"></script>
@endsection
@section('contenido')
@php
    $fmt = function ($n) {
        if ($n === null) {
            return '';
        }
        $texto = rtrim(rtrim(number_format((float) $n, 3, ',', ''), '0'), ',');

        return $texto;
    };
    $fmtPeso = function ($n) {
        return $n === null ? '' : number_format((float) $n, 2, ',', '');
    };
    $columnasHoja = 9 + count($fechas);
    $bloqueActual = null;
    $filasCatalogo = $catalogo->values();
    $clavesHoja = $filasCatalogo->map(fn ($fila) => \App\Support\Produccion\PlanProduccionGrupoSupport::claveDeFila($fila->sku, $fila->nombre))->all();
    $spanCarros = \App\Support\Produccion\PlanProduccionGrupoSupport::spans($clavesHoja, 'carros');
    $spanAdel = \App\Support\Produccion\PlanProduccionGrupoSupport::spans($clavesHoja, 'adelantados');
    $spanUnid = \App\Support\Produccion\PlanProduccionGrupoSupport::spans($clavesHoja, 'unidades');
@endphp
<div class="card card-info">
    <div class="card-header">
        <h3 class="card-title">Organización {{ $semana->fecha_desde->format('d/m/Y') }} al {{ $semana->fecha_hasta->format('d/m/Y') }}</h3>
        <div class="card-tools">
            <a href="{{ route('plan_produccion') }}" class="btn btn-outline-info btn-sm"><i class="fa fa-reply-all"></i> Semanas</a>
            <a href="{{ route('plan_produccion_propuesta', $semana->id) }}" class="btn btn-outline-info btn-sm">Propuesta diaria</a>
            <a href="{{ route('plan_produccion_secos', $semana->id) }}" class="btn btn-outline-info btn-sm">Producción y venta de secos</a>
            <a href="{{ route('plan_produccion_pdf', ['id' => $semana->id, 'hoja' => 'organizacion']) }}" class="btn btn-outline-secondary btn-sm">PDF</a>
        </div>
    </div>
    <div class="card-body">
        @include('includes.mensaje')
        @if ($semana->aviso_anita)
            <div class="alert alert-warning py-2">{{ $semana->aviso_anita }}</div>
        @endif
        <div class="pp-hoja-titulo">
            <strong>PLANILLA DE ORGANIZACIÓN DE LA PRODUCCIÓN - SEMANAL</strong>
            <span>{{ $semana->fecha_desde->format('d/m') }} al {{ $semana->fecha_hasta->format('d/m') }}</span>
        </div>
        <p class="mb-2 text-muted">Venta en rojo, stock y actual en azul. El número del día abre el cálculo cuando el producto lo tiene; doble clic sobre el día.</p>
        @if ($puedeEditar)
            <form method="post" action="{{ route('actualizar_anita_plan_produccion', $semana->id) }}" class="d-inline">
                @csrf
                <button class="btn btn-outline-primary btn-sm" type="submit">Actualizar venta</button>
            </form>
            <form method="post" action="{{ route('actualizar_anita_plan_produccion', $semana->id) }}" class="d-inline" onsubmit="return confirm('Esto reemplaza las ventas corregidas a mano. ¿Seguir?');">
                @csrf
                <input type="hidden" name="pisar" value="1">
                <button class="btn btn-outline-secondary btn-sm" type="submit">Volver al sugerido</button>
            </form>
        @endif
        <form method="post" action="{{ route('guardar_plan_produccion_organizacion', $semana->id) }}" data-enter-campos="1" data-pp-grilla="1" id="form-org">
            @csrf
            <div class="form-row mt-2 mb-2">
                <div class="col-md-6">
                    <label class="control-label">Observación</label>
                    <input type="text" name="observacion" class="form-control form-control-sm" value="{{ $semana->observacion }}" @if (! $puedeEditar) readonly @endif>
                </div>
                <div class="col-md-6">
                    <label class="control-label d-block">Feriados</label>
                    <span class="text-muted">Salen de @if (can('listar-feriado', false))<a href="{{ route('feriado') }}" target="_blank" rel="noopener">Configuración → Feriados</a>@else Configuración → Feriados @endif.
                        @php $feriadosSemana = array_values(array_intersect($fechas, $feriados)); @endphp
                        @if ($feriadosSemana === [])
                            Esta semana no hay feriados cargados.
                        @else
                            {{ collect($feriadosSemana)->map(fn ($f) => \Carbon\Carbon::parse($f)->format('d/m').(! empty($feriadoNombres[$f]) ? ' '.$feriadoNombres[$f] : ''))->implode(' · ') }}
                        @endif
                    </span>
                </div>
            </div>
            <div class="tabla-ancha-grilla" data-tabla-ancha>
                <div class="tabla-ancha-scroll-top" hidden><div class="tabla-ancha-scroll-top-inner"></div></div>
                <div class="tabla-ancha-wrap">
                    <table class="table table-sm table-bordered mb-0 tabla-ancha pp-grid pp-org">
                        <colgroup>
                            <col class="pp-c-cod">
                            <col class="pp-c-peso">
                            <col class="pp-c-prod">
                            <col class="pp-c-num">
                            <col class="pp-c-num">
                            <col class="pp-c-adel">
                            <col class="pp-c-unid">
                            <col class="pp-c-carros">
                            @foreach ($fechas as $fecha)
                                <col class="pp-c-dia">
                            @endforeach
                            <col class="pp-c-total">
                        </colgroup>
                        <thead>
                            <tr class="pp-grupos">
                                <th colspan="3">DATOS</th>
                                <th colspan="2">VENTA Y STOCK</th>
                                <th colspan="{{ 3 + count($fechas) + 1 }}">PRODUCCION</th>
                            </tr>
                            <tr>
                                <th rowspan="2">Cod</th>
                                <th rowspan="2">PESO<br>UNIT.</th>
                                <th rowspan="2">PRODUCTOS</th>
                                <th rowspan="2" class="pp-g-venta">VENTA<br>REAL</th>
                                <th rowspan="2" class="pp-g-stock">STOCK REAL<br>FINAL</th>
                                <th rowspan="2" class="pp-g-prod">Carros<br>Adelantados</th>
                                <th colspan="2" class="pp-g-prod">ACTUAL</th>
                                @foreach ($fechas as $i => $fecha)
                                    <th rowspan="2" class="pp-dia pp-g-dia {{ $i === 0 ? 'pp-g-prod' : '' }} {{ in_array($fecha, $feriados, true) ? 'pp-feriado' : '' }}" title="{{ $service->etiquetaDia($fecha, $i) }}{{ ! empty($feriadoNombres[$fecha]) ? ' · '.$feriadoNombres[$fecha] : '' }}">{{ \App\Services\Produccion\PlanProduccionService::DIAS_CORTO[$i] }}<br><span class="pp-dia-fecha">{{ \Carbon\Carbon::parse($fecha)->format('d/m') }}</span></th>
                                @endforeach
                                <th rowspan="2" class="pp-g-total">TOTAL</th>
                            </tr>
                            <tr>
                                <th class="pp-g-prod">unidades</th>
                                <th class="pp-g-prod">carros</th>
                            </tr>
                        </thead>
                        <tbody>
                        @foreach ($filasCatalogo as $iFila => $item)
                            @if (in_array($item->bloque, ['terceros', 'secos'], true) && $bloqueActual !== $item->bloque)
                                @php $bloqueActual = $item->bloque; @endphp
                                <tr class="pp-bloque">
                                    <td colspan="3">{{ $item->bloque === 'terceros' ? 'Producto de Terceros' : 'Secos' }}</td>
                                    <td class="pp-g-venta">VENTA<br>REAL</td>
                                    <td class="pp-g-stock">STOCK REAL<br>FINAL</td>
                                    <td colspan="{{ $columnasHoja - 5 }}"></td>
                                </tr>
                            @endif
                            @php
                                $venta = $mapa[$service->claveCatalogo($item->id, null, 'venta')] ?? null;
                                $stock = $mapa[$service->claveCatalogo($item->id, null, 'stock')] ?? null;
                                $claveFila = \App\Support\Produccion\PlanProduccionGrupoSupport::claveDeFila($item->sku, $item->nombre);
                                $grupoUnid = \App\Support\Produccion\PlanProduccionGrupoSupport::grupoUnidadesDe($claveFila);
                                $unid = $grupoUnid
                                    ? $service->valorGrupo($mapa, $filasCatalogo, $grupoUnid, 'unidades')
                                    : $service->valor($mapa, $service->claveCatalogo($item->id, null, 'unidades'));
                                $grupoCarros = \App\Support\Produccion\PlanProduccionGrupoSupport::grupoCarrosDe($claveFila);
                                $grupoAdel = \App\Support\Produccion\PlanProduccionGrupoSupport::grupoAdelantadosDe($claveFila);
                                $carros = $grupoCarros
                                    ? $service->valorGrupo($mapa, $filasCatalogo, $grupoCarros, 'carros')
                                    : $service->valor($mapa, $service->claveCatalogo($item->id, null, 'carros'));
                                $adelantados = $grupoAdel
                                    ? $service->valorGrupo($mapa, $filasCatalogo, $grupoAdel, 'carros_adelantados')
                                    : $service->valor($mapa, $service->claveCatalogo($item->id, null, 'carros_adelantados'));
                                $sumaDias = 0;
                                $huboDia = false;
                                $esProceso = $item->bloque === 'proceso';
                                $altoCarros = $spanCarros[$iFila] ?? 1;
                                $altoAdel = $spanAdel[$iFila] ?? 1;
                                $altoUnid = $spanUnid[$iFila] ?? 1;
                                $claseAdel = \App\Support\Produccion\PlanProduccionGrupoSupport::claseCelda($altoAdel, $spanAdel[$iFila + 1] ?? null);
                                $claseUnid = \App\Support\Produccion\PlanProduccionGrupoSupport::claseCelda($altoUnid, $spanUnid[$iFila + 1] ?? null);
                                $claseCarros = \App\Support\Produccion\PlanProduccionGrupoSupport::claseCelda($altoCarros, $spanCarros[$iFila + 1] ?? null);
                                if ($altoCarros > 1) {
                                    for ($k = 0; $k < $altoCarros; $k++) {
                                        $otro = $filasCatalogo[$iFila + $k];
                                        foreach ($fechas as $fechaGrupo) {
                                            $vGrupo = $service->valor($mapa, $service->claveCatalogo($otro->id, $fechaGrupo, 'carros_dia'));
                                            $sumaDias += (float) ($vGrupo ?? 0);
                                            $huboDia = $huboDia || $vGrupo !== null;
                                        }
                                    }
                                }
                            @endphp
                            <tr class="{{ $esProceso ? 'pp-proceso' : '' }}">
                                <td>{{ $item->sku ?: 'xxx' }}</td>
                                <td>{{ $fmtPeso($item->kg_unidad) }}</td>
                                <td class="pp-prod">{{ $esProceso ? strtoupper($item->nombre) : $item->nombre }}</td>
                                <td class="pp-g-venta">
                                    <input class="pp-num pp-venta" data-col="venta" name="n[{{ $service->claveCatalogo($item->id, null, 'venta') }}]" value="{{ $fmt($venta->valor ?? null) }}" title="{{ $venta && $venta->valor_sugerido !== null ? 'Facturado '.$fmt($venta->valor_sugerido) : '' }}" @if (! $puedeEditar) readonly @endif>
                                </td>
                                <td class="pp-g-stock">
                                    <input class="pp-num pp-stock" data-col="stock" name="n[{{ $service->claveCatalogo($item->id, null, 'stock') }}]" value="{{ $fmt($stock->valor ?? null) }}" title="{{ $stock && $stock->valor_sugerido !== null ? 'Anita '.$fmt($stock->valor_sugerido) : '' }}" @if (! $puedeEditar) readonly @endif>
                                </td>
                                @if ($altoAdel > 0)
                                    <td class="pp-g-prod {{ $claseAdel }}" @if ($altoAdel > 1) data-alto="{{ $altoAdel }}" @endif><input class="pp-num" data-col="adelantados" name="n[{{ $service->claveCatalogo($item->id, null, 'carros_adelantados') }}]" value="{{ $fmt($adelantados) }}" @if ($altoAdel > 1) title="Estos productos se juntan" @endif @if (! $puedeEditar) readonly @endif></td>
                                @else
                                    <td class="pp-g-prod {{ $claseAdel }}"></td>
                                @endif
                                @if ($altoUnid > 0)
                                    <td class="pp-g-prod {{ $claseUnid }}" @if ($altoUnid > 1) data-alto="{{ $altoUnid }}" @endif><input class="pp-num pp-stock" data-col="unidades" name="n[{{ $service->claveCatalogo($item->id, null, 'unidades') }}]" value="{{ $fmt($unid) }}" @if ($altoUnid > 1) title="Estos productos se juntan" @endif @if (! $puedeEditar) readonly @endif></td>
                                @else
                                    <td class="pp-g-prod {{ $claseUnid }}"></td>
                                @endif
                                @if ($altoCarros > 0)
                                    <td class="pp-g-prod {{ $claseCarros }}" @if ($altoCarros > 1) data-alto="{{ $altoCarros }}" @endif><input class="pp-num pp-stock" data-col="carros" name="n[{{ $service->claveCatalogo($item->id, null, 'carros') }}]" value="{{ $fmt($carros) }}" @if ($altoCarros > 1) title="Estos productos se juntan: un solo número de carros" @endif @if (! $puedeEditar) readonly @endif></td>
                                @else
                                    <td class="pp-g-prod {{ $claseCarros }}"></td>
                                @endif
                                @foreach ($fechas as $fecha)
                                    @php
                                        $claveDia = $service->claveCatalogo($item->id, $fecha, 'carros_dia');
                                        $valorDia = $service->valor($mapa, $claveDia);
                                        if ($altoCarros <= 1) {
                                            $sumaDias += (float) ($valorDia ?? 0);
                                            $huboDia = $huboDia || $valorDia !== null;
                                        }
                                        $esFeriado = in_array($fecha, $feriados, true);
                                    @endphp
                                    <td class="pp-g-dia {{ $loop->first ? 'pp-g-prod' : '' }} {{ $esFeriado ? 'pp-feriado' : '' }}">
                                        <input class="pp-num" data-col="d{{ $fecha }}" name="n[{{ $claveDia }}]" value="{{ $fmt($valorDia) }}" @if ($item->abre_calculo) data-calculo="{{ route('plan_produccion_calculo', ['id' => $semana->id, 'fecha' => $fecha, 'catalogo' => $item->id]) }}" title="Doble clic abre el cálculo diario" @endif @if (! $puedeEditar || $esFeriado) readonly @endif>
                                    </td>
                                @endforeach
                                @if ($altoCarros > 0)
                                    <td class="pp-g-total {{ $claseCarros }} {{ $huboDia && $carros !== null && abs($sumaDias - (float) $carros) > 0.001 ? 'pp-diff' : '' }}" @if ($altoCarros > 1) data-alto="{{ $altoCarros }}" @endif>@if ($altoCarros > 1)<span class="pp-unido-texto">{{ $huboDia ? $fmt($sumaDias) : '' }}</span>@else{{ $huboDia ? $fmt($sumaDias) : '' }}@endif</td>
                                @else
                                    <td class="pp-g-total {{ $claseCarros }}"></td>
                                @endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </form>
    </div>
    <div class="card-footer pp-toolbar">
        @if ($puedeEditar)
            <button type="submit" form="form-org" class="btn btn-primary btn-sm">Guardar</button>
            <form method="post" action="{{ route('confirmar_plan_produccion', $semana->id) }}" onsubmit="return confirm('¿Confirmar la semana? Queda solo lectura.');">
                @csrf
                <button class="btn btn-success btn-sm" type="submit">Confirmar semana</button>
            </form>
        @elseif ($semana->estado === 'confirmada' && can('editar-plan-produccion', false))
            <form method="post" action="{{ route('reabrir_plan_produccion', $semana->id) }}">
                @csrf
                <button class="btn btn-outline-warning btn-sm" type="submit">Reabrir</button>
            </form>
        @endif
    </div>
</div>
@endsection
