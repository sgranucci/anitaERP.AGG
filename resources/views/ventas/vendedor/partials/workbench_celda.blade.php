@php
    use App\Support\Listado\ListadoGrillaConfigSupport as LwGrilla;
    use App\Support\Ventas\VendedorListadoColumnas;
    use App\Support\Ventas\VendedorListadoFiltros;

    $metaCelda = VendedorListadoColumnas::catalogoActivo()[$key] ?? [];
    $alineaCfg = $cfg['alinea'] ?? ($metaCelda['alinea'] ?? null);
    if (! $alineaCfg && in_array($key, ['comisionventa', 'comisioncobranza'], true)) {
        $alineaCfg = 'derecha';
    }
    $clase = $alineaCfg ? LwGrilla::claseAlineacion($alineaCfg) : '';
    $texto = VendedorListadoColumnas::valorCelda($data, $key);
@endphp
<td class="{{ trim($clase.' lw-col') }}"
    @if (! empty($styleCol)) style="{{ $styleCol }}" @endif
    title="{{ $texto }}">
    @switch($key)
        @case('id')
            @if ($puedeEditar ?? false)
                <a href="{{ route('editar_vendedor', ['id' => $data->id]) }}" class="text-primary"><strong class="text-nowrap">{{ $texto }}</strong></a>
            @else
                <strong class="text-nowrap">{{ $texto }}</strong>
            @endif
            @break
        @case('estado')
            <span class="badge {{ ($data->estado ?? '') === VendedorListadoFiltros::ESTADO_DEFAULT ? 'badge-success' : 'badge-secondary' }}">{{ $texto }}</span>
            @break
        @case('comisionventa')
        @case('comisioncobranza')
            {{ is_numeric($texto) ? number_format((float) $texto, 2, ',', '.') : $texto }}
            @break
        @default
            <span class="lw-celda-texto">{{ $texto }}</span>
    @endswitch
</td>
