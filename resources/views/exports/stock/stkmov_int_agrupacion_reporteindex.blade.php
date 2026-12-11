<table>
    <tr>
        <td colspan="8" style="height:52px;"></td>
    </tr>
    <tr>
        <td colspan="8"><strong>{{ $titulo }}</strong></td>
    </tr>
    <tr>
        <td colspan="8">Generado {{ date('d/m/Y H:i') }}</td>
    </tr>
    <tr>
        <td colspan="8">{{ $subtitulo }}</td>
    </tr>
    <thead>
        <tr>
            <th>Agrupación</th>
            <th>Artículo</th>
            <th>Descripción</th>
            <th>Saldo kg</th>
            <th>% importe</th>
            <th>% kilos</th>
            <th>Cociente</th>
            <th>Origen</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($filas as $fila)
            @php $tipo = (string) ($fila['tipo'] ?? ''); @endphp
            <tr>
                @if ($tipo === 'grupo')
                    <td>{{ $fila['texto'] ?? '' }}</td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                @elseif ($tipo === 'total' || $tipo === 'total_grupo')
                    <td>{{ $fila['agrupacion'] ?? '' }}</td>
                    <td></td>
                    <td>{{ $fila['texto'] ?? '' }}</td>
                    <td>{{ number_format((float) ($fila['saldo'] ?? 0), 2, '.', '') }}</td>
                    <td>{{ $fila['p_imp'] === null ? '' : number_format((float) $fila['p_imp'], 4, '.', '') }}</td>
                    <td>{{ $fila['p_kilo'] === null ? '' : number_format((float) $fila['p_kilo'], 4, '.', '') }}</td>
                    <td>{{ $fila['cociente'] === null ? '' : number_format((float) $fila['cociente'], 4, '.', '') }}</td>
                    <td></td>
                @else
                    <td>{{ $fila['agrupacion'] ?? '' }}</td>
                    <td>{{ $fila['sku_visible'] ?? '' }}</td>
                    <td>{{ $fila['descripcion'] ?? '' }}</td>
                    <td>{{ number_format((float) ($fila['saldo'] ?? 0), 2, '.', '') }}</td>
                    <td>{{ number_format((float) ($fila['p_imp'] ?? 0), 4, '.', '') }}</td>
                    <td>{{ number_format((float) ($fila['p_kilo'] ?? 0), 4, '.', '') }}</td>
                    <td>{{ $fila['cociente'] === null ? '' : number_format((float) $fila['cociente'], 4, '.', '') }}</td>
                    <td>{{ $fila['origen'] ?? '' }}</td>
                @endif
            </tr>
        @endforeach
    </tbody>
</table>
