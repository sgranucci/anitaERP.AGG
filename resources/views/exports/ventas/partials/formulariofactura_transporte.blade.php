@php
    $transporteImporte = (float) ($transporteImporte ?? 0);
    $transporteEntrante = (bool) ($transporteEntrante ?? false);
    $hojaActual = (int) ($hojaActual ?? 1);
    $hojasTotales = (int) ($hojasTotales ?? 1);
    $abrevMoneda = (string) ($venta->monedas->abreviatura ?? '');
@endphp
@if ($transporteEntrante)
    <table class="table table-sm table-bordered tabla-items-factura factura-transporte-tabla" style="margin-top:4px;margin-bottom:0;">
        <tr class="fila-transporte">
            <td colspan="2"><strong>TRANSPORTE</strong> (viene de la hoja anterior)</td>
            <td class="text-right" colspan="4">
                <strong>{{ $abrevMoneda }} {{ number_format($transporteImporte, 2) }}</strong>
            </td>
        </tr>
    </table>
@else
    <table class="table table-sm table-bordered tabla-items-factura factura-transporte-tabla" style="margin-top:6px;">
        <tr class="fila-transporte">
            <td colspan="2"><strong>TRANSPORTE</strong></td>
            <td class="text-right" colspan="4">
                <strong>{{ $abrevMoneda }} {{ number_format($transporteImporte, 2) }}</strong>
            </td>
        </tr>
    </table>
    <p class="factura-continua">
        Continúa en la hoja siguiente… — Hoja {{ $hojaActual }} de {{ $hojasTotales }}
    </p>
@endif
