<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th, table.data td { border: 1px solid #cccccc; padding: 3px; }
        tr.columnas th { background: #85C1E9; color: #17202A; }
        thead { display: table-header-group; }
    </style>
</head>
<body>
@php $fmt = function ($n) { return $n === null ? '' : rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.'); }; @endphp
<table class="data">
    <thead>
        @include('includes.reportes.pdf_thead_cabecera', [
            'titulo' => 'Cálculo diario de producción',
            'subtitulo' => \Carbon\Carbon::parse($fecha)->format('d/m/Y'),
            'colspan' => 4,
            'logosCabecera' => [],
            'totalFilas' => $grupos->flatten()->count(),
        ])
        <tr class="columnas">
            <th>Cód.</th><th>Producto</th><th>Piezas</th><th>Picadas</th>
        </tr>
    </thead>
    <tbody>
    @foreach ($grupos as $items)
        @foreach ($items as $item)
            <tr>
                <td>{{ $item->sku }}</td>
                <td>{{ $item->nombre }}</td>
                <td>{{ $fmt($service->valor($mapa, $service->claveCatalogo($item->id, $fecha, 'piezas'))) }}</td>
                <td>{{ $fmt($service->valor($mapa, $service->claveCatalogo($item->id, $fecha, 'picadas'))) }}</td>
            </tr>
        @endforeach
    @endforeach
    </tbody>
</table>
</body>
</html>
