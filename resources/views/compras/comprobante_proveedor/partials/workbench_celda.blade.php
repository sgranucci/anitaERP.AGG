@php
    use App\Support\Compras\ComprobanteProveedorAnitaSyncEstado;
    use App\Support\Compras\ComprobanteProveedorArchivoTipos;
    use App\Support\Compras\ComprobanteProveedorEstados;
    use App\Support\Compras\ComprobanteProveedorListadoColumnas;
    use App\Support\Compras\ComprobanteProveedorModoCarga;
    use App\Support\Compras\ComprobanteProveedorOrigenEntrada;

    $puedeVerComprobante = $puedeVerComprobante ?? (
        can('editar-comprobante-proveedor', false) || can('listar-comprobante-proveedor', false)
    );
    $retorno = $retornoListadoQuery ?? [];
@endphp
@switch ($key)
    @case ('id')
        <td class="lw-col cp-col-compacta text-nowrap">
            @if ($puedeVerComprobante)
                <a href="{{ route('editar_comprobante_proveedor', ['id' => $data->id] + $retorno) }}"
                   class="text-primary" title="Ver comprobante">{{ $data->id }}</a>
            @else
                {{ $data->id }}
            @endif
        </td>
        @break
    @case ('numero')
        @php
            $tienePdfFactura = ($data->comprobante_proveedor_archivos ?? collect())->contains(
                fn ($a) => in_array($a->tipo ?? '', [
                    ComprobanteProveedorArchivoTipos::ORIGEN_IA,
                    ComprobanteProveedorArchivoTipos::FACTURA,
                ], true)
            );
        @endphp
        <td class="lw-col cp-col-compacta text-nowrap cp-col-numero">
            {{ ComprobanteProveedorListadoColumnas::numeroVisible($data) }}
            @if ($puedeVerComprobante && $tienePdfFactura)
                <a href="{{ route('comprobante_proveedor_factura_pdf', ['id' => $data->id, 'inline' => 1]) }}"
                   class="btn-accion-tabla text-danger ml-1" target="_blank" rel="noopener"
                   title="Ver PDF de la factura">
                    <i class="fa fa-file-pdf-o"></i>
                </a>
            @endif
        </td>
        @break
    @case ('oc')
        @php
            $numeroOc = $data->numero_oc ?? ($data->ordencompras->numeroordencompra ?? null);
            $ordencompraId = (int) ($data->ordencompra_id ?? 0);
        @endphp
        <td class="lw-col cp-col-compacta">
            @if ($numeroOc !== null && $numeroOc !== '')
                @if ($ordencompraId > 0 && can('editar-ordencompra', false))
                    <a href="{{ route('editar_ordencompra', ['id' => $ordencompraId, 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}"
                       class="text-primary" target="_blank" rel="noopener" title="Consultar orden de compra">
                        {{ $numeroOc }}
                    </a>
                @else
                    {{ $numeroOc }}
                @endif
            @endif
        </td>
        @break
    @case ('fuera_pago')
        <td class="lw-col cp-col-compacta text-center">
            @if ((int) ($data->bloqueado_pago ?? 0) === 1)
                <i class="fa fa-check text-muted" title="{{ $data->bloqueado_pago_motivo ?: 'Fuera del circuito de pago y de la proyección' }}"></i>
            @endif
        </td>
        @break
    @case ('estado')
        @php
            $syncEstadoCelda = (string) ($data->anita_sync_estado ?? '');
            $errorSyncPersistente = ComprobanteProveedorAnitaSyncEstado::esErrorPersistente($syncEstadoCelda);
            $pendienteAnita = $syncEstadoCelda === ComprobanteProveedorAnitaSyncEstado::PENDIENTE;
            $badgeEstado = ComprobanteProveedorEstados::badge($data->estado ?? '');
            $labelErrorSync = $errorSyncPersistente
                ? ComprobanteProveedorAnitaSyncEstado::etiquetaBadge($syncEstadoCelda, $data->estado ?? '')
                : '';
        @endphp
        <td class="lw-col cp-col-compacta">
            <span class="{{ $badgeEstado['class'] }}">{{ $badgeEstado['label'] }}</span>
            @if (ComprobanteProveedorOrigenEntrada::esIngresoEgreso($data->origen_entrada ?? null))
                <span class="badge badge-info ml-1" title="Nacida en Ingresos y egresos · solo consulta desde Compras">I/E</span>
            @endif
            @if ((int) ($data->bloqueado_pago ?? 0) === 1)
                <span class="badge badge-light border ml-1" title="{{ $data->bloqueado_pago_motivo ?: 'Fuera del circuito de pago y de la proyección' }}">Fuera de pago</span>
            @endif
            @if ($errorSyncPersistente)
                <span class="badge badge-danger" title="{{ $data->anita_sync_error }}">{{ $labelErrorSync }}</span>
            @elseif ($pendienteAnita)
                <span class="badge badge-warning ml-1" title="Se graba en Anita en segundo plano (cola / barrido)">Anita pendiente</span>
            @endif
        </td>
        @break
    @case ('origen')
        <td class="lw-col cp-col-texto">
            @if (ComprobanteProveedorOrigenEntrada::esIngresoEgreso($data->origen_entrada ?? null))
                <span class="badge badge-info" title="{{ ComprobanteProveedorOrigenEntrada::etiqueta($data->origen_entrada ?? '') }}">I/E</span>
            @else
                <span class="cp-celda">{{ ComprobanteProveedorOrigenEntrada::etiqueta($data->origen_entrada ?? '') }}</span>
            @endif
        </td>
        @break
    @case ('modo_carga')
        <td class="lw-col cp-col-texto"><span class="cp-celda">{{ ComprobanteProveedorModoCarga::etiqueta($data->modo_carga ?? '') }}</span></td>
        @break
    @case ('fechacomprobante')
        <td class="lw-col cp-col-compacta text-nowrap cp-col-fecha">{{ ComprobanteProveedorListadoColumnas::valorCelda($data, $key) }}</td>
        @break
    @case ('fechaiva')
        <td class="lw-col cp-col-compacta text-nowrap cp-col-fechaiva">
            @if ($data->fechaiva)
                <span title="Fecha de contabilización e IVA compras">{{ $data->fechaiva->format('d/m/Y') }}</span>
            @endif
        </td>
        @break
    @case ('total')
    @case ('cotizacion')
        <td class="lw-col cp-col-compacta text-right text-nowrap">{{ ComprobanteProveedorListadoColumnas::valorCelda($data, $key) }}</td>
        @break
    @case ('empresa')
        <td class="lw-col cp-col-compacta cp-col-empresa text-nowrap">
            @include('includes.listado.celda_enlace', [
                'filaEnlace' => $data,
                'metaEnlace' => ComprobanteProveedorListadoColumnas::catalogoActivo()[$key] ?? [],
                'textoEnlace' => ComprobanteProveedorListadoColumnas::valorCelda($data, $key),
            ])
        </td>
        @break
    @default
        <td class="lw-col cp-col-texto">
            @include('includes.listado.celda_enlace', [
                'filaEnlace' => $data,
                'metaEnlace' => ComprobanteProveedorListadoColumnas::catalogoActivo()[$key] ?? [],
                'textoEnlace' => ComprobanteProveedorListadoColumnas::valorCelda($data, $key),
            ])
        </td>
@endswitch
