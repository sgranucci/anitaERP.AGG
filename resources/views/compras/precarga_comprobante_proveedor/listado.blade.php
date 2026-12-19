@php
    use App\Support\Compras\PrecargaComprobanteEstados;
    use App\Support\Compras\PrecargaComprobanteOrigenEntrada;
    use App\Support\Configuracion\EmpresaLogoArchivo;
    use App\Support\Listado\ListadoPdfRapidoSupport;

    $logosCabecera = EmpresaLogoArchivo::logosCabeceraDesdeColeccion($precarga);
    $totalFilas = is_countable($precarga) ? count($precarga) : 0;
    $filasSegmentadas = [];
    foreach ($precarga as $row) {
        $filasSegmentadas[] = ['type' => 'row', 'row' => $row];
    }
    $lotesPdf = ListadoPdfRapidoSupport::lotes($filasSegmentadas);
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Precarga de comprobantes de proveedores</title>
    <style>
        body { font-family: DejaVu Sans, Helvetica, Arial, sans-serif; font-size: 8px; color: #1a1a1a; }
        table.data { border-collapse: collapse; width: 100%; table-layout: fixed; margin: 0; page-break-inside: auto; }
        table.data thead { display: table-header-group; }
        table.data td, table.data th {
            border: 1px solid #cccccc;
            text-align: left;
            padding: 2px 3px;
            vertical-align: top;
        }
        table.data thead tr.columnas > th { background-color: #85C1E9; font-size: 7px; font-weight: bold; color: #17202A; }
        table.data tbody tr:nth-child(even) td { background-color: #f5f5f5; }
        .num { text-align: right; }
    </style>
</head>
<body>
    @foreach ($lotesPdf as $indiceLote => $lotePdf)
        <table class="data">
            <thead>
                @if ($indiceLote === 0)
                    @include('includes.reportes.pdf_thead_cabecera', [
                        'titulo' => 'Listado de precarga de comprobantes de proveedores',
                        'subtitulo' => '',
                        'colspan' => 11,
                        'logosCabecera' => $logosCabecera,
                        'totalFilas' => $totalFilas,
                    ])
                @endif
                <tr class="columnas">
                    <th>ID</th>
                    <th>Empresa</th>
                    <th>Proveedor</th>
                    <th>Tipo</th>
                    <th>N&uacute;mero</th>
                    <th>Fecha</th>
                    <th>Fecha Email</th>
                    <th>N&deg; OC</th>
                    <th>Total</th>
                    <th>Estado</th>
                    <th>Origen</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($lotePdf as $filaPdf)
                    @php
                        $data = $filaPdf['row'];
                        $abrevTipo = trim((string) ($data->abreviaturatipotransaccion_compra ?? ''));
                        $nombreTipo = trim((string) ($data->nombretipotransaccion_compra ?? ''));
                        $tipo = $abrevTipo !== '' && $nombreTipo !== ''
                            ? $abrevTipo.' — '.$nombreTipo
                            : ($abrevTipo !== '' ? $abrevTipo : $nombreTipo);
                    @endphp
                    <tr>
                        <td>{{ $data->id }}</td>
                        <td>{{ $data->nombreempresa ?? '' }}</td>
                        <td>{{ $data->nombreproveedor ?? '' }}</td>
                        <td>{{ $tipo }}</td>
                        <td>{{ ($data->letra ?? '').($data->sucursal ?? '').'-'.($data->numerocomprobante ?? '') }}</td>
                        <td>{{ filled($data->fechafactura) ? \Carbon\Carbon::parse($data->fechafactura)->format('d/m/Y') : '' }}</td>
                        <td>{{ filled($data->fecharecepcionemail) ? \Carbon\Carbon::parse($data->fecharecepcionemail)->format('d/m/Y') : '' }}</td>
                        <td>{{ $data->numeroordencompra ?? '' }}</td>
                        <td class="num">{{ number_format((float) ($data->total ?? 0), 2, ',', '.') }}</td>
                        <td>{{ PrecargaComprobanteEstados::etiquetaRegistro((string) ($data->estado ?? '')) }}</td>
                        <td>{{ PrecargaComprobanteOrigenEntrada::etiqueta($data->origen_entrada ?? null) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach
</body>
</html>
