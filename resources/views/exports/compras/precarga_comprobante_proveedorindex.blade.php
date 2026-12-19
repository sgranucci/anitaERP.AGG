@php
    use App\Support\Compras\PrecargaComprobanteEstados;
    use App\Support\Compras\PrecargaComprobanteOrigenEntrada;
@endphp
<table>
	@if (!empty($reservarFilaLogoExcel))
		<tbody>
			<tr>
				<td colspan="11" style="height: 52px;">&#160;</td>
			</tr>
		</tbody>
	@endif
	<tbody>
		<tr>
			<td colspan="11"><h2 style="margin: 0; font-size: 18pt; font-weight: bold;">Listado de precarga de comprobantes de proveedores</h2></td>
		</tr>
	</tbody>
	<thead>
		<tr>
			<th>ID</th>
			<th>Empresa</th>
			<th>Proveedor</th>
			<th>Tipo de comprobante</th>
			<th>N&uacute;mero</th>
			<th>Fecha</th>
			<th>Fecha Email</th>
			<th>N&uacute;mero de OC</th>
			<th>Total</th>
			<th>Estado</th>
			<th>Origen</th>
		</tr>
	</thead>
	<tbody>
		@foreach ($datas as $data)
			@php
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
				<td>{{ (float) ($data->total ?? 0) }}</td>
				<td>{{ PrecargaComprobanteEstados::etiquetaRegistro((string) ($data->estado ?? '')) }}</td>
				<td>{{ PrecargaComprobanteOrigenEntrada::etiqueta($data->origen_entrada ?? null) }}</td>
			</tr>
		@endforeach
	</tbody>
</table>
