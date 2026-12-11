@php
    $esPdf = ! empty($pdf);
    $esExcel = ! empty($excel);
    $filasTabla = $filas ?? [];
@endphp
<table class="table table-sm table-bordered mb-0 {{ $esPdf ? 'data' : 'tabla-ancha stkmov-agr-tabla' }}" @if (! $esPdf && ! $esExcel) id="tabla-paginada" @endif>
    @if ($esPdf)
        <thead>
            @include('includes.reportes.pdf_thead_cabecera', [
                'titulo' => $titulo ?? 'Movimientos de stock',
                'subtitulo' => $subtitulo ?? '',
                'colspan' => 7,
                'logosCabecera' => $logosCabecera ?? [],
                'totalFilas' => (int) ($totales['articulos'] ?? 0),
            ])
            <tr class="columnas">
                <th>Artículo</th>
                <th>Descripción</th>
                <th class="text-right">Saldo kg</th>
                <th class="text-right">% importe</th>
                <th class="text-right">% kilos</th>
                <th class="text-right">Cociente</th>
                <th>Origen</th>
            </tr>
        </thead>
    @elseif (! $esExcel)
        <thead style="background:#85C1E9;color:#17202A;">
            <tr>
                <th>Artículo</th>
                <th>Descripción</th>
                <th class="text-right">Saldo kg</th>
                <th class="text-right">% importe</th>
                <th class="text-right">% kilos</th>
                <th class="text-right">Cociente</th>
                <th>Origen</th>
            </tr>
        </thead>
    @endif
    <tbody>
        @forelse ($filasTabla as $fila)
            @php
                $tipo = (string) ($fila['tipo'] ?? '');
                $esCorte = in_array($tipo, ['grupo', 'total_grupo', 'total'], true);
            @endphp
            <tr @if ($esCorte) class="{{ $tipo === 'total' ? 'stkmov-agr-total' : 'stkmov-agr-corte' }}" @endif>
                @if ($tipo === 'grupo')
                    <td colspan="7"><strong>{{ $fila['texto'] ?? '' }}</strong></td>
                @elseif ($tipo === 'total' || $tipo === 'total_grupo')
                    <td colspan="2"><strong>{{ $fila['texto'] ?? '' }}</strong></td>
                    <td class="text-right"><strong>{{ number_format((float) ($fila['saldo'] ?? 0), 1, ',', '.') }}</strong></td>
                    <td class="text-right">
                        @if ($fila['p_imp'] !== null)
                            {{ number_format((float) $fila['p_imp'], 4, ',', '.') }}
                        @endif
                    </td>
                    <td class="text-right">
                        @if ($fila['p_kilo'] !== null)
                            {{ number_format((float) $fila['p_kilo'], 4, ',', '.') }}
                        @endif
                    </td>
                    <td class="text-right">
                        @if ($fila['cociente'] !== null)
                            {{ number_format((float) $fila['cociente'], 4, ',', '.') }}
                        @endif
                    </td>
                    <td></td>
                @else
                    <td>
                        @if (! $esPdf && ! $esExcel && ! empty($puede_ver_articulo) && (int) ($fila['articulo_id'] ?? 0) > 0)
                            <a class="text-primary" target="_blank" rel="noopener"
                               href="{{ route('editar_articulo', ['id' => $fila['articulo_id'], 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}">
                                {{ $fila['sku_visible'] ?? '' }}
                            </a>
                        @else
                            {{ $fila['sku_visible'] ?? '' }}
                        @endif
                    </td>
                    <td>{{ $fila['descripcion'] ?? '' }}</td>
                    <td class="text-right">{{ number_format((float) ($fila['saldo'] ?? 0), 1, ',', '.') }}</td>
                    <td class="text-right">{{ number_format((float) ($fila['p_imp'] ?? 0), 4, ',', '.') }}</td>
                    <td class="text-right">{{ number_format((float) ($fila['p_kilo'] ?? 0), 4, ',', '.') }}</td>
                    <td class="text-right">
                        @if ($fila['cociente'] !== null)
                            {{ number_format((float) $fila['cociente'], 4, ',', '.') }}
                        @endif
                    </td>
                    <td>{{ $fila['origen'] ?? '' }}</td>
                @endif
            </tr>
        @empty
            <tr>
                <td colspan="7">No hay movimientos para el período y los comprobantes configurados.</td>
            </tr>
        @endforelse
    </tbody>
</table>
