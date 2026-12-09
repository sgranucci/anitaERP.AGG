@php
    use App\Support\Configuracion\EmpresaLogoArchivo;
    use App\Support\Listado\ListadoAgrupacionSupport;
    use App\Support\Listado\ListadoExportPresentacionSupport;
    use App\Support\Listado\ListadoPdfRapidoSupport;
    use App\Support\Sueldos\NovedadSueldosListadoColumnas;
    use App\Support\Sueldos\NovedadSueldosListadoFiltros;

    $logosCabecera = EmpresaLogoArchivo::logosCabeceraDesdeColeccion($datas ?? collect());
    $catalogo = NovedadSueldosListadoColumnas::catalogoActivo();
    $etiquetas = $etiquetasColumnas ?? [];
    $columnas = array_values(array_filter(
        $columnasVisibles ?? NovedadSueldosListadoColumnas::defaultsVisibles(),
        static fn ($k) => isset($catalogo[$k]) && ! empty($catalogo[$k]['export'])
    ));
    if ($columnas === []) {
        $columnas = NovedadSueldosListadoColumnas::defaultsVisibles();
    }
    $colspan = max(1, count($columnas));
    $campos = NovedadSueldosListadoFiltros::camposOrdenables();
    $agrupar = ListadoAgrupacionSupport::normalizar($filtros['agrupar'] ?? [], $campos);
    $filasSegmentadas = ListadoAgrupacionSupport::segmentar(
        $datas ?? [],
        $agrupar,
        static fn ($row, string $campo): string => NovedadSueldosListadoColumnas::valorCelda($row, $campo),
        $etiquetas
    );
    $lotesPdf = ListadoPdfRapidoSupport::lotes($filasSegmentadas);
    $filtrosPdf = $filtros ?? [];
    $filtrosPdf['orden'] = $filtrosPdf['orden'] ?? ($filtrosPdf['sort'] ?? []);
    $subtitulo = ListadoExportPresentacionSupport::subtitulo($filtrosPdf, $etiquetas, $campos);
    $totalFilas = is_countable($datas ?? null) ? count($datas) : 0;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
	<meta charset="UTF-8">
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
	<title>Novedades de liquidación</title>
	<style>
		body { font-family: DejaVu Sans, Helvetica, Arial, sans-serif; font-size: 8px; color: #1a1a1a; }
		table.data { border-collapse: collapse; width: 100%; table-layout: fixed; margin: 0; page-break-inside: auto; }
		table.data thead { display: table-header-group; }
		table.data td, table.data th {
			border: 1px solid #cccccc;
			text-align: left;
			padding: 2px 3px;
			vertical-align: top;
			word-wrap: break-word;
		}
		table.data thead tr.columnas > th { background-color: #85C1E9; font-size: 7px; font-weight: bold; color: #17202A; }
		tr.lw-export-grupo td { background: #D6EAF8; font-weight: bold; color: #1B4F72; }
		tr.lw-export-grupo-1 td { background: #EAF2F8; }
		.meta { font-size: 8px; color: #444; margin-top: 3px; }
		.text-right { text-align: right; }
	</style>
</head>
<body>
	@foreach ($lotesPdf as $indiceLote => $lotePdf)
		<table class="data">
			<thead>
				@if ($indiceLote === 0)
					@include('includes.reportes.pdf_thead_cabecera', [
						'titulo' => 'Novedades de liquidación',
						'subtitulo' => $subtitulo,
						'logosCabecera' => $logosCabecera,
						'totalFilas' => $totalFilas,
						'colspan' => $colspan,
					])
				@endif
				<tr class="columnas">
					@foreach ($columnas as $key)
						<th class="{{ NovedadSueldosListadoColumnas::esNumerica($key) ? 'text-right' : '' }}">{{ $etiquetas[$key] ?? ($catalogo[$key]['label'] ?? $key) }}</th>
					@endforeach
				</tr>
			</thead>
			<tbody>
				@foreach ($lotePdf as $filaVista)
					@if (($filaVista['type'] ?? '') === 'header')
						<tr class="lw-export-grupo lw-export-grupo-{{ (int) ($filaVista['nivel'] ?? 0) }}">
							<td colspan="{{ $colspan }}">
								{{ $filaVista['label'] ?? '' }}: {{ $filaVista['valor'] ?? '' }}
								({{ number_format((int) ($filaVista['count'] ?? 0), 0, ',', '.') }})
							</td>
						</tr>
					@else
						@php $data = $filaVista['row']; @endphp
						<tr>
							@foreach ($columnas as $key)
								<td class="{{ NovedadSueldosListadoColumnas::esNumerica($key) ? 'text-right' : '' }}">{{ NovedadSueldosListadoColumnas::valorCelda($data, $key) }}</td>
							@endforeach
						</tr>
					@endif
				@endforeach
			</tbody>
		</table>
	@endforeach
</body>
</html>
