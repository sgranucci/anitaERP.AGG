@php
    $columnas = $columnas ?? [];
    $primeraNombre = (string) (($columnas[0] ?? [])['nombre'] ?? '');
    $esColumnas = count($columnas) > 1 || $primeraNombre !== '';
    $pares = max(1, count($columnas)) + ($esColumnas ? 1 : 0);
    $colspan = 2 + ($pares * 2);
@endphp
<table>
    <tr>
        <td colspan="{{ $colspan }}" style="height:52px;"></td>
    </tr>
    <tr>
        <td colspan="{{ $colspan }}"><strong>{{ $titulo }}</strong></td>
    </tr>
    <tr>
        <td colspan="{{ $colspan }}">Generado {{ date('d/m/Y H:i') }}</td>
    </tr>
    <tr>
        <td colspan="{{ $colspan }}">{{ $subtitulo }} · Clientes activos: {{ (int) ($totales['clientes_activos'] ?? 0) }}</td>
    </tr>
    <thead>
        <tr>
            <th>Artículo</th>
            <th>Descripción</th>
            @foreach ($columnas as $col)
                <th>Cant.Cli. {{ $col['nombre'] ?? '' }}</th>
                <th>Porc. {{ $col['nombre'] ?? '' }}</th>
            @endforeach
            @if ($esColumnas)
                <th>Cant.Cli. Total</th>
                <th>Porc. Total</th>
            @endif
        </tr>
    </thead>
    <tbody>
        @foreach ($filas as $fila)
            <tr>
                <td>{{ $fila['sku_visible'] ?? $fila['sku'] ?? '' }}</td>
                <td>{{ $fila['descripcion'] ?? '' }}</td>
                @foreach (($fila['celdas'] ?? []) as $celda)
                    <td>{{ (int) ($celda['cant_cli'] ?? 0) }}</td>
                    <td>{{ (int) ($celda['porc'] ?? 0) }}</td>
                @endforeach
            </tr>
        @endforeach
    </tbody>
</table>
