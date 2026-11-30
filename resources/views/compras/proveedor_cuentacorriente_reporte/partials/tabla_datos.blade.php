@php
    use App\Support\Compras\ProveedorCuentacorrienteReporteFiltros;
    use App\Support\Cuentacorriente\CuentacorrienteSaldosPorMoneda;
    $modoDeuda = ($filtros['modo'] ?? ProveedorCuentacorrienteReporteFiltros::MODO_DEUDA)
        !== ProveedorCuentacorrienteReporteFiltros::MODO_FICHA;
    $mostrarLinks = ! empty($mostrarLinks);
    $paraPdf = ! empty($para_pdf);
    $paraExcel = ! empty($para_excel);
    $fmt = static function ($valor) use ($paraExcel) {
        if ($valor === null || $valor === '') {
            return '';
        }
        $n = (float) $valor;
        if ($paraExcel) {
            return number_format($n, 2, '.', '');
        }

        return number_format($n, 2, ',', '.');
    };
    $columnasSaldo = $columnas_saldo ?? [];
    if (! $modoDeuda && $columnasSaldo === []) {
        $columnasSaldo = [[
            'moneda_id' => CuentacorrienteSaldosPorMoneda::monedaLocalId(),
            'abreviatura' => CuentacorrienteSaldosPorMoneda::abreviaturaLocal(),
            'es_local' => true,
        ]];
    }
    $cantSaldoFicha = $modoDeuda ? 1 : max(1, count($columnasSaldo));
    $colSpan = ($modoDeuda ? 12 : (10 + $cantSaldoFicha)) + (($mostrarLinks && ! $paraPdf && ! $paraExcel) ? 1 : 0);
    $fmtCotizacion = static function ($fila) use ($paraExcel) {
        if (! isset($fila['cotizacion']) || $fila['cotizacion'] === '' || $fila['cotizacion'] === null) {
            return '';
        }
        $n = (float) $fila['cotizacion'];
        if ($n <= 0) {
            return '';
        }
        if ($paraExcel) {
            return number_format($n, 4, '.', '');
        }

        return number_format($n, 4, ',', '.');
    };
    $tituloCotizacion = static function ($fila): string {
        return match ($fila['cotizacion_origen'] ?? '') {
            'comprobante' => 'Cotización del comprobante',
            'dia' => 'Cotización vigente del día',
            'local' => 'Moneda local',
            'fallback' => 'Sin cotización cargada; se usó 1',
            default => '',
        };
    };
    $soloTotalesDeuda = $modoDeuda && ! empty($filtros['solo_totales']);
    $totalesReporte = $totales ?? [];
    $mostrarTotalGeneral = $soloTotalesDeuda && ! empty($mostrar_total_general);
    $pdfCortar = static function ($texto, int $max) use ($paraPdf) {
        $texto = trim(preg_replace('/\s+/u', ' ', (string) $texto) ?? '');
        if (! $paraPdf || $texto === '' || mb_strlen($texto) <= $max) {
            return $texto;
        }

        return mb_substr($texto, 0, max(1, $max - 1)).'…';
    };
@endphp
@if ($soloTotalesDeuda)
<thead>
    <tr>
        @if ($paraPdf)
            <th class="col-nowrap" style="width: 14%;">Código</th>
            <th style="width: 58%;">Proveedor</th>
            <th class="text-right" style="width: 28%;">Saldo</th>
        @else
            <th>Código</th>
            <th>Proveedor</th>
            <th class="text-right">Saldo</th>
        @endif
    </tr>
</thead>
<tbody>
@forelse ($filas as $fila)
    @php
        $tipo = $fila['tipo'] ?? '';
    @endphp
    @if ($tipo === 'header_proveedor')
        @continue
    @endif
    @if ($tipo === 'header_empresa')
        <tr class="cc-rep-header-empresa">
            <td colspan="3">
                <strong>Empresa: {{ $fila['nombreempresa'] ?? $fila['empresa_nombre'] ?? '' }}</strong>
            </td>
        </tr>
        @continue
    @endif
    @if ($tipo !== 'total_proveedor')
        @continue
    @endif
    <tr>
        <td class="{{ $paraPdf ? 'col-nowrap' : '' }}">
            @if ($mostrarLinks && ! empty($puede_ver_proveedor) && ! empty($fila['proveedor_id']))
                <a class="text-primary" target="_blank" rel="noopener"
                    href="{{ route('editar_proveedor', ['id' => $fila['proveedor_id'], 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}">
                    {{ $fila['proveedor_codigo'] ?? '' }}
                </a>
            @else
                {{ $fila['proveedor_codigo'] ?? '' }}
            @endif
        </td>
        <td>
            {{ $fila['proveedor_nombre'] ?? '' }}
            @if (! empty($fila['leyenda']))
                <div class="small font-weight-normal" style="white-space: pre-wrap;">{{ $fila['leyenda'] }}</div>
            @endif
        </td>
        <td class="text-right">{{ $fmt($fila['saldo_pendiente'] ?? null) }}</td>
    </tr>
@empty
    <tr>
        <td colspan="3" class="text-muted text-center">Sin datos.</td>
    </tr>
@endforelse
</tbody>
@if ($mostrarTotalGeneral)
<tfoot>
    <tr class="cc-rep-total-general">
        <td></td>
        <td><strong>Saldo total del reporte</strong></td>
        <td class="text-right">
            <strong>{{ $fmt($totalesReporte['pendiente'] ?? 0) }}</strong>
            @if (! empty($totalesReporte['abreviatura']))
                {{ $totalesReporte['abreviatura'] }}
            @endif
        </td>
    </tr>
</tfoot>
@endif
@else
<thead>
    <tr>
        @if ($paraPdf)
            <th class="col-nowrap" style="width: 4%;">Código</th>
            <th style="width: {{ $modoDeuda ? '9%' : '12%' }};">Proveedor</th>
            <th style="width: {{ $modoDeuda ? '8%' : '9%' }};">Empresa</th>
            <th class="col-nowrap" style="width: 7%;" title="Fecha contable (IVA / pago)">Fecha contab.</th>
            <th class="col-nowrap" style="width: 7%;">Vencimiento</th>
            <th style="width: {{ $modoDeuda ? '12%' : '13%' }};">Comprobante</th>
            <th class="col-moneda" style="width: 8%;">Moneda</th>
            <th class="text-right col-cotizacion" style="width: 8%;">Cotización</th>
            @if ($modoDeuda)
                <th class="text-right" style="width: 8%;">Importe</th>
                <th class="text-right" style="width: 8%;">Aplicado</th>
                <th class="text-right" style="width: 10%;">Saldo pend.</th>
                <th class="text-right" style="width: 11%;">Saldo</th>
            @else
                <th class="text-right" style="width: 8%;">Debe</th>
                <th class="text-right" style="width: 8%;">Haber</th>
                @foreach ($columnasSaldo as $colSaldo)
                    <th class="text-right" style="width: 8%;" title="{{ ! empty($colSaldo['es_local']) ? 'Saldo acumulado en moneda local' : 'Saldo acumulado en moneda extranjera' }}">
                        {{ CuentacorrienteSaldosPorMoneda::etiquetaColumnaSaldoMoneda($colSaldo) }}
                    </th>
                @endforeach
            @endif
        @else
            <th>Código</th>
            <th>Proveedor</th>
            <th>Empresa</th>
            <th title="Fecha contable (IVA / pago). La fecha impresa del comprobante figura al pasar el mouse.">Fecha contab.</th>
            <th>Vencimiento</th>
            <th>Comprobante</th>
            <th>Moneda</th>
            <th class="text-right" title="Cotización usada en el movimiento">Cotización</th>
            @if ($modoDeuda)
                <th class="text-right" title="Monto total del comprobante">Importe</th>
                <th class="text-right" title="Total ya aplicado o pagado">Aplicado</th>
                <th class="text-right" title="Saldo de este comprobante">Saldo pend.</th>
                <th class="text-right" title="Saldo acumulado del proveedor después de cada comprobante">Saldo</th>
            @else
                <th class="text-right">Debe</th>
                <th class="text-right">Haber</th>
                @foreach ($columnasSaldo as $colSaldo)
                    <th class="text-right" title="{{ ! empty($colSaldo['es_local']) ? 'Saldo acumulado en moneda local' : 'Saldo acumulado en moneda extranjera' }}">
                        {{ CuentacorrienteSaldosPorMoneda::etiquetaColumnaSaldoMoneda($colSaldo) }}
                    </th>
                @endforeach
            @endif
            @if ($mostrarLinks && ! $paraExcel)
                <th></th>
            @endif
        @endif
    </tr>
</thead>
<tbody>
@forelse ($filas as $fila)
    @php
        $tipo = $fila['tipo'] ?? 'movimiento';
        $esHeaderEmpresa = $tipo === 'header_empresa';
        $esHeader = $tipo === 'header_proveedor';
        $esTotal = $tipo === 'total_proveedor';
        $esApl = $tipo === 'aplicacion';
        $esSaldoAnt = $tipo === 'saldo_anterior';
        $trClass = $esHeaderEmpresa
            ? 'cc-rep-header-empresa'
            : ($esHeader ? 'cc-rep-header' : ($esTotal ? 'cc-rep-total' : ($esApl ? 'cc-rep-apl' : ($esSaldoAnt ? 'cc-rep-saldo-ant' : ''))));
        $clsNowrap = $paraPdf ? 'col-nowrap' : '';
        $mostrarIdentidad = $esHeader || $esTotal || ($paraPdf && ($tipo === 'movimiento' || $esSaldoAnt));
    @endphp
    @if ($esHeader && $paraPdf)
        @if (! empty($fila['leyenda']))
            <tr class="cc-rep-header">
                <td colspan="{{ $colSpan }}">
                    <strong>{{ trim(($fila['proveedor_codigo'] ?? '').' '.($fila['proveedor_nombre'] ?? '')) }}</strong>
                    — {!! nl2br(e($fila['leyenda'])) !!}
                </td>
            </tr>
        @endif
        @continue
    @endif
    @if ($esHeaderEmpresa)
        <tr class="{{ $trClass }}">
            <td colspan="{{ $colSpan }}">
                <strong>Empresa: {{ $fila['nombreempresa'] ?? $fila['empresa_nombre'] ?? '' }}</strong>
            </td>
        </tr>
        @continue
    @endif
    <tr class="{{ $trClass }}">
        <td class="{{ $clsNowrap }}">
            @if ($mostrarIdentidad)
                @if ($mostrarLinks && ! empty($puede_ver_proveedor) && ! empty($fila['proveedor_id']))
                    <a class="text-primary" target="_blank" rel="noopener"
                        href="{{ route('editar_proveedor', ['id' => $fila['proveedor_id'], 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}">
                        {{ $fila['proveedor_codigo'] ?? '' }}
                    </a>
                @else
                    {{ $fila['proveedor_codigo'] ?? '' }}
                @endif
            @endif
        </td>
        <td>
            @if ($esHeader)
                <strong>{{ $fila['proveedor_nombre'] ?? '' }}</strong>
                @if (! empty($fila['leyenda']))
                    <div class="small font-weight-normal" style="white-space: pre-wrap;">{{ $fila['leyenda'] }}</div>
                @endif
            @elseif ($esTotal)
                <strong>{{ $pdfCortar('Total '.($fila['proveedor_nombre'] ?? ''), 34) }}</strong>
            @elseif ($paraPdf && $tipo === 'movimiento')
                {{ $pdfCortar($fila['proveedor_nombre'] ?? '', 28) }}
            @elseif ($esSaldoAnt)
                <em>{{ $fila['comprobante'] ?? 'Saldo anterior' }}</em>
            @endif
        </td>
        <td>{{ ($esHeader || $esApl || $esSaldoAnt || $tipo === 'movimiento') ? $pdfCortar($fila['nombreempresa'] ?? '', 18) : '' }}</td>
        <td class="{{ $clsNowrap }}" @if (! empty($fila['fecha_impresa']) && ($fila['fecha_impresa'] ?? '') !== ($fila['fecha'] ?? '')) title="Fecha impresa del comprobante: {{ $fila['fecha_impresa'] }}" @endif>{{ $fila['fecha'] ?? '' }}</td>
        <td class="{{ $clsNowrap }}">{{ $fila['fechavencimiento'] ?? '' }}</td>
        <td>
            @if (! $esHeader)
                {{ $pdfCortar($fila['comprobante'] ?? '', 36) }}
            @endif
        </td>
        <td class="col-moneda">{!! CuentacorrienteSaldosPorMoneda::etiquetaMonedaHtml((string) ($fila['etiqueta_moneda'] ?? ($fila['abreviatura'] ?? ''))) !!}</td>
        <td class="text-right col-nowrap col-cotizacion" @if ($tituloCotizacion($fila) !== '') title="{{ $tituloCotizacion($fila) }}" @endif>{{ $fmtCotizacion($fila) }}</td>
        @if ($modoDeuda)
            <td class="text-right">
                @if ($esTotal)
                    <strong>{{ $fmt($fila['importe'] ?? null) }}</strong>
                @else
                    {{ $fmt($fila['importe'] ?? null) }}
                @endif
            </td>
            <td class="text-right">
                @if ($esTotal)
                    <strong>{{ $fmt($fila['aplicado'] ?? null) }}</strong>
                @else
                    {{ $fmt($fila['aplicado'] ?? null) }}
                @endif
            </td>
            <td class="text-right">
                @if ($esTotal)
                    <strong>{{ $fmt($fila['saldo_pendiente'] ?? null) }}</strong>
                @else
                    {{ $fmt($fila['saldo_pendiente'] ?? null) }}
                @endif
            </td>
            <td class="text-right">
                @if ($esTotal)
                    <strong>{{ $fmt($fila['saldo_parcial'] ?? null) }}</strong>
                @else
                    {{ $fmt($fila['saldo_parcial'] ?? null) }}
                @endif
            </td>
        @else
            <td class="text-right">
                @if ($esTotal)
                    <strong>{{ $fmt($fila['debe'] ?? null) }}</strong>
                @else
                    {{ $fmt($fila['debe'] ?? null) }}
                @endif
            </td>
            <td class="text-right">
                @if ($esTotal)
                    <strong>{{ $fmt($fila['haber'] ?? null) }}</strong>
                @else
                    {{ $fmt($fila['haber'] ?? null) }}
                @endif
            </td>
            @php
                $mapaSaldos = $fila['saldos_por_moneda'] ?? null;
            @endphp
            @foreach ($columnasSaldo as $colSaldo)
                <td class="text-right">
                    @if (is_array($mapaSaldos))
                        @php $montoSaldoMoneda = $mapaSaldos[$colSaldo['moneda_id']] ?? $mapaSaldos[(string) $colSaldo['moneda_id']] ?? 0; @endphp
                        @if ($esTotal)
                            <strong>{{ $fmt($montoSaldoMoneda) }}</strong>
                        @else
                            {{ $fmt($montoSaldoMoneda) }}
                        @endif
                    @endif
                </td>
            @endforeach
        @endif
        @if ($mostrarLinks && ! $paraPdf && ! $paraExcel)
            <td class="text-nowrap">
                @if (($fila['comprobante_proveedor_id'] ?? 0) > 0 && ! empty($puede_ver_comprobante))
                    <a class="btn-accion-tabla tooltipsC text-primary" target="_blank" rel="noopener"
                        href="{{ route('editar_comprobante_proveedor', ['id' => $fila['comprobante_proveedor_id'], 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}"
                        title="Ver comprobante">
                        <i class="fas fa-file-invoice"></i>
                    </a>
                @endif
                @if (($fila['pagoproveedor_id'] ?? 0) > 0 && ! empty($puede_ver_pago))
                    <a class="btn-accion-tabla tooltipsC text-primary" target="_blank" rel="noopener"
                        href="{{ route('editar_pagoproveedor', ['id' => $fila['pagoproveedor_id']]) }}"
                        title="Ver orden de pago">
                        <i class="fa fa-money-bill"></i>
                    </a>
                @endif
                @if (($fila['proveedor_id'] ?? 0) > 0 && $esHeader && ! empty($puede_ver_proveedor))
                    <a class="btn-accion-tabla tooltipsC text-primary" target="_blank" rel="noopener"
                        href="{{ route('listar_cuentacorriente_proveedor', ['id' => $fila['proveedor_id']]) }}"
                        title="Abrir ficha CC del proveedor">
                        <i class="fa fa-folder-open"></i>
                    </a>
                @endif
            </td>
        @endif
    </tr>
@empty
    <tr>
        <td colspan="{{ $colSpan }}" class="text-muted text-center">Sin datos.</td>
    </tr>
@endforelse
</tbody>
@if ($modoDeuda && ! empty($mostrar_total_general))
<tfoot>
    <tr class="cc-rep-total-general">
        <td colspan="11"><strong>Saldo total del reporte</strong></td>
        <td class="text-right">
            <strong>{{ $fmt($totalesReporte['pendiente'] ?? 0) }}</strong>
            @if (! empty($totalesReporte['abreviatura']))
                {{ $totalesReporte['abreviatura'] }}
            @endif
        </td>
        @if ($mostrarLinks && ! $paraPdf && ! $paraExcel)
            <td></td>
        @endif
    </tr>
</tfoot>
@endif
@endif
