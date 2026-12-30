@extends("theme.$theme.layout")
@section('titulo')
    Producción y venta de secos
@endsection
@section('scripts')
<link rel="stylesheet" href="{{ asset('assets/css/tabla-ancha-reporte.css') }}?v={{ @filemtime(public_path('assets/css/tabla-ancha-reporte.css')) ?: time() }}">
<link rel="stylesheet" href="{{ asset('assets/css/plan-produccion.css') }}?v={{ @filemtime(public_path('assets/css/plan-produccion.css')) ?: time() }}">
<script src="{{ asset('assets/pages/scripts/admin/tabla-ancha-reporte.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/admin/tabla-ancha-reporte.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/produccion/planificacion/grilla.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/produccion/planificacion/grilla.js')) ?: time() }}"></script>
<script src="{{ asset('assets/pages/scripts/produccion/planificacion/secos.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/produccion/planificacion/secos.js')) ?: time() }}"></script>
@endsection
@section('contenido')
@php
    $fmt = function ($n) {
        return $n === null ? '' : rtrim(rtrim(number_format((float) $n, 3, ',', ''), '0'), ',');
    };
    $viernesAnterior = $semana->fecha_desde->copy()->subDays(3);
@endphp
<div class="card card-info">
    <div class="card-header">
        <h3 class="card-title">Producción y venta de secos {{ $semana->fecha_desde->format('d/m/Y') }} al {{ \Carbon\Carbon::parse(end($fechas))->format('d/m/Y') }}</h3>
        <div class="card-tools">
            <a href="{{ route('plan_produccion') }}" class="btn btn-outline-info btn-sm"><i class="fa fa-reply-all"></i> Semanas</a>
            <a href="{{ route('plan_produccion_organizacion', $semana->id) }}" class="btn btn-outline-info btn-sm">Organización</a>
            <a href="{{ route('plan_produccion_propuesta', $semana->id) }}" class="btn btn-outline-info btn-sm">Propuesta diaria</a>
            <a href="{{ route('plan_produccion_pdf', ['id' => $semana->id, 'hoja' => 'secos']) }}" class="btn btn-outline-secondary btn-sm">PDF</a>
        </div>
    </div>
    <div class="card-body">
        @include('includes.mensaje')
        <p class="mb-2 text-muted">En unidades. S/A es el stock después de la venta del día; S/T suma la producción pedida. Doble clic en la producción abre el cálculo diario.</p>
        @if (! $secaderosListos)
            <div class="alert alert-warning py-2">Falta crear la tabla de secaderos. El resto de la planilla se puede cargar.</div>
        @endif
        @if ($puedeEditar)
            <div class="mb-2">
                <form method="post" action="{{ route('actualizar_venta_secos_plan_produccion', $semana->id) }}" class="d-inline js-secos-anita">
                    @csrf
                    <button class="btn btn-outline-primary btn-sm" type="submit" title="Bierzo y Villafranca. No pisa lo corregido a mano.">Traer venta</button>
                </form>
                <form method="post" action="{{ route('actualizar_venta_secos_plan_produccion', $semana->id) }}" class="d-inline js-secos-anita" data-confirmar="Esto reemplaza las ventas corregidas a mano. ¿Seguir?">
                    @csrf
                    <input type="hidden" name="pisar" value="1">
                    <button class="btn btn-outline-secondary btn-sm" type="submit">Volver a la venta facturada</button>
                </form>
            </div>
        @endif
        <form method="post" action="{{ route('guardar_plan_produccion_secos', $semana->id) }}" data-enter-campos="1" data-pp-grilla="1" id="form-secos">
            @csrf
            <div class="tabla-ancha-grilla tabla-ancha--una-fija pp-secos-grilla" data-tabla-ancha>
                <div class="tabla-ancha-scroll-top" hidden><div class="tabla-ancha-scroll-top-inner"></div></div>
                <div class="tabla-ancha-wrap">
                    <table class="table table-sm mb-0 tabla-ancha pp-grid pp-secos">
                        <thead>
                            <tr>
                                <th class="col-fija-1">Producto</th>
                                <th>Cód.</th>
                                <th>PU</th>
                                <th class="pp-s-corte">Viernes ant.<span class="pp-dia-fecha">{{ $viernesAnterior->format('d/m') }}</span></th>
                                @foreach ($fechas as $i => $fecha)
                                    @php $esFeriado = isset($feriadoNombres[$fecha]); @endphp
                                    <th colspan="4" class="pp-s-corte {{ $esFeriado ? 'pp-feriado' : '' }}">
                                        <a href="{{ route('plan_produccion_calculo', ['id' => $semana->id, 'fecha' => $fecha]) }}" class="text-reset" title="Abrir el cálculo de este día">{{ $service->etiquetaDia($fecha, $i) }}</a>
                                        @if ($esFeriado)
                                            <span class="pp-feriado-marca">Feriado · {{ $feriadoNombres[$fecha] }}</span>
                                        @endif
                                    </th>
                                @endforeach
                                <th class="pp-s-corte">Producción<br>semanal</th>
                                <th>Venta<br>semanal</th>
                            </tr>
                        </thead>
                        <tbody>
                        @foreach ($grupos as $bloque => $filas)
                            <tr class="pp-s-grupo">
                                <td class="col-fija-1">{{ $titulos[$bloque] }}</td>
                                <td></td>
                                <td></td>
                                <td class="pp-s-corte">S/T</td>
                                @foreach ($fechas as $fecha)
                                    <td class="pp-s-corte">S/A</td>
                                    <td>VENTA</td>
                                    <td class="pp-s-prod">
                                        <input class="pp-num pp-secadero" data-col="p{{ $fecha }}" maxlength="40" name="secadero[{{ $bloque }}][{{ $fecha }}]" value="{{ $secaderos[$bloque][$fecha] ?? '' }}" title="Secaderos que se completan" @if (! $puedeEditar || ! $secaderosListos || isset($feriadoNombres[$fecha])) readonly @endif>
                                    </td>
                                    <td>S/T</td>
                                @endforeach
                                <td class="pp-s-corte"></td>
                                <td></td>
                            </tr>
                            @foreach ($filas as $fila)
                                @php $item = $fila['item']; @endphp
                                <tr data-secos-fila>
                                    <td class="col-fija-1">{{ $item->nombre }}</td>
                                    <td>{{ $item->sku }}</td>
                                    <td>{{ $item->kg_unidad === null ? '' : number_format((float) $item->kg_unidad, 1, ',', '') }}</td>
                                    <td class="pp-s-corte">
                                        <input class="pp-num pp-stock" data-col="inicial" data-secos="inicial" inputmode="decimal" name="n[{{ $fila['clave_inicial'] }}]" value="{{ $fmt($fila['inicial']) }}" title="{{ $fila['inicial_heredado'] ? 'Cierre de la semana anterior' : '' }}" @if (! $puedeEditar) readonly @endif>
                                    </td>
                                    @foreach ($fila['dias'] as $fecha => $dia)
                                        @php
                                            $esFeriado = isset($feriadoNombres[$fecha]);
                                            $soloLectura = ! $puedeEditar || $esFeriado;
                                            $claseDia = $esFeriado ? 'pp-feriado' : '';
                                        @endphp
                                        <td class="pp-s-corte pp-s-stock {{ $claseDia }} {{ (float) $dia['sa'] < 0 ? 'pp-negativo' : '' }}" data-secos="sa">{{ $fmt($dia['sa']) }}</td>
                                        <td class="{{ $claseDia }}">
                                            <input class="pp-num pp-venta" data-col="v{{ $fecha }}" data-secos="venta" inputmode="decimal" name="n[{{ $dia['clave_venta'] }}]" value="{{ $fmt($dia['venta']) }}" title="{{ $dia['venta_sugerida'] !== null ? 'Facturado '.$fmt($dia['venta_sugerida']) : '' }}" @if ($soloLectura) readonly @endif>
                                        </td>
                                        <td class="{{ $esFeriado ? 'pp-feriado' : 'pp-s-prod' }}">
                                            <input class="pp-num" data-col="p{{ $fecha }}" data-secos="produccion" inputmode="decimal" name="n[{{ $dia['clave_produccion'] }}]" value="{{ $fmt($dia['produccion']) }}" data-calculo="{{ route('plan_produccion_calculo', ['id' => $semana->id, 'fecha' => $fecha, 'catalogo' => $item->id]) }}" title="Doble clic abre el cálculo diario" @if ($soloLectura) readonly @endif>
                                        </td>
                                        <td class="pp-s-stock {{ $claseDia }} {{ (float) $dia['st'] < 0 ? 'pp-negativo' : '' }}" data-secos="st">{{ $fmt($dia['st']) }}</td>
                                    @endforeach
                                    <td class="pp-s-corte pp-s-total" data-secos="total-produccion">{{ $fmt($fila['produccion_semana']) }}</td>
                                    <td class="pp-s-total" data-secos="total-venta">{{ $fmt($fila['venta_semana']) }}</td>
                                </tr>
                            @endforeach
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </form>
    </div>
    @if ($puedeEditar)
        <div class="card-footer">
            <button type="submit" form="form-secos" class="btn btn-primary btn-sm">Guardar</button>
        </div>
    @endif
</div>
@include('includes.proceso_overlay_aviso', [
    'overlayId' => 'secos-overlay',
    'tituloId' => 'secos-overlay-titulo',
    'subtituloId' => 'secos-overlay-subtitulo',
    'titulo' => 'Leyendo la venta…',
    'subtitulo' => 'No cierre la página.',
])
@endsection
