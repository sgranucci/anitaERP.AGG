<table>
    @if (!empty($reservarFilaLogoExcel))
        <tbody>
            <tr>
                <td colspan="4" style="height: 52px;">&#160;</td>
            </tr>
        </tbody>
    @endif
    <tbody>
        <tr>
            <td colspan="4"><strong style="font-size: 16pt;">Listado de grupos de centros de costo</strong></td>
        </tr>
        <tr>
            <td colspan="4">Generado {{ date('d/m/Y H:i') }}</td>
        </tr>
        <tr>
            <td colspan="4">Registros: {{ is_countable($datas) ? count($datas) : 0 }}</td>
        </tr>
    </tbody>
    <thead>
        <tr>
            <th>ID</th>
            <th>C&oacute;digo</th>
            <th>Nombre</th>
            <th>Centros</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($datas as $data)
            <tr>
                <td>{{ $data->id }}</td>
                <td>{{ $data->codigo }}</td>
                <td>{{ $data->nombre }}</td>
                <td>{{ (int) ($data->cantidad_centros ?? 0) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
