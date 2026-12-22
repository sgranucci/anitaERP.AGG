<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Listado remitos internos</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 8px; color: #17202A; }
        h1 { font-size: 14px; margin: 0 0 4px 0; }
        .meta { margin-bottom: 8px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th, table.data td { border: 1px solid #cccccc; padding: 3px 4px; vertical-align: top; }
        table.data thead { display: table-header-group; }
        table.data thead tr.columnas { background: #85C1E9; color: #17202A; }
        table.data tbody tr:nth-child(even) { background: #f5f5f5; }
        .text-right { text-align: right; }
    </style>
</head>
<body>
@php
    use App\Support\Configuracion\EmpresaLogoArchivo;
    use App\Support\Ventas\FacturacionLocal\RemitoInternoEstadosSupport;
    use App\Support\Ventas\FacturacionLocal\RemitoInternoListadoPresentacionSupport;
    use App\Support\Ventas\FacturacionLocal\RemitoInternoTiposSupport;
    foreach ($datas as $row) {
        $row->nombreempresa = $row->empresa->nombre ?? ($row->nombreempresa ?? '');
    }
    $logos = EmpresaLogoArchivo::logosCabeceraDesdeColeccion($datas);
@endphp
@if (! empty($logos))
    <div>
        @foreach ($logos as $logo)
            @if (! empty($logo['uri']))
                <img src="{{ $logo['uri'] }}" style="max-height:40px; margin-right:8px;" alt="">
            @endif
        @endforeach
    </div>
@endif
<h1>Listado de remitos internos</h1>
<div class="meta">Generado {{ date('d/m/Y H:i') }} — {{ $datas->count() }} registro(s)</div>
<table class="data">
    <thead>
        <tr class="columnas">
            <th>Tipo</th>
            <th>Nº</th>
            <th>Fecha</th>
            <th>Estado</th>
            <th>Local</th>
            <th>Destinatario</th>
            <th>Depósito</th>
            <th>Artículos</th>
            <th>Forma de pago</th>
            <th class="text-right">Total</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($datas as $data)
            <tr>
                <td>{{ RemitoInternoTiposSupport::normalizar((string) $data->tipo) }}</td>
                <td>{{ $data->numero }}</td>
                <td>{{ RemitoInternoListadoPresentacionSupport::fechaConHora($data) }}</td>
                <td>{{ RemitoInternoEstadosSupport::etiqueta($data->estado) }}</td>
                <td>{{ trim(($data->localVenta->codigo ?? '').' '.($data->localVenta->nombre ?? '')) }}</td>
                <td>{{ $data->destinatario }}</td>
                <td>{{ trim(($data->deposito->codigo ?? '').' '.($data->deposito->nombre ?? '')) }}</td>
                <td>@include('ventas.facturacion_local.remito_interno.partials.export_items_detalle', ['data' => $data, 'separator' => '<br>'])</td>
                <td>{{ RemitoInternoListadoPresentacionSupport::textoFormaPago($data) }}</td>
                <td class="text-right">{{ number_format((float) ($data->total ?? 0), 2, ',', '.') }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
</body>
</html>
