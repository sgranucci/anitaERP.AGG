@php
    use App\Models\Ventas\VentaAnitaReplica;
    use App\Support\Listado\ListadoGrillaConfigSupport as LwGrilla;
    use App\Support\Ventas\FacturaListadoColumnas;
    use App\Support\Ventas\FacturaListadoSupport;
    use App\Support\Ventas\GastronomiaVentaDisplaySupport;
    $metaCelda = ($catalogoColumnas ?? FacturaListadoColumnas::catalogoActivo())[$key] ?? [];
    $cfg = ($layoutPorKey ?? [])[$key] ?? [];
    $alineaCfg = $cfg['alinea'] ?? ($metaCelda['alinea'] ?? null);
    $clase = $alineaCfg
        ? LwGrilla::claseAlineacion($alineaCfg)
        : (($metaCelda['type'] ?? '') === 'decimal' ? 'text-right' : '');
    $totales = $totales ?? FacturaListadoSupport::totalesFactura($comprobante);
    $texto = FacturaListadoColumnas::valorCelda($comprobante, $key, $totales);
    $puedeVerCliente = $puedeVerCliente ?? (can('editar-clientes', false) || can('listar-clientes', false));
    $puedeVerFactura = $puedeVerFactura ?? (can('editar-factura', false) || can('listar-factura', false));
    $puedeVerTransporte = $puedeVerTransporte ?? (can('editar-transportes', false) || can('listar-transportes', false));
    $clienteId = (int) ($comprobante->cliente_id ?? 0);
    $transporteId = (int) ($comprobante->transporte_id ?? 0);
    $ventaId = (int) ($comprobante->id ?? 0);
@endphp
<td class="{{ trim($clase.' lw-col') }}" data-col-key="{{ $key }}" title="{{ $texto }}">
    @switch($key)
        @case('id')
            @if ($puedeVerFactura && $ventaId > 0)
                <a href="{{ route('editar_factura', ['id' => $ventaId, 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}"
                   class="text-primary" target="_blank" rel="noopener">{{ $texto }}</a>
            @else
                <span class="lw-celda-texto">{{ $texto }}</span>
            @endif
            @break
        @case('comprobante')
            @if ($puedeVerFactura && $ventaId > 0)
                <a href="{{ route('editar_factura', ['id' => $ventaId, 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}"
                   class="text-primary" target="_blank" rel="noopener">
                    {{ $comprobante->tipotransacciones->nombre ?? '' }}&nbsp;
                    {{ $comprobante->clientes->condicionivas->letra ?? '' }}
                    {{ $comprobante->puntoventas->codigo ?? '' }}-{{ $comprobante->numerocomprobante }}
                </a>
            @else
                {{ $comprobante->tipotransacciones->nombre ?? '' }}&nbsp;
                {{ $comprobante->clientes->condicionivas->letra ?? '' }}
                {{ $comprobante->puntoventas->codigo ?? '' }}-{{ $comprobante->numerocomprobante }}
            @endif
            @php
                $anitaEstado = ($anitaReplicaPorVenta ?? [])[(int) $comprobante->id] ?? null;
            @endphp
            @if ($anitaEstado === VentaAnitaReplica::ESTADO_ERROR)
                <span class="badge badge-danger ml-1" title="Fall&oacute; la r&eacute;plica a Anita; se reintentar&aacute;">Anita error</span>
            @elseif ($anitaEstado === VentaAnitaReplica::ESTADO_PENDIENTE)
                <span class="badge badge-warning ml-1" title="Pendiente de grabar en Anita">Anita pend.</span>
            @endif
            @break
        @case('cliente')
            @if ($puedeVerCliente && $clienteId > 0)
                <a href="{{ route('editar_cliente', ['id' => $clienteId, 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}"
                   class="text-primary" target="_blank" rel="noopener">{{ $texto }}</a>
            @else
                <span class="lw-celda-texto">{{ $texto }}</span>
            @endif
            @break
        @case('transporte')
            @if ($puedeVerTransporte && $transporteId > 0 && $texto !== '')
                <a href="{{ route('editar_transporte', ['id' => $transporteId, 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}"
                   class="text-primary" target="_blank" rel="noopener">{{ $texto }}</a>
            @else
                <span class="lw-celda-texto">{{ $texto }}</span>
            @endif
            @break
        @default
            <span class="lw-celda-texto">{{ $texto }}</span>
    @endswitch
</td>
