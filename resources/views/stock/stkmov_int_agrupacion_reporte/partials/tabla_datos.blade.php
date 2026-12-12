@php
    $esPdf = ! empty($pdf);
    $esExcel = ! empty($excel);
    $filasTabla = $filas ?? [];
    $fmt = static function ($valor, int $decimales = 2): string {
        if ($valor === null || $valor === '') {
            return '';
        }

        return number_format((float) $valor, $decimales, ',', '.');
    };
@endphp
<table class="table table-sm table-bordered mb-0 {{ $esPdf ? 'data' : 'tabla-ancha stkmov-agr-tabla' }}" @if (! $esPdf && ! $esExcel) id="tabla-paginada" @endif>
    @if ($esPdf)
        <thead>
            @include('includes.reportes.pdf_thead_cabecera', [
                'titulo' => $titulo ?? 'Kilos vendidos totales',
                'subtitulo' => $subtitulo ?? '',
                'colspan' => 11,
                'logosCabecera' => $logosCabecera ?? [],
                'totalFilas' => (int) ($totales['articulos'] ?? 0),
            ])
            <tr class="columnas">
                <th>Art.</th>
                <th>Descripción</th>
                <th class="text-right">Entrada</th>
                <th class="text-right">Salida</th>
                <th class="text-right">Bonif.</th>
                <th class="text-right">Saldo</th>
                <th class="text-right">T.Unidades</th>
                <th class="text-right">Importe</th>
                <th class="text-right">Total</th>
                <th class="text-right">P.Promedio</th>
                <th class="text-right">Dto. x cobro</th>
            </tr>
        </thead>
    @elseif (! $esExcel)
        <thead style="background:#85C1E9;color:#17202A;">
            <tr>
                <th>Art.</th>
                <th>Descripción</th>
                <th class="text-right">Entrada</th>
                <th class="text-right">Salida</th>
                <th class="text-right">Bonif.</th>
                <th class="text-right">Saldo</th>
                <th class="text-right">T.Unidades</th>
                <th class="text-right">Importe</th>
                <th class="text-right">Total</th>
                <th class="text-right">P.Promedio</th>
                <th class="text-right">Dto. x cobro</th>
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
                    <td colspan="11"><strong>{{ $fila['texto'] ?? '' }}</strong></td>
                @elseif ($tipo === 'total' || $tipo === 'total_grupo')
                    <td colspan="2"><strong>{{ $fila['texto'] ?? '' }}</strong></td>
                    <td class="text-right">{{ $fmt($fila['entrada'] ?? 0) }}</td>
                    <td class="text-right">{{ $fmt($fila['salida'] ?? 0) }}</td>
                    <td class="text-right">{{ $fmt($fila['bonif'] ?? 0) }}</td>
                    <td class="text-right">{{ $fmt($fila['saldo'] ?? 0) }}</td>
                    <td class="text-right">{{ $fmt($fila['unidades'] ?? 0) }}</td>
                    <td class="text-right"></td>
                    <td class="text-right">{{ $fmt($fila['total'] ?? 0) }}</td>
                    <td class="text-right">{{ $fmt($fila['pprom'] ?? null) }}</td>
                    <td class="text-right">{{ $fmt($fila['dto'] ?? 0) }}</td>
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
                    <td class="text-right">{{ $fmt($fila['entrada'] ?? 0) }}</td>
                    <td class="text-right">{{ $fmt($fila['salida'] ?? 0) }}</td>
                    <td class="text-right">{{ $fmt($fila['bonif'] ?? 0) }}</td>
                    <td class="text-right">{{ $fmt($fila['saldo'] ?? 0) }}</td>
                    <td class="text-right">{{ $fmt($fila['unidades'] ?? 0) }}</td>
                    <td class="text-right"></td>
                    <td class="text-right">{{ $fmt($fila['total'] ?? 0) }}</td>
                    <td class="text-right">{{ $fmt($fila['pprom'] ?? null) }}</td>
                    <td class="text-right">{{ $fmt($fila['dto'] ?? 0) }}</td>
                @endif
            </tr>
        @empty
            <tr>
                <td colspan="11">No hay ventas en el período.</td>
            </tr>
        @endforelse
    </tbody>
</table>
@if (! empty($totales['porcentajes']))
    <table class="table table-sm table-bordered mt-3 mb-0 {{ $esPdf ? 'data' : 'stkmov-agr-tabla' }}" style="max-width: 720px;">
        <thead @if (! $esPdf) style="background:#85C1E9;color:#17202A;" @endif>
            @if ($esPdf)
                <tr class="columnas">
                    <th>Agrupación</th>
                    <th class="text-right">% Kg.Venta</th>
                    <th class="text-right">% $ Venta</th>
                    <th class="text-right">% Bonific.</th>
                    <th class="text-right">% Bonif.ABS</th>
                </tr>
            @else
                <tr>
                    <th>Agrupación</th>
                    <th class="text-right">% Kg.Venta</th>
                    <th class="text-right">% $ Venta</th>
                    <th class="text-right">% Bonific.</th>
                    <th class="text-right">% Bonif.ABS</th>
                </tr>
            @endif
        </thead>
        <tbody>
            @foreach ($totales['porcentajes'] as $porc)
                <tr @if (! empty($porc['total'])) class="stkmov-agr-total" @endif>
                    <td>{{ $porc['nombre'] ?? '' }}</td>
                    <td class="text-right">{{ number_format((float) ($porc['p_kg'] ?? 0), 0, ',', '.') }}</td>
                    <td class="text-right">{{ number_format((float) ($porc['p_importe'] ?? 0), 0, ',', '.') }}</td>
                    <td class="text-right">{{ number_format((float) ($porc['p_bonif'] ?? 0), 0, ',', '.') }}</td>
                    <td class="text-right">{{ number_format((float) ($porc['p_bonif_abs'] ?? 0), 1, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
