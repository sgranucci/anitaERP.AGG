@php
    use App\Support\Ventas\VendedorListadoColumnas;
    $catalogo = VendedorListadoColumnas::catalogoActivo();
    $columnas = array_values(array_filter(
        $columnasVisibles ?? VendedorListadoColumnas::defaultsVisibles(),
        static fn ($k) => isset($catalogo[$k]) && ! empty($catalogo[$k]['export'])
    ));
    if ($columnas === []) {
        $columnas = VendedorListadoColumnas::defaultsVisibles();
    }
    $etiquetas = $etiquetasColumnas ?? [];
    $colspan = max(1, count($columnas));
    $cabeceraPdf = $cabeceraPdf ?? null;
    $resumenTotales = $resumenTotales ?? null;
    $decimales = ['comisionventa', 'comisioncobranza'];
@endphp
<thead>
    @if (is_array($cabeceraPdf))
        @include('includes.reportes.pdf_thead_cabecera', array_merge($cabeceraPdf, ['colspan' => $colspan]))
    @endif
    <tr class="columnas">
        @foreach ($columnas as $key)
            <th>{{ $etiquetas[$key] ?? ($catalogo[$key]['label'] ?? $key) }}</th>
        @endforeach
    </tr>
</thead>
<tbody>
    @foreach ($filasSegmentadas ?? [] as $filaVista)
        @if (($filaVista['type'] ?? '') === 'header')
            <tr class="lw-export-grupo lw-export-grupo-{{ (int) ($filaVista['nivel'] ?? 0) }}">
                <td colspan="{{ $colspan }}">
                    {{ $filaVista['label'] ?? '' }}: {{ ($filaVista['valor'] ?? '') !== '' ? $filaVista['valor'] : '(vacío)' }}
                    ({{ number_format((int) ($filaVista['count'] ?? 0), 0, ',', '.') }})
                </td>
            </tr>
        @else
            @php $data = $filaVista['row']; @endphp
            <tr>
                @foreach ($columnas as $key)
                    @php $texto = VendedorListadoColumnas::valorCelda($data, $key); @endphp
                    @if (in_array($key, $decimales, true) && is_numeric($texto))
                        <td class="num">{{ number_format((float) $texto, 2, ',', '.') }}</td>
                    @else
                        <td>{{ $texto }}</td>
                    @endif
                @endforeach
            </tr>
        @endif
    @endforeach
    @if (is_array($resumenTotales))
        <tr class="lw-export-total">
            @foreach ($columnas as $i => $key)
                @if ($i === 0)
                    <td>Total ({{ number_format((int) $resumenTotales['total'], 0, ',', '.') }})</td>
                @else
                    <td></td>
                @endif
            @endforeach
        </tr>
    @endif
</tbody>
