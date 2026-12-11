@php
    use App\Support\Configuracion\EmpresaLogoArchivo;
    $logosCabecera = EmpresaLogoArchivo::logosCabeceraDesdeColeccion(collect($filas ?? []));
    $totalFilas = is_countable($filas) ? count($filas) : 0;
    $tituloReporte = $titulo ?? 'Libro de viajantes - Ley 14546 Art.10';
    $subtituloReporte = $subtitulo ?? '';
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>{{ $tituloReporte }}</title>
    <style>
        body { font-family: DejaVu Sans, Helvetica, Arial, sans-serif; font-size: 7px; color: #1a1a1a; line-height: 1.3; }
        table.data { border-collapse: collapse; width: 100%; table-layout: fixed; }
        table.data td, table.data th {
            border: 1px solid #cccccc; text-align: left; padding: 2px 3px; vertical-align: top;
            word-wrap: break-word; font-size: 6.5px;
        }
        table.data tbody tr:nth-child(even) { background-color: #f5f5f5; }
        table.data thead { display: table-header-group; }
        table.data thead tr.columnas { background-color: #85C1E9; }
        table.data thead tr.columnas > th { font-size: 6.5px; font-weight: bold; color: #17202A; }
        .text-right { text-align: right; white-space: nowrap; }
        .font-weight-bold { font-weight: bold; }
    </style>
</head>
<body>
    <table class="data">
        @include('ventas.libro_viajantes.partials.tabla_datos', [
            'filas' => $filas ?? [],
            'titulo' => $tituloReporte,
            'subtitulo' => $subtituloReporte,
            'logosCabecera' => $logosCabecera,
            'para_pdf' => true,
            'puede_ver_venta' => false,
            'puede_ver_cliente' => false,
            'puede_ver_cobranza' => false,
            'puede_ver_vendedor' => false,
        ])
    </table>
</body>
</html>
