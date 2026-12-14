@php
    use App\Support\Listado\ListadoGrillaConfigSupport as LwGrilla;
    use App\Support\Sueldos\NovedadSueldosCatalogo;
    use App\Support\Sueldos\NovedadSueldosListadoColumnas;

    $metaCelda = NovedadSueldosListadoColumnas::catalogoActivo()[$key] ?? [];
    $alineaCfg = $cfg['alinea'] ?? ($metaCelda['alinea'] ?? null);
    $clase = $alineaCfg ? LwGrilla::claseAlineacion($alineaCfg) : '';
    $texto = NovedadSueldosListadoColumnas::valorCelda($data, $key);
@endphp
<td class="{{ trim($clase.' lw-col') }}"
    @if (! empty($styleCol)) style="{{ $styleCol }}" @endif
    title="{{ $texto }}">
    @switch($key)
        @case('valor1')
        @case('valor2')
            <span class="text-nowrap">{{ $texto }}</span>
            @break
        @case('estado')
            @php
                $badgeEstado = NovedadSueldosCatalogo::normalizarEstado($data->estado ?? null) === NovedadSueldosCatalogo::ESTADO_ANULADA
                    ? 'badge-secondary'
                    : 'badge-primary';
            @endphp
            <span class="badge {{ $badgeEstado }}">{{ $texto }}</span>
            @break
        @case('situacion')
            @php
                $badgeSituacion = match (NovedadSueldosCatalogo::codigoSituacion($data)) {
                    NovedadSueldosCatalogo::SITUACION_LIQUIDADA => 'badge-success',
                    NovedadSueldosCatalogo::SITUACION_VIGENTE => 'badge-info',
                    NovedadSueldosCatalogo::SITUACION_ANULADA => 'badge-secondary',
                    default => 'badge-warning',
                };
            @endphp
            <span class="badge {{ $badgeSituacion }}">{{ $texto }}</span>
            @break
        @case('vigencia')
            @if (empty($data->fecha_desde))
                <span class="text-muted small">{{ $texto }}</span>
            @else
                <span class="small text-nowrap">{{ $texto }}</span>
            @endif
            @break
        @default
            <span class="lw-celda-texto">{{ $texto }}</span>
    @endswitch
</td>
