@extends("theme.$theme.layout")
@section('titulo')
    Cálculo diario
@endsection
@section('scripts')
<link rel="stylesheet" href="{{ asset('assets/css/plan-produccion.css') }}?v={{ @filemtime(public_path('assets/css/plan-produccion.css')) ?: time() }}">
<script src="{{ asset('assets/pages/scripts/produccion/planificacion/grilla.js') }}?v={{ @filemtime(public_path('assets/pages/scripts/produccion/planificacion/grilla.js')) ?: time() }}"></script>
@endsection
@section('contenido')
@php
    $fmt = function ($n) {
        return $n === null ? '' : rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
    };
    $titulos = [
        'blancos' => 'Blancos',
        'colorados' => 'Colorados',
        'fuet' => 'Fuet',
        'milanes' => 'Milanes',
        'mortadelas' => 'Mortadelas',
        'bondiolas' => 'Bondiolas',
    ];
    $idx = 0;
    $esFeriado = in_array($fecha, $feriados ?? [], true);
    $indiceDia = array_search($fecha, $fechas, true);
    $puedeCargar = $puedeEditar && ! $esFeriado;
@endphp
<div class="card card-info">
    <div class="card-header">
        <h3 class="card-title">Cálculo diario {{ $service->etiquetaDia($fecha, $indiceDia === false ? 0 : (int) $indiceDia) }}/{{ \Carbon\Carbon::parse($fecha)->format('Y') }}</h3>
        <div class="card-tools">
            <a href="{{ route('plan_produccion_organizacion', $semana->id) }}" class="btn btn-outline-info btn-sm">Organización</a>
            <a href="{{ route('plan_produccion_secos', $semana->id) }}" class="btn btn-outline-info btn-sm">Producción y venta de secos</a>
            <a href="{{ route('plan_produccion_pdf', ['id' => $semana->id, 'hoja' => 'calculo', 'fecha' => $fecha]) }}" class="btn btn-outline-secondary btn-sm">PDF</a>
        </div>
    </div>
    <div class="card-body">
        @include('includes.mensaje')
        <p class="text-muted">Las piezas de los secos son el mismo número que la producción pedida de ese día en la planilla de producción y venta de secos: si se corrige en una, cambia en la otra.</p>
        @if ($esFeriado)
            <div class="alert alert-warning py-2">Este día es feriado{{ ! empty($feriadoNombres[$fecha]) ? ': '.$feriadoNombres[$fecha] : '' }}. No se carga.</div>
        @endif
        <div class="mb-2">
            @foreach ($fechas as $i => $f)
                <a class="btn btn-sm {{ $f === $fecha ? 'btn-info' : 'btn-outline-info' }} {{ in_array($f, $feriados ?? [], true) ? 'pp-feriado' : '' }}" href="{{ route('plan_produccion_calculo', ['id' => $semana->id, 'fecha' => $f]) }}">{{ $service->etiquetaDia($f, $i) }}</a>
            @endforeach
        </div>
        <form method="post" action="{{ route('guardar_plan_produccion_calculo', $semana->id) }}" data-pp-grilla="1" id="form-calc">
            @csrf
            <input type="hidden" name="fecha" value="{{ $fecha }}">
            @foreach ($titulos as $bloque => $titulo)
                @php $items = $grupos[$bloque] ?? collect(); @endphp
                @if ($items->isEmpty())
                    @continue
                @endif
                <h5>
                    {{ $titulo }}
                    @if (! empty($secaderos[$bloque][$fecha]))
                        <small class="text-muted">Secadero {{ $secaderos[$bloque][$fecha] }}</small>
                    @endif
                </h5>
                <table class="table table-sm table-bordered pp-grid">
                    <thead style="background:#85C1E9;color:#17202A;">
                        <tr>
                            <th>Cód.</th>
                            <th>Producto</th>
                            <th>Piezas</th>
                            <th>Picadas</th>
                            <th>Fecha pieza</th>
                            <th>Pieza n°</th>
                            <th>Piezas del reparto</th>
                            <th>Picadas del reparto</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach ($items as $item)
                        @php
                            $clavePiezas = $service->claveCatalogo($item->id, $fecha, 'piezas');
                            $clavePicadas = $service->claveCatalogo($item->id, $fecha, 'picadas');
                            $dists = $distribucion[$item->id] ?? collect([null]);
                            $foco = $productoFoco === (int) $item->id;
                        @endphp
                        @foreach ($dists as $j => $dist)
                            <tr class="{{ $foco ? 'pp-feriado' : '' }}" id="prod-{{ $item->id }}">
                                <td>{{ $item->sku }}</td>
                                <td class="pp-prod">{{ $item->nombre }}</td>
                                <td>
                                    @if ($j === 0)
                                        <input class="pp-num" data-col="piezas" name="piezas[{{ $item->id }}]" value="{{ $fmt($service->valor($mapa, $clavePiezas)) }}" @if (! $puedeCargar) readonly @endif>
                                    @endif
                                </td>
                                <td>
                                    @if ($j === 0)
                                        <input class="pp-num" data-col="picadas" name="picadas[{{ $item->id }}]" value="{{ $fmt($service->valor($mapa, $clavePicadas)) }}" @if (! $puedeCargar) readonly @endif>
                                    @endif
                                </td>
                                <td>
                                    <input type="hidden" name="dist[{{ $idx }}][catalogo_id]" value="{{ $item->id }}">
                                    <input type="date" class="form-control form-control-sm" name="dist[{{ $idx }}][fecha_pieza]" value="{{ $dist && $dist->fecha_pieza ? $dist->fecha_pieza->format('Y-m-d') : '' }}" @if (! $puedeCargar) readonly @endif>
                                </td>
                                <td><input class="form-control form-control-sm" name="dist[{{ $idx }}][pieza_nro]" value="{{ $dist->pieza_nro ?? '' }}" @if (! $puedeCargar) readonly @endif></td>
                                <td><input class="pp-num" data-col="dpiezas" name="dist[{{ $idx }}][piezas]" value="{{ $fmt($dist->piezas ?? null) }}" @if (! $puedeCargar) readonly @endif></td>
                                <td><input class="pp-num" data-col="dpicadas" name="dist[{{ $idx }}][picadas]" value="{{ $fmt($dist->picadas ?? null) }}" @if (! $puedeCargar) readonly @endif></td>
                            </tr>
                            @php $idx++; @endphp
                        @endforeach
                        @if ($puedeCargar)
                            <tr>
                                <td></td>
                                <td colspan="7">
                                    <input type="hidden" name="dist[{{ $idx }}][catalogo_id]" value="{{ $item->id }}">
                                    <span class="text-muted">Otro reparto</span>
                                    <input type="date" name="dist[{{ $idx }}][fecha_pieza]" class="form-control form-control-sm d-inline-block" style="width:10rem">
                                    <input name="dist[{{ $idx }}][pieza_nro]" class="form-control form-control-sm d-inline-block" style="width:6rem" placeholder="Pieza">
                                    <input class="pp-num" data-col="dpiezas" name="dist[{{ $idx }}][piezas]" placeholder="Piezas">
                                    <input class="pp-num" data-col="dpicadas" name="dist[{{ $idx }}][picadas]" placeholder="Picadas">
                                </td>
                            </tr>
                            @php $idx++; @endphp
                        @endif
                    @endforeach
                    </tbody>
                </table>
            @endforeach
            <h5>Stock, consumo y producción</h5>
            <table class="table table-sm table-bordered pp-grid">
                <thead style="background:#85C1E9;color:#17202A;">
                    <tr><th>Línea</th><th>Stock</th><th>Consumo</th><th>Prod.</th><th>Notas</th></tr>
                </thead>
                <tbody>
                @foreach (['fino' => 'Fino Bierzo', 'grueso' => 'Grueso Bierzo', 'longaniza' => 'Longaniza', 'fuet' => 'Fuet', 'candelario' => 'Candelario'] as $linea => $nombre)
                    @php $nota = $notas[$linea] ?? null; @endphp
                    <tr>
                        <td>{{ $nombre }}</td>
                        <td><input class="pp-num" data-col="nstock" name="nota[{{ $linea }}][stock]" value="{{ $fmt($nota->stock ?? null) }}" @if (! $puedeCargar) readonly @endif></td>
                        <td><input class="pp-num" data-col="nconsumo" name="nota[{{ $linea }}][consumo]" value="{{ $fmt($nota->consumo ?? null) }}" @if (! $puedeCargar) readonly @endif></td>
                        <td><input class="pp-num" data-col="nprod" name="nota[{{ $linea }}][produccion]" value="{{ $fmt($nota->produccion ?? null) }}" @if (! $puedeCargar) readonly @endif></td>
                        <td><input type="text" class="form-control form-control-sm" name="nota[{{ $linea }}][nota]" value="{{ $nota->nota ?? '' }}" @if (! $puedeCargar) readonly @endif></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </form>
    </div>
    @if ($puedeCargar)
        <div class="card-footer">
            <button type="submit" form="form-calc" class="btn btn-primary btn-sm">Guardar cálculo</button>
        </div>
    @endif
</div>
@if ($productoFoco > 0)
<script>
document.addEventListener('DOMContentLoaded', function () {
    var fila = document.getElementById('prod-{{ $productoFoco }}');
    if (fila) { fila.scrollIntoView({ block: 'center' }); }
});
</script>
@endif
@endsection
