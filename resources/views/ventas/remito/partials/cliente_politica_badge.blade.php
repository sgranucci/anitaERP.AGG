@php
    $badgePolitica = \App\Support\Ventas\RemitoListadoSupport::badgePoliticaCliente($remito ?? null);
@endphp
@if ($badgePolitica)
    <span class="badge {{ $badgePolitica['clase'] }} ml-1"
          title="{{ $badgePolitica['titulo'] }}">{{ $badgePolitica['etiqueta'] }}</span>
@endif
