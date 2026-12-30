@php
    $formatearCant = static function ($v) {
        $v = (float) $v;
        $dec = abs($v - round($v)) <= 0.0001 ? 0 : 2;

        return number_format($v, $dec, ',', '.');
    };
    $formatearImp = static fn ($v) => number_format((float) $v, 2, ',', '.');
    $puedeVerArticulo = $puede_ver_articulo ?? false;
    $puedeVerLinea = $puede_ver_linea ?? false;
    $paraPdf = $para_pdf ?? false;
    $paraExport = $para_export ?? false;
    $queryConsulta = ['origen' => 'modal_consulta', 'vista' => 'consulta'];
    $linksActivos = ! $paraPdf && ! $paraExport;
    $modoComparado = ($modo ?? 'simple') === 'comparado';
    $origenesColumnas = $origenes_columnas ?? [];
    $colspanTotal = $modoComparado ? (4 + (count($origenesColumnas) * 2) + 2) : 6;
@endphp
@forelse ($filas as $fila)
    @php $tipo = $fila['tipo_fila'] ?? 'detalle'; @endphp
    @if ($tipo === 'header_origen')
        <tr class="font-weight-bold" style="background-color: #AED6F1;">
            <td colspan="{{ $colspanTotal }}">{{ $fila['origen_etiqueta'] ?? 'Origen' }}</td>
        </tr>
    @elseif ($tipo === 'subtotal_linea')
        <tr class="font-weight-bold" style="background-color: #e9ecef;">
            <td>
                @if ($linksActivos && $puedeVerLinea && (int) ($fila['linea_id'] ?? 0) > 0)
                    <a href="{{ route('editar_linea', array_merge(['id' => $fila['linea_id']], $queryConsulta)) }}"
                       target="_blank" rel="noopener" class="text-primary">
                        {{ $fila['codigolinea'] ?? '' }}
                    </a>
                @else
                    {{ $fila['codigolinea'] ?? '' }}
                @endif
            </td>
            <td>{{ $fila['nombrelinea'] ?? '' }}</td>
            <td colspan="2">Subtotal línea</td>
            @if ($modoComparado)
                @foreach ($origenesColumnas as $origenCol)
                    <td class="text-right">{{ $formatearCant($fila['cantidades'][$origenCol] ?? 0) }}</td>
                    <td class="text-right">{{ $formatearImp($fila['netos'][$origenCol] ?? 0) }}</td>
                @endforeach
            @endif
            <td class="text-right">{{ $formatearCant($fila['cantidad'] ?? 0) }}</td>
            <td class="text-right">{{ $formatearImp($fila['neto_gravado'] ?? 0) }}</td>
        </tr>
    @elseif ($tipo === 'total_origen')
        <tr class="font-weight-bold" style="background-color: #D6EAF8;">
            <td colspan="4">Total {{ $fila['origen_etiqueta'] ?? '' }}</td>
            <td class="text-right">{{ $formatearCant($fila['cantidad'] ?? 0) }}</td>
            <td class="text-right">{{ $formatearImp($fila['neto_gravado'] ?? 0) }}</td>
        </tr>
    @elseif ($tipo === 'total_final')
        <tr class="font-weight-bold" style="background-color: #85C1E9;">
            <td colspan="4">TOTAL</td>
            @if ($modoComparado)
                @foreach ($origenesColumnas as $origenCol)
                    <td class="text-right">{{ $formatearCant($fila['cantidades'][$origenCol] ?? 0) }}</td>
                    <td class="text-right">{{ $formatearImp($fila['netos'][$origenCol] ?? 0) }}</td>
                @endforeach
            @endif
            <td class="text-right">{{ $formatearCant($fila['cantidad'] ?? 0) }}</td>
            <td class="text-right">{{ $formatearImp($fila['neto_gravado'] ?? 0) }}</td>
        </tr>
    @else
        <tr>
            <td>
                @if ($modoComparado)
                    @if ($linksActivos && $puedeVerLinea && (int) ($fila['linea_id'] ?? 0) > 0)
                        <a href="{{ route('editar_linea', array_merge(['id' => $fila['linea_id']], $queryConsulta)) }}"
                           target="_blank" rel="noopener" class="text-primary">
                            {{ $fila['codigolinea'] ?? '' }}
                        </a>
                    @else
                        {{ $fila['codigolinea'] ?? '' }}
                    @endif
                @endif
            </td>
            <td>{{ $modoComparado ? ($fila['nombrelinea'] ?? '') : '' }}</td>
            <td>
                @if ($linksActivos && $puedeVerArticulo && (int) ($fila['articulo_id'] ?? 0) > 0)
                    <a href="{{ route('editar_articulo', array_merge(['id' => $fila['articulo_id']], $queryConsulta)) }}"
                       target="_blank" rel="noopener" class="text-primary">
                        {{ $fila['sku'] ?? '' }}
                    </a>
                @else
                    {{ $fila['sku'] ?? '' }}
                @endif
            </td>
            <td>{{ $fila['descripcion'] ?? '' }}</td>
            @if ($modoComparado)
                @foreach ($origenesColumnas as $origenCol)
                    <td class="text-right">{{ $formatearCant($fila['cantidades'][$origenCol] ?? 0) }}</td>
                    <td class="text-right">{{ $formatearImp($fila['netos'][$origenCol] ?? 0) }}</td>
                @endforeach
            @endif
            <td class="text-right">{{ $formatearCant($fila['cantidad'] ?? 0) }}</td>
            <td class="text-right">{{ $formatearImp($fila['neto_gravado'] ?? 0) }}</td>
        </tr>
    @endif
@empty
    <tr>
        <td colspan="{{ $colspanTotal }}" class="text-center text-muted">Sin registros</td>
    </tr>
@endforelse
