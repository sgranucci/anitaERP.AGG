@php
    use App\Support\Stock\RecepcionProveedorListadoColumnas;

    $esBorradorCelda = ($data->estado ?? '') === 'BORRADOR';
    $retorno = $retornoListadoQuery ?? [];
@endphp
@switch ($key)
    @case ('id')
        <td class="lw-col cp-col-compacta text-nowrap">{{ $data->id }}</td>
        @break
    @case ('numerorecepcion')
        <td class="lw-col cp-col-compacta text-nowrap cp-col-numero">
            @if ($esBorradorCelda)
                <strong>{{ $data->numerorecepcion }}</strong>
            @else
                {{ $data->numerorecepcion }}
            @endif
        </td>
        @break
    @case ('fecha')
        <td class="lw-col cp-col-compacta text-nowrap cp-col-fecha">{{ $data->fecha ? date('d/m/Y', strtotime($data->fecha)) : '' }}</td>
        @break
    @case ('tipo')
        @php
            $depsConfirmadas = is_array($data->deps_confirmadas ?? null) ? $data->deps_confirmadas : [];
        @endphp
        <td class="lw-col cp-col-compacta">
            {{ $data->tipo }}
            @foreach ($depsConfirmadas as $dep)
                <a href="{{ route('editar_recepcion_proveedor', ['id' => $dep['id'], 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}"
                   class="badge badge-warning ml-1"
                   target="_blank" rel="noopener"
                   title="Devuelta con DEP {{ $dep['numerorecepcion'] }}">
                    DEP {{ $dep['numerorecepcion'] }}
                </a>
            @endforeach
        </td>
        @break
    @case ('com_origen')
        <td class="lw-col cp-col-compacta">
            @if (($data->tipo ?? '') === 'DEVOLUCION' && ! empty($data->recepcion_referencia_id) && ! empty($data->numerorecepcion_origen))
                <a href="{{ route('editar_recepcion_proveedor', ['id' => $data->recepcion_referencia_id, 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}"
                   class="text-primary" target="_blank" rel="noopener" title="Abrir el COM del que sale esta devolución">
                    {{ $data->numerorecepcion_origen }}
                </a>
            @else
                —
            @endif
        </td>
        @break
    @case ('numeroordencompra')
        <td class="lw-col cp-col-compacta">
            @if ($data->ordencompra_id && (can('editar-ordencompra', false) || can('listar-ordencompra', false)))
                <a href="{{ route('editar_ordencompra', ['id' => $data->ordencompra_id]) }}"
                   class="text-primary" target="_blank" rel="noopener" title="Abrir orden de compra">
                    {{ $data->numeroordencompra }}
                </a>
            @else
                {{ $data->numeroordencompra }}
            @endif
        </td>
        @break
    @case ('nombreempresa')
        <td class="lw-col cp-col-compacta cp-col-empresa text-nowrap">
            {{ $data->nombreempresa }}
            @if (! empty($data->es_intercompany))
                <i class="fa fa-building text-muted small ml-1 tooltipsC"
                   title="Ingreso intercompany: mercadería en depósito de otra empresa"></i>
            @endif
        </td>
        @break
    @case ('estado')
        <td class="lw-col cp-col-compacta">
            @include('stock.recepcion_proveedor.partials.estado_badge', ['estado' => $data->estado ?? ''])
        </td>
        @break
    @case ('numerofactura')
        <td class="lw-col cp-col-compacta">{{ $data->numerofactura ?: '—' }}</td>
        @break
    @case ('factura_numero')
    @case ('pago_numero')
        <td class="lw-col cp-col-compacta">
            @include('includes.listado.celda_enlace', [
                'filaEnlace' => $data,
                'metaEnlace' => RecepcionProveedorListadoColumnas::catalogoActivo()[$key] ?? [],
                'textoEnlace' => RecepcionProveedorListadoColumnas::valorCelda($data, $key),
            ])
        </td>
        @break
    @case ('diferencias')
        @php
            $tieneDiffCelda = $data->fl_precio_diferencia || $data->fl_diferencia_cantidad || $data->fl_articulo_extra || $data->fl_faltante_oc;
        @endphp
        <td class="lw-col cp-col-compacta text-nowrap">
            @if (! empty($data->fl_precio_pendiente_aprobacion))
                <span class="badge badge-info" title="Precios de remito distintos a la OC (Compras notificado)">$ OC</span>
            @endif
            @if ($data->fl_precio_diferencia)
                <span class="badge badge-warning" title="Precio">P</span>
            @endif
            @if ($data->fl_diferencia_cantidad)
                <span class="badge badge-warning" title="Cantidad">C</span>
            @endif
            @if ($data->fl_articulo_extra)
                <span class="badge badge-info" title="Extra/sustituto">A</span>
            @endif
            @if ($data->fl_faltante_oc)
                <span class="badge badge-danger" title="Faltante OC">F</span>
            @endif
            @if ($data->fl_laboratorio)
                <span class="badge badge-primary" title="Laboratorio">LAB</span>
            @endif
            @if (! $tieneDiffCelda && ! $data->fl_laboratorio)
                —
            @endif
        </td>
        @break
    @case ('nombreproveedor')
        <td class="lw-col cp-col-texto">{{ $data->nombreproveedor }}</td>
        @break
    @default
        <td class="lw-col cp-col-texto">{{ RecepcionProveedorListadoColumnas::valorCelda($data, $key) }}</td>
@endswitch
