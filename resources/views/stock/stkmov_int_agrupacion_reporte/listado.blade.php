<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $titulo ?? 'Kilos vendidos totales' }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 8px; color: #17202A; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data thead { display: table-header-group; }
        table.data td, table.data th { border: 1px solid #cccccc; padding: 2px 3px; }
        table.data thead tr.columnas > th { background: #85C1E9; color: #17202A; font-size: 8px; }
        .text-right { text-align: right; white-space: nowrap; }
        tr.stkmov-agr-corte td, tr.stkmov-agr-total td { background: #D6EAF8; font-weight: bold; }
    </style>
</head>
<body>
    @include('stock.stkmov_int_agrupacion_reporte.partials.tabla_datos', [
        'filas' => $filas ?? [],
        'totales' => $totales ?? [],
        'titulo' => $titulo ?? 'Kilos vendidos totales',
        'subtitulo' => $subtitulo ?? '',
        'logosCabecera' => $logosCabecera ?? [],
        'pdf' => true,
        'puede_ver_articulo' => false,
    ])
</body>
</html>
