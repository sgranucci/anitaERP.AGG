<table>
    <tr>
        <td colspan="9"><strong>{{ $titulo ?? 'Diferencias de costo de compra' }}</strong></td>
    </tr>
    <tr>
        <td colspan="9">{{ $subtitulo ?? '' }}</td>
    </tr>
    <tr>
        <td colspan="9">
            Desfasajes: {{ (int) ($totales['desfasajes'] ?? 0) }}
            · Recetas alerta: {{ (int) ($totales['recetas_alerta'] ?? 0) }}
            · Filas: {{ (int) ($totales['filas_mostradas'] ?? 0) }}
            · Umbral ×{{ number_format((float) ($totales['umbral_ratio'] ?? 0), 2, ',', '.') }}
        </td>
    </tr>
    <thead>
        <tr>
            <th>Tipo</th>
            <th>Fecha</th>
            <th>Documento</th>
            <th>Proveedor</th>
            <th>SKU</th>
            <th>Descripción</th>
            <th>Detalle</th>
            <th>Pista</th>
            <th>Gravedad</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($filas as $fila)
            <tr>
                <td>{{ $fila['tipo'] ?? '' }}</td>
                <td>{{ $fila['fecha'] ?? '' }}</td>
                <td>{{ $fila['documento'] ?? '' }}</td>
                <td>{{ $fila['proveedor'] ?? '' }}</td>
                <td>{{ $fila['sku'] ?? '' }}</td>
                <td>{{ $fila['descripcion'] ?? '' }}</td>
                <td>{{ $fila['detalle'] ?? '' }}</td>
                <td>{{ $fila['pista'] ?? '' }}</td>
                <td>{{ $fila['gravedad'] ?? '' }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
