@php
    $seccion = $seccion ?? ['mesas' => [], 'filas' => [], 'total_fichas' => 0, 'total_importe' => 0];
    $tituloSeccion = $tituloSeccion ?? '';
    $modo = $modo ?? 'pantalla'; // pantalla | pdf | excel
    $mesas = $seccion['mesas'] ?? [];
    $filas = $seccion['filas'] ?? [];
@endphp

@if ($tituloSeccion !== '')
    @if ($modo === 'excel')
        <tr>
            <td colspan="{{ 4 + count($mesas) }}"><strong>{{ $tituloSeccion }}</strong></td>
        </tr>
    @else
        <h5 class="{{ $modo === 'pdf' ? 'fc-subtitulo' : 'mt-3 mb-2' }}">{{ $tituloSeccion }}</h5>
    @endif
@endif

@if ($mesas === [])
    @if ($modo === 'excel')
        <tr>
            <td colspan="4">Sin datos.</td>
        </tr>
    @else
        <p class="text-muted small mb-3">Sin datos.</p>
    @endif
@elseif ($modo === 'excel')
    <tr>
        <th>Color / código</th>
        <th>Valor de ficha</th>
        @foreach ($mesas as $col)
            <th>{{ $col['etiqueta'] }}</th>
        @endforeach
        <th>Cantidad fichas</th>
        <th>Importe</th>
    </tr>
    @foreach ($filas as $fila)
        <tr>
            <td>{{ $fila['etiqueta'] }}</td>
            <td>{{ number_format((float) $fila['denominacion'], 2, '.', '') }}</td>
            @foreach ($mesas as $col)
                @php $cant = (float) ($fila['por_mesa'][(int) $col['deposito_id']] ?? 0); @endphp
                <td>{{ abs($cant) >= 0.0001 ? number_format($cant, 0, '.', '') : '' }}</td>
            @endforeach
            <td>{{ number_format((float) $fila['cantidad'], 0, '.', '') }}</td>
            <td>{{ number_format((float) $fila['importe'], 2, '.', '') }}</td>
        </tr>
    @endforeach
    <tr>
        <td colspan="{{ 2 + count($mesas) }}"><strong>TOTAL</strong></td>
        <td><strong>{{ number_format((float) ($seccion['total_fichas'] ?? 0), 0, '.', '') }}</strong></td>
        <td><strong>{{ number_format((float) ($seccion['total_importe'] ?? 0), 2, '.', '') }}</strong></td>
    </tr>
@else
    <div class="{{ $modo === 'pantalla' ? 'tabla-ancha-grilla mb-3' : '' }}" @if ($modo === 'pantalla') data-tabla-ancha @endif>
        @if ($modo === 'pantalla')
            <div class="tabla-ancha-scroll-top" hidden>
                <div class="tabla-ancha-scroll-top-inner"></div>
            </div>
            <div class="tabla-ancha-wrap">
        @endif
        <table class="table table-sm table-bordered mb-0 {{ $modo === 'pantalla' ? 'tabla-ancha' : 'data' }} fc-matriz">
            <thead>
                @if ($modo === 'pdf')
                    <tr class="columnas">
                        <th>Color / código</th>
                        <th>Valor de ficha</th>
                        @foreach ($mesas as $col)
                            <th>{{ $col['etiqueta'] }}</th>
                        @endforeach
                        <th>Cant. fichas</th>
                        <th>Importe</th>
                    </tr>
                @else
                    <tr style="background:#85C1E9;color:#17202A;">
                        <th>Color / código</th>
                        <th class="text-right">Valor de ficha</th>
                        @foreach ($mesas as $col)
                            <th class="text-center">{{ $col['etiqueta'] }}</th>
                        @endforeach
                        <th class="text-right">Cant. fichas</th>
                        <th class="text-right">Importe</th>
                    </tr>
                @endif
            </thead>
            <tbody>
                @foreach ($filas as $fila)
                    <tr>
                        <td>{{ $fila['etiqueta'] }}</td>
                        <td class="text-right">{{ number_format((float) $fila['denominacion'], 2, ',', '.') }}</td>
                        @foreach ($mesas as $col)
                            @php $cant = (float) ($fila['por_mesa'][(int) $col['deposito_id']] ?? 0); @endphp
                            <td class="text-center">{{ abs($cant) >= 0.0001 ? number_format($cant, 0, ',', '.') : '' }}</td>
                        @endforeach
                        <td class="text-right">{{ number_format((float) $fila['cantidad'], 0, ',', '.') }}</td>
                        <td class="text-right">{{ number_format((float) $fila['importe'], 2, ',', '.') }}</td>
                    </tr>
                @endforeach
                <tr class="fc-total">
                    <td colspan="{{ 2 + count($mesas) }}"><strong>TOTAL</strong></td>
                    <td class="text-right"><strong>{{ number_format((float) ($seccion['total_fichas'] ?? 0), 0, ',', '.') }}</strong></td>
                    <td class="text-right"><strong>{{ number_format((float) ($seccion['total_importe'] ?? 0), 2, ',', '.') }}</strong></td>
                </tr>
            </tbody>
        </table>
        @if ($modo === 'pantalla')
            </div>
        @endif
    </div>
@endif
