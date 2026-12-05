@php
    use App\Support\Caja\CompensacionListadoColumnas;
    use App\Support\Listado\ListadoGrillaConfigSupport;

    $cfg = $cfg ?? null;
    $alinea = is_array($cfg) ? ($cfg['alinea'] ?? 'izquierda') : ($key === 'importe' ? 'derecha' : 'izquierda');
    $cls = trim(ListadoGrillaConfigSupport::claseAlineacion($alinea).' lw-col');
    $texto = CompensacionListadoColumnas::valorCelda($data, $key);
@endphp
@switch($key)
    @case('id')
    @case('numero')
        <td class="{{ $cls }}" title="{{ $texto }}">
            <a href="{{ route('consultar_compensacion', $data->id) }}" class="text-primary">
                <span class="lw-celda-texto">{{ $texto }}</span>
            </a>
        </td>
        @break
    @case('importe')
        <td class="{{ $cls }} text-nowrap" title="{{ $texto }}">
            <span class="lw-celda-texto">{{ $texto }}</span>
        </td>
        @break
    @default
        <td class="{{ $cls }}"
            @if ($texto !== '')
                title="{{ $texto }}"
            @endif>
            <span class="lw-celda-texto">{{ $texto }}</span>
        </td>
@endswitch
@php
    use App\Support\Caja\CompensacionListadoColumnas;
    use App\Support\Listado\ListadoGrillaConfigSupport;
    $cfg = $cfg ?? null;
    $alinea = is_array($cfg) ? ($cfg['alinea'] ?? 'izquierda') : ($key === 'importe' ? 'derecha' : 'izquierda');
    $cls = trim(ListadoGrillaConfigSupport::claseAlineacion($alinea).' lw-col');
    $texto = CompensacionListadoColumnas::valorCelda($data, $key);
@endphp
@switch($key)
    @case('id')
    @case('numero')
        <td class="{{ $cls }}" title="{{ $texto }}">
            <a href="{{ route('consultar_compensacion', ['id' => $data->id, 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}"
               class="text-primary" target="_blank" rel="noopener">
                <span class="lw-celda-texto">{{ $texto }}</span>
            </a>
        </td>
        @break
    @case('importe')
        <td class="{{ $cls }} text-nowrap" title="{{ $texto }}">
            <span class="lw-celda-texto">{{ $texto }}</span>
        </td>
        @break
    @case('estado')
        <td class="{{ $cls }}" title="{{ $texto }}">
            <span class="badge {{ $data->estado === 'POSTEADA' ? 'badge-success' : ($data->estado === 'ANULADA' ? 'badge-danger' : 'badge-info') }}">
                {{ $texto }}
            </span>
        </td>
        @break
    @default
        <td class="{{ $cls }}" @if ($texto !== '') title="{{ $texto }}" @endif>
            <span class="lw-celda-texto">{{ $texto }}</span>
        </td>
@endswitch
