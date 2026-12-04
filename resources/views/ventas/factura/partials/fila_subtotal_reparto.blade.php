@php
    use App\Support\Ventas\FacturaListadoColumnas;
    use App\Support\Ventas\FacturaListadoFiltros;
    use App\Support\Ventas\FacturaListadoSupport;
    use App\Support\Ventas\VentasListadoEtiquetasSupport;
    $conAcciones = $conAcciones ?? false;
    $metaReparto = $metaReparto ?? null;
    $etiqueta = $metaReparto ? FacturaListadoSupport::etiquetaSubtotalReparto($metaReparto) : '';
    $transporteImpresionId = (int) ($metaReparto->transporte_id ?? 0);
    $filtrosImpresion = $filtros ?? [];
    $etiquetaTransporteLc = mb_strtolower(VentasListadoEtiquetasSupport::etiquetaTransporte());
    $cols = $columnasVisibles ?? FacturaListadoColumnas::defaultsVisibles();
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
@if ($metaReparto)
<tr class="factura-subtotal-reparto" bgcolor="#F9E79F"
    style="background-color:#F9E79F !important;font-weight:bold;color:#17202A;">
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
            'totalesResumen' => $metaReparto,
            'etiquetaResumen' => '',
            'mostrarEtiquetaResumen' => false,
        ])
    @endforeach
    @if ($conAcciones)
        @php $styleAccionesAttr = trim((string) ($styleAcciones ?? '')); @endphp
        <td class="lw-col-acciones text-nowrap"
            @if ($styleAccionesAttr !== '')
                style="{{ $styleAccionesAttr }}"
            @endif
        >
            @if (can('listar-factura', false))
                @php
                    $retornoImpresion = FacturaListadoSupport::pathRetornoIndex(
                        FacturaListadoFiltros::paraQueryString($filtrosImpresion)
                    );
                @endphp
                <a href="{{ route('sesion_impresion_reparto', FacturaListadoFiltros::paraImpresionReparto($filtrosImpresion, $transporteImpresionId, false, $retornoImpresion)) }}"
                   class="btn-accion-tabla tooltipsC"
                   title="Imprimir las facturas de este {{ $etiquetaTransporteLc }} (elige copia; respeta el filtro de fechas)">
                    <i class="fa fa-print"></i>
                </a>
                <a href="{{ route('sesion_impresion_reparto', FacturaListadoFiltros::paraImpresionReparto($filtrosImpresion, $transporteImpresionId, false, $retornoImpresion, true)) }}"
                   class="btn-accion-tabla tooltipsC"
                   title="Descargar PDF de las facturas de este {{ $etiquetaTransporteLc }} (originales juntos)">
                    <i class="fas fa-file-pdf text-danger"></i>
                </a>
                <a href="{{ route('sesion_impresion_reparto', FacturaListadoFiltros::paraImpresionReparto($filtrosImpresion, $transporteImpresionId, true, $retornoImpresion)) }}"
                   class="btn-accion-tabla tooltipsC"
                   title="Imprimir solo copias de este {{ $etiquetaTransporteLc }}, sin original (elige copia; respeta el filtro de fechas)">
                    <i class="fa fa-copy"></i>
                </a>
            @endif
        </td>
    @endif
</tr>
@endif
