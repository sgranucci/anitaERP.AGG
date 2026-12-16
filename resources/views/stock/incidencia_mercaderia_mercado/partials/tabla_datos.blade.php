@php
    $esPdf = ! empty($pdf);
    $esExcel = ! empty($excel);
    $filasTabla = $filas ?? [];
    if ($filasTabla instanceof \Illuminate\Contracts\Pagination\Paginator) {
        $filasTabla = $filasTabla->items();
    }
    $columnas = $columnas ?? [];
    $primeraNombre = (string) (($columnas[0] ?? [])['nombre'] ?? '');
    $esColumnas = count($columnas) > 1 || $primeraNombre !== '';
    $colspan = 2 + (max(1, count($columnas)) * 2) + ($esColumnas ? 2 : 0);
@endphp
<table class="table table-sm table-bordered mb-0 {{ $esPdf ? 'data' : 'tabla-ancha incidencia-merc-tabla' }}" @if (! $esPdf && ! $esExcel) id="tabla-paginada" @endif>
    @if ($esPdf)
        <thead>
            @include('includes.reportes.pdf_thead_cabecera', [
                'titulo' => $titulo ?? 'Incidencia de mercadería en el mercado',
                'subtitulo' => $subtitulo ?? '',
                'colspan' => $colspan,
                'logosCabecera' => $logosCabecera ?? [],
                'totalFilas' => (int) ($totales['articulos'] ?? count($filasTabla)),
            ])
            @if ($esColumnas)
                <tr class="columnas">
                    <th colspan="2"></th>
                    @foreach ($columnas as $col)
                        <th colspan="2" class="text-center">{{ $col['nombre'] ?? '' }}</th>
                    @endforeach
                    <th colspan="2" class="text-center">Total</th>
                </tr>
                <tr class="columnas">
                    <th colspan="2"></th>
                    @foreach ($columnas as $col)
                        <th colspan="2" class="text-center">{{ (int) ($col['clientes_columna'] ?? 0) }}</th>
                    @endforeach
                    <th colspan="2"></th>
                </tr>
            @endif
            <tr class="columnas">
                <th>Artículo</th>
                <th>Descripción</th>
                @foreach ($columnas as $col)
                    <th class="text-right">Cant. Cli.</th>
                    <th class="text-right">Porc.</th>
                @endforeach
                @if ($esColumnas)
                    <th class="text-right">Cant. Cli.</th>
                    <th class="text-right">Porc.</th>
                @endif
            </tr>
        </thead>
    @elseif (! $esExcel)
        <thead style="background:#85C1E9;color:#17202A;">
            @if ($esColumnas)
                <tr>
                    <th colspan="2"></th>
                    @foreach ($columnas as $col)
                        <th colspan="2" class="text-center">{{ $col['nombre'] ?? '' }}</th>
                    @endforeach
                    <th colspan="2" class="text-center">Total</th>
                </tr>
                <tr>
                    <th colspan="2"></th>
                    @foreach ($columnas as $col)
                        <th colspan="2" class="text-center">{{ (int) ($col['clientes_columna'] ?? 0) }}</th>
                    @endforeach
                    <th colspan="2"></th>
                </tr>
            @endif
            <tr>
                <th>Artículo</th>
                <th>Descripción</th>
                @foreach ($columnas as $col)
                    <th class="text-right">Cant. Cli.</th>
                    <th class="text-right">Porc.</th>
                @endforeach
                @if ($esColumnas)
                    <th class="text-right">Cant. Cli.</th>
                    <th class="text-right">Porc.</th>
                @endif
            </tr>
        </thead>
    @endif
    <tbody>
    @forelse ($filasTabla as $fila)
        <tr>
            <td>
                @if (! $esPdf && ! $esExcel && ! empty($puede_ver_articulo) && (int) ($fila['articulo_id'] ?? 0) > 0)
                    <a class="text-primary" target="_blank" rel="noopener"
                       href="{{ route('editar_articulo', ['id' => $fila['articulo_id'], 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}">
                        {{ $fila['sku_visible'] ?? $fila['sku'] ?? '' }}
                    </a>
                @else
                    {{ $fila['sku_visible'] ?? $fila['sku'] ?? '' }}
                @endif
            </td>
            <td>{{ $fila['descripcion'] ?? '' }}</td>
            @foreach (($fila['celdas'] ?? []) as $celda)
                <td class="text-right">{{ (int) ($celda['cant_cli'] ?? 0) }}</td>
                <td class="text-right">{{ (int) ($celda['porc'] ?? 0) }}%</td>
            @endforeach
        </tr>
    @empty
        <tr>
            <td colspan="{{ $colspan }}" class="text-center text-muted">Sin datos para el filtro.</td>
        </tr>
    @endforelse
    </tbody>
</table>
