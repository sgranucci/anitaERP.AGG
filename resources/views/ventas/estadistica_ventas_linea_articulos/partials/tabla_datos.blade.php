<thead style="background:#85C1E9;color:#17202A;">
    <tr>
        <th>Cód. línea</th>
        <th>Línea</th>
        <th>Artículo</th>
        <th>Descripción</th>
        <th class="text-right">Cantidad</th>
        <th class="text-right">Neto gravado</th>
    </tr>
</thead>
<tbody>
    @include('ventas.estadistica_ventas_linea_articulos.partials.tabla_filas', [
        'filas' => $filas ?? [],
        'puede_ver_articulo' => $puede_ver_articulo ?? false,
        'puede_ver_linea' => $puede_ver_linea ?? false,
        'para_pdf' => $para_pdf ?? false,
        'para_export' => $para_export ?? false,
    ])
</tbody>
