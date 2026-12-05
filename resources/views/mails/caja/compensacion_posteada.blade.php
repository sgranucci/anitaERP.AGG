<p>Se posteó la compensación <strong>{{ $cmp->numeroFormateado() }}</strong>.</p>
<ul>
    <li>Fecha: {{ optional($cmp->fecha)->format('d/m/Y') }}</li>
    <li>Cliente: {{ $cmp->cliente->codigo ?? '' }} — {{ $cmp->cliente->nombre ?? '' }}</li>
    <li>Proveedor: {{ $cmp->proveedor->codigo ?? '' }} — {{ $cmp->proveedor->nombre ?? '' }}</li>
    <li>Importe: {{ number_format((float) $cmp->importe_compensado, 2, ',', '.') }} {{ $cmp->moneda->abreviatura ?? '' }}</li>
    <li>Modo asiento: {{ $cmp->modo_asiento }}</li>
</ul>
<p>Adjuntamos el PDF del comprobante.</p>
