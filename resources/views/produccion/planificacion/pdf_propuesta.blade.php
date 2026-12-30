<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 7px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th, table.data td { border: 1px solid #cccccc; padding: 2px; }
        tr.columnas th { background: #85C1E9; color: #17202A; }
        thead { display: table-header-group; }
    </style>
</head>
<body>
@php $fmt = function ($n) { return $n === null ? '' : rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.'); }; @endphp
<table class="data">
    <thead>
        @include('includes.reportes.pdf_thead_cabecera', [
            'titulo' => 'Producción propuesta diaria',
            'subtitulo' => $semana->fecha_desde->format('d/m/Y').' al '.$semana->fecha_hasta->format('d/m/Y'),
            'colspan' => 1 + $columnas->count(),
            'logosCabecera' => [],
            'totalFilas' => $columnas->count(),
        ])
        <tr class="columnas">
            <th>Línea</th>
            @foreach ($columnas as $col)<th>{{ $col->nombre }}</th>@endforeach
        </tr>
    </thead>
    <tbody>
        <tr>
            <td>Propuesta</td>
            @foreach ($columnas as $col)
                <td>{{ $fmt($service->valor($mapa, $service->claveColumna($col->codigo, null, 'carros'))) }}</td>
            @endforeach
        </tr>
        @foreach ($fechas as $i => $fecha)
            <tr @if (in_array($fecha, $feriados ?? [], true)) style="background:#fcf3cf;" @endif>
                <td>{{ $service->etiquetaDia($fecha, $i) }}{{ in_array($fecha, $feriados ?? [], true) ? ' · Feriado' : '' }}</td>
                @foreach ($columnas as $col)
                    <td>{{ $fmt($service->valor($mapa, $service->claveColumna($col->codigo, $fecha, 'carros_dia'))) }}</td>
                @endforeach
            </tr>
        @endforeach
    </tbody>
</table>
</body>
</html>
