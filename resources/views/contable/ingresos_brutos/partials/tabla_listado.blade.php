@php
    $registros = $registros ?? [];
    $totales = $totales ?? [];
    $conciliacion = $conciliacion ?? [];
    $esExcel = ! empty($esExcel);
    $mostrarConciliacion = ! empty($conciliacion['habilitada']) && ! empty($conciliacion['items']);
    $mostrarControlPeriodo = ! empty($conciliacion['control_periodo']);
    $mostrarTipoAgip = ! empty($registros) && array_key_exists('es_retencion', $registros[0] ?? []);
    $esActaSalta = ! empty($esActaSalta)
        || (isset($registros[0]) && array_key_exists('unidad', $registros[0]));
    $fmtMontoExcel = \App\Support\Export\ExcelFormatoNumero::formateadorMonto(
        \App\Support\Export\ExcelFormatoNumero::preferenciaGlobal()
    );
@endphp

@if ($mostrarConciliacion)
    @if ($esExcel)
        <tr>
            <td colspan="6"><strong>Conciliación IIBB vs mayor contable</strong></td>
        </tr>
        <tr>
            <td><strong>Cód.</strong></td>
            <td><strong>Concepto</strong></td>
            <td><strong>Total IIBB</strong></td>
            <td><strong>Total mayor</strong></td>
            <td><strong>Diferencia</strong></td>
            <td><strong>Estado</strong></td>
        </tr>
        @foreach ($conciliacion['items'] as $item)
            @php
                $totalIibb = $item['total_iibb'] ?? $item['total_sicore'] ?? 0;
            @endphp
            <tr>
                <td>{{ $item['codigo_impuesto'] ?? '' }}</td>
                <td>{{ $item['nombre'] ?? '' }} (saldo ejerc.)</td>
                <td style="text-align:right;">{{ $fmtMontoExcel($totalIibb) }}</td>
                <td style="text-align:right;">{{ $fmtMontoExcel($item['total_mayor'] ?? 0) }}</td>
                <td style="text-align:right;">{{ $fmtMontoExcel($item['diferencia'] ?? 0) }}</td>
                <td>{{ ! empty($item['cuadra']) ? 'OK' : 'Diferencia' }}</td>
            </tr>
            @if ($mostrarControlPeriodo)
                <tr>
                    <td>{{ $item['codigo_impuesto'] ?? '' }}</td>
                    <td>{{ $item['nombre'] ?? '' }} (control período / ret. emitidas)</td>
                    <td style="text-align:right;">{{ $fmtMontoExcel($totalIibb) }}</td>
                    <td style="text-align:right;">{{ $fmtMontoExcel($item['total_mayor_periodo'] ?? 0) }}</td>
                    <td style="text-align:right;">{{ $fmtMontoExcel($item['diferencia_periodo'] ?? 0) }}</td>
                    <td>{{ ! empty($item['cuadra_periodo']) ? 'OK' : 'Diferencia' }}</td>
                </tr>
            @endif
        @endforeach
        <tr>
            <td colspan="6"><strong>Ingresos Brutos a presentar — detalle</strong></td>
        </tr>
    @else
        <h3 style="font-size:10px;margin:8px 0 4px;">Conciliación IIBB vs mayor contable</h3>
        <table class="data tabla-conciliacion" style="margin-bottom:10px;">
            <colgroup>
                <col style="width:8%;">
                <col style="width:32%;">
                <col style="width:16%;">
                <col style="width:16%;">
                <col style="width:16%;">
                <col style="width:12%;">
            </colgroup>
            <thead>
                <tr>
                    <th>Cód.</th>
                    <th>Concepto</th>
                    <th class="num">Total IIBB</th>
                    <th class="num">Total mayor</th>
                    <th class="num">Dif.</th>
                    <th>Estado</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($conciliacion['items'] as $item)
                    @php
                        $totalIibb = $item['total_iibb'] ?? $item['total_sicore'] ?? 0;
                    @endphp
                    <tr>
                        <td>{{ $item['codigo_impuesto'] ?? '' }}</td>
                        <td>{{ $item['nombre'] ?? '' }} (saldo ejerc.)</td>
                        <td class="num">{{ number_format((float) $totalIibb, 2, ',', '.') }}</td>
                        <td class="num">{{ number_format((float) ($item['total_mayor'] ?? 0), 2, ',', '.') }}</td>
                        <td class="num">{{ number_format((float) ($item['diferencia'] ?? 0), 2, ',', '.') }}</td>
                        <td>
                            @if (! empty($item['cuadra']))
                                OK
                            @else
                                Dif.
                            @endif
                        </td>
                    </tr>
                    @if ($mostrarControlPeriodo)
                        <tr>
                            <td>{{ $item['codigo_impuesto'] ?? '' }}</td>
                            <td>{{ $item['nombre'] ?? '' }} (control período / ret. emitidas)</td>
                            <td class="num">{{ number_format((float) $totalIibb, 2, ',', '.') }}</td>
                            <td class="num">{{ number_format((float) ($item['total_mayor_periodo'] ?? 0), 2, ',', '.') }}</td>
                            <td class="num">{{ number_format((float) ($item['diferencia_periodo'] ?? 0), 2, ',', '.') }}</td>
                            <td>
                                @if (! empty($item['cuadra_periodo']))
                                    OK
                                @else
                                    Dif.
                                @endif
                            </td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
        <h3 style="font-size:10px;margin:8px 0 4px;">Ingresos Brutos a presentar — detalle</h3>
    @endif
@endif

@php
    if (! empty($esActaSalta)) {
        $colsDetalle = 6;
        $colsAntesImportes = 4;
    } else {
        $colsDetalle = $mostrarTipoAgip ? 8 : 7;
        $colsAntesImportes = $mostrarTipoAgip ? 6 : 5;
    }
@endphp
@if ($esExcel)
    <tr>
        @if (! empty($esActaSalta))
            <td><strong>Descripción</strong></td>
            <td><strong>Cantidad</strong></td>
            <td><strong>Unidad</strong></td>
            <td><strong>Precio</strong></td>
            <td><strong>Comprobante</strong></td>
            <td><strong>Fecha</strong></td>
        @else
            @if ($mostrarTipoAgip)
                <td><strong>Tipo</strong></td>
            @endif
            <td><strong>Cert.</strong></td>
            <td><strong>Documento</strong></td>
            <td><strong>Razón</strong></td>
            <td><strong>Fecha</strong></td>
            <td><strong>Alícuota</strong></td>
            <td><strong>Base</strong></td>
            <td><strong>Importe</strong></td>
        @endif
    </tr>
    @forelse ($registros as $reg)
        <tr>
            @if (! empty($esActaSalta))
                <td>{{ $reg['descripcion'] ?? '' }}</td>
                <td style="text-align:right;">{{ $fmtMontoExcel($reg['cantidad'] ?? 0) }}</td>
                <td>{{ $reg['unidad'] ?? '' }}</td>
                <td style="text-align:right;">{{ $fmtMontoExcel($reg['precio'] ?? 0) }}</td>
                <td>{{ $reg['referencia'] ?? '' }}</td>
                <td>{{ $reg['fecha_retencion'] ?? '' }}</td>
            @else
                @if ($mostrarTipoAgip)
                    <td>{{ ! empty($reg['es_retencion']) ? 'Retención' : 'Percepción' }}</td>
                @endif
                <td>{{ $reg['nro_cert'] ?? $reg['nro_comp'] ?? '' }}</td>
                <td>{{ $reg['nro_documento'] ?? '' }}</td>
                <td>{{ $reg['razon_social'] ?? '' }}</td>
                <td>{{ $reg['fecha_retencion'] ?? '' }}</td>
                <td style="text-align:right;">{{ $fmtMontoExcel($reg['alicuota'] ?? 0) }}</td>
                <td style="text-align:right;">{{ $fmtMontoExcel($reg['base_calculo'] ?? 0) }}</td>
                <td style="text-align:right;">{{ $fmtMontoExcel($reg['importe'] ?? 0) }}</td>
            @endif
        </tr>
    @empty
        <tr>
            <td colspan="{{ $colsDetalle }}">Sin registros en el período.</td>
        </tr>
    @endforelse
    @if (($totales['registros'] ?? 0) > 0)
        <tr>
            @if (! empty($esActaSalta))
                <td><strong>Totales ({{ $totales['registros'] }} reg.)</strong></td>
                <td style="text-align:right;"><strong>{{ $fmtMontoExcel($totales['base_calculo'] ?? 0) }}</strong></td>
                <td></td>
                <td style="text-align:right;"><strong>{{ $fmtMontoExcel($totales['importe'] ?? 0) }}</strong></td>
                <td></td>
                <td></td>
            @else
                <td colspan="{{ $colsAntesImportes }}"><strong>Totales ({{ $totales['registros'] }} reg.)</strong></td>
                <td style="text-align:right;"><strong>{{ $fmtMontoExcel($totales['base_calculo'] ?? 0) }}</strong></td>
                <td style="text-align:right;"><strong>{{ $fmtMontoExcel($totales['importe'] ?? 0) }}</strong></td>
            @endif
        </tr>
    @endif
@else
    <table class="data tabla-detalle">
        <thead>
            <tr>
                @if (! empty($esActaSalta))
                    <th>Descripción</th>
                    <th class="num">Cantidad</th>
                    <th>Unidad</th>
                    <th class="num">Precio</th>
                    <th>Comprobante</th>
                    <th>Fecha</th>
                @else
                    @if ($mostrarTipoAgip)
                        <th>Tipo</th>
                    @endif
                    <th>Cert.</th>
                    <th>Documento</th>
                    <th>Razón</th>
                    <th>Fecha</th>
                    <th class="num">Alícuota</th>
                    <th class="num">Base</th>
                    <th class="num">Importe</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse ($registros as $reg)
                <tr>
                    @if (! empty($esActaSalta))
                        <td>{{ $reg['descripcion'] ?? '' }}</td>
                        <td class="num">{{ number_format((float) ($reg['cantidad'] ?? 0), 2, ',', '.') }}</td>
                        <td>{{ $reg['unidad'] ?? '' }}</td>
                        <td class="num">{{ number_format((float) ($reg['precio'] ?? 0), 2, ',', '.') }}</td>
                        <td>{{ $reg['referencia'] ?? '' }}</td>
                        <td>{{ $reg['fecha_retencion'] ?? '' }}</td>
                    @else
                        @if ($mostrarTipoAgip)
                            <td>{{ ! empty($reg['es_retencion']) ? 'Retención' : 'Percepción' }}</td>
                        @endif
                        <td>{{ $reg['nro_cert'] ?? $reg['nro_comp'] ?? '' }}</td>
                        <td>{{ $reg['nro_documento'] ?? '' }}</td>
                        <td>{{ $reg['razon_social'] ?? '' }}</td>
                        <td>{{ $reg['fecha_retencion'] ?? '' }}</td>
                        <td class="num">{{ number_format((float) ($reg['alicuota'] ?? 0), 2, ',', '.') }}</td>
                        <td class="num">{{ number_format((float) ($reg['base_calculo'] ?? 0), 2, ',', '.') }}</td>
                        <td class="num">{{ number_format((float) ($reg['importe'] ?? 0), 2, ',', '.') }}</td>
                    @endif
                </tr>
            @empty
                <tr>
                    <td colspan="{{ $colsDetalle }}" style="text-align:center;">Sin registros en el período.</td>
                </tr>
            @endforelse
        </tbody>
        @if (($totales['registros'] ?? 0) > 0)
            <tfoot>
                <tr>
                    @if (! empty($esActaSalta))
                        <td><strong>Totales ({{ $totales['registros'] }} reg.)</strong></td>
                        <td class="num"><strong>{{ number_format((float) ($totales['base_calculo'] ?? 0), 2, ',', '.') }}</strong></td>
                        <td></td>
                        <td class="num"><strong>{{ number_format((float) ($totales['importe'] ?? 0), 2, ',', '.') }}</strong></td>
                        <td></td>
                        <td></td>
                    @else
                        <td colspan="{{ $colsAntesImportes }}"><strong>Totales ({{ $totales['registros'] }} reg.)</strong></td>
                        <td class="num"><strong>{{ number_format((float) ($totales['base_calculo'] ?? 0), 2, ',', '.') }}</strong></td>
                        <td class="num"><strong>{{ number_format((float) ($totales['importe'] ?? 0), 2, ',', '.') }}</strong></td>
                    @endif
                </tr>
            </tfoot>
        @endif
    </table>
@endif
