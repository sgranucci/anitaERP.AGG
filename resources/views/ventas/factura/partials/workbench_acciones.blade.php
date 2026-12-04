@php
    use App\Support\Ventas\ComprobanteAjustePercepcionSupport;
    use App\Support\Ventas\NotaCreditoClienteAprobacionSupport;
    use App\Support\Ventas\NotaDebitoReversionNotaCreditoSupport;
    use App\Support\Ventas\RinBorradoFisicoSupport;
    $retornoImpresionPath = $retornoImpresionPath ?? '';
    $styleAccionesAttr = trim((string) ($styleAcciones ?? ''));
@endphp
<td class="lw-col-acciones text-nowrap"
    @if ($styleAccionesAttr !== '')
        style="{{ $styleAccionesAttr }}"
    @endif
>
    <div class="lw-acciones-inner">
        @if (can('editar-factura', false))
            <a href="{{ route('editar_factura', ['id' => $comprobante->id]) }}" class="btn-accion-tabla tooltipsC" title="Editar este registro">
                <i class="fa fa-edit"></i>
            </a>
        @endif
        @if (can('generar-nota-de-credito', false)
            && NotaDebitoReversionNotaCreditoSupport::esNotaCreditoReversible($comprobante)
            && empty($idsNcPos[(int) $comprobante->id]))
            @php
                $ndReversionCodigo = $ndPorNotaCredito[(int) $comprobante->id] ?? '';
            @endphp
            @if ($ndReversionCodigo !== '')
                <span class="btn-accion-tabla tooltipsC" title="Ya revertida por {{ $ndReversionCodigo }}">
                    <i class="fa fa-plus text-muted"></i>
                </span>
            @else
                <a href="{{ route('generar_notadebito', ['id' => $comprobante->id]) }}" class="btn-accion-tabla tooltipsC" title="Generar nota de débito (reversión total)">
                    <i class="fa fa-plus text-primary"></i>
                </a>
            @endif
        @endif
        @php
            $esRin = RinBorradoFisicoSupport::es($comprobante);
            $puedeBorrarRin = $esRin && (can('editar-factura', false) || can('generar-nota-de-credito', false));
        @endphp
        @if (can('generar-nota-de-credito', false) && ! $esRin)
            @if ($comprobante->total > 0)
                @php
                    $ncCompletaCodigo = $ncCompletaPorFactura[(int) $comprobante->id] ?? '';
                    $clienteAutorizaNc = NotaCreditoClienteAprobacionSupport::habilitadaParaCliente(
                        $comprobante->clientes->emitenotadecredito ?? null
                    );
                @endphp
                @if ($ncCompletaCodigo !== '')
                    <span class="btn-accion-tabla tooltipsC" title="Ya tiene nota de crédito completa {{ $ncCompletaCodigo }}">
                        <i class="fa fa-undo text-muted"></i>
                    </span>
                @elseif (! $clienteAutorizaNc)
                    <span class="btn-accion-tabla tooltipsC" title="{{ NotaCreditoClienteAprobacionSupport::mensaje() }}">
                        <i class="fa fa-undo text-muted"></i>
                    </span>
                @else
                    <a href="{{ route('generar_notadecredito', ['id' => $comprobante->id]) }}" class="btn-accion-tabla tooltipsC" title="Generar nota de crédito">
                        <i class="fa fa-undo text-danger"></i>
                    </a>
                @endif
                @if (ComprobanteAjustePercepcionSupport::esFacturaAjustable($comprobante))
                    <a href="{{ route('ajuste_percepcion_factura', ['id' => $comprobante->id]) }}"
                       class="btn-accion-tabla tooltipsC"
                       title="Ajuste fiscal de percepción (NC/ND)">
                        <i class="fa fa-percent text-info"></i>
                    </a>
                @endif
            @endif
        @endif
        @if ($puedeBorrarRin)
            <form action="{{ route('eliminar_factura', ['id' => $comprobante->id]) }}" method="POST" class="d-inline form-eliminar">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn-accion-tabla eliminar tooltipsC" title="Borrar este remito interno. Libera la orden para facturarla. Queda en la auditoría.">
                    <i class="fa fa-times-circle text-danger"></i>
                </button>
            </form>
        @endif
        @if (can('listar-factura', false))
            <a href="{{ route('lista_una_factura', array_filter(['id' => $comprobante->id, 'retorno' => $retornoImpresionPath])) }}" class="btn-accion-tabla tooltipsC" title="Listar el comprobante por impresora">
                <i class="fa fa-print"></i>
            </a>
            <a href="{{ route('lista_una_factura_pdf', array_filter(['id' => $comprobante->id, 'retorno' => $retornoImpresionPath])) }}" class="btn-accion-tabla tooltipsC" title="Listar el comprobante en PDF">
                <i class="fas fa-file-pdf text-danger"></i>
            </a>
            <a href="{{ route('lista_una_factura_copias', array_filter(['id' => $comprobante->id, 'retorno' => $retornoImpresionPath])) }}" class="btn-accion-tabla tooltipsC" title="Imprimir eligiendo copias">
                <i class="fa fa-copy"></i>
            </a>
            @if (can('enviar-factura-mail', false))
                <form action="{{ route('enviar_factura_mail', $comprobante->id) }}" method="POST" class="d-inline" onsubmit="return confirm('¿Enviar la factura por mail al cliente?');">
                    @csrf
                    <button type="submit" class="btn-accion-tabla tooltipsC" title="Enviar factura por mail" style="border:0;background:transparent;padding:0;">
                        <i class="fa fa-envelope text-primary"></i>
                    </button>
                </form>
            @endif
        @endif
    </div>
</td>
