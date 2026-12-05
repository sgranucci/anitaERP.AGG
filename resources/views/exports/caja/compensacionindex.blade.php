<table>
    @if (! empty($reservarFilaLogoExcel))
        <tr><td colspan="9" style="height: 52px;"></td></tr>
    @endif
    <tr>
        <td colspan="9"><strong>Compensaciones cliente-proveedor</strong></td>
    </tr>
    <tr>
        <td colspan="9">Generado {{ date('d/m/Y H:i') }}@if (! empty($subtitulo)) — {{ $subtitulo }}@endif</td>
    </tr>
    <thead>
        <tr>
            <th>Número</th>
            <th>Fecha</th>
            <th>Cliente</th>
            <th>Proveedor</th>
            <th>Importe</th>
            <th>Mon</th>
            <th>Modo</th>
            <th>Estado</th>
            <th>Empresa</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($datas as $row)
            <tr>
                <td>{{ $row->numeroFormateado() }}</td>
                <td>{{ optional($row->fecha)->format('d/m/Y') }}</td>
                <td>{{ ($row->cliente->codigo ?? '').' — '.($row->cliente->nombre ?? '') }}</td>
                <td>{{ ($row->proveedor->codigo ?? '').' — '.($row->proveedor->nombre ?? '') }}</td>
                <td>{{ number_format((float) $row->importe_compensado, 2, '.', '') }}</td>
                <td>{{ $row->moneda->abreviatura ?? '' }}</td>
                <td>{{ $row->modo_asiento }}</td>
                <td>{{ $row->estado }}</td>
                <td>{{ $row->empresa->nombre ?? '' }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
