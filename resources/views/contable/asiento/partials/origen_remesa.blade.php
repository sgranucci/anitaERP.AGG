@php
    use App\Support\Contable\AsientoOrigenProcesoSupport;

    $chips = AsientoOrigenProcesoSupport::enlacesOrigen($data ?? []);
    $origenBloqueaEdicion = AsientoOrigenProcesoSupport::bloqueaEdicion($data ?? []);
    $origenConservaMonto = \App\Support\Contable\AsientoMontoOriginalSubsistemaSupport::aplica($data ?? []);
    $totalOriginalOrigen = $origenConservaMonto
        ? \App\Support\Contable\AsientoMontoOriginalSubsistemaSupport::totalesDesdeMovimientos(
            is_object($data ?? null) ? ($data->asiento_movimientos ?? []) : []
        )
        : ['debe_pesos' => 0.0];
@endphp
@if ($chips !== [])
{{-- pe-auto: el tab-content puede ir con pe-none; el link al origen tiene que seguir clickeable --}}
<div class="alert {{ $origenBloqueaEdicion ? 'alert-warning' : 'alert-info' }} border mb-3 py-2 px-3 pe-auto" id="asiento-origen-proceso" style="pointer-events: auto;">
    <div class="d-flex flex-wrap align-items-center" style="gap: .5rem 1rem;">
        <span class="small font-weight-bold">
            @if ($origenBloqueaEdicion)
                <i class="fa fa-lock mr-1"></i>Origen del asiento — solo lectura desde Contable
            @else
                <i class="fa fa-link mr-1"></i>Origen del asiento
            @endif
        </span>
        @foreach ($chips as $chip)
            @if (! empty($chip['url']))
                <a href="{{ $chip['url'] }}" class="text-primary font-weight-bold" target="_blank" rel="noopener">
                    {{ $chip['label'] }}
                    <i class="fa fa-external-link-alt fa-xs ml-1"></i>
                </a>
            @else
                <span>{{ $chip['label'] }}</span>
            @endif
        @endforeach
        <span class="small ml-auto">
            @if ($origenBloqueaEdicion)
                Para cambiar importes o cuentas abr&iacute; la operaci&oacute;n de origen.
            @else
                Se puede corregir cuentas, centros y detalle desde Contable. El monto total original (Debe {{ number_format((float) $totalOriginalOrigen['debe_pesos'], 2, ',', '.') }}) no se puede cambiar. Para revertir o borrar us&aacute; la operaci&oacute;n de origen.
            @endif
        </span>
    </div>
</div>
@endif
