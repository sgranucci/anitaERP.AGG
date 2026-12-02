@php
    use App\Support\Compras\ActividadArcaRetencionGananciaListadoColumnas;
    use App\Support\Compras\ActividadArcaRetencionGananciaListadoFiltros;
    use App\Support\Configuracion\EmpresaLogoArchivo;
    use App\Support\Listado\ListadoAgrupacionSupport;
    use App\Support\Listado\ListadoExportPresentacionSupport;
    use App\Support\Listado\ListadoPdfRapidoSupport;

    $logosCabecera = EmpresaLogoArchivo::logosCabeceraDesdeColeccion($datas ?? collect());
    $etiquetas = $etiquetasColumnas ?? [];
    $campos = ActividadArcaRetencionGananciaListadoFiltros::camposOrdenables();
    $agrupar = ListadoAgrupacionSupport::normalizar($filtros['agrupar'] ?? [], $campos);
    $filasSegmentadas = ListadoAgrupacionSupport::segmentar(
        $datas ?? [],
        $agrupar,
        static fn ($row, string $campo): string => ActividadArcaRetencionGananciaListadoColumnas::valorCelda($row, $campo),
        $etiquetas
    );
    $lotesPdf = ListadoPdfRapidoSupport::lotes($filasSegmentadas);
    $filtrosPdf = $filtros ?? [];
    $filtrosPdf['orden'] = $filtrosPdf['orden'] ?? ($filtrosPdf['sort'] ?? []);
    $subtitulo = ListadoExportPresentacionSupport::subtitulo($filtrosPdf, $etiquetas, $campos);
    $partes = [];
    if (($filtros['tipo_persona'] ?? '') !== '') {
        $partes[] = 'Tipo persona: '.(ActividadArcaRetencionGananciaListadoColumnas::TIPOS_PERSONA[$filtros['tipo_persona']] ?? $filtros['tipo_persona']);
    }
    if (($filtros['retiene'] ?? '') !== '') {
        $partes[] = 'Retiene: '.(ActividadArcaRetencionGananciaListadoColumnas::RETIENE[$filtros['retiene']] ?? $filtros['retiene']);
    }
    if (($filtros['accion'] ?? '') !== '') {
        $partes[] = 'Acción: '.(\App\Models\Compras\Actividad_Arca_Retencion_Ganancia::$enumAccion[$filtros['accion']] ?? $filtros['accion']);
    }
    $activoFiltro = $filtros['activo'] ?? ActividadArcaRetencionGananciaListadoFiltros::ACTIVO_DEFAULT;
    $partes[] = 'Activo: '.($activoFiltro === '' ? 'todos' : ($activoFiltro === '1' ? 'activos' : 'inactivos'));
    $subtitulo = trim(implode(' · ', $partes).($subtitulo !== '' ? ' · '.$subtitulo : ''));
    $totalFilas = is_countable($datas ?? null) ? count($datas) : 0;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Actividades ARCA → Ganancias</title>
    <style>
        body { font-family: DejaVu Sans, Helvetica, Arial, sans-serif; font-size: 8px; color: #1a1a1a; }
        table.data { border-collapse: collapse; width: 100%; table-layout: fixed; margin: 0; page-break-inside: auto; }
        table.data thead { display: table-header-group; }
        table.data td, table.data th { border: 1px solid #cccccc; text-align: left; padding: 2px 3px; vertical-align: top; }
        table.data tbody tr:nth-child(even) td { background: #f5f5f5; }
        table.data thead tr.columnas > th { background-color: #85C1E9; font-size: 7px; font-weight: bold; color: #17202A; }
        table.data td.num { text-align: right; white-space: nowrap; }
        tr.lw-export-grupo td { background: #D6EAF8 !important; font-weight: bold; color: #1B4F72; }
        tr.lw-export-grupo-1 td { background: #EAF2F8 !important; }
        tr.lw-export-total td { font-weight: bold; background: #EAF2F8 !important; }
        .meta { font-size: 8px; color: #444; margin-top: 3px; }
    </style>
</head>
<body>
    @foreach ($lotesPdf as $indiceLote => $lotePdf)
        <table class="data">
            @include('compras.actividad_arca_retencion_ganancia.partials.tabla_listado_export', [
                'filasSegmentadas' => $lotePdf,
                'columnasVisibles' => $columnasVisibles ?? null,
                'etiquetasColumnas' => $etiquetas,
                'resumenTotales' => $indiceLote === count($lotesPdf) - 1 ? ($resumen ?? null) : null,
                'cabeceraPdf' => $indiceLote === 0 ? [
                    'titulo' => 'Actividades ARCA → Ganancias',
                    'subtitulo' => $subtitulo,
                    'logosCabecera' => $logosCabecera,
                    'totalFilas' => $totalFilas,
                ] : null,
            ])
        </table>
    @endforeach
</body>
</html>
