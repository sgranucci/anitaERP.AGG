@php
    use App\Support\Caja\CobranzaListadoColumnas;

    $totalesRango = $totalesRango ?? null;
    $conAcciones = $conAcciones ?? false;
    $cols = $columnasVisibles ?? CobranzaListadoColumnas::defaultsVisibles();
    $nComp = (int) ($totalesRango->cantidad_comprobantes ?? 0);
    $etiqueta = 'Total del rango — '.($nComp === 1 ? '1 cobranza' : $nComp.' cobranzas');
    $colspanEtiqueta = 0;
    foreach ($cols as $keyCol) {
        if (CobranzaListadoColumnas::esColumnaEtiquetaResumen($keyCol)) {
            $colspanEtiqueta++;
        } else {
            break;
        }
    }
    if ($colspanEtiqueta < 1) {
        $colspanEtiqueta = 1;
    }
    $saltadas = 0;
    $catalogoColumnas = $catalogoColumnas ?? CobranzaListadoColumnas::catalogoActivo();
@endphp
@if ($totalesRango)
<tr class="cobranza-total-rango" bgcolor="#D5F5E3"
    style="background-color:#D5F5E3 !important;font-weight:bold;color:#17202A;">
    @foreach ($cols as $keyColumna)
        @if ($saltadas < $colspanEtiqueta && CobranzaListadoColumnas::esColumnaEtiquetaResumen($keyColumna))
            @if ($saltadas === 0)
                <td colspan="{{ $colspanEtiqueta }}">{{ $etiqueta }}</td>
            @endif
            @php $saltadas++; @endphp
            @continue
        @endif
        @php
            $metaCelda = $catalogoColumnas[$keyColumna] ?? [];
            $clase = (($metaCelda['type'] ?? '') === 'decimal' || $keyColumna === 'monto') ? 'text-right text-nowrap' : '';
            $texto = CobranzaListadoColumnas::valorCeldaResumen($keyColumna, $totalesRango);
        @endphp
        <td class="{{ trim($clase.' lw-col') }}" data-col-key="{{ $keyColumna }}">{{ $texto }}</td>
    @endforeach
    @if ($conAcciones)
        <td class="lw-col-acciones"></td>
    @endif
</tr>
@endif
