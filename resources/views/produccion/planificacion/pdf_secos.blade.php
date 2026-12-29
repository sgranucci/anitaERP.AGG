<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 7px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th, table.data td { border: 1px solid #cccccc; padding: 3px 2px; }
        table.data td { text-align: right; }
        table.data td.izq { text-align: left; }
        tr.columnas th { background: #85C1E9; color: #17202A; }
        thead { display: table-header-group; }
        tr.grupo td { background: #d5e8d4; font-weight: bold; text-align: center; }
        td.venta { color: #c0392b; }
        table.data td.prod { background: #f9e79f; font-weight: bold; }
        table.data td.feriado { background: #fcf3cf; }
    </style>
</head>
<body>
@php
    $fmt = function ($n) {
        return $n === null ? '' : rtrim(rtrim(number_format((float) $n, 3, ',', ''), '0'), ',');
    };
@endphp
<table class="data">
    <thead>
        @include('includes.reportes.pdf_thead_cabecera', [
            'titulo' => 'Planilla de producción y venta diaria de secos',
            'subtitulo' => $semana->fecha_desde->format('d/m/Y').' al '.\Carbon\Carbon::parse(end($fechas))->format('d/m/Y').' · en unidades',
            'colspan' => 6 + 4 * count($fechas),
            'logosCabecera' => [],
            'totalFilas' => collect($grupos)->flatten(1)->count(),
        ])
        <tr class="columnas">
            <th>Producto</th>
            <th>Cód.</th>
            <th>PU</th>
            <th>Viernes ant.</th>
            @foreach ($fechas as $i => $fecha)
                <th colspan="4">{{ $service->etiquetaDia($fecha, $i) }}{{ isset($feriadoNombres[$fecha]) ? ' · Feriado' : '' }}</th>
            @endforeach
            <th>Prod. semanal</th>
            <th>Venta semanal</th>
        </tr>
    </thead>
    <tbody>
    @foreach ($grupos as $bloque => $filas)
        <tr class="grupo">
            <td class="izq">{{ $titulos[$bloque] }}</td>
            <td></td>
            <td></td>
            <td>S/T</td>
            @foreach ($fechas as $fecha)
                <td>S/A</td>
                <td>VENTA</td>
                <td class="prod">{{ $secaderos[$bloque][$fecha] ?? '' }}</td>
                <td>S/T</td>
            @endforeach
            <td></td>
            <td></td>
        </tr>
        @foreach ($filas as $fila)
            <tr>
                <td class="izq">{{ $fila['item']->nombre }}</td>
                <td>{{ $fila['item']->sku }}</td>
                <td>{{ $fila['item']->kg_unidad === null ? '' : number_format((float) $fila['item']->kg_unidad, 1, ',', '') }}</td>
                <td>{{ $fmt($fila['inicial']) }}</td>
                @foreach ($fila['dias'] as $fecha => $dia)
                    @php $claseDia = isset($feriadoNombres[$fecha]) ? 'feriado' : ''; @endphp
                    <td class="{{ $claseDia }}">{{ $fmt($dia['sa']) }}</td>
                    <td class="venta {{ $claseDia }}">{{ $fmt($dia['venta']) }}</td>
                    <td class="{{ $claseDia ?: 'prod' }}">{{ $fmt($dia['produccion']) }}</td>
                    <td class="{{ $claseDia }}">{{ $fmt($dia['st']) }}</td>
                @endforeach
                <td>{{ $fmt($fila['produccion_semana']) }}</td>
                <td>{{ $fmt($fila['venta_semana']) }}</td>
            </tr>
        @endforeach
    @endforeach
    </tbody>
</table>
</body>
</html>
