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
        return $n === null ? '' : rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
    };
    $bloqueActual = null;
@endphp
<div class="card card-info">
    <div class="card-header">
        <h3 class="card-title">Organización {{ $semana->fecha_desde->format('d/m/Y') }} al {{ $semana->fecha_hasta->format('d/m/Y') }}</h3>
        <div class="card-tools">
            <a href="{{ route('plan_produccion') }}" class="btn btn-outline-info btn-sm"><i class="fa fa-reply-all"></i> Semanas</a>
            <a href="{{ route('plan_produccion_propuesta', $semana->id) }}" class="btn btn-outline-info btn-sm">Propuesta diaria</a>
            <a href="{{ route('plan_produccion_pdf', ['id' => $semana->id, 'hoja' => 'organizacion']) }}" class="btn btn-outline-secondary btn-sm">PDF</a>
        </div>
    </div>
    <div class="card-body">
        @include('includes.mensaje')
        @if ($semana->aviso_anita)
            <div class="alert alert-warning py-2">{{ $semana->aviso_anita }}</div>
        @endif
        <p class="mb-2 text-muted">Venta real en kg de la semana anterior (Villafranca + Bierzo). El stock Anita solo se propone si el saldo es positivo; si no, se carga a mano. Los carros del día abren el cálculo diario cuando el producto lo tiene.</p>
        @if ($puedeEditar)
            <form method="post" action="{{ route('actualizar_anita_plan_produccion', $semana->id) }}" class="d-inline">
                @csrf
                <button class="btn btn-outline-primary btn-sm" type="submit">Actualizar desde Anita</button>
            </form>
            <form method="post" action="{{ route('actualizar_anita_plan_produccion', $semana->id) }}" class="d-inline" onsubmit="return confirm('Esto reemplaza las ventas y stocks corregidos a mano. ¿Seguir?');">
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
                    @foreach ($fechas as $i => $fecha)
                        <label class="mr-2 mb-0">
                            <input type="checkbox" name="feriado[]" value="{{ $fecha }}" @if (in_array($fecha, $feriados, true)) checked @endif @if (! $puedeEditar) disabled @endif>
                            {{ \App\Services\Produccion\PlanProduccionService::DIAS[$i] }} {{ \Carbon\Carbon::parse($fecha)->format('d/m') }}
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="tabla-ancha-grilla" data-tabla-ancha>
                <div class="tabla-ancha-scroll-top" hidden><div class="tabla-ancha-scroll-top-inner"></div></div>
                <div class="tabla-ancha-wrap">
                    <table class="table table-sm table-bordered mb-0 tabla-ancha pp-grid">
                        <thead style="background:#85C1E9;color:#17202A;">
                            <tr>
                                <th>Cód.</th>
                                <th>Kg</th>
                                <th>Producto</th>
                                <th>Venta kg</th>
                                <th>Stock kg</th>
                                <th>Unid.</th>
                                <th>Carros</th>
                                @foreach ($fechas as $i => $fecha)
                                    <th class="pp-dia">{{ \App\Services\Produccion\PlanProduccionService::DIAS[$i] }}<br>{{ \Carbon\Carbon::parse($fecha)->format('d/m') }}</th>
                                @endforeach
                                <th>Total días</th>
                            </tr>
                        </thead>
                        <tbody>
                        @foreach ($catalogo as $item)
                            @if ($bloqueActual !== $item->bloque)
                                @php $bloqueActual = $item->bloque; @endphp
                                <tr class="pp-bloque"><td colspan="{{ 8 + count($fechas) }}">{{ strtoupper($item->bloque) }}</td></tr>
                            @endif
                            @php
                                $venta = $mapa[$service->claveCatalogo($item->id, null, 'venta')] ?? null;
                                $stock = $mapa[$service->claveCatalogo($item->id, null, 'stock')] ?? null;
                                $unid = $service->valor($mapa, $service->claveCatalogo($item->id, null, 'unidades'));
                                $carros = $service->valor($mapa, $service->claveCatalogo($item->id, null, 'carros'));
                                $sumaDias = 0;
                            @endphp
                            <tr>
                                <td>{{ $item->sku ?: '—' }}</td>
                                <td>{{ $fmt($item->kg_unidad) }}</td>
                                <td class="pp-prod">{{ $item->nombre }}</td>
                                <td>
                                    <input class="pp-num" data-col="venta" name="n[{{ $service->claveCatalogo($item->id, null, 'venta') }}]" value="{{ $fmt($venta->valor ?? null) }}" @if (! $puedeEditar) readonly @endif>
                                    @if ($venta && $venta->valor_sugerido !== null)
                                        <span class="pp-sug">Anita {{ $fmt($venta->valor_sugerido) }}</span>
                                    @endif
                                </td>
                                <td>
                                    <input class="pp-num" data-col="stock" name="n[{{ $service->claveCatalogo($item->id, null, 'stock') }}]" value="{{ $fmt($stock->valor ?? null) }}" @if (! $puedeEditar) readonly @endif>
                                    @if ($stock && $stock->valor_sugerido !== null)
                                        <span class="pp-sug">Anita {{ $fmt($stock->valor_sugerido) }}</span>
                                    @endif
                                </td>
                                <td><input class="pp-num" data-col="unidades" name="n[{{ $service->claveCatalogo($item->id, null, 'unidades') }}]" value="{{ $fmt($unid) }}" @if (! $puedeEditar) readonly @endif></td>
                                <td><input class="pp-num" data-col="carros" name="n[{{ $service->claveCatalogo($item->id, null, 'carros') }}]" value="{{ $fmt($carros) }}" @if (! $puedeEditar) readonly @endif></td>
                                @foreach ($fechas as $fecha)
                                    @php
                                        $claveDia = $service->claveCatalogo($item->id, $fecha, 'carros_dia');
                                        $valorDia = $service->valor($mapa, $claveDia);
                                        $sumaDias += (float) ($valorDia ?? 0);
                                        $esFeriado = in_array($fecha, $feriados, true);
                                    @endphp
                                    <td class="{{ $esFeriado ? 'pp-feriado' : '' }}">
                                        <input class="pp-num" data-col="d{{ $fecha }}" name="n[{{ $claveDia }}]" value="{{ $fmt($valorDia) }}" @if (! $puedeEditar || $esFeriado) readonly @endif>
                                        @if ($item->abre_calculo)
                                            <a class="pp-link" href="{{ route('plan_produccion_calculo', ['id' => $semana->id, 'fecha' => $fecha, 'catalogo' => $item->id]) }}" title="Abrir cálculo diario">cálculo</a>
                                        @endif
                                    </td>
                                @endforeach
                                <td class="{{ $carros !== null && abs($sumaDias - (float) $carros) > 0.001 ? 'pp-diff' : 'pp-ok' }}">{{ $fmt($sumaDias) }}</td>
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
