@php
    $esPdf = ! empty($pdf);
    $coleccion = $filas instanceof \Illuminate\Contracts\Pagination\Paginator
        ? $filas
        : collect($filas ?? []);
@endphp
<table class="table table-sm table-bordered table-striped mb-0 @if(! $esPdf) table-hover @endif" style="@if($esPdf) width:100%; border-collapse:collapse; font-size:7px; @endif">
    @if ($esPdf)
        <thead>
            <tr>
                <th colspan="8" style="text-align:left; border:none; font-size:11px; padding-bottom:4px;">
                    {{ $titulo ?? 'Diferencias de costo de compra' }}
                </th>
            </tr>
            @if (! empty($subtitulo))
                <tr>
                    <th colspan="8" style="text-align:left; border:none; font-weight:normal; padding-bottom:6px;">
                        {{ $subtitulo }}
                    </th>
                </tr>
            @endif
            <tr class="columnas">
                <th>Tipo</th>
                <th>Fecha</th>
                <th>Documento</th>
                <th>Proveedor</th>
                <th>Artículo</th>
                <th>Detalle</th>
                <th>Pista</th>
                <th>Grav.</th>
            </tr>
        </thead>
    @else
        <thead class="thead-light">
            <tr>
                <th style="min-width:9rem;">Tipo</th>
                <th style="min-width:5.5rem;">Fecha</th>
                <th style="min-width:9rem;">Documento</th>
                <th style="min-width:9rem;">Proveedor</th>
                <th style="min-width:14rem;">Artículo</th>
                <th style="min-width:16rem;">Detalle</th>
                <th style="min-width:14rem;">Pista</th>
                <th style="width:4rem;">Grav.</th>
            </tr>
        </thead>
    @endif
    <tbody>
        @forelse ($coleccion as $fila)
            @php
                $alta = ($fila['gravedad'] ?? '') === 'Alta';
                $esReceta = ($fila['seccion'] ?? '') === 'receta';
                $esError = ($fila['seccion'] ?? '') === 'error';
            @endphp
            <tr @if($alta || $esReceta || $esError) style="background:#fadbd8;" @endif>
                <td>{{ $fila['tipo'] ?? '' }}</td>
                <td>{{ ($fila['fecha'] ?? '') !== '' ? \Carbon\Carbon::parse($fila['fecha'])->format('d/m/Y') : '—' }}</td>
                <td>
                    @if (! empty($fila['url']) && ! empty($puede_ver_recepcion) && ! $esPdf)
                        <a href="{{ $fila['url'] }}" target="_blank" rel="noopener">{{ $fila['documento'] ?? '' }}</a>
                    @else
                        {{ $fila['documento'] ?? '' }}
                    @endif
                </td>
                <td>{{ $fila['proveedor'] ?? '' }}</td>
                <td>
                    @if (($fila['sku'] ?? '') !== '')
                        <strong>{{ $fila['sku'] }}</strong>
                        @if (($fila['descripcion'] ?? '') !== '')
                            · {{ $fila['descripcion'] }}
                        @endif
                    @else
                        {{ $fila['descripcion'] ?? '' }}
                    @endif
                </td>
                <td>{{ $fila['detalle'] ?? '' }}</td>
                <td>{{ $fila['pista'] ?? '' }}</td>
                <td>@if($alta)<strong>Alta</strong>@else{{ $fila['gravedad'] ?? '' }}@endif</td>
            </tr>
        @empty
            <tr>
                <td colspan="8" class="text-center text-muted py-3">
                    Sin diferencias en el período consultado.
                </td>
            </tr>
        @endforelse
    </tbody>
</table>
