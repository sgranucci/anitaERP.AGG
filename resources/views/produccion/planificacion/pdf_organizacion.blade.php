<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 8px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th, table.data td { border: 1px solid #cccccc; padding: 2px 3px; }
        tr.columnas th { background: #85C1E9; color: #17202A; }
        thead { display: table-header-group; }
    </style>
</head>
<body>
@php
    $fmt = function ($n) { return $n === null ? '' : rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.'); };
@endphp
<table class="data">
    <thead>
        @include('includes.reportes.pdf_thead_cabecera', [
            'titulo' => 'Organización de la producción',
            'subtitulo' => $semana->fecha_desde->format('d/m/Y').' al '.$semana->fecha_hasta->format('d/m/Y'),
            'colspan' => 8 + count($fechas),
            'logosCabecera' => [],
            'totalFilas' => $catalogo->count(),
        ])
        <tr class="columnas">
            <th>Cód.</th><th>Kg</th><th>Producto</th><th>Venta</th><th>Stock</th><th>Unid.</th><th>Carros</th>
            @foreach ($fechas as $fecha)<th>{{ \Carbon\Carbon::parse($fecha)->format('d/m') }}</th>@endforeach
            <th>Total</th>
        </tr>
    </thead>
    <tbody>
    @foreach ($catalogo as $item)
        @php $suma = 0; @endphp
        <tr>
            <td>{{ $item->sku }}</td>
            <td>{{ $fmt($item->kg_unidad) }}</td>
            <td>{{ $item->nombre }}</td>
            <td>{{ $fmt($service->valor($mapa, $service->claveCatalogo($item->id, null, 'venta'))) }}</td>
            <td>{{ $fmt($service->valor($mapa, $service->claveCatalogo($item->id, null, 'stock'))) }}</td>
            <td>{{ $fmt($service->valor($mapa, $service->claveCatalogo($item->id, null, 'unidades'))) }}</td>
            <td>{{ $fmt($service->valor($mapa, $service->claveCatalogo($item->id, null, 'carros'))) }}</td>
            @foreach ($fechas as $fecha)
                @php $v = $service->valor($mapa, $service->claveCatalogo($item->id, $fecha, 'carros_dia')); $suma += (float) ($v ?? 0); @endphp
                <td>{{ $fmt($v) }}</td>
            @endforeach
            <td>{{ $fmt($suma) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
</body>
</html>
