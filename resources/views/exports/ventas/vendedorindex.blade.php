@php
    use App\Support\Ventas\VendedorListadoColumnas;
    $catalogo = VendedorListadoColumnas::catalogoActivo();
    $columnas = $columnasVisibles ?? VendedorListadoColumnas::defaultsVisibles();
    $etiquetas = $etiquetasColumnas ?? [];
    $colspan = max(1, count($columnas));
    $decimales = ['comisionventa', 'comisioncobranza'];
    $valorExport = static function ($data, string $key) use ($decimales): string {
        $texto = VendedorListadoColumnas::valorCelda($data, $key);
        if (in_array($key, $decimales, true) && is_numeric($texto)) {
            return number_format((float) $texto, 2, '.', '');
        }

        return $texto;
    };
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
			<td colspan="{{ $colspan }}"><h2 style="margin: 0; font-size: 18pt; font-weight: bold;">Vendedores</h2></td>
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
		@foreach ($filasSegmentadas as $filaVista)
			@if (($filaVista['type'] ?? '') === 'header')
				@php $fondoGrupo = (int) ($filaVista['nivel'] ?? 0) === 0 ? '#D6EAF8' : '#EAF2F8'; @endphp
				<tr>
					<td colspan="{{ $colspan }}" style="background-color: {{ $fondoGrupo }}; font-weight: bold;">
						{{ $filaVista['label'] ?? '' }}: {{ ($filaVista['valor'] ?? '') !== '' ? $filaVista['valor'] : '(vacío)' }}
						({{ number_format((int) ($filaVista['count'] ?? 0), 0, ',', '.') }})
					</td>
				</tr>
			@else
				@php $data = $filaVista['row']; @endphp
				<tr>
					@foreach ($columnas as $key)
						<td>{{ $valorExport($data, $key) }}</td>
					@endforeach
				</tr>
			@endif
		@endforeach
		<tr>
			@foreach ($columnas as $i => $key)
				@if ($i === 0)
					<td style="font-weight: bold;">Total ({{ count($datas) }})</td>
				@else
					<td></td>
				@endif
			@endforeach
		</tr>
	</tbody>
</table>
