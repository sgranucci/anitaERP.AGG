@php
    use App\Support\Ventas\FacturacionLocal\RemitoInternoListadoPresentacionSupport;
    $lineasTexto = RemitoInternoListadoPresentacionSupport::textosLineas($data);
    $separator = $separator ?? "\n";
@endphp
@if ($lineasTexto === [])
    —
@else
    {!! implode($separator, array_map(static fn ($t) => e($t), $lineasTexto)) !!}
@endif
