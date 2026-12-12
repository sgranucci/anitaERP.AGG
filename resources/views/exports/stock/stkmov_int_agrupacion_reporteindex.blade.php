<table>
    <tr>
        <td colspan="11" style="height:52px;"></td>
    </tr>
    <tr>
        <td colspan="11"><strong>{{ $titulo }}</strong></td>
    </tr>
    <tr>
        <td colspan="11">Generado {{ date('d/m/Y H:i') }}</td>
    </tr>
    <tr>
        <td colspan="11">{{ $subtitulo }}</td>
    </tr>
    <thead>
        <tr>
            <th>Art.</th>
            <th>Descripción</th>
            <th>Entrada</th>
            <th>Salida</th>
            <th>Bonif.</th>
            <th>Saldo</th>
            <th>T.Unidades</th>
            <th>Importe</th>
            <th>Total</th>
            <th>P.Promedio</th>
            <th>Dto. x cobro</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($filas as $fila)
            @php $tipo = (string) ($fila['tipo'] ?? ''); @endphp
            <tr>
                @if ($tipo === 'grupo')
                    <td>{{ $fila['texto'] ?? '' }}</td>
                    @for ($i = 0; $i < 10; $i++)
                        <td></td>
                    @endfor
                @elseif ($tipo === 'total' || $tipo === 'total_grupo')
                    <td>{{ $fila['texto'] ?? '' }}</td>
                    <td></td>
                    <td>{{ number_format((float) ($fila['entrada'] ?? 0), 2, '.', '') }}</td>
                    <td>{{ number_format((float) ($fila['salida'] ?? 0), 2, '.', '') }}</td>
                    <td>{{ number_format((float) ($fila['bonif'] ?? 0), 2, '.', '') }}</td>
                    <td>{{ number_format((float) ($fila['saldo'] ?? 0), 2, '.', '') }}</td>
                    <td>{{ number_format((float) ($fila['unidades'] ?? 0), 2, '.', '') }}</td>
                    <td></td>
                    <td>{{ number_format((float) ($fila['total'] ?? 0), 2, '.', '') }}</td>
                    <td>{{ $fila['pprom'] === null ? '' : number_format((float) $fila['pprom'], 2, '.', '') }}</td>
                    <td>{{ number_format((float) ($fila['dto'] ?? 0), 2, '.', '') }}</td>
                @else
                    <td>{{ $fila['sku_visible'] ?? '' }}</td>
                    <td>{{ $fila['descripcion'] ?? '' }}</td>
                    <td>{{ number_format((float) ($fila['entrada'] ?? 0), 2, '.', '') }}</td>
                    <td>{{ number_format((float) ($fila['salida'] ?? 0), 2, '.', '') }}</td>
                    <td>{{ number_format((float) ($fila['bonif'] ?? 0), 2, '.', '') }}</td>
                    <td>{{ number_format((float) ($fila['saldo'] ?? 0), 2, '.', '') }}</td>
                    <td>{{ number_format((float) ($fila['unidades'] ?? 0), 2, '.', '') }}</td>
                    <td></td>
                    <td>{{ number_format((float) ($fila['total'] ?? 0), 2, '.', '') }}</td>
                    <td>{{ $fila['pprom'] === null ? '' : number_format((float) $fila['pprom'], 2, '.', '') }}</td>
                    <td>{{ number_format((float) ($fila['dto'] ?? 0), 2, '.', '') }}</td>
                @endif
            </tr>
        @endforeach
        @if (! empty($totales['porcentajes']))
            <tr>
                <td>Agrupación</td>
                <td>% Kg.Venta</td>
                <td>% $ Venta</td>
                <td>% Bonific.</td>
                <td>% Bonif.ABS</td>
                @for ($i = 0; $i < 6; $i++)
                    <td></td>
                @endfor
            </tr>
            @foreach ($totales['porcentajes'] as $porc)
                <tr>
                    <td>{{ $porc['nombre'] ?? '' }}</td>
                    <td>{{ number_format((float) ($porc['p_kg'] ?? 0), 0, '.', '') }}</td>
                    <td>{{ number_format((float) ($porc['p_importe'] ?? 0), 0, '.', '') }}</td>
                    <td>{{ number_format((float) ($porc['p_bonif'] ?? 0), 0, '.', '') }}</td>
                    <td>{{ number_format((float) ($porc['p_bonif_abs'] ?? 0), 1, '.', '') }}</td>
                    @for ($i = 0; $i < 6; $i++)
                        <td></td>
                    @endfor
                </tr>
            @endforeach
        @endif
    </tbody>
</table>
