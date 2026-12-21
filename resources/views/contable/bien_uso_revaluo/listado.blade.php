@php
    use App\Support\Configuracion\EmpresaLogoArchivo;
    use App\Support\Contable\BienUsoRevaluoColumnas;
    $filas = $resultado['filas'] ?? [];
    $totales = $resultado['totales'] ?? [];
    $meta = $resultado['meta'] ?? [];
    $columnas = BienUsoRevaluoColumnas::definiciones();
    $logosCabecera = EmpresaLogoArchivo::logosCabeceraDesdeColeccion(
        collect($filas)->map(fn ($f) => (object) ['nombreempresa' => $f['nombre_empresa'] ?? ''])
    );
    $titulo = 'Revalúo contable de bienes de uso';
    $subtitulo = BienUsoRevaluoColumnas::subtitulo($meta);
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 5.5px; color: #17202A; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data thead { display: table-header-group; }
        table.data thead tr.columnas > th { background: #85C1E9; color: #17202A; border: 1px solid #cccccc; padding: 2px; font-size: 5.5px; }
        table.data td { border: 1px solid #cccccc; padding: 1px 2px; }
        table.data tbody tr:nth-child(even) { background: #f5f5f5; }
    </style>
</head>
<body>
<table class="data">
    <thead>
        @include('includes.reportes.pdf_thead_cabecera', [
            'titulo' => $titulo,
            'subtitulo' => $subtitulo,
            'colspan' => count($columnas),
            'logosCabecera' => $logosCabecera,
            'totalFilas' => count($filas),
        ])
        @include('contable.bien_uso_revaluo.partials.fila_columnas', ['columnas' => $columnas])
    </thead>
    <tbody>
        @include('contable.bien_uso_revaluo.partials.filas_datos', [
            'columnas' => $columnas,
            'filas' => $filas,
            'totales' => $totales,
            'modo' => 'pdf',
        ])
    </tbody>
</table>
</body>
</html>
