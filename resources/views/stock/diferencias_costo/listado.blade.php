<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $titulo ?? 'Diferencias de costo de compra' }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 7px; color: #17202A; }
        table { width: 100%; border-collapse: collapse; }
        thead { display: table-header-group; }
        th {
            background: #F5B7B1;
            color: #17202A;
            border: 1px solid #cccccc;
            padding: 3px 4px;
            font-weight: bold;
            text-align: left;
        }
        td {
            border: 1px solid #cccccc;
            padding: 2px 3px;
            vertical-align: top;
        }
    </style>
</head>
<body>
@include('stock.diferencias_costo.partials.tabla_datos', [
    'filas' => $filas ?? [],
    'totales' => $totales ?? [],
    'titulo' => $titulo ?? 'Diferencias de costo de compra',
    'subtitulo' => $subtitulo ?? '',
    'pdf' => true,
    'puede_ver_recepcion' => false,
])
</body>
</html>
