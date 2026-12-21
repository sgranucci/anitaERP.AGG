@php $colspan = count($columnas); @endphp
<table>
    @if (!empty($reservarFilaLogoExcel))
        <tr>
            <td colspan="{{ $colspan }}" style="height: 52px;"></td>
        </tr>
    @endif
    <tr>
        <td colspan="{{ $colspan }}"><strong>Revalúo contable de bienes de uso</strong></td>
    </tr>
    <tr>
        <td colspan="{{ $colspan }}">Generado {{ date('d/m/Y H:i') }}</td>
    </tr>
    <tr>
        <td colspan="{{ $colspan }}">{{ $subtitulo }}</td>
    </tr>
    <tr>
        <td colspan="{{ $colspan }}">{{ count($filas) }} bienes</td>
    </tr>
    @include('contable.bien_uso_revaluo.partials.fila_columnas', ['columnas' => $columnas])
    @include('contable.bien_uso_revaluo.partials.filas_datos', [
        'columnas' => $columnas,
        'filas' => $filas,
        'totales' => $totales,
        'modo' => 'excel',
    ])
</table>
