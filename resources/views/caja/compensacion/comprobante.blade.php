@php
    use App\Support\Configuracion\EmpresaLogoArchivo;
    $logos = $logosCabecera ?? EmpresaLogoArchivo::logosCabeceraDesdeColeccion(collect([$data]));
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>{{ $data->numeroFormateado() }}</title>
    <style>
        body { font-family: DejaVu Sans, Helvetica, Arial, sans-serif; font-size: 10px; color: #1a1a1a; }
        h1 { font-size: 14px; margin: 0 0 8px 0; }
        table.data { border-collapse: collapse; width: 100%; margin-top: 8px; }
        table.data th, table.data td { border: 1px solid #cccccc; padding: 4px; text-align: left; }
        table.data thead th { background: #85C1E9; color: #17202A; }
        .text-right { text-align: right; }
        .meta td { border: none; padding: 2px 4px; }
        .logo { max-height: 42px; }
    </style>
</head>
<body>
    <table width="100%" class="meta">
        <tr>
            <td>
                @foreach ($logos as $logo)
                    @if (! empty($logo['uri']))
                        <img class="logo" src="{{ $logo['uri'] }}" alt="">
                    @endif
                @endforeach
            </td>
            <td class="text-right">
                Generado {{ now()->format('d/m/Y H:i') }}
            </td>
        </tr>
    </table>

    <h1>Compensaci&oacute;n {{ $data->numeroFormateado() }}</h1>
    <table class="meta" width="100%">
        <tr>
            <td><strong>Fecha:</strong> {{ optional($data->fecha)->format('d/m/Y') }}</td>
            <td><strong>Estado:</strong> {{ $data->estado }}</td>
            <td><strong>Modo:</strong> {{ $data->modo_asiento }}</td>
        </tr>
        <tr>
            <td colspan="2"><strong>Cliente:</strong> {{ $data->cliente->codigo ?? '' }} — {{ $data->cliente->nombre ?? '' }}</td>
            <td><strong>CUIT:</strong> {{ $data->cliente->numerodocumento ?? '' }}</td>
        </tr>
        <tr>
            <td colspan="2"><strong>Proveedor:</strong> {{ $data->proveedor->codigo ?? '' }} — {{ $data->proveedor->nombre ?? '' }}</td>
            <td><strong>CUIT:</strong> {{ $data->proveedor->nroinscripcion ?? '' }}</td>
        </tr>
        <tr>
            <td><strong>Importe:</strong> {{ number_format((float) $data->importe_compensado, 2, ',', '.') }} {{ $data->moneda->abreviatura ?? '' }}</td>
            <td><strong>Cotizaci&oacute;n:</strong> {{ number_format((float) $data->cotizacion, 4, ',', '.') }}</td>
            <td><strong>Asiento:</strong> {{ $data->asiento->numeroasiento ?? '—' }}</td>
        </tr>
        @if ($data->observaciones)
            <tr><td colspan="3"><strong>Obs:</strong> {{ $data->observaciones }}</td></tr>
        @endif
    </table>

    <h1 style="margin-top:14px;">L&iacute;neas CXC</h1>
    <table class="data">
        <thead>
            <tr>
                <th>CC</th>
                <th>Comprobante</th>
                <th class="text-right">Importe</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($data->lineasCliente as $l)
                <tr>
                    <td>#{{ $l->cliente_cuentacorriente_id }}</td>
                    <td>{{ $l->cuentacorriente->ventas->codigo ?? $l->cuentacorriente->leyenda ?? '' }}</td>
                    <td class="text-right">{{ number_format((float) $l->importe_aplicado, 2, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h1 style="margin-top:14px;">L&iacute;neas CXP</h1>
    <table class="data">
        <thead>
            <tr>
                <th>CC</th>
                <th class="text-right">Importe</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($data->lineasProveedor as $l)
                <tr>
                    <td>#{{ $l->proveedor_cuentacorriente_id }}</td>
                    <td class="text-right">{{ number_format((float) $l->importe_aplicado, 2, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
