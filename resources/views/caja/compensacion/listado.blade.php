@php
    use App\Support\Configuracion\EmpresaLogoArchivo;
    $logosCabecera = EmpresaLogoArchivo::logosCabeceraDesdeColeccion($datas);
    $totalFilas = is_countable($datas) ? count($datas) : 0;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Compensaciones</title>
    <style>
        @page { size: legal landscape; margin: 14mm 8mm 16mm 8mm; }
        body { font-family: DejaVu Sans, Helvetica, Arial, sans-serif; font-size: 8px; color: #1a1a1a; margin: 0; padding: 0; }
        table.data { border-collapse: collapse; width: 100%; table-layout: fixed; }
        table.data td, table.data th {
            border: 1px solid #cccccc;
            text-align: left;
            padding: 3px;
            vertical-align: top;
            word-wrap: break-word;
        }
        table.data thead { display: table-header-group; }
        table.data tbody tr:nth-child(even) { background-color: #f5f5f5; }
        table.data thead tr.columnas > th {
            background-color: #85C1E9;
            color: #17202A;
            font-size: 7px;
            font-weight: bold;
        }
        .text-right { text-align: right; }
    </style>
</head>
<body>
    <table class="data">
        <thead>
            @include('includes.reportes.pdf_thead_cabecera', [
                'titulo' => 'Compensaciones cliente-proveedor',
                'subtitulo' => $subtitulo ?? '',
                'colspan' => 9,
                'logosCabecera' => $logosCabecera,
                'totalFilas' => $totalFilas,
            ])
            <tr class="columnas">
                <th>N&uacute;mero</th>
                <th>Fecha</th>
                <th>Cliente</th>
                <th>Proveedor</th>
                <th class="text-right">Importe</th>
                <th>Mon</th>
                <th>Modo</th>
                <th>Estado</th>
                <th>Empresa</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($datas as $row)
                <tr>
                    <td>{{ $row->numeroFormateado() }}</td>
                    <td>{{ optional($row->fecha)->format('d/m/Y') }}</td>
                    <td>{{ ($row->cliente->codigo ?? '').' — '.($row->cliente->nombre ?? '') }}</td>
                    <td>{{ ($row->proveedor->codigo ?? '').' — '.($row->proveedor->nombre ?? '') }}</td>
                    <td class="text-right">{{ number_format((float) $row->importe_compensado, 2, ',', '.') }}</td>
                    <td>{{ $row->moneda->abreviatura ?? '' }}</td>
                    <td>{{ $row->modo_asiento }}</td>
                    <td>{{ $row->estado }}</td>
                    <td>{{ $row->empresa->nombre ?? '' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
