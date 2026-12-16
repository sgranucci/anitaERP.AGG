<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $titulo ?? 'Incidencia de mercadería en el mercado' }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 7px; color: #17202A; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data thead { display: table-header-group; }
        table.data td, table.data th { border: 1px solid #cccccc; padding: 2px 3px; }
        table.data thead tr.columnas > th { background: #85C1E9; color: #17202A; font-size: 7px; }
        .text-right { text-align: right; white-space: nowrap; }
        .text-center { text-align: center; }
    </style>
</head>
<body>
    @include('stock.incidencia_mercaderia_mercado.partials.tabla_datos', [
        'filas' => $filas ?? [],
        'columnas' => $columnas ?? [],
        'totales' => $totales ?? [],
        'titulo' => $titulo ?? 'Incidencia de mercadería en el mercado',
        'subtitulo' => $subtitulo ?? '',
        'logosCabecera' => $logosCabecera ?? [],
        'pdf' => true,
        'puede_ver_articulo' => false,
    ])
</body>
</html>
