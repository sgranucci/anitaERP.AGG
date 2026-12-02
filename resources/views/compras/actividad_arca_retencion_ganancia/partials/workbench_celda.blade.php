@php
    use App\Models\Compras\Actividad_Arca_Retencion_Ganancia;
    use App\Support\Compras\ActividadArcaRetencionGananciaListadoColumnas;
    use App\Support\Listado\ListadoGrillaConfigSupport as LwGrilla;
    $metaCelda = ActividadArcaRetencionGananciaListadoColumnas::catalogoActivo()[$key] ?? [];
    $alineaCfg = $cfg['alinea'] ?? ($metaCelda['alinea'] ?? null);
    $clase = $alineaCfg ? LwGrilla::claseAlineacion($alineaCfg) : '';
    $texto = ActividadArcaRetencionGananciaListadoColumnas::valorCelda($data, $key);
@endphp
<td class="{{ trim($clase.' lw-col') }}"
    @if (! empty($styleCol)) style="{{ $styleCol }}" @endif
    title="{{ $texto }}">
    @switch($key)
        @case('actividad_id')
            <strong class="text-nowrap">{{ $texto }}</strong>
            @break
        @case('retiene')
            <span class="badge {{ $data->retiene === Actividad_Arca_Retencion_Ganancia::RETIENE_SI ? 'badge-success' : 'badge-secondary' }}">{{ $texto }}</span>
            @break
        @case('accion')
            <span class="badge {{ $data->accion === Actividad_Arca_Retencion_Ganancia::ACCION_ALTA_PENDIENTE ? 'badge-warning' : 'badge-light border' }}">{{ $texto }}</span>
            @break
        @case('activo')
            <span class="badge {{ $data->activo ? 'badge-success' : 'badge-danger' }}">{{ $texto }}</span>
            @break
        @default
            <span class="lw-celda-texto">{{ $texto }}</span>
    @endswitch
</td>
