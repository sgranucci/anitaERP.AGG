@php
    $paraPdf = ! empty($para_pdf);
    $paraExcel = ! empty($para_excel);
    $puedeVerVenta = $puede_ver_venta ?? false;
    $puedeVerCliente = $puede_ver_cliente ?? false;
    $puedeVerCobranza = $puede_ver_cobranza ?? false;
    $fmt = static fn ($v) => number_format((float) $v, 2, $paraExcel ? '.' : ',', $paraExcel ? '' : '.');
@endphp
<thead>
    @if ($paraPdf)
        @include('includes.reportes.pdf_thead_cabecera', [
            'titulo' => $titulo ?? 'Libro de viajantes - Ley 14546 Art.10',
            'subtitulo' => $subtitulo ?? '',
            'colspan' => 10,
            'logosCabecera' => $logosCabecera ?? [],
            'totalFilas' => is_countable($filas ?? null) ? count($filas) : 0,
        ])
    @endif
    <tr class="columnas" @if (! $paraPdf && ! $paraExcel) style="background:#85C1E9;color:#17202A;" @endif>
        <th>Fecha</th>
        <th>N.Cli.</th>
        <th>Cliente</th>
        <th>Tip</th>
        <th>Nro.Comp.</th>
        <th class="text-right">Gravado</th>
        <th class="text-right">Importe Total</th>
        <th class="text-right">Porc.</th>
        <th class="text-right">Total comisión</th>
        <th>C.U.I.T.</th>
    </tr>
</thead>
<tbody>
@forelse ($filas ?? [] as $fila)
    @php
        $tipoFila = (string) ($fila['tipo_fila'] ?? 'detalle');
        $esCorte = in_array($tipoFila, ['header_vendedor', 'header_seccion', 'subtotal_seccion', 'subtotal_vendedor', 'total_final'], true);
        $claseFila = match ($tipoFila) {
            'header_vendedor' => 'table-primary font-weight-bold',
            'header_seccion' => 'table-info font-weight-bold',
            'subtotal_seccion', 'subtotal_vendedor' => 'font-weight-bold',
            'total_final' => 'font-weight-bold table-secondary',
            default => '',
        };
        $styleCorte = '';
        if ($paraPdf || $paraExcel) {
            $styleCorte = match ($tipoFila) {
                'header_vendedor' => 'background:#AED6F1;font-weight:bold;',
                'header_seccion' => 'background:#D6EAF8;font-weight:bold;',
                'subtotal_seccion', 'subtotal_vendedor', 'total_final' => 'background:#D6EAF8;font-weight:bold;',
                default => '',
            };
        }
    @endphp
    <tr class="{{ $claseFila }}" @if ($styleCorte !== '') style="{{ $styleCorte }}" @endif>
        @if ($esCorte)
            <td colspan="5">{{ $fila['cliente_nombre'] ?? '' }}</td>
            <td class="text-right">
                @if (in_array($tipoFila, ['subtotal_seccion', 'subtotal_vendedor', 'total_final'], true))
                    @if ($paraExcel)
                        {{ number_format((float) ($fila['gravado'] ?? 0), 2, '.', '') }}
                    @else
                        {{ $fmt($fila['gravado'] ?? 0) }}
                    @endif
                @endif
            </td>
            <td class="text-right">
                @if (in_array($tipoFila, ['subtotal_seccion', 'subtotal_vendedor', 'total_final'], true))
                    @if ($paraExcel)
                        {{ number_format((float) ($fila['total'] ?? 0), 2, '.', '') }}
                    @else
                        {{ $fmt($fila['total'] ?? 0) }}
                    @endif
                @endif
            </td>
            <td></td>
            <td class="text-right">
                @if (in_array($tipoFila, ['subtotal_seccion', 'subtotal_vendedor', 'total_final'], true))
                    @if ($paraExcel)
                        {{ number_format((float) ($fila['comision'] ?? 0), 2, '.', '') }}
                    @else
                        {{ $fmt($fila['comision'] ?? 0) }}
                    @endif
                @endif
            </td>
            <td></td>
        @else
            <td>{{ $fila['fecha'] ?? '' }}</td>
            <td>
                @if ($puedeVerCliente && (int) ($fila['cliente_id'] ?? 0) > 0)
                    <a class="text-primary" target="_blank" rel="noopener"
                        href="{{ route('editar_cliente', ['id' => $fila['cliente_id'], 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}">
                        {{ $fila['cliente_codigo'] ?? '' }}
                    </a>
                @else
                    {{ $fila['cliente_codigo'] ?? '' }}
                @endif
            </td>
            <td>{{ $fila['cliente_nombre'] ?? '' }}</td>
            <td>{{ $fila['tip'] ?? '' }}</td>
            <td>
                @php
                    $ventaId = (int) ($fila['venta_id'] ?? 0);
                    $cobranzaId = (int) ($fila['cobranza_id'] ?? 0);
                @endphp
                @if ($puedeVerVenta && $ventaId > 0 && ($fila['seccion'] ?? '') !== 'cobranzas')
                    <a class="text-primary" target="_blank" rel="noopener"
                        href="{{ route('editar_factura', ['id' => $ventaId, 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}">
                        {{ $fila['numero'] ?? '' }}
                    </a>
                @elseif ($puedeVerCobranza && $cobranzaId > 0)
                    <a class="text-primary" target="_blank" rel="noopener"
                        href="{{ route('editar_cobranza', ['id' => $cobranzaId, 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}">
                        {{ $fila['numero'] ?? '' }}
                    </a>
                @else
                    {{ $fila['numero'] ?? '' }}
                @endif
            </td>
            <td class="text-right">
                @if ($paraExcel)
                    {{ number_format((float) ($fila['gravado'] ?? 0), 2, '.', '') }}
                @else
                    {{ $fmt($fila['gravado'] ?? 0) }}
                @endif
            </td>
            <td class="text-right">
                @if ($paraExcel)
                    {{ number_format((float) ($fila['total'] ?? 0), 2, '.', '') }}
                @else
                    {{ $fmt($fila['total'] ?? 0) }}
                @endif
            </td>
            <td class="text-right">
                @if ($paraExcel)
                    {{ number_format((float) ($fila['porcentaje'] ?? 0), 2, '.', '') }}
                @else
                    {{ $fmt($fila['porcentaje'] ?? 0) }}
                @endif
            </td>
            <td class="text-right">
                @if ($paraExcel)
                    {{ number_format((float) ($fila['comision'] ?? 0), 2, '.', '') }}
                @else
                    {{ $fmt($fila['comision'] ?? 0) }}
                @endif
            </td>
            <td>{{ $fila['cuit'] ?? '' }}</td>
        @endif
    </tr>
@empty
    <tr>
        <td colspan="10" class="text-center text-muted">Sin movimientos para el filtro.</td>
    </tr>
@endforelse
</tbody>
