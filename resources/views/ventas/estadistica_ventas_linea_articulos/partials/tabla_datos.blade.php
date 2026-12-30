@php
    $modoComparado = ($modo ?? ($resultado['modo'] ?? 'simple')) === 'comparado';
    $origenesColumnas = $origenes_columnas ?? ($resultado['origenes_columnas'] ?? []);
    $etiquetaOrigenCol = static function (string $origen): string {
        return \App\Support\Ventas\Ferli\VentaOrigenPuntoventaSupport::etiquetaOrigen($origen);
    };
@endphp
@if ($modoComparado)
    <thead style="background:#85C1E9;color:#17202A;">
        <tr>
            <th rowspan="2">Cód. línea</th>
            <th rowspan="2">Línea</th>
            <th rowspan="2">Artículo</th>
            <th rowspan="2">Descripción</th>
            @foreach ($origenesColumnas as $origenCol)
                <th colspan="2" class="text-center">{{ $etiquetaOrigenCol($origenCol) }}</th>
            @endforeach
            <th colspan="2" class="text-center">Total</th>
        </tr>
        <tr>
            @foreach ($origenesColumnas as $origenCol)
                <th class="text-right">Cantidad</th>
                <th class="text-right">Neto gravado</th>
            @endforeach
            <th class="text-right">Cantidad</th>
            <th class="text-right">Neto gravado</th>
        </tr>
    </thead>
@else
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
@endif
<tbody>
    @include('ventas.estadistica_ventas_linea_articulos.partials.tabla_filas', [
        'filas' => $filas ?? [],
        'puede_ver_articulo' => $puede_ver_articulo ?? false,
        'puede_ver_linea' => $puede_ver_linea ?? false,
        'para_pdf' => $para_pdf ?? false,
        'para_export' => $para_export ?? false,
        'modo' => $modoComparado ? 'comparado' : 'simple',
        'origenes_columnas' => $origenesColumnas,
    ])
</tbody>
