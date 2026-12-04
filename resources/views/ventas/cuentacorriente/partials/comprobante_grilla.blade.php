@php
    use App\Support\Ventas\ClienteCuentacorrienteGrillaSupport;

    $destinoImpresion = ClienteCuentacorrienteGrillaSupport::destinoImpresion($data);
    $urlImpresion = ClienteCuentacorrienteGrillaSupport::urlImpresion($data);
    $puedeImprimir = ClienteCuentacorrienteGrillaSupport::puedeImprimirComprobante($data);
    $destinoEdicion = ClienteCuentacorrienteGrillaSupport::destinoEdicion($data);
    $urlEdicion = ClienteCuentacorrienteGrillaSupport::urlEdicion($data);
    $puedeEditar = ClienteCuentacorrienteGrillaSupport::puedeEditarComprobante($data);
    $esFactura = ($destinoImpresion['tipo'] ?? '') === 'venta';
    $urlPdf = null;
    if ($puedeImprimir && $esFactura) {
        $urlPdf = ClienteCuentacorrienteGrillaSupport::urlsImpresionSoloFactura((int) $destinoImpresion['id'])['pdf'] ?? null;
    } elseif ($puedeImprimir) {
        $urlPdf = $urlImpresion;
    }
@endphp
@if ($puedeEditar && $urlEdicion)
    <a href="{{ $urlEdicion }}"
       class="text-primary js-erp-workspace"
       data-ws-modo="edit"
       data-ws-id="cc-{{ $data->id }}"
       data-ws-titulo="{{ $destinoEdicion['titulo'] ?? 'Editar comprobante' }}"
       data-ws-meta="{{ $etiquetaComprobante }}"
       data-ws-edit="{{ $urlEdicion }}"
       @if ($urlPdf)
           data-ws-pdf="{{ $urlPdf }}"
       @endif
       title="{{ $destinoEdicion['titulo'] ?? 'Abrir el comprobante' }}">
        {{ $etiquetaComprobante }}
    </a>
@elseif ($puedeImprimir && $urlImpresion)
    <a href="{{ $urlImpresion }}"
       class="text-primary js-erp-workspace"
       data-ws-modo="pdf"
       data-ws-id="cc-{{ $data->id }}"
       data-ws-titulo="{{ $destinoImpresion['titulo'] ?? 'Imprimir comprobante' }}"
       data-ws-meta="{{ $etiquetaComprobante }}"
       data-ws-pdf="{{ $urlImpresion }}"
       title="{{ $destinoImpresion['titulo'] ?? 'Imprimir comprobante' }}">
        {{ $etiquetaComprobante }}
    </a>
@else
    {{ $etiquetaComprobante }}
@endif
@if ((int) ($data->cobranza_id ?? 0) === 0 && (int) ($data->venta_id ?? 0) > 0 && ! empty($data->ventas->lugarentrega))
    <br><small class="text-muted">Entrega: {{ $data->ventas->lugarentrega }}</small>
@endif
