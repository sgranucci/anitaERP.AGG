@php
    use App\Support\Stock\RecepcionProveedorEstados;
    use App\Support\Stock\RecepcionProveedorListadoColumnas;
    use App\Support\Stock\RecepcionProveedorListadoFiltros;
    use App\Support\Configuracion\EmpresaLogoArchivo;
    use App\Support\Listado\ListadoAgrupacionSupport;
    use App\Support\Listado\ListadoExportPresentacionSupport;
    use App\Support\Listado\ListadoPdfRapidoSupport;

    $datas = $coleccion ?? collect();
    $logosCabecera = EmpresaLogoArchivo::logosCabeceraDesdeColeccion($datas ?? collect());
    $etiquetas = $etiquetasColumnas ?? [];
    $campos = RecepcionProveedorListadoFiltros::camposOrdenables();
    $agrupar = ListadoAgrupacionSupport::normalizar($filtros['agrupar'] ?? [], $campos);
    $filasSegmentadas = ListadoAgrupacionSupport::segmentar(
        $datas ?? [],
        $agrupar,
        static fn ($row, string $campo): string => RecepcionProveedorListadoColumnas::valorCelda($row, $campo),
        $etiquetas
    );
    $lotesPdf = ListadoPdfRapidoSupport::lotes($filasSegmentadas);
    $filtrosPdf = $filtros ?? [];
    $filtrosPdf['orden'] = $filtrosPdf['orden'] ?? ($filtrosPdf['sort'] ?? []);
    $subtitulo = ListadoExportPresentacionSupport::subtitulo($filtrosPdf, $etiquetas, $campos);
    $estado = (string) ($filtros['estado'] ?? '');
    if ($estado !== '' && $estado !== RecepcionProveedorEstados::FILTRO_TODOS) {
        $subtitulo = trim('Estado: '.RecepcionProveedorEstados::etiqueta($estado).($subtitulo !== '' ? ' · '.$subtitulo : ''));
    }
    if (($filtros['empresa_scope'] ?? '') === 'todas') {
        $subtitulo = trim('Todas las empresas asignadas'.($subtitulo !== '' ? ' · '.$subtitulo : ''));
    }
    $etiquetaDiffPdf = RecepcionProveedorListadoFiltros::etiquetaDiferencias((array) ($filtros['diferencias'] ?? []));
    if ($etiquetaDiffPdf !== '') {
        $subtitulo = trim('Diferencia: '.$etiquetaDiffPdf.($subtitulo !== '' ? ' · '.$subtitulo : ''));
    }
    $totalFilas = is_countable($datas ?? null) ? count($datas) : 0;
    $columnasPdf = $columnasVisibles ?? null;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Recepciones de proveedores</title>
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
        tr.lw-export-grupo td { background: #D6EAF8; font-weight: bold; color: #1B4F72; }
        tr.lw-export-grupo-1 td { background: #EAF2F8; }
        .meta { font-size: 8px; color: #444; margin-top: 3px; }
    </style>
</head>
<body>
    @foreach ($lotesPdf as $indiceLote => $lotePdf)
        <table class="data">
            @include('stock.recepcion_proveedor.partials.tabla_listado_export', [
                'datas' => $datas ?? [],
                'filasSegmentadas' => $lotePdf,
                'columnasVisibles' => $columnasPdf,
                'etiquetasColumnas' => $etiquetas,
                'cabeceraPdf' => $indiceLote === 0 ? [
                    'titulo' => 'Recepciones de proveedores',
                    'subtitulo' => $subtitulo,
                    'logosCabecera' => $logosCabecera,
                    'totalFilas' => $totalFilas,
                ] : null,
            ])
        </table>
    @endforeach
</body>
</html>
