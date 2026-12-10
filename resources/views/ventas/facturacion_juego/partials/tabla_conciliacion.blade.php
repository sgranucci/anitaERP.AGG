@php
    $filas = $filas ?? [];
    $modoExport = ! empty($modoExport);
    $puedeRevertirJuego = ! $modoExport && can('revertir-facturacion-juego', false);
@endphp
<table class="table table-sm table-bordered table-striped {{ $modoExport ? 'data' : '' }}" @if (! $modoExport) id="tabla-paginada" @endif>
    <thead @if (! $modoExport) style="background:#85C1E9;color:#17202A;" @endif>
        @if ($modoExport)
            {{-- thead PDF se completa en listado --}}
        @endif
        <tr @if ($modoExport) class="columnas" @endif>
            <th>Fecha</th>
            <th>Sala</th>
            <th>Rubro</th>
            <th>Cuenta</th>
            <th class="text-right">Flash</th>
            <th class="text-right">Ventas</th>
            <th class="text-right">Contab. ERP</th>
            <th class="text-right">Contab. Anita</th>
            <th class="text-right">Dif. Ventas</th>
            <th class="text-right">Dif. ERP</th>
            <th class="text-right">Dif. Anita</th>
            <th>Estado</th>
            @if ($puedeRevertirJuego)
                <th>Acciones</th>
            @endif
        </tr>
    </thead>
    <tbody>
        @forelse ($filas as $fila)
            @php
                $estado = (string) ($fila['estado'] ?? '');
                $claseEstado = match ($estado) {
                    'OK' => 'text-success font-weight-bold',
                    'DIF' => 'text-danger font-weight-bold',
                    'PEND' => 'text-warning font-weight-bold',
                    'SIN_FLASH' => 'text-info font-weight-bold',
                    'SIN_CFG' => 'text-secondary font-weight-bold',
                    default => '',
                };
                $mostrarRevertir = $puedeRevertirJuego
                    && ! empty($fila['procesado'])
                    && (int) ($fila['flash_id'] ?? 0) > 0
                    && (int) ($fila['venta_id'] ?? 0) > 0;
            @endphp
            <tr>
                <td>{{ $fila['fecha_fmt'] ?? $fila['fecha'] }}</td>
                <td>{{ $fila['sala_codigo'] }}</td>
                <td>{{ $fila['rubro_label'] ?? $fila['rubro'] }}</td>
                <td>{{ $fila['cuenta_codigo'] ?: '—' }}</td>
                <td class="text-right">{{ number_format((float) $fila['flash'], 2, ',', '.') }}</td>
                <td class="text-right">
                    @if (! $modoExport && ! empty($fila['venta_id']))
                        <a class="text-primary"
                            href="{{ route('editar_factura', ['id' => $fila['venta_id'], 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}"
                            target="_blank" rel="noopener">
                            {{ number_format((float) $fila['ventas'], 2, ',', '.') }}
                        </a>
                    @else
                        {{ number_format((float) $fila['ventas'], 2, ',', '.') }}
                    @endif
                </td>
                <td class="text-right">{{ number_format((float) $fila['erp'], 2, ',', '.') }}</td>
                <td class="text-right">
                    @if (! empty($fila['omitir_anita']))
                        <span class="text-muted" title="En Crown el asiento de juego no va a Anita">n/a</span>
                    @else
                        {{ number_format((float) $fila['anita'], 2, ',', '.') }}
                    @endif
                </td>
                <td class="text-right">{{ number_format((float) $fila['dif_ventas'], 2, ',', '.') }}</td>
                <td class="text-right">{{ number_format((float) $fila['dif_erp'], 2, ',', '.') }}</td>
                <td class="text-right">
                    @if (! empty($fila['omitir_anita']))
                        <span class="text-muted">n/a</span>
                    @else
                        {{ number_format((float) $fila['dif_anita'], 2, ',', '.') }}
                    @endif
                </td>
                <td class="{{ $claseEstado }}">{{ $estado }}</td>
                @if ($puedeRevertirJuego)
                    <td class="text-nowrap">
                        @if ($mostrarRevertir)
                            <form method="post" action="{{ route('revertir_facturacion_juego') }}" class="d-inline"
                                onsubmit="return confirm('¿Revertir {{ $fila['rubro_label'] ?? $fila['rubro'] }} de {{ $fila['sala_codigo'] }} {{ $fila['fecha_fmt'] ?? $fila['fecha'] }}? Se borra la venta y el asiento ERP y se libera el flash.');">
                                @csrf
                                <input type="hidden" name="flash_id" value="{{ (int) $fila['flash_id'] }}">
                                <input type="hidden" name="rubro" value="{{ $fila['rubro'] }}">
                                <input type="hidden" name="fecha" value="{{ $fila['fecha'] }}">
                                <input type="hidden" name="sala_id" value="{{ (int) ($fila['sala_id'] ?? 0) }}">
                                <input type="hidden" name="retorno" value="conciliacion">
                                <button type="submit" class="btn btn-outline-danger btn-sm" title="Revertir facturación del rubro">
                                    <i class="fa fa-undo"></i> Revertir
                                </button>
                            </form>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                @endif
            </tr>
        @empty
            <tr>
                <td colspan="{{ $puedeRevertirJuego ? 13 : 12 }}" class="text-center text-muted">Sin filas para el rango consultado.</td>
            </tr>
        @endforelse
    </tbody>
</table>
