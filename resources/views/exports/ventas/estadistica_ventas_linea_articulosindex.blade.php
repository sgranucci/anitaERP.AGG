@php
    $filas = $resultado['filas'] ?? [];
    $esExcel = ! empty($esExcel);
    $formatoNumero = $formatoNumero ?? \App\Support\Export\ExcelFormatoNumero::preferenciaGlobal();
    $autoExcelNum = \App\Support\Export\ExcelFormatoNumero::esAuto($formatoNumero);
    $modoComparado = ($resultado['modo'] ?? 'simple') === 'comparado';
    $origenesColumnas = $resultado['origenes_columnas'] ?? [];
    $colspan = $modoComparado ? (4 + (count($origenesColumnas) * 2) + 2) : 6;
    $fmtCant = static function ($v) use ($esExcel, $formatoNumero, $autoExcelNum) {
        $v = (float) $v;
        $dec = abs($v - round($v)) <= 0.0001 ? 0 : 2;
        if ($esExcel && $autoExcelNum) {
            return number_format($v, $dec, '.', '');
        }
        if ($esExcel) {
            return \App\Support\Export\ExcelFormatoNumero::formatearTexto($v, $formatoNumero, $dec);
        }

        return number_format($v, $dec, ',', '.');
    };
    $fmtImp = static function ($v) use ($esExcel, $formatoNumero, $autoExcelNum) {
        $v = (float) $v;
        if ($esExcel && $autoExcelNum) {
            return number_format($v, 2, '.', '');
        }
        if ($esExcel) {
            return \App\Support\Export\ExcelFormatoNumero::formatearTexto($v, $formatoNumero, 2);
        }

        return number_format($v, 2, ',', '.');
    };
@endphp
<table>
    @if (! empty($reservarFilaLogoExcel))
        <tr><td colspan="{{ $colspan }}" style="height: 52px;"></td></tr>
    @endif
    <tr>
        <td colspan="{{ $colspan }}"><strong style="font-size: 16px;">{{ $titulo ?? 'Estadística de ventas por línea y artículos' }}</strong></td>
    </tr>
    <tr>
        <td colspan="{{ $colspan }}">Generado {{ date('d/m/Y H:i') }}</td>
    </tr>
    @if (! empty($subtitulo))
        <tr><td colspan="{{ $colspan }}">{{ $subtitulo }}</td></tr>
    @endif
    <tr>
        <th>Cód. línea</th>
        <th>Línea</th>
        <th>Artículo</th>
        <th>Descripción</th>
        @if ($modoComparado)
            @foreach ($origenesColumnas as $origenCol)
                <th style="text-align: right;">Cant. {{ \App\Support\Ventas\Ferli\VentaOrigenPuntoventaSupport::etiquetaOrigen($origenCol) }}</th>
                <th style="text-align: right;">Neto {{ \App\Support\Ventas\Ferli\VentaOrigenPuntoventaSupport::etiquetaOrigen($origenCol) }}</th>
            @endforeach
            <th style="text-align: right;">Cant. total</th>
            <th style="text-align: right;">Neto total</th>
        @else
            <th style="text-align: right;">Cantidad</th>
            <th style="text-align: right;">Neto gravado</th>
        @endif
    </tr>
    @foreach ($filas as $fila)
        @php $tipo = $fila['tipo_fila'] ?? 'detalle'; @endphp
        @if ($tipo === 'header_origen')
            <tr>
                <td colspan="{{ $colspan }}"><strong>{{ $fila['origen_etiqueta'] ?? 'Origen' }}</strong></td>
            </tr>
        @elseif ($tipo === 'subtotal_linea')
            <tr>
                <td>{{ $fila['codigolinea'] ?? '' }}</td>
                <td>{{ $fila['nombrelinea'] ?? '' }}</td>
                <td colspan="2"><strong>Subtotal línea</strong></td>
                @if ($modoComparado)
                    @foreach ($origenesColumnas as $origenCol)
                        <td style="text-align: right;">{{ $fmtCant($fila['cantidades'][$origenCol] ?? 0) }}</td>
                        <td style="text-align: right;">{{ $fmtImp($fila['netos'][$origenCol] ?? 0) }}</td>
                    @endforeach
                @endif
                <td style="text-align: right;">{{ $fmtCant($fila['cantidad'] ?? 0) }}</td>
                <td style="text-align: right;">{{ $fmtImp($fila['neto_gravado'] ?? 0) }}</td>
            </tr>
        @elseif ($tipo === 'total_origen')
            <tr>
                <td colspan="4"><strong>Total {{ $fila['origen_etiqueta'] ?? '' }}</strong></td>
                <td style="text-align: right;">{{ $fmtCant($fila['cantidad'] ?? 0) }}</td>
                <td style="text-align: right;">{{ $fmtImp($fila['neto_gravado'] ?? 0) }}</td>
            </tr>
        @elseif ($tipo === 'total_final')
            <tr>
                <td colspan="4"><strong>TOTAL</strong></td>
                @if ($modoComparado)
                    @foreach ($origenesColumnas as $origenCol)
                        <td style="text-align: right;">{{ $fmtCant($fila['cantidades'][$origenCol] ?? 0) }}</td>
                        <td style="text-align: right;">{{ $fmtImp($fila['netos'][$origenCol] ?? 0) }}</td>
                    @endforeach
                @endif
                <td style="text-align: right;">{{ $fmtCant($fila['cantidad'] ?? 0) }}</td>
                <td style="text-align: right;">{{ $fmtImp($fila['neto_gravado'] ?? 0) }}</td>
            </tr>
        @else
            <tr>
                <td>{{ $modoComparado ? ($fila['codigolinea'] ?? '') : '' }}</td>
                <td>{{ $modoComparado ? ($fila['nombrelinea'] ?? '') : '' }}</td>
                <td>{{ $fila['sku'] ?? '' }}</td>
                <td>{{ $fila['descripcion'] ?? '' }}</td>
                @if ($modoComparado)
                    @foreach ($origenesColumnas as $origenCol)
                        <td style="text-align: right;">{{ $fmtCant($fila['cantidades'][$origenCol] ?? 0) }}</td>
                        <td style="text-align: right;">{{ $fmtImp($fila['netos'][$origenCol] ?? 0) }}</td>
                    @endforeach
                @endif
                <td style="text-align: right;">{{ $fmtCant($fila['cantidad'] ?? 0) }}</td>
                <td style="text-align: right;">{{ $fmtImp($fila['neto_gravado'] ?? 0) }}</td>
            </tr>
        @endif
    @endforeach
</table>
