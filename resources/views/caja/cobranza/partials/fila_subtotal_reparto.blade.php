@php
    use App\Support\Caja\CobranzaListadoColumnas;
    use App\Support\Caja\CobranzaListadoSupport;
    use App\Support\Listado\ListadoGrillaConfigSupport as LwGrilla;

    $metaReparto = $metaReparto ?? null;
    $conAcciones = $conAcciones ?? false;
    $cols = $columnasVisibles ?? CobranzaListadoColumnas::defaultsVisibles();
    $etiqueta = $metaReparto ? CobranzaListadoSupport::etiquetaSubtotalReparto($metaReparto) : '';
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
@if ($metaReparto)
<tr class="cobranza-subtotal-reparto" bgcolor="#F9E79F"
    style="background-color:#F9E79F !important;font-weight:bold;color:#17202A;">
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
            $texto = CobranzaListadoColumnas::valorCeldaResumen($keyColumna, $metaReparto);
        @endphp
        <td class="{{ trim($clase.' lw-col') }}" data-col-key="{{ $keyColumna }}">{{ $texto }}</td>
    @endforeach
    @if ($conAcciones)
        <td class="lw-col-acciones"></td>
    @endif
</tr>
@endif
