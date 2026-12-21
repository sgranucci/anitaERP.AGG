<table>
	@php
		$muestraOrigenEmision = \Illuminate\Support\Facades\Schema::hasColumn('puntoventa', 'origen_emision');
		$colsExcel = $muestraOrigenEmision ? 11 : 10;
	@endphp
	@if (!empty($reservarFilaLogoExcel))
		<tbody>
			<tr>
				<td colspan="{{ $colsExcel }}" style="height: 52px;">&#160;</td>
			</tr>
		</tbody>
	@endif
	<tbody>
		<tr>
			<td colspan="{{ $colsExcel }}"><h2 style="margin: 0; font-size: 18pt; font-weight: bold;">Puntos de venta</h2></td>
		</tr>
	</tbody>
	<thead>
		<tr>
			<th>ID</th>
			<th>Nombre</th>
			<th>Código</th>
			<th>Empresa</th>
			<th>Domicilio</th>
			<th>Localidad</th>
			<th>Provincia</th>
			<th>Modo facturación</th>
			@if ($muestraOrigenEmision)
			<th>Origen de emisión</th>
			@endif
			<th>IVA ventas</th>
			<th>Estado</th>
		</tr>
	</thead>
	<tbody>
		@foreach ($datas as $data)
			<tr>
				<td>{{ $data->id }}</td>
				<td>{{ $data->nombre }}</td>
				<td>{{ $data->codigo }}</td>
				<td>{{ $data->empresas->nombre ?? '' }}</td>
				<td>{{ $data->domicilio }}</td>
				<td>{{ $data->localidades->nombre ?? '' }}</td>
				<td>{{ $data->provincias->nombre ?? '' }}</td>
				<td>{{ \App\Models\Ventas\Puntoventa::$enumModoFacturacion[$data->modofacturacion] ?? $data->modofacturacion }}</td>
				@if ($muestraOrigenEmision)
				<td>{{ \App\Models\Ventas\Puntoventa::$enumOrigenEmision[$data->origen_emision ?? 'erp'] ?? ($data->origen_emision ?: 'Origen ERP') }}</td>
				@endif
				<td>{{ ! empty($data->iva_ventas) ? 'Sí' : 'No' }}</td>
				<td>{{ \App\Models\Ventas\Puntoventa::$enumEstado[$data->estado] ?? $data->estado }}</td>
			</tr>
		@endforeach
	</tbody>
</table>
