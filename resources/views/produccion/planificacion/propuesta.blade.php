@extends("theme.$theme.layout")
@section('titulo')
    Propuesta diaria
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
    $bloques = ['inyeccion' => 'Inyecciones', 'emulsion' => 'Emulsiones', 'seco' => 'Secos de vacío'];
@endphp
<div class="card card-info">
    <div class="card-header">
        <h3 class="card-title">Propuesta {{ $semana->fecha_desde->format('d/m/Y') }} al {{ $semana->fecha_hasta->format('d/m/Y') }}</h3>
        <div class="card-tools">
            <a href="{{ route('plan_produccion_organizacion', $semana->id) }}" class="btn btn-outline-info btn-sm">Organización</a>
            <a href="{{ route('plan_produccion_secos', $semana->id) }}" class="btn btn-outline-info btn-sm">Producción y venta de secos</a>
            <a href="{{ route('plan_produccion_pdf', ['id' => $semana->id, 'hoja' => 'propuesta']) }}" class="btn btn-outline-secondary btn-sm">PDF</a>
        </div>
    </div>
    <div class="card-body">
        @include('includes.mensaje')
        <p class="text-muted">Los carros de cada línea salen de la organización. Si se corrigen acá, quedan como valor de la línea y no los pisa un nuevo guardado de la organización.</p>
        <form method="post" action="{{ route('guardar_plan_produccion_propuesta', $semana->id) }}" data-pp-grilla="1" id="form-prop">
            @csrf
            <p class="text-muted mb-2">Los feriados salen de @if (can('listar-feriado', false))<a href="{{ route('feriado') }}" target="_blank" rel="noopener">Configuración → Feriados</a>@else Configuración → Feriados @endif. El día feriado queda marcado y no se carga.
                @php $feriadosSemana = array_values(array_intersect($fechas, $feriados)); @endphp
                @if ($feriadosSemana === [])
                    Esta semana no hay feriados cargados.
                @else
                    {{ collect($feriadosSemana)->map(fn ($f) => \Carbon\Carbon::parse($f)->format('d/m').(! empty($feriadoNombres[$f]) ? ' '.$feriadoNombres[$f] : ''))->implode(' · ') }}
                @endif
            </p>
            @foreach ($bloques as $bloque => $titulo)
                <h5 class="mt-3">{{ $titulo }}</h5>
                <div class="tabla-ancha-grilla mb-3" data-tabla-ancha>
                    <div class="tabla-ancha-scroll-top" hidden><div class="tabla-ancha-scroll-top-inner"></div></div>
                    <div class="tabla-ancha-wrap">
                        <table class="table table-sm table-bordered mb-0 tabla-ancha pp-grid">
                            <thead style="background:#85C1E9;color:#17202A;">
                                <tr>
                                    <th>Línea</th>
                                    @foreach ($columnas->where('bloque', $bloque) as $col)
                                        <th class="text-center">{{ $col->nombre }}<br><small>{{ $col->grupo }}</small></th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>Kg por carro</td>
                                    @foreach ($columnas->where('bloque', $bloque) as $col)
                                        <td class="text-center">{{ $fmt($col->kg_carro) }}</td>
                                    @endforeach
                                </tr>
                                <tr>
                                    <td>% inyección</td>
                                    @foreach ($columnas->where('bloque', $bloque) as $col)
                                        <td class="text-center">{{ $col->pct_inyeccion !== null ? $fmt($col->pct_inyeccion) : '' }}</td>
                                    @endforeach
                                </tr>
                                <tr>
                                    <td>Producción propuesta</td>
                                    @foreach ($columnas->where('bloque', $bloque) as $col)
                                        @php $clave = $service->claveColumna($col->codigo, null, 'carros'); @endphp
                                        <td>
                                            <input class="pp-num" data-col="prop" name="n[{{ $clave }}]" value="{{ $fmt($service->valor($mapa, $clave)) }}" @if (! $puedeEditar) readonly @endif>
                                        </td>
                                    @endforeach
                                </tr>
                                @foreach ($fechas as $i => $fecha)
                                    @php $esFeriado = in_array($fecha, $feriados, true); @endphp
                                    <tr class="{{ $esFeriado ? 'pp-feriado' : '' }}">
                                        <td class="pp-dia-nombre">{{ $service->etiquetaDia($fecha, $i) }}@if ($esFeriado)<span class="pp-feriado-marca">Feriado{{ ! empty($feriadoNombres[$fecha]) ? ' · '.$feriadoNombres[$fecha] : '' }}</span>@endif</td>
                                        @foreach ($columnas->where('bloque', $bloque) as $col)
                                            @php $clave = $service->claveColumna($col->codigo, $fecha, 'carros_dia'); @endphp
                                            <td>
                                                <input class="pp-num" data-col="{{ $col->codigo }}" name="n[{{ $clave }}]" value="{{ $fmt($service->valor($mapa, $clave)) }}" @if (! $puedeEditar || $esFeriado) readonly @endif>
                                                @if ($bloque === 'seco')
                                                    <a class="pp-link" href="{{ route('plan_produccion_calculo', ['id' => $semana->id, 'fecha' => $fecha]) }}">cálculo</a>
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                                <tr>
                                    <td>Suma días</td>
                                    @foreach ($columnas->where('bloque', $bloque) as $col)
                                        @php
                                            $suma = 0;
                                            foreach ($fechas as $fecha) {
                                                $suma += (float) ($service->valor($mapa, $service->claveColumna($col->codigo, $fecha, 'carros_dia')) ?? 0);
                                            }
                                            $prop = $service->valor($mapa, $service->claveColumna($col->codigo, null, 'carros'));
                                        @endphp
                                        <td class="{{ $prop !== null && abs($suma - (float) $prop) > 0.001 ? 'pp-diff' : '' }}">{{ $fmt($suma) }}</td>
                                    @endforeach
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            @endforeach
        </form>
    </div>
    @if ($puedeEditar)
        <div class="card-footer">
            <button type="submit" form="form-prop" class="btn btn-primary btn-sm">Guardar propuesta</button>
        </div>
    @endif
</div>
@endsection
