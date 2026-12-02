@php
    $caiRemito = $caiRemito ?? \App\Support\Ventas\CaiRemitoVigenteSupport::paraVenta($venta);
    $fechaVtoCai = $caiRemito?->fecha_vencimiento
        ? \Illuminate\Support\Carbon::parse($caiRemito->fecha_vencimiento)->format('d/m/Y')
        : '';
    $leyendasRemito = $leyendasRemito ?? ['leyenda1' => '', 'leyenda2' => '', 'leyenda3' => '', 'leyenda' => ''];
    $notasRemito = [];
    foreach (['leyenda1', 'leyenda2', 'leyenda3', 'leyenda'] as $claveLeyenda) {
        $textoNota = trim((string) ($leyendasRemito[$claveLeyenda] ?? ''));
        if ($textoNota !== '') {
            $notasRemito[] = $textoNota;
        }
    }
    $decCantPie = (int) config('facturacion.DECIMAL_CANTIDAD');
    $facturaPdfEsFerli = (bool) ($facturaPdfEsFerli ?? \App\Support\Configuracion\EntornoEmpresaSupport::esFerli());
@endphp
<div class="factura-pie-bloque factura-pie-remito">
    <table class="table borderless factura-remito-pie-grid">
        <tr>
            <td class="factura-remito-pie-izq">
                @if ($facturaPdfEsFerli)
                    <p class="factura-leyenda">
                        1. La mercaderia viaja por cuenta y riesgo del comprador.<br>
                        2. No se aceptan reclamos una vez firmado el remito y retirada la mercaderia.
                    </p>
                    <p class="factura-leyenda"><strong>RECIBI CONFORME</strong> · OBSERVACIONES</p>
                @endif
                @if ($notasRemito !== [])
                    <p class="factura-leyenda">
                        <strong>Observaciones</strong>
                        {{ implode(' ', $notasRemito) }}
                    </p>
                @endif
            </td>
            <td class="factura-remito-pie-der">
                <div class="factura-totales-wrap">
                    <table cellpadding="0" cellspacing="0" class="table table-sm table-bordered table-striped tabla-totales-importes">
                        <tbody>
                            @if ($facturaPdfEsFerli)
                                <tr>
                                    <td>TOTAL DE PARES</td>
                                    <td></td>
                                    <td class="text-right">{{ number_format($totalesDocumento['cantidad'] ?? $totalKilosRemito ?? 0, $decCantPie) }}</td>
                                </tr>
                                <tr>
                                    <td>TOTAL DE BULTOS</td>
                                    <td></td>
                                    <td class="text-right">{{ number_format($totalBultosRemito ?? 0, 0) }}</td>
                                </tr>
                                <tr class="fila-total-final">
                                    <td style="{{ $facturaPdfCeldaTotales }}"><strong>TOTAL ASEGURADO</strong></td>
                                    <td style="{{ $facturaPdfCeldaTotales }}"></td>
                                    <td class="text-right" style="{{ $facturaPdfCeldaTotales }}">
                                        <strong>{{ number_format($valorAsegurado ?? 0, 2) }}</strong>
                                    </td>
                                </tr>
                            @else
                                <tr>
                                    <td>Total kilos</td>
                                    <td></td>
                                    <td class="text-right">{{ number_format($totalKilosRemito ?? 0, $decCantPie) }}</td>
                                </tr>
                                <tr>
                                    <td>Total bultos</td>
                                    <td></td>
                                    <td class="text-right">{{ number_format($totalBultosRemito ?? 0, 0) }}</td>
                                </tr>
                                <tr class="fila-total-final">
                                    <td style="{{ $facturaPdfCeldaTotales }}"><strong>Total asegurado</strong></td>
                                    <td style="{{ $facturaPdfCeldaTotales }}"></td>
                                    <td class="text-right" style="{{ $facturaPdfCeldaTotales }}">
                                        <strong>{{ number_format($valorAsegurado ?? 0, 2) }}</strong>
                                    </td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </td>
        </tr>
    </table>
    @if ($facturaPdfEsFerli && isset($venta->transportes))
        @php
            $transporteRemito = $venta->transportes;
            $nombreTransporte = trim((string) ($transporteRemito->nombre ?? ''));
            $domTransporte = trim((string) ($transporteRemito->domicilio ?? ''));
            $locTransporte = trim((string) ($transporteRemito->localidades->nombre ?? ''));
            $telTransporte = trim((string) ($transporteRemito->telefono ?? ''));
            $ivaTransporte = trim((string) ($transporteRemito->condicionivas->nombre ?? ''));
            $cuitTransporte = trim((string) ($transporteRemito->nroinscripcion ?? ''));
        @endphp
        @if ($nombreTransporte !== '' || $domTransporte !== '' || $locTransporte !== '' || $telTransporte !== '')
            <table class="factura-remito-transporte">
                <tr>
                    <td>
                        @if ($nombreTransporte !== '')
                            <strong>Expreso:</strong> {{ $nombreTransporte }}<br>
                        @endif
                        @if ($domTransporte !== '')
                            {{ $domTransporte }}<br>
                        @endif
                        @if ($locTransporte !== '')
                            {{ $locTransporte }}<br>
                        @endif
                        @if ($telTransporte !== '')
                            TE: {{ $telTransporte }}
                        @endif
                    </td>
                    <td class="text-right">
                        @if ($ivaTransporte !== '')
                            IVA: {{ $ivaTransporte }}<br>
                        @endif
                        @if ($cuitTransporte !== '')
                            CUIT: {{ $cuitTransporte }}
                        @endif
                    </td>
                </tr>
            </table>
        @endif
    @endif
    @if ($caiRemito && $caiRemito->numero_cai)
        <p class="factura-pie-cai">
            CAI: {{ $caiRemito->numero_cai }}<br>
            Fecha vencimiento CAI: {{ $fechaVtoCai }}
        </p>
    @endif
    @if (! empty($esRemitoZ))
        <div style="text-align: right; font-size: 9px; color: #999999; margin-top: 2px; letter-spacing: 1px;">Z</div>
    @endif
</div>
