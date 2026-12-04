@php
    use App\Support\Ventas\FacturaListadoColumnas;
    use App\Support\Ventas\VentasListadoEtiquetasSupport;
    $totalesRango = $totalesRango ?? null;
    $conAcciones = $conAcciones ?? false;
    $cols = $columnasVisibles ?? FacturaListadoColumnas::defaultsVisibles();
    $nComp = (int) ($totalesRango->cantidad_comprobantes ?? 0);
    $etiqueta = 'Total del rango — '
        .($nComp === 1 ? '1 comprobante' : $nComp.' comprobantes')
        .' — '
        .VentasListadoEtiquetasSupport::formatoCantidadConAbreviatura((float) ($totalesRango->kilo ?? 0));
    $colspanEtiqueta = 0;
    foreach ($cols as $keyCol) {
        if (FacturaListadoColumnas::esColumnaEtiquetaResumen($keyCol)) {
            $colspanEtiqueta++;
        } else {
            break;
        }
    }
    if ($colspanEtiqueta < 1) {
        $colspanEtiqueta = 1;
    }
    $saltadas = 0;
@endphp
@if ($totalesRango)
<tr class="factura-total-rango" bgcolor="#D5F5E3"
    style="background-color:#D5F5E3 !important;font-weight:bold;color:#17202A;">
    @foreach ($cols as $keyColumna)
        @if ($saltadas < $colspanEtiqueta && FacturaListadoColumnas::esColumnaEtiquetaResumen($keyColumna))
            @if ($saltadas === 0)
                <td colspan="{{ $colspanEtiqueta }}">{{ $etiqueta }}</td>
            @endif
            @php $saltadas++; @endphp
            @continue
        @endif
        @include('ventas.factura.partials.workbench_celda_resumen', [
            'key' => $keyColumna,
            'totalesResumen' => $totalesRango,
            'etiquetaResumen' => '',
            'mostrarEtiquetaResumen' => false,
        ])
    @endforeach
    @if ($conAcciones)
        @php $styleAccionesAttr = trim((string) ($styleAcciones ?? '')); @endphp
        <td class="lw-col-acciones"
            @if ($styleAccionesAttr !== '')
                style="{{ $styleAccionesAttr }}"
            @endif
        ></td>
    @endif
</tr>
@endif
