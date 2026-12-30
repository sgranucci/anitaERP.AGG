@php
    use App\Support\Ventas\FacturacionLocal\RemitoInternoEstadosSupport;
    use App\Support\Ventas\FacturacionLocal\RemitoInternoListadoPresentacionSupport;
    use App\Support\Ventas\FacturacionLocal\RemitoInternoTiposSupport;
@endphp
<table>
	@if (!empty($reservarFilaLogoExcel))
		<tbody>
			<tr>
				<td colspan="10" style="height: 52px;">&#160;</td>
			</tr>
		</tbody>
	@endif
	<tbody>
		<tr>
			<td colspan="10"><h2 style="margin: 0; font-size: 18pt; font-weight: bold;">Listado de remitos internos</h2></td>
		</tr>
	</tbody>
	<thead>
		<tr>
			<th>Tipo</th>
			<th>Nº</th>
			<th>Fecha</th>
			<th>Estado</th>
			<th>Local</th>
			<th>Destinatario</th>
			<th>Depósito</th>
			<th>Artículos</th>
			<th>Forma de pago</th>
			<th>Total</th>
		</tr>
	</thead>
	<tbody>
		@foreach ($datas as $data)
			<tr>
				<td>{{ RemitoInternoTiposSupport::normalizar((string) $data->tipo) }}</td>
				<td>{{ $data->numero }}</td>
				<td>{{ RemitoInternoListadoPresentacionSupport::fechaConHora($data) }}</td>
				<td>{{ RemitoInternoEstadosSupport::etiqueta($data->estado) }}</td>
				<td>{{ trim(($data->localVenta->codigo ?? '').' '.($data->localVenta->nombre ?? '')) }}</td>
				<td>{{ $data->destinatario ?: '' }}</td>
				<td>{{ trim(($data->deposito->codigo ?? '').' '.($data->deposito->nombre ?? '')) }}</td>
				<td>@include('ventas.facturacion_local.remito_interno.partials.export_items_detalle', ['data' => $data, 'separator' => "\n"])</td>
				<td>{{ RemitoInternoListadoPresentacionSupport::textoFormaPago($data) }}</td>
				<td>{{ number_format((float) ($data->total ?? 0), 2, '.', '') }}</td>
			</tr>
		@endforeach
	</tbody>
</table>
