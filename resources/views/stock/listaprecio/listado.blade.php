@php
    use App\Support\Configuracion\EmpresaLogoArchivo;
    $logosCabecera = EmpresaLogoArchivo::logosCabeceraDesdeColeccion($datas);
    $totalFilas = is_countable($datas) ? count($datas) : 0;
    $colspan = !empty($esFerli) ? 8 : 5;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
	<meta charset="UTF-8">
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
	<title>Listas de precio</title>
	<style>
		body { font-family: DejaVu Sans, Helvetica, Arial, sans-serif; font-size: 8px; color: #1a1a1a; }
		table.data { border-collapse: collapse; width: 100%; table-layout: fixed; margin: 0; }
		table.data thead { display: table-header-group; }
		table.data td, table.data th {
			border: 1px solid #cccccc;
			text-align: left;
			padding: 3px;
			vertical-align: top;
			word-wrap: break-word;
		}
		table.data tbody tr:nth-child(even) { background-color: #f5f5f5; }
		table.data thead tr.columnas > th {
			background-color: #85C1E9;
			font-size: 7px;
			font-weight: bold;
			color: #17202A;
		}
	</style>
</head>
<body>
	<table class="data">
		<thead>
			@include('includes.reportes.pdf_thead_cabecera', [
				'titulo' => 'Listado de listas de precio',
				'subtitulo' => '',
				'colspan' => $colspan,
				'logosCabecera' => $logosCabecera,
				'totalFilas' => $totalFilas,
			])
			<tr class="columnas">
				<th>ID</th>
				<th>Nombre</th>
				<th>Fórmula</th>
				<th>Incluye impuesto</th>
				<th>Código</th>
				@if (!empty($esFerli))
					<th>Desde talle</th>
					<th>Hasta talle</th>
					<th>Tipo numeración</th>
				@endif
			</tr>
		</thead>
		<tbody>
			@foreach ($datas as $data)
				<tr>
					<td>{{ $data->id }}</td>
					<td>{{ $data->nombre }}</td>
					<td>{{ $data->formula }}</td>
					<td>{{ (string) $data->incluyeimpuesto === '1' ? 'S' : 'N' }}</td>
					<td>{{ $data->codigo }}</td>
					@if (!empty($esFerli))
						<td>{{ $data->desdetalle }}</td>
						<td>{{ $data->hastatalle }}</td>
						<td>{{ $data->tiposnumeracion->nombre ?? '' }}</td>
					@endif
				</tr>
			@endforeach
		</tbody>
	</table>
</body>
</html>
