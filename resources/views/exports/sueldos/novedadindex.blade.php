@php
    use App\Support\Sueldos\NovedadSueldosListadoColumnas;
    $catalogo = NovedadSueldosListadoColumnas::catalogoActivo();
    $columnas = $columnasVisibles ?? NovedadSueldosListadoColumnas::defaultsVisibles();
    $columnas = array_values(array_filter(
        $columnas,
        static fn ($k) => isset($catalogo[$k]) && ! empty($catalogo[$k]['export'])
    ));
    if ($columnas === []) {
        $columnas = NovedadSueldosListadoColumnas::defaultsVisibles();
    }
    $etiquetas = $etiquetasColumnas ?? [];
    $colspan = max(1, count($columnas));
@endphp
<table>
	@if (!empty($reservarFilaLogoExcel))
		<tbody>
			<tr>
				<td colspan="{{ $colspan }}" style="height: 52px;">&#160;</td>
			</tr>
		</tbody>
	@endif
	<tbody>
		<tr>
			<td colspan="{{ $colspan }}"><h2 style="margin: 0; font-size: 18pt; font-weight: bold;">Novedades de liquidaci&oacute;n</h2></td>
		</tr>
		@if (!empty($subtitulo))
			<tr>
				<td colspan="{{ $colspan }}">{{ $subtitulo }}</td>
			</tr>
		@endif
	</tbody>
	<thead>
		<tr>
			@foreach ($columnas as $key)
				<th>{{ $etiquetas[$key] ?? ($catalogo[$key]['label'] ?? $key) }}</th>
			@endforeach
		</tr>
	</thead>
	<tbody>
		@foreach ($datas as $data)
			<tr>
				@foreach ($columnas as $key)
					@php
						$metaCol = $catalogo[$key] ?? [];
						$crudo = $data->{(string) ($metaCol['attr'] ?? $key)} ?? null;
					@endphp
					@if (NovedadSueldosListadoColumnas::esNumerica($key) && $crudo !== null && $crudo !== '')
						<td>{{ (float) $crudo }}</td>
					@else
						<td>{{ NovedadSueldosListadoColumnas::valorCelda($data, $key) }}</td>
					@endif
				@endforeach
			</tr>
		@endforeach
	</tbody>
</table>
