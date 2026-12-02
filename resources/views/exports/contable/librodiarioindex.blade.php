<table>
    @if (! empty($hayFilaLogos))
        <tr>
            <td colspan="9" style="height: 52px;"></td>
        </tr>
    @endif
    <tr>
        <td colspan="9"><strong style="font-size:16pt;">{{ $titulo }}</strong></td>
    </tr>
    <tr>
        <td colspan="9">Generado {{ date('d/m/Y H:i') }}</td>
    </tr>
    @if (trim((string) ($subtitulo ?? '')) !== '')
        <tr>
            <td colspan="9">{{ $subtitulo }}</td>
        </tr>
    @endif
    @if (! empty($totales))
        <tr>
            <td colspan="9">
                Asientos: {{ (int) ($totales['asientos'] ?? 0) }}
                · Líneas: {{ (int) ($totales['lineas'] ?? 0) }}
                · Debe: {{ number_format((float) ($totales['debe'] ?? 0), 2, '.', '') }}
                · Haber: {{ number_format((float) ($totales['haber'] ?? 0), 2, '.', '') }}
            </td>
        </tr>
    @endif
    <thead>
        <tr>
            <th>Nro. asiento</th>
            <th>Fecha</th>
            <th>Nro. Cta.</th>
            <th>Descripción</th>
            <th>Debe</th>
            <th>Haber</th>
            <th>Descripción movimiento</th>
            <th>Comprobante</th>
            <th>Moneda</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($filas as $fila)
            <tr>
                <td>{{ $fila['nro'] ?? '' }}</td>
                <td>{{ $fila['fecha'] ?? '' }}</td>
                <td>{{ $fila['codigo_cuenta'] ?? '' }}</td>
                <td>{{ $fila['nombre_cuenta'] ?? '' }}</td>
                <td>
                    @if (($fila['debe'] ?? null) !== null)
                        {{ number_format((float) $fila['debe'], 2, '.', '') }}
                    @endif
                </td>
                <td>
                    @if (($fila['haber'] ?? null) !== null)
                        {{ number_format((float) $fila['haber'], 2, '.', '') }}
                    @endif
                </td>
                <td>{{ $fila['descripcion'] ?? '' }}</td>
                <td>{{ $fila['comprobante'] ?? '' }}</td>
                <td>{{ $fila['moneda'] ?? '' }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
