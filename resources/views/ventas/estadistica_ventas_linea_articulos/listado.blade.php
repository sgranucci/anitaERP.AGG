@php
    use App\Support\Configuracion\EmpresaLogoArchivo;
    $nombresEmpresaLogo = $resultado['nombres_empresa'] ?? [];
    if ($nombresEmpresaLogo === [] && ! empty($resultado['nombreempresa'])) {
        $nombresEmpresaLogo = [$resultado['nombreempresa']];
    }
    $coleccionLogo = collect(array_map(
        static fn (string $nombre) => (object) ['nombreempresa' => $nombre],
        $nombresEmpresaLogo,
    ));
    $logosCabecera = EmpresaLogoArchivo::logosCabeceraDesdeColeccion($coleccionLogo);
    $tituloReporte = $titulo ?? 'Estadística de ventas por línea y artículos';
    $subtituloReporte = $subtitulo ?? '';
    $filas = $resultado['filas'] ?? [];
    $totalFilas = count(array_filter($filas, static fn ($f) => ($f['tipo_fila'] ?? '') === 'detalle'));
    $modoComparado = ($resultado['modo'] ?? 'simple') === 'comparado';
    $origenesColumnas = $resultado['origenes_columnas'] ?? [];
    $colspanPdf = $modoComparado ? (4 + (count($origenesColumnas) * 2) + 2) : 6;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>{{ $tituloReporte }}</title>
    <style>
        @page { size: legal landscape; margin: 14mm 8mm 16mm 8mm; }
        body { font-family: DejaVu Sans, Helvetica, Arial, sans-serif; font-size: 8px; color: #1a1a1a; margin: 0; padding: 0; }
        table.data {
            border-collapse: collapse;
            width: 100%;
            table-layout: auto;
        }
        table.data td, table.data th {
            border: 1px solid #cccccc;
            text-align: left;
            padding: 3px 4px;
            vertical-align: top;
            font-size: 8px;
        }
        table.data thead { display: table-header-group; }
        table.data tbody { display: table-row-group; }
        table.data tbody tr:nth-child(even) { background-color: #f5f5f5; }
        table.data thead tr.columnas th {
            background-color: #85C1E9;
            font-weight: bold;
            color: #17202A;
        }
        table.data td.text-right,
        table.data th.text-right { text-align: right; white-space: nowrap; }
        .text-right { text-align: right; white-space: nowrap; }
    </style>
</head>
<body>
    <table class="data">
        <thead>
            @include('includes.reportes.pdf_thead_cabecera', [
                'titulo' => $tituloReporte,
                'subtitulo' => $subtituloReporte,
                'colspan' => $colspanPdf,
                'logosCabecera' => $logosCabecera,
                'totalFilas' => $totalFilas,
            ])
            @if ($modoComparado)
                <tr class="columnas">
                    <th>Cód. línea</th>
                    <th>Línea</th>
                    <th>Artículo</th>
                    <th>Descripción</th>
                    @foreach ($origenesColumnas as $origenCol)
                        <th class="text-right">Cant. {{ \App\Support\Ventas\Ferli\VentaOrigenPuntoventaSupport::etiquetaOrigen($origenCol) }}</th>
                        <th class="text-right">Neto {{ \App\Support\Ventas\Ferli\VentaOrigenPuntoventaSupport::etiquetaOrigen($origenCol) }}</th>
                    @endforeach
                    <th class="text-right">Cant. total</th>
                    <th class="text-right">Neto total</th>
                </tr>
            @else
                <tr class="columnas">
                    <th>Cód. línea</th>
                    <th>Línea</th>
                    <th>Artículo</th>
                    <th>Descripción</th>
                    <th class="text-right">Cantidad</th>
                    <th class="text-right">Neto gravado</th>
                </tr>
            @endif
        </thead>
        <tbody>
            @include('ventas.estadistica_ventas_linea_articulos.partials.tabla_filas', [
                'filas' => $filas,
                'puede_ver_articulo' => false,
                'puede_ver_linea' => false,
                'para_pdf' => true,
                'modo' => $modoComparado ? 'comparado' : 'simple',
                'origenes_columnas' => $origenesColumnas,
            ])
        </tbody>
    </table>
</body>
</html>
