<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 8px; color: #17202A; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data thead { display: table-header-group; }
        table.data thead tr.columnas th {
            background: #85C1E9;
            color: #17202A;
            border: 1px solid #cccccc;
            padding: 4px;
            text-align: left;
        }
        table.data td {
            border: 1px solid #cccccc;
            padding: 3px 4px;
        }
        table.data tbody tr:nth-child(even) td { background: #f5f5f5; }
        .text-right { text-align: right; }
    </style>
</head>
<body>
@php
    $cuenta = $resultado['cuenta'] ?? null;
    $subtitulo = 'Período '.$filtros['fecha_desde'].' a '.$filtros['fecha_hasta'];
    if ($cuenta) {
        $subtitulo .= ' · Cuenta '.$cuenta->codigo.' — '.$cuenta->nombre;
    }
@endphp
<table class="data">
    <thead>
        @include('includes.reportes.pdf_thead_cabecera', [
            'titulo' => $titulo ?? 'Saldo Multicheque',
            'subtitulo' => $subtitulo,
            'colspan' => 6,
            'logosCabecera' => $logosCabecera ?? [],
            'totalFilas' => count($resultado['filas'] ?? []),
        ])
        <tr class="columnas">
            <th>Fecha</th>
            <th>Comprobante</th>
            <th>Detalle</th>
            <th class="text-right">Debe</th>
            <th class="text-right">Haber</th>
            <th class="text-right">Saldo</th>
        </tr>
    </thead>
    <tbody>
        @foreach (($resultado['filas'] ?? []) as $fila)
            <tr>
                <td>{{ \Carbon\Carbon::parse($fila['fecha'])->format('d/m/Y') }}</td>
                <td>{{ $fila['comprobante'] }}</td>
                <td>{{ $fila['detalle'] }}</td>
                <td class="text-right">{{ $fila['debe'] > 0 ? number_format($fila['debe'], 2, ',', '.') : '' }}</td>
                <td class="text-right">{{ $fila['haber'] > 0 ? number_format($fila['haber'], 2, ',', '.') : '' }}</td>
                <td class="text-right">{{ number_format($fila['saldo'], 2, ',', '.') }}</td>
            </tr>
        @endforeach
        <tr>
            <td colspan="3" class="text-right"><strong>Totales</strong></td>
            <td class="text-right"><strong>{{ number_format($resultado['total_debe'] ?? 0, 2, ',', '.') }}</strong></td>
            <td class="text-right"><strong>{{ number_format($resultado['total_haber'] ?? 0, 2, ',', '.') }}</strong></td>
            <td class="text-right"><strong>{{ number_format($resultado['saldo_final'] ?? 0, 2, ',', '.') }}</strong></td>
        </tr>
    </tbody>
</table>
</body>
</html>
