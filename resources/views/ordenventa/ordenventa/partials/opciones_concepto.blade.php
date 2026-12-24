@php
    $conceptoSelId = (int) ($conceptoSelId ?? 0);
@endphp
@foreach(($concepto_ordenventa_query ?? []) as $value)
    @php
        $ivaConcepto = \App\Support\Ordenventa\ConceptoOrdenventaIvaSupport::desdeConcepto($value);
        $ivaEtiqueta = \App\Support\Ordenventa\ConceptoOrdenventaIvaSupport::etiqueta($value);
    @endphp
    <option value="{{ $value->id }}"
        data-tipo-iva="{{ $ivaConcepto['tratamiento_fiscal'] === 'nogravado' ? 'nogravado' : $ivaConcepto['impuesto_id'] }}"
        data-tipo-iva-label="{{ $ivaEtiqueta }}"
        {{ $conceptoSelId === (int) $value->id ? 'selected' : '' }}>{{ $value->nombre }}</option>
@endforeach
