<table>
@if (!empty($reservarFilaLogoExcel))
<tr>
    <td colspan="{{ $colspan }}" style="height: 52px;"></td>
</tr>
@endif
<tr>
    <td colspan="{{ $colspan }}"><strong style="font-size: 16pt;">Listado de listas de precio</strong></td>
</tr>
<tr>
    <td colspan="{{ $colspan }}">Generado {{ date('d/m/Y H:i') }}</td>
</tr>
<thead>
<tr>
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
